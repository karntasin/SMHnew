{{-- Reusable fixed .page-header content with Fort Surasinghanat Hospital logo --}}
@php
    $logoUri = $hospitalLogoUri ?? \App\Support\HospitalLogo::dataUri();
@endphp
<table style="width:100%; border-collapse:collapse;">
    <tr>
        @if (!empty($logoUri))
            <td style="width:34px; vertical-align:middle; padding:0 7px 0 0;">
                <img src="{{ $logoUri }}" alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท" style="width:28px; height:28px; object-fit:contain; display:block;">
            </td>
        @endif
        <td style="vertical-align:middle; padding:0;">
            <div class="hospital-name">{{ $hospitalName ?? 'โรงพยาบาลค่ายสุรสิงหนาท' }}</div>
            <div class="hospital-sub">{{ $subTitle }}</div>
        </td>
    </tr>
</table>
