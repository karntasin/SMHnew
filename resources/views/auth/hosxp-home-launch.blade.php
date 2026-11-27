<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>เข้าสู่ระบบ SMH จาก HOSxP</title>
</head>
<body style="margin:0;padding:24px;font-family:Tahoma,'Segoe UI',sans-serif;background:#f1f5f9;color:#0f172a;">
    <div style="max-width:480px;margin:40px auto;background:#ffffff;border:1px solid #cbd5e1;border-radius:10px;padding:28px;">
        <h1 style="margin:0 0 8px 0;font-size:20px;color:#0f172a;">ระบบบริหารโรงพยาบาล (SMH)</h1>
        <p style="margin:0 0 20px 0;font-size:14px;color:#475569;">เชื่อมต่อการเข้าสู่ระบบอัตโนมัติจาก HOSxP v3 (Read-Only)</p>

        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:20px;font-size:14px;line-height:1.6;">
            <div><strong>เครื่อง (IP):</strong> {{ $clientIp }}</div>
            <div>
                <strong>ผู้ใช้งาน HOSxP:</strong>
                @if($opdName)
                    {{ $opdName }}
                @else
                    ไม่พบสถานะออนไลน์ใน HOSxP
                @endif
            </div>
        </div>

        <a href="{{ $chromeUrl }}" style="display:block;width:100%;box-sizing:border-box;text-align:center;text-decoration:none;padding:14px 16px;border-radius:8px;font-size:15px;font-weight:bold;background:#0284c7;color:#ffffff;">เปิดใน Google Chrome (เข้าสู่ระบบอัตโนมัติ)</a>

        <div style="margin-top:18px;padding:14px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;font-size:12px;color:#78350f;line-height:1.6;">
            <div style="font-weight:bold;margin-bottom:6px;">ติดตั้งครั้งแรกบนเครื่องนี้ (ทำครั้งเดียว):</div>
            <div>1. ดาวน์โหลดตัวติดตั้ง: <a href="{{ $chromeRegUrl }}" style="color:#0369a1;font-weight:bold;text-decoration:underline;">ดาวน์โหลด smh-chrome.reg</a></div>
            <div>2. ดับเบิลคลิกไฟล์ <strong>smh-chrome.reg</strong> ที่โหลดมา แล้วกด <strong>Yes / OK</strong></div>
            <div>3. กลับมากดปุ่มสีฟ้าด้านบน จะเปิด Google Chrome และเข้าสู่ระบบให้อัตโนมัติ</div>
        </div>
    </div>
</body>
</html>
