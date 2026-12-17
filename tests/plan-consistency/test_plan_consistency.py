#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
تست منفی ماندگار plan-consistency (00/06 §7، JS-P0-T73؛ ممیزی QA دور ۱ بند ۸).

هر تست روی کپی موقت درخت plan/ یک جهش عمدی می‌زند و قرمزی اسکریپت را
assert می‌کند؛ پلن واقعی دست نمی‌خورد. اجرا:
    python3 -m unittest discover -s tests/plan-consistency -v

قاعده ماندگار (اصلاح دور ۵، ممیزی QA دور ۵ بند ۱): هر دور اصلاح اجرای
کامل مجموعه تست منفی را شاهد می‌گیرد، نه زیرمجموعه؛ زیرمجموعه سبز شاهد
سبزپذیری job ‏required نیست (دور ۴ زیرمجموعه سبز بود و اجرای کامل
۹۰/۹۱). گزارش اصلاح باید فرمان و مدت و شمار کامل را ثبت کند.
"""
import json
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
SCRIPT = REPO / "plan/phase0-execution/plan-consistency.py"


class PlanConsistencyNegativeTests(unittest.TestCase):
    def setUp(self):
        self.tmp = Path(tempfile.mkdtemp(prefix="plan-consistency-"))
        shutil.copytree(REPO / "plan", self.tmp / "plan")
        # خروجی تولیدی و گزارش‌های ممیزی/اصلاح در دامنه grep نیستند؛ کپی‌شان لازم نیست
        self.addCleanup(shutil.rmtree, self.tmp, ignore_errors=True)

    def run_script(self):
        proc = subprocess.run(
            [sys.executable, str(SCRIPT), "--root", str(self.tmp)],
            capture_output=True, text=True, timeout=120)
        return proc.returncode, proc.stdout + proc.stderr

    def append(self, rel, text):
        p = self.tmp / rel
        p.write_text(p.read_text(encoding="utf-8") + text, encoding="utf-8")

    def replace(self, rel, old, new, count=1):
        p = self.tmp / rel
        text = p.read_text(encoding="utf-8")
        self.assertIn(old, text, f"الگوی جهش در {rel} پیدا نشد: {old!r}")
        p.write_text(text.replace(old, new, count), encoding="utf-8")

    def assert_green(self):
        code, out = self.run_script()
        self.assertEqual(code, 0, out[-2000:])

    def assert_red(self, needle):
        code, out = self.run_script()
        self.assertEqual(code, 1, f"انتظار قرمز بود ولی سبز شد:\n{out[-2000:]}")
        self.assertIn(needle, out)

    def test_baseline_is_green(self):
        code, out = self.run_script()
        self.assertEqual(code, 0, out[-2000:])

    def test_budget_outside_readme_section7(self):
        self.append("plan/README.md", "\nبودجه LCP حداکثر 9999ms است.\n")
        self.assert_red("budget")

    def test_per_page_cap_other_than_24_60(self):
        self.append("plan/README.md", "\nسقف per_page برابر per_page=999 است.\n")
        self.assert_red("per_page-cap")

    def test_limit_cap_over_12(self):
        self.append("plan/README.md", "\n`limit` هدر حداکثر 99 است.\n")
        self.assert_red("limit-cap")

    def test_second_capability_matrix_phrase(self):
        self.append("plan/README.md", "\nماتریس capability دوم همین‌جا تعریف می‌شود.\n")
        self.assert_red("capability-second-matrix")

    def test_second_capability_matrix_table(self):
        self.append("plan/README.md",
                    "\n| نقش | capability |\n|---|---|\n| فروشنده | jaam_edit_prices |\n")
        self.assert_red("capability-second-matrix")

    def test_coupon_aggregate_reason(self):
        self.append("plan/README.md",
                    "\nرد کوپن با coupon_cap_exceeded به دلیل aggregate_cap و seller_cap است.\n")
        self.assert_red("coupon_cap_exceeded")

    def test_coupon_aggregate_reason_beside_seller_form(self):
        self.append("plan/README.md",
                    "\n`coupon_cap_exceeded` با `details.reason=seller_cap` و دلیل aggregate_cap رد می‌شود.\n")
        self.assert_red("coupon_cap_exceeded")

    def test_empty_visual_manifest(self):
        d = self.tmp / "tests/visual"
        d.mkdir(parents=True)
        (d / "manifest.json").write_text('{"cells": []}', encoding="utf-8")
        self.assert_red("۶-manifest")

    def test_visual_manifest_one_cell_short(self):
        d = self.tmp / "tests/visual"
        d.mkdir(parents=True)
        cells = [{"id": "V-A01", "anchor": "top", "anchor_selector": "body",
                  "width": 1440, "file": "home--default--top--1440.png"}] * 566
        (d / "manifest.json").write_text(json.dumps({"cells": cells}), encoding="utf-8")
        self.assert_red("۶-manifest")

    def test_cpm_drift_in_readme(self):
        self.replace("plan/README.md", "یال‌های سخت صریح **۱۸٫۰ روز-نفر**",  # CPM پس از نشستن پیوندهای ورودی (ADR-025)
                     "یال‌های سخت صریح **۹۹٫۰ روز-نفر**")
        self.assert_red("۱-رانش README")

    def test_estimate_unit_not_person_day(self):
        # برآورد JS-P0-T49 از «۱» به «۱ روز» (واحد غیر از روز-نفر)
        p = self.tmp / "plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md"
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if line.startswith("| JS-P0-T49 |"):
                self.assertIn("| ۱ |", line)
                lines[i] = line.replace("| ۱ |", "| ۱ روز |", 1)
                break
        else:
            self.fail("ردیف JS-P0-T49 پیدا نشد")
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("۴-برآورد")

    def test_phase0_execution_report_in_scope(self):
        self.append("plan/phase0-execution/FINAL-REPORT.md",
                    "\nمتن بازنده aggregate_cap_exceeded اینجاست.\n")
        self.assert_red("aggregate_cap_exceeded")

    def test_orphan_task_row_outside_header_block(self):
        # ردیف تسک جداشده با خط خالی از بلوک هدرش = یتیم (مقابله ۳)
        p = self.tmp / "plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md"
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if line.startswith("| JS-P0-T49 |"):
                lines.insert(i, "")
                break
        else:
            self.fail("ردیف JS-P0-T49 پیدا نشد")
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("۳-بلوک")

    def test_rate_value_outside_governing_set(self):
        self.append("plan/README.md", "\nنرخ جستجو ۹۹۹/دقیقه/IP است.\n")
        self.assert_red("rate-value")

    def test_estimate_over_atomic_cap(self):
        p = self.tmp / "plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md"
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if line.startswith("| JS-P0-T49 |"):
                lines[i] = line.replace("| ۱ |", "| ۲٫۵ |", 1)
                break
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("۴-برآورد")

    # --- اصلاح دور ۲ (PM/migration): مقابله‌های تازه ---
    def test_entry_table_estimate_drift(self):
        # برآورد ردیف جدول ورودی JS-P0-T01 از جدول تسک جدا شود
        self.replace("plan/01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md",
                     "| `JS-P0-T01` (G1) | probe | ۰٫۵ |", "| `JS-P0-T01` (G1) | probe | ۱ |")
        self.assert_red("۲-جدول ورودی")

    def test_entry_point_not_tied_to_owner_phase_task(self):
        # نقطه ورود به قالب عمومی بی‌شناسه برگردد
        p = self.tmp / "plan/01-phase-1-foundation-and-design-system/01-theme-scaffold-and-classic-mode.md"
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if line.startswith("| `JS-P0-T01` (G1) |"):
                cells = line.split("|")
                cells[7] = " ابتدای فاز، پیش از تسک‌های وابسته و حداکثر تا جلسه گیت G1 "
                lines[i] = "|".join(cells); break
        else:
            self.fail("ردیف ورودی JS-P0-T01 پیدا نشد")
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("۲-جدول ورودی")

    def test_entry_link_missing_from_destination_dependency(self):
        # اصلاح دور ۳ (PM بند ۲): پیوند نقطه ورود JS-P0-T59 به JS-P8-T12 از
        # ستون وابستگی مقصد حذف شود؛ مقابله متقابل باید قرمز شود.
        # اصلاح دور ۵ (QA بند ۱): جهش فقط سلول وابستگی را هدف می‌گیرد، نه
        # نخستین رخداد خط؛ شناسه حالا در سلول عنوان هم هست و جایگزینی
        # نخستین رخداد سلول وابستگی را دست‌نخورده می‌گذاشت (تست کهنه ۹۰/۹۱).
        p = self.tmp / "plan/08-phase-8-optimization-security-and-qa/01-seo-schema-and-accessibility.md"
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if line.startswith("| JS-P8-T12 |"):
                self.assertIn("| G7، JS-P0-T59 |", line)
                lines[i] = line.replace("| G7، JS-P0-T59 |", "| G7، JS-P0-T20 |", 1); break
        else:
            self.fail("ردیف JS-P8-T12 پیدا نشد")
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("۲-جدول ورودی")

    def test_umbrella_row_removed(self):
        self.replace("plan/00-discovery-and-architecture/01-reference-audit-and-assets.md",
                     "| **JS-P0-T04** |", "| **JS-P0-T99** |")
        self.assert_red("۹-چتری")

    def test_spike_production_output(self):
        self.replace("plan/00-discovery-and-architecture/04-contracts-and-data-model.md",
                     "ADR تأیید طرح §۲ یا ADR طرح جایگزین + رکورد سنجش اسپایک",
                     "`src/Index/IndexSchema.php` (سه جدول)")
        self.assert_red("۹-spike")

    def test_tasks_json_stale(self):
        p = self.tmp / "plan/phase0-execution/tasks.json"
        data = json.loads(p.read_text(encoding="utf-8"))
        data["JS-P0-T03"]["cells"][3] = "پذیرش کهنه"
        p.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
        self.assert_red("۹-tasks.json")

    def test_trace_gate_set_extra_gate(self):
        # گیت اضافی در ستون گیت یک ردیف ردیابی
        self.replace("plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md",
                     "| تسویه دوحالته و HPOS و دسترسی سفارش فقط از API ووکامرس | `02 §2` | — | JS-P1-T10 | پروب HPOS روشن/خاموش و برگه بلوکی قدیمی | G1 |",
                     "| تسویه دوحالته و HPOS و دسترسی سفارش فقط از API ووکامرس | `02 §2` | — | JS-P1-T10 | پروب HPOS روشن/خاموش و برگه بلوکی قدیمی | G1,G8 |")
        self.assert_red("۲-گیت ماتریس")

    def test_g0_verification_without_id(self):
        self.replace("plan/gate-records/G0.md",
                     "`JS-P1-T19`، `JS-P1-T20`، `JS-P1-T27` (G1) — grep دمو روی CSS/دارایی منتقل‌شده",
                     "تسک پیاده‌سازی فاز مالک (فاز ۱)")
        self.assert_red("۹-G0")


    # ---- دور اصلاح ۲: حفره‌های مقابله معنایی ممیزی QA/SEO ----
    def test_negation_in_other_clause_does_not_exempt(self):
        self.append("plan/README.md",
                    "\nماتریس capability دوم تعریف می‌شود؛ این خط بدون ابهام است.\n")
        self.assert_red("capability-second-matrix")

    def test_unrelated_negation_other_clause_does_not_exempt(self):
        self.append("plan/README.md",
                    "\nشمارنده دوم ساخته می‌شود؛ این موضوع روشن نیست.\n")
        self.assert_red("second-counter")

    def test_governing_negation_same_clause_stays_green(self):
        self.append("plan/README.md", "\nشمارنده دوم ساخته نمی‌شود.\n")
        self.assert_green()

    def test_loser_text_inside_0006_outside_pattern_list(self):
        self.append("plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md",
                    "\nماتریس capability دوم همین‌جا تعریف می‌شود.\n")
        self.assert_red("capability-second-matrix")

    def test_budget_inside_0006_outside_pattern_list(self):
        self.append("plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md",
                    "\nبودجه LCP حداکثر ۹۹۹۹ است.\n")
        self.assert_red("budget")

    def test_budget_unitless_cap(self):
        self.append("plan/README.md", "\nLCP حداکثر ۹۹۹۹ است.\n")
        self.assert_red("budget")

    def test_budget_persian_unit(self):
        self.append("plan/README.md", "\nLCP برابر ۲٫۵ ثانیه است.\n")
        self.assert_red("budget")

    def test_budget_number_next_line(self):
        self.append("plan/README.md", "\nسقف LCP این مسیر چنین است:\n۹۹۹۹ms\n")
        self.assert_red("budget")

    def test_budget_readme_ref_other_clause_does_not_exempt(self):
        self.append("plan/README.md",
                    "\nLCP حداکثر 9999ms است؛ ارجاع README §۷ اینجاست.\n")
        self.assert_red("budget")

    def test_budget_font_reprint(self):
        self.append("plan/README.md", "\nحجم فونت حداکثر ۹۹۹KB است.\n")
        self.assert_red("budget")

    def test_budget_jsonld_reprint(self):
        self.append("plan/README.md", "\nوزن JSON-LD حداکثر ۹۹KB است.\n")
        self.assert_red("budget")

    def test_budget_inp_reprint(self):
        self.append("plan/README.md", "\nINP حداکثر ۹۹۹ms است.\n")
        self.assert_red("budget")

    def test_budget_backfill_minutes(self):
        self.append("plan/README.md", "\nبک‌فیل حداکثر ۹۹ دقیقه است.\n")
        self.assert_red("budget")

    def test_budget_bytes_unit(self):
        self.append("plan/README.md", "\nوزن کل بار اول حداکثر ۹۹۹۹۹۹ بایت است.\n")
        self.assert_red("budget")

    def test_budget_json_manifest_reprint(self):
        p = self.tmp / "plan/00/assets-manifest.json"
        data = json.loads(p.read_text(encoding="utf-8"))
        data["assets"][0]["delivery"]["max_served_bytes_lcp"] = 204800
        p.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
        self.assert_red("budget-json")

    def test_per_page_cap_before_param(self):
        self.append("plan/README.md", "\nسقف صفحه‌بندی ۹۹۹ برای per_page است.\n")
        self.assert_red("per_page-cap")

    def test_per_page_cap_maximum_it_is(self):
        self.append("plan/README.md", "\nper_page حداکثر آن ۹۹۹ است.\n")
        self.assert_red("per_page-cap")

    def test_limit_cap_before_param(self):
        self.append("plan/README.md", "\nسقف هدر ۹۹ برای limit است.\n")
        self.assert_red("limit-cap")

    def test_limit_cap_maximum_it_is(self):
        self.append("plan/README.md", "\nlimit حداکثر آن ۹۹ است.\n")
        self.assert_red("limit-cap")

    def test_rate_in_minute_words(self):
        self.append("plan/README.md", "\nنرخ جستجو ۹۹۹ در دقیقه است.\n")
        self.assert_red("rate-value")

    def test_rate_per_min_latin(self):
        self.append("plan/README.md", "\nنرخ جستجو 999/min است.\n")
        self.assert_red("rate-value")

    def test_visual_width_equals_form(self):
        self.append("plan/README.md", "\nbaseline با width=999 گرفته می‌شود.\n")
        self.assert_red("visual-width")

    def test_critical_triage_drift_in_readme(self):
        self.replace("plan/README.md", "۲۹۰ حیاتی لانچ", "۲۹۱ حیاتی لانچ")
        self.assert_red("۱-رانش README")

    # ---- manifest بصری: اسکیمای کامل 00/06 §5 ----
    def valid_manifest_cells(self):
        # مقادیر حاکم از ماتریس صفحه/حالت و نگاشت اسلاگ خود اسکریپت می‌آید
        # (دور اصلاح ۳): page/state و سلکتور دلخواه معتبر نیست.
        import importlib.util
        spec = importlib.util.spec_from_file_location("plan_consistency", SCRIPT)
        checker = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(checker)
        doc = (self.tmp / "plan/00/page-state-matrix.md").read_text(encoding="utf-8")
        widths = {"A": [1440, 1160, 960, 959, 730, 650, 390, 364, 320],
                  "D": [1440, 1160, 960], "M": [959, 730, 650, 390, 364, 320]}
        cells = []
        for line in doc.splitlines():
            if not line.startswith("| `V-"):
                continue
            row = [c.strip() for c in line.strip().strip("|").split("|")]
            assert len(row) == 9, row
            cid = row[0].strip("` ")
            page, state = checker.visual_page_state(row[1], row[2])
            anchor = row[3].strip("` ")
            selector = row[4].strip("` ")
            for w in widths[cid[2]]:
                cells.append({
                    "id": cid, "page": page, "state": state, "anchor": anchor,
                    "anchor_selector": selector,
                    "width": w, "file": f"{page}--{state}--{anchor}--{w}.png",
                    "template_hash": "a" * 64, "reference_hash": "b" * 64,
                    "fixture_hash": "c" * 64, "browser_version": "160.0.8195.19",
                    "dpr": 1,
                    **checker.visual_cell_governing(anchor, w),
                })
        assert len(cells) == 567, len(cells)
        return cells

    def write_manifest(self, cells, name="manifest.json", create_files=True):
        d = self.tmp / "tests/visual"
        d.mkdir(parents=True, exist_ok=True)
        (d / name).write_text(json.dumps({"cells": cells}), encoding="utf-8")
        if create_files:
            for c in cells:
                (d / c["file"]).write_bytes(b"\x89PNG\r\n\x1a\n" + b"0" * 16)

    def test_valid_visual_manifest_is_green(self):
        self.write_manifest(self.valid_manifest_cells())
        self.assert_green()

    def test_manifest_duplicate_filename(self):
        cells = self.valid_manifest_cells()
        cells[1]["file"] = cells[0]["file"]
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_missing_hash(self):
        cells = self.valid_manifest_cells()
        del cells[0]["fixture_hash"]
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_wrong_dpr(self):
        cells = self.valid_manifest_cells()
        cells[0]["dpr"] = 2
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_missing_page_state(self):
        cells = self.valid_manifest_cells()
        del cells[0]["page"]
        del cells[0]["state"]
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_missing_lazy_sticky_scroll(self):
        cells = self.valid_manifest_cells()
        for f in ("lazy_load_trigger", "sticky_state", "scroll_pad_top"):
            del cells[0][f]
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_duplicate_cell_incomplete_set(self):
        cells = self.valid_manifest_cells()
        cells[1] = dict(cells[0])
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_stray_name_escapes_nothing(self):
        self.write_manifest(self.valid_manifest_cells(), name="visual-manifest.json")
        self.assert_red("مسیر قطعی")

    # ---- دور اصلاح ۳: فرارهای جهش ممیزی QA/SEO ----
    def test_unrelated_negation_after_conjunction_does_not_exempt(self):
        self.append("plan/README.md",
                    "\nشمارنده دوم فعال است و این حکم ممنوع نیست.\n")
        self.assert_red("second-counter")

    def test_font_size_without_cap_word_is_budget_reprint(self):
        self.append("plan/README.md", "\nفونت 999KB است.\n")
        self.assert_red("budget")

    def test_wrong_budget_number_with_readme_ref_is_red(self):
        self.append("plan/README.md",
                    "\nLCP برابر 9999ms طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_governing_budget_number_with_readme_ref_stays_green(self):
        # ۴۰۰ms مقدار حاکم ردیف خانه README §۷ است؛ ارجاع با عدد درست سبز است
        self.append("plan/README.md",
                    "\nTTFB برابر ۴۰۰ms طبق README §۷ است.\n")
        self.assert_green()

    def test_per_page_four_digit_cap_is_red(self):
        self.append("plan/README.md", "\nper_page=9999 است.\n")
        self.assert_red("per_page-cap")

    def test_limit_four_digit_cap_is_red(self):
        self.append("plan/README.md", "\nlimit=9999 است.\n")
        self.assert_red("limit-cap")

    def test_rate_times_per_minute_is_red(self):
        self.append("plan/README.md", "\nنرخ 999 بار در دقیقه است.\n")
        self.assert_red("rate-value")

    def test_screenshot_width_word_form_is_red(self):
        self.append("plan/README.md", "\nعرض اسکرین‌شات 999 است.\n")
        self.assert_red("visual-width")

    def test_js_css_cap_without_gzip_mark_is_red(self):
        self.append("plan/README.md", "\nJS قالب ≤ ۲۰KB و CSS مسیر ≤ ۱۷KB است.\n")
        self.assert_red("budget")

    def test_db_query_cap_form_is_red(self):
        self.append("plan/README.md", "\nDB ≤ ۶۰ کوئری است.\n")
        self.assert_red("budget")

    def test_total_weight_without_cap_word_is_red(self):
        self.append("plan/README.md", "\nوزن کل بار اول ۹۰۰KB است.\n")
        self.assert_red("budget")

    def test_budget_json_cap_keys_are_red(self):
        p = self.tmp / "plan/00/assets-manifest.json"
        data = json.loads(p.read_text(encoding="utf-8"))
        data["assets"][0]["delivery"]["lcp_cap_bytes"] = 204800
        data["assets"][0]["delivery"]["font_cap_kb"] = 128
        p.write_text(json.dumps(data, ensure_ascii=False), encoding="utf-8")
        self.assert_red("budget-json")

    def test_allowlist_future_capability_mention_is_red(self):
        self.append("plan/README.md", "\nماتریس capability تازه‌ای اینجا تعریف می‌شود.\n")
        self.assert_red("capability-matrix-mention")

    def test_allowlist_future_stale_cell_count_is_red(self):
        self.append("plan/ORCHESTRATOR-LOG.md", "\nجمع تازه ۵۳۴ سلول است.\n")
        self.assert_red("۸-سلول")

    def test_allowlist_future_subtotal_mention_is_red(self):
        self.append("plan/00/page-state-matrix.md", "\nزیرجمع تازه 513 سلول است.\n")
        self.assert_red("۸-سلول")

    def test_allowlist_new_line_with_fingerprint_substring_is_red(self):
        # Audit r3 QA: substring fingerprint let a NEW line carrying both
        # the forbidden pattern and the fingerprint substring pass. The
        # full-line hash must reject it (README capability entry).
        self.append("plan/README.md",
                    "\nمدل تهدید، ماتریس capability، nonce/CSRF و یک ماتریس "
                    "capability تازه همین‌جا تعریف می‌شود.\n")
        self.assert_red("capability-matrix-mention")

    def test_allowlist_mutated_allowlisted_line_is_red(self):
        # Editing an allowlisted line (even appending a word) changes its
        # full-line hash; exemption lapses until hashes are regenerated
        # and reviewed (scripts/refresh-allowlist-hashes.py).
        rel = "plan/phase1-execution/audit-round-2/seo-perf.md"
        p = self.tmp / rel
        lines = p.read_text(encoding="utf-8").splitlines()
        for i, line in enumerate(lines):
            if "سقف ۴۰ درخواست" in line:
                lines[i] = line + " و سقف تازه LCP برابر 9999ms است."
                break
        else:
            self.fail("allowlisted seo-perf line not found")
        p.write_text("\n".join(lines) + "\n", encoding="utf-8")
        self.assert_red("budget")

    def test_allowlist_new_budget_line_in_audit_report_is_red(self):
        # Same weakness on the newest (round-3) allowlist entry: a fresh
        # budget line reusing a locator substring is not exempt.
        self.append("plan/phase1-execution/audit-round-3/seo-perf.md",
                    "\nسقف تازه: LCP حداکثر 9999ms و gzip حداکثر 999KB است.\n")
        self.assert_red("budget")

    def test_manifest_wrong_page_state_is_red(self):
        cells = self.valid_manifest_cells()
        cells[0]["page"] = "any-slug"
        cells[0]["state"] = "whatever"
        cells[0]["file"] = "any-slug--whatever--top--1440.png"
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_wrong_browser_version_is_red(self):
        cells = self.valid_manifest_cells()
        for c in cells:
            c["browser_version"] = "999.0.0.0"
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_wrong_scroll_pad_is_red(self):
        cells = self.valid_manifest_cells()
        cells[10]["scroll_pad_top"] = 999
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_wrong_lazy_sticky_is_red(self):
        cells = self.valid_manifest_cells()
        cells[10]["lazy_load_trigger"] = "whenever"
        cells[10]["sticky_state"] = "floating"
        self.write_manifest(cells)
        self.assert_red("۶-manifest")

    def test_manifest_missing_file_on_disk_is_red(self):
        cells = self.valid_manifest_cells()
        self.write_manifest(cells, create_files=False)
        self.assert_red("روی دیسک نیست")

    def test_manifest_stray_outside_tests_is_red(self):
        (self.tmp / "visual-manifest.json").write_text(
            json.dumps({"cells": self.valid_manifest_cells()}), encoding="utf-8")
        self.assert_red("مسیر قطعی")

    # ---- دور اصلاح ۴: فرارهای بودجه ممیزی SEO دور ۴ ----
    def test_budget_metric_bound_lcp_with_ttfb_number_is_red(self):
        # ۴۰۰ms سقف TTFB خانه است، نه LCP؛ ارجاع README §۷ نجاتش نمی‌دهد
        self.append("plan/README.md",
                    "\nLCP برابر ۴۰۰ms طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_metric_bound_font_with_js_number_is_red(self):
        # ۲۰KB سقف JS خانه است، نه فونت (۱۲۸KB)
        self.append("plan/README.md",
                    "\nفونت ۲۰KB طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_metric_bound_swapped_js_css_is_red(self):
        # ۲۰KB برای CSS هیچ ردیفی نیست، هرچند برای JS هست
        self.append("plan/README.md",
                    "\nJS قالب ۱۷KB و CSS مسیر ۲۰KB طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_metric_bound_correct_numbers_stay_green(self):
        self.append("plan/README.md",
                    "\nTTFB برابر ۴۰۰ms طبق README §۷ است.\n"
                    "فونت ۱۲۸KiB طبق README §۷ است.\n"
                    "LCP برابر ۲٫۰s طبق README §۷ است.\n"
                    "DB حداکثر ۶۰ کوئری طبق README §۷ است.\n"
                    "CLS برابر ۰٫۰۵ طبق README §۷ است.\n")
        self.assert_green()

    def test_budget_db_query_count_with_ref_wrong_is_red(self):
        self.append("plan/README.md",
                    "\nDB حداکثر ۹۹ کوئری طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_cls_with_ref_wrong_is_red(self):
        self.append("plan/README.md",
                    "\nCLS برابر ۰٫۵ طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_js_max_form_is_red(self):
        self.append("plan/README.md", "\nJS قالب حداکثر 20KB است.\n")
        self.assert_red("budget")

    def test_css_max_form_is_red(self):
        self.append("plan/README.md", "\nCSS مسیر حداکثر ۱۷KB است.\n")
        self.assert_red("budget")

    def test_db_max_form_is_red(self):
        self.append("plan/README.md", "\nDB حداکثر ۶۰ کوئری است.\n")
        self.assert_red("budget")

    def test_js_maximum_english_form_is_red(self):
        self.append("plan/README.md", "\nJS maximum 20KB.\n")
        self.assert_red("budget")

    def test_budget_semicolon_split_is_red(self):
        self.append("plan/README.md", "\nفونت قالب؛ 999KB است.\n")
        self.assert_red("budget")

    def test_budget_semicolon_split_wrong_metric_with_ref_is_red(self):
        self.append("plan/README.md",
                    "\nLCP؛ ۴۰۰ms طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_kib_unit_is_red(self):
        self.append("plan/README.md", "\nفونت 999KiB است.\n")
        self.assert_red("budget")

    def test_budget_seconds_unit_is_red(self):
        self.append("plan/README.md", "\nLCP حداکثر 9 seconds است.\n")
        self.assert_red("budget")

    def test_budget_seconds_with_ref_wrong_is_red(self):
        self.append("plan/README.md",
                    "\nLCP برابر 9 seconds طبق README §۷ است.\n")
        self.assert_red("budget")

    # ---- دور اصلاح ۵: چهار فرار بودجه ممیزی QA دور ۵ بند ۳ ----
    def test_budget_persian_word_number_unit_is_red(self):
        self.append("plan/README.md",
                    "\nJS قالب حداکثر بیست کیلوبایت است.\n")
        self.assert_red("budget")

    def test_budget_spelled_kilobytes_is_red(self):
        self.append("plan/README.md",
                    "\nJS budget is 20 kilobytes.\n")
        self.assert_red("budget")

    def test_budget_maximum_distant_from_metric_is_red(self):
        self.append("plan/README.md",
                    "\nحداکثر وزن JS قالب 20KB است.\n")
        self.assert_red("budget")

    def test_budget_bytes_unit_js_is_red(self):
        self.append("plan/README.md",
                    "\nJS قالب ≤ 20000 bytes است.\n")
        self.assert_red("budget")

    def test_budget_word_number_governing_with_ref_stays_green(self):
        # بیست کیلوبایت همان سقف حاکم JS خانه است؛ ارجاع با عدد درست سبز است
        self.append("plan/README.md",
                    "\nJS قالب بیست کیلوبایت طبق README §۷ است.\n")
        self.assert_green()

    def test_budget_word_number_wrong_with_ref_is_red(self):
        self.append("plan/README.md",
                    "\nJS قالب سی کیلوبایت طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_route_bound_wrong_route_number_is_red(self):
        # ۲۲KB سقف JS فروشگاه است، نه خانه (۲۰KB)؛ ارجاع نجاتش نمی‌دهد
        self.append("plan/README.md",
                    "\nJS خانه ۲۲KB طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_route_bound_correct_route_number_stays_green(self):
        self.append("plan/README.md",
                    "\nJS خانه ۲۰KB طبق README §۷ است.\n"
                    "CSS پنل کلاسیک ۱۰KB طبق README §۷ است.\n")
        self.assert_green()

    # ---- اصلاح دور ۶: دو فرار بودجه ممیزی QA دور ۶ ----
    def test_budget_javascript_word_number_is_red(self):
        # عین جهش خصمانه QA: متریک انگلیسی کامل + عدد واژه‌ای
        self.append("plan/README.md",
                    "\nJavaScript bundle cap: twenty kilobytes.\n")
        self.assert_red("budget")

    def test_budget_javascript_word_number_governing_with_ref_stays_green(self):
        # بیست کیلوبایت سقف حاکم JS خانه است؛ ارجاع با عدد درست سبز است و
        # طرح کوچک‌نویس javascript: و «256gb» بازنده برخورد بودجه نیستند
        self.append("plan/README.md",
                    "\nJavaScript bundle cap: twenty kilobytes "
                    "طبق README §۷ است.\n"
                    "طرح `javascript:` در لینک رد می‌شود و حجم فایل "
                    "واردات ۲MB است.\n"
                    "نام قدیمی `attr_storage=256gb` پارامتر کانونی نیست.\n")
        self.assert_green()

    def test_budget_javascript_word_number_wrong_with_ref_is_red(self):
        # سی کیلوبایت سقف هیچ ردیف JS نیست؛ ارجاع نجاتش نمی‌دهد
        self.append("plan/README.md",
                    "\nJavaScript bundle cap: thirty kilobytes "
                    "طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_budget_lowercase_kb_unit_is_red(self):
        # عین جهش خصمانه QA: واحد kB با k کوچک
        self.append("plan/README.md", "\nJS cap is 20kB.\n")
        self.assert_red("budget")

    def test_budget_lowercase_kb_governing_with_ref_stays_green(self):
        # 20kB همان سقف حاکم JS خانه است؛ ارجاع با عدد درست سبز است
        self.append("plan/README.md",
                    "\nJS خانه 20kB طبق README §۷ است.\n")
        self.assert_green()

    def test_budget_lowercase_kb_wrong_route_with_ref_is_red(self):
        # 22kB سقف JS فروشگاه است، نه خانه؛ ارجاع نجاتش نمی‌دهد
        self.append("plan/README.md",
                    "\nJS خانه 22kB طبق README §۷ است.\n")
        self.assert_red("budget")

    def test_adr_partial_superseded_and_hash_scope(self):
        # اصلاح دور ۵ (معمار): ADR-020/021 فقط بند CPM جزئی جایگزین شده‌اند
        # و خروجی نباید آن‌ها را کامل جایگزین‌شده بشمارد؛ هش ابزار را هم
        # می‌گیرد و لاگ ضربان BUILD-STATE هش را کهنه نمی‌کند.
        import re as _re
        code, out = self.run_script()
        self.assertEqual(code, 0, out[-2000:])
        self.assertIn("جایگزین‌شده جزئی", out)
        self.assertIn("ADR-020 (فقط بند CPM)", out)
        self.assertIn("ADR-021 (فقط بند CPM)", out)
        self.assertNotIn("جایگزین‌شده کامل: ADR-003، ADR-020", out)
        hash_re = _re.compile(r"بیرون‌اند\): `([0-9a-f]{64})`")
        h1 = hash_re.search(out).group(1)
        self.append("plan/BUILD-STATE.md",
                    "\n- heartbeat آزمایشی اصلاح دور ۵\n")
        code, out = self.run_script()
        self.assertEqual(code, 0, out[-2000:])
        self.assertEqual(hash_re.search(out).group(1), h1)
        wf = self.tmp / ".github/workflows"
        wf.mkdir(parents=True)
        (wf / "plan-consistency.yml").write_text("name: x\n", encoding="utf-8")
        code, out = self.run_script()
        self.assertEqual(code, 0, out[-2000:])
        self.assertNotEqual(hash_re.search(out).group(1), h1)


if __name__ == "__main__":
    unittest.main()
