#!/usr/bin/env python3
"""
Smart PDF layout extraction & Thai text normalization helper for PdfToWord.

Commands:
  prepare <input_path> <output_dir>   Extract formatted digital text/tables or render 300-DPI PNGs
  normalize [--layout]                Normalize Thai characters (and optionally format OCR layout)
"""

import json
import os
import re
import statistics
import sys
from pathlib import Path

if hasattr(sys.stdout, "reconfigure"):
    sys.stdout.reconfigure(encoding="utf-8")
if hasattr(sys.stderr, "reconfigure"):
    sys.stderr.reconfigure(encoding="utf-8")
if hasattr(sys.stdin, "reconfigure"):
    sys.stdin.reconfigure(encoding="utf-8")

try:
    from pythainlp.util import normalize as thai_normalize
except Exception:
    thai_normalize = None


def normalize_thai_text(text: str) -> str:
    if not text:
        return ""
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    text = re.sub(r"[\u200b\u200c\u200d\ufeff]", "", text)
    if thai_normalize is not None:
        lines = [thai_normalize(line) if line.strip() else "" for line in text.split("\n")]
        text = "\n".join(lines)
    text = text.replace("\u0e4d\u0e32", "\u0e33")
    text = re.sub(r"[ \t]{3,}", "  ", text)
    text = re.sub(r"\n{4,}", "\n\n\n", text)
    return text.strip()


def format_ocr_layout(text: str) -> str:
    """Clean broken OCR line wraps and tag obvious Thai official document headings/lists."""
    text = normalize_thai_text(text)
    if not text:
        return ""

    pages = re.split(r"\n\s*---\s*\n", text)
    formatted_pages: list[str] = []

    for page_text in pages:
        raw_lines = page_text.split("\n")
        out_lines: list[str] = []
        paragraph_buf: list[str] = []

        def flush_paragraph():
            if not paragraph_buf:
                return
            joined = " ".join(part.strip() for part in paragraph_buf if part.strip())
            # Remove artificial space between Thai characters introduced by line-join
            joined = re.sub(r"([\u0e00-\u0e7f])\s+([\u0e00-\u0e7f])", r"\1\2", joined)
            out_lines.append(joined)
            paragraph_buf.clear()

        for raw in raw_lines:
            line = raw.strip()
            if not line:
                flush_paragraph()
                if out_lines and out_lines[-1] != "":
                    out_lines.append("")
                continue

            # Keep Markdown headings, lists, tables, and explicit tags intact
            is_heading = bool(re.match(r"^#{1,3}\s+", line))
            is_list = bool(re.match(r"^([-*•]|\d+[.)]|[ก-ฮ]\.)\s+", line))
            is_table = line.startswith("|") and line.endswith("|")
            is_tagged = line.startswith("[center]") or line.startswith("[right]") or line.startswith("[indent]")

            if is_heading or is_list or is_table or is_tagged:
                flush_paragraph()
                out_lines.append(line)
                continue

            # Thai official memo/document structural lines
            if re.match(r"^(บันทึกข้อความ|คำสั่ง|ประกาศ|ระเบียบ|ข้อบังคับ)", line) and len(line) <= 60:
                flush_paragraph()
                out_lines.append(f"[center]# {line}[/center]")
                continue

            if re.match(r"^(ส่วนราชการ|ที่\s+|วันที่\s+|เรื่อง\s+|เรียน\s+|อ้างถึง\s+|สิ่งที่ส่งมาด้วย)", line):
                flush_paragraph()
                out_lines.append(line)
                continue

            # Short standalone lines (e.g. signature lines, titles) stay on their own line
            if len(line) < 38:
                flush_paragraph()
                out_lines.append(line)
                continue

            # Otherwise accumulate into flowing paragraph
            paragraph_buf.append(line)

        flush_paragraph()
        formatted_pages.append("\n".join(out_lines).strip())

    return "\n\n---\n\n".join(p for p in formatted_pages if p)


def is_valid_digital_text(text: str) -> bool:
    stripped = re.sub(r"\s+", "", text or "")
    if len(stripped) < 25:
        return False
    if "\ufffd" in stripped or "(cid:" in text.lower():
        return False
    thai_or_alnum = re.findall(r"[\u0e00-\u0e7fa-zA-Z0-9]", stripped)
    if len(thai_or_alnum) < max(15, int(len(stripped) * 0.55)):
        return False
    return True


def table_to_markdown(table: list[list[str | None]]) -> str:
    if not table:
        return ""
    cleaned_rows: list[list[str]] = []
    for row in table:
        cells = [normalize_thai_text(str(c or "")).replace("\n", " ").replace("|", "/") for c in row]
        if any(c.strip() for c in cells):
            cleaned_rows.append(cells)
    if len(cleaned_rows) < 2:
        return ""
    col_count = max(len(r) for r in cleaned_rows)
    if col_count < 2:
        return ""

    lines: list[str] = []
    for idx, row in enumerate(cleaned_rows):
        padded = row + [""] * (col_count - len(row))
        lines.append("| " + " | ".join(padded) + " |")
        if idx == 0:
            lines.append("| " + " | ".join(["---"] * col_count) + " |")
    return "\n".join(lines)


def bbox_inside_any(bbox: tuple[float, float, float, float], regions: list[tuple[float, float, float, float]]) -> bool:
    x0, y0, x1, y1 = bbox
    cx = (x0 + x1) / 2.0
    cy = (y0 + y1) / 2.0
    for rx0, ry0, rx1, ry1 in regions:
        if (rx0 - 4) <= cx <= (rx1 + 4) and (ry0 - 4) <= cy <= (ry1 + 4):
            return True
    return False


def extract_digital_page_formatted(fitz_page, plumber_page) -> str:
    page_width = float(fitz_page.rect.width or 595.0)
    page_dict = fitz_page.get_text("dict") or {}

    # 1. Extract tables with bounding boxes so we can place them inline without duplicating text
    table_items: list[tuple[float, str]] = []
    table_bboxes: list[tuple[float, float, float, float]] = []
    if plumber_page is not None:
        try:
            found_tables = plumber_page.find_tables() or []
            for tbl in found_tables:
                md = table_to_markdown(tbl.extract() or [])
                if md:
                    table_items.append((float(tbl.bbox[1]), md))
                    table_bboxes.append(tuple(float(v) for v in tbl.bbox))
        except Exception:
            pass

    # 2. Compute median body font size on page
    all_sizes: list[float] = []
    for block in page_dict.get("blocks", []):
        if block.get("type") != 0:
            continue
        for line in block.get("lines", []):
            for span in line.get("spans", []):
                if str(span.get("text", "")).strip():
                    all_sizes.append(float(span.get("size", 12.0)))
    body_size = statistics.median(all_sizes) if all_sizes else 14.0

    # 3. Extract formatted lines with alignment & bold/heading detection
    elements: list[tuple[float, str]] = list(table_items)
    left_margins: list[float] = []

    raw_line_records: list[dict] = []
    for block in page_dict.get("blocks", []):
        if block.get("type") != 0:
            continue
        for line in block.get("lines", []):
            bbox = tuple(float(v) for v in line.get("bbox", (0, 0, 0, 0)))
            if table_bboxes and bbox_inside_any(bbox, table_bboxes):
                continue

            spans = line.get("spans", [])
            parts: list[str] = []
            bold_chars = 0
            total_chars = 0
            sizes: list[float] = []

            for span in spans:
                txt = normalize_thai_text(str(span.get("text", "")))
                if not txt:
                    continue
                is_bold = bool(int(span.get("flags", 0)) & 16)
                total_chars += len(txt)
                if is_bold:
                    bold_chars += len(txt)
                sizes.append(float(span.get("size", body_size)))
                parts.append(f"**{txt}**" if is_bold else txt)

            joined = " ".join(parts).strip()
            # Merge adjacent bold markers **a** **b** -> **a b**
            joined = re.sub(r"\*\*\s+\*\*", " ", joined)
            plain_len = total_chars
            if not joined or plain_len == 0:
                continue

            avg_size = sum(sizes) / len(sizes) if sizes else body_size
            mostly_bold = bold_chars >= max(1, int(total_chars * 0.8))
            left_margins.append(bbox[0])
            raw_line_records.append(
                {
                    "y0": bbox[1],
                    "x0": bbox[0],
                    "x1": bbox[2],
                    "text": joined,
                    "plain_len": plain_len,
                    "avg_size": avg_size,
                    "mostly_bold": mostly_bold,
                }
            )

    base_left = min(left_margins) if left_margins else 50.0

    for rec in raw_line_records:
        x0 = rec["x0"]
        x1 = rec["x1"]
        text = rec["text"]
        line_width = max(1.0, x1 - x0)
        line_center = (x0 + x1) / 2.0
        page_center = page_width / 2.0

        is_centered = (
            abs(line_center - page_center) <= page_width * 0.08
            and line_width <= page_width * 0.65
            and x0 > page_width * 0.14
        )
        is_right = (
            not is_centered
            and x0 >= page_width * 0.45
            and x1 >= page_width * 0.58
        )
        is_indented = (
            not is_centered
            and not is_right
            and (x0 - base_left) >= 24.0
            and rec["plain_len"] >= 20
        )

        # Heading detection
        plain_text = text.replace("**", "").strip()
        if rec["avg_size"] >= body_size + 3.0 and rec["plain_len"] <= 100:
            formatted = f"# {plain_text}"
        elif rec["avg_size"] >= body_size + 1.5 and rec["mostly_bold"] and rec["plain_len"] <= 100:
            formatted = f"## {plain_text}"
        else:
            formatted = text

        if is_centered:
            formatted = f"[center]{formatted}[/center]"
        elif is_right:
            formatted = f"[right]{formatted}[/right]"
        elif is_indented:
            formatted = f"[indent]{formatted}[/indent]"

        elements.append((rec["y0"], formatted))

    elements.sort(key=lambda item: item[0])
    return "\n".join(item[1] for item in elements).strip()


def preprocess_pil_image(img):
    from PIL import ImageFilter, ImageOps

    gray = img.convert("L")
    enhanced = ImageOps.autocontrast(gray, cutoff=1)
    sharpened = enhanced.filter(ImageFilter.SHARPEN)
    return sharpened


def cmd_prepare(input_path: str, output_dir: str) -> int:
    import fitz
    import pdfplumber
    from PIL import Image

    os.makedirs(output_dir, exist_ok=True)
    ext = Path(input_path).suffix.lower()

    if ext in {".jpg", ".jpeg", ".png", ".webp", ".bmp", ".tif", ".tiff"}:
        out_path = os.path.join(output_dir, "page_1.png")
        with Image.open(input_path) as img:
            processed = preprocess_pil_image(img)
            processed.save(out_path, format="PNG")
        print(
            json.dumps(
                {
                    "success": True,
                    "total_pages": 1,
                    "text_layer_pages": 0,
                    "ocr_pages": 1,
                    "pages": [{"page": 1, "type": "image", "path": out_path}],
                },
                ensure_ascii=False,
            )
        )
        return 0

    doc = fitz.open(input_path)
    plumber_doc = None
    try:
        plumber_doc = pdfplumber.open(input_path)
    except Exception:
        plumber_doc = None

    pages_out = []
    text_layer_pages = 0
    ocr_pages = 0
    zoom = 300.0 / 72.0
    matrix = fitz.Matrix(zoom, zoom)

    for idx in range(len(doc)):
        page_num = idx + 1
        page = doc[idx]
        raw_text = page.get_text("text") or ""

        if is_valid_digital_text(raw_text):
            p_page = plumber_doc.pages[idx] if (plumber_doc is not None and idx < len(plumber_doc.pages)) else None
            formatted_text = extract_digital_page_formatted(page, p_page)
            if not formatted_text:
                formatted_text = normalize_thai_text(raw_text)

            pages_out.append({"page": page_num, "type": "text", "text": formatted_text})
            text_layer_pages += 1
        else:
            pix = page.get_pixmap(matrix=matrix, alpha=False)
            img = Image.frombytes("RGB", [pix.width, pix.height], pix.samples)
            processed = preprocess_pil_image(img)
            out_path = os.path.join(output_dir, f"page_{page_num}.png")
            processed.save(out_path, format="PNG")
            pages_out.append({"page": page_num, "type": "image", "path": out_path})
            ocr_pages += 1

    if plumber_doc is not None:
        plumber_doc.close()
    doc.close()

    print(
        json.dumps(
            {
                "success": True,
                "total_pages": len(pages_out),
                "text_layer_pages": text_layer_pages,
                "ocr_pages": ocr_pages,
                "pages": pages_out,
            },
            ensure_ascii=False,
        )
    )
    return 0


def cmd_normalize(with_layout: bool = False) -> int:
    raw = sys.stdin.read()
    if with_layout:
        print(format_ocr_layout(raw))
    else:
        print(normalize_thai_text(raw))
    return 0


def main() -> int:
    if len(sys.argv) < 2:
        print(json.dumps({"success": False, "error": "Missing command"}))
        return 1

    cmd = sys.argv[1]
    if cmd == "prepare":
        if len(sys.argv) < 4:
            print(json.dumps({"success": False, "error": "Usage: prepare <input_path> <output_dir>"}))
            return 1
        return cmd_prepare(sys.argv[2], sys.argv[3])
    if cmd == "normalize":
        with_layout = "--layout" in sys.argv[2:]
        return cmd_normalize(with_layout=with_layout)

    print(json.dumps({"success": False, "error": f"Unknown command: {cmd}"}))
    return 1


if __name__ == "__main__":
    raise SystemExit(main())
