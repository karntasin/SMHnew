#!/bin/bash
# Multi-distro installer for OpenThai 2.1 Hybrid OCR & Summarizer
# Supports: CentOS / RHEL / AlmaLinux / Rocky Linux (yum/dnf) and Ubuntu / Debian (apt)
set -e

echo "=== ติดตั้ง OpenThai 2.1 Hybrid OCR & Summarizer Service บน Linux ==="

# ตรวจสอบสิทธิ์ root
if [ "$EUID" -ne 0 ]; then
  echo "กรุณารันด้วยสิทธิ์ root หรือใช้ sudo: sudo bash install.sh"
  exit 1
fi

APP_DIR="/opt/openthai-ocr"
mkdir -p "$APP_DIR"

echo "1. คัดลอกไฟล์ไปยัง $APP_DIR..."
cp -f app.py requirements.txt "$APP_DIR/"

echo "2. ตรวจสอบ Package Manager และติดตั้ง Dependencies..."
if command -v dnf &> /dev/null; then
    PKG_MGR="dnf"
elif command -v yum &> /dev/null; then
    PKG_MGR="yum"
elif command -v apt-get &> /dev/null; then
    PKG_MGR="apt"
else
    echo "Error: ไม่พบ Package Manager ที่รองรับ (dnf / yum / apt-get)"
    exit 1
fi

echo ">> กำลังติดตั้งผ่าน $PKG_MGR..."

if [ "$PKG_MGR" = "dnf" ] || [ "$PKG_MGR" = "yum" ]; then
    # CentOS / RHEL / AlmaLinux / Rocky Linux
    echo ">> ติดตั้ง EPEL Repository..."
    $PKG_MGR install -y epel-release || true

    echo ">> ติดตั้ง Python3, Libraries และ Tesseract OCR ภาษาไทย..."
    $PKG_MGR install -y python3 python3-pip python3-devel mesa-libGL glib2 gcc gcc-c++ || true
    $PKG_MGR install -y tesseract tesseract-langpack-tha tesseract-langpack-eng || $PKG_MGR install -y tesseract || true
else
    # Ubuntu / Debian
    apt-get update
    apt-get install -y python3-pip python3-venv tesseract-ocr tesseract-ocr-tha tesseract-ocr-eng libgl1 libglib2.0-0
fi

echo "3. จัดเตรียม Python Virtual Environment..."
if ! python3 -m venv "$APP_DIR/venv" 2>/dev/null; then
    echo ">> python3-venv ไม่พบ กำลังติดตั้ง virtualenv ผ่าน pip..."
    python3 -m pip install --upgrade pip virtualenv || pip3 install --upgrade pip virtualenv
    virtualenv "$APP_DIR/venv"
fi

"$APP_DIR/venv/bin/pip" install --upgrade pip
"$APP_DIR/venv/bin/pip" install -r "$APP_DIR/requirements.txt"

echo "4. สร้าง systemd service..."
cat <<EOF > /etc/systemd/system/openthai-ocr.service
[Unit]
Description=OpenThai 2.1 Hybrid OCR and Summarizer Microservice
After=network.target

[Service]
Type=simple
User=root
WorkingDirectory=$APP_DIR
ExecStart=$APP_DIR/venv/bin/uvicorn app:app --host 0.0.0.0 --port 8001 --workers 2
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
EOF

echo "5. เริ่มการทำงานของ Service..."
systemctl daemon-reload
systemctl enable openthai-ocr
systemctl restart openthai-ocr

# เปิดพอร์ต Firewall หากมี firewalld (CentOS/RHEL)
if command -v firewall-cmd &> /dev/null; then
    firewall-cmd --add-port=8001/tcp --permanent || true
    firewall-cmd --reload || true
fi

echo ""
echo "=== ติดตั้งเสร็จสมบูรณ์! Service กำลังทำงานที่ http://0.0.0.0:8001 ==="
echo "ตรวจสอบสถานะ: systemctl status openthai-ocr"
echo "ทดสอบ: curl http://localhost:8001/health"
