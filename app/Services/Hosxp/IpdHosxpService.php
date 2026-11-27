<?php

namespace App\Services\Hosxp;

use App\Models\Hosxp\Doctor;
use App\Models\Hosxp\Ipt;
use App\Models\Hosxp\OpdScreen;
use App\Models\Hosxp\Patient;
use App\Models\Hosxp\Pttype;
use App\Models\Hosxp\Ward;
use App\Models\IpdAdmissionNote;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Service สำหรับดึงข้อมูลงานผู้ป่วยใน (IPD) จากฐานข้อมูล HOSxP (Strictly Read-Only)
 */
class IpdHosxpService
{
    /**
     * ค้นหารายการผู้ป่วย (Visit วันนี้, ผู้ป่วยในที่กำลัง Admit, หรือค้นหาตาม HN / ชื่อ-สกุล)
     * รองรับทั้งผู้ป่วยที่มี AN แล้ว และผู้ป่วยที่ยังไม่มี AN พร้อมระบุแผนก (main_dep) ชัดเจน
     *
     * @param string $term คำค้นหา (HN, ชื่อ-สกุล, AN, หรือ VN)
     * @param int $limit จำนวนรายการสูงสุด
     * @param string $filter 'today' (มาวันนี้/วันที่ระบุ), 'ipd' (กำลัง Admit), หรือ 'all' (ค้นหาทั้งหมด)
     * @param string|null $date วันที่ต้องการค้นหา (รูปแบบ Y-m-d เช่น '2026-11-11')
     * @return array<int, array<string, mixed>>
     */
    public function searchAdmissions(string $term = '', int $limit = 35, string $filter = 'all', ?string $date = null): array
    {
        try {
            $conn = DB::connection('hosxp');
            $term = trim($term);

            // กรณีเลือกแท็บผู้ป่วยในกำลัง Admit ('ipd') หรือผู้ป่วยจำหน่ายแล้ว ('discharged')
            if (in_array($filter, ['ipd', 'discharged'], true)) {
                $query = $conn->table('ipt as i')
                    ->join('patient as p', 'p.hn', '=', 'i.hn')
                    ->leftJoin('ward as w', 'w.ward', '=', 'i.ward')
                    ->leftJoin('pttype as pt', 'pt.pttype', '=', 'i.pttype')
                    ->leftJoin('ovst as o', 'o.an', '=', 'i.an')
                    ->leftJoin('kskdepartment as k', 'k.depcode', '=', 'o.main_dep')
                    ->whereNotNull('i.an')
                    ->where('i.an', '<>', '');

                if ($filter === 'ipd') {
                    $query->where(function ($q) {
                        $q->whereNull('i.dchdate')->orWhere('i.dchdate', '0000-00-00');
                    });
                } else {
                    $query->whereNotNull('i.dchdate')->where('i.dchdate', '<>', '0000-00-00');
                }

                if ($term !== '') {
                    if (ctype_digit($term)) {
                        $paddedHn = str_pad($term, 9, '0', STR_PAD_LEFT);
                        $query->where(function ($q) use ($term, $paddedHn) {
                            $q->where('i.an', $term)
                              ->orWhere('i.hn', $term)
                              ->orWhere('i.hn', $paddedHn)
                              ->orWhere('i.vn', $term);
                        });
                    } else {
                        $query->where(function ($q) use ($term) {
                            $q->where('p.fname', 'like', "{$term}%")
                              ->orWhere('p.lname', 'like', "{$term}%")
                              ->orWhere(DB::raw("CONCAT(COALESCE(p.pname,''), p.fname, ' ', p.lname)"), 'like', "%{$term}%");
                        });
                    }
                }

                $query->select([
                    'i.an',
                    'i.hn',
                    'i.vn',
                    'i.regdate',
                    'i.regtime',
                    'i.dchdate',
                    'i.dchtime',
                    'i.ward',
                    'w.name as ward_name',
                    'pt.name as pttype_name',
                    'o.main_dep',
                    'k.department as main_dep_name',
                    'o.vstdate',
                    'o.vsttime',
                    'p.pname',
                    'p.fname',
                    'p.lname',
                    'p.sex',
                    'p.birthday',
                ]);

                if ($filter === 'discharged') {
                    $query->orderByDesc('i.dchdate')->orderByDesc('i.dchtime');
                } else {
                    $query->orderByDesc('i.regdate')->orderByDesc('i.regtime');
                }

                $rows = $query->limit($limit)->get();
            } else {
                // ค้นหาจาก ovst เป็นหลัก เพื่อให้ครอบคลุมทั้งผู้ป่วยนอก/ฉุกเฉินที่มาวันนี้ และเคสที่กำลังจะ Admit
                $query = $conn->table('ovst as o')
                    ->join('patient as p', 'p.hn', '=', 'o.hn')
                    ->leftJoin('kskdepartment as k', 'k.depcode', '=', 'o.main_dep')
                    ->leftJoin('pttype as pt', 'pt.pttype', '=', 'o.pttype')
                    ->leftJoin('ipt as i', 'i.an', '=', 'o.an')
                    ->leftJoin('ward as w', 'w.ward', '=', 'i.ward');

                if ($term !== '') {
                    if (ctype_digit($term)) {
                        $paddedHn = str_pad($term, 9, '0', STR_PAD_LEFT);
                        $query->where(function ($q) use ($term, $paddedHn) {
                            $q->where('o.hn', $term)
                              ->orWhere('o.hn', $paddedHn)
                              ->orWhere('o.an', $term)
                              ->orWhere('o.vn', $term);
                        });
                    } else {
                        $query->where(function ($q) use ($term) {
                            $q->where('p.fname', 'like', "{$term}%")
                              ->orWhere('p.lname', 'like', "{$term}%")
                              ->orWhere(DB::raw("CONCAT(COALESCE(p.pname,''), p.fname, ' ', p.lname)"), 'like', "%{$term}%");
                        });
                    }
                    if ($filter === 'today' && $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        $query->where('o.vstdate', $date);
                    }
                    $query->orderByDesc('o.vstdate')->orderByDesc('o.vsttime');
                } else {
                    // หากไม่ระบุคำค้น ให้ดึงผู้ป่วยที่มารับบริการในวันนั้น (Today's Visits หรือวันที่เลือก)
                    $targetDate = ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) ? $date : Carbon::today()->toDateString();
                    $query->where('o.vstdate', $targetDate)
                          ->orderByDesc('o.vsttime');
                }

                $rows = $query->select([
                    'o.vn',
                    'o.hn',
                    'o.an',
                    'o.vstdate',
                    'o.vsttime',
                    'o.main_dep',
                    'k.department as main_dep_name',
                    'p.pname',
                    'p.fname',
                    'p.lname',
                    'p.sex',
                    'p.birthday',
                    'pt.name as pttype_name',
                    'i.ward',
                    'w.name as ward_name',
                    'i.dchdate',
                    'i.dchtime',
                    'i.regdate',
                    'i.regtime',
                ])
                ->limit($limit)
                ->get();
            }

            return $rows->map(function ($row) {
                $fullName = trim(($row->pname ?? '') . ($row->fname ?? '') . ' ' . ($row->lname ?? ''));
                $refDate = $row->regdate ?: $row->vstdate;
                $age = $this->calculateAge($row->birthday, $refDate);
                $hasAn = !empty($row->an);
                $isDischarged = $hasAn && !empty($row->dchdate) && $row->dchdate !== '0000-00-00';

                $mainDepName = trim($row->main_dep_name ?? '');
                $wardName = trim($row->ward_name ?? '');

                // กำหนดสถานะที่เข้าใจง่าย
                if ($hasAn) {
                    $status = $isDischarged ? 'จำหน่ายแล้ว' : 'กำลัง Admit (IPD)';
                } else {
                    $status = 'ผู้ป่วยนอก (ยังไม่มี AN / รอดำเนินการ Admit)';
                }

                return [
                    'vn' => (string) $row->vn,
                    'an' => (string) ($row->an ?? ''),
                    'hn' => (string) $row->hn,
                    'has_an' => $hasAn,
                    'patient_name' => $fullName,
                    'gender' => $row->sex === '1' ? 'ชาย' : ($row->sex === '2' ? 'หญิง' : ($row->sex ?: '-')),
                    'age' => $age,
                    'main_dep' => (string) ($row->main_dep ?? ''),
                    'main_dep_name' => $mainDepName ?: ($row->main_dep ? 'แผนก ' . $row->main_dep : 'ไม่ระบุแผนก'),
                    'ward' => $wardName ?: ($row->ward ?: ($mainDepName ?: 'ไม่ระบุหอ')),
                    'pttype' => $row->pttype_name ?: 'ไม่ระบุสิทธิ',
                    'vstdate' => $this->formatThaiDate($row->vstdate ?? $row->regdate),
                    'vstdate_raw' => $row->vstdate ?? $row->regdate,
                    'vsttime' => $row->vsttime ? substr($row->vsttime, 0, 5) : '',
                    'admit_date' => $this->formatThaiDate($row->regdate ?: $row->vstdate),
                    'admit_date_raw' => $row->regdate ?: $row->vstdate,
                    'admit_time' => $row->regtime ? substr($row->regtime, 0, 5) : ($row->vsttime ? substr($row->vsttime, 0, 5) : ''),
                    'dc_date' => $isDischarged ? $this->formatThaiDate($row->dchdate) : '',
                    'dc_time' => ($isDischarged && !empty($row->dchtime)) ? substr((string) $row->dchtime, 0, 5) : '',
                    'is_discharged' => $isDischarged,
                    'status' => $status,
                ];
            })->all();

        } catch (\Throwable $e) {
            Log::error('IpdHosxpService searchAdmissions error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * ดึงประวัติการมารับบริการ (Visits) ย้อนหลังของผู้ป่วยตาม HN เพื่อให้แพทย์เลือกนำเข้าประวัติเก่าได้
     *
     * @param string $hn หมายเลข HN
     * @param int $limit จำนวน visit สูงสุดที่ต้องการดึง
     * @return array<int, array<string, mixed>>
     */
    public function getPatientVisitHistory(string $hn, int $limit = 20): array
    {
        try {
            $conn = DB::connection('hosxp');
            $cleanHn = trim($hn);
            if ($cleanHn === '') {
                return [];
            }
            $paddedHn = str_pad($cleanHn, 9, '0', STR_PAD_LEFT);

            $visits = $conn->table('ovst as o')
                ->leftJoin('kskdepartment as k', 'k.depcode', '=', 'o.main_dep')
                ->leftJoin('opdscreen as s', 's.vn', '=', 'o.vn')
                ->leftJoin('pttype as pt', 'pt.pttype', '=', 'o.pttype')
                ->leftJoin('ipt as i', 'i.an', '=', 'o.an')
                ->leftJoin('ward as w', 'w.ward', '=', 'i.ward')
                ->where(function ($q) use ($cleanHn, $paddedHn) {
                    $q->where('o.hn', $cleanHn)->orWhere('o.hn', $paddedHn);
                })
                ->select([
                    'o.vn',
                    'o.hn',
                    'o.an',
                    'o.vstdate',
                    'o.vsttime',
                    'o.main_dep',
                    'k.department as main_dep_name',
                    's.cc',
                    's.bps',
                    's.bpd',
                    's.pulse',
                    's.temperature',
                    'pt.name as pttype_name',
                    'i.ward',
                    'w.name as ward_name',
                ])
                ->orderByDesc('o.vstdate')
                ->orderByDesc('o.vsttime')
                ->limit($limit)
                ->get();

            $results = [];
            foreach ($visits as $v) {
                $hasAn = !empty($v->an);
                $bp = '';
                if (!empty($v->bps) && !empty($v->bpd)) {
                    $bp = "{$v->bps}/{$v->bpd}";
                }

                $vitalsSummary = [];
                if ($bp) $vitalsSummary[] = "BP: {$bp}";
                if (!empty($v->pulse)) $vitalsSummary[] = "PR: {$v->pulse}";
                if (!empty($v->temperature)) $vitalsSummary[] = "T: " . round((float) $v->temperature, 1) . "°C";

                $results[] = [
                    'vn' => (string) $v->vn,
                    'hn' => (string) $v->hn,
                    'an' => (string) ($v->an ?? ''),
                    'has_an' => $hasAn,
                    'vstdate' => $this->formatThaiDate($v->vstdate),
                    'vstdate_raw' => (string) $v->vstdate,
                    'vsttime' => $v->vsttime ? substr((string) $v->vsttime, 0, 5) : '',
                    'main_dep' => (string) ($v->main_dep ?? ''),
                    'main_dep_name' => (string) ($v->main_dep_name ?: 'ไม่ระบุแผนก'),
                    'cc' => trim((string) ($v->cc ?? '')),
                    'pttype' => (string) ($v->pttype_name ?? ''),
                    'ward' => (string) ($v->ward_name ?? ''),
                    'vitals_summary' => implode(' | ', $vitalsSummary),
                ];
            }

            return $results;
        } catch (\Throwable $e) {
            Log::error('IpdHosxpService getPatientVisitHistory error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * ดึงข้อมูลรายละเอียดการรับ Admit / การตรวจรักษาทั้งหมดเพื่อนำไปกรอกลง Admission Note อัตโนมัติ
     * รองรับการระบุด้วย AN, VN หรือ HN (ดึงข้อมูลสัญญาณชีพ opdscreen และแผนก main_dep ครบถ้วน)
     *
     * @param string $anOrVnOrHn AN, VN หรือ HN
     * @return array<string, mixed>|null
     */
    public function getAdmissionNotePrefill(string $anOrVnOrHn): ?array
    {
        try {
            $conn = DB::connection('hosxp');
            $anOrVnOrHn = trim($anOrVnOrHn);

            $ipt = null;
            $ovst = null;

            // 1. ลองค้นหาจาก ipt ด้วย an
            $ipt = $conn->table('ipt as i')->where('i.an', $anOrVnOrHn)->first();

            // 2. ถ้าไม่พบ ลองค้นด้วย vn ใน ipt
            if (!$ipt) {
                $ipt = $conn->table('ipt as i')->where('i.vn', $anOrVnOrHn)->first();
            }

            // 3. ถ้ายังไม่พบ ค้นหาจาก ovst โดยตรงด้วย vn
            if (!$ipt) {
                $ovst = $conn->table('ovst as o')->where('o.vn', $anOrVnOrHn)->first();
                if ($ovst && !empty($ovst->an)) {
                    $ipt = $conn->table('ipt as i')->where('i.an', $ovst->an)->first();
                }
            }

            // 4. ถ้ายังไม่พบ ค้นหาจาก HN
            if (!$ipt && !$ovst) {
                $paddedHn = str_pad($anOrVnOrHn, 9, '0', STR_PAD_LEFT);
                $ipt = $conn->table('ipt as i')
                    ->where(function ($q) use ($anOrVnOrHn, $paddedHn) {
                        $q->where('i.hn', $anOrVnOrHn)->orWhere('i.hn', $paddedHn);
                    })
                    ->orderByDesc('i.regdate')
                    ->orderByDesc('i.regtime')
                    ->first();

                $ovst = $conn->table('ovst as o')
                    ->where(function ($q) use ($anOrVnOrHn, $paddedHn) {
                        $q->where('o.hn', $anOrVnOrHn)->orWhere('o.hn', $paddedHn);
                    })
                    ->orderByDesc('o.vstdate')
                    ->orderByDesc('o.vsttime')
                    ->first();

                if ($ovst && !empty($ovst->an)) {
                    $ipt = $conn->table('ipt as i')->where('i.an', $ovst->an)->first() ?: $ipt;
                }
            }

            // ถ้ามี ipt แต่ยังไม่มี ovst ให้ค้น ovst ตาม an หรือ vn ของ ipt
            if ($ipt && !$ovst) {
                if (!empty($ipt->an)) {
                    $ovst = $conn->table('ovst as o')->where('o.an', $ipt->an)->first();
                }
                if (!$ovst && !empty($ipt->vn)) {
                    $ovst = $conn->table('ovst as o')->where('o.vn', $ipt->vn)->first();
                }
            }

            // ถ้าไม่พบทั้ง ipt และ ovst
            if (!$ipt && !$ovst) {
                return null;
            }

            $an = (string) ($ipt?->an ?: ($ovst?->an ?: ''));
            $hn = (string) ($ipt?->hn ?: $ovst?->hn);
            $vn = (string) ($ipt?->vn ?: ($ovst?->vn ?: ''));
            $refDate = $ipt?->regdate ?: $ovst?->vstdate;
            $refTime = $ipt?->regtime ?: $ovst?->vsttime;

            // 2. ข้อมูลผู้ป่วย (patient)
            $patient = $conn->table('patient')
                ->where('hn', $hn)
                ->first();

            $pname = $patient?->pname ?? '';
            $fname = $patient?->fname ?? '';
            $lname = $patient?->lname ?? '';
            $fullName = trim($pname . $fname . ' ' . $lname);
            $gender = ($patient?->sex === '1') ? 'ชาย' : (($patient?->sex === '2') ? 'หญิง' : ($patient?->sex ?: ''));
            $age = $this->calculateAge($patient?->birthday, $refDate);

            // 3. หอผู้ป่วย (ward) หรือ แผนกที่มารับบริการ (main_dep)
            $wardName = '';
            if ($ipt?->ward) {
                $wardRow = $conn->table('ward')->where('ward', $ipt->ward)->first();
                $wardName = $wardRow?->name ?? $ipt->ward;
            }

            $mainDepName = '';
            if ($ovst?->main_dep) {
                $depRow = $conn->table('kskdepartment')->where('depcode', $ovst->main_dep)->first();
                $mainDepName = $depRow?->department ?? $ovst->main_dep;
            }
            if (!$wardName && $mainDepName) {
                $wardName = $mainDepName;
            }

            // 4. สิทธิการรักษา (pttype)
            $pttypeCode = $ipt?->pttype ?: ($ovst?->pttype ?: null);
            $pttypeName = '';
            if ($pttypeCode) {
                $pttypeRow = $conn->table('pttype')->where('pttype', $pttypeCode)->first();
                $pttypeName = $pttypeRow?->name ?? $pttypeCode;
            }

            // 5. แพทย์ผู้รับตรวจ / Admit (doctor)
            $doctorName = '';
            $doctorLicense = '';
            $docCode = $ipt?->admdoctor ?: ($ipt?->incharge_doctor ?: ($ovst?->doctor ?: ($ovst?->command_doctor ?: null)));
            if ($docCode) {
                $docRow = $conn->table('doctor')->where('code', $docCode)->first();
                $doctorName = $docRow?->name ?? '';
                $doctorLicense = $docRow?->licenseno ?? '';
            }

            // 6. ประวัติแพ้ยา (opd_allergy + patient.drugallergy)
            $allergyList = [];
            if (Schema::connection('hosxp')->hasTable('opd_allergy')) {
                $allergies = $conn->table('opd_allergy')
                    ->where('hn', $hn)
                    ->get();
                foreach ($allergies as $alg) {
                    $item = trim($alg->agent ?? '');
                    if (!empty($alg->symptom)) {
                        $item .= ' (' . trim($alg->symptom) . ')';
                    }
                    if ($item !== '') {
                        $allergyList[] = $item;
                    }
                }
            }
            $drugAllergyText = trim($patient?->drugallergy ?? '');
            if ($drugAllergyText !== '' && !in_array($drugAllergyText, $allergyList, true)) {
                $allergyList[] = $drugAllergyText;
            }
            $hasAllergy = count($allergyList) > 0;
            $allergyDetail = implode(', ', $allergyList);

            // 7. ข้อมูลการซักประวัติและตรวจร่างกาย (opdscreen)
            $screen = null;
            if ($vn !== '') {
                $screen = $conn->table('opdscreen')->where('vn', $vn)->first();
            }
            if (!$screen) {
                // ค้นหา opdscreen ล่าสุดของ hn นี้
                $screen = $conn->table('opdscreen')
                    ->where('hn', $hn)
                    ->orderByDesc('vstdate')
                    ->orderByDesc('vsttime')
                    ->first();
            }

            // สูบบุหรี่
            $smokingOpt = 'no';
            $smokingDetail = '';
            if (!empty($screen->smoking_type_id)) {
                $smokeType = $conn->table('smoking_type')->where('smoking_type_id', $screen->smoking_type_id)->first();
                $sName = $smokeType?->smoking_type_name ?? '';
                if ($screen->smoking_type_id == 2 || str_contains($sName, 'สูบ')) {
                    $smokingOpt = 'yes';
                    $smokingDetail = $sName;
                }
            }

            // ดื่มสุรา
            $alcoholOpt = 'no';
            $alcoholDetail = '';
            if (!empty($screen->drinking_type_id)) {
                $drinkType = $conn->table('drinking_type')->where('drinking_type_id', $screen->drinking_type_id)->first();
                $dName = $drinkType?->drinking_type_name ?? '';
                if ($screen->drinking_type_id == 2 || str_contains($dName, 'ดื่ม')) {
                    $alcoholOpt = 'yes';
                    $alcoholDetail = $dName;
                }
            }

            // สัญญาณชีพ
            $bps = $screen->bps ?? ($screen->bpsys ?? null);
            $bpd = $screen->bpd ?? ($screen->bpdia ?? null);
            $bp = ($bps && $bpd) ? "{$bps}/{$bpd}" : ($bps ?: ($bpd ?: ''));
            $temperature = !empty($screen->temperature) ? (string) round((float) $screen->temperature, 1) : '';
            $pulse = $screen->pulse ?? ($screen->hr ?? '');
            $rr = $screen->rr ?? '';
            $spo2 = $screen->spo2 ?? ($screen->o2sat ?? '');
            $bw = !empty($screen->bw) ? (string) round((float) $screen->bw, 1) : '';
            $height = !empty($screen->height) ? (string) round((float) $screen->height, 0) : '';
            $bmi = !empty($screen->bmi) ? (string) round((float) $screen->bmi, 2) : '';
            if (!$bmi && $bw && $height && (float) $height > 0) {
                $hM = (float) $height / 100.0;
                $bmi = (string) round((float) $bw / ($hM * $hM), 2);
            }
            $painScore = isset($screen->pain_score) && $screen->pain_score !== '' ? (string) $screen->pain_score : '';

            // อาการสำคัญ & เจ็บป่วย
            $cc = trim($screen->cc ?? '');
            $hpi = trim($screen->hpi ?? '');
            if (!$hpi && !empty($screen->his_expand)) {
                $hpi = trim($screen->his_expand);
            }
            $pmh = trim($screen->pmh ?? '');
            $fh = trim($screen->fh ?? '');

            // การตรวจร่างกาย (Physical Examination)
            $peGa = trim($screen->pe_ga_text ?? '');
            $peHeent = trim($screen->pe_heent_text ?? '');
            $peChest = trim($screen->pe_chest_text ?? ($screen->pe_lung_text ?? ''));
            $peCvs = trim($screen->pe_heart_text ?? '');
            $peAb = trim($screen->pe_ab_text ?? '');
            $peExt = trim($screen->pe_ext_text ?? '');
            $peNeuro = trim($screen->pe_neuro_text ?? '');
            $generalPe = trim($screen->pe ?? '');

            // การวินิจฉัยโรค (Diagnosis)
            $provisionalList = [];
            if (!empty($ipt->provision_dx)) {
                $provisionalList[] = trim($ipt->provision_dx);
            }
            if (!empty($ipt->prediag)) {
                $provisionalList[] = trim($ipt->prediag);
            }

            // ตรวจหาจาก iptdiag ถ้ามี
            if (Schema::connection('hosxp')->hasTable('iptdiag')) {
                $diags = $conn->table('iptdiag as d')
                    ->leftJoin('icd101 as icd', 'icd.code', '=', 'd.icd10')
                    ->where('d.an', $an)
                    ->orderBy('d.diagtype')
                    ->select(['d.icd10', 'd.diagtype', 'icd.name as icd_name', 'icd.tname as icd_tname'])
                    ->get();

                foreach ($diags as $d) {
                    $dName = $d->icd_tname ?: ($d->icd_name ?: $d->icd10);
                    $line = $d->icd10 ? "{$d->icd10} : {$dName}" : $dName;
                    if (!in_array($line, $provisionalList, true)) {
                        $provisionalList[] = $line;
                    }
                }
            }

            // 8. แล็บสำคัญของ Visit นี้ (ถ้ามี)
            $labLines = [];
            try {
                if (Schema::connection('hosxp')->hasTable('lab_head') && Schema::connection('hosxp')->hasTable('lab_order')) {
                    $labOrders = $conn->table('lab_head as lh')
                        ->join('lab_order as lo', 'lo.lab_order_number', '=', 'lh.lab_order_number')
                        ->leftJoin('lab_items as li', 'li.lab_items_code', '=', 'lo.lab_items_code')
                        ->where(function ($q) use ($vn, $an) {
                            if ($vn !== '') $q->where('lh.vn', $vn);
                            if ($an !== '') $q->orWhere('lh.vn', $an);
                        })
                        ->whereNotNull('lo.lab_order_result')
                        ->where('lo.lab_order_result', '<>', '')
                        ->select([
                            'lh.form_name',
                            'li.lab_items_name',
                            'li.lab_items_unit',
                            'lo.lab_order_result',
                        ])
                        ->limit(30)
                        ->get();

                    foreach ($labOrders as $lo) {
                        $item = trim($lo->lab_items_name ?: 'Lab');
                        $res = trim($lo->lab_order_result);
                        $unit = trim($lo->lab_items_unit ?? '');
                        $labLines[] = "{$item} : {$res} {$unit}";
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Cannot fetch lab orders: ' . $e->getMessage());
            }

            return [
                'hospital_name' => 'โรงพยาบาลค่ายสุรสิงหนาท',
                'admit_date' => $this->formatThaiDate($refDate),
                'admit_date_raw' => $refDate,
                'admit_time' => $refTime ? substr($refTime, 0, 5) : '',
                'patient_name' => $fullName,
                'age' => $age,
                'gender' => $gender,
                'hn' => $hn,
                'an' => $an,
                'vn' => $vn,
                'ward' => $wardName,
                'main_dep_name' => $mainDepName,
                'pttype' => $pttypeName,

                // ข้อมูลทางคลินิก
                'chief_complaint' => $cc,
                'present_illness' => $hpi,
                'prev_treatment_opt' => 'none',
                'prev_treatment_detail' => '',

                // ประวัติเดิม
                'allergy_opt' => $hasAllergy ? 'yes' : 'none',
                'allergy_detail' => $allergyDetail,
                'pmh_opt' => $pmh ? 'yes' : 'no',
                'pmh_detail' => $pmh,
                'surg_opt' => 'none',
                'surg_detail' => '',
                'med_opt' => 'no',
                'med_detail' => '',
                'smoke_opt' => $smokingOpt,
                'smoke_detail' => $smokingDetail,
                'alcohol_opt' => $alcoholOpt,
                'alcohol_detail' => $alcoholDetail,
                'fh_opt' => $fh ? 'yes' : 'no',
                'fh_detail' => $fh,
                'lmp_na' => true,
                'lmp_detail' => '-',
                'vac_na' => true,
                'vac_detail' => '-',

                // สัญญาณชีพ
                'vital_signs' => [
                    'temperature' => $temperature,
                    'pulse' => $pulse,
                    'rr' => $rr,
                    'spo2' => $spo2,
                    'bp' => $bp,
                    'bw' => $bw,
                    'height' => $height,
                    'bmi' => $bmi,
                    'pain_score' => $painScore,
                ],

                // การตรวจร่างกาย
                'pe' => [
                    'general_pe' => $generalPe,
                    'ga' => $peGa,
                    'heent' => $peHeent,
                    'chest' => $peChest,
                    'cvs' => $peCvs,
                    'ab' => $peAb,
                    'ext' => $peExt,
                    'neuro' => $peNeuro,
                ],

                // ผลแล็บ
                'labs_text' => implode("\n", $labLines),

                // ปัญหา & การวินิจฉัย
                'problem_list' => '',
                'provisional_diagnosis' => implode("\n", $provisionalList),
                'plan_of_management' => '',

                // แพทย์
                'doctor_name' => $doctorName,
                'doctor_license' => $doctorLicense,
            ];

        } catch (\Throwable $e) {
            Log::error('IpdHosxpService getAdmissionNotePrefill error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * ดึงข้อมูลผู้ป่วยในและสรุปการจำหน่าย (Discharge Summary) จาก HOSxP (Read-Only)
     * รองรับ AN, VN หรือ HN พร้อมดึงสังกัด (patient_regiment), Final Dx, Lab, หัตถการ และ Home Medication
     *
     * @param string $anOrVnOrHn AN, VN หรือ HN
     * @return array<string, mixed>|null
     */
    public function getDischargeSummaryPrefill(string $anOrVnOrHn): ?array
    {
        try {
            $conn = DB::connection('hosxp');
            $identifier = trim($anOrVnOrHn);
            if ($identifier === '') {
                return null;
            }

            $ipt = $conn->table('ipt as i')->where('i.an', $identifier)->first()
                ?: $conn->table('ipt as i')->where('i.vn', $identifier)->first();

            $ovst = null;
            if (! $ipt) {
                $ovst = $conn->table('ovst as o')->where('o.vn', $identifier)->first();
                if ($ovst && ! empty($ovst->an)) {
                    $ipt = $conn->table('ipt as i')->where('i.an', $ovst->an)->first();
                }
            }

            if (! $ipt && ! $ovst) {
                $paddedHn = str_pad($identifier, 9, '0', STR_PAD_LEFT);
                $ipt = $conn->table('ipt as i')
                    ->where(function ($q) use ($identifier, $paddedHn) {
                        $q->where('i.hn', $identifier)->orWhere('i.hn', $paddedHn);
                    })
                    ->orderByDesc('i.regdate')
                    ->orderByDesc('i.regtime')
                    ->first();

                if (! $ipt) {
                    $ovst = $conn->table('ovst as o')
                        ->where(function ($q) use ($identifier, $paddedHn) {
                            $q->where('o.hn', $identifier)->orWhere('o.hn', $paddedHn);
                        })
                        ->orderByDesc('o.vstdate')
                        ->orderByDesc('o.vsttime')
                        ->first();
                }
            }

            if ($ipt && ! $ovst) {
                if (! empty($ipt->an)) {
                    $ovst = $conn->table('ovst as o')->where('o.an', $ipt->an)->first();
                }
                if (! $ovst && ! empty($ipt->vn)) {
                    $ovst = $conn->table('ovst as o')->where('o.vn', $ipt->vn)->first();
                }
            }

            if (! $ipt && ! $ovst) {
                return null;
            }

            $an = (string) ($ipt?->an ?: ($ovst?->an ?: ''));
            $hn = (string) ($ipt?->hn ?: $ovst?->hn);
            $vn = (string) ($ipt?->vn ?: ($ovst?->vn ?: ''));
            $admitRaw = $ipt?->regdate ?: $ovst?->vstdate;
            $admitTime = $ipt?->regtime ?: $ovst?->vsttime;
            $hasDch = ! empty($ipt?->dchdate) && $ipt->dchdate !== '0000-00-00';

            $patient = $conn->table('patient')->where('hn', $hn)->first();
            $fullName = trim(($patient?->pname ?? '') . ($patient?->fname ?? '') . ' ' . ($patient?->lname ?? ''));
            $gender = ($patient?->sex === '1') ? 'ชาย' : (($patient?->sex === '2') ? 'หญิง' : ($patient?->sex ?: ''));
            $age = $this->calculateAge($patient?->birthday, $admitRaw);

            // สังกัด (patient_regiment)
            $affiliation = '';
            if (Schema::connection('hosxp')->hasTable('patient_regiment')) {
                $paddedHn = str_pad($hn, 9, '0', STR_PAD_LEFT);
                $reg = $conn->table('patient_regiment')
                    ->where(function ($q) use ($hn, $paddedHn) {
                        $q->where('hn', $hn)->orWhere('hn', $paddedHn);
                    })
                    ->first();
                if ($reg) {
                    $parts = array_filter([
                        trim((string) ($reg->main_regiment ?? '')),
                        trim((string) ($reg->sub_regiment ?? '')),
                    ], fn ($v) => $v !== '');
                    $affiliation = implode(' ', $parts);
                }
            }

            // หอผู้ป่วย / แผนก / สิทธิ
            $wardName = '';
            if ($ipt?->ward) {
                $wardName = $conn->table('ward')->where('ward', $ipt->ward)->value('name') ?? $ipt->ward;
            }
            if (! $wardName && $ovst?->main_dep) {
                $wardName = $conn->table('kskdepartment')->where('depcode', $ovst->main_dep)->value('department') ?? $ovst->main_dep;
            }

            $pttypeCode = $ipt?->pttype ?: ($ovst?->pttype ?: null);
            $pttypeName = $pttypeCode
                ? ($conn->table('pttype')->where('pttype', $pttypeCode)->value('name') ?? $pttypeCode)
                : '';

            // สถานะ & ประเภทการจำหน่าย
            $dcStatus = '';
            if (! empty($ipt?->dchstts) && Schema::connection('hosxp')->hasTable('dchstts')) {
                $dcStatus = trim((string) ($conn->table('dchstts')->where('dchstts', $ipt->dchstts)->value('name') ?? ''));
            }
            $dcType = '';
            if (! empty($ipt?->dchtype) && Schema::connection('hosxp')->hasTable('dchtype')) {
                $dcType = trim((string) ($conn->table('dchtype')->where('dchtype', $ipt->dchtype)->value('name') ?? ''));
            }

            // แพทย์ผู้รักษา / จำหน่าย
            $doctorName = '';
            $doctorLicense = '';
            $docCode = $ipt?->dch_doctor ?: ($ipt?->incharge_doctor ?: ($ipt?->admdoctor ?: ($ovst?->doctor ?: null)));
            if ($docCode) {
                $docRow = $conn->table('doctor')->where('code', $docCode)->first();
                $doctorName = trim((string) ($docRow?->name ?? ''));
                $doctorLicense = trim((string) ($docRow?->licenseno ?? ''));
            }

            // Cause of admission (ดึงจาก Admission Note เดิมใน app_db ถ้ามี หรือจาก opdscreen.cc / ipt.prediag)
            $causeLines = [];
            if ($an !== '') {
                $admNote = IpdAdmissionNote::where('an', $an)->latest('id')->first();
                if ($admNote && ! empty($admNote->form_data['chief_complaint'])) {
                    $causeLines[] = trim((string) $admNote->form_data['chief_complaint']);
                }
            }
            if (empty($causeLines)) {
                $screen = $vn !== '' ? $conn->table('opdscreen')->where('vn', $vn)->first() : null;
                if (! empty($screen?->cc)) {
                    $causeLines[] = trim((string) $screen->cc);
                }
                if (! empty($ipt?->prediag) && ! in_array(trim($ipt->prediag), $causeLines, true)) {
                    $causeLines[] = trim((string) $ipt->prediag);
                }
            }

            // Final Diagnosis (iptdiag + icd101)
            $finalDiagLines = [];
            if ($an !== '' && Schema::connection('hosxp')->hasTable('iptdiag')) {
                $diags = $conn->table('iptdiag as d')
                    ->leftJoin('icd101 as icd', 'icd.code', '=', 'd.icd10')
                    ->where('d.an', $an)
                    ->orderBy('d.diagtype')
                    ->select(['d.icd10', 'd.diagtype', 'icd.name as icd_name', 'icd.tname as icd_tname'])
                    ->get();

                $diagTypeLabels = [
                    '1' => 'Principal Dx',
                    '2' => 'Comorbidity',
                    '3' => 'Complication',
                    '4' => 'Other',
                    '5' => 'External Cause',
                ];
                foreach ($diags as $d) {
                    $name = trim((string) ($d->icd_name ?: ($d->icd_tname ?: $d->icd10)));
                    $prefix = $diagTypeLabels[(string) $d->diagtype] ?? 'Dx';
                    $codePart = $d->icd10 ? "[{$d->icd10}] " : '';
                    $finalDiagLines[] = "{$prefix}: {$codePart}{$name}";
                }
            }
            if (empty($finalDiagLines) && ! empty($ipt?->provision_dx)) {
                $finalDiagLines[] = trim((string) $ipt->provision_dx);
            }

            // Investigation (Lab results)
            $labLines = [];
            try {
                if (Schema::connection('hosxp')->hasTable('lab_head') && Schema::connection('hosxp')->hasTable('lab_order')) {
                    $labOrders = $conn->table('lab_head as lh')
                        ->join('lab_order as lo', 'lo.lab_order_number', '=', 'lh.lab_order_number')
                        ->leftJoin('lab_items as li', 'li.lab_items_code', '=', 'lo.lab_items_code')
                        ->where(function ($q) use ($vn, $an) {
                            if ($vn !== '') {
                                $q->where('lh.vn', $vn);
                            }
                            if ($an !== '') {
                                $q->orWhere('lh.vn', $an);
                            }
                        })
                        ->whereNotNull('lo.lab_order_result')
                        ->where('lo.lab_order_result', '<>', '')
                        ->select(['li.lab_items_name', 'li.lab_items_unit', 'lo.lab_order_result'])
                        ->limit(25)
                        ->get();

                    foreach ($labOrders as $lo) {
                        $item = trim((string) ($lo->lab_items_name ?: 'Lab'));
                        $res = trim((string) $lo->lab_order_result);
                        $unit = trim((string) ($lo->lab_items_unit ?? ''));
                        $labLines[] = trim("{$item}: {$res} {$unit}");
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('IpdHosxpService discharge lab fetch warning: ' . $e->getMessage());
            }

            // Treatment (Operations / Procedures from iptoprt)
            $treatmentLines = [];
            try {
                if ($an !== '' && Schema::connection('hosxp')->hasTable('iptoprt')) {
                    $hasIcd9 = Schema::connection('hosxp')->hasTable('icd9cm1');
                    $opQuery = $conn->table('iptoprt as op')->where('op.an', $an);
                    if ($hasIcd9) {
                        $opQuery->leftJoin('icd9cm1 as i9', 'i9.code', '=', 'op.icd9')
                            ->select(['op.icd9', 'op.opdate', 'op.oper_note_text', 'i9.name as icd9_name']);
                    } else {
                        $opQuery->select(['op.icd9', 'op.opdate', 'op.oper_note_text']);
                    }
                    foreach ($opQuery->orderBy('op.opdate')->limit(15)->get() as $op) {
                        $opDesc = trim((string) ($op->oper_note_text ?: ($op->icd9_name ?? $op->icd9)));
                        if ($opDesc !== '') {
                            $dateTag = ! empty($op->opdate) ? ' (' . $this->formatThaiDate($op->opdate) . ')' : '';
                            $treatmentLines[] = "• " . ($op->icd9 ? "[{$op->icd9}] " : '') . $opDesc . $dateTag;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('IpdHosxpService discharge iptoprt fetch warning: ' . $e->getMessage());
            }

            // Home Medication (opitemrece item_type='H' or ipt_order_no order_type IN ('Hme','Hmc'))
            $homeMedLines = [];
            try {
                if ($an !== '' && Schema::connection('hosxp')->hasTable('opitemrece')) {
                    $hasOrderNo = Schema::connection('hosxp')->hasTable('ipt_order_no');
                    $medQuery = $conn->table('opitemrece as oi')
                        ->leftJoin('drugitems as d', 'd.icode', '=', 'oi.icode')
                        ->leftJoin('drugusage as du', 'du.drugusage', '=', 'oi.drugusage')
                        ->where('oi.an', $an)
                        ->whereNotNull('d.name');

                    if ($hasOrderNo) {
                        $medQuery->leftJoin('ipt_order_no as ion', function ($join) {
                            $join->on('ion.order_no', '=', 'oi.order_no')
                                ->on('ion.an', '=', 'oi.an');
                        })->where(function ($q) {
                            $q->where('oi.item_type', 'H')
                              ->orWhereIn('ion.order_type', ['Hme', 'Hmc']);
                        });
                    } else {
                        $medQuery->where('oi.item_type', 'H');
                    }

                    $meds = $medQuery->select([
                        'd.name as drug_name',
                        'd.strength',
                        'd.units',
                        'oi.qty',
                        'du.shortlist',
                        'du.name1',
                        'du.name2',
                    ])->orderByDesc('oi.rxdate')->limit(30)->get();

                    foreach ($meds as $m) {
                        $drugLabel = trim(
                            ($m->drug_name ?? '') .
                            (! empty($m->strength) ? " {$m->strength}" : '')
                        );
                        $usage = trim((string) ($m->shortlist ?: trim(($m->name1 ?? '') . ' ' . ($m->name2 ?? ''))));
                        $qtyStr = $m->qty ? "จำนวน {$m->qty}" . (! empty($m->units) ? " {$m->units}" : '') : '';
                        $line = "• {$drugLabel}";
                        if ($qtyStr !== '') {
                            $line .= " — {$qtyStr}";
                        }
                        if ($usage !== '') {
                            $line .= " ({$usage})";
                        }
                        if (! in_array($line, $homeMedLines, true)) {
                            $homeMedLines[] = $line;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('IpdHosxpService discharge home med fetch warning: ' . $e->getMessage());
            }

            $resultParts = array_filter([$dcStatus, $dcType], fn ($v) => $v !== '');

            return [
                'hospital_name' => config('department_data.hospital_name', 'โรงพยาบาลค่ายสุรสิงหนาท'),
                'hn' => $hn,
                'an' => $an,
                'vn' => $vn,
                'patient_name' => $fullName,
                'age' => $age,
                'gender' => $gender,
                'affiliation' => $affiliation,
                'ward' => $wardName,
                'pttype' => $pttypeName,
                'admit_date' => $this->formatThaiDate($admitRaw),
                'admit_time' => $admitTime ? substr((string) $admitTime, 0, 5) : '',
                'dc_date' => $hasDch ? $this->formatThaiDate($ipt->dchdate) : $this->formatThaiDate(Carbon::today()->toDateString()),
                'dc_time' => ($hasDch && ! empty($ipt->dchtime)) ? substr((string) $ipt->dchtime, 0, 5) : '',
                'dc_status' => $dcStatus,
                'dc_type' => $dcType,
                'cause_of_admission' => implode("\n", $causeLines),
                'final_diag' => implode("\n", $finalDiagLines),
                'investigation' => implode("\n", $labLines),
                'treatment' => implode("\n", $treatmentLines),
                'result' => implode(' — ', $resultParts),
                'rehabilitation_empowerment' => '',
                'home_medication' => implode("\n", $homeMedLines),
                'doctor_name' => $doctorName,
                'doctor_license' => $doctorLicense,
            ];
        } catch (\Throwable $e) {
            Log::error('IpdHosxpService getDischargeSummaryPrefill error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * ดึงข้อมูลผู้ป่วยในสำหรับแบบฟอร์ม Admit Summary (แบบ รง. 501 / In-Patient Summary) จาก HOSxP (Read-Only)
     * รองรับ AN, VN หรือ HN พร้อมดึงข้อมูลครบถ้วนช่อง 1-26
     *
     * @param string $anOrVnOrHn
     * @return array<string, mixed>|null
     */
    public function getInpatientSummaryPrefill(string $anOrVnOrHn): ?array
    {
        try {
            $conn = DB::connection('hosxp');
            $identifier = trim($anOrVnOrHn);
            if ($identifier === '') {
                return null;
            }

            $ipt = $conn->table('ipt as i')->where('i.an', $identifier)->first()
                ?: $conn->table('ipt as i')->where('i.vn', $identifier)->first();

            $ovst = null;
            if (! $ipt) {
                $ovst = $conn->table('ovst as o')->where('o.vn', $identifier)->first();
                if ($ovst && ! empty($ovst->an)) {
                    $ipt = $conn->table('ipt as i')->where('i.an', $ovst->an)->first();
                }
            }

            if (! $ipt && ! $ovst) {
                $paddedHn = str_pad($identifier, 9, '0', STR_PAD_LEFT);
                $ipt = $conn->table('ipt as i')
                    ->where(function ($q) use ($identifier, $paddedHn) {
                        $q->where('i.hn', $identifier)->orWhere('i.hn', $paddedHn);
                    })
                    ->orderByDesc('i.regdate')
                    ->orderByDesc('i.regtime')
                    ->first();

                if (! $ipt) {
                    $ovst = $conn->table('ovst as o')
                        ->where(function ($q) use ($identifier, $paddedHn) {
                            $q->where('o.hn', $identifier)->orWhere('o.hn', $paddedHn);
                        })
                        ->orderByDesc('o.vstdate')
                        ->orderByDesc('o.vsttime')
                        ->first();
                }
            }

            if ($ipt && ! $ovst) {
                if (! empty($ipt->an)) {
                    $ovst = $conn->table('ovst as o')->where('o.an', $ipt->an)->first();
                }
                if (! $ovst && ! empty($ipt->vn)) {
                    $ovst = $conn->table('ovst as o')->where('o.vn', $ipt->vn)->first();
                }
            }

            if (! $ipt && ! $ovst) {
                return null;
            }

            $an = (string) ($ipt?->an ?: ($ovst?->an ?: ''));
            $hn = (string) ($ipt?->hn ?: $ovst?->hn);
            $vn = (string) ($ipt?->vn ?: ($ovst?->vn ?: ''));
            $admitRaw = $ipt?->regdate ?: $ovst?->vstdate;
            $admitTime = $ipt?->regtime ?: $ovst?->vsttime;
            $hasDch = ! empty($ipt?->dchdate) && $ipt->dchdate !== '0000-00-00';
            $dchRaw = $hasDch ? $ipt->dchdate : null;
            $dchTime = $hasDch ? $ipt->dchtime : null;

            $patient = $conn->table('patient')->where('hn', $hn)->first();
            $fullName = trim(($patient?->pname ?? '') . ($patient?->fname ?? '') . ' ' . ($patient?->lname ?? ''));
            $gender = ($patient?->sex === '1') ? 'ชาย' : (($patient?->sex === '2') ? 'หญิง' : ($patient?->sex ?: ''));

            // ที่อยู่ผู้ป่วย (Box 5)
            $addrParts = [];
            if (! empty($patient?->addrpart)) $addrParts[] = trim($patient->addrpart);
            if (! empty($patient?->moopart)) $addrParts[] = 'หมู่ ' . trim($patient->moopart);
            if (! empty($patient?->addr_soi)) $addrParts[] = 'ซอย ' . trim($patient->addr_soi);
            if (! empty($patient?->road)) $addrParts[] = 'ถนน ' . trim($patient->road);
            $tmb = ($patient?->chwpart ?? '') . ($patient?->amppart ?? '') . ($patient?->tmbpart ?? '');
            if (strlen($tmb) >= 6 && Schema::connection('hosxp')->hasTable('thaiaddress')) {
                $fullAddr = $conn->table('thaiaddress')->where('addressid', $tmb)->value('full_name');
                if ($fullAddr) {
                    $addrParts[] = $fullAddr;
                }
            }
            $patientAddress = implode(' ', $addrParts);

            // ผู้ติดต่อได้ (Box 6)
            $informName = trim((string) ($patient?->informname ?? ''));
            $informRelation = trim((string) ($patient?->informrelation ?? ''));
            $informTel = trim((string) ($patient?->informtel ?? ''));
            $informAddr = trim((string) ($patient?->informaddr ?? ''));
            if ($informAddr === '' && $patientAddress !== '') {
                $informAddr = $patientAddress;
            }

            // ลักษณะประชากร (Box 7-10)
            $marryName = '';
            if (! empty($patient?->marrystatus) && Schema::connection('hosxp')->hasTable('marrystatus')) {
                $marryName = trim((string) ($conn->table('marrystatus')->where('code', $patient->marrystatus)->value('name') ?? ''));
            }
            $occName = '';
            if (! empty($patient?->occupation) && Schema::connection('hosxp')->hasTable('occupation')) {
                $occName = trim((string) ($conn->table('occupation')->where('occupation', $patient->occupation)->value('name') ?? ''));
            }
            $natName = '';
            if (! empty($patient?->nationality) && Schema::connection('hosxp')->hasTable('nationality')) {
                $natName = trim((string) ($conn->table('nationality')->where('nationality', $patient->nationality)->value('name') ?? ''));
            }
            $citName = '';
            if (! empty($patient?->citizenship) && Schema::connection('hosxp')->hasTable('nationality')) {
                $citName = trim((string) ($conn->table('nationality')->where('nationality', $patient->citizenship)->value('name') ?? ''));
            }
            $relName = '';
            if (! empty($patient?->religion) && Schema::connection('hosxp')->hasTable('religion')) {
                $relName = trim((string) ($conn->table('religion')->where('religion', $patient->religion)->value('name') ?? ''));
            }

            // วันเกิด และอายุ ณ วันรับ (Box 11-12)
            $anStat = $an !== '' && Schema::connection('hosxp')->hasTable('an_stat')
                ? $conn->table('an_stat')->where('an', $an)->first()
                : null;

            $ageY = 0;
            $ageM = 0;
            $ageD = 0;
            if ($anStat && ($anStat->age_y !== null || $anStat->age_m !== null || $anStat->age_d !== null)) {
                $ageY = (int) ($anStat->age_y ?? 0);
                $ageM = (int) ($anStat->age_m ?? 0);
                $ageD = (int) ($anStat->age_d ?? 0);
            } elseif (! empty($patient?->birthday) && $patient->birthday !== '0000-00-00') {
                try {
                    $birth = Carbon::parse($patient->birthday);
                    $admit = $admitRaw && $admitRaw !== '0000-00-00' ? Carbon::parse($admitRaw) : Carbon::now();
                    $diff = $birth->diff($admit);
                    $ageY = (int) $diff->y;
                    $ageM = (int) $diff->m;
                    $ageD = (int) $diff->d;
                } catch (\Throwable $e) {
                    $ageY = (int) $this->calculateAge($patient?->birthday, $admitRaw);
                }
            }

            // สูติศาสตร์และทารกแรกเกิด (Box 13-17)
            $gravidity = (int) ($ipt?->gravidity ?? 0);
            $parity = (int) ($ipt?->parity ?? 0);
            $livingChildren = (int) ($ipt?->living_children ?? 0);
            $newbornCondition = '';
            $birthWeight = '';
            if ($an !== '' && Schema::connection('hosxp')->hasTable('ipt_newborn')) {
                $nb = $conn->table('ipt_newborn')->where('an', $an)->first();
                if ($nb) {
                    $birthWeight = ! empty($nb->birth_weight) ? (string) $nb->birth_weight : '';
                    $newbornCondition = trim((string) ($nb->birthcondition1 ?? ($nb->note ?? '')));
                }
            }

            // หอผู้ป่วย, แผนก, วันนอน (Box 18-21)
            $wardCode = (string) ($ipt?->ward ?? '');
            $wardName = '';
            if ($wardCode !== '') {
                $wardName = $conn->table('ward')->where('ward', $wardCode)->value('name') ?? $wardCode;
            }
            $deptName = '';
            if (! empty($ipt?->spclty) && Schema::connection('hosxp')->hasTable('spclty')) {
                $deptName = $conn->table('spclty')->where('spclty', $ipt->spclty)->value('name') ?? '';
            }
            if (! $deptName && $ovst?->main_dep && Schema::connection('hosxp')->hasTable('kskdepartment')) {
                $deptName = $conn->table('kskdepartment')->where('depcode', $ovst->main_dep)->value('department') ?? '';
            }

            // จำนวนวันนอน (Length of stay)
            $los = 0;
            if ($anStat && isset($anStat->los) && $anStat->los !== null) {
                $los = (int) $anStat->los;
            } elseif ($admitRaw && $admitRaw !== '0000-00-00') {
                try {
                    $admitC = Carbon::parse($admitRaw);
                    $dcC = $dchRaw && $dchRaw !== '0000-00-00' ? Carbon::parse($dchRaw) : Carbon::now();
                    $los = max(1, (int) $admitC->diffInDays($dcC));
                } catch (\Throwable $e) {
                    $los = 1;
                }
            }

            $pttypeCode = $ipt?->pttype ?: ($ovst?->pttype ?: null);
            $pttypeName = $pttypeCode
                ? ($conn->table('pttype')->where('pttype', $pttypeCode)->value('name') ?? $pttypeCode)
                : '';

            // การวินิจฉัยโรค (Box 22)
            $pDiag = ''; $pIcd = '';
            $cDiags = []; $cIcds = [];
            $cpDiags = []; $cpIcds = [];
            $oDiags = []; $oIcds = [];
            $eDiags = []; $eIcds = [];

            if ($an !== '' && Schema::connection('hosxp')->hasTable('iptdiag')) {
                $diags = $conn->table('iptdiag as d')
                    ->leftJoin('icd101 as icd', 'icd.code', '=', 'd.icd10')
                    ->where('d.an', $an)
                    ->orderBy('d.diagtype')
                    ->select(['d.icd10', 'd.diagtype', 'icd.name as icd_name', 'icd.tname as icd_tname'])
                    ->get();

                foreach ($diags as $d) {
                    $diagDesc = trim((string) ($d->icd_name ?: ($d->icd_tname ?: '')));
                    $code = trim((string) ($d->icd10 ?? ''));
                    switch ((string) $d->diagtype) {
                        case '1':
                            if ($pDiag === '') {
                                $pDiag = $diagDesc;
                                $pIcd = $code;
                            }
                            break;
                        case '2':
                            if ($diagDesc !== '') $cDiags[] = $diagDesc;
                            if ($code !== '') $cIcds[] = $code;
                            break;
                        case '3':
                            if ($diagDesc !== '') $cpDiags[] = $diagDesc;
                            if ($code !== '') $cpIcds[] = $code;
                            break;
                        case '4':
                            if ($diagDesc !== '') $oDiags[] = $diagDesc;
                            if ($code !== '') $oIcds[] = $code;
                            break;
                        case '5':
                            if ($diagDesc !== '') $eDiags[] = $diagDesc;
                            if ($code !== '') $eIcds[] = $code;
                            break;
                    }
                }
            }

            if ($pDiag === '' && ! empty($ipt?->provision_dx)) {
                $pDiag = trim((string) $ipt->provision_dx);
            }
            if ($pDiag === '' && ! empty($ipt?->prediag)) {
                $pDiag = trim((string) $ipt->prediag);
            }

            // หัตถการผ่าตัด (Box 23)
            $operations = [];
            if ($an !== '' && Schema::connection('hosxp')->hasTable('iptoprt')) {
                $opQuery = $conn->table('iptoprt as op')->where('op.an', $an);
                $hasIcd9 = Schema::connection('hosxp')->hasTable('icd9cm1');
                $hasIoc = Schema::connection('hosxp')->hasTable('ipt_oper_code');

                if ($hasIcd9) {
                    $opQuery->leftJoin('icd9cm1 as i9', 'i9.code', '=', 'op.icd9');
                }
                if ($hasIoc) {
                    $opQuery->leftJoin('ipt_oper_code as ioc', function ($join) {
                        $join->on('ioc.icd9cm', '=', 'op.icd9')
                            ->orOn('ioc.icode', '=', 'op.icode');
                    });
                }

                $selects = ['op.icd9', 'op.opdate', 'op.optime', 'op.enddate', 'op.endtime', 'op.oper_note_text'];
                if ($hasIcd9) {
                    $selects[] = 'i9.name as i9_name';
                }
                if ($hasIoc) {
                    $selects[] = 'ioc.name as ioc_name';
                }

                $opQuery->select($selects);

                foreach ($opQuery->orderBy('op.opdate')->limit(10)->get() as $op) {
                    $rawName = $op->oper_note_text ?: (($op->ioc_name ?? null) ?: (($op->i9_name ?? null) ?: ''));
                    // สกัดเฉพาะชื่อหัตถการ ตัดรหัสตัวเลขออก เช่น "O2 sat 52441" -> "O2 sat"
                    $cleanName = trim(preg_replace('/\b[0-9]{4,7}\b/', '', (string) $rawName));
                    if ($cleanName !== '') {
                        $operations[] = [
                            'procedure' => $cleanName,
                            'icd9' => '',
                            'date' => $this->formatThaiDate($op->opdate ?? null),
                            'time_in' => ! empty($op->optime) ? substr((string) $op->optime, 0, 5) : '',
                            'time_out' => ! empty($op->endtime) ? substr((string) $op->endtime, 0, 5) : '',
                        ];
                    }
                }
            }

            // Non-OR procedure (Box 24)
            $hasTracheostomy = false;
            $hasRespSupport = false;
            $otherNonOr = '';

            // สถานะ & ประเภทการจำหน่าย (Box 25-26)
            $dcStatus = ! empty($ipt?->dchstts) ? (string) $ipt->dchstts : '';
            $dcType = ! empty($ipt?->dchtype) ? (string) $ipt->dchtype : '';
            $referHospName = '';
            if (! empty($ipt?->rfrolct) && Schema::connection('hosxp')->hasTable('hospcode')) {
                $referHospName = (string) ($conn->table('hospcode')->where('hospcode', $ipt->rfrolct)->value('name') ?? $ipt->rfrolct);
            }

            // แพทย์ผู้รักษา (Attending Physician)
            $doctorName = '';
            $doctorLicense = '';
            $docCode = $ipt?->incharge_doctor ?: ($ipt?->dch_doctor ?: ($ipt?->admdoctor ?: ($ovst?->doctor ?: null)));
            if ($docCode) {
                $docRow = $conn->table('doctor')->where('code', $docCode)->first();
                $doctorName = trim((string) ($docRow?->name ?? ''));
                $doctorLicense = trim((string) ($docRow?->licenseno ?? ''));
            }

            return [
                'hospital_name' => config('department_data.hospital_name', 'โรงพยาบาลค่ายสุรสิงหนาท'),
                'an' => $an,
                'id_no' => (string) ($patient?->cid ?? ''),
                'hn' => $hn,
                'vn' => $vn,
                'patient_name' => $fullName,
                'patient_address' => $patientAddress,
                'hometell' => (string) ($patient?->hometel ?? ''),
                'person_name' => $informName,
                'person_relation' => $informRelation,
                'person_address' => $informAddr,
                'person_tel' => $informTel,
                'sex' => $gender,
                'marry_status' => $marryName ?: 'โสด',
                'occupation' => $occName ?: 'ไม่ระบุ',
                'ethnic_group' => $citName ?: 'ไทย',
                'nationality' => $natName ?: 'ไทย',
                'religion' => $relName ?: 'พุทธ',
                'dob' => $this->formatThaiDate($patient?->birthday ?? null),
                'age_years' => $ageY,
                'age_months' => $ageM,
                'age_days' => $ageD,
                'gravidity' => $gravidity,
                'parity' => $parity,
                'living_children' => $livingChildren,
                'condition_of_child' => $newbornCondition,
                'birthweight' => $birthWeight,
                'ward_code' => $wardCode,
                'ward_name' => $wardName,
                'department' => $deptName ?: 'ทั่วไป',
                'admit_date' => $this->formatThaiDate($admitRaw),
                'admit_time' => $admitTime ? substr((string) $admitTime, 0, 5) : '',
                'admit_datetime_full' => $admitRaw ? Carbon::parse($admitRaw)->format('d-m-Y') . ($admitTime ? ' ' . substr((string) $admitTime, 0, 8) : '') : '',
                'dc_date' => $hasDch ? $this->formatThaiDate($dchRaw) : '',
                'dc_time' => ($hasDch && $dchTime) ? substr((string) $dchTime, 0, 5) : '',
                'length_of_stay' => $los,
                'pttype' => $pttypeName,
                'principal_diagnosis' => $pDiag,
                'principal_icd' => $pIcd,
                'comorbidity' => implode("\n", $cDiags),
                'comorbidity_icd' => implode(', ', $cIcds),
                'complication' => implode("\n", $cpDiags),
                'complication_icd' => implode(', ', $cpIcds),
                'other_diagnosis' => implode("\n", $oDiags),
                'other_icd' => implode(', ', $oIcds),
                'external_cause' => implode("\n", $eDiags),
                'external_cause_icd' => implode(', ', $eIcds),
                'coder_name' => '',
                'operations' => $operations,
                'tracheostomy' => $hasTracheostomy,
                'respiratory_support' => $hasRespSupport,
                'other_non_or' => $otherNonOr,
                'dc_status' => $dcStatus,
                'dc_type' => $dcType,
                'refer_hospital' => $referHospName,
                'attending_physician' => $doctorName,
                'doctor_license' => $doctorLicense,
                'approved_by' => '',
            ];
        } catch (\Throwable $e) {
            Log::error('IpdHosxpService getInpatientSummaryPrefill error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * คำนวณอายุเป็นจำนวนปีบริบูรณ์
     */
    private function calculateAge(?string $birthday, ?string $asOfDate = null): string
    {
        if (empty($birthday) || $birthday === '0000-00-00') {
            return '';
        }

        try {
            $birth = Carbon::parse($birthday);
            $target = $asOfDate && $asOfDate !== '0000-00-00' ? Carbon::parse($asOfDate) : Carbon::now();
            return (string) ((int) $birth->diffInYears($target));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * แปลงรูปแบบวันที่เป็น วว/ดด/ปปปป (พ.ศ.)
     */
    public function formatThaiDate(?string $date): string
    {
        if (empty($date) || $date === '0000-00-00') {
            return '';
        }

        try {
            $c = Carbon::parse($date);
            $thaiYear = $c->year + 543;
            return sprintf('%02d/%02d/%04d', $c->day, $c->month, $thaiYear);
        } catch (\Throwable $e) {
            return (string) $date;
        }
    }

    /**
     * ดึงรายชื่อแพทย์จากตาราง doctor ใน HOSxP โดยกรองเฉพาะที่มีเลขใบอนุญาต (licenseno)
     *
     * @return array<int, array{code: string, name: string, licenseno: string, active: string, label: string}>
     */
    public function getDoctorsWithLicense(?string $search = null, int $limit = 150): array
    {
        try {
            $conn = DB::connection('hosxp');
            $query = $conn->table('doctor')
                ->where('position_id', '1')
                ->whereNotNull('licenseno')
                ->where('licenseno', '<>', '')
                ->whereRaw("TRIM(licenseno) <> ''");

            // กรองสถานะ active (เฉพาะแพทย์ที่ยังปฏิบัติงาน หรือไม่ระบุ)
            $query->where(function ($q) {
                $q->whereNull('active')->orWhere('active', 'Y');
            });

            if (!empty($search)) {
                $search = trim($search);
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('licenseno', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%")
                      ->orWhere('fname', 'like', "%{$search}%")
                      ->orWhere('lname', 'like', "%{$search}%");
                });
            }

            $rows = $query->select([
                'code',
                'name',
                'licenseno',
                'active',
                'pname',
                'fname',
                'lname',
            ])
            ->orderBy('name', 'asc')
            ->limit($limit)
            ->get();

            return $rows->map(function ($row) {
                $displayName = trim($row->name ?: (($row->pname ?? '') . ($row->fname ?? '') . ' ' . ($row->lname ?? '')));
                $license = trim((string) ($row->licenseno ?? ''));

                return [
                    'code' => (string) $row->code,
                    'name' => $displayName,
                    'licenseno' => $license,
                    'active' => (string) ($row->active ?? 'Y'),
                    'label' => $license !== '' ? "{$displayName} ({$license})" : $displayName,
                ];
            })->values()->all();

        } catch (\Throwable $e) {
            Log::error('IpdHosxpService getDoctorsWithLicense error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * ตรวจสอบสถานะการจำหน่ายล่าสุดจาก HOSxP (ตาราง ipt) สำหรับชุดเลข AN (Read-Only)
     *
     * @param  array<int, string|null>  $ans
     * @return array<string, array{an: string, regdate: string|null, dchdate: string|null, is_discharged: bool, ward_name: string|null}>
     */
    public function getAdmissionStatusesByAn(array $ans): array
    {
        $cleanAns = collect($ans)
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (count($cleanAns) === 0) {
            return [];
        }

        try {
            $rows = DB::connection('hosxp')
                ->table('ipt as i')
                ->leftJoin('ward as w', 'w.ward', '=', 'i.ward')
                ->whereIn('i.an', $cleanAns)
                ->select(['i.an', 'i.regdate', 'i.dchdate', 'w.name as ward_name'])
                ->get();

            $map = [];
            foreach ($rows as $row) {
                $dchDate = trim((string) ($row->dchdate ?? ''));
                $isDischarged = $dchDate !== '' && $dchDate !== '0000-00-00';
                $map[(string) $row->an] = [
                    'an' => (string) $row->an,
                    'regdate' => $row->regdate ? (string) $row->regdate : null,
                    'dchdate' => $isDischarged ? $dchDate : null,
                    'dchdate_thai' => $isDischarged ? $this->formatThaiDate($dchDate) : null,
                    'is_discharged' => $isDischarged,
                    'ward_name' => $row->ward_name ? (string) $row->ward_name : null,
                ];
            }

            return $map;
        } catch (\Throwable $e) {
            Log::warning('IpdHosxpService getAdmissionStatusesByAn error: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * ตรวจสอบสถานะการจำหน่ายจาก HOSxP รองรับทั้งเคสที่มี AN และเคสเก่าที่มีเฉพาะ HN + วันที่ Admit
     *
     * @param  array<int, array{key: string, an?: string|null, hn?: string|null, admit_date?: string|null}>  $items
     * @return array<string, array{an: string|null, regdate: string|null, dchdate: string|null, is_discharged: bool, ward_name: string|null}>
     */
    public function resolveStatusesForItems(array $items): array
    {
        if (count($items) === 0) {
            return [];
        }

        $ans = [];
        $hns = [];
        foreach ($items as $item) {
            $an = trim((string) ($item['an'] ?? ''));
            $hn = trim((string) ($item['hn'] ?? ''));
            if ($an !== '') {
                $ans[] = $an;
            } elseif ($hn !== '') {
                $hns[] = $hn;
                if (ctype_digit($hn)) {
                    $hns[] = str_pad($hn, 9, '0', STR_PAD_LEFT);
                    $hns[] = ltrim($hn, '0') ?: $hn;
                }
            }
        }

        $byAn = $this->getAdmissionStatusesByAn($ans);
        $byHn = [];

        $cleanHns = array_values(array_unique(array_filter($hns)));
        if (count($cleanHns) > 0) {
            try {
                $hnRows = DB::connection('hosxp')
                    ->table('ipt as i')
                    ->leftJoin('ward as w', 'w.ward', '=', 'i.ward')
                    ->whereIn('i.hn', $cleanHns)
                    ->orderByDesc('i.regdate')
                    ->get(['i.an', 'i.hn', 'i.regdate', 'i.dchdate', 'w.name as ward_name']);

                foreach ($hnRows as $row) {
                    $dchDate = trim((string) ($row->dchdate ?? ''));
                    $isDischarged = $dchDate !== '' && $dchDate !== '0000-00-00';
                    $entry = [
                        'an' => (string) $row->an,
                        'regdate' => $row->regdate ? (string) $row->regdate : null,
                        'dchdate' => $isDischarged ? $dchDate : null,
                        'dchdate_thai' => $isDischarged ? $this->formatThaiDate($dchDate) : null,
                        'is_discharged' => $isDischarged,
                        'ward_name' => $row->ward_name ? (string) $row->ward_name : null,
                    ];
                    $rawHn = (string) $row->hn;
                    $normHn = ltrim($rawHn, '0') ?: $rawHn;
                    $byHn[$rawHn][] = $entry;
                    if ($normHn !== $rawHn) {
                        $byHn[$normHn][] = $entry;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('IpdHosxpService resolveStatusesForItems by HN error: ' . $e->getMessage());
            }
        }

        $resolved = [];
        foreach ($items as $item) {
            $key = (string) $item['key'];
            $an = trim((string) ($item['an'] ?? ''));
            $hn = trim((string) ($item['hn'] ?? ''));

            if ($an !== '' && isset($byAn[$an])) {
                $resolved[$key] = $byAn[$an];
                continue;
            }

            if ($hn !== '') {
                $normHn = ltrim($hn, '0') ?: $hn;
                $candidates = $byHn[$hn] ?? $byHn[$normHn] ?? [];
                if (count($candidates) > 0) {
                    $isoAdmit = $this->parseDateToIso($item['admit_date'] ?? null);
                    $chosen = $candidates[0];
                    if ($isoAdmit) {
                        foreach ($candidates as $cand) {
                            if ($cand['regdate'] === $isoAdmit) {
                                $chosen = $cand;
                                break;
                            }
                        }
                    }
                    $resolved[$key] = $chosen;
                }
            }
        }

        return $resolved;
    }

    public function normalizeHn(?string $hn): string
    {
        $clean = trim((string) $hn);
        if ($clean === '') {
            return '';
        }

        return ltrim($clean, '0') ?: $clean;
    }

    public function normalizeDateToIso(?string $value): ?string
    {
        return $this->parseDateToIso($value);
    }

    private function parseDateToIso(?string $value): ?string
    {
        $v = trim((string) $value);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            $y = (int) $m[1];
            if ($y > 2400) {
                $y -= 543;
            }

            return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $v, $m)) {
            $y = (int) $m[3];
            if ($y > 2400) {
                $y -= 543;
            }

            return sprintf('%04d-%02d-%02d', $y, (int) $m[2], (int) $m[1]);
        }

        return null;
    }
}
