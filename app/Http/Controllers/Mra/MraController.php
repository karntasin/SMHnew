<?php

namespace App\Http\Controllers\Mra;

use App\Http\Controllers\Controller;
use App\Models\Mra\MraAudit;
use App\Models\Mra\MraAuditDetail;
use App\Models\Mra\MraCategory;
use App\Models\Mra\MraCriteria;
use App\Models\Hosxp\Patient;
use App\Services\HosxpService;
use App\Services\Mra\MraAutoCheckService;
use App\Services\Mra\MraExcelReportService;
use App\Services\ThaiPdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Support\PiiMask;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class MraController extends Controller
{
    private const HOSPITAL_NAME = 'โรงพยาบาลค่ายสุรสิงหนาท';

    protected $hosxpService;

    protected MraAutoCheckService $mraAutoCheckService;

    public function __construct(HosxpService $hosxpService, MraAutoCheckService $mraAutoCheckService)
    {
        $this->hosxpService = $hosxpService;
        $this->mraAutoCheckService = $mraAutoCheckService;
    }

    /**
     * แสดงรายการ Audit ทั้งหมด
     */
    public function index(Request $request)
    {
        $query = MraAudit::with('auditor')
            ->orderBy('created_at', 'desc');

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by audit_type
        if ($request->filled('audit_type')) {
            $query->where('audit_type', $request->audit_type);
        }

        // Filter by date range
        if ($request->filled('date_from')) {
            $query->whereDate('visit_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('visit_date', '<=', $request->date_to);
        }

        // Filter by score range
        if ($request->filled('score_range')) {
            switch ($request->score_range) {
                case 'high':
                    $query->where('accuracy_percentage', '>=', 90);
                    break;
                case 'medium':
                    $query->whereBetween('accuracy_percentage', [70, 89.99]);
                    break;
                case 'low':
                    $query->where('accuracy_percentage', '<', 70)
                          ->where('accuracy_percentage', '>', 0);
                    break;
            }
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                  ->orWhere('vn', 'like', "%{$search}%")
                  ->orWhere('patient_name', 'like', "%{$search}%");
            });
        }

        $audits = $query->paginate(15)->withQueryString();

        // Get summary stats
        $stats = [
            'total' => MraAudit::count(),
            'pending' => MraAudit::where('status', 'pending')->count(),
            'in_progress' => MraAudit::where('status', 'in_progress')->count(),
            'audited' => MraAudit::whereIn('status', ['audited', 'corrected'])->count(),
            'avg_accuracy' => MraAudit::whereIn('status', ['audited', 'corrected'])
                ->avg('accuracy_percentage') ?? 0,
        ];

        return Inertia::render('MRA/Index', [
            'audits' => $audits,
            'stats' => $stats,
            'filters' => $request->only(['status', 'audit_type', 'date_from', 'date_to', 'search', 'score_range']),
        ]);
    }

    /**
     * Dashboard with statistics
     */
    public function dashboard()
    {
        return Inertia::render('MRA/Dashboard', $this->dashboardPayload());
    }

    public function exportDashboardPdf(ThaiPdfService $pdf): Response
    {
        $data = $this->dashboardPayload();
        [$fontRegularUri, $fontBoldUri] = $pdf->fontUris();
        $now = now()->timezone(config('app.timezone'));

        $html = view('mra.dashboard-pdf', [
            'hospitalName' => self::HOSPITAL_NAME,
            'stats' => $data['stats'],
            'monthlyTrends' => $data['monthlyTrends'],
            'categoryStats' => $data['categoryStats'],
            'topErrors' => $data['topErrors'],
            'recentAudits' => $data['recentAudits'],
            'generatedAt' => $this->formatThaiDateTime($now),
            'generatedAtDate' => $this->formatThaiDate($now),
            'fontRegularUri' => $fontRegularUri,
            'fontBoldUri' => $fontBoldUri,
            'statusLabel' => fn (string $status) => $this->mraStatusLabel($status),
            'formatVisitDate' => function ($value) {
                if (! $value) {
                    return '-';
                }

                return $this->formatThaiDate(Carbon::parse($value)->timezone(config('app.timezone')));
            },
        ])->render();

        return response($pdf->render($html, 'portrait', true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="ภาพรวม-MRA.pdf"',
        ]);
    }

    /**
     * แสดงหน้าสร้าง Audit ใหม่
     */
    public function create()
    {
        return Inertia::render('MRA/Create');
    }

    /**
     * ค้นหาผู้ป่วยจาก HN
     */
    public function searchPatient(Request $request)
    {
        $hn = $request->input('hn');
        
        if (!$hn) {
            return response()->json(['error' => 'HN is required'], 400);
        }

        try {
            $patient = $this->hosxpService->findPatient($hn);

            if ($patient) {
                // ใช้ HN จาก HOSxP (มีศูนย์นำหน้า) เพื่อดึง visits และบันทึกต่อ
                $canonicalHn = $patient['hn'] ?? $this->hosxpService->normalizeHn($hn);
                $visitType = $request->input('visit_type');
                $limit = min(max((int) $request->input('limit', 30), 5), 100);
                $recentVisits = $this->hosxpService->getRecentVisits($canonicalHn, $limit, $visitType);

                return response()->json([
                    'patient' => $patient,
                    'recent_visits' => $recentVisits,
                ]);
            } else {
                return response()->json(['error' => 'Patient not found'], 404);
            }
        } catch (\Exception $e) {
            return response()->json(['error' => 'Database connection error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * ดึงข้อมูล Visit สำหรับ Audit
     */
    public function getVisitData(Request $request)
    {
        $vn = $request->input('vn');
        
        if (!$vn) {
            return response()->json(['error' => 'VN is required'], 400);
        }

        try {
            $data = $this->hosxpService->getMraPreFillData($vn);

            if ($data) {
                return response()->json($data);
            } else {
                return response()->json(['error' => 'Visit not found'], 404);
            }
        } catch (\Exception $e) {
            return response()->json(['error' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * ดึงเกณฑ์การตรวจสอบ
     */
    public function getCriteria(Request $request)
    {
        $auditType = $request->input('audit_type', 'opd');

        $categories = MraCategory::active()
            ->forAuditType($auditType)
            ->with(['criteria' => function ($q) {
                $q->active()->orderBy('sort_order');
            }])
            ->get()
            ->map(fn ($category) => $this->serializeCategory($category));

        $criteriaQuery = MraCriteria::active()->whereHas('category', fn ($q) => $q->forAuditType($auditType)->active());

        return response()->json([
            'categories' => $categories,
            'audit_type' => $auditType,
            'standard' => 'MRA 2563 (สปสช./สรพ./HA)',
            'passing_score' => 80,
            'total_criteria' => (clone $criteriaQuery)->count(),
            'total_max_score' => (clone $criteriaQuery)->sum('max_score'),
        ]);
    }

    /**
     * ดึงรายงานเจาะลึกข้อผิดพลาดของเกณฑ์ข้อนั้น (Criteria Error Drilldown Report)
     */
    public function criteriaErrorReport(Request $request)
    {
        $criteriaId = $request->input('criteria_id');
        $criteriaCode = $request->input('criteria_code');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $auditTarget = $request->input('audit_target', 'all');
        $channel = $request->input('channel', 'all');

        $criteria = null;
        if ($criteriaId) {
            $criteria = MraCriteria::with('category')->find($criteriaId);
        } elseif ($criteriaCode) {
            $criteria = MraCriteria::with('category')->where('code', $criteriaCode)->first();
        }

        if (!$criteria) {
            return response()->json(['error' => 'ไม่พบข้อมูลเกณฑ์ที่ระบุ'], 404);
        }

        $auditQuery = MraAudit::query()->whereIn('status', ['audited', 'corrected']);

        if ($channel && in_array($channel, ['opd', 'ipd'], true)) {
            $auditQuery->where('audit_type', $channel);
        }

        if ($fromDate && $toDate) {
            if ($auditTarget === 'internal') {
                $auditQuery->where('audit_target', 'internal')
                    ->whereDate('visit_date', '>=', $fromDate)
                    ->whereDate('visit_date', '<=', $toDate);
            } elseif ($auditTarget === 'rta') {
                $auditQuery->where('audit_target', 'rta')
                    ->whereDate('audited_at', '>=', $fromDate)
                    ->whereDate('audited_at', '<=', $toDate);
            } else {
                $auditQuery->where(function ($q) use ($fromDate, $toDate) {
                    $q->where(function ($sub) use ($fromDate, $toDate) {
                        $sub->where('audit_target', 'internal')
                            ->whereDate('visit_date', '>=', $fromDate)
                            ->whereDate('visit_date', '<=', $toDate);
                    })->orWhere(function ($sub) use ($fromDate, $toDate) {
                        $sub->where('audit_target', 'rta')
                            ->whereDate('audited_at', '>=', $fromDate)
                            ->whereDate('audited_at', '<=', $toDate);
                    });
                });
            }
        } elseif ($auditTarget && in_array($auditTarget, ['internal', 'rta'], true)) {
            $auditQuery->where('audit_target', $auditTarget);
        }

        $auditIds = (clone $auditQuery)->pluck('id');

        // รายการประเมินทั้งหมดของข้อนี้ (Pass + Fail) เพื่อหาอัตราความผิดพลาด
        $allDetailsQuery = MraAuditDetail::where('mra_criteria_id', $criteria->id)
            ->whereIn('mra_audit_id', $auditIds);

        $totalEvaluated = (clone $allDetailsQuery)->whereIn('result', ['pass', 'fail'])->count();

        // รายการที่ Fail
        $failedDetails = MraAuditDetail::where('mra_criteria_id', $criteria->id)
            ->whereIn('mra_audit_id', $auditIds)
            ->where('result', 'fail')
            ->with(['audit.auditor'])
            ->latest('id')
            ->get();

        $failCount = $failedDetails->count();
        $totalLostScore = $failedDetails->sum(function ($d) use ($criteria) {
            $max = $d->max_score !== null ? (float)$d->max_score : (float)$criteria->max_score;
            $obtained = (float)($d->obtained_score ?? 0);
            return max(0, $max - $obtained);
        });

        $failRate = $totalEvaluated > 0 ? round(($failCount / $totalEvaluated) * 100, 1) : 0;

        $records = $failedDetails->map(function ($detail) use ($criteria) {
            $audit = $detail->audit;
            $maxScore = $detail->max_score !== null ? (float)$detail->max_score : (float)$criteria->max_score;
            $obtainedScore = (float)($detail->obtained_score ?? 0);
            $lostScore = max(0, $maxScore - $obtainedScore);

            return [
                'detail_id' => $detail->id,
                'audit_id' => $audit?->id,
                'audit_type' => $audit?->audit_type ?? 'opd',
                'audit_target' => $audit?->audit_target ?? 'internal',
                'hn' => $audit?->hn,
                'patient_name' => PiiMask::patientName($audit?->patient_name),
                'vn' => $audit?->vn,
                'an' => $audit?->an,
                'visit_date' => $audit?->visit_date ? Carbon::parse($audit->visit_date)->format('Y-m-d') : null,
                'department' => $audit?->department ?: 'ไม่ระบุแผนก',
                'doctor_name' => $audit?->doctor_name ?: 'ไม่ระบุแพทย์',
                'auditor_name' => $audit?->auditor?->name ?: 'ไม่ระบุผู้ตรวจ',
                'audited_at' => $audit?->audited_at ? Carbon::parse($audit->audited_at)->format('Y-m-d H:i') : null,
                'max_score' => $maxScore,
                'obtained_score' => $obtainedScore,
                'lost_score' => $lostScore,
                'hosxp_value' => $detail->hosxp_value,
                'auditor_comment' => $detail->auditor_comment,
                'summary_notes' => $audit?->summary_notes,
            ];
        })->values();

        $uniqueAuditors = $records->pluck('auditor_name')->filter(fn($name) => $name !== 'ไม่ระบุผู้ตรวจ')->unique()->values();

        return response()->json([
            'criteria' => [
                'id' => $criteria->id,
                'code' => $criteria->code,
                'name' => $criteria->name,
                'name_en' => $criteria->name_en,
                'category_name' => $criteria->category?->name ?? 'ทั่วไป',
                'audit_type' => $criteria->category?->audit_type ?? 'opd',
                'max_score' => (float)$criteria->max_score,
                'audit_guide' => $criteria->audit_guide,
                'description' => $criteria->description,
            ],
            'summary' => [
                'total_lost_score' => round($totalLostScore, 2),
                'fail_count' => $failCount,
                'total_evaluated' => $totalEvaluated,
                'fail_rate_percentage' => $failRate,
                'auditors_count' => $uniqueAuditors->count(),
                'auditors' => $uniqueAuditors,
            ],
            'records' => $records,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'audit_target' => $auditTarget,
                'channel' => $channel,
            ],
        ]);
    }

    /**
     * ดึงหลักฐานเกณฑ์จาก HOSxP (OPD/ER/IPD)
     * พบหลักฐานชัดเจน = auto ผ่าน · ไม่พบ = ให้ตรวจเอง
     */
    public function autoCheck(Request $request)
    {
        $vn = $request->input('vn');

        if (!$vn) {
            return response()->json(['error' => 'VN is required'], 400);
        }

        $auditType = in_array($request->input('audit_type'), ['opd', 'ipd'], true)
            ? $request->input('audit_type')
            : 'opd';

        $payload = $this->mraAutoCheckService->fetchEvidence((string) $vn, $auditType);

        if (!empty($payload['error'])) {
            return response()->json([
                'vn' => $vn,
                'error' => $payload['error'],
                'auto_checks' => [],
                'checked_count' => 0,
                'evidence_found_count' => 0,
                'evidence_missing_count' => 0,
                'auto_pass_count' => 0,
                'case_meta' => $payload['case_meta'] ?? null,
            ], 404);
        }

        return response()->json($payload);
    }

    /**
     * บันทึก Audit ใหม่
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'vn' => 'nullable|string',
            'an' => 'nullable|string',
            'hn' => 'required|string',
            'cid' => 'nullable|string|max:32',
            'patient_name' => 'required|string',
            'birthdate' => 'nullable|date',
            'pttype' => 'nullable|string',
            'pttype_name' => 'nullable|string',
            'visit_date' => 'required|date',
            'visit_time' => 'nullable|string',
            'doctor_name' => 'nullable|string',
            'doctor_code' => 'nullable|string',
            'department' => 'nullable|string',
            'department_code' => 'nullable|string',
            'chief_complaint' => 'nullable|string',
            'pdx' => 'nullable|string',
            'pdx_icd10' => 'nullable|string',
            'bp_systolic' => 'nullable|integer',
            'bp_diastolic' => 'nullable|integer',
            'pulse' => 'nullable|numeric',
            'temperature' => 'nullable|numeric',
            'respiratory_rate' => 'nullable|integer',
            'audit_type' => 'required|in:opd,ipd',
            'audit_target' => 'required|in:internal,rta',
        ]);

        // ใช้ HN จาก HOSxP เป็นหลัก และดึงชื่อ/CID เต็มฝั่งเซิร์ฟเวอร์ (ไม่เชื่อค่าจากเบราว์เซอร์ที่ถูก mask)
        $hosxpPatient = $this->hosxpService->findPatient($validated['hn']);
        $validated['hn'] = $hosxpPatient['hn'] ?? $this->hosxpService->normalizeHn($validated['hn']);
        if ($hosxpPatient) {
            if (! empty($hosxpPatient['patient_name'])) {
                $validated['patient_name'] = $hosxpPatient['patient_name'];
            }
            if (! empty($hosxpPatient['cid'])) {
                $validated['cid'] = preg_replace('/\D+/', '', (string) $hosxpPatient['cid']);
            }
        }
        if (! empty($validated['cid']) && (strlen((string) $validated['cid']) !== 13 || str_contains((string) $validated['cid'], '*'))) {
            $validated['cid'] = null;
        }
        if (! empty($validated['vn'])) {
            $validated['vn'] = (string) $validated['vn'];
        }
        if (! empty($validated['an'])) {
            $validated['an'] = (string) $validated['an'];
        }

        $audit = MraAudit::create([
            ...$validated,
            'auditor_id' => Auth::id(),
            'status' => 'pending',
        ]);

        return redirect()->route('mra.audit', $audit->id)
            ->with('success', 'สร้าง Audit สำเร็จ กรุณาดำเนินการตรวจสอบ');
    }

    /**
     * หน้าตรวจสอบ Audit
     */
    public function audit(MraAudit $audit)
    {
        $audit->load(['details.criteria.category', 'auditor']);

        $categories = MraCategory::active()
            ->forAuditType($audit->audit_type ?: 'opd')
            ->with(['criteria' => function ($q) {
                $q->active()->orderBy('sort_order');
            }])
            ->get()
            ->map(fn ($category) => $this->serializeCategory($category));

        $existingResults = $audit->details->keyBy('mra_criteria_id');

        return Inertia::render('MRA/AuditForm', [
            'audit' => $audit,
            'categories' => $categories,
            'existingResults' => $existingResults,
            'passingScore' => 80,
            'standardLabel' => 'MRA 2563 · ' . strtoupper($audit->audit_type ?: 'opd'),
        ]);
    }

    /**
     * บันทึกผลการตรวจสอบ
     */
    public function saveAuditResults(Request $request, MraAudit $audit)
    {
        $validated = $request->validate([
            'results' => 'required|array',
            'results.*.criteria_id' => 'required|exists:mra_criteria,id',
            'results.*.result' => 'required|in:pass,fail,na,pending',
            'results.*.hosxp_value' => 'nullable|string',
            'results.*.auditor_comment' => 'nullable|string',
            'summary_notes' => 'nullable|string',
            'finalize' => 'boolean',
        ]);

        $validated['results'] = $this->applyDsdNaCascade($validated['results']);

        DB::transaction(function() use ($validated, $audit) {
            // ลบ details เก่า
            $audit->details()->delete();

            // บันทึก details ใหม่
            foreach ($validated['results'] as $result) {
                $criteria = MraCriteria::find($result['criteria_id']);
                
                $obtainedScore = 0;
                if ($result['result'] === 'pass') {
                    $obtainedScore = $criteria->max_score;
                }

                $audit->details()->create([
                    'mra_criteria_id' => $result['criteria_id'],
                    'category' => $criteria->category->name,
                    'item_code' => $criteria->code,
                    'item_description' => $criteria->name,
                    'hosxp_value' => $result['hosxp_value'] ?? null,
                    'max_score' => $criteria->max_score,
                    'obtained_score' => $obtainedScore,
                    'is_correct' => $result['result'] === 'pass',
                    'result' => $result['result'],
                    'auditor_comment' => $result['auditor_comment'] ?? null,
                ]);
            }

            // Update audit notes
            if (isset($validated['summary_notes'])) {
                $audit->update(['summary_notes' => $validated['summary_notes']]);
            }

            // Calculate and update scores
            $scores = $audit->calculateScores();

            // Finalize if requested
            if ($validated['finalize'] ?? false) {
                if (($scores['total_max_score'] ?? 0) <= 0) {
                    abort(422, 'ไม่สามารถสรุปผลได้ เพราะทุกรายการเป็น N/A — กรุณาประเมินอย่างน้อย 1 ข้อ');
                }
                $audit->markAsAudited();
            }
        });

        $message = ($validated['finalize'] ?? false)
            ? 'บันทึกและสรุปผลการตรวจสอบเรียบร้อยแล้ว'
            : 'บันทึกผลการตรวจสอบเรียบร้อยแล้ว';

        return redirect()->back()->with('success', $message);
    }

    /**
     * IPD-01: เมื่อ dsd_3 เป็น N/A ให้ dsd_4 เป็น N/A ตาม
     *
     * @param  array<int, array<string, mixed>>  $results
     * @return array<int, array<string, mixed>>
     */
    private function applyDsdNaCascade(array $results): array
    {
        $ids = collect($results)->pluck('criteria_id')->filter()->all();
        if ($ids === []) {
            return $results;
        }

        $codes = MraCriteria::query()
            ->whereIn('id', $ids)
            ->pluck('code', 'id');

        $dsd3Result = null;
        $dsd4Index = null;
        foreach ($results as $index => $result) {
            $code = $codes->get($result['criteria_id']);
            if ($code === 'dsd_3') {
                $dsd3Result = $result['result'] ?? null;
            }
            if ($code === 'dsd_4') {
                $dsd4Index = $index;
            }
        }

        if ($dsd3Result === 'na' && $dsd4Index !== null) {
            $results[$dsd4Index]['result'] = 'na';
        }

        return $results;
    }

    /**
     * แสดงรายละเอียด Audit
     */
    public function show(MraAudit $audit)
    {
        $audit->load(['details.criteria.category', 'auditor']);
        
        $categories = MraCategory::active()
            ->forAuditType($audit->audit_type ?: 'opd')
            ->with(['criteria' => function ($q) {
                $q->active()->orderBy('sort_order');
            }])
            ->get()
            ->map(fn ($category) => $this->serializeCategory($category));

        return Inertia::render('MRA/Show', [
            'audit' => $audit,
            'categories' => $categories,
            'passingScore' => 80,
        ]);
    }

    /**
     * ส่งออกรายงาน PDF ผลการตรวจสอบเวชระเบียน
     */
    public function exportPdf(MraAudit $audit, ThaiPdfService $pdf): Response
    {
        $audit->load(['details.criteria.category', 'auditor']);

        $categories = MraCategory::active()
            ->forAuditType($audit->audit_type ?: 'opd')
            ->with(['criteria' => function ($q) {
                $q->active()->orderBy('sort_order');
            }])
            ->get();

        $detailsByCriteria = $audit->details->keyBy('mra_criteria_id');

        $categoryBlocks = $categories->map(function (MraCategory $category) use ($detailsByCriteria) {
            $rows = $category->criteria->map(function ($criterion) use ($detailsByCriteria, $category) {
                $detail = $detailsByCriteria->get($criterion->id);
                $result = $detail?->result ?? 'pending';
                $maxScore = (float) ($detail?->max_score ?? $criterion->max_score ?? 0);
                $obtained = $result === 'pass' ? $maxScore : 0;

                return [
                    'code' => $criterion->code,
                    'name' => $criterion->name,
                    'hosxp_value' => $detail?->hosxp_value,
                    'result' => $result,
                    'max_score' => $maxScore,
                    'obtained_score' => $obtained,
                    'comment' => trim((string) ($detail?->auditor_comment ?? '')),
                ];
            })->values();

            $scored = $rows->filter(fn ($r) => in_array($r['result'], ['pass', 'fail'], true));
            $pass = $scored->where('result', 'pass')->count();
            $fail = $scored->where('result', 'fail')->count();
            $maxScore = $scored->sum('max_score');
            $obtainedScore = $scored->where('result', 'pass')->sum('max_score');

            return [
                'code' => $category->code,
                'name' => $category->name,
                'name_en' => $category->name_en,
                'pass' => $pass,
                'fail' => $fail,
                'na' => $rows->where('result', 'na')->count(),
                'max_score' => $maxScore,
                'obtained_score' => $obtainedScore,
                'percent' => $maxScore > 0 ? round(($obtainedScore / $maxScore) * 100, 1) : 0,
                'rows' => $rows,
            ];
        })->values();

        $failedItems = $categoryBlocks
            ->flatMap(function ($block) {
                return collect($block['rows'])
                    ->where('result', 'fail')
                    ->map(fn ($row) => array_merge($row, [
                        'category_code' => $block['code'],
                        'category_name' => $block['name'],
                    ]));
            })
            ->values();

        $failCount = max(0, (int) ($audit->total_items ?? 0) - (int) ($audit->correct_items ?? 0));
        if ($failCount === 0 && $failedItems->isNotEmpty()) {
            $failCount = $failedItems->count();
        }

        [$fontRegularUri, $fontBoldUri] = $pdf->fontUris();
        $now = now()->timezone(config('app.timezone'));

        $statusLabels = [
            'pending' => 'รอตรวจสอบ',
            'in_progress' => 'กำลังตรวจสอบ',
            'audited' => 'ตรวจสอบแล้ว',
            'corrected' => 'แก้ไขแล้ว',
        ];

        $html = view('mra.audit-result-pdf', [
            'hospitalName' => self::HOSPITAL_NAME,
            'audit' => $audit,
            'patientNameMasked' => \App\Support\PiiMask::patientName($audit->patient_name),
            'cidMasked' => \App\Support\PiiMask::cid($audit->cid),
            'categoryBlocks' => collect(\App\Support\PiiMask::maskTree($categoryBlocks->toArray())),
            'failedItems' => collect(\App\Support\PiiMask::maskTree($failedItems->toArray())),
            'failCount' => $failCount,
            'statusLabel' => $statusLabels[$audit->status] ?? $audit->status,
            'auditTypeLabel' => strtoupper((string) ($audit->audit_type ?: 'opd')),
            'generatedAt' => $this->formatThaiDateTime($now),
            'generatedAtDate' => $this->formatThaiDate($now),
            'visitDateLabel' => $audit->visit_date
                ? $this->formatThaiDate(Carbon::parse($audit->visit_date)->timezone(config('app.timezone')))
                : '-',
            'auditedAtLabel' => $audit->audited_at
                ? $this->formatThaiDateTime(Carbon::parse($audit->audited_at)->timezone(config('app.timezone')))
                : null,
            'fontRegularUri' => $fontRegularUri,
            'fontBoldUri' => $fontBoldUri,
        ])->render();

        $filename = 'MRA-'.$audit->hn.'-'.$audit->id.'.pdf';

        return response($pdf->render($html, 'portrait'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Update existing audit
     */
    public function update(Request $request, MraAudit $audit)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,in_progress,audited,corrected',
            'audit_target' => 'nullable|in:internal,rta',
            'doctor_name' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:255',
            'summary_notes' => 'nullable|string',
        ]);

        $audit->update($validated);

        if ($validated['status'] === 'audited') {
            $audit->calculateScores();
            if (!$audit->audited_at) {
                $audit->update(['audited_at' => now()]);
            }
        }

        return redirect()->back()->with('success', 'แก้ไขข้อมูลการตรวจเรียบร้อยแล้ว');
    }

    /**
     * ลบ Audit
     */
    public function destroy(MraAudit $audit)
    {
        $audit->delete();
        return redirect()->route('mra.index')->with('success', 'ลบ Audit เรียบร้อยแล้ว');
    }

    /**
     * Statistics API
     */
    public function statistics(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));

        $stats = [
            'period' => [
                'from' => $fromDate,
                'to' => $toDate,
            ],
            'summary' => [
                'total_audits' => MraAudit::whereBetween('visit_date', [$fromDate, $toDate])->count(),
                'completed_audits' => MraAudit::where('status', 'audited')
                    ->whereBetween('visit_date', [$fromDate, $toDate])->count(),
                'avg_accuracy' => round(MraAudit::where('status', 'audited')
                    ->whereBetween('visit_date', [$fromDate, $toDate])
                    ->avg('accuracy_percentage') ?? 0, 2),
                'target' => 90,
            ],
        ];

        return response()->json($stats);
    }

    /**
     * รายงาน MRA — แยก OPD / IPD
     */
    public function reports(Request $request)
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $channel = $request->input('channel', 'all');
        $auditTarget = $request->input('audit_target', 'all');

        return Inertia::render('MRA/Reports', $this->reportsPayload($fromDate, $toDate, $channel, $auditTarget));
    }

    public function exportReportsPdf(Request $request, ThaiPdfService $pdf): Response
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $channel = $request->input('channel', 'all');
        $auditTarget = $request->input('audit_target', 'all');
        $data = $this->reportsPayload($fromDate, $toDate, $channel, $auditTarget);
        $channel = $data['filters']['channel'];
        $overviewStats = match ($channel) {
            'opd' => $data['opd']['stats'],
            'ipd' => $data['ipd']['stats'],
            default => $data['stats'],
        };

        [$fontRegularUri, $fontBoldUri] = $pdf->fontUris();
        $now = now()->timezone(config('app.timezone'));
        $channelLabel = match ($data['filters']['channel']) {
            'opd' => 'ผู้ป่วยนอก (OPD)',
            'ipd' => 'ผู้ป่วยใน (IPD)',
            default => 'ทั้งหมด (OPD + IPD)',
        };

        $targetLabel = match ($data['filters']['audit_target']) {
            'internal' => 'ตรวจสอบภายใน (Internal Audit)',
            'rta' => 'ส่ง ทบ. (กองทัพบก)',
            default => 'ทั้งหมด (Internal + ส่ง ทบ.)',
        };

        $dateTypeLabel = match ($data['filters']['audit_target']) {
            'internal' => 'ช่วงวันที่ผู้มารับบริการ',
            'rta' => 'ช่วงวันที่ตรวจสอบข้อมูล',
            default => 'ช่วงวันที่',
        };

        $html = view('mra.reports-pdf', [
            'hospitalName' => self::HOSPITAL_NAME,
            'stats' => $overviewStats,
            'opd' => $data['opd'],
            'ipd' => $data['ipd'],
            'audits' => $data['audits'],
            'auditsSummary' => $data['audits_summary'],
            'filters' => $data['filters'],
            'channelLabel' => $channelLabel,
            'targetLabel' => $targetLabel,
            'dateTypeLabel' => $dateTypeLabel,
            'fromDateLabel' => $this->formatThaiDate(Carbon::parse($data['filters']['from_date'])->timezone(config('app.timezone'))),
            'toDateLabel' => $this->formatThaiDate(Carbon::parse($data['filters']['to_date'])->timezone(config('app.timezone'))),
            'generatedAt' => $this->formatThaiDateTime($now),
            'generatedAtDate' => $this->formatThaiDate($now),
            'fontRegularUri' => $fontRegularUri,
            'fontBoldUri' => $fontBoldUri,
        ])->render();

        return response($pdf->render($html, 'portrait', true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="รายงานสรุป-MRA.pdf"',
        ]);
    }

    /**
     * ส่งออกรายงาน MRA เป็นไฟล์ Excel (.xlsx) ที่มี 2 Sheet (IPD และ OPD-ER)
     */
    public function exportReportsExcel(Request $request, MraExcelReportService $excelService): BinaryFileResponse
    {
        $fromDate = $request->input('from_date', now()->startOfMonth()->format('Y-m-d'));
        $toDate = $request->input('to_date', now()->format('Y-m-d'));
        $auditTarget = $request->input('audit_target', 'all');

        $spreadsheet = $excelService->generateReport($fromDate, $toDate, $auditTarget);

        $tempFile = tempnam(sys_get_temp_dir(), 'mra_excel_');
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save($tempFile);

        $targetSuffix = match ($auditTarget) {
            'internal' => '_internal',
            'rta' => '_rta',
            default => '',
        };
        $filename = "รายงานสรุป-MRA_{$fromDate}_{$toDate}{$targetSuffix}.xlsx";

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * ตั้งค่า MRA
     */
    public function settings()
    {
        $categories = MraCategory::with(['criteria' => function ($q) {
            $q->orderBy('sort_order');
        }])
            ->orderBy('audit_type')
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($category) => $this->serializeCategory($category));

        return Inertia::render('MRA/Settings', [
            'categories' => $categories,
            'standardLabel' => 'Medical Record Audit Guideline ปี 2563 (สปสช./สรพ./HA)',
            'passingScore' => 80,
            'opdCount' => MraCategory::where('audit_type', 'opd')->count(),
            'ipdCount' => MraCategory::where('audit_type', 'ipd')->count(),
        ]);
    }

    /**
     * คู่มือใช้งานระบบ MRA
     */
    public function guide()
    {
        return Inertia::render('MRA/Guide');
    }

    private function serializeCategory(MraCategory $category): array
    {
        return [
            'id' => $category->id,
            'code' => $category->code,
            'audit_type' => $category->audit_type,
            'section_key' => $category->section_key,
            'name' => $category->name,
            'name_en' => $category->name_en,
            'description' => $category->description,
            'hint' => $category->hint,
            'weight' => $category->weight,
            'is_conditional' => (bool) $category->is_conditional,
            'is_required_section' => (bool) $category->is_required_section,
            'criteria' => $category->criteria->map(function ($c) {
                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'group_key' => $c->group_key,
                    'group_title' => $c->group_title,
                    'name' => $c->name,
                    'name_en' => $c->name_en,
                    'description' => $c->description,
                    'audit_guide' => $c->audit_guide,
                    'data_type' => $c->data_type,
                    'max_score' => $c->max_score,
                    'is_required' => (bool) $c->is_required,
                    'is_bonus' => (bool) $c->is_bonus,
                    'is_active' => (bool) $c->is_active,
                    'sort_order' => $c->sort_order,
                ];
            })->values(),
        ];
    }

    /**
     * @return array{stats: array, monthlyTrends: \Illuminate\Support\Collection, categoryStats: \Illuminate\Support\Collection, topErrors: \Illuminate\Support\Collection, recentAudits: \Illuminate\Support\Collection}
     */
    private function dashboardPayload(): array
    {
        $thisMonthStart = now()->startOfMonth();
        $lastMonthStart = now()->subMonth()->startOfMonth();
        $lastMonthEnd = now()->subMonth()->endOfMonth();

        $stats = [
            'total_audits' => MraAudit::count(),
            'pending_audits' => MraAudit::where('status', 'pending')->count(),
            'in_progress_audits' => MraAudit::where('status', 'in_progress')->count(),
            'completed_audits' => MraAudit::whereIn('status', ['audited', 'corrected'])->count(),
            'avg_accuracy' => round(MraAudit::whereIn('status', ['audited', 'corrected'])
                ->avg('accuracy_percentage') ?? 0, 2),
            'this_month_audits' => MraAudit::where('created_at', '>=', $thisMonthStart)->count(),
            'this_month_accuracy' => round(MraAudit::whereIn('status', ['audited', 'corrected'])
                ->where('audited_at', '>=', $thisMonthStart)
                ->avg('accuracy_percentage') ?? 0, 2),
            'last_month_accuracy' => round(MraAudit::whereIn('status', ['audited', 'corrected'])
                ->whereBetween('audited_at', [$lastMonthStart, $lastMonthEnd])
                ->avg('accuracy_percentage') ?? 0, 2),
            'target_accuracy' => 90,
        ];

        $monthlyTrends = collect();
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = now()->subMonths($i)->startOfMonth();
            $monthEnd = now()->subMonths($i)->endOfMonth();
            $monthLabel = $monthStart->locale('th')->isoFormat('MMM');

            $monthStats = MraAudit::whereIn('status', ['audited', 'corrected'])
                ->whereBetween('audited_at', [$monthStart, $monthEnd])
                ->selectRaw('COUNT(*) as total, AVG(accuracy_percentage) as accuracy')
                ->first();

            $monthlyTrends->push([
                'month' => $monthLabel,
                'total' => $monthStats->total ?? 0,
                'accuracy' => round($monthStats->accuracy ?? 0, 1),
            ]);
        }

        $categoryStats = MraCategory::active()
            ->orderBy('audit_type')
            ->orderBy('sort_order')
            ->get()
            ->map(function ($category) {
                $details = MraAuditDetail::whereHas('criteria', function ($q) use ($category) {
                    $q->where('mra_category_id', $category->id);
                })->get();

                $total = $details->whereIn('result', ['pass', 'fail'])->count();
                $passed = $details->where('result', 'pass')->count();
                $failed = $details->where('result', 'fail')->count();

                return [
                    'id' => $category->id,
                    'code' => $category->code,
                    'name' => $category->name,
                    'audit_type' => $category->audit_type,
                    'total_audits' => $total,
                    'pass_count' => $passed,
                    'fail_count' => $failed,
                    'accuracy' => $total > 0 ? round(($passed / $total) * 100, 1) : 0,
                ];
            });

        $topErrors = MraAuditDetail::where('result', 'fail')
            ->with(['criteria.category'])
            ->select('mra_criteria_id', DB::raw('COUNT(*) as fail_count'))
            ->groupBy('mra_criteria_id')
            ->orderByDesc('fail_count')
            ->limit(10)
            ->get()
            ->map(function ($item) {
                $totalAudits = MraAuditDetail::where('mra_criteria_id', $item->mra_criteria_id)->count();

                return [
                    'criteria_id' => $item->mra_criteria_id,
                    'criteria_code' => $item->criteria?->code ?? '',
                    'criteria_name' => $item->criteria?->name ?? 'Unknown',
                    'category_name' => $item->criteria?->category?->name ?? '',
                    'fail_count' => $item->fail_count,
                    'percentage' => $totalAudits > 0 ? round(($item->fail_count / $totalAudits) * 100, 1) : 0,
                ];
            });

        $recentAudits = MraAudit::with('auditor')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($audit) {
                return [
                    'id' => $audit->id,
                    'hn' => $audit->hn,
                    'patient_name' => $audit->patient_name,
                    'visit_date' => $audit->visit_date,
                    'status' => $audit->status,
                    'accuracy_percentage' => $audit->accuracy_percentage,
                    'auditor_name' => $audit->auditor?->name,
                    'audited_at' => $audit->audited_at,
                ];
            });

        return [
            'stats' => $stats,
            'monthlyTrends' => $monthlyTrends,
            'categoryStats' => $categoryStats,
            'topErrors' => $topErrors,
            'recentAudits' => $recentAudits,
        ];
    }

    /**
     * @return array{stats: array, opd: array, ipd: array, categoryStats: \Illuminate\Support\Collection, topErrors: \Illuminate\Support\Collection, filters: array}
     */
    private function reportsPayload(string $fromDate, string $toDate, string $channel, string $auditTarget = 'all'): array
    {
        $channel = in_array($channel, ['all', 'opd', 'ipd'], true) ? $channel : 'all';
        $auditTarget = in_array($auditTarget, ['all', 'internal', 'rta'], true) ? $auditTarget : 'all';

        $applyFilter = function ($query) use ($auditTarget, $fromDate, $toDate) {
            $query->whereIn('status', ['audited', 'corrected']);
            if ($auditTarget === 'internal') {
                $query->where('audit_target', 'internal')
                    ->whereDate('visit_date', '>=', $fromDate)
                    ->whereDate('visit_date', '<=', $toDate);
            } elseif ($auditTarget === 'rta') {
                $query->where('audit_target', 'rta')
                    ->whereDate('audited_at', '>=', $fromDate)
                    ->whereDate('audited_at', '<=', $toDate);
            } else {
                $query->where(function ($q) use ($fromDate, $toDate) {
                    $q->where(function ($sub) use ($fromDate, $toDate) {
                        $sub->where('audit_target', 'internal')
                            ->whereDate('visit_date', '>=', $fromDate)
                            ->whereDate('visit_date', '<=', $toDate);
                    })->orWhere(function ($sub) use ($fromDate, $toDate) {
                        $sub->where('audit_target', 'rta')
                            ->whereDate('audited_at', '>=', $fromDate)
                            ->whereDate('audited_at', '<=', $toDate);
                    });
                });
            }
        };

        $buildStats = function (?string $auditType) use ($applyFilter) {
            $query = MraAudit::query();
            $applyFilter($query);
            if ($auditType) {
                $query->where('audit_type', $auditType);
            }

            return [
                'total_audits' => (clone $query)->count(),
                'completed_audits' => (clone $query)->count(),
                'avg_accuracy' => round((clone $query)->avg('accuracy_percentage') ?? 0, 2),
                'passed_audits' => (clone $query)->where('accuracy_percentage', '>=', 80)->count(),
                'target' => 80,
            ];
        };

        $buildCategoryStats = function (string $auditType) use ($applyFilter) {
            return MraCategory::active()
                ->forAuditType($auditType)
                ->orderBy('sort_order')
                ->get()
                ->map(function ($category) use ($applyFilter, $auditType) {
                    $details = MraAuditDetail::whereHas('audit', function ($q) use ($applyFilter, $auditType) {
                        $q->where('audit_type', $auditType);
                        $applyFilter($q);
                    })->whereHas('criteria', function ($q) use ($category) {
                        $q->where('mra_category_id', $category->id);
                    })->get();

                    $total = $details->whereIn('result', ['pass', 'fail'])->count();
                    $passed = $details->where('result', 'pass')->count();

                    return [
                        'id' => $category->id,
                        'code' => $category->code,
                        'name' => $category->name,
                        'audit_type' => $auditType,
                        'total' => $total,
                        'passed' => $passed,
                        'failed' => $total - $passed,
                        'accuracy' => $total > 0 ? round(($passed / $total) * 100, 1) : 0,
                    ];
                })
                ->values();
        };

        $buildTopErrors = function (string $auditType) use ($applyFilter) {
            return MraAuditDetail::where('result', 'fail')
                ->whereHas('audit', function ($q) use ($applyFilter, $auditType) {
                    $q->where('audit_type', $auditType);
                    $applyFilter($q);
                })
                ->whereHas('criteria.category', function ($q) use ($auditType) {
                    $q->where('audit_type', $auditType);
                })
                ->with(['criteria.category'])
                ->select('mra_criteria_id', DB::raw('COUNT(*) as fail_count'))
                ->groupBy('mra_criteria_id')
                ->orderByDesc('fail_count')
                ->limit(10)
                ->get()
                ->map(function ($item) use ($auditType) {
                    return [
                        'criteria_id' => $item->mra_criteria_id,
                        'criteria_code' => $item->criteria?->code ?? '',
                        'criteria_name' => $item->criteria?->name ?? 'Unknown',
                        'category_name' => $item->criteria?->category?->name ?? '',
                        'audit_type' => $auditType,
                        'fail_count' => $item->fail_count,
                    ];
                })
                ->values();
        };

        $opdCategories = $buildCategoryStats('opd');
        $ipdCategories = $buildCategoryStats('ipd');
        $opdErrors = $buildTopErrors('opd');
        $ipdErrors = $buildTopErrors('ipd');

        $auditsQuery = MraAudit::query();
        $applyFilter($auditsQuery);
        if ($channel !== 'all') {
            $auditsQuery->where('audit_type', $channel);
        }

        $allCategories = MraCategory::active()
            ->with(['criteria' => fn ($q) => $q->active()->orderBy('sort_order')])
            ->orderBy('audit_type')
            ->orderBy('sort_order')
            ->get();

        $rawAudits = (clone $auditsQuery)
            ->with([
                'auditor:id,name',
                'details' => function ($q) {
                    $q->with('criteria.category');
                },
            ])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->get();

        $audits = $rawAudits->map(function ($audit) use ($allCategories) {
            $relevantCats = $allCategories->where('audit_type', $audit->audit_type);

            $categoryScores = $relevantCats->map(function ($cat) use ($audit) {
                $critIds = $cat->criteria->pluck('id');
                $catDetails = $audit->details->whereIn('mra_criteria_id', $critIds);
                $evalDetails = $catDetails->whereIn('result', ['pass', 'fail']);
                $maxScore = (float) $evalDetails->sum('max_score');
                $obtainedScore = (float) $evalDetails->sum('obtained_score');
                $passCount = $catDetails->where('result', 'pass')->count();
                $failCount = $catDetails->where('result', 'fail')->count();
                $naCount = $catDetails->where('result', 'na')->count();
                $accuracy = $maxScore > 0 ? round(($obtainedScore / $maxScore) * 100, 1) : null;

                return [
                    'category_id' => $cat->id,
                    'code' => $cat->code,
                    'name' => $cat->name,
                    'max_score' => $maxScore,
                    'obtained_score' => $obtainedScore,
                    'pass_count' => $passCount,
                    'fail_count' => $failCount,
                    'na_count' => $naCount,
                    'accuracy' => $accuracy,
                ];
            })->values();

            $failedItems = $audit->details->where('result', 'fail')->map(function ($d) {
                return [
                    'criteria_id' => $d->mra_criteria_id,
                    'code' => $d->criteria?->code ?? $d->item_code ?? '',
                    'name' => $d->criteria?->name ?? $d->item_description ?? '',
                    'category_name' => $d->criteria?->category?->name ?? $d->category ?? '',
                    'max_score' => (float) $d->max_score,
                    'obtained_score' => (float) $d->obtained_score,
                    'comment' => $d->auditor_comment,
                    'hosxp_value' => $d->hosxp_value,
                    'error_type' => $d->error_type,
                ];
            })->values();

            return [
                'id' => $audit->id,
                'hn' => $audit->hn,
                'vn' => $audit->vn,
                'an' => $audit->an,
                'patient_name' => PiiMask::patientName($audit->patient_name),
                'pttype_name' => $audit->pttype_name,
                'visit_date' => $audit->visit_date ? Carbon::parse($audit->visit_date)->format('Y-m-d') : null,
                'visit_time' => $audit->visit_time,
                'doctor_name' => $audit->doctor_name,
                'department' => $audit->department,
                'chief_complaint' => $audit->chief_complaint,
                'pdx' => $audit->pdx,
                'pdx_icd10' => $audit->pdx_icd10,
                'audit_type' => $audit->audit_type,
                'audit_target' => $audit->audit_target,
                'status' => $audit->status,
                'total_items' => (int) $audit->total_items,
                'correct_items' => (int) $audit->correct_items,
                'total_max_score' => (float) $audit->total_max_score,
                'total_obtained_score' => (float) $audit->total_obtained_score,
                'accuracy_percentage' => (float) $audit->accuracy_percentage,
                'is_passed' => (float) $audit->accuracy_percentage >= 80,
                'auditor_name' => $audit->auditor?->name ?? 'ไม่ระบุผู้ตรวจ',
                'audited_at' => $audit->audited_at ? Carbon::parse($audit->audited_at)->format('Y-m-d H:i:s') : null,
                'summary_notes' => $audit->summary_notes,
                'category_scores' => $categoryScores,
                'failed_items' => $failedItems,
            ];
        });

        $totalFiles = $audits->count();
        $passedFiles = $audits->where('is_passed', true)->count();
        $failedFiles = $totalFiles - $passedFiles;
        $passRate = $totalFiles > 0 ? round(($passedFiles / $totalFiles) * 100, 1) : 0;
        $avgAccuracy = $totalFiles > 0 ? round((float) $audits->avg('accuracy_percentage'), 2) : 0;
        $maxAccuracy = $totalFiles > 0 ? round((float) $audits->max('accuracy_percentage'), 1) : 0;
        $minAccuracy = $totalFiles > 0 ? round((float) $audits->min('accuracy_percentage'), 1) : 0;

        $opdAudits = $audits->where('audit_type', 'opd');
        $ipdAudits = $audits->where('audit_type', 'ipd');

        $auditsSummary = [
            'total_files' => $totalFiles,
            'passed_files' => $passedFiles,
            'failed_files' => $failedFiles,
            'pass_rate' => $passRate,
            'avg_accuracy' => $avgAccuracy,
            'max_accuracy' => $maxAccuracy,
            'min_accuracy' => $minAccuracy,
            'target' => 80,
            'total_score_sum' => round((float) $audits->sum('total_obtained_score'), 1),
            'total_max_score_sum' => round((float) $audits->sum('total_max_score'), 1),
            'opd' => [
                'total' => $opdAudits->count(),
                'passed' => $opdAudits->where('is_passed', true)->count(),
                'failed' => $opdAudits->where('is_passed', false)->count(),
                'avg_accuracy' => $opdAudits->count() > 0 ? round((float) $opdAudits->avg('accuracy_percentage'), 1) : 0,
            ],
            'ipd' => [
                'total' => $ipdAudits->count(),
                'passed' => $ipdAudits->where('is_passed', true)->count(),
                'failed' => $ipdAudits->where('is_passed', false)->count(),
                'avg_accuracy' => $ipdAudits->count() > 0 ? round((float) $ipdAudits->avg('accuracy_percentage'), 1) : 0,
            ],
        ];

        return [
            'stats' => $buildStats(null),
            'opd' => [
                'stats' => $buildStats('opd'),
                'categoryStats' => $opdCategories,
                'topErrors' => $opdErrors,
            ],
            'ipd' => [
                'stats' => $buildStats('ipd'),
                'categoryStats' => $ipdCategories,
                'topErrors' => $ipdErrors,
            ],
            'categoryStats' => $opdCategories->concat($ipdCategories)->values(),
            'topErrors' => $opdErrors->concat($ipdErrors)
                ->sortByDesc('fail_count')
                ->take(10)
                ->values(),
            'audits' => $audits->values(),
            'audits_summary' => $auditsSummary,
            'filters' => [
                'from_date' => $fromDate,
                'to_date' => $toDate,
                'channel' => $channel,
                'audit_target' => $auditTarget,
            ],
        ];
    }

    private function mraStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'รอตรวจสอบ',
            'in_progress' => 'กำลังตรวจ',
            'audited' => 'เสร็จสิ้น',
            'corrected' => 'แก้ไขแล้ว',
            default => $status,
        };
    }

    private function formatThaiDate(Carbon $dt): string
    {
        $months = [1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.',
            7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.'];

        return $dt->day.' '.$months[(int) $dt->month].' '.($dt->year + 543);
    }

    private function formatThaiDateTime(Carbon $dt): string
    {
        return $this->formatThaiDate($dt).' เวลา '.$dt->format('H:i').' น.';
    }
}
