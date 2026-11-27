{{-- Reusable Dompdf-safe Hospital Logo Header for simple PDF reports --}}
@php
    $accent = $accentColor ?? '#0f766e';
    $titleCol = $titleColor ?? $accent;
    $orgLabel = $hospitalName ?? config('department_data.hospital_name', 'โรงพยาบาลค่ายสุรสิงหนาท');
    $logoUri = $hospitalLogoUri ?? \App\Support\HospitalLogo::dataUri();
@endphp
<table style="width:100%; border-collapse:collapse; margin-bottom:10px; border-bottom:2px solid {{ $accent }};">
    <tr>
        @if (!empty($logoUri))
            <td style="width:50px; vertical-align:middle; padding:0 9px 6px 0;">
                <img src="{{ $logoUri }}" alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท" style="width:42px; height:42px; object-fit:contain; display:block;">
            </td>
        @endif
        <td style="vertical-align:middle; padding:0 0 6px 0;">
            <div style="font-size:8.5px; color:#64748b; font-weight:bold; line-height:1.15; letter-spacing:0.03em;">
                {{ $orgLabel }} · FORT SURASINGHANAT HOSPITAL
            </div>
            <h1 style="margin:2px 0 0 0; color:{{ $titleCol }};">{{ $title }}</h1>
            @if (!empty($subtitle))
                <div class="meta" style="margin:2px 0 0 0;">{!! $subtitle !!}</div>
            @endif
        </td>
    </tr>
</table>
