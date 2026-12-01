<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>{{ $reportTitle }}</title>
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
        @page {
            margin: 62px 20px 42px 20px;
        }
        * {
            box-sizing: border-box;
            font-family: 'sarabun', DejaVu Sans, sans-serif;
        }
        body {
            margin: 0;
            color: #0f172a;
            font-size: 10.5px;
            line-height: 1.45;
            background: #ffffff;
        }
        .page-header {
            position: fixed;
            top: -48px;
            left: 0;
            right: 0;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 5px;
        }
        .hospital-name {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
        }
        .hospital-sub {
            font-size: 8.5px;
            color: #64748b;
        }
        .page-footer {
            position: fixed;
            bottom: -28px;
            left: 0;
            right: 110px;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            font-size: 8px;
            color: #64748b;
        }
        .hero {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        .hero-left {
            width: 68%;
            padding: 12px 14px;
            background: #0f172a;
            color: #ffffff;
            vertical-align: top;
        }
        .hero-right {
            width: 32%;
            padding: 12px 14px;
            background: #f1f5f9;
            color: #0f172a;
            text-align: right;
            vertical-align: middle;
            border: 1px solid #cbd5e1;
        }
        .eyebrow {
            font-size: 8.5px;
            text-transform: uppercase;
            color: #94a3b8;
            margin-bottom: 3px;
        }
        h1 {
            margin: 0;
            font-size: 15px;
            font-weight: bold;
            line-height: 1.25;
        }
        .hero-sub {
            margin-top: 4px;
            font-size: 9.5px;
            color: #cbd5e1;
        }
        h2 {
            margin: 14px 0 6px 0;
            font-size: 12.5px;
            font-weight: bold;
            color: #0f172a;
            border-left: 4px solid #0f172a;
            padding-left: 8px;
        }
        .kpi-table, .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .kpi-cell {
            width: 20%;
            border: 1px solid #cbd5e1;
            padding: 7px 8px;
            text-align: center;
            background: #f8fafc;
        }
        .kpi-num {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
        }
        .kpi-label {
            font-size: 8.5px;
            color: #475569;
        }
        .data-table th {
            background: #1e293b;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            padding: 6px 7px;
            font-size: 9.5px;
            border: 1px solid #1e293b;
        }
        .data-table td {
            padding: 6px 7px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 9.5px;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 8.5px;
            font-weight: bold;
        }
        .sev-critical { background: #ffe4e6; color: #9f1239; border: 1px solid #fda4af; }
        .sev-high { background: #ffedd5; color: #9a3412; border: 1px solid #fdba74; }
        .sev-medium { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .sev-low { background: #e0f2fe; color: #075985; border: 1px solid #7dd3fc; }
        .sev-info { background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; }
        .imp-none { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .imp-low { background: #fef9c3; color: #854d0e; border: 1px solid #fde047; }
        .imp-high { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        .finding-card {
            border: 1px solid #cbd5e1;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .finding-head {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 7px 10px;
        }
        .finding-title {
            font-size: 11px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 3px;
        }
        .finding-body {
            padding: 8px 10px;
        }
        .callout {
            padding: 6px 8px;
            margin: 6px 0;
            border-radius: 3px;
            font-size: 9.5px;
        }
        .callout-none { background: #f0fdf4; border-left: 3px solid #16a34a; }
        .callout-low { background: #fefce8; border-left: 3px solid #ca8a04; }
        .callout-high { background: #fef2f2; border-left: 3px solid #dc2626; }
        .code-block {
            background: #0f172a;
            color: #e2e8f0;
            font-family: 'sarabun', DejaVu Sans, monospace;
            font-size: 8.5px;
            padding: 7px 9px;
            margin: 5px 0;
            white-space: pre-wrap;
            word-break: break-all;
            line-height: 1.35;
        }
        .muted { color: #64748b; font-size: 9px; }
        ul.steps { margin: 4px 0 6px 16px; padding: 0; }
        ul.steps li { margin-bottom: 2px; }
    </style>
</head>
<body>
    <div class="page-header">
        @include('partials.pdf-page-header', ['subTitle' => 'ศูนย์สารสนเทศ · ระบบไฟร์วอลล์ FortiGate & Cloudflare Security Audit'])
    </div>
    <div class="page-footer">
        โรงพยาบาลค่ายสุรสิงหนาท · รายงานตรวจสอบความปลอดภัยและวิเคราะห์ผลกระทบ Web App · พิมพ์เมื่อ {{ $generatedAt }}
    </div>

    <table class="hero">
        <tr>
            <td class="hero-left">
                <div class="eyebrow">FortiGate Firewall · Cloudflare Security Audit Report</div>
                <h1>{{ $reportTitle }}</h1>
                <div class="hero-sub">
                    รอบการตรวจ #{{ $run->id }} · โหมด {{ $run->mode }} ({{ $run->triggered_channel }})
                    · แหล่งข้อมูล: {{ $run->source_ref ?? 'Web App + FortiGate Logs' }}
                </div>
            </td>
            <td class="hero-right">
                <div style="font-size: 11px; font-weight: bold;">วันที่ตรวจ</div>
                <div style="font-size: 10px;">{{ $runFinishedAt }}</div>
                <div class="muted" style="margin-top: 4px;">
                    ขอบเขต: {{ $impactFilter === 'safe' ? 'เฉพาะแนวทางที่ไม่กระทบ Web App' : 'ฉบับเต็ม (วิเคราะห์ผลกระทบทุกข้อ)' }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Section 1: KPI & Impact Breakdown --}}
    <h2>1. สรุปภาพรวมความเสี่ยงและระดับผลกระทบต่อ Web App</h2>
    <table class="kpi-table">
        <tr>
            <td class="kpi-cell">
                <div class="kpi-num">{{ $summary['total'] ?? count($findings) }}</div>
                <div class="kpi-label">รายการที่ตรวจพบทั้งหมด</div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-num" style="color:#9f1239;">{{ ($summary['critical'] ?? 0) + ($summary['high'] ?? 0) }}</div>
                <div class="kpi-label">วิกฤต / สูง (Critical &amp; High)</div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-num" style="color:#166534;">{{ $impactCounts['none'] ?? 0 }}</div>
                <div class="kpi-label">ไม่กระทบ Web App (ทำได้ทันที)</div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-num" style="color:#854d0e;">{{ $impactCounts['low_conditional'] ?? 0 }}</div>
                <div class="kpi-label">กระทบแบบมีเงื่อนไข</div>
            </td>
            <td class="kpi-cell">
                <div class="kpi-num" style="color:#991b1b;">{{ $impactCounts['high_breaking'] ?? 0 }}</div>
                <div class="kpi-label">เสี่ยงกระทบฟีเจอร์เดิม</div>
            </td>
        </tr>
    </table>

    {{-- Section 2: Zero-Impact Quick Wins --}}
    <h2>2. แผนปฏิบัติการที่ 1: แก้ไขได้ทันทีโดยไม่กระทบ Web App (Zero-Impact Actions)</h2>
    @if (count($zeroImpactFindings) === 0)
        <p class="muted">ไม่พบรายการกลุ่มไม่กระทบเลยในตัวกรองนี้ (ดูรายการที่มีทางเลือกแบบไม่กระทบผ่าน FortiGate ในหัวข้อที่ 3)</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 14%;">ความรุนแรง</th>
                    <th style="width: 34%;">ประเด็นที่พบ</th>
                    <th style="width: 28%;">เหตุผลที่ไม่กระทบ Web App</th>
                    <th style="width: 24%;">การดำเนินการที่แนะนำ</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($zeroImpactFindings as $zf)
                    @php $rem = $zf['webapp_remediation'] ?? []; @endphp
                    <tr>
                        <td>
                            <span class="badge {{ match($zf['severity']) { 'critical' => 'sev-critical', 'high' => 'sev-high', 'medium' => 'sev-medium', 'low' => 'sev-low', default => 'sev-info' } }}">
                                {{ strtoupper((string) ($zf['severity'] ?? $zf['verdict'])) }}
                            </span>
                        </td>
                        <td><strong>{{ $zf['title'] }}</strong></td>
                        <td>{{ $rem['impact_summary_th'] ?? '-' }}</td>
                        <td>{{ $rem['safe_alternative_th'] ?? ($rem['summary_th'] ?? '-') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Section 3: Impactful Changes & Safe Mitigation --}}
    <h2>3. แผนปฏิบัติการที่ 2: การวิเคราะห์ผลกระทบสำหรับรายการที่อาจกระทบ Web App</h2>
    @if (count($impactfulFindings) === 0)
        <p class="muted">ไม่มีรายการที่เสี่ยงกระทบการทำงานของ Web App ในรายงานชุดนี้</p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 15%;">ระดับผลกระทบ</th>
                    <th style="width: 27%;">ประเด็นที่พบ</th>
                    <th style="width: 28%;">กระทบส่วนใดของ Web App / อาการที่อาจเกิด</th>
                    <th style="width: 30%;">ทางเลือกแก้แบบปลอดภัย / ลดผลกระทบ</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($impactfulFindings as $if)
                    @php
                        $rem = $if['webapp_remediation'] ?? [];
                        $mods = is_array($rem['affected_modules'] ?? null) ? $rem['affected_modules'] : [];
                    @endphp
                    <tr>
                        <td>
                            <span class="badge {{ $if['impact_level'] === 'high_breaking' ? 'imp-high' : 'imp-low' }}">
                                {{ $rem['impact_label_th'] ?? $if['impact_level'] }}
                            </span>
                        </td>
                        <td><strong>{{ $if['title'] }}</strong></td>
                        <td>
                            @if (!empty($mods))
                                <div><strong>ส่วนที่เกี่ยว:</strong> {{ implode(', ', $mods) }}</div>
                            @endif
                            <div>{{ $rem['impact_summary_th'] ?? '-' }}</div>
                        </td>
                        <td>{{ $rem['safe_alternative_th'] ?? ($rem['summary_th'] ?? '-') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Section 4: Detailed Findings & FortiGate Rules --}}
    <h2>4. รายละเอียดจุดเสี่ยง แนวทางแก้ไข Web App และคำสั่ง FortiGate CLI</h2>
    @foreach ($findings as $idx => $f)
        @php
            $rem = $f['webapp_remediation'] ?? [];
            $sevClass = match($f['severity']) {
                'critical' => 'sev-critical',
                'high' => 'sev-high',
                'medium' => 'sev-medium',
                'low' => 'sev-low',
                default => 'sev-info',
            };
            $impClass = match($f['impact_level']) {
                'none' => 'imp-none',
                'high_breaking' => 'imp-high',
                default => 'imp-low',
            };
            $calloutClass = match($f['impact_level']) {
                'none' => 'callout-none',
                'high_breaking' => 'callout-high',
                default => 'callout-low',
            };
        @endphp
        <div class="finding-card">
            <div class="finding-head">
                <span class="badge {{ $sevClass }}">{{ strtoupper((string) ($f['severity'] ?? $f['verdict'])) }}</span>
                @if (!empty($rem['cvss_score']))
                    <span class="badge sev-info">CVSS {{ number_format((float) $rem['cvss_score'], 1) }}</span>
                @endif
                <span class="badge {{ $impClass }}">{{ $rem['impact_label_th'] ?? $f['impact_level'] }}</span>
                @if (!empty($rem['ncsa_category']))
                    <span class="badge sev-info">{{ $rem['ncsa_category'] }}</span>
                @endif
                <span class="muted"> · {{ $f['source'] }} · สถานะ: {{ $f['remediation_status'] }}</span>
                <div class="finding-title">{{ $idx + 1 }}. {{ $f['title'] }}</div>
            </div>
            <div class="finding-body">
                <div><strong>คำอธิบาย:</strong> {{ $f['description'] }}</div>
                @if (!empty($f['trust_boundary']))
                    <div><strong>Trust Boundary:</strong> {{ $f['trust_boundary'] }}</div>
                @endif
                @if (!empty($f['affected_surface']))
                    <div class="muted"><strong>จุดที่เกี่ยวข้อง:</strong> {{ $f['affected_surface'] }}</div>
                @endif

                <div class="callout {{ $calloutClass }}">
                    <div><strong>ผลกระทบต่อ Web App:</strong> {{ $rem['impact_summary_th'] ?? '-' }}</div>
                    @if (!empty($rem['affected_modules']))
                        <div><strong>โมดูลที่เกี่ยวข้อง:</strong> {{ implode(', ', (array) $rem['affected_modules']) }}</div>
                    @endif
                    <div><strong>แนวทางปลอดภัย:</strong> {{ $rem['safe_alternative_th'] ?? '-' }}</div>
                </div>

                @if (!empty($rem['summary_th']))
                    <div><strong>วิธีแก้ไขใน Web App:</strong> {{ $rem['summary_th'] }}</div>
                @endif
                @if (!empty($rem['steps_th']))
                    <ul class="steps">
                        @foreach ((array) $rem['steps_th'] as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ul>
                @endif
                @if (!empty($rem['code_snippet']))
                    <div class="code-block">{{ $rem['code_snippet'] }}</div>
                @endif

                @if (!empty($f['fortigate_rules']))
                    <div style="margin-top: 6px;"><strong>คำสั่ง FortiGate CLI ที่แนะนำ:</strong></div>
                    @foreach ($f['fortigate_rules'] as $rule)
                        <div class="muted" style="margin-top: 3px;">• <strong>{{ $rule['title'] ?? 'FortiGate Rule' }}</strong> — {{ $rule['purpose'] ?? '' }}</div>
                        @if (!empty($rule['cli']))
                            <div class="code-block">{{ $rule['cli'] }}</div>
                        @endif
                    @endforeach
                @endif
            </div>
        </div>
    @endforeach
</body>
</html>
