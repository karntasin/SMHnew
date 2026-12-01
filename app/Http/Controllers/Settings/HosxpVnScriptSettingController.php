<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\HosxpVnAlertLog;
use App\Models\HosxpVnAlertTicket;
use App\Models\HosxpVnScriptRule;
use App\Services\Hosxp\HosxpVnScriptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HosxpVnScriptSettingController extends Controller
{
    public function __construct(
        protected HosxpVnScriptService $vnScriptService
    ) {}

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        // หากส่ง ?vn=... มา ไม่ต้องเข้าหน้า Admin ให้ Redirect ไปหน้า Alert Detail ทันที
        if ($request->filled('vn')) {
            $vn = trim((string) $request->query('vn'));
            $staffName = session('hosxp_guest_user') ?? auth()->user()?->name ?? 'เจ้าหน้าที่';

            try {
                $ticket = HosxpVnAlertTicket::where('vn', $vn)
                    ->where('expires_at', '>', now())
                    ->latest('id')
                    ->first();

                if (! $ticket) {
                    $eval = $this->vnScriptService->evaluateVn($vn, $staffName);
                    $token = $eval['token'] ?? null;
                } else {
                    $token = $ticket->token;
                }

                if ($token) {
                    return redirect()->route('settings.vn-script.view', ['token' => $token]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Failed to redirect vn-script index with vn {$vn}: " . $e->getMessage());
            }
        }

        $isGuest = (bool) session('hosxp_guest_user');
        $guestUser = session('hosxp_guest_user');

        if ($isGuest && ! $request->filled('vn')) {
            $guestVn = session('hosxp_guest_vn');
            if ($guestVn) {
                return redirect()->route('settings.vn-script.index', ['vn' => $guestVn]);
            }
            return redirect()->route('login');
        }

        $connectionStatus = $this->vnScriptService->testConnection();
        $sampleVisits = $this->vnScriptService->getSampleVisits(8);
        $stats = $this->vnScriptService->getStats();
        $pascalScript = $this->vnScriptService->generatePascalScript();
        $systemEventScript = $this->vnScriptService->generateSystemEventScript();
        $pascalProcedure = $this->vnScriptService->generatePascalProcedure();
        
        $rules = HosxpVnScriptRule::orderBy('order_num')->get();
        
        $availableDepartments = $this->vnScriptService->getAvailableDepartments();
        $allowedDepartments = $this->vnScriptService->getAllowedDepartments();
        $this->vnScriptService->updateScriptFiles($allowedDepartments);

        $recentTickets = HosxpVnAlertTicket::orderByDesc('id')
            ->limit(10)
            ->get();

        $recentLogs = HosxpVnAlertLog::orderByDesc('id')
            ->limit(15)
            ->get();

        $installSql = $this->vnScriptService->generateHosxpInstallSql($allowedDepartments);

        $requestedVn = $request->query('vn');

        return Inertia::render('settings/vn-script/Index', [
            'connectionStatus' => $connectionStatus,
            'sampleVisits' => $sampleVisits,
            'stats' => $stats,
            'pascalScript' => $pascalScript,
            'systemEventScript' => $systemEventScript,
            'pascalProcedure' => $pascalProcedure,
            'installSql' => $installSql,
            'rules' => $rules,
            'availableDepartments' => $availableDepartments,
            'allowedDepartments' => $allowedDepartments,
            'recentTickets' => $recentTickets,
            'recentLogs' => $recentLogs,
            'initialVn' => $requestedVn,
            'isGuest' => $isGuest,
            'guestUser' => $guestUser,
            'apiUrl' => url('/api/hosxp/vn-check'),
            'downloadUrls' => [
                'fshh_alert' => url('/settings/vn-script/download/fshh_alert.pas'),
                'fshh_alert_dfm' => url('/settings/vn-script/download/fshh_alert.dfm'),
                'fshh_alert_install' => url('/settings/vn-script/download/fshh_alert_install.sql'),
                'sys_vn_script' => url('/settings/vn-script/download/SYS_VN_SCRIPT.pas'),
                'sys_vn_post_script' => url('/settings/vn-script/download/SYS_VN_POST_SCRIPT.pas'),
                'sql_query_script' => url('/settings/vn-script/download/HOSXP_SQL_QUERY_SCRIPT.pas'),
                'install_sql' => url('/settings/vn-script/download/HOSXP_INSTALL_ALL_IN_ONE.sql'),
                'form_unit' => url('/settings/vn-script/download/HosxpVnAlert_FormUnit.pas'),
                'form_unit_dfm' => url('/settings/vn-script/download/HosxpVnAlert_FormUnit.dfm'),
                'insert_impl' => url('/settings/vn-script/download/HosxpVnAlert_Insert_Implementation.pas'),
                'readme' => url('/settings/vn-script/download/README_GUIDE.txt'),
                'all_zip' => url('/settings/vn-script/download/hosxp_scripts.zip'),
            ],
            'fileContents' => [
                'fshh_alert' => file_exists(public_path('hosxp_scripts/fshh_alert.pas')) ? HosxpVnScriptService::toUtf8(file_get_contents(public_path('hosxp_scripts/fshh_alert.pas'))) : $pascalScript,
                'fshh_alert_dfm' => file_exists(public_path('hosxp_scripts/fshh_alert.dfm')) ? file_get_contents(public_path('hosxp_scripts/fshh_alert.dfm')) : '',
                'sys_vn_script' => file_exists(public_path('hosxp_scripts/SYS_VN_SCRIPT.pas')) ? file_get_contents(public_path('hosxp_scripts/SYS_VN_SCRIPT.pas')) : '',
                'sys_vn_post_script' => file_exists(public_path('hosxp_scripts/SYS_VN_POST_SCRIPT.pas')) ? file_get_contents(public_path('hosxp_scripts/SYS_VN_POST_SCRIPT.pas')) : '',
                'sql_query_script' => file_exists(public_path('hosxp_scripts/HOSXP_SQL_QUERY_SCRIPT.pas')) ? HosxpVnScriptService::toUtf8(file_get_contents(public_path('hosxp_scripts/HOSXP_SQL_QUERY_SCRIPT.pas'))) : '',
                'install_sql' => file_exists(public_path('hosxp_scripts/HOSXP_INSTALL_ALL_IN_ONE.sql')) ? HosxpVnScriptService::toUtf8(file_get_contents(public_path('hosxp_scripts/HOSXP_INSTALL_ALL_IN_ONE.sql'))) : $installSql,
                'form_unit' => file_exists(public_path('hosxp_scripts/HosxpVnAlert_FormUnit.pas')) ? file_get_contents(public_path('hosxp_scripts/HosxpVnAlert_FormUnit.pas')) : '',
                'insert_impl' => file_exists(public_path('hosxp_scripts/HosxpVnAlert_Insert_Implementation.pas')) ? file_get_contents(public_path('hosxp_scripts/HosxpVnAlert_Insert_Implementation.pas')) : '',
                'readme' => file_exists(public_path('hosxp_scripts/README_GUIDE.txt')) ? HosxpVnScriptService::toUtf8(file_get_contents(public_path('hosxp_scripts/README_GUIDE.txt'))) : '',
            ],
        ]);
    }

    public function testConnection(): JsonResponse
    {
        $status = $this->vnScriptService->testConnection();
        return response()->json($status);
    }

    public function simulate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'vn' => 'required|string',
            'staff' => 'nullable|string',
            'computer_name' => 'nullable|string',
        ]);

        $result = $this->vnScriptService->evaluateVn(
            $validated['vn'],
            $validated['staff'] ?? auth()->user()?->name ?? 'TEST_USER',
            $validated['computer_name'] ?? 'SIMULATOR'
        );

        return response()->json($result);
    }

    public function toggleRule(int $id): JsonResponse
    {
        $rule = HosxpVnScriptRule::findOrFail($id);
        $rule->is_active = ! $rule->is_active;
        $rule->save();

        return response()->json([
            'ok' => true,
            'rule' => $rule,
        ]);
    }

    public function updateDepartments(Request $request)
    {
        $validated = $request->validate([
            'depcodes' => 'nullable|array',
            'depcodes.*' => 'string',
        ]);

        $depcodes = $validated['depcodes'] ?? [];
        $saved = $this->vnScriptService->saveAllowedDepartments($depcodes);

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'allowed_departments' => $saved,
                'message' => 'บันทึกห้องตรวจและอัปเดตสคริปต์ Pascal เรียบร้อยแล้ว',
            ]);
        }

        return back()->with('success', 'บันทึกห้องตรวจและอัปเดตสคริปต์ Pascal เรียบร้อยแล้ว');
    }

    public function download(string $filename)
    {
        $allowed = [
            'fshh_alert.pas',
            'fshh_alert.dfm',
            'fshh_alert_install.sql',
            'FSHH_TEST_SCRIPT.pas',
            'SYS_VN_PRE_SCRIPT.pas',
            'SYS_VN_SCRIPT.pas',
            'SYS_VN_POST_SCRIPT.pas',
            'HOSXP_SQL_QUERY_SCRIPT.pas',
            'HOSXP_INSTALL_ALL_IN_ONE.sql',
            'SYS_VN_SCRIPT_FormUnit.pas',
            'SYS_VN_SCRIPT_FormUnit.dfm',
            'HosxpVnAlert_FormUnit.pas',
            'HosxpVnAlert_FormUnit.dfm',
            'HosxpVnAlert_Insert_Implementation.pas',
            'README_GUIDE.txt',
            'hosxp_scripts.zip',
        ];

        if (!in_array($filename, $allowed, true)) {
            abort(404, 'File not found');
        }

        $filePath = public_path("hosxp_scripts/{$filename}");

        if (!file_exists($filePath)) {
            abort(404, 'File not found on server');
        }

        $mime = str_ends_with($filename, '.zip') ? 'application/zip' : 'text/plain; charset=UTF-8';

        return response()->download($filePath, $filename, [
            'Content-Type' => $mime,
        ]);
    }
}
