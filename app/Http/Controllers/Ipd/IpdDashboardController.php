<?php

namespace App\Http\Controllers\Ipd;

use App\Http\Controllers\Controller;
use App\Models\IpdAdmissionNote;
use App\Models\IpdDischargeSummary;
use App\Models\IpdFormRevision;
use App\Models\IpdInpatientSummary;
use App\Services\Hosxp\IpdHosxpService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IpdDashboardController extends Controller
{
    public function __construct(
        protected IpdHosxpService $hosxpService
    ) {}

    /**
     * ตรวจสอบสิทธิ์เฉพาะ admin, boss, doctor, superUser
     */
    protected function checkRole(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->hasAnyRole(['admin', 'boss', 'doctor', 'superUser']) && ! $user->can('ipd.index')) {
            abort(403, 'หน้านี้สงวนสิทธิ์เฉพาะบทบาท Admin, Boss และ Doctor เท่านั้น');
        }
    }

    /**
     * หน้าแดชบอร์ดระบบผู้ป่วยใน (Doctor IPD Hub)
     */
    public function index(Request $request)
    {
        $this->checkRole($request);

        $notesCount = IpdAdmissionNote::count();
        $recentNotesRaw = IpdAdmissionNote::with(['creator:id,name'])
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        $dischargeCount = IpdDischargeSummary::count();
        $inpatientSummaryCount = IpdInpatientSummary::count();
        $recentSummariesRaw = IpdDischargeSummary::with(['creator:id,name'])
            ->orderByDesc('id')
            ->limit(12)
            ->get();

        $revisionsCount = IpdFormRevision::count();

        // Cross-check live HOSxP discharge status (supports both AN and HN+admit_date fallback)
        $lookupItems = [];
        foreach ($recentNotesRaw as $note) {
            $lookupItems[] = [
                'key' => "adm-{$note->id}",
                'an' => $note->an,
                'hn' => $note->hn,
                'admit_date' => $note->admit_date,
            ];
        }
        foreach ($recentSummariesRaw as $sum) {
            $lookupItems[] = [
                'key' => "dc-{$sum->id}",
                'an' => $sum->an,
                'hn' => $sum->hn,
                'admit_date' => $sum->admit_date,
            ];
        }
        $statusMap = $this->hosxpService->resolveStatusesForItems($lookupItems);

        $recentNotes = $recentNotesRaw->map(function (IpdAdmissionNote $note) use ($statusMap) {
            $arr = $note->toArray();
            $st = $statusMap["adm-{$note->id}"] ?? null;
            $arr['is_discharged'] = $st ? $st['is_discharged'] : false;
            $arr['hosxp_dchdate'] = $st['dchdate'] ?? null;
            if (empty($arr['an']) && ! empty($st['an'])) {
                $arr['an'] = $st['an'];
            }

            return $arr;
        });

        $recentSummaries = $recentSummariesRaw->map(function (IpdDischargeSummary $sum) use ($statusMap) {
            $arr = $sum->toArray();
            $st = $statusMap["dc-{$sum->id}"] ?? null;
            $arr['is_discharged'] = $st ? $st['is_discharged'] : (! empty($sum->dc_date));
            $arr['hosxp_dchdate'] = $st['dchdate'] ?? $sum->dc_date;
            if (empty($arr['an']) && ! empty($st['an'])) {
                $arr['an'] = $st['an'];
            }

            return $arr;
        });

        // Current inpatients (not yet discharged) + recent discharged cases for old-case editing
        $activeAdmissions = $this->hosxpService->searchAdmissions('', 30, 'ipd');
        $recentDischarges = $this->hosxpService->searchAdmissions('', 20, 'discharged');

        return Inertia::render('IPD/Index', [
            'stats' => [
                'total_notes' => $notesCount,
                'total_summaries' => $dischargeCount,
                'total_inpatient_summaries' => $inpatientSummaryCount,
                'total_revisions' => $revisionsCount,
                'active_ward_count' => count($activeAdmissions),
            ],
            'recentNotes' => $recentNotes,
            'recentSummaries' => $recentSummaries,
            'activeAdmissions' => $activeAdmissions,
            'recentDischarges' => $recentDischarges,
        ]);
    }
}
