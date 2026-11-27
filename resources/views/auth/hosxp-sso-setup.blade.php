<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตั้งค่า HOSxP v3 SSO (Read-Only Check)</title>
    <style>
        body {
            margin: 0;
            padding: 24px;
            font-family: "Tahoma", "Segoe UI", sans-serif;
            background: #f1f5f9;
            color: #0f172a;
        }
        .container {
            max-width: 860px;
            margin: 0 auto;
        }
        .card {
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 22px;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
        }
        h1 { margin: 0 0 6px 0; font-size: 22px; }
        h2 { margin: 0 0 12px 0; font-size: 17px; color: #0369a1; }
        .muted { color: #475569; font-size: 14px; margin: 0 0 14px 0; }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: bold;
        }
        .badge-ok { background: #dcfce7; color: #166534; }
        .badge-warn { background: #fef3c7; color: #92400e; }
        .badge-err { background: #fee2e2; color: #991b1b; }
        pre {
            background: #0f172a;
            color: #e2e8f0;
            padding: 14px;
            border-radius: 8px;
            overflow-x: auto;
            font-size: 13px;
            line-height: 1.5;
            margin: 10px 0;
        }
        code.inline {
            background: #e2e8f0;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 13px;
        }
        .btn {
            display: inline-block;
            border: none;
            background: #0284c7;
            color: #ffffff;
            padding: 8px 14px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            text-decoration: none;
        }
        .btn:hover { background: #0369a1; }
        .btn-outline {
            background: #ffffff;
            color: #0f172a;
            border: 1px solid #cbd5e1;
        }
        .row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            margin-top: 8px;
        }
        ol { padding-left: 20px; line-height: 1.7; font-size: 14px; }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="row" style="justify-content: space-between;">
            <div>
                <h1>ตั้งค่าเชื่อมต่อ HOSxP v3 → Web App</h1>
                <p class="muted">ตรวจสอบสถานะแบบ Read-Only (ไม่เขียนฐานข้อมูล HOSxP) | IP ของคุณ: <code class="inline">{{ $clientIp }}</code></p>
            </div>
            <a href="{{ url('/menus-hub') }}" class="btn btn-outline">กลับหน้าหลัก</a>
        </div>
    </div>

    <div class="card">
        <h2>แผน 1: ปุ่ม Homepage ใน HOSxP v3 (<code class="inline">sys_var.welcome_page</code>)</h2>

        <p style="font-size: 14px;">
            <strong>สถานะปัจจุบันใน HOSxP:</strong>
            @if(! $welcomeStatus['ok'])
                <span class="badge badge-err">เชื่อมต่อ HOSxP ไม่ได้</span>
                <span class="muted">({{ $welcomeStatus['error'] }})</span>
            @elseif($welcomeStatus['matches_home'] || $welcomeStatus['matches_launcher'])
                <span class="badge badge-ok">ตั้งค่าตรงกับระบบแล้ว</span>
            @elseif($welcomeStatus['current_value'])
                <span class="badge badge-warn">ตั้งค่าเป็น URL อื่น</span>
            @else
                <span class="badge badge-warn">ยังไม่ได้ตั้งค่า (ว่าง)</span>
            @endif
        </p>

        <p style="font-size: 14px;">
            <strong>ค่า <code class="inline">welcome_page</code> ปัจจุบัน:</strong>
            <code class="inline">{{ $welcomeStatus['current_value'] ?? '(ว่าง)' }}</code>
        </p>

        <p style="font-size: 14px;"><strong>URL ที่ถูกต้องสำหรับ XAMPP LAN:</strong></p>
        <pre id="homeUrlBox">{{ $homeUrl }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('homeUrlBox', this)">คัดลอก URL เข้าตรง</button>
            <a class="btn btn-outline" href="{{ $homeUrl }}" target="_blank">ทดสอบเปิด</a>
        </div>

        <p style="font-size: 14px; margin-top: 14px;"><strong>URL แบบ Launcher (กรณี IE ใน HOSxP เปิดหน้า React ไม่ขึ้น):</strong></p>
        <pre id="launcherUrlBox">{{ $launcherUrl }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('launcherUrlBox', this)">คัดลอก URL แบบ Launcher</button>
            <a class="btn btn-outline" href="{{ $launcherUrl }}" target="_blank">ทดสอบเปิด Launcher</a>
            <a class="btn btn-outline" href="{{ route('hosxp.sso.chrome-reg') }}">ดาวน์โหลด smh-chrome.reg (สำหรับเปิด Chrome)</a>
        </div>

        <ol style="margin-top: 14px;">
            <li>เข้าโปรแกรม <strong>HOSxP v3</strong> ด้วยสิทธิ์แอดมิน → เมนู <strong>System Setting</strong> (หรือให้แอดมินตั้งค่าในตาราง <code class="inline">sys_var</code>)</li>
            <li>กำหนดค่าตัวแปร <code class="inline">welcome_page</code> เป็น URL ด้านบน</li>
            <li>รีสตาร์ท HOSxP หรือกดปุ่ม <strong>Homepage / หน้าแรก</strong> บนแถบเครื่องมือของ HOSxP เพื่อทดสอบ</li>
        </ol>
    </div>

    <div class="card">
        <h2>แผน 2: สร้างปุ่ม / เมนูเฉพาะใน HOSxP v3 (เปิด Edge/Chrome ภายนอก)</h2>
        <p class="muted">คัดลอก Pascal Script ด้านล่างไปวางใน <strong>Custom Menu / User Script</strong> หรือปุ่มบนฟอร์มใน HOSxP v3</p>

        <pre id="pascalBox">{{ $pascalScript }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('pascalBox', this)">คัดลอก Pascal Script</button>
        </div>

        <ol style="margin-top: 14px;">
            <li>ใน HOSxP v3 เปิดหน้าจัดการเมนูพิเศษ / Script (เช่น Custom Menu หรือปุ่มบน Form)</li>
            <li>วางโค้ด Pascal Script ด้านบนลงใน Event เมื่อกดปุ่ม/เมนู</li>
            <li>เมื่อผู้ใช้กดปุ่มใน HOSxP จะเปิดเบราว์เซอร์ภายนอกไปยัง <code class="inline">{{ $ssoBaseUrl }}</code> พร้อมตรวจสอบ <code class="inline">onlineuser</code> ของเครื่องนั้นอัตโนมัติ</li>
            <li>หากต้องการให้ปุ่มเปิดตรงเข้าเฉพาะโมดูล ให้ต่อท้าย URL ด้วย <code class="inline">&amp;target=/pharmacy</code> (หรือ path อื่นๆ ในระบบ)</li>
        </ol>
    </div>

    <div class="card">
        <h2>แผน 3: ปุ่ม CF ใน HOSxP v3 (<code class="inline">SYS_SCREEN_FORM</code> และ <code class="inline">SYS_DOCTOR_FORM</code>)</h2>
        <p class="muted">ใช้กับปุ่ม <strong>CF (Custom Form)</strong> หน้าห้องซักประวัติ (<code class="inline">SYS_SCREEN_FORM</code>) และหน้าห้องตรวจแพทย์ (<code class="inline">SYS_DOCTOR_FORM</code>)</p>

        <p style="font-size: 14px;">
            <strong>สถานะในตาราง <code class="inline">sys_app_script</code> (Read-Only):</strong>
            @if(! $cfScriptsStatus['ok'])
                <span class="badge badge-err">เชื่อมต่อ HOSxP ไม่ได้</span>
                <span class="muted">({{ $cfScriptsStatus['error'] }})</span>
            @else
                @foreach(['SYS_SCREEN_FORM' => 'ห้องซักประวัติ', 'SYS_DOCTOR_FORM' => 'ห้องตรวจแพทย์'] as $scriptName => $label)
                    @php $item = $cfScriptsStatus['scripts'][$scriptName] ?? ['exists' => false]; @endphp
                    <span style="display: inline-block; margin-right: 10px;">
                        <code class="inline">{{ $scriptName }}</code> ({{ $label }}):
                        @if($item['exists'])
                            <span class="badge badge-warn">มีสคริปต์เดิมอยู่แล้ว ({{ $item['script_length'] }} bytes{{ $item['has_dfm'] ? ', มี DFM' : '' }})</span>
                        @else
                            <span class="badge badge-ok">ยังไม่มี (พร้อมติดตั้งใหม่)</span>
                        @endif
                    </span>
                @endforeach
            @endif
        </p>

        <p style="font-size: 14px;"><strong>1A) Pascal Script สำหรับ <code class="inline">SYS_DOCTOR_FORM</code> (หน้าห้องตรวจแพทย์ — หน้าต่าง 3 ปุ่ม: Hub Menu, IPD, ปิดหน้าต่าง):</strong></p>
        <pre id="cfDoctorPascalBox">{{ $cfDoctorPascalScript }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('cfDoctorPascalBox', this)">คัดลอก Pascal Script (SYS_DOCTOR_FORM)</button>
        </div>

        <p style="font-size: 14px; margin-top: 14px;"><strong>1B) Pascal Script สำหรับ <code class="inline">SYS_SCREEN_FORM</code> (หน้าซักประวัติ — เปิดหน้า Hub Menu ทันที):</strong></p>
        <pre id="cfPascalBox">{{ $cfPascalScript }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('cfPascalBox', this)">คัดลอก Pascal Script (SYS_SCREEN_FORM)</button>
        </div>

        <p style="font-size: 14px; margin-top: 14px;"><strong>2) SQL สำหรับ Backup และติดตั้งทั้ง 2 สคริปต์ลง <code class="inline">sys_app_script</code> (รันใน MySQL ของ HOSxP — เข้ารหัส TIS-620 แล้ว):</strong></p>
        <pre id="cfSqlBox">{{ $cfSqlInstall }}</pre>
        <div class="row">
            <button type="button" class="btn" onclick="copyText('cfSqlBox', this)">คัดลอก SQL ติดตั้งปุ่ม CF</button>
        </div>

        <ol style="margin-top: 14px;">
            <li><strong>สำรองข้อมูลก่อนเสมอ:</strong> หากสถานะด้านบนพบว่ามีสคริปต์เดิมอยู่แล้ว (เช่น ThaiCVRisk หรือ XEDSCustom) ให้ Backup ก่อนทับทุกครั้ง</li>
            <li>นำ Pascal Script ด้านบนไปวางใน <code class="inline">SYS_DOCTOR_FORM</code> / <code class="inline">SYS_SCREEN_FORM</code> (หรือรันคำสั่ง SQL ด้านบนในฐานข้อมูล HOSxP)</li>
            <li>เมื่อแพทย์กดปุ่ม <strong>CF</strong> ในห้องตรวจแพทย์ จะขึ้นหน้าต่างให้เลือก <strong>1. หน้า Hub Menu</strong>, <strong>2. ระบบผู้ป่วยใน (IPD)</strong>, หรือ <strong>ปิดหน้าต่างนี้</strong> โดยเปิด Chrome และล็อกอินให้อัตโนมัติ</li>
        </ol>
    </div>
</div>

<script>
function copyText(id, btn) {
    var el = document.getElementById(id);
    if (!el) return;
    var text = el.innerText || el.textContent || '';
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
            var old = btn.innerText;
            btn.innerText = 'คัดลอกแล้ว!';
            setTimeout(function() { btn.innerText = old; }, 1500);
        });
    }
}
</script>
</body>
</html>
