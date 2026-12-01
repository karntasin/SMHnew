<?php

namespace App\Http\Controllers\Ipd;

use App\Http\Controllers\Controller;
use App\Models\IpdAdmissionNote;
use App\Models\IpdFormRevision;
use App\Services\Hosxp\IpdHosxpService;
use App\Services\Ipd\IpdRevisionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AdmissionNoteController extends Controller
{
    public function __construct(
        protected IpdHosxpService $hosxpService,
        protected IpdRevisionService $revisionService
    ) {}

    protected function checkRole(Request $request): void
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        if (!$user->hasAnyRole(['admin', 'boss', 'doctor', 'superUser']) && !$user->can('ipd.admission-note')) {
            abort(403, 'หน้านี้สงวนสิทธิ์เฉพาะบทบาท Admin, Boss และ Doctor เท่านั้น');
        }
    }

    /**
     * หน้ารายการประวัติแบบบันทึก Admission Notes
     */
    public function index(Request $request)
    {
        $this->checkRole($request);

        $search = trim((string) $request->input('search', ''));
        $tab = (string) $request->input('tab', 'overview');
        if (! in_array($tab, ['overview', 'pending', 'active', 'discharged', 'all'], true)) {
            $tab = 'overview';
        }

        $baseQuery = IpdAdmissionNote::with(['creator:id,name'])
            ->orderByDesc('id');

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('hn', 'like', "%{$search}%")
                  ->orWhere('an', 'like', "%{$search}%")
                  ->orWhere('patient_name', 'like', "%{$search}%")
                  ->orWhere('doctor_name', 'like', "%{$search}%");
            });
        }

        $allMatchingMeta = (clone $baseQuery)->get(['id', 'an', 'hn', 'admit_date']);
        $lookupItems = $allMatchingMeta->map(fn (IpdAdmissionNote $n) => [
            'key' => "adm-{$n->id}",
            'an' => $n->an,
            'hn' => $n->hn,
            'admit_date' => $n->admit_date,
        ])->values()->all();

        $statusMap = $this->hosxpService->resolveStatusesForItems($lookupItems);

        $activeNoteIds = [];
        $dischargedNoteIds = [];
        foreach ($allMatchingMeta as $meta) {
            $st = $statusMap["adm-{$meta->id}"] ?? null;
            if ($st && $st['is_discharged']) {
                $dischargedNoteIds[] = $meta->id;
            } else {
                $activeNoteIds[] = $meta->id;
            }
        }

        $hydrateNotes = function ($collection) use ($statusMap) {
            return $collection->map(function (IpdAdmissionNote $n) use ($statusMap) {
                $st = $statusMap["adm-{$n->id}"] ?? null;
                $n->setAttribute('resolved_an', $n->an ?: ($st['an'] ?? null));
                $n->setAttribute('is_discharged', $st ? $st['is_discharged'] : false);
                $n->setAttribute('hosxp_dchdate', $st['dchdate_thai'] ?? $st['dchdate'] ?? null);
                if (empty($n->ward) && ! empty($st['ward_name'])) {
                    $n->setAttribute('ward', $st['ward_name']);
                }

                return $n;
            });
        };

        $activeNotes = count($activeNoteIds) > 0
            ? $hydrateNotes((clone $baseQuery)->whereIn('id', $activeNoteIds)->get())->values()->all()
            : [];

        $dischargedNotes = (clone $baseQuery)
            ->whereIn('id', count($dischargedNoteIds) > 0 ? $dischargedNoteIds : [0])
            ->paginate(15, ['*'], 'discharged_page')
            ->withQueryString();
        $dischargedNotes->setCollection($hydrateNotes($dischargedNotes->getCollection()));

        $notes = (clone $baseQuery)
            ->paginate(15, ['*'], 'page')
            ->withQueryString();
        $notes->setCollection($hydrateNotes($notes->getCollection()));

        // ดึงรายชื่อผู้ป่วยที่กำลัง Admit ใน HOSxP แล้วแยกเคสที่ยังไม่มี Admission Note ออกมาชัดเจน
        $activeHosxp = $this->hosxpService->searchAdmissions($search, 200, 'ipd');
        $pendingPatients = $this->filterPendingAdmissions($activeHosxp);

        return Inertia::render('IPD/AdmissionNote/Index', [
            'pendingPatients' => $pendingPatients,
            'activeNotes' => $activeNotes,
            'dischargedNotes' => $dischargedNotes,
            'notes' => $notes,
            'counts' => [
                'pending' => count($pendingPatients),
                'active' => count($activeNoteIds),
                'discharged' => count($dischargedNoteIds),
                'all' => $allMatchingMeta->count(),
            ],
            'filters' => [
                'search' => $search,
                'tab' => $tab,
            ],
        ]);
    }

    /**
     * คัดกรองผู้ป่วยกำลัง Admit จาก HOSxP ที่ยังไม่มีการบันทึก Admission Note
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
            $existingNotes = IpdAdmissionNote::query()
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
                $existingNotes->map(fn (IpdAdmissionNote $n) => [
                    'key' => "chk-{$n->id}",
                    'an' => $n->an,
                    'hn' => $n->hn,
                    'admit_date' => $n->admit_date,
                ])->values()->all()
            );

            foreach ($existingNotes as $n) {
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
     * หน้าสร้างแบบบันทึก Admission Note ใหม่
     */
    public function create(Request $request)
    {
        $this->checkRole($request);

        $initialData = null;
        if ($request->filled('an')) {
            $initialData = $this->hosxpService->getAdmissionNotePrefill($request->input('an'));
        } elseif ($request->filled('vn')) {
            $initialData = $this->hosxpService->getAdmissionNotePrefill($request->input('vn'));
        } elseif ($request->filled('hn')) {
            $initialData = $this->hosxpService->getAdmissionNotePrefill($request->input('hn'));
        }

        // ดึงรายชื่อผู้ป่วยที่มาวันนี้เป็นตัวเลือกด่วน
        $recentAdmissions = $this->hosxpService->searchAdmissions('', 30, 'today');

        // ดึงรายชื่อแพทย์ที่มีเลข ว. จาก HOSxP
        $doctors = $this->hosxpService->getDoctorsWithLicense();

        return Inertia::render('IPD/AdmissionNote/Form', [
            'initialData' => $initialData,
            'recentAdmissions' => $recentAdmissions,
            'doctors' => $doctors,
            'note' => null,
            'isEdit' => false,
        ]);
    }

    /**
     * หน้าแก้ไขแบบบันทึกเดิม
     */
    public function edit(Request $request, IpdAdmissionNote $admission_note)
    {
        $this->checkRole($request);

        // ดึงรายชื่อแพทย์ที่มีเลข ว. จาก HOSxP
        $doctors = $this->hosxpService->getDoctorsWithLicense();

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_ADMISSION_NOTE, $admission_note);
        $revisions = IpdFormRevision::with('editor:id,name')
            ->where('form_type', IpdRevisionService::TYPE_ADMISSION_NOTE)
            ->where('form_id', $admission_note->id)
            ->orderByDesc('version_number')
            ->get();

        return Inertia::render('IPD/AdmissionNote/Form', [
            'initialData' => $admission_note->form_data,
            'note' => $admission_note,
            'doctors' => $doctors,
            'revisions' => $revisions,
            'isEdit' => true,
            'recentAdmissions' => [],
        ]);
    }

    /**
     * บันทึกข้อมูล Admission Note
     */
    public function store(Request $request)
    {
        $this->checkRole($request);

        $validated = $request->validate([
            'hn' => 'required|string',
            'an' => 'nullable|string',
            'vn' => 'nullable|string',
            'patient_name' => 'required|string',
            'age' => 'nullable|string',
            'gender' => 'nullable|string',
            'ward' => 'nullable|string',
            'pttype' => 'nullable|string',
            'admit_date' => 'nullable|string',
            'admit_time' => 'nullable|string',
            'hospital_name' => 'nullable|string',
            'form_data' => 'required|array',
            'lesion_image' => 'nullable|string',
            'lesion_na' => 'boolean',
            'doctor_name' => 'nullable|string',
            'doctor_license' => 'nullable|string',
            'status' => 'nullable|string',
        ]);

        $note = IpdAdmissionNote::create([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'lesion_image' => $validated['lesion_image'] ?? null,
            'lesion_na' => $validated['lesion_na'] ?? true,
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'status' => $validated['status'] ?? 'completed',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_ADMISSION_NOTE,
            $note,
            $validated['form_data'],
            null,
            $request->user()->id,
            'created'
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'บันทึกแบบบันทึกสำเร็จ',
                'id' => $note->id,
                'note' => $note->fresh(['creator:id,name']),
            ]);
        }

        return redirect()->route('ipd.admission-notes.index')
            ->with('success', 'บันทึกแบบบันทึกการรับผู้ป่วยเรียบร้อยแล้ว');
    }

    /**
     * อัปเดตข้อมูล Admission Note
     */
    public function update(Request $request, IpdAdmissionNote $admission_note)
    {
        $this->checkRole($request);

        $validated = $request->validate([
            'hn' => 'required|string',
            'an' => 'nullable|string',
            'vn' => 'nullable|string',
            'patient_name' => 'required|string',
            'age' => 'nullable|string',
            'gender' => 'nullable|string',
            'ward' => 'nullable|string',
            'pttype' => 'nullable|string',
            'admit_date' => 'nullable|string',
            'admit_time' => 'nullable|string',
            'hospital_name' => 'nullable|string',
            'form_data' => 'required|array',
            'lesion_image' => 'nullable|string',
            'lesion_na' => 'boolean',
            'doctor_name' => 'nullable|string',
            'doctor_license' => 'nullable|string',
            'status' => 'nullable|string',
        ]);

        $previousFormData = is_array($admission_note->form_data) ? $admission_note->form_data : [];

        $admission_note->update([
            'hn' => $validated['hn'],
            'an' => $validated['an'] ?? null,
            'vn' => $validated['vn'] ?? null,
            'patient_name' => $validated['patient_name'],
            'age' => $validated['age'] ?? null,
            'gender' => $validated['gender'] ?? null,
            'ward' => $validated['ward'] ?? null,
            'pttype' => $validated['pttype'] ?? null,
            'admit_date' => $validated['admit_date'] ?? null,
            'admit_time' => $validated['admit_time'] ?? null,
            'hospital_name' => $validated['hospital_name'] ?? 'โรงพยาบาลค่ายสุรสิงหนาท',
            'form_data' => $validated['form_data'],
            'lesion_image' => $validated['lesion_image'] ?? null,
            'lesion_na' => $validated['lesion_na'] ?? true,
            'doctor_name' => $validated['doctor_name'] ?? null,
            'doctor_license' => $validated['doctor_license'] ?? null,
            'status' => $validated['status'] ?? $admission_note->status,
            'updated_by' => $request->user()->id,
        ]);

        $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_ADMISSION_NOTE, $admission_note);
        $revision = $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_ADMISSION_NOTE,
            $admission_note,
            $validated['form_data'],
            $previousFormData,
            $request->user()->id,
            'updated',
            $request->input('change_summary')
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'อัปเดตแบบบันทึกสำเร็จ',
                'id' => $admission_note->id,
                'note' => $admission_note->fresh(['creator:id,name']),
                'revision' => $revision->load('editor:id,name'),
            ]);
        }

        return redirect()->route('ipd.admission-notes.index')
            ->with('success', 'อัปเดตแบบบันทึกเรียบร้อยแล้ว');
    }

    /**
     * ลบแบบบันทึก
     */
    public function destroy(Request $request, IpdAdmissionNote $admission_note)
    {
        $this->checkRole($request);

        $admission_note->delete();

        return redirect()->route('ipd.admission-notes.index')
            ->with('success', 'ลบแบบบันทึกเรียบร้อยแล้ว');
    }

    /**
     * หน้าแสดงผลสำหรับสั่งพิมพ์แยกเดี่ยว (Dedicated Print View)
     */
    public function print(Request $request, IpdAdmissionNote $admission_note)
    {
        $this->checkRole($request);

        return Inertia::render('IPD/AdmissionNote/PrintView', [
            'formData' => $admission_note->form_data,
            'note' => $admission_note,
        ]);
    }

    /**
     * API: ค้นหารายการผู้ป่วยจาก HOSxP (รองรับทั้งผู้ป่วยมาตรวจวันนี้ และผู้ป่วยใน)
     */
    public function apiSearchPatients(Request $request)
    {
        $this->checkRole($request);

        $query = $request->input('q', '');
        $filter = $request->input('filter', 'all');
        $date = $request->input('date');
        $results = $this->hosxpService->searchAdmissions($query, 35, $filter, $date);

        return response()->json([
            'results' => $results,
        ]);
    }

    /**
     * API: ดึงประวัติการมารับบริการ (Visits) ย้อนหลังของผู้ป่วยตาม HN
     */
    public function apiGetPatientVisits(Request $request, string $hn)
    {
        $this->checkRole($request);

        $visits = $this->hosxpService->getPatientVisitHistory($hn, 25);

        return response()->json([
            'success' => true,
            'visits' => $visits,
        ]);
    }

    /**
     * API: ดึงข้อมูลเติมฟอร์มอัตโนมัติจาก HOSxP โดยใช้ AN, VN หรือ HN
     */
    public function apiGetPrefill(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $data = $this->hosxpService->getAdmissionNotePrefill($identifier);

        if (!$data) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูลการตรวจหรือการ Admit ในฐานข้อมูล HOSxP',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * API: ค้นหารายชื่อแพทย์ที่มีเลข ว. จาก HOSxP
     */
    public function apiGetDoctors(Request $request)
    {
        $this->checkRole($request);

        $search = $request->input('q', '');
        $doctors = $this->hosxpService->getDoctorsWithLicense($search);

        return response()->json([
            'success' => true,
            'doctors' => $doctors,
        ]);
    }
}
