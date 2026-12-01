import os
import io
import re
import json
import logging
from typing import Optional, List, Dict, Any
from fastapi import FastAPI, UploadFile, File, Form, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
import fitz  # PyMuPDF

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
logger = logging.getLogger("openthai-ocr")

app = FastAPI(
    title="OpenThai 2.1 Hybrid OCR & Summarizer Service",
    description="Microservice for Thai Document OCR (Text & Markdown) and AI Summarization for Hospital Administration",
    version="2.1.0",
)

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_credentials=True,
    allow_methods=["*"],
    allow_headers=["*"],
)

# Optional OCR engines
try:
    import pytesseract
    from PIL import Image
    HAS_TESSERACT = True
except ImportError:
    HAS_TESSERACT = False

try:
    from paddleocr import PaddleOCR
    paddle_ocr = PaddleOCR(use_angle_cls=True, lang="th", show_log=False)
    HAS_PADDLE = True
except Exception as e:
    HAS_PADDLE = False


def extract_digital_pdf_text_and_markdown(pdf_bytes: bytes) -> tuple[str, str, bool]:
    """
    Extracts text and markdown from digital (born-digital) PDF.
    Returns: (plain_text, markdown_text, is_digital)
    """
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    all_text = []
    all_md = []
    total_chars = 0

    for page_idx, page in enumerate(doc):
        blocks = page.get_text("blocks")
        page_md = [f"\n### หน้าที่ {page_idx + 1}\n"]
        page_text = []

        for b in blocks:
            # b = (x0, y0, x1, y1, text, block_no, block_type)
            if b[6] == 0:  # text block
                txt = b[4].strip()
                if not txt:
                    continue
                total_chars += len(txt)
                page_text.append(txt)

                # Heuristic layout detection for Thai official memo:
                if re.match(r"^(บันทึกข้อความ|คำสั่ง|ประกาศ|หนังสือ|ระเบียบ)", txt):
                    page_md.append(f"# {txt}\n")
                elif re.match(r"^(ส่วนราชการ|ที่|วันที่|เรื่อง|เรียน|อ้างถึง|สิ่งที่ส่งมาด้วย)", txt):
                    page_md.append(f"**{txt}**\n")
                elif re.match(r"^(\d+\.|\([๑-๙\d]+\)|- )", txt):
                    page_md.append(f"- {txt}")
                else:
                    page_md.append(f"{txt}\n")

        all_text.append("\n".join(page_text))
        all_md.append("\n".join(page_md))

    # If document has substantial text per page, it's digital
    is_digital = (total_chars / max(1, len(doc))) > 60
    return "\n\n".join(all_text), "\n\n".join(all_md), is_digital


def perform_image_ocr(image_bytes: bytes) -> tuple[str, str]:
    """
    Perform hybrid OCR on scanned image:
    Returns (plain_text, markdown_text)
    """
    image = Image.open(io.BytesIO(image_bytes)).convert("RGB")
    plain_text = ""
    md_lines = []

    if HAS_PADDLE:
        # PaddleOCR for high-precision Thai token and line detection
        result = paddle_ocr.ocr(image_bytes, cls=True)
        if result and result[0]:
            lines = [line[1][0] for line in result[0] if line and line[1]]
            plain_text = "\n".join(lines)
            for l in lines:
                l_str = str(l).strip()
                if re.match(r"^(บันทึกข้อความ|คำสั่ง|ประกาศ)", l_str):
                    md_lines.append(f"# {l_str}\n")
                elif re.match(r"^(ส่วนราชการ|ที่|วันที่|เรื่อง|เรียน)", l_str):
                    md_lines.append(f"**{l_str}**\n")
                elif re.match(r"^(\d+\.|\([๑-๙\d]+\)|- )", l_str):
                    md_lines.append(f"- {l_str}")
                else:
                    md_lines.append(f"{l_str}\n")
    elif HAS_TESSERACT:
        plain_text = pytesseract.image_to_string(image, lang="tha+eng")
        for line in plain_text.splitlines():
            l_str = line.strip()
            if not l_str:
                continue
            if re.match(r"^(บันทึกข้อความ|คำสั่ง|ประกาศ)", l_str):
                md_lines.append(f"# {l_str}\n")
            elif re.match(r"^(ส่วนราชการ|ที่|วันที่|เรื่อง|เรียน)", l_str):
                md_lines.append(f"**{l_str}**\n")
            else:
                md_lines.append(f"{l_str}\n")
    else:
        plain_text = "OCR engine (PaddleOCR/Tesseract) not installed on server."
        md_lines = [plain_text]

    return plain_text, "\n".join(md_lines)


def parse_metadata_from_text(text: str, markdown: str) -> Dict[str, Any]:
    """
    Rule-based Thai government document metadata extractor
    Cross-checks Plain Text and Markdown structures.
    """
    combined = f"{markdown}\n{text}"
    data: Dict[str, Any] = {
        "document_number": "",
        "document_date": "",
        "due_date": "",
        "title": "",
        "sender_name": "",
        "summary": "",
        "urgency": "normal",
        "suggested_action": "นำเรียน ผอ. เพื่อโปรดพิจารณา",
        "suggested_department_ids": [],
    }

    # 1. เลขที่หนังสือ (เช่น ที่ กห 0483/123 หรือ ศธ 123/2569)
    doc_num_match = re.search(r"ที่\s+([ก-๙a-zA-Z0-9\.\s\/\-]+?)(?:\s+วันที่|\n|$)", combined)
    if doc_num_match:
        data["document_number"] = doc_num_match.group(1).strip()

    # 2. วันที่
    date_match = re.search(r"วันที่\s+([๐-๙\d]{1,2}\s+[ก-๙]+\s+[๐-๙\d]{2,4})", combined)
    if date_match:
        data["document_date"] = date_match.group(1).strip()

    # 3. เรื่อง
    subject_match = re.search(r"เรื่อง\s+(.+?)(?:\n|เรียน)", combined)
    if subject_match:
        data["title"] = subject_match.group(1).strip()

    # 4. ส่วนราชการ / ต้นทาง
    agency_match = re.search(r"ส่วนราชการ\s+(.+?)(?:\n|ที่)", combined)
    if agency_match:
        data["sender_name"] = agency_match.group(1).strip()

    # 5. ความเร่งด่วน
    if "ด่วนที่สุด" in combined:
        data["urgency"] = "most_urgent"
    elif "ด่วนมาก" in combined:
        data["urgency"] = "very_urgent"
    elif "ด่วน" in combined:
        data["urgency"] = "urgent"

    # 6. เบื้องต้นสร้างสรุปสาระสำคัญ
    paragraphs = [p.strip() for p in text.split("\n\n") if len(p.strip()) > 30]
    if paragraphs:
        # Take the most informative paragraphs
        data["summary"] = "\n".join(paragraphs[:3])
    elif data["title"]:
        data["summary"] = f"เรื่อง {data['title']} จาก {data['sender_name'] or 'หน่วยงานต้นเรื่อง'}"

    return data


@app.get("/health")
def health_check():
    return {
        "status": "healthy",
        "service": "OpenThai 2.1 Hybrid OCR & Summarizer",
        "has_paddle_ocr": HAS_PADDLE,
        "has_tesseract": HAS_TESSERACT,
    }


@app.post("/api/v1/ocr-text")
async def ocr_text_endpoint(file: UploadFile = File(...)):
    contents = await file.read()
    ext = file.filename.split(".")[-1].lower() if file.filename else ""

    if ext == "pdf":
        plain_text, _, is_digital = extract_digital_pdf_text_and_markdown(contents)
        if not is_digital and HAS_TESSERACT:
            # Fallback to rasterizing pages for OCR
            doc = fitz.open(stream=contents, filetype="pdf")
            ocr_pages = []
            for page in doc:
                pix = page.get_pixmap(dpi=200)
                txt, _ = perform_image_ocr(pix.tobytes("png"))
                ocr_pages.append(txt)
            plain_text = "\n\n".join(ocr_pages)
    else:
        plain_text, _ = perform_image_ocr(contents)

    return {"success": True, "text": plain_text}


@app.post("/api/v1/ocr-markdown")
async def ocr_markdown_endpoint(file: UploadFile = File(...)):
    contents = await file.read()
    ext = file.filename.split(".")[-1].lower() if file.filename else ""

    if ext == "pdf":
        _, markdown_text, is_digital = extract_digital_pdf_text_and_markdown(contents)
        if not is_digital and (HAS_PADDLE or HAS_TESSERACT):
            doc = fitz.open(stream=contents, filetype="pdf")
            md_pages = []
            for idx, page in enumerate(doc):
                pix = page.get_pixmap(dpi=200)
                _, md = perform_image_ocr(pix.tobytes("png"))
                md_pages.append(f"### หน้าที่ {idx + 1}\n\n{md}")
            markdown_text = "\n\n".join(md_pages)
    else:
        _, markdown_text = perform_image_ocr(contents)

    return {"success": True, "markdown": markdown_text}


@app.post("/api/v1/summarize")
async def summarize_endpoint(file: UploadFile = File(...)):
    """
    Combined Hybrid OCR (Text + Markdown) and Document Metadata Extraction
    Matches the schema expected by Laravel DocumentController@summarizeAi.
    """
    contents = await file.read()
    ext = file.filename.split(".")[-1].lower() if file.filename else ""

    plain_text = ""
    markdown_text = ""
    is_digital = False

    if ext == "pdf":
        plain_text, markdown_text, is_digital = extract_digital_pdf_text_and_markdown(contents)
        if not is_digital and (HAS_PADDLE or HAS_TESSERACT):
            doc = fitz.open(stream=contents, filetype="pdf")
            t_pages = []
            md_pages = []
            for idx, page in enumerate(doc):
                pix = page.get_pixmap(dpi=200)
                t, md = perform_image_ocr(pix.tobytes("png"))
                t_pages.append(t)
                md_pages.append(f"### หน้าที่ {idx + 1}\n\n{md}")
            plain_text = "\n\n".join(t_pages)
            markdown_text = "\n\n".join(md_pages)
    else:
        plain_text, markdown_text = perform_image_ocr(contents)

    metadata = parse_metadata_from_text(plain_text, markdown_text)

    return {
        "success": True,
        "engine": "OpenThai 2.1 Hybrid OCR (Text + Markdown)",
        "is_digital_pdf": is_digital,
        "summary": metadata.get("summary", ""),
        "data": metadata,
        "markdown_preview": markdown_text[:2000],
    }


if __name__ == "__main__":
    import uvicorn
    uvicorn.run(app, host="0.0.0.0", port=8001)
