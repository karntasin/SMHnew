<?php

namespace App\Http\Controllers\Mra2;

use App\Http\Controllers\Controller;
use App\Models\Mra2\Mra2Audit;
use App\Models\Mra2\Mra2AuditDetail;
use App\Models\Mra2\Mra2Category;
use App\Models\Mra2\Mra2Criteria;
use App\Services\HosxpService;
use App\Services\Mra2\Mra2AutoCheckService;
use App\Support\PiiMask;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class Mra2Controller extends Controller
{
    private const HOSPITAL_NAME = 'โรงพยาบาลค่ายสุรสิงหนาท';

    public function __construct(
        protected HosxpService $hosxpService,
        protected Mra2AutoCheckService $mra2AutoCheckService
    ) {}

    /**
     * รายการการตรวจประเมิน MRA2 ทั้งหมด
     */
    public function index(Request $request)
    {
        $trashView = $request->status === 'trashed' || $request->input('trash') === '1';

        $query = $trashView
            ? Mra2Audit::onlyTrashed()->with(['auditor', 'deleter'])->orderBy('deleted_at', 'desc')
            : Mra2Audit::with('auditor')->orderBy('created_at', 'desc');

        if (!$trashView && $request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('audit_type')) {
            $query->where('audit_type', $request->audit_type);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('visit_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('visit_date', '<=', $request->date_to);
        }

        if ($request->filled('score_range')) {
            match ($request->score_range) {
                'excellent' => $query->where('accuracy_percentage', '>=', 90),
                'good' => $query->whereBetween('accuracy_percentage', [80, 89.99]),
                'fair' => $query->whereBetween('accuracy_percentage', [70, 79.99]),
                'need_improvement' => $query->where('accuracy_percentage', '<', 70)->where('accuracy_percentage', '>', 0),
                default => null,
            };
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                  ->orWhere('vn', 'like', "%{$search}%")
                  ->orWhere('an', 'like', "%{$search}%")
                  ->orWhere('patient_name', 'like', "%{$search}%");
            });
        }

        $audits = $query->paginate(15)->withQueryString();

        // Stats summary
        $stats = [
            'total' => Mra2Audit::count(),
            'pending' => Mra2Audit::where('status', 'pending')->count(),
            'in_progress' => Mra2Audit::where('status', 'in_progress')->count(),
            'audited' => Mra2Audit::whereIn('status', ['audited', 'corrected'])->count(),
            'avg_accuracy' => round(Mra2Audit::whereIn('status', ['audited', 'corrected'])->avg('accuracy_percentage') ?? 0, 1),
            'opd_count' => Mra2Audit::where('audit_type', 'opd')->count(),
            'ipd_count' => Mra2Audit::where('audit_type', 'ipd')->count(),
            'trashed' => Mra2Audit::onlyTrashed()->count(),
        ];

        return Inertia::render('MRA2/Index', [
            'audits' => $audits,
            'stats' => $stats,
            'is_trash_view' => $trashView,
            'filters' => $request->only(['status', 'audit_type', 'date_from', 'date_to', 'search', 'score_range', 'trash']),
        ]);
    }

    /**
     * หน้าแสดงสถิติและแดชบอร์ดคุณภาพ MRA2
     */
    public function dashboard()
    {
        $totalAudits = Mra2Audit::count();
        $completedAudits = Mra2Audit::whereIn('status', ['audited', 'corrected'])->count();
        $avgScore = round(Mra2Audit::whereIn('status', ['audited', 'corrected'])->avg('accuracy_percentage') ?? 0, 1);

        // Grade breakdown
        $grades = [
            'excellent' => Mra2Audit::whereIn('status', ['audited', 'corrected'])->where('accuracy_percentage', '>=', 90)->count(),
            'good' => Mra2Audit::whereIn('status', ['audited', 'corrected'])->whereBetween('accuracy_percentage', [80, 89.99])->count(),
            'fair' => Mra2Audit::whereIn('status', ['audited', 'corrected'])->whereBetween('accuracy_percentage', [70, 79.99])->count(),
            'need_improvement' => Mra2Audit::whereIn('status', ['audited', 'corrected'])->where('accuracy_percentage', '<', 70)->count(),
        ];

        // Type breakdown
        $typeStats = [
            'opd_total' => Mra2Audit::where('audit_type', 'opd')->count(),
            'opd_avg' => round(Mra2Audit::where('audit_type', 'opd')->whereIn('status', ['audited', 'corrected'])->avg('accuracy_percentage') ?? 0, 1),
            'ipd_total' => Mra2Audit::where('audit_type', 'ipd')->count(),
            'ipd_avg' => round(Mra2Audit::where('audit_type', 'ipd')->whereIn('status', ['audited', 'corrected'])->avg('accuracy_percentage') ?? 0, 1),
        ];

        // Top 5 failed criteria
        $topFailures = Mra2AuditDetail::where('result', 'fail')
            ->select('item_code', 'item_description', DB::raw('count(*) as fail_count'))
            ->groupBy('item_code', 'item_description')
            ->orderByDesc('fail_count')
            ->limit(7)
            ->get();

        // Recent 10 audits
        $recentAudits = Mra2Audit::with('auditor')
            ->orderBy('created_at', 'desc')
            ->limit(8)
            ->get();

        return Inertia::render('MRA2/Dashboard', [
            'stats' => [
                'total' => $totalAudits,
                'completed' => $completedAudits,
                'avg_score' => $avgScore,
                'grades' => $grades,
                'type_stats' => $typeStats,
            ],
            'topFailures' => $topFailures,
            'recentAudits' => $recentAudits,
        ]);
    }

    /**
     * หน้าสร้างการตรวจ MRA2 ใหม่
     */
    public function create()
    {
        return Inertia::render('MRA2/Create');
    }

    /**
     * ค้นหาผู้ป่วยจาก HOSxP ผ่าน HN, เลขบัตรประชาชน (CID) หรือ ชื่อ-นามสกุล
     */
    public function searchPatient(Request $request)
    {
        $search = trim((string) ($request->input('search') ?? $request->input('hn') ?? $request->input('q') ?? ''));
        if (!$search) {
            return response()->json(['error' => 'จำเป็นต้องระบุ HN, CID หรือชื่อ-นามสกุล'], 400);
        }

        try {
            $visitType = $request->input('visit_type'); // 'opd', 'ipd', 'all', or null
            $dateFrom = $this->parseDateParam($request->input('date_from'));
            $dateTo = $this->parseDateParam($request->input('date_to'));
            $defaultLimit = ($dateFrom || $dateTo) ? 100 : 50;
            $limit = min(max((int) $request->input('limit', $defaultLimit), 5), 200);

            // 1. ถ้าส่ง HN มาตรงๆ และเป็นตัวเลข
            if (ctype_digit($search) && strlen($search) <= 9) {
                $patient = $this->hosxpService->findPatient($search);
                if ($patient) {
                    $canonicalHn = $patient['hn'] ?? $this->hosxpService->normalizeHn($search);
                    $recentVisits = $this->hosxpService->getRecentVisits($canonicalHn, $limit, $visitType, $dateFrom, $dateTo);

                    return response()->json([
                        'patient' => $patient,
                        'recent_visits' => $recentVisits,
                        'patients' => [$patient],
                        'limit' => $limit,
                    ]);
                }
            }

            // 2. ค้นหาด้วย searchPatients (รองรับทั้งชื่อ, นามสกุล, CID, HN)
            $patients = $this->hosxpService->searchPatients($search, 25);

            if (empty($patients)) {
                return response()->json(['error' => "ไม่พบข้อมูลผู้ป่วยที่ตรงกับ \"{$search}\" ในระบบ HOSxP"], 404);
            }

            // ถ้าพบตรงกันเพียง 1 รายการ ให้ดึงประวัติการรับบริการให้อัตโนมัติทันที
            if (count($patients) === 1) {
                $patient = $patients[0];
                $canonicalHn = $patient['hn'];
                $recentVisits = $this->hosxpService->getRecentVisits($canonicalHn, $limit, $visitType, $dateFrom, $dateTo);

                return response()->json([
                    'patient' => $patient,
                    'recent_visits' => $recentVisits,
                    'patients' => $patients,
                    'limit' => $limit,
                ]);
            }

            // ถ้าพบหลายรายการ ส่งคืนรายการให้ผู้ใช้เลือก
            return response()->json([
                'patient' => null,
                'recent_visits' => [],
                'patients' => $patients,
                'multiple' => true,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'เกิดข้อผิดพลาดในการเชื่อมต่อ HOSxP: ' . $e->getMessage()], 500);
        }
    }

    private function parseDateParam(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', trim($value))?->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * คิวรอตรวจจาก HOSxP (ดึงรายชื่อผู้ป่วย IPD ที่จำหน่าย หรือ OPD ล่าสุด)
     */
    public function queue(Request $request)
    {
        $auditType = $request->input('audit_type', 'ipd');
        $dateFrom = $request->input('date_from', now()->subDays(14)->toDateString());
        $dateTo = $request->input('date_to', now()->toDateString());
        $ward = $request->input('ward');
        $search = trim((string) $request->input('search', ''));

        try {
            $conn = DB::connection('hosxp');

            if ($auditType === 'ipd') {
                // ดึงผู้ป่วยในที่จำหน่ายในช่วงวันที่เลือก
                $q = $conn->table('ipt')
                    ->join('patient', 'ipt.hn', '=', 'patient.hn')
                    ->leftJoin('ward', 'ipt.ward', '=', 'ward.ward')
                    ->leftJoin('doctor', 'ipt.dchdoctor', '=', 'doctor.code')
                    ->whereBetween('ipt.dchdate', [$dateFrom, $dateTo]);

                if (!empty($search)) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('patient.fname', 'like', "%{$search}%")
                            ->orWhere('patient.lname', 'like', "%{$search}%")
                            ->orWhere('patient.hn', 'like', "%{$search}%")
                            ->orWhere('ipt.an', 'like', "%{$search}%");
                    });
                }

                if (!empty($ward)) {
                    $q->where('ipt.ward', $ward);
                }

                $rawCases = $q->select([
                        'ipt.an',
                        'ipt.vn',
                        'ipt.hn',
                        'patient.fname',
                        'patient.lname',
                        'patient.pname',
                        'patient.birthday',
                        'ipt.regdate',
                        'ipt.dchdate',
                        'ipt.ward as ward_code',
                        'ward.name as ward_name',
                        'doctor.name as doctor_name',
                        'ipt.dchstts',
                    ])
                    ->orderBy('ipt.dchdate', 'desc')
                    ->limit(50)
                    ->get();
            } else {
                // ดึงผู้ป่วยนอกที่มารับบริการ
                $q = $conn->table('ovst')
                    ->join('patient', 'ovst.hn', '=', 'patient.hn')
                    ->leftJoin('clinic', 'ovst.main_dep', '=', 'clinic.clinic')
                    ->leftJoin('doctor', 'ovst.doctor', '=', 'doctor.code')
                    ->whereBetween('ovst.vstdate', [$dateFrom, $dateTo]);

                if (!empty($search)) {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('patient.fname', 'like', "%{$search}%")
                            ->orWhere('patient.lname', 'like', "%{$search}%")
                            ->orWhere('patient.hn', 'like', "%{$search}%")
                            ->orWhere('ovst.vn', 'like', "%{$search}%");
                    });
                }

                $rawCases = $q->select([
                        'ovst.vn',
                        'ovst.an',
                        'ovst.hn',
                        'patient.fname',
                        'patient.lname',
                        'patient.pname',
                        'patient.birthday',
                        'ovst.vstdate as regdate',
                        'ovst.vstdate as dchdate',
                        'clinic.name as ward_name',
                        'doctor.name as doctor_name',
                    ])
                    ->orderBy('ovst.vstdate', 'desc')
                    ->limit(50)
                    ->get();
            }

            // ตรวจสอบว่าเคยตรวจใน MRA2 หรือยัง
            $existingAn = Mra2Audit::whereNotNull('an')->pluck('id', 'an')->toArray();
            $existingVn = Mra2Audit::whereNotNull('vn')->pluck('id', 'vn')->toArray();

            $cases = $rawCases->map(function ($row) use ($existingAn, $existingVn, $auditType) {
                $an = $row->an ?? null;
                $vn = $row->vn ?? null;
                $isAudited = false;
                $auditId = null;

                if ($an && isset($existingAn[$an])) {
                    $isAudited = true;
                    $auditId = $existingAn[$an];
                } elseif ($vn && isset($existingVn[$vn])) {
                    $isAudited = true;
                    $auditId = $existingVn[$vn];
                }

                $fullName = trim(($row->pname ?? '') . ' ' . ($row->fname ?? '') . ' ' . ($row->lname ?? ''));

                return [
                    'an' => $an,
                    'vn' => $vn,
                    'hn' => $row->hn,
                    'patient_name' => $fullName,
                    'birthdate' => $row->birthday ?? null,
                    'visit_date' => $row->regdate ?? null,
                    'discharge_date' => $row->dchdate ?? null,
                    'department' => $row->ward_name ?? 'แผนกผู้ป่วย',
                    'doctor_name' => $row->doctor_name ?? null,
                    'audit_type' => $auditType,
                    'is_audited' => $isAudited,
                    'audit_id' => $auditId,
                ];
            });

            // ดึงรายชื่อหอผู้ป่วยสำหรับ Dropdown
            $wards = $conn->table('ward')->select('ward as code', 'name')->get();

            return Inertia::render('MRA2/Queue', [
                'cases' => $cases,
                'wards' => $wards,
                'filters' => [
                    'audit_type' => $auditType,
                    'date_from' => $dateFrom,
                    'date_to' => $dateTo,
                    'ward' => $ward,
                    'search' => $search,
                ],
            ]);
        } catch (\Throwable $e) {
            return Inertia::render('MRA2/Queue', [
                'cases' => [],
                'wards' => [],
                'filters' => ['audit_type' => $auditType],
                'error' => 'ไม่สามารถเชื่อมต่อฐานข้อมูล HOSxP ได้: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * เริ่มสร้างเคสการตรวจ MRA2
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'vn' => 'nullable|string',
            'an' => 'nullable|string',
            'hn' => 'required|string',
            'audit_type' => 'required|in:opd,ipd',
            'audit_target' => 'nullable|string',
        ]);

        $auditType = $validated['audit_type'];
        $hn = $validated['hn'];
        $vn = $validated['vn'] ?? null;
        $an = $validated['an'] ?? null;

        // ดึงข้อมูลพื้นฐานจาก HOSxP
        $visitData = $vn ? $this->hosxpService->getVisitData($vn) : null;
        $patient = $this->hosxpService->findPatient($hn);

        $patientName = $visitData['patient_name'] ?? ($patient ? ($patient['fname'] . ' ' . $patient['lname']) : 'ผู้รับบริการ');

        // ตรวจสอบว่าเคยสร้างไว้แล้วหรือไม่
        $existing = Mra2Audit::where('hn', $hn)
            ->when($vn, fn ($q) => $q->where('vn', $vn))
            ->when($an, fn ($q) => $q->where('an', $an))
            ->first();

        if ($existing) {
            return redirect()->route('mra2.audit', $existing->id);
        }

        // สร้าง Audit และ Details ใน Transaction
        $audit = DB::transaction(function () use ($vn, $an, $hn, $patient, $patientName, $visitData, $auditType, $validated) {
            $createdAudit = Mra2Audit::create([
                'vn' => $vn,
                'an' => $an,
                'hn' => $hn,
                'cid' => $patient['cid'] ?? null,
                'patient_name' => $patientName,
                'birthdate' => $patient['birthday'] ?? null,
                'pttype' => $visitData['pttype'] ?? null,
                'pttype_name' => $visitData['pttype_name'] ?? null,
                'visit_date' => $visitData['vstdate'] ?? now()->toDateString(),
                'visit_time' => $visitData['vsttime'] ?? null,
                'discharge_date' => $visitData['dchdate'] ?? null,
                'doctor_name' => $visitData['doctor_name'] ?? null,
                'doctor_code' => $visitData['doctor'] ?? null,
                'department' => $visitData['department'] ?? ($visitData['ward_name'] ?? null),
                'department_code' => $visitData['depcode'] ?? null,
                'ward_name' => $visitData['ward_name'] ?? null,
                'ward_code' => $visitData['ward'] ?? null,
                'chief_complaint' => $visitData['cc'] ?? null,
                'pdx' => $visitData['pdx'] ?? null,
                'pdx_icd10' => $visitData['pdx'] ?? null,
                'bp_systolic' => $visitData['bps'] ?? null,
                'bp_diastolic' => $visitData['bpd'] ?? null,
                'pulse' => $visitData['pulse'] ?? null,
                'temperature' => $visitData['temperature'] ?? null,
                'respiratory_rate' => $visitData['rr'] ?? null,
                'auditor_id' => Auth::id(),
                'status' => 'in_progress',
                'audit_type' => $auditType,
                'audit_target' => $validated['audit_target'] ?? 'internal',
            ]);

            // สร้าง Details ตามเกณฑ์ของ audit_type
            $criteriaList = Mra2Criteria::whereHas('category', function ($q) use ($auditType) {
                $q->forAuditType($auditType)->where('is_active', true);
            })->with('category')->get();

            foreach ($criteriaList as $crit) {
                Mra2AuditDetail::create([
                    'mra2_audit_id' => $createdAudit->id,
                    'mra2_criteria_id' => $crit->id,
                    'category' => mb_substr($crit->category?->name ?? '', 0, 250),
                    'item_code' => mb_substr($crit->code, 0, 100),
                    'item_description' => $crit->name,
                    'max_score' => ($crit->is_bonus || $crit->is_deduction) ? 0 : $crit->max_score,
                    'obtained_score' => 0,
                    'is_correct' => false,
                    'result' => 'pending',
                ]);
            }

            $createdAudit->calculateScores();

            return $createdAudit;
        });

        return redirect()->route('mra2.audit', $audit->id);
    }

    /**
     * หน้าจอตรวจประเมิน MRA2
     */
    public function audit(Mra2Audit $audit)
    {
        $audit->load(['auditor', 'details.criteria.category']);

        $categories = Mra2Category::forAuditType($audit->audit_type)
            ->active()
            ->with(['criteria' => fn ($q) => $q->active()])
            ->get();

        return Inertia::render('MRA2/AuditForm', [
            'audit' => $audit,
            'categories' => $categories,
        ]);
    }

    /**
     * ดึงหลักฐานและตรวจจับผลลัพธ์อัตโนมัติจาก HOSxP
     */
    public function autoCheck(Mra2Audit $audit)
    {
        $vn = $audit->vn;
        if (empty($vn) && !empty($audit->an)) {
            try {
                $vn = DB::connection('hosxp')->table('ipt')->where('an', $audit->an)->value('vn');
            } catch (\Throwable $e) {
                // ignore
            }
        }

        if (empty($vn)) {
            return response()->json(['error' => 'เคสนี้ไม่มีเลข VN หรือ AN สำหรับเชื่อมโยงข้อมูล HOSxP'], 400);
        }

        $evidence = $this->mra2AutoCheckService->fetchEvidence($vn, $audit->audit_type);

        return response()->json($evidence);
    }

    /**
     * บันทึกผลการตรวจประเมิน MRA2
     */
    public function saveAuditResults(Request $request, Mra2Audit $audit)
    {
        $validated = $request->validate([
            'results' => 'required|array',
            'results.*.id' => 'required|integer',
            'results.*.result' => 'required|in:pass,fail,na,pending',
            'results.*.obtained_score' => 'nullable|numeric',
            'results.*.auditor_comment' => 'nullable|string',
            'results.*.error_type' => 'nullable|string',
            'summary_notes' => 'nullable|string',
            'status' => 'nullable|in:in_progress,audited,corrected',
        ]);

        DB::transaction(function () use ($validated, $audit) {
            foreach ($validated['results'] as $item) {
                Mra2AuditDetail::where('id', $item['id'])
                    ->where('mra2_audit_id', $audit->id)
                    ->update([
                        'result' => $item['result'],
                        'obtained_score' => $item['result'] === 'pass' ? ($item['obtained_score'] ?? 1) : 0,
                        'is_correct' => ($item['result'] === 'pass'),
                        'auditor_comment' => $item['auditor_comment'] ?? null,
                        'error_type' => $item['error_type'] ?? null,
                    ]);
            }

            $audit->summary_notes = $validated['summary_notes'] ?? $audit->summary_notes;
            $audit->status = $validated['status'] ?? 'audited';
            $audit->auditor_id = Auth::id() ?: $audit->auditor_id;
            $audit->audited_at = now();
            $audit->save();

            $audit->calculateScores();
        });

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึกผลการตรวจประเมินสำเร็จ',
                'audit' => $audit->fresh(['details']),
            ]);
        }

        return redirect()->route('mra2.show', $audit->id)->with('success', 'บันทึกผลสำเร็จ');
    }

    /**
     * แสดงผลการตรวจและสถิติรายเคส
     */
    public function show(Mra2Audit $audit)
    {
        $audit->load(['auditor', 'details.criteria.category']);

        $categories = Mra2Category::forAuditType($audit->audit_type)
            ->active()
            ->with(['criteria' => fn ($q) => $q->active()])
            ->get();

        return Inertia::render('MRA2/Show', [
            'audit' => $audit,
            'categories' => $categories,
            'qrCodeUrl' => $audit->qr_code_url,
        ]);
    }

    /**
     * หน้าสแกน QR Code ติดเวชระเบียน (สำหรับมือถือ/แท็บเล็ต)
     */
    public function chartScanView(string $uuid)
    {
        $audit = Mra2Audit::where('uuid', $uuid)
            ->with(['auditor', 'details.criteria.category'])
            ->firstOrFail();

        $categories = Mra2Category::forAuditType($audit->audit_type)
            ->active()
            ->with(['criteria' => fn ($q) => $q->active()])
            ->get();

        // Failed items summary
        $failedItems = $audit->details()
            ->where('result', 'fail')
            ->with('criteria')
            ->get();

        return Inertia::render('MRA2/ChartScanView', [
            'audit' => $audit,
            'categories' => $categories,
            'failedItems' => $failedItems,
            'qualityGrade' => $audit->quality_grade,
        ]);
    }

    /**
     * คู่มือเกณฑ์การตรวจ 2563 & หน้าตั้งค่าเกณฑ์การประเมิน
     */
    public function guide()
    {
        $opdCategories = Mra2Category::forAuditType('opd')
            ->with(['criteria' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        $ipdCategories = Mra2Category::forAuditType('ipd')
            ->with(['criteria' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        return Inertia::render('MRA2/Guide', [
            'opdCategories' => $opdCategories,
            'ipdCategories' => $ipdCategories,
        ]);
    }

    /**
     * อัปเดตข้อมูลและตั้งค่าคะแนนของเกณฑ์แต่ละข้อ
     */
    public function updateCriteria(Request $request, Mra2Criteria $criteria)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:500',
            'audit_guide' => 'nullable|string',
            'max_score' => 'required|numeric|min:0|max:100',
            'is_required' => 'boolean',
            'is_bonus' => 'boolean',
            'is_deduction' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ]);

        $criteria->update($validated);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "บันทึกการตั้งค่าเกณฑ์ \"{$criteria->name}\" สำเร็จ",
                'criteria' => $criteria->fresh(),
            ]);
        }

        return redirect()->back()->with('success', 'บันทึกการตั้งค่าเกณฑ์สำเร็จ');
    }

    /**
     * เพิ่มเกณฑ์ใหม่ในหมวด
     */
    public function storeCriteria(Request $request, Mra2Category $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:500',
            'code' => 'nullable|string|max:100',
            'audit_guide' => 'nullable|string',
            'max_score' => 'required|numeric|min:0|max:100',
            'is_required' => 'boolean',
            'is_bonus' => 'boolean',
            'is_deduction' => 'boolean',
            'is_active' => 'boolean',
        ]);

        $code = !empty($validated['code']) 
            ? $validated['code'] 
            : strtolower($category->section_key . '_' . time());
        $maxSort = $category->criteria()->max('sort_order') ?? 0;

        $criterion = $category->criteria()->create([
            'code' => $code,
            'name' => $validated['name'],
            'audit_guide' => $validated['audit_guide'] ?? null,
            'data_type' => 'manual',
            'max_score' => $validated['max_score'] ?? 1,
            'is_required' => $validated['is_required'] ?? true,
            'is_bonus' => $validated['is_bonus'] ?? false,
            'is_deduction' => $validated['is_deduction'] ?? false,
            'is_active' => $validated['is_active'] ?? true,
            'sort_order' => $maxSort + 1,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "เพิ่มเกณฑ์ใหม่ในหมวด \"{$category->name}\" สำเร็จ",
                'criteria' => $criterion,
            ]);
        }

        return redirect()->back()->with('success', 'เพิ่มเกณฑ์ใหม่สำเร็จ');
    }

    /**
     * ปิดการใช้งานหรือลบเกณฑ์
     */
    public function destroyCriteria(Mra2Criteria $criteria)
    {
        // หากมีประวัติการตรวจในอดีต ให้สลับเป็นปิดใช้งาน (is_active = false)
        if ($criteria->auditDetails()->exists()) {
            $criteria->update(['is_active' => false]);
            return response()->json([
                'success' => true,
                'message' => 'ปิดการใช้งานเกณฑ์นี้แล้ว (มีประวัติการตรวจในระบบ)',
            ]);
        }

        $criteria->delete();
        return response()->json([
            'success' => true,
            'message' => 'ลบเกณฑ์เรียบร้อยแล้ว',
        ]);
    }

    /**
     * อัปเดตข้อมูลหมวด
     */
    public function updateCategory(Request $request, Mra2Category $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'hint' => 'nullable|string',
            'weight' => 'nullable|numeric|min:0|max:10',
            'is_active' => 'boolean',
        ]);

        $category->update($validated);

        return response()->json([
            'success' => true,
            'message' => "อัปเดตหมวด \"{$category->name}\" สำเร็จ",
            'category' => $category->fresh(),
        ]);
    }

    /**
     * คืนค่าเกณฑ์มาตรฐาน 2563 จากไฟล์ระบบ
     */
    public function resetCriteria(Request $request)
    {
        try {
            $seeder = new \Database\Seeders\Mra2CriteriaSeeder();
            $seeder->run();

            return response()->json([
                'success' => true,
                'message' => 'คืนค่าเกณฑ์มาตรฐานปี 2563 สำเร็จเรียบร้อยแล้ว',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'เกิดข้อผิดพลาดในการคืนค่าเกณฑ์: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * รายงานและส่งออกข้อมูล (พร้อมระบบถังขยะและกู้คืน)
     */
    public function reports(Request $request)
    {
        $trashView = $request->input('trash') === '1' || $request->input('status') === 'trashed';

        $query = $trashView 
            ? Mra2Audit::onlyTrashed()->with(['auditor', 'deleter'])->orderBy('deleted_at', 'desc')
            : Mra2Audit::with(['auditor'])->orderBy('created_at', 'desc');

        if ($request->filled('audit_type') && $request->audit_type !== 'all') {
            $query->where('audit_type', $request->audit_type);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('visit_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('visit_date', '<=', $request->date_to);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                  ->orWhere('vn', 'like', "%{$search}%")
                  ->orWhere('an', 'like', "%{$search}%")
                  ->orWhere('patient_name', 'like', "%{$search}%")
                  ->orWhere('doctor_name', 'like', "%{$search}%")
                  ->orWhere('department', 'like', "%{$search}%")
                  ->orWhere('ward_name', 'like', "%{$search}%");
            });
        }

        $audits = $query->limit(300)->get();

        $trashedCount = Mra2Audit::onlyTrashed()->count();
        $activeCount = Mra2Audit::count();

        return Inertia::render('MRA2/Reports', [
            'audits' => $audits,
            'trashed_count' => $trashedCount,
            'active_count' => $activeCount,
            'is_trash_view' => $trashView,
            'filters' => $request->only(['audit_type', 'date_from', 'date_to', 'search', 'trash', 'status']),
        ]);
    }

    /**
     * แก้ไขข้อมูลทั่วไปของแฟ้มเวชระเบียน (Quick Edit Header)
     */
    public function update(Request $request, int $id)
    {
        $audit = Mra2Audit::withTrashed()->findOrFail($id);

        $validated = $request->validate([
            'patient_name' => 'nullable|string|max:255',
            'doctor_name' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:255',
            'ward_name' => 'nullable|string|max:255',
            'visit_date' => 'nullable|date',
            'summary_notes' => 'nullable|string',
            'audit_target' => 'nullable|string|max:50',
            'status' => 'nullable|string|max:20',
        ]);

        $audit->update($validated);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึกการแก้ไขข้อมูลเวชระเบียนเรียบร้อยแล้ว',
                'audit' => $audit,
            ]);
        }

        return redirect()->back()->with('success', 'บันทึกการแก้ไขข้อมูลเวชระเบียนเรียบร้อยแล้ว');
    }

    /**
     * ลบการตรวจ (Soft Delete พร้อมบันทึกชื่อผู้ลบและเหตุผล)
     */
    public function destroy(Request $request, int $id)
    {
        $audit = Mra2Audit::withTrashed()->findOrFail($id);

        $user = Auth::user();
        $deleterName = $user ? $user->name : 'เจ้าหน้าที่';
        $reason = $request->input('reason');

        $audit->update([
            'deleted_by' => $user?->id,
            'deleted_by_name' => $deleterName,
            'delete_reason' => $reason,
        ]);

        $audit->delete();

        $patientMasked = PiiMask::name($audit->patient_name);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "ลบรายการตรวจของ {$patientMasked} สำเร็จ (ผู้ลบ: {$deleterName})",
            ]);
        }

        return redirect()->back()->with('success', "ลบรายการตรวจของ {$patientMasked} สำเร็จ (ผู้ลบ: {$deleterName})");
    }

    /**
     * กู้คืนรายการตรวจที่ถูกลบ (Restore)
     */
    public function restore(Request $request, int $id)
    {
        $audit = Mra2Audit::onlyTrashed()->findOrFail($id);

        $audit->restore();
        $audit->update([
            'deleted_by' => null,
            'deleted_by_name' => null,
            'delete_reason' => null,
        ]);

        $patientMasked = PiiMask::name($audit->patient_name);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "กู้คืนรายการตรวจของ {$patientMasked} สำเร็จเรียบร้อยแล้ว",
            ]);
        }

        return redirect()->back()->with('success', "กู้คืนรายการตรวจของ {$patientMasked} สำเร็จเรียบร้อยแล้ว");
    }

    /**
     * ลบรายการตรวจถาวร (Force Delete)
     */
    public function forceDelete(Request $request, int $id)
    {
        $audit = Mra2Audit::withTrashed()->findOrFail($id);
        $patientMasked = PiiMask::name($audit->patient_name);

        $audit->details()->delete();
        $audit->forceDelete();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "ลบรายการตรวจของ {$patientMasked} ออกจากระบบถาวรแล้ว",
            ]);
        }

        return redirect()->back()->with('success', "ลบรายการตรวจของ {$patientMasked} ออกจากระบบถาวรแล้ว");
    }
}
