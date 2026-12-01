<?php

namespace App\Http\Controllers\Ipd;

use App\Http\Controllers\Controller;
use App\Models\IpdAdmissionNote;
use App\Models\IpdChartAnnotation;
use App\Models\IpdDischargeSummary;
use App\Models\IpdFormRevision;
use App\Models\IpdInpatientSummary;
use App\Services\Hosxp\IpdHosxpService;
use App\Services\Ipd\IpdHandwritingOcrService;
use App\Services\Ipd\IpdRevisionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IpdChartController extends Controller
{
    public function __construct(
        protected IpdHosxpService $hosxpService,
        protected IpdRevisionService $revisionService,
        protected IpdHandwritingOcrService $handwritingOcrService
    ) {}

    protected function checkRole(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->hasAnyRole(['admin', 'boss', 'doctor', 'superUser']) && ! $user->can('ipd.chart') && ! $user->can('ipd.index')) {
            abort(403, 'หน้านี้สงวนสิทธิ์เฉพาะบทบาท Admin, Boss และ Doctor เท่านั้น');
        }
    }

    /**
     * หน้ารายการแฟ้มประวัติผู้ป่วยใน (IPD Charts Directory)
     */
    public function index(Request $request)
    {
        $this->checkRole($request);

        $search = trim((string) $request->input('search', ''));

        $admQuery = IpdAdmissionNote::with('creator:id,name')->orderByDesc('updated_at');
        $sumQuery = IpdInpatientSummary::with('creator:id,name')->orderByDesc('updated_at');
        $dcQuery = IpdDischargeSummary::with('creator:id,name')->orderByDesc('updated_at');

        if ($search !== '') {
            foreach ([$admQuery, $sumQuery, $dcQuery] as $q) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('hn', 'like', "%{$search}%")
                        ->orWhere('an', 'like', "%{$search}%")
                        ->orWhere('patient_name', 'like', "%{$search}%")
                        ->orWhere('ward', 'like', "%{$search}%");
                });
            }
        }

        $admissions = $admQuery->limit(150)->get();
        $inpatientSums = $sumQuery->limit(150)->get();
        $discharges = $dcQuery->limit(150)->get();

        $charts = [];
        foreach ($admissions as $note) {
            $key = $note->an ?: ('hn-'.$note->hn);
            if (! isset($charts[$key])) {
                $charts[$key] = [
                    'key' => $note->an ?: $note->hn,
                    'an' => $note->an,
                    'hn' => $note->hn,
                    'patient_name' => $note->patient_name,
                    'age' => $note->age,
                    'gender' => $note->gender,
                    'affiliation' => null,
                    'ward' => $note->ward,
                    'admit_date' => $note->admit_date,
                    'dc_date' => null,
                    'admission_notes_count' => 0,
                    'inpatient_summaries_count' => 0,
                    'discharge_summaries_count' => 0,
                    'latest_updated_at' => $note->updated_at?->toIso8601String(),
                ];
            }
            $charts[$key]['admission_notes_count']++;
        }

        foreach ($inpatientSums as $sum) {
            $key = $sum->an ?: ('hn-'.$sum->hn);
            if (! isset($charts[$key])) {
                $charts[$key] = [
                    'key' => $sum->an ?: $sum->hn,
                    'an' => $sum->an,
                    'hn' => $sum->hn,
                    'patient_name' => $sum->patient_name,
                    'age' => $sum->age,
                    'gender' => $sum->gender,
                    'affiliation' => null,
                    'ward' => $sum->ward,
                    'admit_date' => $sum->admit_date,
                    'dc_date' => $sum->dc_date,
                    'admission_notes_count' => 0,
                    'inpatient_summaries_count' => 0,
                    'discharge_summaries_count' => 0,
                    'latest_updated_at' => $sum->updated_at?->toIso8601String(),
                ];
            } else {
                $charts[$key]['ward'] = $charts[$key]['ward'] ?: $sum->ward;
                $charts[$key]['dc_date'] = $charts[$key]['dc_date'] ?: $sum->dc_date;
                if ($sum->updated_at && $sum->updated_at->toIso8601String() > ($charts[$key]['latest_updated_at'] ?? '')) {
                    $charts[$key]['latest_updated_at'] = $sum->updated_at->toIso8601String();
                }
            }
            $charts[$key]['inpatient_summaries_count']++;
        }

        foreach ($discharges as $dc) {
            $key = $dc->an ?: ('hn-'.$dc->hn);
            if (! isset($charts[$key])) {
                $charts[$key] = [
                    'key' => $dc->an ?: $dc->hn,
                    'an' => $dc->an,
                    'hn' => $dc->hn,
                    'patient_name' => $dc->patient_name,
                    'age' => $dc->age,
                    'gender' => $dc->gender,
                    'affiliation' => $dc->affiliation,
                    'ward' => $dc->ward,
                    'admit_date' => $dc->admit_date,
                    'dc_date' => $dc->dc_date,
                    'admission_notes_count' => 0,
                    'discharge_summaries_count' => 0,
                    'latest_updated_at' => $dc->updated_at?->toIso8601String(),
                ];
            } else {
                $charts[$key]['affiliation'] = $charts[$key]['affiliation'] ?: $dc->affiliation;
                $charts[$key]['dc_date'] = $charts[$key]['dc_date'] ?: $dc->dc_date;
                if ($dc->updated_at && $dc->updated_at->toIso8601String() > ($charts[$key]['latest_updated_at'] ?? '')) {
                    $charts[$key]['latest_updated_at'] = $dc->updated_at->toIso8601String();
                }
            }
            $charts[$key]['discharge_summaries_count']++;
        }

        $lookupItems = [];
        foreach ($charts as $chartKey => $chart) {
            $lookupItems[] = [
                'key' => $chart['key'],
                'an' => $chart['an'],
                'hn' => $chart['hn'],
                'admit_date' => $chart['admit_date'],
            ];
        }
        $hosxpStatusMap = $this->hosxpService->resolveStatusesForItems($lookupItems);

        $chartList = collect(array_values($charts))
            ->sortByDesc('latest_updated_at')
            ->values()
            ->map(function (array $chart) use ($hosxpStatusMap) {
                $revCount = IpdFormRevision::where(function ($q) use ($chart) {
                    if (! empty($chart['an'])) {
                        $q->where('an', $chart['an']);
                    } else {
                        $q->where('hn', $chart['hn']);
                    }
                })->count();
                $chart['revisions_count'] = $revCount;

                $hosxpSt = $hosxpStatusMap[$chart['key']] ?? null;
                $hasLocalDcDate = ! empty($chart['dc_date']);
                $chart['is_discharged'] = $hosxpSt ? $hosxpSt['is_discharged'] : $hasLocalDcDate;
                $chart['hosxp_dchdate'] = $hosxpSt['dchdate'] ?? null;
                if (empty($chart['an']) && ! empty($hosxpSt['an'])) {
                    $chart['an'] = $hosxpSt['an'];
                }
                if ($hosxpSt && ! empty($hosxpSt['ward_name'])) {
                    $chart['ward'] = $hosxpSt['ward_name'];
                }

                return $chart;
            });

        $activeAdmissions = $this->hosxpService->searchAdmissions($search, 25, 'ipd');
        $recentDischarges = $this->hosxpService->searchAdmissions($search, 25, 'discharged');

        return Inertia::render('IPD/Chart/Index', [
            'charts' => $chartList,
            'activeAdmissions' => $activeAdmissions,
            'recentDischarges' => $recentDischarges,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * แสดงแฟ้มประวัติผู้ป่วยในแบบพลิกหน้ากระดาษ (IPD Chart Binder)
     */
    public function show(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $identifier = trim($identifier);

        // ระบุ HN ของผู้ป่วยให้ชัดเจน เพื่อดึงฟอร์มทั้งหมดของผู้ป่วยคนนี้ (ทั้งที่ผูก AN และ HN)
        $resolvedHn = IpdAdmissionNote::where('an', $identifier)->orWhere('hn', $identifier)->value('hn')
            ?: IpdInpatientSummary::where('an', $identifier)->orWhere('hn', $identifier)->value('hn')
            ?: IpdDischargeSummary::where('an', $identifier)->orWhere('hn', $identifier)->value('hn');

        $hosxpInfo = null;
        if (! $resolvedHn) {
            $hosxpInfo = $this->hosxpService->getInpatientSummaryPrefill($identifier)
                ?: ($this->hosxpService->getDischargeSummaryPrefill($identifier)
                    ?: $this->hosxpService->getAdmissionNotePrefill($identifier));
            $resolvedHn = $hosxpInfo['hn'] ?? null;
        }

        $patientScope = function ($q) use ($identifier, $resolvedHn) {
            $q->where('an', $identifier)->orWhere('hn', $identifier);
            if (! empty($resolvedHn) && $resolvedHn !== $identifier) {
                $q->orWhere('hn', $resolvedHn);
            }
        };

        $admissionNotes = IpdAdmissionNote::with(['creator:id,name', 'updater:id,name'])
            ->where($patientScope)
            ->orderBy('id')
            ->get();

        $inpatientSummaries = IpdInpatientSummary::with(['creator:id,name', 'updater:id,name'])
            ->where($patientScope)
            ->orderBy('id')
            ->get();

        $dischargeSummaries = IpdDischargeSummary::with(['creator:id,name', 'updater:id,name'])
            ->where($patientScope)
            ->orderBy('id')
            ->get();

        foreach ($admissionNotes as $note) {
            $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_ADMISSION_NOTE, $note);
        }
        foreach ($inpatientSummaries as $sum) {
            $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_INPATIENT_SUMMARY, $sum);
        }
        foreach ($dischargeSummaries as $dc) {
            $this->revisionService->ensureBaselineIfMissing(IpdRevisionService::TYPE_DISCHARGE_SUMMARY, $dc);
        }

        $firstAdm = $admissionNotes->first();
        $firstSum = $inpatientSummaries->first();
        $firstDc = $dischargeSummaries->first();

        $an = $firstAdm?->an ?: ($firstSum?->an ?: ($firstDc?->an ?: (ctype_digit($identifier) && strlen($identifier) >= 9 ? $identifier : null)));
        $hn = $firstAdm?->hn ?: ($firstSum?->hn ?: ($firstDc?->hn ?: $identifier));

        $revisions = $this->revisionService->listForPatient($an, (string) $hn);

        // Load stylus ink strokes and OCR typed text blocks keyed by sheet_key
        $annotationsQuery = IpdChartAnnotation::query();
        if (! empty($an)) {
            $annotationsQuery->where(function ($q) use ($an, $hn) {
                $q->where('an', $an);
                if (! empty($hn)) {
                    $q->orWhere(function ($sub) use ($hn) {
                        $sub->whereNull('an')->where('hn', $hn);
                    });
                }
            });
        } else {
            $annotationsQuery->where('hn', $hn);
        }
        $annotationRows = $annotationsQuery->get();

        $annotations = $annotationRows
            ->mapWithKeys(fn (IpdChartAnnotation $ann) => [$ann->sheet_key => $ann->strokes_json ?? []])
            ->toArray();

        $textBlocks = $annotationRows
            ->mapWithKeys(fn (IpdChartAnnotation $ann) => [$ann->sheet_key => $ann->text_blocks_json ?? []])
            ->toArray();

        if (! $hosxpInfo && ! $firstAdm && ! $firstSum && ! $firstDc) {
            $hosxpInfo = $this->hosxpService->getInpatientSummaryPrefill($identifier)
                ?: ($this->hosxpService->getDischargeSummaryPrefill($identifier)
                    ?: $this->hosxpService->getAdmissionNotePrefill($identifier));
        }

        $patient = [
            'hn' => $firstAdm?->hn ?: ($firstSum?->hn ?: ($firstDc?->hn ?: ($hosxpInfo['hn'] ?? $identifier))),
            'an' => $firstAdm?->an ?: ($firstSum?->an ?: ($firstDc?->an ?: ($hosxpInfo['an'] ?? ''))),
            'patient_name' => $firstAdm?->patient_name ?: ($firstSum?->patient_name ?: ($firstDc?->patient_name ?: ($hosxpInfo['patient_name'] ?? 'ผู้ป่วยไม่ระบุชื่อ'))),
            'age' => $firstAdm?->age ?: ($firstSum?->age ?: ($firstDc?->age ?: ($hosxpInfo['age'] ?? ''))),
            'gender' => $firstAdm?->gender ?: ($firstSum?->gender ?: ($firstDc?->gender ?: ($hosxpInfo['gender'] ?? ''))),
            'affiliation' => $firstDc?->affiliation ?: ($hosxpInfo['affiliation'] ?? ''),
            'ward' => $firstDc?->ward ?: ($firstSum?->ward ?: ($firstAdm?->ward ?: ($hosxpInfo['ward'] ?? ''))),
            'pttype' => $firstDc?->pttype ?: ($firstSum?->pttype ?: ($firstAdm?->pttype ?: ($hosxpInfo['pttype'] ?? ''))),
            'admit_date' => $firstAdm?->admit_date ?: ($firstSum?->admit_date ?: ($firstDc?->admit_date ?: ($hosxpInfo['admit_date'] ?? ''))),
            'dc_date' => $firstDc?->dc_date ?: ($firstSum?->dc_date ?: ($hosxpInfo['dc_date'] ?? '')),
        ];

        $doctors = $this->hosxpService->getDoctorsWithLicense();

        return Inertia::render('IPD/Chart/Show', [
            'identifier' => $identifier,
            'patient' => $patient,
            'admissionNotes' => $admissionNotes,
            'inpatientSummaries' => $inpatientSummaries,
            'dischargeSummaries' => $dischargeSummaries,
            'revisions' => $revisions,
            'annotations' => $annotations,
            'textBlocks' => $textBlocks,
            'doctors' => $doctors,
        ]);
    }

    /**
     * บันทึกลายมือและข้อความที่แปลงจาก OCR ประจำหน้าเอกสาร
     */
    public function saveAnnotation(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $validated = $request->validate([
            'sheet_key' => 'required|string|max:64',
            'sheet_label' => 'nullable|string|max:120',
            'patient_hn' => 'required|string|max:32',
            'patient_an' => 'nullable|string|max:32',
            'strokes' => 'present|array',
            'text_blocks' => 'nullable|array',
        ]);

        $an = trim((string) ($validated['patient_an'] ?? '')) ?: null;
        $hn = trim((string) $validated['patient_hn']);
        $sheetKey = trim((string) $validated['sheet_key']);
        $sheetLabel = trim((string) ($validated['sheet_label'] ?? $sheetKey));
        $strokes = $validated['strokes'];
        $textBlocks = $validated['text_blocks'] ?? [];

        $lookup = ['sheet_key' => $sheetKey];
        if ($an) {
            $lookup['an'] = $an;
        } else {
            $lookup['an'] = null;
            $lookup['hn'] = $hn;
        }

        $existing = IpdChartAnnotation::where($lookup)->first();
        $isNew = ! $existing;
        $previousData = $existing ? [
            'sheet_key' => $existing->sheet_key,
            'sheet_label' => $sheetLabel,
            'strokes' => $existing->strokes_json ?? [],
            'text_blocks' => $existing->text_blocks_json ?? [],
        ] : null;

        if ($existing) {
            $existing->update([
                'hn' => $hn,
                'strokes_json' => $strokes,
                'text_blocks_json' => $textBlocks,
                'updated_by' => $request->user()->id,
            ]);
            $annotation = $existing->fresh();
        } else {
            $annotation = IpdChartAnnotation::create([
                'an' => $an,
                'hn' => $hn,
                'sheet_key' => $sheetKey,
                'strokes_json' => $strokes,
                'text_blocks_json' => $textBlocks,
                'updated_by' => $request->user()->id,
            ]);
        }

        $strokeCount = count($strokes);
        $blockCount = count($textBlocks);
        $summary = ($strokeCount === 0 && $blockCount === 0)
            ? "ล้างโน้ตปากกา/ข้อความหน้า {$sheetLabel}"
            : "บันทึกโน้ตหน้า {$sheetLabel} ({$strokeCount} เส้นปากกา, {$blockCount} ข้อความ OCR)";

        $newData = [
            'sheet_key' => $sheetKey,
            'sheet_label' => $sheetLabel,
            'strokes' => $strokes,
            'text_blocks' => $textBlocks,
        ];

        $revision = $this->revisionService->recordSnapshot(
            IpdRevisionService::TYPE_CHART_ANNOTATION,
            $annotation,
            $newData,
            $previousData,
            $request->user()->id,
            $isNew ? 'created' : 'updated',
            $summary
        );
        $revision->load('editor:id,name');

        return response()->json([
            'success' => true,
            'message' => 'บันทึกลายมือและข้อความประจำหน้าเรียบร้อยแล้ว',
            'annotation' => $annotation,
            'revision' => $revision,
        ]);
    }

    /**
     * แปลงภาพลายมือเขียน (เฉพาะเส้นหมึกไม่มี PII) ด้วย OpenThai 2.1 OCR & Gemini Vision
     */
    public function ocrHandwriting(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $validated = $request->validate([
            'image' => 'nullable|file|mimes:png,jpg,jpeg|max:6144',
            'image_base64' => 'nullable|string',
            'mode' => 'nullable|in:hybrid,openthai_only,gemini_only',
            'expected_lines' => 'nullable|integer|min:1|max:30',
            'field_hint' => 'nullable|string|max:120',
        ]);

        $pngBinary = null;
        if ($request->hasFile('image')) {
            $pngBinary = file_get_contents($request->file('image')->path());
        } elseif (! empty($validated['image_base64'])) {
            $b64 = preg_replace('/^data:image\/\w+;base64,/', '', (string) $validated['image_base64']);
            $decoded = base64_decode((string) $b64, true);
            if ($decoded !== false) {
                $pngBinary = $decoded;
            }
        }

        if (! $pngBinary) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบภาพลายมือสำหรับส่งประมวลผล OCR',
            ], 422);
        }

        $result = $this->handwritingOcrService->recognizeInkPng(
            $pngBinary,
            (string) ($validated['mode'] ?? 'hybrid'),
            (int) ($validated['expected_lines'] ?? 1),
            $validated['field_hint'] ?? null
        );

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * แปลงภาพลายมือเขียนแบบ Batch พร้อมกันทุกกลุ่มในครั้งเดียว (Parallel Http::pool)
     */
    public function ocrHandwritingBatch(Request $request, string $identifier)
    {
        $this->checkRole($request);

        $validated = $request->validate([
            'mode' => 'nullable|in:hybrid,openthai_only,gemini_only',
            'regions' => 'required|array|min:1|max:20',
            'regions.*.id' => 'required|string|max:80',
            'regions.*.image_base64' => 'required|string',
            'regions.*.expected_lines' => 'nullable|integer|min:1|max:30',
            'regions.*.field_hint' => 'nullable|string|max:120',
        ]);

        $items = [];
        foreach ($validated['regions'] as $region) {
            $b64 = preg_replace('/^data:image\/\w+;base64,/', '', (string) $region['image_base64']);
            $decoded = base64_decode((string) $b64, true);
            if ($decoded === false) {
                continue;
            }
            $items[] = [
                'id' => (string) $region['id'],
                'png_binary' => $decoded,
                'expected_lines' => (int) ($region['expected_lines'] ?? 1),
                'field_hint' => $region['field_hint'] ?? null,
            ];
        }

        if (count($items) === 0) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบภาพลายมือที่ถูกต้องสำหรับประมวลผล',
            ], 422);
        }

        $t0 = microtime(true);
        $results = $this->handwritingOcrService->recognizeInkBatch(
            $items,
            (string) ($validated['mode'] ?? 'hybrid')
        );
        $elapsedMs = (int) round((microtime(true) - $t0) * 1000);

        $anySuccess = collect($results)->contains(fn (array $r) => ! empty($r['success']));

        return response()->json([
            'success' => $anySuccess,
            'results' => $results,
            'elapsed_ms' => $elapsedMs,
        ], $anySuccess ? 200 : 422);
    }

    /**
     * กู้คืนข้อมูลฟอร์มหรือโน้ตลายมือกลับไปยังเวอร์ชันที่ระบุ
     */
    public function restoreRevision(Request $request, IpdFormRevision $revision)
    {
        $this->checkRole($request);

        $restored = $this->revisionService->restoreRevision($revision, $request->user()->id);
        if (! $restored) {
            return response()->json([
                'success' => false,
                'message' => 'ไม่พบข้อมูลต้นฉบับสำหรับกู้คืนเวอร์ชันนี้',
            ], 404);
        }

        $latestRevision = IpdFormRevision::with('editor:id,name')
            ->where('form_type', $revision->form_type)
            ->where('form_id', $revision->form_id)
            ->orderByDesc('version_number')
            ->first();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "กู้คืนข้อมูลกลับไปเป็นเวอร์ชัน v{$revision->version_number} เรียบร้อยแล้ว",
                'form_type' => $revision->form_type,
                'form_id' => $revision->form_id,
                'record' => $restored,
                'revision' => $latestRevision,
            ]);
        }

        return back()->with('success', "กู้คืนข้อมูลกลับไปเป็นเวอร์ชัน v{$revision->version_number} เรียบร้อยแล้ว");
    }
}
