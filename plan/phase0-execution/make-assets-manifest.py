#!/usr/bin/env python3
"""JS-P0-T01 probe evidence: build plan/00/assets-manifest.json from refrence/.

Reads (never writes) refrence/public/store/*.webp (expected 23) and
refrence/public/images/* (expected 10). For each asset records path,
destination per plan 00/01 section 1, sha256, byte size, pixel dimensions
(if readable via Pillow), usage group from 00/01 section 1, and direct
references found in refrence/src (exact filename, or art:/image: key).
Exits non-zero if counts differ from 23+10=33.
Usage: python3 plan/phase0-execution/make-assets-manifest.py [--check]
  --check: verify existing manifest hashes/counts without rewriting.
"""
import hashlib
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
STORE = ROOT / "refrence" / "public" / "store"
IMAGES = ROOT / "refrence" / "public" / "images"
SRC = ROOT / "refrence" / "src"
OUT = ROOT / "plan" / "00" / "assets-manifest.json"

# Usage groups verbatim from plan/00-discovery-and-architecture/01 section 1.
BANNERS = {"studio", "air", "galaxy", "phones", "max", "ultra"}
ORBS = {"orange", "graphite", "buds", "speaker", "battery", "plug", "cord",
        "blue", "lilac", "sage", "sky", "tower", "midnight", "redmi",
        "note", "a57"}


def usage(path: Path) -> str:
    stem = path.stem
    if path.parent == STORE:
        if stem in BANNERS:
            return "بنر استودیویی (00/01 §۱) ← assets/images/store/"
        if stem in ORBS:
            return "گوی/کارت دسته (00/01 §۱) ← assets/images/store/"
        if stem == "gear":
            return "تماس (00/01 §۱) ← assets/images/store/"
        return "store webp (00/01 §۱) ← assets/images/store/"
    return "fallback (00/01 §۱) ← اصل در assets-src/fallbacks/ (بیرون بسته)، مشتق در assets/images/fallbacks/"


# Delivery contract (fix round 1, audit UX #6 / SEO #3): originals are copied
# byte-for-byte as archive only and are NEVER served directly when they exceed
# the README section 7 LCP image cap; served files are WebP derivatives with a
# distinct name (ADR in plan 00/01 section 1). Mapping/alt/crop per asset:
FALLBACK_CONTRACT = {
    "product-iphone": ("fallback محصول آیفون", "دسته/برند آیفون", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-samsung": ("fallback محصول سامسونگ", "دسته/برند سامسونگ", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-xiaomi": ("fallback محصول شیائومی", "دسته/برند شیائومی", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-watch": ("fallback ساعت هوشمند", "دسته ساعت/پوشیدنی", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-buds": ("fallback هندزفری/بادز", "دسته صدا/هندزفری", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-laptop": ("fallback لپ‌تاپ", "دسته لپ‌تاپ/کامپیوتر", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "product-powerbank": ("fallback پاوربانک", "دسته پاوربانک/شارژ", "نام محصول + «تصویر نمایشی»", "1:1 contain روی پس‌زمینه روشن"),
    "category-tech": ("fallback عمومی دسته/نامشخص", "دسته بدون نگاشت و محصول بدون دسته مشخص", "نام دسته + «تصویر نمایشی»", "3:2 cover مرکز"),
    "hero-phones": ("fallback هیرو", "هیرو بدون تصویر فروشنده", "تزئینی: alt خالی (عنوان هیرو متن است)", "3:2 cover مرکز، نقطه کانونی وسط"),
    "pro-studio": ("fallback بنر استودیویی", "بنر/استودیو بدون تصویر فروشنده", "تزئینی: alt خالی", "3:2 cover مرکز"),
}
# Encoder pin (fix round 2): sharp 0.35.6 exact in package-lock.json
# (libvips 8.18.8 / libwebp 1.6.0), effort 6; builder
# scripts/build-image-derivatives.mjs (owner JS-P1-T27). The LCP byte cap is
# NOT reprinted here or in the manifest: single source is README section 7
# and the builder parses it from there.
ENCODER = {"name": "sharp", "version": "0.35.6", "format": "webp", "effort": 6,
           "quality_ladder": [82, 76, 70, 64, 58],
           "builder": "scripts/build-image-derivatives.mjs"}
BUDGET_REF = "README §۷ (ردیف وزن تصویر و داده بار اول؛ عدد فقط همان‌جا)"
QUALITY_LADDER = (
    "انکودر WebP lossy پین‌شده (sharp در package-lock.json، effort 6) با حذف فراداده؛ "
    "کیفیت آغازین 82؛ اگر مشتق نقش LCP از سقف README §۷ رد شد، به‌ترتیب کیفیت 76، 70، 64، 58 "
    "در همان عرض و کیفیت انتخاب‌شده در خروجی بیلد ثبت می‌شود؛ باز هم رد شد یعنی گیت قرمز و "
    "ADR مالک (عرض نمایشی کمتر یا سقف تازه در README §۷)، نه سرو اصل، نه upscale و نه کیفیت زیر 58"
)
DERIVATIVE = {
    "served_original": False,
    "derivative_format": "webp",
    "derivative_widths": [320, 640, 960],
    "derivative_name": "{stem}-{width}.webp",
    "derivative_destination": "assets/images/fallbacks/{stem}-{width}.webp",
    "encoder": ENCODER,
    "budget_ref": BUDGET_REF,
    "quality_ladder": QUALITY_LADDER,
    "rule": "اصل بایت‌به‌بایت در assets-src/fallbacks/ بیرون بسته قالب آرشیو است و روی وب قابل دسترسی نیست؛ فقط مشتق WebP با نام جدا از assets/images/fallbacks/ سرو می‌شود (00/01 §۱)",
}
# Per-file studio contract from actual reference usage (catalog.ts category
# art, home.tsx hero/quick-categories/side-banners/decision links,
# navigation.ts megamenu features, service.tsx contact, source-catalog.ts
# product fallback). Tuple: (role, category_mapping, alt_rule, crop).
# Mapping is the DEFAULT preset for that category/slot; the seller may pick
# another preset key in the panel (00/01 section 1), it is not a lock.
_ORB = "object-fit: contain در گوی دسته/کارت خانواده؛ نمایش بزرگ‌تر از عرض ذاتی ممنوع (01/02 §۸)"
_DECOR = "تزئینی: alt خالی (نام دسته/عنوان کنار تصویر متن است)"
STUDIO_CONTRACT = {
    "a57": ("گوی/کارت دسته گوشی‌های آنر، نوکیا، اوپو و ناتینگ", "دسته‌های honor-phone، nokia-phone، oppo، nothing (art پیش‌فرض catalog.ts)", _DECOR, _ORB),
    "air": ("اسلاید ۲ هیرو (مک‌بوک ایر) + گوی دسته مک‌بوک + پروموی مگامنو مک‌بوک", "دسته apple-macbook؛ اسلاید هیرو مک‌بوک ایر", "alt اسلاید هیرو: «مک‌بوک ایر اپل»؛ در گوی/پرومو تزئینی", "object-fit: contain در اسلاید هیرو (slide-air) و گوی؛ بزرگ‌تر از عرض ذاتی 614px ممنوع"),
    "battery": ("گوی دسته پاوربانک", "میانبر پاوربانک زیر janebi (quickCategories خانه)", _DECOR, _ORB),
    "blue": ("گوی دسته گوشی کارکرده + پروموی مگامنو گوشی کارکرده", "دسته stock", _DECOR, _ORB),
    "buds": ("گوی دسته هدفون و هندزفری + fallback محصول دسته صدا", "دسته handsf؛ fallback محصول handsf در source-catalog", _DECOR, _ORB + "؛ در کارت محصول هم contain"),
    "cord": ("گوی دسته فلش و مموری + لایه روی گوی کابل و شارژر", "دسته ramm؛ overlay گوی plug در خانه", _DECOR, "object-fit: contain؛ به‌صورت لایه مطلق روی گوی plug هم contain؛ بزرگ‌تر از عرض ذاتی 223px ممنوع"),
    "galaxy": ("اسلاید ۳ هیرو (سامسونگ) + گوی دسته سامسونگ و هم‌خانواده‌ها + تصویر بنر تصمیم قیمت", "دسته‌های samsung-phone، lg-phone، daria، wiko، used-samsung", "alt اسلاید هیرو: «گلکسی اولترا با قلم هوشمند»؛ در گوی/بنر تصمیم تزئینی", "object-fit: contain در اسلاید هیرو (slide-galaxy)، گوی و بنر تصمیم؛ بزرگ‌تر از عرض ذاتی ممنوع"),
    "gear": ("تصویر برگه تماس (کنار نشانی فروشگاه)", "برگه تماس؛ دسته ندارد و preset دسته نیست", _DECOR, "object-fit: cover در قاب تماس (contact-location، نسبت ذاتی 700×467≈3:2)؛ برش فقط از لبه‌ها، سوژه وسط"),
    "graphite": ("گوی دسته ساعت هوشمند", "دسته watch", _DECOR, _ORB),
    "lilac": ("گوی دسته گارد و گلس + تصویر بنر تصمیم مقایسه", "دسته guard؛ بنر تصمیم مقایسه خانه", _DECOR, _ORB + "؛ در بنر تصمیم هم contain"),
    "max": ("بنر کناری هیرو (هدفون و هندزفری) + گوی/کارت دسته لوازم جانبی", "بنر کناری handsf؛ دسته janebi (art پیش‌فرض catalog.ts)", _DECOR, "object-fit: contain در بنر کناری (ad-image، با چرخش نمایشی CSS) و کارت خانواده؛ بزرگ‌تر از عرض ذاتی 461px ممنوع"),
    "midnight": ("گوی دسته گوشی اپل + art پیش‌فرض fallback محصول بی‌دسته مشخص", "دسته apple-phone؛ پیش‌فرض source-catalog وقتی دسته art ندارد", _DECOR, _ORB),
    "note": ("گوی/کارت دسته موتورولا، هواوی و شیائومی کارکرده", "دسته‌های motorola، huawei-phone، used-xiaomi", _DECOR, _ORB),
    "orange": ("گوی دسته گوشی موبایل + پروموی مگامنو گوشی موبایل", "دسته mobile-phone", _DECOR, _ORB),
    "phones": ("اسلاید ۴ هیرو (مقایسه هوشمند)", "اسلاید هیروی مقایسه؛ دسته ندارد", "alt اسلاید هیرو: «گوشی‌های هوشمند در کنار هم»", "object-fit: cover با object-position: center 52% و ماسک محو لبه (slide-phones)؛ فقط در قاب هیرو"),
    "plug": ("گوی دسته کابل و شارژر + fallback محصول همان دسته", "دسته kabl؛ fallback محصول kabl در source-catalog", _DECOR, _ORB + "؛ لایه cord روی آن می‌نشیند"),
    "redmi": ("گوی/کارت دسته گوشی شیائومی", "دسته xiaomi-phone", _DECOR, _ORB),
    "sage": ("گوی/کارت دسته آیفون کارکرده + تصویر بنر تصمیم مقایسه", "دسته used-iphone؛ بنر تصمیم مقایسه خانه", _DECOR, _ORB + "؛ در بنر تصمیم هم contain"),
    "sky": ("fallback محصول مک‌بوک (کارت محصول)", "دسته apple-macbook در source-catalog؛ گوی دسته نیست", "نام محصول + «تصویر نمایشی» در کارت محصول", "object-fit: contain در کارت محصول؛ عرض ذاتی 350px و نمایش بزرگ‌تر از آن ممنوع"),
    "speaker": ("گوی دسته اسپیکر", "دسته speaker", _DECOR, "object-fit: contain در گوی؛ فایل پهن و کوتاه است (320×109) و عرض نمایشی از 320px و ارتفاع قاب گوی بیشتر نمی‌شود"),
    "studio": ("اسلاید ۱ هیرو (آیفون ۱۷ پرو مکس)، بنر بزرگ تمام‌قاب هیرو", "اسلاید هیروی آیفون ۱۷؛ دسته ندارد و preset دسته نیست", "alt اسلاید هیرو: «آیفون‌های سری ۱۷ پرو به رنگ نقره‌ای و سرمه‌ای»", "object-fit: cover با object-position: 36% center در قاب هیرو؛ اصل 2090px سرو نمی‌شود و مشتق عرضی می‌گیرد (delivery)"),
    "tower": ("fallback محصول اسپیکر (کارت محصول)", "دسته speaker در source-catalog؛ گوی دسته نیست (گوی speaker.webp است)", "نام محصول + «تصویر نمایشی» در کارت محصول", "object-fit: contain در کارت محصول؛ بزرگ‌تر از عرض ذاتی 110px ممنوع"),
    "ultra": ("بنر کناری هیرو (ساعت هوشمند) + پروموی مگامنو لوازم جانبی", "بنر کناری watch؛ پروموی بخش gear مگامنو", _DECOR, "object-fit: contain در بنر کناری (ad-image، با چرخش نمایشی CSS) و پرومو؛ بزرگ‌تر از عرض ذاتی 469px ممنوع"),
}
STUDIO_DERIVATIVE = {
    "served_original": False,
    "derivative_format": "webp",
    "derivative_widths": [640, 960, 1280, 1920],
    "derivative_name": "studio-{width}.webp",
    "derivative_destination": "assets/images/store/studio-{width}.webp",
    "encoder": ENCODER,
    "budget_ref": BUDGET_REF,
    "quality_ladder": QUALITY_LADDER,
    "rule": "اصل studio.webp (2090px) فقط آرشیو بایت‌به‌بایت در assets-src/store/ بیرون بسته قالب است و روی وب قابل دسترسی نیست؛ نسخه سرو‌شده مشتق عرضی با نام جدا و srcset/sizes هیروست (01/02 §۸) و مشتق نقش LCP زیر سقف README §۷ است",
}

def contract_fields(path: Path) -> dict:
    if path.parent == IMAGES:
        role, mapping, alt, crop = FALLBACK_CONTRACT[path.stem]
        return {"role": role, "category_mapping": mapping, "alt_rule": alt,
                "crop": crop, "delivery": DERIVATIVE,
                "unreferenced_in_reference": None}  # filled by caller from references
    role, mapping, alt, crop = STUDIO_CONTRACT[path.stem]
    delivery = STUDIO_DERIVATIVE if path.stem == "studio" else {
        "served_original": True,
        "rule": "webp استودیویی عیناً سرو می‌شود؛ سقف LCP README §۷ همچنان گیت است"}
    return {"role": role, "category_mapping": mapping, "alt_rule": alt,
            "crop": crop, "delivery": delivery,
            "unreferenced_in_reference": None}

def references(path: Path) -> list:
    stem = re.escape(path.stem)
    pats = [re.compile(re.escape(path.name)),
            re.compile(r"(?:art|image):\s*'" + stem + r"'"),
            re.compile(r",\s*'" + stem + r"'\]")]
    hits = []
    for f in sorted(SRC.rglob("*")):
        if f.suffix not in {".ts", ".tsx", ".css"} or not f.is_file():
            continue
        for i, line in enumerate(f.read_text(encoding="utf-8", errors="replace").splitlines(), 1):
            if any(p.search(line) for p in pats):
                hits.append(f"{f.relative_to(ROOT)}:{i}")
    return hits


def dimensions(path: Path):
    try:
        from PIL import Image
        with Image.open(path) as im:
            return im.width, im.height, im.format
    except Exception:
        return None, None, None


def build() -> dict:
    store = sorted(STORE.glob("*.webp"))
    images = sorted(p for p in IMAGES.iterdir() if p.is_file())
    assert len(store) == 23, f"store webp count {len(store)} != 23"
    assert len(images) == 10, f"images count {len(images)} != 10"
    assets = []
    for p in store + images:
        data = p.read_bytes()
        w, h, fmt = dimensions(p)
        if p.parent == IMAGES:
            dest_dir = "assets-src/fallbacks"
        elif p.stem == "studio":
            dest_dir = "assets-src/store"
        else:
            dest_dir = "assets/images/store"
        assets.append({
            "path": str(p.relative_to(ROOT)),
            "destination": f"{dest_dir}/{p.name}",
            "sha256": hashlib.sha256(data).hexdigest(),
            "bytes": len(data),
            "width": w,
            "height": h,
            "format": fmt,
            "usage": usage(p),
            "references": references(p),
            **contract_fields(p),
        })
        assets[-1]["unreferenced_in_reference"] = not assets[-1]["references"]
    return {
        "task": "JS-P0-T01",
        "source": "refrence/public/store/*.webp + refrence/public/images/*",
        "counts": {"store_webp": len(store), "images": len(images), "total": len(assets)},
        "assets": assets,
    }


def main() -> int:
    manifest = build()
    if "--check" in sys.argv:
        existing = json.loads(OUT.read_text(encoding="utf-8"))
        ok = existing == manifest
        print(f"check: counts={manifest['counts']} manifest_matches={ok}")
        return 0 if ok else 1
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(json.dumps(manifest, ensure_ascii=False, indent=1) + "\n", encoding="utf-8")
    print(f"wrote {OUT.relative_to(ROOT)} counts={manifest['counts']}")
    for a in manifest["assets"]:
        print(f"{a['path']} {a['width']}x{a['height']} {a['bytes']}B refs={len(a['references'])} sha256={a['sha256'][:12]}…")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
