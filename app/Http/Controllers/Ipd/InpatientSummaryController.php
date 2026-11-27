<?php

namespace App\Http\Controllers\Ipd;

use App\Http\Controllers\Controller;
use App\Models\IpdFormRevision;
use App\Models\IpdInpatientSummary;
use App\Services\Hosxp\IpdHosxpService;
use App\Services\Ipd\IpdRevisionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InpatientSummaryController extends Controller
{
    public function __construct(
        protected IpdHosxpService $hosxpService,
        protected IpdRevisionService $revisionService
    ) {}

    protected function checkRole(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->hasAnyRole(['admin', 'boss', 'doctor', 'superUser']) && ! $user->can('ipd.inpatient-summary')) {
            abort(403, 'หน้านี้สงวนสิทธิ์เฉพาะบทบาท Admin, Boss และ Doctor เท่านั้น');
        }
    }

    /**
     * หน้ารายการประวัติแบบบันทึก Admit Summary (แบบ รง. 501)
     */
    public function index(Request $request)
    {
        $this->checkRole($request);

        $search = trim((string) $request->input('search', ''));
        $tab = (string) $request->input('tab', 'overview');
        if (! in_array($tab, ['overview', 'pending', 'active', 'discharged', 'all'], true)) {
            $tab = 'overview';
        }

        $baseQuery = IpdInpatientSummary::with(['creator:id,name'])
            ->orderByDesc('id');

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                  ->orWhere('an', 'like', "%{$search}%")
                  ->orWhere('patient_name', 'like', "%{$search}%")
                  ->orWhere('doctor_name', 'like', "%{$search}%")
                  ->orWhere('ward', 'like', "%{$search}%");
            });
        }

        $allMatchingMeta = (clone $baseQuery)->get(['id', 'an', 'hn', 'admit_date']);
        $lookupItems = $allMatchingMeta->map(fn (IpdInpatientSummary $n) => [
            'key' => "sum-{$n->id}",
            'an' => $n->an,
            'hn' => $n->hn,
            'admit_date' => $n->admit_date,
        ])->values()->all();

        $statusMap = $this->hosxpService->resolveStatusesForItems($lookupItems);

        $activeSummaryIds = [];
        $dischargedSummaryIds = [];
        foreach ($allMatchingMeta as $meta) {
            $st = $statusMap["sum-{$meta->id}"] ?? null;
            if ($st && $st['is_discharged']) {
                $dischargedSummaryIds[] = $meta->id;
            } else {
                $activeSummaryIds[] = $meta->id;
            }
        }

        $hydrateSummaries = function ($collection) use ($statusMap) {
            return $collection->map(function (IpdInpatientSummary $n) use ($statusMap) {
                $st = $statusMap["sum-{$n->id}"] ?? null;
                $n->setAttribute('resolved_an', $n->an ?: ($st['an'] ?? null));
                $n->setAttribute('is_discharged', $st ? $st['is_discharged'] : false);
                $n->setAttribute('hosxp_dchdate', $st['dchdate_thai'] ?? $st['dchdate'] ?? null);
                if (empty($n->ward) && ! empty($st['ward_name'])) {
                    $n->setAttribute('ward', $st['ward_name']);
                }

                return $n;
            });
        };

        $activeSummaries = count($activeSummaryIds) > 0
            ? $hydrateSummaries((clone $baseQuery)->whereIn('id', $activeSummaryIds)->get())->values()->all()
            : [];

        $dischargedSummaries = (clone $baseQuery)
            ->whereIn('id', count($dischargedSummaryIds) > 0 ? $dischargedSummaryIds : [0])
            ->paginate(15, ['*'], 'discharged_page')
            ->withQueryString();
        $dischargedSummaries->setCollection($hydrateSummaries($dischargedSummaries->getCollection()));

        $summaries = (clone $baseQuery)
            ->paginate(15, ['*'], 'page')
            ->withQueryString();
        $summaries->setCollection($hydrateSummaries($summaries->getCollection()));

        // ดึงรายชื่อผู้ป่วยที่กำลัง Admit ใน HOSxP แล้วแยกเคสที่ยังไม่มี Admit Summary ออกมาชัดเจน
        $activeHosxp = $this->hosxpService->searchAdmissions($search, 200, 'ipd');
        $pendingPatients = $this->filterPendingAdmissions($activeHosxp);

        return Inertia::render('IPD/InpatientSummary/Index', [
            'pendingPatients' => $pendingPatients,
            'activeSummaries' => $activeSummaries,
            'dischargedSummaries' => $dischargedSummaries,
            'summaries' => $summaries,
            'counts' => [
                'pending' => count($pendingPatients),
                'active' => count($activeSummaryIds),
                'discharged' => count($dischargedSummaryIds),
                'all' => $allMatchingMeta->count(),
            ],
            'filters' => [
                'search' => $search,
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * คัดกรองผู้ป่วยกำลัง Admit จาก HOSxP ที่ยังไม่มีการบันทึก Admit Summary (รง. 501)
     *
     * @param  array<int, array<string, mixed>>  $activeHosxp
     * @return array<int, array<string, mixed>>
     */
    protected function filterPendingAdmissions(array $activeHosxp): array
    {
        if (count($activeHosxp) === 0) {
            return [];
        }

        $activeAns = collect($activeHosxp)
            ->pluck('an')
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $activeHns = [];
        foreach ($activeHosxp as $row) {
            $rawHn = trim((string) ($row['hn'] ?? ''));
            if ($rawHn === '') {
                continue;
            }
            $activeHns[] = $rawHn;
            $norm = $this->hosxpService->normalizeHn($rawHn);
            if ($norm !== '') {
                $activeHns[] = $norm;
            }
            if (ctype_digit($rawHn)) {
                $activeHns[] = str_pad($rawHn, 9, '0', STR_PAD_LEFT);
            }
        }
        $activeHns = array_values(array_unique($activeHns));

        $recordedAnSet = [];
        $recordedHnDateSet = [];

        if (count($activeAns) > 0 || count($activeHns) > 0) {
            $existing = IpdInpatientSummary::query()
                ->where(function ($q) use ($activeAns, $activeHns) {
                    if (count($activeAns) > 0) {
                        $q->whereIn('an', $activeAns);
                    }
                    if (count($activeHns) > 0) {
                        $method = count($activeAns) > 0 ? 'orWhereIn' : 'whereIn';
                        $q->{$method}('hn', $activeHns);
                    }
                })
                ->get(['id', 'an', 'hn', 'admit_date']);

            $existingStatusMap = $this->hosxpService->resolveStatusesForItems(
                $existing->map(fn (IpdInpatientSummary $n) => [
                    'key' => "chk-{$n->id}",
                    'an' => $n->an,
                    'hn' => $n->hn,
                    'admit_date' => $n->admit_date,
                ])->values()->all()
            );

            foreach ($existing as $n) {
                $st = $existingStatusMap["chk-{$n->id}"] ?? null;
                $resolvedAn = trim((string) ($n->an ?: ($st['an'] ?? '')));
                if ($resolvedAn !== '') {
                    $recordedAnSet[$resolvedAn] = true;
                }

                $normHn = $this->hosxpService->normalizeHn($n->hn);
                $isoDate = $this->hosxpService->normalizeDateToIso($n->admit_date);
                if ($normHn !== '' && $isoDate !== null) {
                    $recordedHnDateSet["{$normHn}|{$isoDate}"] = true;
                }
            }
        }

        return array_values(array_filter($activeHosxp, function (array $row) use ($recordedAnSet, $recordedHnDateSet) {
            $an = trim((string) ($row['an'] ?? ''));
            if ($an !== '' && isset($recordedAnSet[$an])) {
                return false;
            }

            $normHn = $this->hosxpService->normalizeHn($row['hn'] ?? '');
            $isoDate = $this->hosxpService->normalizeDateToIso($row['admit_date_raw'] ?? $row['admit_date'] ?? null);
            if ($normHn !== '' && $isoDate !== null && isset($recordedHnDateSet["{$normHn}|{$isoDate}"])) {
                return false;
            }

            return true;
        }));
    }

    /**
     * หน้าสร้างแบบบันทึก Admit Summary (รง. 501) ใหม่
     */
    public function create(Request $request)
    {
        $this->checkRole($request);

        $initialData = null;
        if ($request->filled('an')) {
            $initialData = $this->hosxpService->getInpatientSummaryPrefill((string) $request->input('an'));
        } elseif ($request->filled('vn')) {
            $initialData = $this->hosxpService->getInpatientSummaryPrefill((string) $request->input('vn'));
        } elseif ($request->filled('hn')) {
            $initialData = $this->hosxpService->getInpatientSummaryPrefill((string) $request->input('hn'));
        }

        $recentAdmissions = $this->hosxpService->searchAdmissions('', 30, 'today');
        $doctors = $this->hosxpService->getDoctorsWithLicense();

        return Inertia::render('IPD/InpatientSummary/Form', [
            'initialData' => $initialData,
            'recentAdmissions' => $recentAdmissions,
            'doctors' => $doctors,
            'summary' => null,
            'isEdit' => false,
        ]);
    }

    /**
     * หน้าแก้ไขแบบบันทึก Admit Summary (รง. 501)
     */
    public function edit(Request $request, IpdInpatientSummary $inpatient_summary)
    {
        $this->checkRole($request);

        $doctors = $this->hosxpService->getDoctorsWithLicense();

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_INPATIENT_SUMMARY, $inpatient_summary);
        $revisions = IpdFormRevision::with('editor:id,name')
            ->where('form_type', IpdRevisionService::TYPE_INPATIENT_SUMMARY)
            ->where('form_id', $inpatient_summary->id)
            ->orderByDesc('version_number')
            ->get();

        return Inertia::render('IPD/InpatientSummary/Form', [
            'initialData' => $inpatient_summary->form_data,
            'summary' => $inpatient_summary,
            'doctors' => $doctors,
            'revisions' => $revisions,
            'isEdit' => true,
            'recentAdmissions' => [],
        ]);
    }

    /**
     * บันทึกข้อมูล Admit Summary (รง. 501) ใหม่
     */
    public function store(Request $request)
    {
        $this->checkRole($request);

        $validated = $this->validatePayload($request);

        $record = IpdInpatientSummary::create([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'department' => $validated['department'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'dc_date' => $validated['dc_date'] ?? null,
            'dc_time' => $validated['dc_time'] ?? null,
            'length_of_stay' => isset($validated['length_of_stay']) ? (int) $validated['length_of_stay'] : null,
            'dc_status' => $validated['dc_status'] ?? null,
            'dc_type' => $validated['dc_type'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'approved_by' => $validated['approved_by'] ?? null,
            'coder_name' => $validated['coder_name'] ?? null,
            'status' => $validated['status'] ?? 'completed',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_INPATIENT_SUMMARY,
            $record,
            $validated['form_data'],
            null,
            $request->user()->id,
            'created'
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึก Admit Summary สำเร็จ',
                'id' => $record->id,
                'summary' => $record->fresh(['creator:id,name']),
            ]);
        }

        return redirect()->route('ipd.inpatient-summaries.index')
            ->with('success', 'บันทึก Admit Summary เรียบร้อยแล้ว');
    }

    /**
     * อัปเดตข้อมูล Admit Summary (รง. 501)
     */
    public function update(Request $request, IpdInpatientSummary $inpatient_summary)
    {
        $this->checkRole($request);

        $validated = $this->validatePayload($request);

        $previousFormData = is_array($inpatient_summary->form_data) ? $inpatient_summary->form_data : [];

        $inpatient_summary->update([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'department' => $validated['department'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'dc_date' => $validated['dc_date'] ?? null,
            'dc_time' => $validated['dc_time'] ?? null,
            'length_of_stay' => isset($validated['length_of_stay']) ? (int) $validated['length_of_stay'] : null,
            'dc_status' => $validated['dc_status'] ?? null,
            'dc_type' => $validated['dc_type'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'approved_by' => $validated['approved_by'] ?? null,
            'coder_name' => $validated['coder_name'] ?? null,
            'status' => $validated['status'] ?? $inpatient_summary->status,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_INPATIENT_SUMMARY, $inpatient_summary);
        $revision = $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_INPATIENT_SUMMARY,
            $inpatient_summary,
            $validated['form_data'],
            $previousFormData,
            $request->user()->id,
            'updated',
            $request->input('change_summary')
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'อัปเดต Admit Summary สำเร็จ',
                'id' => $inpatient_summary->id,
                'summary' => $inpatient_summary->fresh(['creator:id,name']),
                'revision' => $revision->load('editor:id,name'),
            ]);
        }

        return redirect()->route('ipd.inpatient-summaries.index')
            ->with('success', 'อัปเดต Admit Summary เรียบร้อยแล้ว');
    }

    /**
     * ลบแบบบันทึก Admit Summary
     */
    public function destroy(Request $request, IpdInpatientSummary $inpatient_summary)
    {
        $this->checkRole($request);

        $inpatient_summary->delete();

        return redirect()->route('ipd.inpatient-summaries.index')
            ->with('success', 'ลบ Admit Summary เรียบร้อยแล้ว');
    }

    /**
     * หน้าแสดงผลสำหรับสั่งพิมพ์แยกเดี่ยว (Dedicated Print View)
     */
    public function print(Request $request, IpdInpatientSummary $inpatient_summary)
    {
        $this->checkRole($request);

        return Inertia::render('IPD/InpatientSummary/PrintView', [
            'formData' => $inpatient_summary->form_data,
            'summary' => $inpatient_summary,
        ]);
    }

    /**
     * API: ดึงข้อมูลสรุป Inpatient Summary อัตโนมัติจาก HOSxP โดยใช้ AN, VN หรือ HN
     */
    public function apiGetPrefill(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $data = $this->hosxpService->getInpatientSummaryPrefill($identifier);

        if (! $data) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูลการรักษาในฐานข้อมูล HOSxP',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'hn' => 'required|string',
            'an' => 'nullable|string',
            'vn' => 'nullable|string',
            'patient_name' => 'required|string',
            'age' => 'nullable|string',
            'gender' => 'nullable|string',
            'ward' => 'nullable|string',
            'department' => 'nullable|string',
            'pttype' => 'nullable|string',
            'admit_date' => 'nullable|string',
            'admit_time' => 'nullable|string',
            'dc_date' => 'nullable|string',
            'dc_time' => 'nullable|string',
            'length_of_stay' => 'nullable|integer',
            'dc_status' => 'nullable|string',
            'dc_type' => 'nullable|string',
            'hospital_name' => 'nullable|string',
            'form_data' => 'required|array',
            'doctor_name' => 'nullable|string',
            'doctor_license' => 'nullable|string',
            'approved_by' => 'nullable|string',
            'coder_name' => 'nullable|string',
            'status' => 'nullable|string',
        ]);
    }
}
