#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
بازتولید tasks.json از جدول‌های تسک فاز ۰ (اسناد 00/01 تا 00/08).
اجرا: python3 plan/phase0-execution/make-tasks-json.py [--root <repo>]
tasks.json نمایه مشتق است، نه سند حاکم؛ plan-consistency کهنگی‌اش را
سلول‌به‌سلول با جدول تسک مقابله و قرمز می‌کند (اصلاح دور ۲).
"""
import argparse, importlib.util, json
from pathlib import Path

def main():
    ap = argparse.ArgumentParser(); ap.add_argument("--root", default=".")
    root = Path(ap.parse_args().root).resolve()
    spec = importlib.util.spec_from_file_location(
        "pc", root / "plan/phase0-execution/plan-consistency.py")
    pc = importlib.util.module_from_spec(spec); spec.loader.exec_module(pc)
    tasks, orphans, mism, _ = pc.parse_tasks(root / "plan")
    if orphans or mism:
        raise SystemExit(f"ردیف یتیم/ناهم‌شمار: {orphans} {mism}")
    out = {t["id"]: {"file": t["file"], "cells": t["cells"]}
           for t in sorted((t for t in tasks if t["phase"] == 0),
                           key=lambda t: t["num"])}
    dest = root / "plan/phase0-execution/tasks.json"
    dest.write_text(json.dumps(out, ensure_ascii=False, indent=1) + "\n",
                    encoding="utf-8")
    print(f"{dest}: {len(out)} تسک فاز ۰")

if __name__ == "__main__":
    main()
