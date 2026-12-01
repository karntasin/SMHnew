<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รายงานข้อมูลรายแผนก</title>
    <style>
        @font-face {
            font-family: 'sarabun';
            font-style: normal;
            font-weight: normal;
            src: url('{{ $fontRegularUri }}') format('truetype');
        }
        @font-face {
            font-family: 'sarabun';
            font-style: normal;
            font-weight: bold;
            src: url('{{ $fontBoldUri }}') format('truetype');
        }
        @page { margin: 16px 22px 26px 22px; }
        * { box-sizing: border-box; font-family: 'sarabun', sans-serif; }
        body { font-size: 9.8px; color: #0f172a; line-height: 1.4; margin: 0; background: #ffffff; }

        /* Executive Hero Header */
        .hero-wrap {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid #1e293b;
            border-bottom: 3px solid #d97706;
        }
        .hero-main {
            width: 68%;
            background: #0f172a;
            color: #ffffff;
            padding: 11px 14px;
            vertical-align: middle;
        }
        .hero-side {
            width: 32%;
            background: #1e293b;
            color: #f8fafc;
            padding: 10px 14px;
            text-align: right;
            vertical-align: middle;
            border-left: 1px solid #334155;
        }
        .hero-brand-tbl { width: 100%; border-collapse: collapse; }
        .hero-logo-cell { width: 62px; vertical-align: middle; padding-right: 11px; }
        .hero-logo-box {
            width: 56px;
            height: 56px;
            background: #ffffff;
            border-radius: 10px;
            padding: 3px;
            border: 1.5px solid #fbbf24;
            text-align: center;
        }
        .hero-logo-box img { width: 48px; height: 48px; object-fit: contain; display: block; margin: 0 auto; }
        .hero-eyebrow {
            font-size: 8.5px;
            color: #fde68a;
            font-weight: bold;
            letter-spacing: 0.04em;
            margin-bottom: 2px;
        }
        .hero-main h1 { font-size: 16.5px; margin: 0 0 2px 0; font-weight: bold; color: #ffffff; line-height: 1.2; }
        .hero-sub { font-size: 9.5px; color: #cbd5e1; margin: 0; }
        .hero-badge {
            display: inline-block;
            background: #312e81;
            border: 1px solid #6366f1;
            color: #e0e7ff;
            border-radius: 999px;
            padding: 1px 8px;
            font-size: 8px;
            font-weight: bold;
            margin-bottom: 4px;
        }
        .hero-period-label { font-size: 8px; color: #94a3b8; }
        .hero-period-val { font-size: 10.5px; font-weight: bold; color: #ffffff; margin: 1px 0 3px 0; }
        .hero-generated { font-size: 8px; color: #94a3b8; }

        h2 {
            font-size: 11.5px;
            margin: 13px 0 6px 0;
            color: #1e3a8a;
            font-weight: bold;
            background: #f1f5f9;
            border-left: 4px solid #4338ca;
            padding: 4px 8px;
            border-radius: 0 6px 6px 0;
            page-break-after: avoid;
        }
        .zone {
            border-radius: 8px; padding: 8px 12px; margin: 12px 0 8px 0;
            border: 1px solid #cbd5e1;
        }
        .zone-qi { background: #fffbeb; border-color: #fcd34d; }
        .zone-ops { background: #f0f9ff; border-color: #7dd3fc; }
        .zone .ztitle { font-size: 11.5px; font-weight: bold; margin: 0 0 2px 0; }
        .zone-qi .ztitle { color: #92400e; }
        .zone-ops .ztitle { color: #0c4a6e; }
        .zone .znote { font-size: 8.5px; color: #64748b; margin: 0; }

        .kpi-row { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 7px -6px; }
        .kpi-row td { width: 25%; vertical-align: top; padding: 0; }
        .kpi {
            border: 1px solid #dbe3ef;
            border-top: 2.5px solid #0284c7;
            border-radius: 7px;
            padding: 7px 9px;
            background: #f8fafc;
        }
        .kpi-indigo { background: #eef2ff; border-color: #c7d2fe; border-top-color: #4f46e5; }
        .kpi-teal { background: #f0fdfa; border-color: #99f6e4; border-top-color: #0d9488; }
        .kpi-sky { background: #f0f9ff; border-color: #bae6fd; border-top-color: #0284c7; }
        .kpi-amber { background: #fffbeb; border-color: #fde68a; border-top-color: #d97706; }
        .kpi-emerald { background: #ecfdf5; border-color: #a7f3d0; border-top-color: #059669; }
        .kpi .label { font-size: 8.5px; color: #475569; }
        .kpi .value { font-size: 13px; font-weight: bold; color: #0f172a; margin-top: 1px; }
        .kpi .sub { font-size: 7.8px; color: #64748b; margin-top: 1px; }

        .panel-grid { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px 8px -8px; }
        .panel-grid td.half { width: 50%; vertical-align: top; padding: 0; }
        .panel-box {
            border: 1px solid #dbe3ef;
            border-radius: 7px;
            padding: 8px 10px;
            background: #ffffff;
            page-break-inside: avoid;
        }
        .panel-title { font-size: 9.5px; font-weight: bold; color: #1e293b; margin-bottom: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }

        .bar-track { width: 100%; height: 6px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-top: 2px; }
        .bar-fill { height: 6px; border-radius: 4px; background: #4f46e5; }
        .bar-teal { background: #0d9488; }
        .bar-sky { background: #0284c7; }
        .bar-emerald { background: #059669; }
        .bar-amber { background: #d97706; }

        table.data { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.data th {
            background: #1e293b;
            color: #ffffff;
            font-weight: bold;
            font-size: 8.5px;
            text-align: left;
            padding: 5px 5px;
            border: 1px solid #334155;
        }
        table.data th.num { text-align: right; }
        table.data td { padding: 4.5px 5px; border: 1px solid #e2e8f0; vertical-align: middle; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.data tr.total-row td {
            background: #e0e7ff !important;
            color: #1e1b4b;
            font-weight: bold;
            border-top: 1.5px solid #4338ca;
            border-bottom: 2px solid #4338ca;
        }
        .code-pill {
            display: inline-block;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 0 4px;
            font-size: 8.5px;
            color: #334155;
            font-weight: bold;
        }
        .num { text-align: right; white-space: nowrap; }
        .footer {
            margin-top: 14px;
            font-size: 8px;
            color: #64748b;
            border-top: 1.5px solid #cbd5e1;
            padding-top: 6px;
        }
        .muted { color: #94a3b8; font-style: italic; }
    </style>
</head>
<body>
    @php
        $showAll = blank($section);
        $show = fn (string $key) => $showAll || $section === $key;
        $src = $source ?? 'ovst';
        $isIpd = $src === 'ipt';
        $isLab = $src === 'lab';
        $isXray = $src === 'xray';
        $isCheckup = $src === 'checkup';
        $isOpdScreen = $src === 'opd_screen';
        $waitMode = $waitMode ?? null;
        $isEr = $waitMode === 'er';
        $isClinic = $waitMode === 'clinic';
        $isVisitLayout = $isOpdScreen || $isEr || $isClinic;
        $visitLabel = $isIpd ? 'Admit (AN)' : ($isLab ? 'ใบสั่งแล็บ' : ($isXray ? 'รายการตรวจ' : ($isCheckup ? 'ผู้รับบริการ' : ($isOpdScreen ? 'ครั้งคัดกรอง' : ($isEr ? 'ครั้งรับบริการ ER' : 'ครั้งรับบริการ (VN)')))));
        $visitUnit = $isIpd ? 'admit' : ($isLab ? 'order' : ($isXray ? 'exam' : ($isCheckup ? 'คน' : 'ครั้ง')));
        $resolvedWards = $department['resolved_wards'] ?? [];
        $sourceBadge = match ($src) {
            'ipt' => 'IPD (ipt)',
            'lab' => 'LAB (lab_head)',
            'xray' => 'XRAY (xray_head/report)',
            'checkup' => 'CHECKUP (ovst pttype=40)',
            'opd_screen' => 'OPD SCREEN (ovst+opdscreen)',
            default => $waitMode === 'er' ? 'ER (ovst+service_time)' : ($waitMode === 'clinic' ? 'CLINIC (ovst+service_time)' : 'OPD (ovst)'),
        };
        $regiments = $regiments ?? [];
        $personnel = $personnel ?? [];
        $ages = $ages ?? [];
        $labStatus = $labStatus ?? [];
        $labMarkers = $labMarkers ?? [];
        $waitBands = $waitBands ?? [];
        $waitStages = $waitStages ?? [];
        $waitQueue = $waitQueue ?? [];
        $waitLabQueue = $waitLabQueue ?? [];
        $waitPharmacyQueue = $waitPharmacyQueue ?? [];
        $waitEnabled = $isVisitLayout || $waitMode || ! empty($waitQueue) || ! empty($waitStages);
        $vitals = $vitals ?? [];
        $erTypes = $erTypes ?? [];
        $erPtTypes = $erPtTypes ?? [];
        $specialties = $specialties ?? [];
        $visitStatus = $visitStatus ?? [];
        $destinations = $destinations ?? [];
        $complaints = $complaints ?? [];
        $weekdays = $weekdays ?? [];
        $formatTat = function ($minutes) {
            $m = (float) $minutes;
            if ($m <= 0) return '-';
            if ($m < 60) return number_format($m, 1).' นาที';
            return floor($m / 60).' ชม. '.round($m % 60).' นาที';
        };
        $forms = $forms ?? [];
        $items = $items ?? [];
        $groups = $groups ?? [];
        $serviceFees = $serviceFees ?? [];
        $paymentStatus = $paymentStatus ?? [];
        $requestDepartments = $requestDepartments ?? [];
    @endphp

    <table class="hero-wrap">
        <tr>
            <td class="hero-main">
                <table class="hero-brand-tbl">
                    <tr>
                        @if (!empty($hospitalLogoUri))
                            <td class="hero-logo-cell">
                                <div class="hero-logo-box">
                                    <img src="{{ $hospitalLogoUri }}" alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท">
                                </div>
                            </td>
                        @endif
                        <td style="vertical-align: middle;">
                            <div class="hero-eyebrow">{{ $hospitalName }} · FORT SURASINGHANAT HOSPITAL</div>
                            <h1>
                                @if ($sectionLabel)
                                    {{ $sectionLabel }}
                                @else
                                    รายงานข้อมูล{{ $department['name'] }}
                                @endif
                            </h1>
                            <p class="hero-sub">
                                {{ $department['name'] }} · รหัสแผนก {{ $department['code'] }}
                                @if ($isIpd && count($resolvedWards))
                                    · หอ
                                    @foreach ($resolvedWards as $w)
                                        {{ $w['name'] }}@if (!$loop->last), @endif
                                    @endforeach
                                @endif
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
            <td class="hero-side">
                <div class="hero-badge">{{ $sourceBadge }}</div>
                <div class="hero-period-label">ช่วงวันที่รายงาน (พ.ศ.)</div>
                <div class="hero-period-val">{{ $startLabel }} – {{ $endLabel }}</div>
                <div class="hero-generated">จัดทำเมื่อ {{ $generatedAt }} น.</div>
            </td>
        </tr>
    </table>

    @if ($isVisitLayout && ($show('wait_time') || $show('vitals') || $show('er_types')))
        <div class="zone zone-qi">
            <p class="ztitle">โซนตัวชี้วัดคุณภาพ {{ $isOpdScreen ? '(QI-OPD)' : ($isEr ? '(ER)' : '') }}</p>
            <p class="znote">ระยะเวลารอคอยจากตาราง service_time ตามแนวทาง HOSxP · เป้า ≤ {{ $summary['wait_target_minutes'] ?? 60 }} นาที</p>
        </div>
        <table class="kpi-row">
            <tr>
                <td><div class="kpi"><div class="label">% มีบันทึกคัดกรอง</div><div class="value">{{ $formatBaht($summary['screen_rate'] ?? 0) }}%</div></div></td>
                <td><div class="kpi"><div class="label">% ตามเป้า ≤{{ $summary['wait_target_minutes'] ?? 60 }} นาที</div><div class="value">{{ $formatBaht($summary['within_wait_rate'] ?? 0) }}%</div></div></td>
                <td><div class="kpi"><div class="label">เวลารอเฉลี่ย</div><div class="value">{{ $formatBaht($summary['avg_los_minutes'] ?? 0) }}</div></div></td>
                <td><div class="kpi"><div class="label">รอเกิน 60 นาทีวันนี้</div><div class="value">{{ $formatNum($summary['waiting_over_60'] ?? 0) }}</div></div></td>
            </tr>
        </table>
    @endif

    @if ($waitEnabled && $show('wait_time'))
        <h2>{{ $sectionLabels['wait_time'] ?? 'ระยะเวลารอคอย' }}</h2>
        <p class="muted">
            ข้อมูลจากตาราง service_time ของ HOSxP
            · OPD นับรอพบแพทย์จาก service4 ถึง service5 เป้า ≤ {{ $summary['wait_target_minutes'] ?? 60 }} นาที
            · ชั่วโมงอยู่ใน รพ. นับจาก service20 ถึงเวลาปัจจุบัน
            · กำลังรอวันนี้ {{ $formatNum($summary['waiting_now'] ?? 0) }} ราย
            · รอ LAB {{ $formatNum($summary['waiting_lab'] ?? 0) }} ราย (service13 → 14)
            · รอจ่ายยา {{ $formatNum($summary['waiting_pharmacy'] ?? 0) }} ราย (service6 → 16)
            · รอเกินเกณฑ์ {{ $formatNum($summary['waiting_over_60'] ?? 0) }} ราย
        </p>
        @if (!empty($waitStages))
            <table class="data">
                <thead><tr><th>ขั้นตอน</th><th class="num">เฉลี่ย (นาที)</th><th class="num">จำนวนที่วัดได้</th><th class="num">เกินเป้า</th></tr></thead>
                <tbody>
                    @foreach ($waitStages as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatBaht($row['avg'] ?? 0) }}</td>
                            <td class="num">{{ $formatNum($row['measured'] ?? 0) }}</td>
                            <td class="num">{{ $formatNum($row['over_target'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if (empty($waitBands))
            <p class="muted">ไม่มีข้อมูลระยะเวลาในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>ช่วงเวลารอ</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($waitBands as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if (!empty($waitQueue))
            <h2>คิวที่กำลังรอวันนี้</h2>
            <table class="data">
                <thead><tr><th>HN</th><th>ผู้ป่วย</th><th>มาถึง</th><th>สถานะ</th><th class="num">อยู่ใน รพ. (นาที)</th><th class="num">รอพบแพทย์ (นาที)</th></tr></thead>
                <tbody>
                    @foreach ($waitQueue as $row)
                        <tr>
                            <td>{{ $row['hn'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['arrived_at'] }}</td>
                            <td>{{ $row['stage'] }}{{ !empty($row['er_type']) ? ' · '.$row['er_type'] : '' }}</td>
                            <td class="num">{{ $row['in_hospital'] !== null ? $formatNum($row['in_hospital']) : '-' }}</td>
                            <td class="num">{{ $row['waited'] !== null ? $formatNum($row['waited']) : '-' }}{{ !empty($row['alert']) ? ' *' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if (!empty($waitLabQueue))
            <h2>กำลังรอผล LAB วันนี้</h2>
            <table class="data">
                <thead><tr><th>HN</th><th>ผู้ป่วย</th><th>รับ LAB</th><th class="num">รอผล (นาที)</th></tr></thead>
                <tbody>
                    @foreach ($waitLabQueue as $row)
                        <tr>
                            <td>{{ $row['hn'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['lab_start'] ?? $row['arrived_at'] ?? '-' }}</td>
                            <td class="num">{{ $formatNum($row['waited'] ?? 0) }}{{ !empty($row['alert']) ? ' *' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if (!empty($waitPharmacyQueue))
            <h2>กำลังรอจ่ายยาวันนี้</h2>
            <table class="data">
                <thead><tr><th>HN</th><th>ผู้ป่วย</th><th>เริ่ม Key ยา</th><th class="num">รอจ่ายยา (นาที)</th></tr></thead>
                <tbody>
                    @foreach ($waitPharmacyQueue as $row)
                        <tr>
                            <td>{{ $row['hn'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $row['lab_start'] ?? $row['arrived_at'] ?? '-' }}</td>
                            <td class="num">{{ $formatNum($row['waited'] ?? 0) }}{{ !empty($row['alert']) ? ' *' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('er_types') && (!empty($erTypes) || !empty($erPtTypes)))
        <h2>{{ $sectionLabels['er_types'] ?? 'ระดับความฉุกเฉิน / ประเภทผู้ป่วย ER' }}</h2>
        @if (!empty($erTypes))
            <table class="data">
                <thead><tr><th>ระดับความฉุกเฉิน</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($erTypes as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if (!empty($erPtTypes))
            <table class="data">
                <thead><tr><th>ประเภทผู้ป่วย ER</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($erPtTypes as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('vitals'))
        <h2>{{ $sectionLabels['vitals'] ?? 'สัญญาณชีพและการคัดกรอง' }}</h2>
        @if (empty($vitals))
            <p class="muted">ไม่มีข้อมูลสัญญาณชีพในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>รายการ</th><th class="num">จำนวน</th><th class="num">%</th></tr></thead>
                <tbody>
                    @foreach ($vitals as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            <td class="num">{{ $formatBaht($row['rate'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && ($show('summary') || $show('trend') || $show('ages') || $show('specialties') || $show('visit_status') || $show('destinations') || $show('complaints') || $show('diagnoses') || $show('rights') || $show('weekdays') || $show('hourly')))
        <div class="zone zone-ops">
            <p class="ztitle">โซนรายงานทั่วไป / ปฏิบัติการ</p>
            <p class="znote">ปริมาณงาน แนวโน้ม การไหลเวียนผู้ป่วย และสิทธิการรักษา — ไม่ใช่ตัวชี้วัด QI โดยตรง</p>
        </div>
    @endif

    @if ($show('summary'))
        <h2>{{ $sectionLabels['summary'] ?? 'สรุปภาพรวม' }}</h2>
        @if ($isVisitLayout)
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">{{ $visitLabel }}</div><div class="value">{{ $formatNum($summary['visits'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">คัดกรองแล้ว</div><div class="value">{{ $formatNum($summary['screened'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มูลค่ารวม (บาท)</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }}</div></div></td>
                </tr>
            </table>
        @elseif ($isCheckup)
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">ผู้รับบริการ (VN)</div><div class="value">{{ $formatNum($summary['visits'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มีผล Lab</div><div class="value">{{ $formatNum($summary['with_lab'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ผล Lab ปกติ</div><div class="value">{{ $formatNum($summary['lab_normal'] ?? 0) }}</div></div></td>
                </tr>
            </table>
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">ผล Lab ผิดปกติ</div><div class="value">{{ $formatNum($summary['lab_abnormal'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ยังไม่มีผล Lab</div><div class="value">{{ $formatNum($summary['lab_pending'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">หน่วยงาน/หน่วย</div><div class="value">{{ $formatNum($summary['regiment_count'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มูลค่ารวม (บาท)</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }}</div></div></td>
                </tr>
            </table>
        @elseif ($isLab)
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">ใบสั่งแล็บ</div><div class="value">{{ $formatNum($summary['orders'] ?? $summary['visits'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">รายงานแล้ว</div><div class="value">{{ $formatNum($summary['confirmed'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">รอผล</div><div class="value">{{ $formatNum($summary['pending'] ?? 0) }}</div></div></td>
                </tr>
            </table>
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">OPD / IPD</div><div class="value">{{ $formatNum($summary['opd'] ?? 0) }} / {{ $formatNum($summary['ipd'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">TAT เฉลี่ย</div><div class="value">{{ $formatTat($summary['avg_tat_minutes'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มูลค่ารวม (บาท)</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">รายการในผล</div><div class="value">{{ $formatNum($summary['items'] ?? 0) }}</div></div></td>
                </tr>
            </table>
        @elseif ($isXray)
            @php
                $xrayExams = max(1, (int) ($summary['exams'] ?? $summary['visits'] ?? 0));
                $xrayConfPct = min(100, round((($summary['confirmed'] ?? 0) / $xrayExams) * 100, 1));
                $xrayReadPct = min(100, round((($summary['read_film'] ?? 0) / $xrayExams) * 100, 1));
                $xrayTotalRev = max(0.01, (float) ($summary['revenue'] ?? 0));
                $xrayOpdRevPct = ($summary['revenue'] ?? 0) > 0 ? min(100, round((($summary['opd_revenue'] ?? 0) / $xrayTotalRev) * 100, 1)) : 0;
                $xrayIpdRevPct = ($summary['revenue'] ?? 0) > 0 ? max(0, round(100 - $xrayOpdRevPct, 1)) : 0;
            @endphp
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi kpi-indigo"><div class="label">มูลค่าค่าบริการรังสีรวม</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }} ฿</div><div class="sub">{{ $formatNum($summary['fee_items_count'] ?? 0) }} รายการค่าใช้จ่าย · {{ $formatNum($summary['total_qty'] ?? 0) }} หน่วย</div></div></td>
                    <td><div class="kpi kpi-teal"><div class="label">ผู้ป่วยนอก (OPD)</div><div class="value">{{ $formatBaht($summary['opd_revenue'] ?? 0) }} ฿</div><div class="sub">{{ $formatNum($summary['opd'] ?? 0) }} ใบสั่ง ({{ $xrayOpdRevPct }}%)</div></div></td>
                    <td><div class="kpi kpi-sky"><div class="label">ผู้ป่วยใน (IPD)</div><div class="value">{{ $formatBaht($summary['ipd_revenue'] ?? 0) }} ฿</div><div class="sub">{{ $formatNum($summary['ipd'] ?? 0) }} ใบสั่ง ({{ $xrayIpdRevPct }}%)</div></div></td>
                    <td><div class="kpi kpi-amber"><div class="label">เฉลี่ยต่อ Visit</div><div class="value">{{ $formatBaht($summary['avg_revenue'] ?? 0) }} ฿</div><div class="sub">TAT เฉลี่ย {{ $formatTat($summary['avg_tat_minutes'] ?? 0) }}</div></div></td>
                </tr>
            </table>
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">รายการตรวจ (exam)</div><div class="value">{{ $formatNum($summary['exams'] ?? $summary['visits'] ?? 0) }}</div><div class="sub">ใบสั่ง xray_head {{ $formatNum($summary['orders'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">จำนวนผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div><div class="sub">ชาย {{ $formatNum($summary['male'] ?? 0) }} · หญิง {{ $formatNum($summary['female'] ?? 0) }}</div></div></td>
                    <td><div class="kpi kpi-emerald"><div class="label">ยืนยันผลตรวจแล้ว</div><div class="value">{{ $formatNum($summary['confirmed'] ?? 0) }}</div><div class="sub">{{ $xrayConfPct }}% ของรายการตรวจ</div></div></td>
                    <td><div class="kpi"><div class="label">ยืนยันอ่านฟิล์ม</div><div class="value">{{ $formatNum($summary['read_film'] ?? 0) }}</div><div class="sub">{{ $xrayReadPct }}% ของรายการตรวจ</div></div></td>
                </tr>
            </table>
            <table class="panel-grid">
                <tr>
                    <td class="half">
                        <div class="panel-box">
                            <div class="panel-title">สถานะการดำเนินการตรวจรังสี</div>
                            <div style="margin-bottom:5px;">
                                <span style="font-size:8.5px; color:#334155;">ยืนยันผลตรวจ (confirm): <strong>{{ $xrayConfPct }}%</strong></span>
                                <div class="bar-track"><div class="bar-fill bar-emerald" style="width: {{ $xrayConfPct }}%;"></div></div>
                            </div>
                            <div>
                                <span style="font-size:8.5px; color:#334155;">ยืนยันอ่านฟิล์ม (read film): <strong>{{ $xrayReadPct }}%</strong></span>
                                <div class="bar-track"><div class="bar-fill" style="width: {{ $xrayReadPct }}%;"></div></div>
                            </div>
                        </div>
                    </td>
                    <td class="half">
                        <div class="panel-box">
                            <div class="panel-title">แหล่งที่มาค่าบริการ (opitemrece income = 08)</div>
                            <table style="width:100%; border-collapse:collapse; font-size:8.5px;">
                                <tr>
                                    <td style="padding:2px 0; color:#475569;">เชื่อมใบสั่ง xray_report</td>
                                    <td class="num" style="padding:2px 0; font-weight:bold; color:#312e81;">{{ $formatBaht($summary['xray_report_revenue'] ?? 0) }} ฿</td>
                                </tr>
                                <tr>
                                    <td style="padding:2px 0; color:#475569;">คีย์ค่าบริการตรง opitemrece</td>
                                    <td class="num" style="padding:2px 0; font-weight:bold; color:#0f766e;">{{ $formatBaht($summary['direct_charge_revenue'] ?? 0) }} ฿</td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>
            @if (!empty($paymentStatus))
                <table class="data" style="margin-bottom: 8px;">
                    <thead>
                        <tr>
                            <th style="width:52px">รหัส</th>
                            <th>สถานะการชำระเงิน / ลูกหนี้ (paidst)</th>
                            <th class="num">จำนวนรายการ</th>
                            <th class="num">จำนวนหน่วย</th>
                            <th class="num">มูลค่ารวม (บาท)</th>
                            <th class="num" style="width:90px">สัดส่วน (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($paymentStatus as $ps)
                            <tr>
                                <td><span class="code-pill">{{ $ps['code'] }}</span></td>
                                <td>{{ $ps['name'] }}</td>
                                <td class="num">{{ $formatNum($ps['total'] ?? 0) }}</td>
                                <td class="num">{{ $formatNum($ps['qty'] ?? 0) }}</td>
                                <td class="num"><strong>{{ $formatBaht($ps['revenue'] ?? 0) }}</strong></td>
                                <td class="num">
                                    {{ number_format((float) ($ps['share_pct'] ?? 0), 1) }}%
                                    <div class="bar-track"><div class="bar-fill bar-sky" style="width: {{ min(100, (float) ($ps['share_pct'] ?? 0)) }}%;"></div></div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @elseif ($isIpd)
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">Admit (AN)</div><div class="value">{{ $formatNum($summary['admissions'] ?? $summary['visits'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">จำหน่ายแล้ว</div><div class="value">{{ $formatNum($summary['discharges'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">ยัง admit อยู่</div><div class="value">{{ $formatNum($summary['active'] ?? 0) }}</div></div></td>
                </tr>
            </table>
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">วันนอนเฉลี่ย</div><div class="value">{{ $formatBaht($summary['avg_los'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">Bed days</div><div class="value">{{ $formatNum($summary['bed_days'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มูลค่ารวม (บาท)</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">เฉลี่ยต่อ Admit</div><div class="value">{{ $formatBaht($summary['avg_revenue'] ?? 0) }}</div></div></td>
                </tr>
            </table>
        @else
            <table class="kpi-row">
                <tr>
                    <td><div class="kpi"><div class="label">{{ $visitLabel }}</div><div class="value">{{ $formatNum($summary['visits'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">จำนวนผู้ป่วย (HN)</div><div class="value">{{ $formatNum($summary['patients'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">มูลค่ารวม (บาท)</div><div class="value">{{ $formatBaht($summary['revenue'] ?? 0) }}</div></div></td>
                    <td><div class="kpi"><div class="label">เฉลี่ยต่อครั้ง</div><div class="value">{{ $formatBaht($summary['avg_revenue'] ?? 0) }}</div></div></td>
                </tr>
            </table>
        @endif
        @if (! $isXray)
        <table class="kpi-row">
            <tr>
                <td><div class="kpi"><div class="label">ชาย</div><div class="value">{{ $formatNum($summary['male'] ?? 0) }}</div></div></td>
                <td><div class="kpi"><div class="label">หญิง</div><div class="value">{{ $formatNum($summary['female'] ?? 0) }}</div></div></td>
                <td><div class="kpi"><div class="label">ไม่ระบุเพศ</div><div class="value">{{ $formatNum($summary['unknown_sex'] ?? 0) }}</div></div></td>
                <td><div class="kpi"><div class="label">แหล่งข้อมูล</div><div class="value">{{ $src }}</div></div></td>
            </tr>
        </table>
        @endif
    @endif

    @if ($isXray && $show('service_fees'))
        <h2>{{ $sectionLabels['service_fees'] ?? 'รายละเอียดค่าบริการตามค่าใช้จ่าย' }}</h2>
        @if (empty($serviceFees))
            <p class="muted">ไม่มีข้อมูลค่าบริการทางรังสีวิทยาในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:24px">#</th>
                        <th style="width:56px">icode</th>
                        <th style="width:46px">Bill</th>
                        <th>รายการค่าบริการ / ค่าใช้จ่าย</th>
                        <th class="num">ครั้ง</th>
                        <th class="num">หน่วย</th>
                        <th class="num">ราคา/หน่วย</th>
                        <th class="num">OPD (บาท)</th>
                        <th class="num">IPD (บาท)</th>
                        <th class="num">ยอดรวม (บาท)</th>
                        <th class="num">%</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($serviceFees as $idx => $row)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td><span class="code-pill">{{ $row['code'] }}</span></td>
                            <td>{{ !empty($row['billcode']) ? $row['billcode'] : '-' }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['orders'] ?? 0) }}</td>
                            <td class="num">{{ $formatNum($row['qty'] ?? 0) }}</td>
                            <td class="num">{{ $formatBaht($row['unit_price'] ?? 0) }}</td>
                            <td class="num">{{ $formatBaht($row['opd_revenue'] ?? 0) }}</td>
                            <td class="num">{{ $formatBaht($row['ipd_revenue'] ?? 0) }}</td>
                            <td class="num"><strong>{{ $formatBaht($row['revenue'] ?? 0) }}</strong></td>
                            <td class="num">
                                {{ number_format((float) ($row['share_pct'] ?? 0), 1) }}%
                                <div class="bar-track"><div class="bar-fill" style="width: {{ min(100, (float) ($row['share_pct'] ?? 0)) }}%;"></div></div>
                            </td>
                        </tr>
                    @endforeach
                    <tr class="total-row">
                        <td colspan="4" style="text-align:right;">รวมทั้งหมด ({{ count($serviceFees) }} รายการ)</td>
                        <td class="num">{{ $formatNum(collect($serviceFees)->sum('orders')) }}</td>
                        <td class="num">{{ $formatNum(collect($serviceFees)->sum('qty')) }}</td>
                        <td class="num">-</td>
                        <td class="num">{{ $formatBaht(collect($serviceFees)->sum('opd_revenue')) }}</td>
                        <td class="num">{{ $formatBaht(collect($serviceFees)->sum('ipd_revenue')) }}</td>
                        <td class="num">{{ $formatBaht(collect($serviceFees)->sum('revenue')) }}</td>
                        <td class="num">100.0%</td>
                    </tr>
                </tbody>
            </table>
        @endif
    @endif

    @if ($show('trend'))
        <h2>{{ $sectionLabels['trend'] ?? 'แนวโน้มรายวัน' }}</h2>
        @if (empty($trend))
            <p class="muted">ไม่มีข้อมูลในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th>วันที่</th>
                        <th class="num">{{ $visitLabel }}</th>
                        <th class="num">ผู้ป่วย (HN)</th>
                        @if ($isXray)
                            <th class="num">มูลค่าค่าบริการ (บาท)</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($trend as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="num">{{ $formatNum($row['visits']) }}</td>
                            <td class="num">{{ $formatNum($row['patients']) }}</td>
                            @if ($isXray)
                                <td class="num">{{ $formatBaht($row['revenue'] ?? 0) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (($isVisitLayout || $isCheckup) && $show('ages'))
        <h2>{{ $sectionLabels['ages'] ?? 'ช่วงอายุ' }}</h2>
        @if (empty($ages))
            <p class="muted">ไม่มีข้อมูลช่วงอายุในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>ช่วงอายุ</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($ages as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('specialties'))
        <h2>{{ $sectionLabels['specialties'] ?? 'คลินิกที่ส่งต่อ' }}</h2>
        @if (empty($specialties))
            <p class="muted">ไม่มีข้อมูลคลินิกในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>คลินิก</th><th class="num">VN</th></tr></thead>
                <tbody>
                    @foreach ($specialties as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('visit_status'))
        <h2>{{ $sectionLabels['visit_status'] ?? 'สถานะการรับบริการ' }}</h2>
        @if (empty($visitStatus))
            <p class="muted">ไม่มีข้อมูลสถานะในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>สถานะ</th><th class="num">VN</th></tr></thead>
                <tbody>
                    @foreach ($visitStatus as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('destinations'))
        <h2>{{ $sectionLabels['destinations'] ?? 'ปลายทางหลังคัดกรอง' }}</h2>
        @if (empty($destinations))
            <p class="muted">ไม่มีข้อมูลปลายทางในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>ปลายทาง</th><th class="num">VN</th></tr></thead>
                <tbody>
                    @foreach ($destinations as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('complaints'))
        <h2>{{ $sectionLabels['complaints'] ?? 'อาการสำคัญ (CC)' }}</h2>
        @if (empty($complaints))
            <p class="muted">ไม่มีข้อมูลอาการในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>อาการสำคัญ</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($complaints as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isVisitLayout && $show('weekdays'))
        <h2>{{ $sectionLabels['weekdays'] ?? 'แยกตามวันในสัปดาห์' }}</h2>
        @if (empty($weekdays))
            <p class="muted">ไม่มีข้อมูลวันในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>วัน</th><th class="num">VN</th></tr></thead>
                <tbody>
                    @foreach ($weekdays as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isCheckup && $show('regiments'))
        <h2>{{ $sectionLabels['regiments'] ?? 'แยกตามหน่วยงาน/หน่วยทหาร' }}</h2>
        @if (empty($regiments))
            <p class="muted">ไม่มีข้อมูลหน่วยงานในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>หน่วยงาน/หน่วย</th><th class="num">VN</th><th class="num">HN</th></tr></thead>
                <tbody>
                    @foreach ($regiments as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            <td class="num">{{ $formatNum($row['patients'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isCheckup && $show('personnel'))
        <h2>{{ $sectionLabels['personnel'] ?? 'แยกตามประเภทบุคลากร' }}</h2>
        @if (empty($personnel))
            <p class="muted">ไม่มีข้อมูลประเภทบุคลากรในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>ประเภท</th><th class="num">VN</th><th class="num">HN</th></tr></thead>
                <tbody>
                    @foreach ($personnel as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            <td class="num">{{ $formatNum($row['patients'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isCheckup && $show('lab_overview'))
        <h2>{{ $sectionLabels['lab_overview'] ?? 'สรุปผล Lab' }}</h2>
        @if (empty($labStatus))
            <p class="muted">ไม่มีข้อมูล Lab ในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>สถานะ</th><th class="num">จำนวนผู้ป่วย</th></tr></thead>
                <tbody>
                    @foreach ($labStatus as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isCheckup && $show('lab_markers'))
        <h2>{{ $sectionLabels['lab_markers'] ?? 'ผลตรวจ Lab สำคัญ' }}</h2>
        @if (empty($labMarkers))
            <p class="muted">ไม่มีข้อมูลผลตรวจสำคัญในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th>รายการ</th>
                        <th class="num">ทั้งหมด</th>
                        <th class="num">ปกติ</th>
                        <th class="num">ผิดปกติ</th>
                        <th class="num">ค่าเฉลี่ย</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($labMarkers as $row)
                        <tr>
                            <td>{{ $row['name'] }}@if (!empty($row['unit'])) ({{ $row['unit'] }}) @endif</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            <td class="num">{{ $formatNum($row['normal']) }}</td>
                            <td class="num">{{ $formatNum($row['abnormal']) }}</td>
                            <td class="num">{{ $formatBaht($row['avg_value'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($isLab && $show('forms'))
        <h2>{{ $sectionLabels['forms'] ?? 'ฟอร์มตรวจยอดนิยม' }}</h2>
        @if (empty($forms))
            <p class="muted">ไม่มีข้อมูลฟอร์มในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead><tr><th>ฟอร์ม</th><th class="num">จำนวน</th></tr></thead>
                <tbody>
                    @foreach ($forms as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (($isLab || $isXray) && $show('items'))
        <h2>{{ $sectionLabels['items'] ?? 'รายการตรวจยอดนิยม' }}</h2>
        @if (empty($items))
            <p class="muted">ไม่มีข้อมูลรายการในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:70px">รหัส</th>
                        <th>ชื่อรายการ</th>
                        <th class="num">จำนวน</th>
                        <th class="num">มูลค่า</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            <td class="num">{{ $formatBaht($row['revenue'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (($isLab || $isXray) && $show('groups'))
        <h2>{{ $sectionLabels['groups'] ?? 'กลุ่มการตรวจ' }}</h2>
        @if (empty($groups))
            <p class="muted">ไม่มีข้อมูลกลุ่มในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th>กลุ่ม</th>
                        <th class="num">จำนวน</th>
                        @if ($isXray)
                            <th class="num">มูลค่า (บาท)</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($groups as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                            @if ($isXray)
                                <td class="num">{{ $formatBaht($row['revenue'] ?? 0) }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (($isLab || $isXray) && $show('departments'))
        <h2>{{ $sectionLabels['departments'] ?? 'หน่วยงานที่ส่งตรวจ' }}</h2>
        @if (empty($requestDepartments))
            <p class="muted">ไม่มีข้อมูลหน่วยงานในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:70px">รหัส</th>
                        <th>หน่วยงาน</th>
                        <th class="num">{{ $visitUnit }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($requestDepartments as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (! $isLab && ! $isXray && ! $isCheckup && $show('diagnoses'))
        <h2>{{ $sectionLabels['diagnoses'] ?? 'วินิจฉัยโรคยอดนิยม' }}</h2>
        @if (empty($diagnoses))
            <p class="muted">ไม่มีข้อมูลวินิจฉัยในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:70px">ICD-10</th>
                        <th>ชื่อโรค</th>
                        <th class="num" style="width:70px">จำนวน</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($diagnoses as $row)
                        <tr>
                            <td>{{ $row['icd10'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if (! $isLab && ! $isCheckup && $show('rights'))
        <h2>{{ $sectionLabels['rights'] ?? 'สิทธิการรักษา' }}</h2>
        @if (empty($rights))
            <p class="muted">ไม่มีข้อมูลสิทธิในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:60px">รหัส</th>
                        <th>สิทธิ</th>
                        <th class="num">{{ $isXray ? 'Visit' : $visitUnit }}</th>
                        @if ($isXray)
                            <th class="num">OPD (บาท)</th>
                            <th class="num">IPD (บาท)</th>
                        @endif
                        <th class="num">มูลค่า (บาท)</th>
                        @if ($isXray)
                            <th class="num">%</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rights as $row)
                        <tr>
                            <td><span class="code-pill">{{ $row['code'] }}</span></td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['visits']) }}</td>
                            @if ($isXray)
                                <td class="num">{{ $formatBaht($row['opd_revenue'] ?? 0) }}</td>
                                <td class="num">{{ $formatBaht($row['ipd_revenue'] ?? 0) }}</td>
                            @endif
                            <td class="num"><strong>{{ $formatBaht($row['revenue']) }}</strong></td>
                            @if ($isXray)
                                <td class="num">
                                    {{ number_format((float) ($row['share_pct'] ?? 0), 1) }}%
                                    <div class="bar-track"><div class="bar-fill bar-teal" style="width: {{ min(100, (float) ($row['share_pct'] ?? 0)) }}%;"></div></div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    @if ($isXray)
                        <tr class="total-row">
                            <td colspan="2" style="text-align:right;">รวมทั้งหมด ({{ count($rights) }} สิทธิ)</td>
                            <td class="num">{{ $formatNum(collect($rights)->sum('visits')) }}</td>
                            <td class="num">{{ $formatBaht(collect($rights)->sum('opd_revenue')) }}</td>
                            <td class="num">{{ $formatBaht(collect($rights)->sum('ipd_revenue')) }}</td>
                            <td class="num">{{ $formatBaht(collect($rights)->sum('revenue')) }}</td>
                            <td class="num">100.0%</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        @endif
    @endif

    @if ($isIpd && $show('wards'))
        <h2>{{ $sectionLabels['wards'] ?? 'แยกตามหอผู้ป่วย' }}</h2>
        @if (empty($wards))
            <p class="muted">ไม่มีข้อมูลหอผู้ป่วยในช่วงที่เลือก</p>
        @else
            <table class="data">
                <thead>
                    <tr>
                        <th style="width:60px">รหัสหอ</th>
                        <th>ชื่อหอ</th>
                        <th class="num">Admit</th>
                        <th class="num">ผู้ป่วย</th>
                        <th class="num">ค้างอยู่</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($wards as $row)
                        <tr>
                            <td>{{ $row['code'] }}</td>
                            <td>{{ $row['name'] }}</td>
                            <td class="num">{{ $formatNum($row['admissions']) }}</td>
                            <td class="num">{{ $formatNum($row['patients']) }}</td>
                            <td class="num">{{ $formatNum($row['active']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endif

    @if ($show('hourly'))
        <h2>{{ $sectionLabels['hourly'] ?? 'ช่วงเวลามาใช้บริการ' }}</h2>
        @php
            $hourlyActive = collect($hourly)->filter(fn ($r) => ($r['visits'] ?? 0) > 0)->values();
            $hourlyMax = max(1, (int) $hourlyActive->max('visits'));
            $hourlyHalf = (int) ceil($hourlyActive->count() / 2);
            $hourlyLeft = $hourlyActive->slice(0, $hourlyHalf)->values();
            $hourlyRight = $hourlyActive->slice($hourlyHalf)->values();
        @endphp
        @if ($hourlyActive->isEmpty())
            <p class="muted">ไม่มีข้อมูลช่วงเวลาในช่วงที่เลือก</p>
        @else
            <table class="panel-grid" style="margin-bottom:0;">
                <tr>
                    <td class="half">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th style="width:52px">ช่วงเวลา</th>
                                    <th class="num" style="width:56px">{{ $visitLabel }}</th>
                                    <th>สัดส่วน</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($hourlyLeft as $row)
                                    <tr>
                                        <td><span class="code-pill">{{ $row['hour'] }}</span></td>
                                        <td class="num"><strong>{{ $formatNum($row['visits']) }}</strong></td>
                                        <td><div class="bar-track"><div class="bar-fill" style="width: {{ round(($row['visits'] / $hourlyMax) * 100, 1) }}%;"></div></div></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                    <td class="half">
                        @if ($hourlyRight->isNotEmpty())
                            <table class="data">
                                <thead>
                                    <tr>
                                        <th style="width:52px">ช่วงเวลา</th>
                                        <th class="num" style="width:56px">{{ $visitLabel }}</th>
                                        <th>สัดส่วน</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($hourlyRight as $row)
                                        <tr>
                                            <td><span class="code-pill">{{ $row['hour'] }}</span></td>
                                            <td class="num"><strong>{{ $formatNum($row['visits']) }}</strong></td>
                                            <td><div class="bar-track"><div class="bar-fill" style="width: {{ round(($row['visits'] / $hourlyMax) * 100, 1) }}%;"></div></div></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </td>
                </tr>
            </table>
        @endif
    @endif

    <div class="footer">
        <table style="width:100%; border-collapse:collapse;">
            <tr>
                <td style="text-align:left;">
                    <strong>{{ $hospitalName }}</strong> · ระบบข้อมูลรายแผนก
                    · แหล่งข้อมูล:
                    @if ($isOpdScreen)
                        ovst / opdscreen (QI-OPD)
                    @elseif ($isEr)
                        ovst / er_regist / opdscreen / service_time
                    @elseif ($isClinic)
                        ovst / opdscreen / service_time
                    @elseif ($isCheckup)
                        ovst (pttype=40) / patient_regiment / lab_head / lab_order
                    @elseif ($isLab)
                        lab_head / lab_order_service / lab_items
                    @elseif ($isXray)
                        xray_head / xray_report / xray_items / opitemrece (income=08)
                    @elseif ($isIpd)
                        ipt / ward / iptdiag
                    @else
                        ovst / main_dep
                    @endif
                </td>
                <td style="text-align:right;">
                    จัดทำโดยระบบบริหารโรงพยาบาล (SMH) · {{ $generatedAt }}
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
