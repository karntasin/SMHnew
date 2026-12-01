<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\SettingApp;
use App\Services\Finance\CancelIcd10SyncService;
use App\Services\ThaiPdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CancelIcd10Controller extends Controller
{
    public function index(Request $request, CancelIcd10SyncService $syncService): InertiaResponse
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'active_status' => trim((string) $request->query('active_status', '')),
            'icd10tmcompat' => trim((string) $request->query('icd10tmcompat', '')),
        ];

        $records = $syncService->filteredQuery($filters)
            ->paginate(25)
            ->withQueryString();

        $summaryRow = DB::connection('mysql')
            ->table('cancel_icd10')
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN active_status = 'Y' THEN 1 ELSE 0 END) as active_y_count,
                SUM(CASE WHEN active_status = 'N' THEN 1 ELSE 0 END) as active_n_count,
                SUM(CASE WHEN icd10tmcompat = 'Y' THEN 1 ELSE 0 END) as tm_compat_count,
                MAX(synced_at) as last_synced_at
            ")
            ->first();

        $nhsoTotal = DB::connection('mysql')->table('nhso_eclaim_icd101s')->count();

        return Inertia::render('settings/cancel-icd10/Index', [
            'records' => $records,
            'filters' => $filters,
            'stats' => [
                'total_count' => (int) ($summaryRow->total_count ?? 0),
                'active_y_count' => (int) ($summaryRow->active_y_count ?? 0),
                'active_n_count' => (int) ($summaryRow->active_n_count ?? 0),
                'tm_compat_count' => (int) ($summaryRow->tm_compat_count ?? 0),
                'nhso_total' => $nhsoTotal,
                'last_synced_at' => $summaryRow->last_synced_at,
            ],
        ]);
    }

    public function sync(CancelIcd10SyncService $syncService): RedirectResponse
    {
        $summary = $syncService->sync(true);

        return redirect()
            ->route('settings.cancel-icd10.index')
            ->with('success', "ซิงค์ข้อมูลสำเร็จ: พบรหัสที่ไม่ตรงกับ สปสช. {$summary['cancel_count']} รายการ (จาก HOSxP {$summary['hosxp_total']} รายการ)");
    }

    public function exportExcel(Request $request, CancelIcd10SyncService $syncService): StreamedResponse
    {
        $filters = $request->only(['search', 'active_status', 'icd10tmcompat']);
        $rows = $syncService->filteredQuery($filters)->get();
        $spreadsheet = $syncService->buildSpreadsheet($rows);

        $filename = 'cancel_icd10_'.now()->format('Ymd_His').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportPdf(Request $request, CancelIcd10SyncService $syncService, ThaiPdfService $pdf): Response
    {
        @set_time_limit(180);
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'active_status' => trim((string) $request->query('active_status', '')),
            'icd10tmcompat' => trim((string) $request->query('icd10tmcompat', '')),
        ];

        $rows = $syncService->filteredQuery($filters)->get();
        $setting = SettingApp::first();
        [$fontRegularUri, $fontBoldUri] = $pdf->fontUris();

        $html = view('settings.cancel-icd10-pdf', [
            'rows' => $rows,
            'filters' => $filters,
            'appName' => $setting?->nama_app ?: config('app.name'),
            'logoUri' => $pdf->hospitalLogoUri(),
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'fontRegularUri' => $fontRegularUri,
            'fontBoldUri' => $fontBoldUri,
        ])->render();

        $filename = 'รายงานยกเลิกรหัสวินิจฉัย_'.now()->format('Ymd_His').'.pdf';

        return response($pdf->render($html, 'landscape', true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
