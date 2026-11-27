<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <title>รายงานยกเลิกรหัสวินิจฉัย</title>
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
        @page { margin: 22px 24px 28px 24px; }
        * {
            box-sizing: border-box;
            font-family: 'sarabun', DejaVu Sans, sans-serif;
        }
        body {
            font-size: 11px;
            color: #111827;
            line-height: 1.35;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        h1 {
            font-size: 17px;
            margin: 0 0 2px 0;
            color: #1e3a8a;
            font-weight: bold;
        }
        .subtitle {
            font-size: 11px;
            color: #374151;
            margin: 0;
        }
        .meta {
            font-size: 10px;
            color: #4b5563;
            margin-top: 4px;
        }
        table.report {
            width: 100%;
            border-collapse: collapse;
        }
        table.report thead {
            display: table-header-group;
        }
        table.report th, table.report td {
            border: 1px solid #d1d5db;
            padding: 4px 6px;
            vertical-align: top;
        }
        table.report th {
            background: #1e3a8a;
            color: #ffffff;
            font-weight: bold;
            font-size: 10.5px;
            text-align: left;
        }
        table.report tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        .center { text-align: center; }
        .code { font-weight: bold; color: #1e40af; }
        .badge-y { color: #15803d; font-weight: bold; }
        .badge-n { color: #b91c1c; font-weight: bold; }
    </style>
</head>
<body>
    <table class="header-table">
        <tr>
            @if(!empty($logoUri))
                <td style="width: 48px; padding-right: 10px;">
                    <img src="{{ $logoUri }}" alt="logo" style="width: 42px; height: auto;">
                </td>
            @endif
            <td>
                <h1>รายงานยกเลิกรหัสวินิจฉัย (HOSxP icd101 ที่ไม่ตรงกับ NHSO e-Claim)</h1>
                <p class="subtitle">{{ $appName }} — ตารางอ้างอิง cancel_icd10</p>
                <div class="meta">
                    จำนวนรายการ: <strong>{{ number_format($rows->count()) }}</strong> รายการ
                    | พิมพ์เมื่อ: {{ $generatedAt }}
                    @if(!empty($filters['search']))
                        | คำค้น: "{{ $filters['search'] }}"
                    @endif
                    @if(!empty($filters['active_status']))
                        | Active: {{ $filters['active_status'] }}
                    @endif
                    @if(!empty($filters['icd10tmcompat']))
                        | ICD10-TM: {{ $filters['icd10tmcompat'] }}
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <table class="report">
        <thead>
            <tr>
                <th class="center" style="width: 34px;">#</th>
                <th style="width: 68px;">รหัสโรค</th>
                <th style="width: 240px;">ชื่อโรค (ภาษาอังกฤษ)</th>
                <th style="width: 190px;">ชื่อโรค (ภาษาไทย)</th>
                <th class="center" style="width: 48px;">Code3</th>
                <th class="center" style="width: 42px;">เพศ</th>
                <th class="center" style="width: 48px;">Spclty</th>
                <th class="center" style="width: 58px;">ICD10</th>
                <th class="center" style="width: 66px;">ICD10-TM</th>
                <th class="center" style="width: 52px;">Active</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $idx => $row)
                <tr>
                    <td class="center">{{ $idx + 1 }}</td>
                    <td class="code">{{ $row->normalized_code ?: trim((string) $row->code) }}</td>
                    <td>{{ $row->name ?: '-' }}</td>
                    <td>{{ $row->tname ?: '-' }}</td>
                    <td class="center">{{ $row->code3 ?: '-' }}</td>
                    <td class="center">{{ $row->sex !== null ? $row->sex : '-' }}</td>
                    <td class="center">{{ $row->spclty ?: '-' }}</td>
                    <td class="center">{{ $row->icd10compat ?: '-' }}</td>
                    <td class="center">{{ $row->icd10tmcompat ?: '-' }}</td>
                    <td class="center">
                        @if(strtoupper((string) $row->active_status) === 'Y')
                            <span class="badge-y">Y</span>
                        @elseif(strtoupper((string) $row->active_status) === 'N')
                            <span class="badge-n">N</span>
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="center">ไม่พบข้อมูลตามเงื่อนไขที่เลือก</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
