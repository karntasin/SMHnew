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
        /* อนุผนวก ๓ แบบหนังสือภายใน ทบ.: บน 1.5 ซม., ขวา 2 ซม., ล่าง 1.5 ซม., ซ้าย 3 ซม. */
        @page {
            margin: 15mm 20mm 15mm 30mm;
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
            line-height: 15.5pt;
        }
        table {
            border-collapse: collapse;
            font-size: 16pt;
            line-height: 15.5pt;
            width: 100%;
        }
        p {
            margin: 0;
            padding: 0;
            max-width: 100%;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .lbl {
            font-weight: bold;
        }
        .header-table {
            width: 100%;
            table-layout: fixed;
        }
        .header-table td {
            vertical-align: bottom;
            padding: 0;
        }
        .meta-table {
            width: 100%;
            table-layout: fixed;
            margin-top: 4pt;
        }
        .meta-table td {
            vertical-align: top;
            padding: 0 0 1pt 0;
            font-size: 16pt;
            line-height: 15.5pt;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .salutation {
            margin-top: 6pt;
            font-size: 16pt;
            line-height: 15.5pt;
        }
        .content-body {
            text-align: left;
            font-size: 16pt;
            line-height: 15.5pt;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        .indent-para {
            text-indent: 25mm;
            margin-top: 6pt;
        }
        .sig-wrapper {
            width: 100%;
            table-layout: fixed;
            margin-top: 22pt;
            page-break-inside: avoid;
        }
        .director-section {
            margin-top: 12pt;
            border-top: 0.5pt solid #000;
            padding-top: 8pt;
            page-break-inside: avoid;
        }
    </style>
</head>
<body>
    <!-- หัวบันทึกข้อความ: ครุฑสูง 1.5 ซม. กว้าง 1.38 ซม. ห่างขอบบน 1.5 ซม. -->
    <table class="header-table">
        <tr>
            <td style="width: 15%; vertical-align: bottom;">
                @if(!empty($garudaSrc))
                    <img src="{{ $garudaSrc }}" style="height: 15mm; width: 13.8mm; display: block;" alt="ตราครุฑ">
                @endif
            </td>
            <td style="width: 70%; text-align: center; vertical-align: bottom;">
                <div style="font-size: 29pt; font-weight: bold; line-height: 29pt;">บันทึกข้อความ</div>
            </td>
            <td style="width: 15%;"></td>
        </tr>
    </table>

    <!-- ส่วนหัว: ส่วนราชการ / ที่-วันที่ (วันที่เริ่มที่กึ่งกลาง 50%) / เรื่อง -->
    <table class="meta-table">
        <tr>
            <td colspan="2">
                <span class="lbl">ส่วนราชการ</span>&nbsp;&nbsp;{{ $agencyName }}
            </td>
        </tr>
        <tr>
            <td style="width: 50%; padding-right: 6pt;">
                <span class="lbl">ที่</span>&nbsp;&nbsp;{{ $document->document_number ?: '-' }}
            </td>
            <td style="width: 50%;">
                <span class="lbl">วันที่</span>&nbsp;&nbsp;{{ $thaiDate }}
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="lbl">เรื่อง</span>&nbsp;&nbsp;{{ $document->title }}
            </td>
        </tr>
    </table>

    <!-- คำขึ้นต้น (1 Enter + Before 6pt) -->
    <div class="salutation">
        เรียน&nbsp;&nbsp;ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท
    </div>

    <!-- เนื้อหา: ย่อหน้า 2.5 ซม. ระยะห่าง Before 6pt ไม่มีเส้นขีดคั่น -->
    <div class="content-body">
        @foreach($memoParagraphs ?? [] as $para)
            <p class="indent-para">{!! str_replace("\u{200B}", '<span style="font-size: 0.1pt;"> </span>', e($para)) !!}</p>
        @endforeach
    </div>

    <!-- ส่วนลงชื่อผู้เสนอ (เริ่มที่กึ่งกลาง 50% -> ยศและลายมือชื่อ / (พิมพ์ชื่อเต็ม) / ตำแหน่ง) -->
    <table class="sig-wrapper">
        <tr>
            <td style="width: 50%;"></td>
            <td style="width: 50%; vertical-align: top;">
                <table style="width: auto; margin: 0 auto; border-collapse: collapse;">
                    <tr>
                        <td style="text-align: right; vertical-align: bottom; padding-right: 4pt; white-space: nowrap;">
                            {{ $senderPrefix ?? '' }}
                        </td>
                        <td style="text-align: center; vertical-align: bottom; line-height: 15.5pt;">
                            .............................................................
                        </td>
                    </tr>
                    <tr>
                        <td></td>
                        <td style="text-align: center; line-height: 15.5pt;">
                            <div style="margin-top: 2pt;">( {{ $senderName }} )</div>
                            <div>{{ $senderPosition }}</div>
                            @if(!empty($submitThaiDate))
                                <div style="font-size: 14pt;">{{ $submitThaiDate }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- ส่วนความเห็น / คำสั่งการผู้อำนวยการ -->
    <div class="director-section">
        <div style="font-weight: bold; font-size: 16pt; line-height: 15.5pt; margin-bottom: 2pt;">
            ความเห็น / คำสั่งการผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท
        </div>

        <div style="margin-bottom: 2pt; font-size: 16pt; line-height: 15.5pt;">
            <span class="lbl">ผลการพิจารณา:</span>
            @if($isApproved)
                <span style="font-weight: bold;">&nbsp;&nbsp;[&nbsp;&#x2714;&nbsp;]&nbsp;อนุมัติ / สั่งการ</span>
                <span style="color: #555;">&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;ไม่อนุมัติ</span>
            @elseif($document->status === 'rejected')
                <span style="color: #555;">&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;อนุมัติ / สั่งการ</span>
                <span style="font-weight: bold;">&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&#x2714;&nbsp;]&nbsp;ไม่อนุมัติ / ส่งกลับแก้ไข</span>
            @else
                <span>&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;อนุมัติ / สั่งการ&nbsp;&nbsp;&nbsp;&nbsp;[&nbsp;&nbsp;&nbsp;]&nbsp;ไม่อนุมัติ</span>
            @endif
        </div>

        <div style="margin-bottom: 4pt; line-height: 15.5pt;">
            <span class="lbl">คำสั่งการ:</span>&nbsp;&nbsp;{{ trim((string) $directorComment) ?: '..........................................................................................................................' }}
        </div>

        <table style="width: 100%; table-layout: fixed; margin-top: 4pt;">
            <tr>
                <td style="width: 50%; text-align: center; vertical-align: middle;">
                    @if(!empty($directorStampSrc))
                        <img src="{{ $directorStampSrc }}" style="max-height: 55px; max-width: 100px; object-fit: contain;" alt="ตราประทับ">
                    @endif
                </td>
                <td style="width: 50%; vertical-align: top;">
                    <table style="width: auto; margin: 0 auto; border-collapse: collapse;">
                        <tr>
                            <td style="text-align: right; vertical-align: middle; padding-right: 4pt; white-space: nowrap;">
                                {{ $directorPrefix ?? '' }}
                            </td>
                            <td style="text-align: center; vertical-align: middle; line-height: 15.5pt;">
                                @if(!empty($isSigned) && !empty($directorSigSrc))
                                    <div style="line-height: 1; margin-bottom: 12pt;">
                                        <img src="{{ $directorSigSrc }}" style="height: 18pt; max-width: 70pt; width: auto; object-fit: contain; vertical-align: middle;" alt="ลายเซ็น ผอ.">
                                    </div>
                                @else
                                    <div style="padding-top: 12pt; padding-bottom: 2pt;">
                                        .............................................................
                                    </div>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td></td>
                            <td style="text-align: center; line-height: 15.5pt;">
                                <div style="margin-top: 0;">( {{ $directorName }} )</div>
                                <div>{{ $directorPosition ?? 'ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท' }}</div>
                                @if(!empty($directorSignedDate))
                                    <div style="font-size: 14pt;">{{ $directorSignedDate }}</div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
