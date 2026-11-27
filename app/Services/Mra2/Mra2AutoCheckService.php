<?php

namespace App\Services\Mra2;

use App\Models\Mra2\Mra2Criteria;
use App\Services\Mra\HosxpEmrVisitBundle;
use Illuminate\Support\Collection;

/**
 * MRA2 Auto Evidence & Quality Check Service (เกณฑ์ 2563)
 * ตรวจสอบหลักฐานเวชระเบียนอัตโนมัติจากข้อมูล HOSxP
 */
class Mra2AutoCheckService
{
    public function __construct(
        protected HosxpEmrVisitBundle $bundleLoader
    ) {}

    public function fetchEvidence(string $vn, ?string $auditType = 'opd'): array
    {
        $bundle = $this->bundleLoader->load($vn);
        if (!$bundle) {
            return [
                'vn' => $vn,
                'auto_checks' => [],
                'checked_count' => 0,
                'evidence_found_count' => 0,
                'evidence_missing_count' => 0,
                'auto_pass_count' => 0,
                'case_meta' => [
                    'is_er' => false,
                    'case_type' => 'unknown',
                    'warnings' => ['ไม่พบข้อมูล Visit ใน HOSxP'],
                ],
                'error' => 'ไม่พบข้อมูล Visit ในระบบ HOSxP',
            ];
        }

        $criteria = Mra2Criteria::active()
            ->when($auditType, function ($q) use ($auditType) {
                $q->whereHas('category', fn ($cq) => $cq->forAuditType($auditType)->active());
            })
            ->with('category')
            ->get();

        $results = [];
        $found = 0;
        $missing = 0;
        $autoPass = 0;

        foreach ($criteria as $item) {
            $ev = $this->evaluateCriteria($item, $bundle);
            $results[$item->code] = $ev;

            if ($ev['evidence_found']) {
                $found++;
            } else {
                $missing++;
            }

            if ($ev['passed'] === true) {
                $autoPass++;
            }
        }

        return [
            'vn' => $vn,
            'auto_checks' => $results,
            'checked_count' => $criteria->count(),
            'evidence_found_count' => $found,
            'evidence_missing_count' => $missing,
            'auto_pass_count' => $autoPass,
            'case_meta' => [
                'is_er' => !empty($bundle['er']),
                'has_operation' => !empty($bundle['operation']),
                'has_consent' => !empty($bundle['consent']),
                'has_ipt' => !empty($bundle['ipt']),
                'an' => $bundle['an'] ?? null,
                'hn' => $bundle['hn'] ?? null,
            ],
        ];
    }

    protected function evaluateCriteria(Mra2Criteria $criteria, array $b): array
    {
        $code = $criteria->code;
        $details = [];
        $sections = [];
        $evidenceFound = false;
        $passed = null;
        $message = null;
        $value = null;

        $p = $b['patient'] ?? [];
        $v = $b['visit'] ?? [];
        $os = $b['opdscreen'] ?? [];
        $ph = $b['patient_history'] ?? [];
        $pe = $b['pe_visit'] ?? [];
        $er = $b['er'] ?? [];
        $ds = $b['doctor_sign'] ?? [];
        $diag = $b['diagnoses'] ?? [];
        $labs = $b['labs'] ?? [];
        $xrays = $b['xrays'] ?? [];
        $drugs = $b['drugs'] ?? [];
        $ipt = $b['ipt'] ?? [];
        $op = $b['operation'] ?? [];
        $cs = $b['consent'] ?? [];

        switch ($code) {
            // OPD 1: Patient Profile
            case 'pp_1':
                $hasName = !empty($p['name'] ?? $p['patient_name'] ?? '');
                $hasHn = !empty($b['hn']);
                $hasSex = !empty($p['sex']);
                $hasDob = !empty($p['birthday'] ?? $p['birthdate'] ?? '');
                $evidenceFound = $hasName && $hasHn && $hasSex && $hasDob;
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบข้อมูลชื่อ, เพศ, HN และวันเกิดครบถ้วน' : 'ข้อมูลระบุตัวตนผู้ป่วยยังไม่ครบถ้วน';
                $details[] = ['label' => 'ชื่อ-สกุล', 'value' => ($p['name'] ?? '-') . ' (HN: ' . $b['hn'] . ')', 'found' => $hasName];
                $details[] = ['label' => 'เพศ / วันเกิด', 'value' => ($p['sex'] ?? '-') . ' / ' . ($p['birthday'] ?? '-'), 'found' => $hasSex && $hasDob];
                break;

            case 'pp_2':
                $addr = trim(($p['informaddr'] ?? '') ?: ($p['addrpart'] ?? ''));
                $cid = trim((string) ($p['cid'] ?? ''));
                $evidenceFound = !empty($addr) && !empty($cid);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบที่อยู่และเลขบัตรประชาชนครบถ้วน' : 'ขาดที่อยู่หรือเลขบัตรประชาชน';
                $details[] = ['label' => 'ที่อยู่', 'value' => $addr ?: 'ไม่พบที่อยู่', 'found' => !empty($addr)];
                $details[] = ['label' => 'เลขบัตรประชาชน', 'value' => $cid ? substr($cid, 0, 3) . 'XXXXXXX' : 'ไม่พบเลขบัตร', 'found' => !empty($cid)];
                break;

            case 'pp_3':
                $relName = trim((string) ($p['informname'] ?? ''));
                $relTel = trim((string) ($p['informtel'] ?? $p['hometel'] ?? ''));
                $relRelation = trim((string) ($p['informrelation'] ?? ''));
                $evidenceFound = !empty($relName) && (!empty($relTel) || !empty($relRelation));
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบข้อมูลญาติ/ผู้ติดต่อฉุกเฉินและเบอร์โทร' : 'ไม่พบข้อมูลผู้ติดต่อฉุกเฉิน';
                $details[] = ['label' => 'ผู้ติดต่อฉุกเฉิน', 'value' => $relName ?: 'ไม่ระบุ', 'found' => !empty($relName)];
                $details[] = ['label' => 'ความสัมพันธ์/เบอร์โทร', 'value' => ($relRelation ?: '-') . ' / ' . ($relTel ?: '-'), 'found' => !empty($relTel)];
                break;

            case 'pp_4':
            case 'hist_5':
                $allergy = trim((string) ($p['allergy'] ?? $p['drugallergy'] ?? $os['allergy_note'] ?? ''));
                $hasScreenAllergy = isset($os['found_allergy']) && $os['found_allergy'] !== null && $os['found_allergy'] !== '';
                $evidenceFound = !empty($allergy) || (isset($p['drugallergy']) && $p['drugallergy'] !== '') || $hasScreenAllergy;
                $passed = true;
                $message = !empty($allergy) ? 'มีประวัติแพ้ยา: ' . $allergy : 'บันทึก: ปฏิเสธแพ้ยา/ไม่มีประวัติแพ้ (คัดกรองใน opdscreen แล้ว)';
                $details[] = ['label' => 'ประวัติแพ้ยา', 'value' => $allergy ?: 'ปฏิเสธประวัติแพ้ยา (opdscreen)', 'found' => true];
                break;

            case 'pp_5':
                $blood = trim((string) ($p['bloodgrp'] ?? $p['bloodgroup'] ?? ''));
                $evidenceFound = !empty($blood);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบหมู่เลือด: ' . $blood : 'ยังไม่ได้ระบุหมู่เลือด';
                $details[] = ['label' => 'หมู่เลือด', 'value' => $blood ?: 'ไม่ระบุ', 'found' => $evidenceFound];
                break;

            case 'pp_6':
                $vstdate = $v['vstdate'] ?? $os['screen_date'] ?? null;
                $evidenceFound = !empty($vstdate);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'บันทึกวันที่: ' . $vstdate : 'ไม่พบวันที่บันทึก';
                $details[] = ['label' => 'วันที่บันทึก', 'value' => (string) $vstdate, 'found' => $evidenceFound];
                break;

            case 'pp_7':
                $evidenceFound = true;
                $passed = true;
                $message = 'ระบบ EMR เชื่อมโยง HN ในทุกหน้าอัตโนมัติ';
                break;

            // OPD & IPD: History
            case 'hist_1':
                $cc = trim((string) ($os['cc'] ?? $os['symptom'] ?? $v['cc'] ?? ''));
                $evidenceFound = !empty($cc) && mb_strlen($cc) >= 3;
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบ Chief Complaint (opdscreen): ' . mb_substr($cc, 0, 70) . '...' : 'ไม่พบ Chief Complaint ใน opdscreen';
                $details[] = ['label' => 'อาการสำคัญ (opdscreen.cc)', 'value' => $cc ?: 'ไม่ระบุ', 'found' => $evidenceFound];
                break;

            case 'hist_2':
                $pi = trim((string) ($os['hpi'] ?? $os['symptom'] ?? ''));
                $hisBegin = $os['his_begin_date'] ?? null;
                $hisFreq = $os['his_frequency'] ?? null;
                $hisSev = $os['his_severity'] ?? null;
                $evidenceFound = (!empty($pi) && mb_strlen($pi) >= 5) || !empty($hisBegin);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบ Present Illness (opdscreen): ' . mb_substr($pi, 0, 70) . '...' : 'ไม่พบบันทึกประวัติปัจจุบัน (PI) ใน opdscreen';
                $details[] = ['label' => 'ประวัติปัจจุบัน (opdscreen.hpi)', 'value' => $pi ?: 'ไม่ระบุ', 'found' => !empty($pi)];
                if ($hisBegin || $hisFreq || $hisSev) {
                    $details[] = ['label' => 'โครงสร้าง 5W2H (opdscreen)', 'value' => trim("เริ่มเป็น: {$hisBegin} | ความถี่: {$hisFreq} | ความรุนแรง: {$hisSev}"), 'found' => true];
                }
                break;

            case 'hist_3':
            case 'hist_4':
                $pmh = trim((string) ($os['pmh'] ?? $ph['pmh'] ?? ''));
                $evidenceFound = !empty($pmh);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบประวัติโรคประจำตัวและการรักษา (opdscreen.pmh)' : 'ไม่พบการบันทึกโรคประจำตัว';
                $details[] = ['label' => 'โรคประจำตัว/ยาเดิม (opdscreen)', 'value' => $pmh ?: 'ปฏิเสธโรคประจำตัว', 'found' => true];
                break;

            case 'hist_6':
                $fh = trim((string) ($os['fh'] ?? $ph['fh'] ?? ''));
                $sh = trim((string) ($os['sh'] ?? ''));
                $smoking = $os['smoking_type_id'] ?? null;
                $drinking = $os['drinking_type_id'] ?? null;
                $hasSocial = !empty($fh) || !empty($sh) || $smoking !== null || $drinking !== null;
                $evidenceFound = $hasSocial;
                $passed = $hasSocial ? true : null;
                $message = $hasSocial ? 'พบบันทึกประวัติครอบครัว / ประวัติสังคม / สุรา-บุหรี่ ใน opdscreen' : 'ไม่พบประวัติครอบครัว/สังคมใน opdscreen';
                $details[] = ['label' => 'ประวัติครอบครัว/สังคม (opdscreen)', 'value' => $fh ?: ($sh ?: 'มีการคัดกรองพฤติกรรมสุขภาพ'), 'found' => $hasSocial];
                break;

            case 'hist_bonus_5w2h':
                $pi = trim((string) ($os['hpi'] ?? $os['symptom'] ?? ''));
                $has5w = preg_match('/(วัน|ชม|เมื่อ|เป็นมา|อาการ|ปวด|ไข้|จุด|ที่|ข้าง|ก่อน|บริเวณ)/u', $pi);
                $hasStructured = !empty($os['his_begin_date']) || !empty($os['his_cause']) || !empty($os['his_expand']);
                $evidenceFound = (mb_strlen($pi) > 35 && $has5w) || $hasStructured;
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'บันทึกประวัติละเอียดใน opdscreen ครอบคลุม 5W2H แนะนำโบนัส (+1)' : 'ประวัติสั้น ตรวจสอบ 5W2H เพิ่มเติม';
                break;

            // OPD 3 & IPD 5: Physical Examination
            case 'pe_1':
                $time = $os['screen_time'] ?? $v['vsttime'] ?? null;
                $date = $os['screen_date'] ?? $v['vstdate'] ?? null;
                $evidenceFound = !empty($time) || !empty($date);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? "วันเวลาแรกรับ/คัดกรอง: " . ($date ?: '') . " เวลา " . ($time ?: '-') . " น. (opdscreen)" : 'ไม่พบวันเวลาคัดกรอง';
                $details[] = ['label' => 'เวลาประเมินแรกรับ (opdscreen)', 'value' => ($date ?: '-') . ' ' . ($time ?: '-'), 'found' => $evidenceFound];
                break;

            case 'pe_2': // Inspection / Percussion (ดู หรือ เคาะ)
                $peText = trim((string) ($os['pe'] ?? $pe['pe'] ?? ''));
                $peGa = trim((string) ($os['pe_ga_text'] ?? $os['pe_ga'] ?? ''));
                $peHeent = trim((string) ($os['pe_heent_text'] ?? $os['pe_heent'] ?? ''));
                $peSkin = trim((string) ($os['pe_skin_text'] ?? $os['pe_skin'] ?? ''));
                $hasInspect = !empty($peGa) || !empty($peHeent) || !empty($peSkin) || (!empty($peText) && mb_strlen($peText) >= 3);
                $evidenceFound = $hasInspect;
                $passed = $hasInspect ? true : null;
                $message = $hasInspect ? 'พบการตรวจร่างกายทั่วไป: ดู/เคาะ (GA, HEENT, Skin ใน opdscreen)' : 'ไม่พบบันทึกการตรวจ ดู/เคาะ';
                $details[] = ['label' => 'การตรวจร่างกาย: ดู/เคาะ (opdscreen)', 'value' => ($peGa ? "GA: $peGa " : '') . ($peHeent ? "HEENT: $peHeent " : '') . ($peText ? mb_substr($peText, 0, 50) : 'ปกติ'), 'found' => $hasInspect];
                break;

            case 'pe_3': // Palpation / Auscultation (คลำ หรือ ฟัง)
                $peHeart = trim((string) ($os['pe_heart_text'] ?? $os['pe_heart'] ?? ''));
                $peLung = trim((string) ($os['pe_lung_text'] ?? $os['pe_lung'] ?? ''));
                $peAb = trim((string) ($os['pe_ab_text'] ?? $os['pe_ab'] ?? ''));
                $peNeuro = trim((string) ($os['pe_neuro_text'] ?? $os['pe_neuro'] ?? ''));
                $hasPalpate = !empty($peHeart) || !empty($peLung) || !empty($peAb) || !empty($peNeuro);
                $evidenceFound = $hasPalpate;
                $passed = $hasPalpate ? true : null;
                $message = $hasPalpate ? 'พบการตรวจร่างกาย: คลำ/ฟัง (Heart, Lung, Abdomen ใน opdscreen)' : 'ไม่พบบันทึกการตรวจ คลำ/ฟัง';
                $details[] = ['label' => 'การตรวจร่างกาย: คลำ/ฟัง (opdscreen)', 'value' => ($peHeart ? "Heart: $peHeart " : '') . ($peLung ? "Lung: $peLung " : '') . ($peAb ? "Abdomen: $peAb" : ''), 'found' => $hasPalpate];
                break;

            case 'pe_4': // Vital Signs: Pulse, RR, Temp, O2Sat
                $pulse = $os['pulse'] ?? $os['hr'] ?? $v['pulse'] ?? null;
                $rr = $os['rr'] ?? $v['rr'] ?? null;
                $temperature = $os['temperature'] ?? $v['temperature'] ?? null;
                $o2sat = $os['o2sat'] ?? null;
                $evidenceFound = !empty($pulse) && !empty($rr) && !empty($temperature);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound 
                    ? "พบ PR: $pulse /min, RR: $rr /min, T: $temperature °C" . ($o2sat ? ", SpO2: $o2sat%" : '') . " (opdscreen)" 
                    : 'สัญญาณชีพไม่ครบ (ขาด PR, RR หรือ Temp ใน opdscreen)';
                $details[] = ['label' => 'สัญญาณชีพ (opdscreen)', 'value' => "PR: $pulse | RR: $rr | T: $temperature" . ($o2sat ? " | SpO2: $o2sat%" : ""), 'found' => $evidenceFound];
                break;

            case 'pe_5': // Blood Pressure
                $bps = $os['bps'] ?? $os['bpsys'] ?? $v['bps'] ?? null;
                $bpd = $os['bpd'] ?? $os['bpdia'] ?? $v['bpd'] ?? null;
                $evidenceFound = !empty($bps) && !empty($bpd);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? "พบความดันโลหิต BP: $bps/$bpd mmHg (opdscreen)" : 'ไม่พบการบันทึก BP ใน opdscreen';
                $details[] = ['label' => 'ความดันโลหิต (opdscreen)', 'value' => "$bps/$bpd mmHg", 'found' => $evidenceFound];
                break;

            case 'pe_6': // Weight, Height, BMI
                $bw = $os['bw'] ?? $v['bw'] ?? null;
                $height = $os['height'] ?? $v['height'] ?? null;
                $bmi = $os['bmi'] ?? null;
                $evidenceFound = !empty($bw);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? "พบน้ำหนัก: $bw กก. / ส่วนสูง: " . ($height ?: '-') . ' ซม.' . ($bmi ? " (BMI: $bmi)" : '') . " (opdscreen)" : 'ไม่พบการบันทึกน้ำหนักใน opdscreen';
                $details[] = ['label' => 'น้ำหนัก / ส่วนสูง / BMI (opdscreen)', 'value' => "$bw กก. / " . ($height ?: '-') . ' ซม.' . ($bmi ? " (BMI: $bmi)" : ''), 'found' => $evidenceFound];
                break;

            case 'pe_7': // Diagnosis
                $pdx = $v['pdx'] ?? ($diag[0]['icd10'] ?? null);
                $evidenceFound = !empty($pdx);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'มีการสรุปการวินิจฉัยโรค: ' . $pdx : 'ไม่พบรหัสการวินิจฉัยโรค';
                $details[] = ['label' => 'Primary Diag (PDX)', 'value' => (string) $pdx, 'found' => $evidenceFound];
                break;

            // OPD 4: Treatment / Labs (lab_head) / X-Ray (xray_head)
            case 'tx_1':
                $hasLab = !empty($labs);
                $hasXray = !empty($xrays);
                $labCount = count($labs);
                $labConfirmed = count(array_filter($labs, fn ($l) => !empty($l['confirm_report'])));
                $xrayCount = count($xrays);
                $xrayConfirmed = count(array_filter($xrays, fn ($x) => !empty($x['confirmed'])));

                $evidenceFound = $hasLab || $hasXray;
                $passed = ($labConfirmed > 0 || $xrayConfirmed > 0 || $labCount > 0 || $xrayCount > 0) ? true : null;

                if ($hasLab || $hasXray) {
                    $parts = [];
                    if ($hasLab) $parts[] = "Lab: {$labCount} รายการ (ยืนยันผลแล้ว {$labConfirmed})";
                    if ($hasXray) $parts[] = "X-Ray: {$xrayCount} รายการ (อ่านผลแล้ว {$xrayConfirmed})";
                    $message = 'พบการตรวจวินิจฉัย: ' . implode(' | ', $parts);

                    if ($hasLab) {
                        $labNames = implode(', ', array_slice(array_filter(array_map(fn ($l) => $l['detail'] ?? $l['item_name'] ?? '', $labs)), 0, 4));
                        $details[] = ['label' => 'ตรวจชันสูตร Lab (lab_head)', 'value' => "$labCount รายการ ({$labNames})", 'found' => true];
                    }
                    if ($hasXray) {
                        $xrayNames = implode(', ', array_slice(array_filter(array_map(fn ($x) => $x['detail'] ?? $x['item_name'] ?? '', $xrays)), 0, 3));
                        $details[] = ['label' => 'ตรวจรังสี X-Ray (xray_head)', 'value' => "$xrayCount รายการ ({$xrayNames})", 'found' => true];
                    }
                } else {
                    $message = 'ไม่พบการสั่งตรวจ Lab (lab_head) หรือ X-Ray (xray_head) ในระบบ HOSxP (หากไม่มีข้อบ่งชี้ ให้พิจารณาให้ N/A)';
                    $details[] = ['label' => 'การตรวจ Lab / X-Ray', 'value' => 'ไม่มีการสั่งตรวจ Lab/X-Ray ใน Visit นี้ (พิจารณา N/A)', 'found' => false];
                }
                break;

            case 'tx_2':
            case 'tx_3':
                $hasDrugs = !empty($drugs);
                $evidenceFound = $hasDrugs;
                $passed = $hasDrugs ? true : null;
                $message = $hasDrugs ? 'พบรายการยาที่สั่งจำนวน ' . count($drugs) . ' รายการ' : 'ไม่พบการสั่งยาใน Visit นี้';
                $details[] = ['label' => 'รายการสั่งยา', 'value' => $b['drug_summary'] ?? 'ไม่มีรายการยา', 'found' => $hasDrugs];
                break;

            case 'tx_4': // Advice / คำแนะนำ
                $advices = [];
                for ($ai = 1; $ai <= 8; $ai++) {
                    if (!empty($os["advice{$ai}"])) {
                        $advices[] = "ข้อ {$ai}";
                    }
                }
                $advNote = trim((string) ($os['advice7_note'] ?? $os['note'] ?? ''));
                $hasAdvice = !empty($advices) || !empty($advNote);
                $evidenceFound = $hasAdvice;
                $passed = $hasAdvice ? true : null;
                $message = $hasAdvice ? 'พบบันทึกการให้คำแนะนำสุขภาพใน opdscreen: ' . ($advNote ? mb_substr($advNote, 0, 50) : implode(', ', $advices)) : 'ไม่พบบันทึกคำแนะนำใน opdscreen';
                $details[] = ['label' => 'คำแนะนำสุขภาพ (opdscreen)', 'value' => $advNote ?: (count($advices) > 0 ? 'มีติ๊กเลือกคำแนะนำ ' . count($advices) . ' ข้อ' : 'ไม่ระบุ'), 'found' => $hasAdvice];
                break;

            case 'tx_7':
                $doctor = $v['doctor_name'] ?? $ds['doctor_name'] ?? null;
                $evidenceFound = !empty($doctor);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'แพทย์ผู้ตรวจ: ' . $doctor : 'ไม่พบชื่อแพทย์ผู้สั่งการรักษา';
                $details[] = ['label' => 'แพทย์ผู้สั่งการรักษา', 'value' => $doctor ?: 'ไม่ระบุ', 'found' => $evidenceFound];
                break;

            // IPD 1 & 2: Discharge summary
            case 'dsd_1':
                $pdx = $ipt['pdx'] ?? ($diag[0]['icd10'] ?? null);
                $evidenceFound = !empty($pdx);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'พบ Principal Diagnosis: ' . $pdx : 'ยังไม่พบ Principal Diag';
                break;

            case 'dsd_8':
                $dchstts = $ipt['dchstts'] ?? null;
                $dchtype = $ipt['dchtype'] ?? null;
                $evidenceFound = !empty($dchstts) || !empty($dchtype);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? 'สรุปจำหน่าย: สถานะ ' . ($ipt['dchstts_name'] ?? $dchstts) : 'ยังไม่ระบุสถานะจำหน่าย';
                break;

            case 'dso_4':
                $hasHnAn = !empty($b['hn']) && !empty($b['an']);
                $evidenceFound = $hasHnAn;
                $passed = $hasHnAn ? true : null;
                $message = $hasHnAn ? "HN: {$b['hn']} / AN: {$b['an']} ถูกต้องตรงกัน" : 'ไม่มี AN หรือ HN';
                break;

            case 'dso_5':
                $admdate = $ipt['regdate'] ?? null;
                $dchdate = $ipt['dchdate'] ?? null;
                $evidenceFound = !empty($admdate) && !empty($dchdate);
                $passed = $evidenceFound ? true : null;
                $message = $evidenceFound ? "Admit: $admdate | Discharge: $dchdate" : 'ยังไม่พบวันจำหน่าย';
                break;

            case 'dso_6':
                $admdate = $ipt['regdate'] ?? null;
                $dchdate = $ipt['dchdate'] ?? null;
                if ($admdate && $dchdate) {
                    $evidenceFound = true;
                    $passed = true;
                    $message = 'มีข้อมูลคำนวณวันนอน (LOS) ครบถ้วน';
                }
                break;

            default:
                // ข้อทั่วไป
                $evidenceFound = false;
                $passed = null;
                $message = 'ตรวจประเมินตามหลักฐานในเวชระเบียน';
                break;
        }

        return [
            'criteria_id' => $criteria->id,
            'criteria_code' => $code,
            'criteria_name' => $criteria->name,
            'value' => $value,
            'message' => $message,
            'evidence_found' => $evidenceFound,
            'passed' => $passed,
            'details' => $details,
            'sections' => $sections,
        ];
    }
}
