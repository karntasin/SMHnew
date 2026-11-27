<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>บันทึกข้อความ - {{ $document->document_number ?: $document->title }}</title>
    <style>
        @font-face {
            font-family: 'thsarabunnew';
            font-style: normal;
            font-weight: normal;
            src: url('{{ $fontRegularUri }}') format('truetype');
        }
        @font-face {
            font-family: 'thsarabunnew';
            font-style: normal;
            font-weight: bold;
            src: url('{{ $fontBoldUri }}') format('truetype');
        }
        @page {
            margin: 20mm 20mm 20mm 25mm;
            size: A4 portrait;
        }
        * {
            box-sizing: border-box;
            font-family: 'thsarabunnew', 'sarabun', DejaVu Sans, sans-serif;
        }
        body {
            margin: 0;
            padding: 0;
            color: #000;
            font-size: 16pt;
            line-height: 22pt;
        }
        table {
            border-collapse: collapse;
            font-size: 16pt;
            line-height: 22pt;
            width: 100%;
        }
        p {
            margin: 0;
            padding: 0;
        }
        .header-table td {
            vertical-align: middle;
        }
        .meta-table td {
            vertical-align: top;
            padding-bottom: 4pt;
            font-size: 16pt;
            line-height: 22pt;
        }
        .lbl {
            font-weight: bold;
        }
        .content-body {
            text-align: justify;
            margin-top: 8pt;
            font-size: 16pt;
            line-height: 22pt;
        }
        .indent {
            text-indent: 25mm;
        }
        .director-box {
            margin-top: 20pt;
            border: 1pt solid #000;
            padding: 10pt 14pt;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <table class="header-table" style="width: 100%;">
        <tr>
            <td style="width: 20%; vertical-align: top;">
                @if(!empty($garudaSrc))
                    <img src="{{ $garudaSrc }}" style="height: 55px; width: auto;" alt="ตราครุฑ">
                @endif
            </td>
            <td style="width: 60%; text-align: center; vertical-align: middle;">
                <div style="font-size: 26pt; font-weight: bold; line-height: 28pt;">บันทึกข้อความ</div>
            </td>
            <td style="width: 20%;"></td>
        </tr>
    </table>

    <table class="meta-table" style="width: 100%; margin-top: 12pt;">
        <tr>
            <td colspan="2">
                <span class="lbl">ส่วนราชการ</span>
                <span>&nbsp;{{ $agencyName }}</span>
            </td>
        </tr>
        <tr>
            <td style="width: 55%;">
                <span class="lbl">ที่</span>
                <span>&nbsp;{{ $document->document_number ?: '-' }}</span>
            </td>
            <td style="width: 45%; text-align: left;">
                <span class="lbl">วันที่</span>
                <span>&nbsp;{{ $thaiDate }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="lbl">เรื่อง</span>
                <span>&nbsp;{{ $document->title }}</span>
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="lbl">เรียน</span>
                <span>&nbsp;ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท</span>
            </td>
        </tr>
    </table>

    <div style="border-bottom: 0.5pt solid #000; margin: 6pt 0 12pt 0;"></div>

    <div class="content-body">
        @if(!empty($summaryText))
            <div style="margin-bottom: 10pt;">
                <span class="lbl">สรุปสาระสำคัญสำหรับนำเรียน ผอ. (AI Summary):</span>
                <div class="indent" style="margin-top: 2pt; white-space: pre-line;">{{ $summaryText }}</div>
            </div>
        @endif

        @if(!empty($descriptionText))
            <div style="margin-bottom: 10pt;">
                <span class="lbl">รายละเอียดเพิ่มเติม:</span>
                <div class="indent" style="margin-top: 2pt; white-space: pre-line;">{{ $descriptionText }}</div>
            </div>
        @endif
    </div>

    <!-- ส่วนลงชื่อผู้ส่ง -->
    <table style="width: 100%; margin-top: 18pt; page-break-inside: avoid;">
        <tr>
            <td style="width: 45%;"></td>
            <td style="width: 55%; text-align: center;">
                <div>(ลงชื่อ).................................................................</div>
                <div style="margin-top: 4pt;">( {{ $senderName }} )</div>
                <div style="margin-top: 2pt; font-size: 15pt;">ตำแหน่ง {{ $senderPosition }}</div>
                <div style="margin-top: 2pt; font-size: 15pt;">{{ $submitThaiDate }}</div>
            </td>
        </tr>
    </table>

    <!-- ส่วนรายละเอียด ของ ผอ. ต่อท้าย -->
    <div class="director-box">
        <div style="font-weight: bold; font-size: 17pt; margin-bottom: 6pt; border-bottom: 0.5pt solid #ccc; padding-bottom: 3pt;">
            ความเห็น / คำสั่งการผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท
        </div>

        <div style="margin-bottom: 6pt; font-size: 16pt;">
            <span class="lbl">ผลการพิจารณา:</span>
            @if($isApproved)
                <span style="font-weight: bold; color: #047857;">&nbsp;[&nbsp;&#x2714;&nbsp;]&nbsp;อนุมัติ / สั่งการ</span>
                <span style="color: #666;">&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;ไม่อนุมัติ</span>
            @elseif($document->status === 'rejected')
                <span style="color: #666;">&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;อนุมัติ / สั่งการ</span>
                <span style="font-weight: bold; color: #b91c1c;">&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&#x2714;&nbsp;]&nbsp;ไม่อนุมัติ / ส่งกลับแก้ไข</span>
            @else
                <span>&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;อนุมัติ / สั่งการ&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;ไม่อนุมัติ</span>
            @endif
        </div>

        <div style="margin-bottom: 10pt;">
            <span class="lbl">ข้อสั่งการผู้อำนวยการ *:</span>
            <div style="margin-top: 3pt; padding: 5pt 8pt; background-color: #fafafa; border-left: 2pt solid #000; font-size: 16pt; line-height: 22pt; min-height: 30pt; white-space: pre-line;">
                {{ $directorComment ?: '................................................................................................................................................................' }}
            </div>
        </div>

        <table style="width: 100%; margin-top: 8pt;">
            <tr>
                <td style="width: 40%;"></td>
                <td style="width: 60%; text-align: center;">
                    @if(!empty($directorSigSrc))
                        <div style="margin-bottom: -10pt;">
                            <img src="{{ $directorSigSrc }}" style="max-height: 55px; max-width: 180px; object-fit: contain;" alt="ลายเซ็น ผอ.">
                        </div>
                    @else
                        <div>(ลงชื่อ).................................................................</div>
                    @endif
                    <div style="margin-top: 10pt; font-weight: bold;">( {{ $directorName }} )</div>
                    <div style="margin-top: 2pt;">ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท</div>
                    @if(!empty($directorSignedDate))
                        <div style="margin-top: 2pt; font-size: 14pt; color: #333;">{{ $directorSignedDate }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
