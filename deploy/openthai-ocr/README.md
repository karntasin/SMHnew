# OpenThai 2.1 Hybrid OCR & Summarizer Service

บริการ Microservice สำหรับสกัดข้อความหนังสือราชการไทย (Text & Markdown) และสรุปเนื้อหาสำหรับระบบงานสารบรรณ/โรงพยาบาล

## แนะนำการติดตั้งบนเซิร์ฟเวอร์ Linux (`192.168.1.191`)

สามารถเลือกติดตั้งได้ 2 รูปแบบ:

---

### วิธีที่ 1: ติดตั้งผ่าน Native Systemd Service (แนะนำสำหรับ Ubuntu/Debian)

1. คัดลอกโฟลเดอร์ `deploy/openthai-ocr` ไปยังเครื่อง Linux `192.168.1.191`:
   ```bash
   scp -r deploy/openthai-ocr user@192.168.1.191:~/
   ```
2. รันสคริปต์ติดตั้งอัตโนมัติ:
   ```bash
   cd ~/openthai-ocr
   sudo bash install.sh
   ```
3. ตรวจสอบสถานะการทำงาน:
   ```bash
   systemctl status openthai-ocr
   curl http://localhost:8001/health
   ```

---

### วิธีที่ 2: ติดตั้งผ่าน Docker Compose

1. รันคำสั่ง Docker:
   ```bash
   docker compose up -d --build
   ```
2. ตรวจสอบสถานะ:
   ```bash
   docker compose ps
   curl http://localhost:8001/health
   ```

---

## การเชื่อมต่อกับ Laravel App (`192.168.1.214`)

ในไฟล์ `.env` ของ Laravel บนเครื่อง Windows:
```env
OPENTHAI_OCR_ENABLED=true
OPENTHAI_OCR_URL=http://192.168.1.191:8001
OPENTHAI_OCR_TIMEOUT=60
```

- หาก Service ที่ `192.168.1.191:8001` พร้อมใช้งาน Laravel จะเรียกใช้งาน OCR ภายในโรงพยาบาลโดยอัตโนมัติ
- หาก Service ไม่ตอบสนอง ระบบจะ Fallback สลับไปใช้ Gemini Cloud API ให้อัตโนมัติ งานจะไม่สะดุด
