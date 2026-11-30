# FSHH / SMH – ระบบบริหารโรงพยาบาล (Fort Surasinghanat Hospital / โรงพยาบาลค่ายสุรสิงหนาท)

> **อ่านไฟล์นี้ให้จบก่อนเริ่มงานทุกครั้ง** คำแนะนำในนี้มีผลเหนือกว่าการคาดเดาทุกอย่าง

---

## 1. Stack & Environment

| Layer       | Technology                                    |
|-------------|-----------------------------------------------|
| Backend     | **Laravel 11** (PHP 8.2+, Apache/XAMPP)       |
| Frontend    | **React 19 + Inertia.js** (TypeScript/TSX)    |
| UI          | **Tailwind CSS v4** – ห้ามสร้าง `tailwind.config.js` |
| DB (app)    | **MySQL** connection = `mysql` (read/write)   |
| DB (HOSxP)  | **MySQL** connection = `hosxp` – **READ-ONLY เด็ดขาด** |
| Build       | **Vite** – ห้ามสร้าง entry point ใหม่         |
| State UI    | **Alpine.js** (Blade pages เช่น /tv) / React (Inertia pages) |

### PHP CLI Limitation
- CLI PHP = 8.0.30 → `php artisan` **ล้มเหลวบน PowerShell เสมอ**
- ✅ วิธีแก้: เพิ่ม route ชั่วคราวใน `routes/web.php` เพื่อรัน code ผ่าน HTTP แทน
- ❌ ห้ามแนะนำให้รัน `php artisan` ผ่าน shell

---

## 2. กฎสำคัญ (Critical Rules)

### 2.1 HOSxP Database (READ-ONLY)
```
❌ ห้ามทำ: INSERT, UPDATE, DELETE, CREATE TABLE บน connection 'hosxp'
✅ อนุญาต: SELECT เท่านั้น + INSERT ไปที่ ksklog เท่านั้น
```
- Provider: `app/Providers/HosxpReadOnlyServiceProvider.php`
- ตรวจสอบ `$query->connectionName === 'hosxp'` ก่อนเสมอ

### 2.2 Tailwind CSS v4
```
❌ ห้ามสร้าง: tailwind.config.js, postcss.config.js, ไฟล์ CSS แยก
✅ สิ่งที่ถูก: เพิ่ม @keyframes / utility ที่ resources/css/app.css
```

### 2.3 ระบบเมนู (Dynamic Menu)
- เมนูทั้งหมดมาจากตาราง `menus` ใน DB (ไม่ใช่ hardcode)
- Model: `App\Models\Menu`, Middleware: `app/Http/Middleware/ShareMenus.php`
- permission_name = null → ทุกคนเห็น

### 2.4 Inertia vs Blade
- หน้า `/admin/tv/*` และ `/tv` → Blade + Alpine.js (ไม่ใช่ Inertia)
- หน้า React จะใช้ `resources/js/pages/`
- Sidebar จะ detect `/admin/tv` ให้โหลดแบบ full page (ไม่ใช่ AJAX)

---

## 3. สถาปัตยกรรมโมดูล

```
app/
├── Http/Controllers/        # Controller per module
├── Models/                  # Eloquent models
├── Services/                # Business logic
│   ├── Hosxp/              # HOSxP integration services
│   └── [Module]/           # Module-specific services
├── Providers/               # Service providers
└── Support/                 # Helpers (PiiMask, etc.)

resources/js/pages/          # React pages (Inertia)
resources/views/             # Blade views (non-Inertia)
```

---

## 4. โมดูลที่มีอยู่แล้ว (อย่า re-create)

| โมดูล | เส้นทาง/URL | หมายเหตุ |
|-------|-------------|---------|
| ระบบคิว (FSHH-Q) | `/tv`, `/admin/tv/*` | Blade + Alpine.js |
| คลังยา | `Pharmacy/` | Inertia React |
| RDU / Drug Usage | `Rdu/`, `DrugUsage/` | Inertia React |
| เอกสาร | `documents/` | Inertia React |
| คุณภาพ | `Quality/`, `QualityIndicators/` | Inertia React |
| การเงิน | `Finance/` | Inertia React |
| Firewall Monitor | `Firewall/` | Inertia React |
| ยานพาหนะ | `vehicles/` | Inertia React |
| ซ่อมบำรุง | `maintenance/` | Inertia React |
| ยืม-คืนครุภัณฑ์ | `equipment-borrowing/` | Inertia React |

---

## 5. PDPA – ข้อมูลส่วนบุคคล

- **ห้ามส่ง** `hn`, `cid`, `fname+lname เต็ม` ออกนอก Service layer (ยกเว้นระบบ Doctor IPD `ipd.*` ที่อนุญาตให้แสดงชื่อ-นามสกุลเต็มได้ทั้งระบบ)
- `App\Support\PiiMask` → ใช้สำหรับ mask ข้อมูลก่อนส่งไป Frontend
- Middleware `MaskPiiResponse` → mask Inertia/JSON responses อัตโนมัติ (ยกเว้นชื่อใน `ipd.*` ตาม `config/pii.php` โดยยังคง mask `cid` ไว้)
- ชื่อจริง: แสดงเต็ม | นามสกุล: แสดงเฉพาะพยัญชนะ 3 ตัวแรก + `***`

---

## 6. Config Cache (สำคัญสำหรับ XAMPP Windows)

- บน Windows + XAMPP + Apache Multithread → `env()` อาจ race condition ได้
- ✅ แก้: สร้าง route `/dev/config-cache` → เรียกผ่าน browser
- หลังแก้ไข `.env` หรือ deploy ให้ cache ใหม่ทุกครั้ง

---

## 7. Pattern การสร้างโมดูลใหม่

1. **Migration** → **Model** → **Service** → **Controller** → **Route** → **Frontend** → **Menu (DB insert)**
2. ถ้า Read จาก HOSxP → ผ่าน Service ใน `app/Services/Hosxp/`
3. ถ้า Write ข้อมูลใหม่ → ใช้ connection `mysql` เท่านั้น
4. Frontend: ซับซ้อน/interactive → Inertia React | แสดงผลอย่างเดียว/Kiosk → Blade + Alpine

---

### 8. ข้อห้ามเด็ดขาด

```
❌ php artisan บน PowerShell (PHP 8.0 ไม่ตรง)
❌ tailwind.config.js หรือ Vite entry ใหม่
❌ เขียน/แก้ข้อมูลตาราง HOSxP (ยกเว้น ksklog)
❌ expose hn, cid, fullname ออก API/Frontend
❌ ทิ้งไฟล์ debug/temp ไว้ใน public/ (ล้างออกหลังใช้)
❌ เพิ่ม <?php tag ซ้ำซ้อนในไฟล์ routes/web.php
❌ สร้าง Blade view สำหรับหน้า Inertia (ใช้ resources/js/pages แทน)
❌ ใช้ PowerShell (Get-Content / Set-Content / Add-Content) อ่านหรือเขียนไฟล์ที่มีภาษาไทยโดยไม่ระบุ -Encoding UTF8 เด็ดขาด (จะทำให้ภาษาไทยเพี้ยนเป็น 'เธ...' หรือ '???') — ให้ใช้เครื่องมือ replace_file_content / write_to_file ของ IDE เสมอ
❌ ลืมรัน npm run build หลังแก้ไฟล์ React/TSX ใน resources/js/ (ระบบอ่าน asset จาก public/build หากไม่ build การแก้ไขจะไม่แสดงผล)
```

---

## 9. มาตรฐานแบบฟอร์มและการแสดงผล A4 (Doctor IPD Form & Preview Standards)

ระบบบันทึกเวชระเบียนผู้ป่วยในของแพทย์ (Doctor IPD) ทั้งหมด (เช่น `Admission Note`, `Discharge Summary`, `Admit Summary`) ต้องปฏิบัติตามมาตรฐานเดียวกันอย่างเคร่งครัด:

### 9.1 เลย์เอาต์และ Workspace (Split-Screen Workspace)
- หน้าจอ Create/Edit ให้ใช้ `h-screen overflow-hidden bg-slate-900`
- **Top Navbar**: ใช้ธีมสีเข้ม `bg-slate-900 border-b border-slate-800` มีปุ่มการกระทำครบถ้วน: ย้อนกลับ, Breadcrumb, Form Badge, ดึงข้อมูล HOSxP, ตัวอย่างเคส, ล้างฟอร์ม, บันทึก (Save), และพิมพ์ (Print)
- แบ่ง 2 ฝั่ง: ฝั่งซ้ายสำหรับกรอกฟอร์ม (Form Editor) และฝั่งขวาสำหรับ Live A4 Preview
- รองรับปุ่มสลับแท็บ Form / Preview บนมือถือและแท็บเล็ต

### 9.2 มาตรฐานแผ่นพิมพ์และพรีวิว (A4 Sheet Dimensions & Styling)
- ขนาดแผ่น A4 ต้องฟิกซ์มิติ **210mm x 297mm** เสมอ (`width: 210mm; min-height: 297mm; max-height: 297mm; box-sizing: border-box; overflow: hidden;`)
- ใช้แบบอักษร **Sarabun** (`TH Sarabun New`)
- ข้อความและกล่องข้อมูลทุกช่องต้องกำหนดงบประมาณความสูง (Millimeter Budget) รวมไม่เกิน 265mm เพื่อเหลือระยะขอบและลายเซ็นแพทย์ไม่ให้ล้นตกหน้า
- ต้องใส่ `break-words`, `leading-tight` และ `overflow-hidden` หรือ `line-clamp` ป้องกันข้อความยาวดันกล่องด้านล่างหรือล้นทะลุกรอบ

### 9.3 แถบควบคุมมุมมองการดู (Viewer Controls Toolbar)
- Live Preview ฝั่งขวาต้องมี Toolbar ควบคุมมุมมองเสมอ:
  1. **พอดีหน้า (Fit Page / เห็นเต็มใบ)**: ย่อสเกล A4 อัตโนมัติให้เห็นเอกสารครบทั้งใบ (ตั้งแต่หัวเอกสารถึงลายเซ็นท้ายใบ) ในพื้นที่หน้าจอที่แสดงผลโดยไม่ต้องเลื่อนสกอร์
  2. **พอดีกว้าง (Fit Width)**: ขยายแผ่น A4 ให้พอดีความกว้างเพื่ออ่านเนื้อหาและตัวอักษรได้ชัดเจน
  3. **ซูมเข้า/ออก (+ / -)**: ปรับสเกลอิสระแบบขั้นละ 10%
  4. **100% Reset**: คืนค่าสเกลปกติของ A4
- การปรับสเกลต้องใช้ CSS `transform: scale(...)` และ `transform-origin: top center`

### 9.4 หัตถการและข้อมูลเฉพาะ (Procedures & Voice Dictation)
- ช่องหัตถการผ่าตัด (เช่น Box 23 ใน Admit Summary) **ต้องแสดงเฉพาะชื่อหัตถการ (Name) เท่านั้น ไม่แสดงรหัส (Code)** ทั้งในหน้าฟอร์มและใบพิมพ์
- ทุกฟอร์มควรมีปุ่มไมโครโฟนสั่งพิมพ์ด้วยเสียง (Voice Dictation) ในช่องข้อความสำคัญ

### 9.5 แฟ้มประวัติผู้ป่วยใน (IPD Chart & Binder Tabs Standard)
- ในหน้าแฟ้มประวัติ (`/ipd/charts/{identifier}`) **แถบคั่นแฟ้ม (Binder Tabs) ต้องแสดงฟอร์มทั้งหมดของผู้ป่วยคนนี้** (ทั้งที่ผูก `AN` และ `HN`) และแสดงรายการฟอร์มทั้งหมดของระบบ Doctor IPD ผ่าน `IPD_FORMS_REGISTRY` (`resources/js/pages/IPD/config/ipdFormsRegistry.ts`)
- **ทุกครั้งที่มีการเพิ่มระบบหรือแบบฟอร์มใหม่ใน Doctor IPD**:
  1. ต้องลงทะเบียนใน `IPD_FORMS_REGISTRY` (กำหนด `binderOrder`, `binderAccentClass`, `binderButtonClass`, `pageCount`)
  2. ต้อง Query ข้อมูลของผู้ป่วยส่งไปยัง `IpdChartController::show()`
  3. ต้องเชื่อมต่อตัวแสดงผล A4 ใน `ChartFlipbook.tsx` เพื่อให้ฟอร์มใหม่ปรากฏใน Binder Tabs และหน้าปกแฟ้มของผู้ป่วยทุกคนโดยอัตโนมัติ

