<?php

namespace App\Services\Hosxp;

use App\Models\HosxpVnAlertLog;
use App\Models\HosxpVnAlertTicket;
use App\Models\HosxpVnScriptRule;
use App\Support\PiiMask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class HosxpVnScriptService
{
    /**
     * การเชื่อมต่อหลักสำหรับระบบจริง (192.168.1.202)
     */
    protected string $connection = 'hosxp';

    /**
     * เปลี่ยน connection หากต้องการสลับเป็น hosxp จริง (192.168.1.202)
     */
    public function setConnection(string $connection): self
    {
        $this->connection = $connection;
        return $this;
    }

    public function getConnectionName(): string
    {
        return $this->connection;
    }

    /**
     * Helper สำหรับแปลง TIS-620 เป็น UTF-8
     */
    public static function toUtf8(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }
        return iconv('TIS-620', 'UTF-8//IGNORE', $text) ?: $text;
    }

    /**
     * ทดสอบการเชื่อมต่อฐานข้อมูล HOSxP (192.168.1.191)
     *
     * @return array<string, mixed>
     */
    public function testConnection(): array
    {
        $start = microtime(true);
        $connConfig = config("database.connections.{$this->connection}", []);
        $host = $connConfig['host'] ?? '192.168.1.191';
        $database = $connConfig['database'] ?? 'hos';

        try {
            $pdo = DB::connection($this->connection)->getPdo();
            $version = $pdo->query('SELECT VERSION()')->fetchColumn();
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            // ตรวจสอบตารางที่ต้องใช้
            $requiredTables = ['ovst', 'patient', 'opdscreen', 'opd_allergy', 'pttype', 'opitemrece', 'drugitems'];
            $tablesStatus = [];
            foreach ($requiredTables as $tbl) {
                try {
                    $exists = DB::connection($this->connection)->table($tbl)->exists();
                    $tablesStatus[$tbl] = ['ok' => true, 'has_data' => $exists];
                } catch (Throwable $e) {
                    $tablesStatus[$tbl] = ['ok' => false, 'error' => $e->getMessage()];
                }
            }

            return [
                'ok' => true,
                'connection' => $this->connection,
                'host' => $host,
                'database' => $database,
                'version' => $version,
                'latency_ms' => $latencyMs,
                'is_read_only' => true,
                'tables' => $tablesStatus,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'connection' => $this->connection,
                'host' => $host,
                'database' => $database,
                'error' => $e->getMessage(),
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }
    }

    /**
     * ดึงตัวอย่าง VN ล่าสุดจาก 192.168.1.191 สำหรับทดสอบ
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSampleVisits(int $limit = 6): array
    {
        try {
            $visits = DB::connection($this->connection)
                ->table('ovst')
                ->leftJoin('patient', 'ovst.hn', '=', 'patient.hn')
                ->leftJoin('pttype', 'ovst.pttype', '=', 'pttype.pttype')
                ->select(
                    'ovst.vn',
                    'ovst.hn',
                    'ovst.vstdate',
                    'ovst.vsttime',
                    'ovst.pttype',
                    'pttype.name as pttype_name',
                    'patient.pname',
                    'patient.fname',
                    'patient.lname',
                    'patient.sex'
                )
                ->orderByDesc('ovst.vstdate')
                ->orderByDesc('ovst.vsttime')
                ->limit($limit)
                ->get();

            return $visits->map(function ($v) {
                $pname = self::toUtf8($v->pname);
                $fname = self::toUtf8($v->fname);
                $lname = self::toUtf8($v->lname);
                $pttypeName = self::toUtf8($v->pttype_name);

                return [
                    'vn' => (string) $v->vn,
                    'hn' => (string) $v->hn,
                    'vstdate' => (string) $v->vstdate,
                    'vsttime' => (string) $v->vsttime,
                    'pttype' => (string) $v->pttype,
                    'pttype_name' => $pttypeName,
                    'patient_name' => PiiMask::name($pname, $fname, $lname),
                ];
            })->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * สแกนและจัดกลุ่ม VN ตามประเภทข้อผิดพลาดและการแจ้งเตือน
     *
     * @return array<string, mixed>
     */
    public function scanAndCategorizeVisits(int $limit = 100): array
    {
        try {
            $latestDate = DB::connection($this->connection)->table('ovst')->max('vstdate');

            $visits = DB::connection($this->connection)
                ->table('ovst')
                ->where('vstdate', $latestDate)
                ->orderByDesc('vsttime')
                ->limit($limit)
                ->pluck('vn');

            $categories = [
                'latest_vstdate' => (string) $latestDate,
                'total_scanned' => count($visits),
                'by_topic' => [
                    'authen_code_missing' => [],
                    'vital_signs_missing' => [],
                    'physical_bmi_missing' => [],
                    'behavior_screen_missing' => [],
                    'chief_complaint_missing' => [],
                    'bp_crisis' => [],
                    'drug_allergy' => [],
                    'complete_no_alert' => [],
                ],
            ];

            foreach ($visits as $vn) {
                $eval = $this->evaluateVn((string) $vn);

                $item = [
                    'vn' => (string) $vn,
                    'patient_name' => $eval['patient_name'] ?? '-',
                    'title' => $eval['title'] ?? '',
                    'quality_score' => $eval['quality_score'] ?? 0,
                    'severity' => $eval['severity'] ?? 'info',
                ];

                $hasAnyIssue = false;

                if (! empty($eval['quality_checklist'])) {
                    foreach ($eval['quality_checklist'] as $chk) {
                        if (! $chk['passed']) {
                            $hasAnyIssue = true;
                            if ($chk['key'] === 'authen_code' && count($categories['by_topic']['authen_code_missing']) < 5) {
                                $categories['by_topic']['authen_code_missing'][] = array_merge($item, ['detail' => $chk['detail']]);
                            } elseif ($chk['key'] === 'vital_signs' && count($categories['by_topic']['vital_signs_missing']) < 5) {
                                $categories['by_topic']['vital_signs_missing'][] = array_merge($item, ['detail' => $chk['detail']]);
                            } elseif ($chk['key'] === 'physical_bmi' && count($categories['by_topic']['physical_bmi_missing']) < 5) {
                                $categories['by_topic']['physical_bmi_missing'][] = array_merge($item, ['detail' => $chk['detail']]);
                            } elseif ($chk['key'] === 'behavior_screen' && count($categories['by_topic']['behavior_screen_missing']) < 5) {
                                $categories['by_topic']['behavior_screen_missing'][] = array_merge($item, ['detail' => $chk['detail']]);
                            } elseif ($chk['key'] === 'chief_complaint' && count($categories['by_topic']['chief_complaint_missing']) < 5) {
                                $categories['by_topic']['chief_complaint_missing'][] = array_merge($item, ['detail' => $chk['detail']]);
                            }
                        }
                    }
                }

                // ตรวจ BP Crisis
                if (! empty($eval['alert_type']) && $eval['alert_type'] === 'bp_crisis' && count($categories['by_topic']['bp_crisis']) < 5) {
                    $categories['by_topic']['bp_crisis'][] = array_merge($item, ['detail' => $eval['message'] ?? '']);
                }

                // ตรวจ Drug Allergy
                if (! empty($eval['alert_type']) && $eval['alert_type'] === 'drug_allergy' && count($categories['by_topic']['drug_allergy']) < 5) {
                    $categories['by_topic']['drug_allergy'][] = array_merge($item, ['detail' => $eval['message'] ?? '']);
                }

                // เคสที่ไม่มี Alert หรือคะแนน 100
                if (! ($eval['has_alert'] ?? false) && count($categories['by_topic']['complete_no_alert']) < 5) {
                    $categories['by_topic']['complete_no_alert'][] = array_merge($item, ['detail' => 'ข้อมูลถูกต้องสมบูรณ์']);
                }
            }

            // ค้นหาเคสความดันสูง/วิกฤต (bps >= 160) วันนี้
            $bpCrisisVns = DB::connection($this->connection)
                ->table('opdscreen')
                ->where('vstdate', $latestDate)
                ->where('bps', '>=', 160)
                ->limit(5)
                ->pluck('vn');

            foreach ($bpCrisisVns as $vn) {
                $eval = $this->evaluateVn((string) $vn);
                $categories['by_topic']['bp_crisis'][] = [
                    'vn' => (string) $vn,
                    'patient_name' => $eval['patient_name'] ?? '-',
                    'title' => $eval['title'] ?? 'ความดันโลหิตสูงวิกฤต',
                    'detail' => $eval['message'] ?? 'พบความดันโลหิตสูงวิกฤต',
                    'quality_score' => $eval['quality_score'] ?? 0,
                    'severity' => 'danger',
                ];
            }

            // ค้นหาเคสที่มีประวัติแพ้ยา วันนี้
            $drugAllergyVns = DB::connection($this->connection)
                ->table('ovst')
                ->join('opd_allergy', 'ovst.hn', '=', 'opd_allergy.hn')
                ->where('ovst.vstdate', $latestDate)
                ->distinct()
                ->limit(5)
                ->pluck('ovst.vn');

            foreach ($drugAllergyVns as $vn) {
                $eval = $this->evaluateVn((string) $vn);
                $categories['by_topic']['drug_allergy'][] = [
                    'vn' => (string) $vn,
                    'patient_name' => $eval['patient_name'] ?? '-',
                    'title' => $eval['title'] ?? 'ประวัติแพ้ยา',
                    'detail' => $eval['message'] ?? 'ผู้ป่วยมีประวัติแพ้ยา',
                    'quality_score' => $eval['quality_score'] ?? 0,
                    'severity' => 'danger',
                ];
            }

            // ค้นหาเคสที่สมบูรณ์ 100% (ผ่านทุกหมวด และมี Authen Code หรือไม่ต้องมี Authen Code)
            $completedVns = DB::connection($this->connection)
                ->table('ovst')
                ->join('opdscreen', 'ovst.vn', '=', 'opdscreen.vn')
                ->where('ovst.vstdate', $latestDate)
                ->whereNotNull('opdscreen.bps')
                ->whereNotNull('opdscreen.bw')
                ->whereNotNull('opdscreen.cc')
                ->limit(10)
                ->pluck('ovst.vn');

            foreach ($completedVns as $vn) {
                $eval = $this->evaluateVn((string) $vn);
                if (($eval['quality_score'] ?? 0) === 100 || !($eval['has_alert'] ?? false)) {
                    if (count($categories['by_topic']['complete_no_alert']) < 5) {
                        $categories['by_topic']['complete_no_alert'][] = [
                            'vn' => (string) $vn,
                            'patient_name' => $eval['patient_name'] ?? '-',
                            'title' => 'ข้อมูลถูกต้องสมบูรณ์ 100%',
                            'detail' => 'ผ่านการคัดกรองทุกหมวด ไม่พบข้อผิดพลาด',
                            'quality_score' => $eval['quality_score'] ?? 100,
                            'severity' => 'info',
                        ];
                    }
                }
            }

            return $categories;
        } catch (Throwable $e) {
            return [
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * ประเมินกฎการแจ้งเตือนสำหรับ VN ที่ส่งมาจาก HOSxP
     *
     * @return array<string, mixed>
     */
    public function evaluateVn(string $vn, ?string $staff = null, ?string $computerName = null): array
    {
        $startTime = microtime(true);
        $vn = trim($vn);
        $connConfig = config("database.connections.{$this->connection}", []);
        $sourceHost = $connConfig['host'] ?? '192.168.1.191';

        if ($vn === '') {
            return [
                'has_alert' => false,
                'message' => 'ไม่ระบุ VN',
                'execution_time_ms' => 0,
            ];
        }

        try {
            // 1. อ่านข้อมูล Visit จาก HOSxP (Read-Only)
            $ovst = DB::connection($this->connection)
                ->table('ovst')
                ->leftJoin('patient', 'ovst.hn', '=', 'patient.hn')
                ->leftJoin('pttype', 'ovst.pttype', '=', 'pttype.pttype')
                ->where('ovst.vn', $vn)
                ->select(
                    'ovst.vn',
                    'ovst.hn',
                    'ovst.vstdate',
                    'ovst.vsttime',
                    'ovst.pttype',
                    'pttype.name as pttype_name',
                    'patient.pname',
                    'patient.fname',
                    'patient.lname',
                    'patient.cid',
                    'patient.birthday'
                )
                ->first();

            if (! $ovst && $this->connection === 'hosxp') {
                // Fallback: หากไม่พบ VN บน Server จริง (192.168.1.202) ให้ลองค้นหาบนเครื่องทดสอบ (192.168.1.191)
                try {
                    $backupOvst = DB::connection('hosxp_backup')
                        ->table('ovst')
                        ->leftJoin('patient', 'ovst.hn', '=', 'patient.hn')
                        ->leftJoin('pttype', 'ovst.pttype', '=', 'pttype.pttype')
                        ->where('ovst.vn', $vn)
                        ->select(
                            'ovst.vn',
                            'ovst.hn',
                            'ovst.vstdate',
                            'ovst.vsttime',
                            'ovst.pttype',
                            'pttype.name as pttype_name',
                            'patient.pname',
                            'patient.fname',
                            'patient.lname',
                            'patient.cid',
                            'patient.birthday'
                        )
                        ->first();

                    if ($backupOvst) {
                        $ovst = $backupOvst;
                        $this->connection = 'hosxp_backup';
                        $sourceHost = config('database.connections.hosxp_backup.host', '192.168.1.191');
                    }
                } catch (Throwable $e) {
                    // ignore fallback error
                }
            }

            if (! $ovst) {
                // หากไม่พบ VN ตรงๆ ลองค้นหาเผื่อผู้ใช้ส่ง HN (เช่น 560000001) มาแทน VN
                $latestVisitByHn = DB::connection($this->connection)
                    ->table('ovst')
                    ->where('hn', $vn)
                    ->orWhere('hn', str_pad($vn, 9, '0', STR_PAD_LEFT))
                    ->orderByDesc('vstdate')
                    ->orderByDesc('vsttime')
                    ->first(['vn']);

                if ($latestVisitByHn) {
                    $vn = (string) $latestVisitByHn->vn;
                    $ovst = DB::connection($this->connection)
                        ->table('ovst')
                        ->leftJoin('patient', 'ovst.hn', '=', 'patient.hn')
                        ->leftJoin('pttype', 'ovst.pttype', '=', 'pttype.pttype')
                        ->where('ovst.vn', $vn)
                        ->select(
                            'ovst.vn',
                            'ovst.hn',
                            'ovst.vstdate',
                            'ovst.vsttime',
                            'ovst.pttype',
                            'pttype.name as pttype_name',
                            'patient.pname',
                            'patient.fname',
                            'patient.lname',
                            'patient.cid',
                            'patient.birthday'
                        )
                        ->first();
                }
            }

            if (! $ovst) {
                return [
                    'has_alert' => false,
                    'message' => "ไม่พบข้อมูล VN หรือ HN: {$vn} ในฐานข้อมูล HOSxP ({$sourceHost})",
                    'execution_time_ms' => round((microtime(true) - $startTime) * 1000, 2),
                ];
            }

            $pname = self::toUtf8($ovst->pname);
            $fname = self::toUtf8($ovst->fname);
            $lname = self::toUtf8($ovst->lname);
            $pttypeName = self::toUtf8($ovst->pttype_name);
            $maskedName = PiiMask::name($pname, $fname, $lname);

            // 2. ดึงข้อมูลคัดกรอง Vital signs & กายภาพจาก opdscreen (ใช้ค่าล่าสุดเสมอ)
            $opdscreen = null;
            try {
                $opdscreen = DB::connection($this->connection)
                    ->table('opdscreen')
                    ->where('vn', $vn)
                    ->orderByDesc('vstdate')
                    ->orderByDesc('vsttime')
                    ->select(
                        'bps', 'bpd', 'pulse', 'temperature', 'rr',
                        'bw', 'height', 'bmi', 'waist', 'cc',
                        'smoking_type_id', 'drinking_type_id'
                    )
                    ->first();

                // หากใน opdscreen ยังไม่มีค่า BP ให้ดึงค่าความดันล่าสุดจาก opdscreen_bp
                if ($opdscreen && empty($opdscreen->bps) && empty($opdscreen->bpd)) {
                    $latestBp = DB::connection($this->connection)
                        ->table('opdscreen_bp')
                        ->where('vn', $vn)
                        ->where(function ($q) {
                            $q->where('bps', '>', 0)->orWhere('bpd', '>', 0);
                        })
                        ->orderByDesc('screen_date')
                        ->orderByDesc('screen_time')
                        ->orderByDesc('opdscreen_bp_id')
                        ->select('bps', 'bpd', 'pulse')
                        ->first();

                    if ($latestBp) {
                        if ($latestBp->bps > 0) {
                            $opdscreen->bps = round((float) $latestBp->bps);
                        }
                        if ($latestBp->bpd > 0) {
                            $opdscreen->bpd = round((float) $latestBp->bpd);
                        }
                        if (! empty($latestBp->pulse) && $latestBp->pulse > 0) {
                            $opdscreen->pulse = (int) $latestBp->pulse;
                        }
                    }
                }
            } catch (Throwable $e) {
                // opdscreen fallback
            }

            // 3. ตรวจสอบสถานะสิทธิและการขอ Authen Code ใน visit_pttype และ rcpt_debt (sss_approval_code)
            $visitPttype = null;
            $rcptDebt = null;
            try {
                $visitPttype = DB::connection($this->connection)
                    ->table('visit_pttype')
                    ->where('vn', $vn)
                    ->select('pttype', 'claim_code', 'auth_code', 'Auth_DateTime', 'expire_date')
                    ->first();

                $rcptDebt = DB::connection($this->connection)
                    ->table('rcpt_debt')
                    ->where('vn', $vn)
                    ->orderByDesc('debt_id')
                    ->select('debt_id', 'pttype', 'sss_approval_code', 'debt_doc_id')
                    ->first();
            } catch (Throwable $e) {
                // fallback
            }

            // 4. ตรวจสอบประวัติแพ้ยา จาก opd_allergy (ตัดรายการยาที่ซ้ำกันออก Deduplication)
            $allergies = [];
            try {
                $rawAllergies = DB::connection($this->connection)
                    ->table('opd_allergy')
                    ->where('hn', $ovst->hn)
                    ->whereNotNull('agent')
                    ->select('agent', 'symptom')
                    ->get();

                $uniqueMap = [];
                foreach ($rawAllergies as $a) {
                    $agentName = trim((string) self::toUtf8($a->agent));
                    if ($agentName === '') continue;
                    $key = mb_strtolower($agentName);
                    if (! isset($uniqueMap[$key])) {
                        $uniqueMap[$key] = [
                            'agent' => $agentName,
                            'symptom' => trim((string) self::toUtf8($a->symptom)) ?: null,
                        ];
                    }
                }
                $allergies = array_slice(array_values($uniqueMap), 0, 8);
            } catch (Throwable $e) {
                // ข้ามหาก schema ต่างกัน
            }

            // 4.1 ตรวจสอบค่า eGFR ล่าสุดของผู้ป่วย และรายการยาเสี่ยงไต
            $latestEgfr = null;
            $latestEgfrDate = null;
            try {
                $gfrRow = DB::connection($this->connection)
                    ->table('vn_stat as v')
                    ->join('ovst_gfr as g', 'g.vn', '=', 'v.vn')
                    ->where('v.hn', $ovst->hn)
                    ->whereNotNull('g.egfr')
                    ->where('g.egfr', '>', 0)
                    ->orderByDesc('v.vstdate')
                    ->select('g.egfr', 'v.vstdate')
                    ->first();
                if ($gfrRow) {
                    $latestEgfr = round((float) $gfrRow->egfr, 1);
                    $latestEgfrDate = (string) $gfrRow->vstdate;
                }
            } catch (Throwable $e) {
                // ข้ามหากตาราง ovst_gfr ต่างกัน
            }

            // 5. ตรวจสอบรายการยาที่สั่งใน visit นี้ และประเมินขนาดยาตามช่วง eGFR
            $drugs = [];
            $renalRiskDrugs = [];
            $contraindicatedDrugs = [];
            $doseExceededDrugs = [];
            $renalCatalog = \App\Data\EgfrDrugAlertCatalog::byIcode();

            try {
                $drugRows = DB::connection($this->connection)
                    ->table('opitemrece')
                    ->leftJoin('drugitems', 'opitemrece.icode', '=', 'drugitems.icode')
                    ->leftJoin('drugusage as u', 'opitemrece.drugusage', '=', 'u.drugusage')
                    ->where('opitemrece.vn', $vn)
                    ->where('opitemrece.item_type', 'H')
                    ->select(
                        'opitemrece.icode',
                        'opitemrece.qty',
                        'drugitems.name as drug_name',
                        'drugitems.strength as drug_strength',
                        'u.code as usage_code',
                        'u.name1 as usage_name1',
                        'u.name2 as usage_name2',
                        'u.name3 as usage_name3',
                        'u.shortlist as usage_shortlist',
                        'u.iperdose as usage_iperdose',
                        'u.iperday as usage_iperday'
                    )
                    ->limit(20)
                    ->get();

                foreach ($drugRows as $d) {
                    $dName = self::toUtf8($d->drug_name);
                    $icode = (string) $d->icode;
                    $drugs[] = ['name' => $dName];

                    if (isset($renalCatalog[$icode])) {
                        $catItem = $renalCatalog[$icode];
                        $strengthMg = isset($catItem['strength_mg']) && is_numeric($catItem['strength_mg'])
                            ? (float) $catItem['strength_mg']
                            : (float) filter_var((string)$d->drug_strength, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);

                        $parsedUsage = \App\Services\Pharmacy\DrugUsageDoseParser::parse(
                            $d->usage_name1,
                            $d->usage_name2,
                            $d->usage_name3,
                            $d->usage_code,
                            $d->usage_shortlist,
                            $d->usage_iperdose,
                            $d->usage_iperday,
                            $strengthMg ?: 10.0
                        );
                        $dailyMg = $parsedUsage['daily_mg'] ?? $strengthMg ?? 10.0;

                        if ($latestEgfr !== null) {
                            $eval = \App\Data\EgfrDrugAlertCatalog::evaluate($catItem, (float) $latestEgfr);
                            if ($eval) {
                                $bandSeverity = $eval['severity'] ?? 'ok';
                                $maxDose = isset($eval['max_dose_mg']) ? (float) $eval['max_dose_mg'] : null;

                                if ($bandSeverity === 'contraindicated') {
                                    $contraindicatedDrugs[] = [
                                        'icode' => $icode,
                                        'name' => $dName,
                                        'note' => $eval['note'] ?? 'ห้ามใช้ยาตามเกณฑ์ eGFR',
                                    ];
                                } elseif ($maxDose !== null && $dailyMg > ($maxDose + 0.01)) {
                                    $doseExceededDrugs[] = [
                                        'icode' => $icode,
                                        'name' => $dName,
                                        'daily_mg' => $dailyMg,
                                        'max_dose' => $maxDose,
                                        'note' => "สั่ง {$dailyMg} mg/วัน (เพดานแนะนำ Max {$maxDose} mg/วัน)",
                                    ];
                                }
                            }
                        }

                        $renalRiskDrugs[] = [
                            'icode' => $icode,
                            'name' => $dName,
                        ];
                    }
                }
            } catch (Throwable $e) {
                // ข้ามหาก schema ต่างกัน
            }

            // =========================================================================
            // 6. Screening Quality Checklist (แนวทาง youant.net ระบบตรวจคุณภาพการซักประวัติ)
            // =========================================================================
            $checklist = [];

            // 6.1 สัญญาณชีพ (Vital Signs: BP & Pulse)
            $hasBp = $opdscreen && !empty($opdscreen->bps) && (float)$opdscreen->bps > 0;
            $hasPulse = $opdscreen && !empty($opdscreen->pulse) && (float)$opdscreen->pulse > 0;
            $checklist[] = [
                'key' => 'vital_signs',
                'name' => 'สัญญาณชีพ (ความดันและชีพจร)',
                'passed' => $hasBp && $hasPulse,
                'severity' => $hasBp ? 'info' : 'warning',
                'detail' => $hasBp
                    ? "วัดแล้ว: {$opdscreen->bps}/{$opdscreen->bpd} mmHg, ชีพจร {$opdscreen->pulse} bpm"
                    : 'ยังไม่ได้บันทึกค่าความดันโลหิตหรือชีพจร',
            ];

            // 6.2 ข้อมูลกายภาพและดัชนีมวลกาย (Physical Measurements: Weight, Height, BMI)
            $hasBw = $opdscreen && !empty($opdscreen->bw) && (float)$opdscreen->bw > 0;
            $hasHeight = $opdscreen && !empty($opdscreen->height) && (float)$opdscreen->height > 0;
            $bwVal = (float) ($opdscreen?->bw ?? 0);
            $heightVal = (float) ($opdscreen?->height ?? 0);
            $bmiVal = $opdscreen?->bmi ? (float) $opdscreen->bmi : ($heightVal > 0 ? round($bwVal / pow($heightVal / 100, 2), 1) : 0);

            // ตรวจสอบความสมเหตุสมผลของ นน./สส./BMI ตามอายุ (Plausibility Validation)
            $ageYears = $ovst->birthday ? \Carbon\Carbon::parse($ovst->birthday)->age : null;
            $plausibilityErrors = [];
            if ($hasBw && $hasHeight && $ageYears !== null) {
                if ($ageYears >= 6 && $ageYears <= 14) {
                    if ($bwVal < 12 || $bwVal > 100) {
                        $plausibilityErrors[] = "น้ำหนัก {$bwVal} กก. ผิดปกติสำหรับอายุ {$ageYears} ปี";
                    }
                    if ($heightVal < 80 || $heightVal > 185) {
                        $plausibilityErrors[] = "ส่วนสูง {$heightVal} ซม. ผิดปกติสำหรับอายุ {$ageYears} ปี";
                    }
                } elseif ($ageYears >= 15) {
                    if ($bwVal < 25 || $bwVal > 250) {
                        $plausibilityErrors[] = "น้ำหนัก {$bwVal} กก. อาจคลาดเคลื่อนสำหรับผู้ใหญ่";
                    }
                    if ($heightVal < 100 || $heightVal > 220) {
                        $plausibilityErrors[] = "ส่วนสูง {$heightVal} ซม. อาจคลาดเคลื่อนสำหรับผู้ใหญ่";
                    }
                } elseif ($ageYears < 6) {
                    if ($bwVal < 1.5 || $bwVal > 35) {
                        $plausibilityErrors[] = "น้ำหนัก {$bwVal} กก. ผิดปกติสำหรับเด็กเล็ก ({$ageYears} ปี)";
                    }
                    if ($heightVal < 35 || $heightVal > 130) {
                        $plausibilityErrors[] = "ส่วนสูง {$heightVal} ซม. ผิดปกติสำหรับเด็กเล็ก ({$ageYears} ปี)";
                    }
                }

                // ตรวจกรณีบันทึกสลับช่อง นน. กับ ส่วนสูง
                if ($bwVal > 120 && $heightVal < 100) {
                    $plausibilityErrors[] = "สงสัยบันทึกสลับช่อง: น้ำหนัก {$bwVal} กก. แต่วัดส่วนสูงได้เพียง {$heightVal} ซม.";
                }

                // ตรวจความผิดปกติของ BMI
                if ($bmiVal > 0 && ($bmiVal < 10 || $bmiVal > 65)) {
                    $plausibilityErrors[] = "ค่า BMI {$bmiVal} ผิดปกติอย่างมาก (เกณฑ์ปกติ 18.5 - 22.9)";
                }
            }

            $isPlausible = empty($plausibilityErrors);
            $checklist[] = [
                'key' => 'physical_bmi',
                'name' => 'กายภาพและ BMI (น้ำหนักและส่วนสูง)',
                'passed' => $hasBw && $hasHeight && $isPlausible,
                'severity' => ($hasBw && $hasHeight && $isPlausible) ? 'info' : 'danger',
                'detail' => ! $isPlausible
                    ? implode(', ', $plausibilityErrors) . " (อายุ {$ageYears} ปี, นน. {$bwVal} กก., สส. {$heightVal} ซม.)"
                    : (($hasBw && $hasHeight)
                        ? "น้ำหนัก: {$opdscreen->bw} กก., ส่วนสูง: {$opdscreen->height} ซม. (BMI: {$bmiVal})"
                        : (! $hasBw && ! $hasHeight ? 'ยังไม่ได้บันทึกน้ำหนักและส่วนสูง' : (! $hasHeight ? 'ยังไม่บันทึกส่วนสูง (คำนวณ BMI ไม่ได้)' : 'ยังไม่บันทึกน้ำหนัก'))),
            ];

            // 6.3 การคัดกรองพฤติกรรมเสี่ยง (Smoking & Alcohol Screening)
            $hasSmoking = $opdscreen && isset($opdscreen->smoking_type_id) && $opdscreen->smoking_type_id !== null && trim((string)$opdscreen->smoking_type_id) !== '' && trim((string)$opdscreen->smoking_type_id) !== '0';
            $hasAlcohol = $opdscreen && isset($opdscreen->drinking_type_id) && $opdscreen->drinking_type_id !== null && trim((string)$opdscreen->drinking_type_id) !== '' && trim((string)$opdscreen->drinking_type_id) !== '0';
            $checklist[] = [
                'key' => 'behavior_screen',
                'name' => 'คัดกรองบุหรี่และสุรา (Behavioral Screening)',
                'passed' => $hasSmoking && $hasAlcohol,
                'severity' => ($hasSmoking && $hasAlcohol) ? 'info' : 'warning',
                'detail' => ($hasSmoking && $hasAlcohol)
                    ? 'คัดกรองการสูบบุหรี่และดื่มสุราเรียบร้อย'
                    : (! $hasSmoking && ! $hasAlcohol
                        ? 'ยังไม่ได้คัดกรองทั้งการสูบบุหรี่และการดื่มสุรา'
                        : (! $hasSmoking ? 'ยังไม่ได้คัดกรองการสูบบุหรี่' : 'ยังไม่ได้คัดกรองการดื่มสุรา')),
            ];

            // 6.4 อาการสำคัญ (Chief Complaint)
            $ccText = self::toUtf8($opdscreen?->cc);
            $hasCc = !empty(trim((string)$ccText));
            $checklist[] = [
                'key' => 'chief_complaint',
                'name' => 'อาการสำคัญ (Chief Complaint)',
                'passed' => $hasCc,
                'severity' => $hasCc ? 'info' : 'warning',
                'detail' => $hasCc ? "อาการ: {$ccText}" : 'ยังไม่ได้ลงบันทึกอาการสำคัญ (CC)',
            ];

            // 6.5 สถานะการขอเลข Authen Code / Approval Code (ตรวจสอบจาก rcpt_debt.sss_approval_code สำหรับสิทธิจ่ายตรง pttype=12)
            $isDirectPayRight = ($ovst->pttype === '12')
                || ($rcptDebt && $rcptDebt->pttype === '12')
                || str_contains($pttypeName ?? '', 'จ่ายตรง');
            $isNhsoRight = $isDirectPayRight;

            $authenCode = $rcptDebt?->sss_approval_code;
            $hasAuthen = ! empty(trim((string) $authenCode));

            $checklist[] = [
                'key' => 'authen_code',
                'name' => 'เลข Authen / Approval Code (rcpt_debt)',
                'passed' => $isNhsoRight ? $hasAuthen : true,
                'severity' => ($isNhsoRight && ! $hasAuthen) ? 'warning' : 'info',
                'detail' => $isNhsoRight
                    ? ($hasAuthen ? "sss_approval_code: {$authenCode}" : 'ผู้ป่วยสิทธิจ่ายตรง (pttype=12) ยังไม่มีเลข sss_approval_code ในตาราง rcpt_debt')
                    : "สิทธิ {$pttypeName} (ไม่ต้องตรวจ sss_approval_code)",
            ];

            // คำนวณคะแนนความสมบูรณ์ของการบันทึกข้อมูล (Screening Data Quality Score)
            $passedCount = count(array_filter($checklist, fn($c) => $c['passed']));
            $totalCount = count($checklist);
            $qualityScore = round(($passedCount / $totalCount) * 100);

            // =========================================================================
            // 7. รวบรวมเงื่อนไขการแจ้งเตือน (Clinical & Screening Alerts)
            // =========================================================================
            $alerts = [];

            // 7.1 ความดันโลหิตสูงวิกฤต (Hypertensive Crisis / Urgent BP)
            if ($opdscreen && (int)$opdscreen->bps >= 160) {
                $isCritical = (int)$opdscreen->bps >= 180 || (int)$opdscreen->bpd >= 110;
                $alerts[] = [
                    'type' => 'vital_signs_crisis',
                    'severity' => $isCritical ? 'danger' : 'warning',
                    'title' => ($isCritical ? 'วิกฤตความดันโลหิตสูงมาก' : 'เฝ้าระวังความดันโลหิตสูง') . " (SBP: {$opdscreen->bps}/{$opdscreen->bpd} mmHg)",
                    'message' => "ผู้ป่วยมีความดันโลหิตสูง {$opdscreen->bps}/{$opdscreen->bpd} mmHg แนะนำให้นั่งพัก 15 นาทีแล้ววัดซ้ำ หรือพิจารณาส่งพบแพทย์ด่วน",
                    'recommendation' => 'วัดความดันซ้ำหลังจากผู้ป่วยนั่งพัก และประเมินอาการ Red Flags (ปวดศีรษะรุนแรง, ตาพร่ามัว, แน่นหน้าอก, เหนื่อยหอบ)',
                ];
            }

            // 7.2 ตรวจสอบความสมเหตุสมผลของข้อมูลกายภาพ/BMI (Plausibility Error)
            if (! $isPlausible) {
                $alerts[] = [
                    'type' => 'vital_signs_implausible',
                    'severity' => 'danger',
                    'title' => 'ตรวจพบข้อมูลกายภาพ/BMI ผิดปกติหรืออาจลงข้อมูลผิดพลาด',
                    'message' => implode(' | ', $plausibilityErrors) . " (อายุ {$ageYears} ปี, นน. {$bwVal} กก., สส. {$heightVal} ซม., BMI {$bmiVal})",
                    'recommendation' => 'โปรดตรวจสอบความถูกต้องของค่าน้ำหนักและส่วนสูงอีกครั้ง อาจมีการพิมพ์ตัวเลขผิด หรือบันทึกสลับช่อง',
                ];
            }

            // 7.3 การแจ้งเตือนค่าไต eGFR และการปรับขนาดยา (eGFR & Renal Safety Alert)
            if ($latestEgfr !== null) {
                if (! empty($contraindicatedDrugs)) {
                    $drugNames = implode(', ', array_column($contraindicatedDrugs, 'name'));
                    $alerts[] = [
                        'type' => 'egfr_contraindicated',
                        'severity' => 'danger',
                        'title' => "ห้ามใช้ยาตามเกณฑ์ไตเสื่อม (eGFR = {$latestEgfr} ml/min/1.73m²)",
                        'message' => "ผู้ป่วยมี eGFR {$latestEgfr} (ผล ณ {$latestEgfrDate}) พบยาที่ห้ามใช้: {$drugNames}",
                        'recommendation' => 'พิจารณาหยุดยา หรือปรับเปลี่ยนเป็นยาอื่นที่ปลอดภัยต่อการทำงานของไต ตามแนวทาง RDU / คลินิกชะลอไตเสื่อม',
                    ];
                } elseif (! empty($doseExceededDrugs)) {
                    $doseDetails = implode(', ', array_map(fn($d) => "{$d['name']} ({$d['note']})", $doseExceededDrugs));
                    $alerts[] = [
                        'type' => 'egfr_dose_adjustment',
                        'severity' => 'warning',
                        'title' => "ขนาดยาเกินเพดานแนะนำตามช่วง eGFR (eGFR = {$latestEgfr} ml/min/1.73m²)",
                        'message' => "ผู้ป่วยมี eGFR {$latestEgfr} และพบยาที่สั่งเกินขนาดสูงสุด: {$doseDetails}",
                        'recommendation' => 'ตรวจสอบตาราง Renal Drug Dosage Adjustment เพื่อปรับลดขนาดยาให้เหมาะสมกับค่า eGFR',
                    ];
                } elseif ($latestEgfr < 30) {
                    $alerts[] = [
                        'type' => 'egfr_severe_ckd',
                        'severity' => 'warning',
                        'title' => "ผู้ป่วยไตวายเรื้อรังรุนแรง Stage 4-5 (eGFR = {$latestEgfr} ml/min/1.73m²)",
                        'message' => "ค่า eGFR ล่าสุด {$latestEgfr} ml/min/1.73m² ({$latestEgfrDate}) ควรระมัดระวังการสั่งใช้ยาทุกกลุ่มที่ขับออกทางไต",
                        'recommendation' => 'ตรวจสอบขนาดยาและการปรับยาตามระดับ Renal Function ก่อนสั่งจ่าย',
                    ];
                }
            }

            // 7.4 ประวัติการแพ้ยา (Drug Allergy Alert - ตัดรายการยาซ้ำแล้ว)
            if (! empty($allergies)) {
                $drugList = implode(', ', array_column($allergies, 'agent'));
                $alerts[] = [
                    'type' => 'drug_allergy_warning',
                    'severity' => 'danger',
                    'title' => 'ผู้ป่วยมีประวัติแพ้ยา (' . count($allergies) . ' รายการ)',
                    'message' => "ผู้ป่วยมีประวัติแพ้ยา: {$drugList} โปรดระมัดระวังการสั่งยาในกลุ่มเสี่ยง",
                    'recommendation' => 'ตรวจสอบรายการยาที่สั่งจ่าย ให้แน่ใจว่าไม่มีสารที่ผู้ป่วยแพ้หรือยาที่มีโครงสร้างคล้ายคลึงกัน (Cross-reactivity)',
                ];
            }

            // 7.5 เตือนการคัดกรองบุหรี่และสุราตกหล่น (Missing Behavioral Screening)
            if (! $hasSmoking || ! $hasAlcohol) {
                $missingB = [];
                if (! $hasSmoking) $missingB[] = 'การสูบบุหรี่';
                if (! $hasAlcohol) $missingB[] = 'การดื่มสุรา';
                $alerts[] = [
                    'type' => 'behavior_screen_missing',
                    'severity' => 'warning',
                    'title' => 'ยังไม่ได้คัดกรองพฤติกรรมเสี่ยง (' . implode(' และ ', $missingB) . ')',
                    'message' => 'ยังไม่มีการลงบันทึกการคัดกรอง ' . implode(' และ ', $missingB) . ' ในระบบ HOSxP',
                    'recommendation' => 'โปรดซักประวัติและระบุประเภทการสูบบุหรี่/การดื่มสุราในแท็บคัดกรอง เพื่อบันทึกข้อมูลพฤติกรรมสุขภาพ',
                ];
            }

            // 7.6 เตือนการขอเลข Authen Code / Approval Code (ตรวจจาก rcpt_debt.sss_approval_code สิทธิจ่ายตรง pttype=12)
            if ($isNhsoRight && ! $hasAuthen) {
                $alerts[] = [
                    'type' => 'authen_code_missing',
                    'severity' => 'warning',
                    'title' => 'ยังไม่มีเลข Authen / Approval Code (สิทธิจ่ายตรง)',
                    'message' => "ผู้ป่วยสิทธิ {$pttypeName} (pttype={$ovst->pttype}) ยังไม่มีเลข sss_approval_code ในตาราง rcpt_debt หลังบันทึกใบแจ้งหนี้/ใบเสร็จ",
                    'recommendation' => 'กรุณาดำเนินการขอรหัสอนุมัติ / Authen Code (sss_approval_code) ให้เรียบร้อยก่อนปิดการออกใบเสร็จรับเงิน',
                ];
            }

            // 7.7 ตรวจสอบการสั่ง X-Ray และห้องรังสียืนยันล้างฟิลม์แล้ว แต่แพทย์ยังไม่ลงผล (ปกติ/ผิดปกติ)
            $xrayRecords = DB::connection($this->connection)
                ->table('xray_report as r')
                ->join('xray_items as i', 'r.xray_items_code', '=', 'i.xray_items_code')
                ->leftJoin('doctor as d', 'r.doctor', '=', 'd.code')
                ->where('r.vn', $ovst->vn)
                ->select([
                    'r.xn',
                    'r.xray_items_code',
                    'i.xray_items_name',
                    'r.confirm',
                    'r.normal',
                    'r.examined_date',
                    'r.examined_time',
                    'r.staff',
                    'r.doctor',
                    'd.name as doctor_name',
                    'r.xray_note',
                ])
                ->get();

            $xrayOrdersPayload = $xrayRecords->map(function ($r) {
                $filmConfirmed = strtoupper((string) $r->confirm) === 'Y' && ! empty($r->examined_date);
                $normalVal = strtoupper(trim((string) $r->normal));
                $resultStatus = $normalVal === 'Y' ? 'normal' : ($normalVal === 'N' ? 'abnormal' : 'unrecorded');

                return [
                    'xn' => $r->xn,
                    'name' => $r->xray_items_name,
                    'film_confirmed' => $filmConfirmed,
                    'result_status' => $resultStatus,
                    'examined_date' => $r->examined_date,
                    'examined_time' => $r->examined_time,
                    'staff' => $r->staff,
                    'doctor_name' => $r->doctor_name,
                ];
            })->values()->all();

            $unreportedXrays = $xrayRecords->filter(function ($r) {
                $filmConfirmed = strtoupper((string) $r->confirm) === 'Y' && ! empty($r->examined_date);
                $normalVal = strtoupper(trim((string) $r->normal));

                return $filmConfirmed && ! in_array($normalVal, ['Y', 'N'], true);
            });

            if ($unreportedXrays->isNotEmpty()) {
                $xrayItemNames = $unreportedXrays->pluck('xray_items_name')->unique()->implode(', ');
                $alerts[] = [
                    'type' => 'xray_result_unrecorded',
                    'severity' => 'danger',
                    'title' => 'ยังไม่ได้ลงผลการตรวจ X-Ray (ปกติ/ผิดปกติ)',
                    'message' => "พบรายการ X-Ray [{$xrayItemNames}] ที่ห้องรังสียืนยันล้างฟิลม์แล้ว แต่แพทย์ยังไม่ได้บันทึกผลการตรวจ (ปกติ หรือ ผิดปกติ)",
                    'recommendation' => 'กรุณาเปิดดูภาพรังสีและลงผลการอ่านฟิลม์ X-Ray (ปกติ หรือ ผิดปกติ) ในระบบ HOSxP ให้ครบถ้วนก่อนจำหน่ายผู้ป่วย',
                ];
            }

            // 7.8 ตรวจสอบรหัสวินิจฉัย ICD-10 ที่ถูกยกเลิกไปแล้ว (เทียบจาก cancel_icd10 ใน app_db)
            $cancelledIcd10List = [];
            try {
                $visitDiags = DB::connection($this->connection)
                    ->table('ovstdiag')
                    ->where('vn', $ovst->vn)
                    ->select('icd10', 'diagtype', 'doctor')
                    ->get();

                if ($visitDiags->isNotEmpty()) {
                    $normalizedVisitCodes = $visitDiags
                        ->map(fn($d) => strtoupper(str_replace('.', '', trim((string) $d->icd10))))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    if (! empty($normalizedVisitCodes)) {
                        $cancelledMatches = DB::connection('mysql')
                            ->table('cancel_icd10')
                            ->whereIn('normalized_code', $normalizedVisitCodes)
                            ->select('code', 'normalized_code', 'name')
                            ->get();

                        if ($cancelledMatches->isNotEmpty()) {
                            $cancelledIcd10List = $cancelledMatches->map(fn($c) => [
                                'code' => $c->code,
                                'normalized_code' => $c->normalized_code,
                                'name' => $c->name,
                            ])->values()->all();

                            $matchedCodesStr = $cancelledMatches->pluck('code')->unique()->implode(', ');
                            $alerts[] = [
                                'type' => 'cancelled_icd10',
                                'severity' => 'danger',
                                'title' => "พบรหัสวินิจฉัยที่ถูกยกเลิก ({$matchedCodesStr})",
                                'message' => 'รหัสนี้ไม่มีในระบบเรียกเก็บเงิน NHSO กรุณาตรวจสอบ พิจารณาใช้รหัสอื่น',
                                'recommendation' => 'กรุณาตรวจสอบและเปลี่ยนรหัสวินิจฉัย ICD-10 ในหน้าระบบงานห้องตรวจแพทย์ให้เป็นรหัสที่ยังใช้งานในระบบเรียกเก็บเงิน NHSO',
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {
                // cancel_icd10 fallback
            }

            // 7.4 แจ้งเตือนคุณภาพการซักประวัติไม่สมบูรณ์ (Screening Quality Incomplete)
            $missingItems = array_filter($checklist, fn($c) => !$c['passed']);
            if (count($missingItems) > 0) {
                $missingNames = implode(', ', array_map(fn($m) => $m['name'], $missingItems));
                $alerts[] = [
                    'type' => 'screening_quality_incomplete',
                    'severity' => count($missingItems) >= 3 ? 'warning' : 'info',
                    'title' => 'คุณภาพการซักประวัติยังไม่สมบูรณ์ (ได้ ' . $qualityScore . '%)',
                    'message' => "พบข้อมูลคัดกรองที่ยังไม่ครบถ้วน: {$missingNames}",
                    'recommendation' => 'แนะนำให้บันทึกข้อมูลส่วนที่ขาดหายไปให้ครบถ้วนตามเกณฑ์คุณภาพโรงพยาบาล (HA)',
                ];
            }

            // 7.5 ถ้าข้อมูลครบถ้วนทั้งหมด
            if (empty($alerts)) {
                $alerts[] = [
                    'type' => 'quality_all_passed',
                    'severity' => 'info',
                    'title' => 'การบันทึกข้อมูลและสิทธิสมบูรณ์ 100%',
                    'message' => "ผู้ป่วย {$maskedName} บันทึกข้อมูลคัดกรองและสิทธิการรักษาครบถ้วนเรียบร้อย",
                    'recommendation' => 'สามารถดำเนินการตรวจรักษาและสั่งการต่อได้ตามขั้นตอนปกติ',
                ];
            }

            // จัดเรียง Alert ที่มีความรุนแรงสูงสุด (danger > warning > info)
            usort($alerts, function ($a, $b) {
                $rank = ['danger' => 3, 'warning' => 2, 'info' => 1];
                return ($rank[$b['severity']] ?? 0) <=> ($rank[$a['severity']] ?? 0);
            });
            $primaryAlert = $alerts[0];

            // 6. สร้าง One-Time Token สำหรับ Deep Link
            $token = Str::random(40);
            $executionMs = round((microtime(true) - $startTime) * 1000, 2);

            $ticket = HosxpVnAlertTicket::create([
                'token' => $token,
                'vn' => $ovst->vn,
                'hn' => $ovst->hn,
                'alert_type' => $primaryAlert['type'],
                'severity' => $primaryAlert['severity'],
                'title' => $primaryAlert['title'],
                'message' => $primaryAlert['message'],
                'recommendation' => $primaryAlert['recommendation'] ?? null,
                'payload' => [
                    'patient_name' => $maskedName,
                    'vstdate' => $ovst->vstdate,
                    'pttype' => $ovst->pttype,
                    'pttype_name' => $pttypeName,
                    'quality_score' => $qualityScore,
                    'quality_checklist' => $checklist,
                    'authen_code' => $authenCode,
                    'is_nhso_right' => $isNhsoRight,
                    'vital_signs' => $opdscreen ? [
                        'bps' => $opdscreen->bps,
                        'bpd' => $opdscreen->bpd,
                        'pulse' => $opdscreen->pulse,
                        'temperature' => $opdscreen->temperature,
                        'rr' => $opdscreen->rr,
                        'bw' => $opdscreen->bw,
                        'height' => $opdscreen->height,
                        'bmi' => $opdscreen->bmi,
                    ] : null,
                    'allergies' => $allergies,
                    'ordered_drugs' => $drugs,
                    'xray_orders' => $xrayOrdersPayload,
                    'cancelled_icd10_list' => $cancelledIcd10List,
                    'all_alerts' => $alerts,
                ],
                'source_host' => $sourceHost,
                'staff_name' => $staff,
                'computer_name' => $computerName,
                'expires_at' => now()->addHours(24),
            ]);

            // บันทึก Log ประวัติ
            HosxpVnAlertLog::create([
                'vn' => $ovst->vn,
                'hn' => $ovst->hn,
                'has_alert' => true,
                'severity' => $primaryAlert['severity'],
                'alert_title' => $primaryAlert['title'],
                'source_host' => $sourceHost,
                'computer_name' => $computerName,
                'staff_name' => $staff,
                'execution_time_ms' => $executionMs,
            ]);

            $deepLinkUrl = url("/settings/vn-script/view/{$token}");

            return [
                'has_alert' => true,
                'show_alert' => true,
                'severity' => $primaryAlert['severity'],
                'title' => $primaryAlert['title'],
                'message' => $primaryAlert['message'],
                'recommendation' => $primaryAlert['recommendation'] ?? null,
                'quality_score' => $qualityScore,
                'quality_checklist' => $checklist,
                'deep_link_url' => $deepLinkUrl,
                'deeplink_url' => $deepLinkUrl,
                'token' => $token,
                'ticket_id' => $ticket->id,
                'patient_name' => $maskedName,
                'vn' => $ovst->vn,
                'hn' => $ovst->hn,
                'execution_time_ms' => $executionMs,
                'source_host' => $sourceHost,
            ];
        } catch (Throwable $e) {
            $executionMs = round((microtime(true) - $startTime) * 1000, 2);
            return [
                'has_alert' => false,
                'error' => $e->getMessage(),
                'execution_time_ms' => $executionMs,
                'source_host' => $sourceHost,
            ];
        }
    }

    /**
     * ดึงสถิติภาพรวมของการเรียก vn_script
     *
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        $today = now()->toDateString();
        $totalToday = HosxpVnAlertLog::whereDate('created_at', $today)->count();
        $dangerToday = HosxpVnAlertLog::whereDate('created_at', $today)->where('severity', 'danger')->count();
        $warningToday = HosxpVnAlertLog::whereDate('created_at', $today)->where('severity', 'warning')->count();
        $avgTimeMs = (float) HosxpVnAlertLog::whereDate('created_at', $today)->avg('execution_time_ms');

        return [
            'total_today' => $totalToday,
            'danger_today' => $dangerToday,
            'warning_today' => $warningToday,
            'avg_time_ms' => round($avgTimeMs, 2),
        ];
    }

    /**
     * ดึงรายชื่อแผนกทั้งหมดจาก HOSxP (kskdepartment)
     *
     * @return array<int, array{depcode: string, name: string}>
     */
    public function getAvailableDepartments(): array
    {
        try {
            $deps = DB::connection($this->connection)
                ->table('kskdepartment')
                ->select('depcode', 'department')
                ->orderBy('depcode')
                ->get();

            return $deps->map(function ($d) {
                return [
                    'depcode' => (string) $d->depcode,
                    'name' => self::toUtf8($d->department) ?: (string) $d->depcode,
                ];
            })->all();
        } catch (\Throwable $e) {
            return [
                ['depcode' => '002', 'name' => 'ห้องคัดกรอง / ซักประวัติ (002)'],
                ['depcode' => '032', 'name' => 'ห้องตรวจโรค 7 (032)'],
            ];
        }
    }

    /**
     * ดึงรหัสแผนกที่ได้รับอนุญาตให้รันสคริปต์
     *
     * @return array<int, string>
     */
    public function getAllowedDepartments(): array
    {
        $rule = HosxpVnScriptRule::where('rule_code', 'department_filter')->first();
        if ($rule && ! empty($rule->config['allowed_depcodes'])) {
            return (array) $rule->config['allowed_depcodes'];
        }

        return ['002'];
    }

    /**
     * บันทึกรายการแผนกที่อนุญาต และอัปเดตไฟล์สคริปต์อัตโนมัติ
     *
     * @param  array<int, string>  $depcodes
     * @return array<int, string>
     */
    public function saveAllowedDepartments(array $depcodes): array
    {
        $depcodes = array_values(array_unique(array_filter(array_map('trim', $depcodes))));
        if (empty($depcodes)) {
            $depcodes = ['002'];
        }

        $allDeps = collect($this->getAvailableDepartments())->keyBy('depcode');
        $depNames = [];
        foreach ($depcodes as $code) {
            $depNames[$code] = $allDeps->get($code)['name'] ?? $code;
        }

        HosxpVnScriptRule::updateOrCreate(
            ['rule_code' => 'department_filter'],
            [
                'name' => 'แผนก/ห้องตรวจที่อนุญาตให้รันสคริปต์',
                'category' => 'system',
                'severity' => 'info',
                'description' => 'กำหนดรหัสแผนก depcode ที่จะเปิดใช้งานสคริปต์ใน HOSxP',
                'is_active' => true,
                'config' => [
                    'allowed_depcodes' => $depcodes,
                    'depcode_names' => $depNames,
                ],
                'order_num' => 99,
            ]
        );

        // สร้างและบันทึกไฟล์สคริปต์ลงดิสก์ทันที
        $this->updateScriptFiles($depcodes);

        return $depcodes;
    }

    /**
     * สร้างสคริปต์ Pascal Script ฉบับสมบูรณ์ที่ผูกกับแผนกที่ระบุ (Native HOSxP Architecture)
     */
    public function generatePascalScript(?array $allowedDeps = null, bool $withTestInputBox = false): string
    {
        return $this->generateFshhAlertPas($allowedDeps, $withTestInputBox);
    }

    /**
     * สคริปต์แจ้งเตือนทางคลินิก SMH Alert สำหรับ HOSxP V3 (โรงพยาบาลค่ายสุรสิงหนาท)
     * พัฒนาตามโครงสร้าง Native Pascal Script ของ HOSxP (ดัดแปลงจาก rheu_check และ ant_alert_u)
     * ไม่ใช้ OLE External HTTP เพื่อความเสถียร 100% และป้องกัน Access Violation ใน HOSMy.exe
     */
    public function generateFshhAlertPas(?array $allowedDeps = null, bool $withTestInputBox = false): string
    {
        $deps = $allowedDeps ?: $this->getAllowedDepartments();
        if (empty($deps) || count($deps) <= 3) {
            $deps = [
                '002', '003', '007', '008', '009', '010', '015', '016', '022',
                '026', '028', '031', '032', '033', '035', '036', '039',
                '041', '044', '047', '049', '053', '055', '056', '058',
                '060', '063',
            ];
        }

        // ดึงรายการรหัส ICD-10 ที่ถูกยกเลิกจาก app_db.cancel_icd10 มาฝังในสคริปต์ (แบ่งบรรทัดละ <= 180 ตัวอักษรสำหรับ FastScript)
        $cancelCodes = [];
        try {
            $cancelCodes = DB::connection('mysql')
                ->table('cancel_icd10')
                ->pluck('normalized_code')
                ->map(fn($c) => strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $c)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (Throwable $e) {
            $cancelCodes = [];
        }

        $cancelSqlExpr = "''";
        if (! empty($cancelCodes)) {
            $quoted = array_map(fn($c) => '"' . $c . '"', $cancelCodes);
            $lines = [];
            $current = '';
            foreach ($quoted as $q) {
                $sep = ($current === '') ? '' : ',';
                if (strlen($current . $sep . $q) > 170) {
                    $lines[] = "    '" . $current . ",'";
                    $current = $q;
                } else {
                    $current .= $sep . $q;
                }
            }
            if ($current !== '') {
                $lines[] = "    '" . $current . "'";
            }
            $cancelSqlExpr = implode(" +\r\n", $lines);
        }

        return <<<PASCAL
// =====================================================================
// SMH Clinical Quality & Safety Alert for HOSxP V3
// โรงพยาบาลค่ายสุรสิงหนาท (Surasinghanat Military Hospital - SMH)
// Native Pascal Script Architecture (Strictly matched with rheu_check)
// File Encoding: Windows-874 (TIS-620)
// =====================================================================
var
  fvn, fhn, ffname, flname, fage_str : string;
  fdepcode, fnow_str : string;
  fbps_str, fbpd_str, fpttype, fclaim : string;
  fallergy_text, furl, fchrome, flgn, fonlineid : string;
  fbw_str, fheight_str, fbmi_str : string;
  fegfr_str, fcontra_drugs, fexceed_drugs : string;
  fxray_unreported_items, fcancel_icd10 : string;
  fallergy_cnt, ftop, fresult, fcontra_cnt, fexceed_cnt, fxray_unreported_cnt : integer;
  fbps, fbpd : integer;
  fcrisis, fhighbp, fneed_authen, fmiss_cc, fimplausible : boolean;
  fmiss_smoke, fmiss_drink, fegfr_low, fhas_alert, fblock_dep, f_is_finance, f_is_doctor_room : boolean;
  f : TForm;
  img : TImage;
  cv : TCanvas;
  bt, bt2 : TButton;
begin
  fvn := '';
  try
    fvn := GetGlobalValue('VN');
  except
  end;
  if fvn = '' then
    exit;

  // 0. ตรวจสอบแผนก/จุดบริการที่ล็อกอิน (บล็อกแผนกทะเบียน, พยาธิ, รังสี, ห้องยา)
  fonlineid := get_onlineid;
  fdepcode := vartostr(getsqldata('select ifnull(depcode,"") from onlineuser where onlineid="' + fonlineid + '" limit 1'));
  if pos(',' + fdepcode + ',', ',001,004,005,013,042,045,062,') > 0 then
    exit;

  fblock_dep := (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and (department like "%ทะเบียน%" or department like "%รังสี%" or department like "%พยาธิ%" or department like "%จ่ายยา%" or department like "%รับยา%")') > 0);
  if fblock_dep then
    exit;

  fnow_str := FormatDateTime('yyyy-mm-dd hh:nn:ss', Now);

  // ตรวจสอบว่ากำลังใช้งานระบบออกใบเสร็จรับเงิน / ใบแจ้งหนี้ (ศูนย์เก็บเงิน 016 หรือเพิ่งบันทึก rcpt_debt ใน 10 วินาที)
  f_is_finance := (fdepcode = '016') or
    (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and (department like "%เก็บเงิน%" or department like "%การเงิน%" or department like "%ใบเสร็จ%")') > 0) or
    (getsqldata('select count(*) from rcpt_debt where vn="' + fvn + '" and abs(timestampdiff(second, concat(debt_date, " ", debt_time), "' + fnow_str + '")) <= 10') > 0);

  if not f_is_finance then
  begin
    // ป้องกันการเด้งตอนเริ่มส่งตรวจจากทะเบียน (ต้องมีข้อมูลซักประวัติ, วินิจฉัย, หรือ ER อย่างน้อย 1 ส่วน)
    if getsqldata('select (select count(*) from opdscreen where vn="' + fvn + '" and (ifnull(bw,0)>0 or ifnull(bps,0)>0 or trim(ifnull(cc,""))<>"")) + (select count(*) from ovstdiag where vn="' + fvn + '") + (select count(*) from er_regist where vn="' + fvn + '")') = 0 then
      exit;

    // ไม่แสดงแจ้งเตือนขณะสั่ง X-Ray หรือ Lab ในห้องตรวจ (ใช้เวลาเครื่อง Client เทียบกับ order_date_time ภายใน 8 วินาที ป้องกันเวลา Server/Client ต่างกัน)
    if getsqldata('select count(*) from xray_head where vn="' + fvn + '" and abs(timestampdiff(second, order_date_time, "' + fnow_str + '")) <= 8') > 0 then
      exit;
    if getsqldata('select count(*) from lab_head where vn="' + fvn + '" and abs(timestampdiff(second, concat(order_date, " ", order_time), "' + fnow_str + '")) <= 8') > 0 then
      exit;
  end;

  // ตรวจสอบ HN และชื่อผู้ป่วย
  fhn := vartostr(getsqldata('select hn from ovst where vn="' + fvn + '" '));
  if fhn = '' then
    exit;

  ffname := vartostr(getsqldata('select concat(ifnull(pname,""),ifnull(fname,"")) from patient where hn="' + fhn + '" '));
  flname := vartostr(getsqldata('select ifnull(lname,"") from patient where hn="' + fhn + '" '));
  fage_str := vartostr(getsqldata('select ifnull(timestampdiff(year, birthday, curdate()),"") from patient where hn="' + fhn + '" '));

  // 1. ตรวจสอบความสมเหตุสมผลของ นน. สส. BMI ตามช่วงอายุ (Plausibility Validation)
  fbw_str := vartostr(getsqldata('select ifnull(bw,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fheight_str := vartostr(getsqldata('select ifnull(height,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fbmi_str := vartostr(getsqldata('select ifnull(bmi,"-") from opdscreen where vn="' + fvn + '" limit 1'));
  fimplausible := (getsqldata('select count(*) from opdscreen s join ovst o on s.vn=o.vn join patient p on o.hn=p.hn where s.vn="' + fvn + '" and s.bw > 0 and s.height > 0 and ( (timestampdiff(year, p.birthday, curdate()) between 6 and 14 and (s.bw < 12 or s.bw > 100 or s.height < 80 or s.height > 185)) or (timestampdiff(year, p.birthday, curdate()) >= 15 and (s.bw < 25 or s.bw > 250 or s.height < 100 or s.height > 220)) or (timestampdiff(year, p.birthday, curdate()) < 6 and (s.bw < 1.5 or s.bw > 35 or s.height < 35 or s.height > 130)) or (s.bw > 120 and s.height < 100) or (s.bmi > 0 and (s.bmi < 10 or s.bmi > 65)) )') > 0);

  // 2. ตรวจสอบการคัดกรองบุหรี่และสุรา (Behavioral Screening)
  fmiss_smoke := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (smoking_type_id is null or trim(smoking_type_id) in ("","0"))') > 0);
  fmiss_drink := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (drinking_type_id is null or trim(drinking_type_id) in ("","0"))') > 0);

  // 3. ตรวจสอบความดันโลหิตล่าสุด (Hypertensive Alert - ใช้ค่าล่าสุดจาก opdscreen หรือ opdscreen_bp)
  fbps := getsqldata('select round(ifnull(bps,0)) from opdscreen where vn="' + fvn + '" order by vstdate desc, vsttime desc limit 1');
  fbpd := getsqldata('select round(ifnull(bpd,0)) from opdscreen where vn="' + fvn + '" order by vstdate desc, vsttime desc limit 1');
  if (fbps = 0) and (fbpd = 0) then
  begin
    if getsqldata('select count(*) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0)') > 0 then
    begin
      fbps := getsqldata('select round(ifnull(bps,0)) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0) order by screen_date desc, screen_time desc, opdscreen_bp_id desc limit 1');
      fbpd := getsqldata('select round(ifnull(bpd,0)) from opdscreen_bp where vn="' + fvn + '" and (bps > 0 or bpd > 0) order by screen_date desc, screen_time desc, opdscreen_bp_id desc limit 1');
    end;
  end;

  if fbps > 0 then fbps_str := inttostr(fbps) else fbps_str := '-';
  if fbpd > 0 then fbpd_str := inttostr(fbpd) else fbpd_str := '-';

  fcrisis := (fbps >= 180) or (fbpd >= 110);
  fhighbp := (not fcrisis) and (((fbps >= 160) and (fbps < 180)) or ((fbpd >= 100) and (fbpd < 110)));

  // 4. ตรวจสอบการขอรหัส Claim / Authen Code (ตรวจเฉพาะที่ระบบออกใบเสร็จ/ใบแจ้งหนี้ จาก rcpt_debt.sss_approval_code สำหรับสิทธิจ่ายตรง pttype=12)
  fneed_authen := False;
  if f_is_finance then
  begin
    fpttype := vartostr(getsqldata('select pttype from rcpt_debt where vn="' + fvn + '" order by debt_id desc limit 1'));
    if fpttype = '' then
      fpttype := vartostr(getsqldata('select pttype from ovst where vn="' + fvn + '" limit 1'));
    fclaim := vartostr(getsqldata('select trim(ifnull(sss_approval_code,"")) from rcpt_debt where vn="' + fvn + '" order by debt_id desc limit 1'));
    if (fpttype <> '') and (fclaim = '') then
    begin
      if (fpttype = '12') or (getsqldata('select count(*) from pttype where pttype="' + fpttype + '" and (pttype="12" or hipdata_code="OFC" or name like "%จ่ายตรง%")') > 0) then
        fneed_authen := True;
    end;
    if not fneed_authen then
      exit;
  end;

  // 5. ตรวจสอบประวัติการแพ้ยา (ตัดรายการยาที่ซ้ำกันออก Deduplication)
  fallergy_cnt := getsqldata('select count(distinct agent) from opd_allergy where hn="' + fhn + '" and agent is not null and trim(agent) <> ""');
  fallergy_text := '';
  if fallergy_cnt > 0 then
  begin
    fallergy_text := vartostr(getsqldata('select group_concat(distinct agent separator ", ") from opd_allergy where hn="' + fhn + '" and agent is not null and trim(agent) <> "" limit 1'));
    if length(fallergy_text) > 55 then
      fallergy_text := copy(fallergy_text, 1, 55) + '..';
  end;

  // 6. ตรวจสอบค่าไต eGFR และรายการยาเสี่ยงไต
  fegfr_str := vartostr(getsqldata('select round(g.egfr,1) from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1'));
  fegfr_low := (getsqldata('select count(*) from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 and g.egfr < 30 order by v.vstdate desc limit 1') > 0);

  // 6.1 ตรวจสอบยาที่ห้ามใช้ตามระดับ eGFR (Contraindicated)
  fcontra_cnt := getsqldata('select count(*) from opitemrece o where o.vn="' + fvn + '" and o.item_type="H" and ( ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 30 and o.icode in ("1560053","1560067","1620031","1630026","1640016","1660053","1670023") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and o.icode in ("1690084","1640033") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 20 and o.icode in ("1590011","1640014") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 25 and o.icode in ("1580014") ) )');
  fcontra_drugs := '';
  if fcontra_cnt > 0 then
  begin
    fcontra_drugs := vartostr(getsqldata('select group_concat(distinct d.name separator ", ") from opitemrece o join drugitems d on o.icode=d.icode where o.vn="' + fvn + '" and o.item_type="H" and ( ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 30 and o.icode in ("1560053","1560067","1620031","1630026","1640016","1660053","1670023") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and o.icode in ("1690084","1640033") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 20 and o.icode in ("1590011","1640014") ) or ( (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 25 and o.icode in ("1580014") ) ) limit 1'));
    if length(fcontra_drugs) > 45 then
      fcontra_drugs := copy(fcontra_drugs, 1, 45) + '..';
  end;

  // 6.2 ตรวจสอบขนาดยาเกินเพดาน Max (Empagliflozin 10 mg สั่งเกิน 10 mg/วัน เมื่อ eGFR < 45)
  fexceed_cnt := getsqldata('select count(*) from opitemrece o left join drugusage u on o.drugusage=u.drugusage where o.vn="' + fvn + '" and o.item_type="H" and o.icode in ("1590011","1640014") and (select g.egfr from ovst_gfr g join vn_stat v on g.vn=v.vn where v.hn="' + fhn + '" and g.egfr > 0 order by v.vstdate desc limit 1) < 45 and (ifnull(u.iperdose,1) * ifnull(u.iperday,1) > 1)');
  fexceed_drugs := '';
  if fexceed_cnt > 0 then
  begin
    fexceed_drugs := vartostr(getsqldata('select group_concat(distinct d.name separator ", ") from opitemrece o join drugitems d on o.icode=d.icode where o.vn="' + fvn + '" and o.item_type="H" and o.icode in ("1590011","1640014") limit 1'));
    if length(fexceed_drugs) > 45 then
      fexceed_drugs := copy(fexceed_drugs, 1, 45) + '..';
  end;

  // 7. ตรวจสอบอาการสำคัญ (CC)
  fmiss_cc := (getsqldata('select count(*) from opdscreen where vn="' + fvn + '" and (cc is null or trim(cc)="")') > 0);

  // 8. ตรวจสอบการสั่ง X-Ray และห้องรังสียืนยันล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ)
  fxray_unreported_cnt := getsqldata('select count(*) from xray_report r where r.vn="' + fvn + '" and r.confirm="Y" and (r.normal is null or trim(r.normal)="" or r.normal not in ("Y","N")) and r.examined_date is not null');
  fxray_unreported_items := '';
  if fxray_unreported_cnt > 0 then
  begin
    fxray_unreported_items := vartostr(getsqldata('select group_concat(distinct i.xray_items_name separator ", ") from xray_report r join xray_items i on r.xray_items_code=i.xray_items_code where r.vn="' + fvn + '" and r.confirm="Y" and (r.normal is null or trim(r.normal)="" or r.normal not in ("Y","N")) and r.examined_date is not null limit 1'));
    if length(fxray_unreported_items) > 48 then
      fxray_unreported_items := copy(fxray_unreported_items, 1, 48) + '..';
  end;

  // 9. ตรวจสอบรหัสวินิจฉัย ICD-10 ที่ถูกยกเลิก (cancel_icd10) - แสดงเฉพาะหน้าระบบงานห้องตรวจแพทย์เท่านั้น
  fcancel_icd10 := '';
  f_is_doctor_room := (not f_is_finance) and
    (fdepcode <> '002') and (fdepcode <> '003') and
    (getsqldata('select count(*) from onlineuser where onlineid="' + fonlineid + '" and department like "%คัดกรอง%"') = 0) and
    (getsqldata('select (select count(*) from ovst where vn="' + fvn + '" and trim(ifnull(doctor,""))<>"") + (select count(*) from ovstdiag where vn="' + fvn + '" and trim(ifnull(doctor,""))<>"")') > 0);
  if f_is_doctor_room then
  begin
    fcancel_icd10 := vartostr(getsqldata(
      'select group_concat(distinct icd10 separator ", ") from ovstdiag where vn="' + fvn + '" and upper(replace(trim(icd10),".","")) in (' +
{$cancelSqlExpr} +
      ') limit 1'
    ));
    if length(fcancel_icd10) > 45 then
      fcancel_icd10 := copy(fcancel_icd10, 1, 45) + '..';
  end;

  // รวมเงื่อนไขการแจ้งเตือน
  if f_is_finance then
  begin
    // ในหน้าการเงิน/ใบเสร็จ ให้แสดงเฉพาะแจ้งเตือน Authen Code เท่านั้น (ปิดแจ้งเตือนคลินิกอื่นทั้งหมด)
    fcrisis := False;
    fhighbp := False;
    fimplausible := False;
    fmiss_smoke := False;
    fmiss_drink := False;
    fmiss_cc := False;
    fallergy_cnt := 0;
    fcontra_cnt := 0;
    fexceed_cnt := 0;
    fegfr_low := False;
    fxray_unreported_cnt := 0;
    fcancel_icd10 := '';
  end;

  fhas_alert := False;
  if fcrisis or fhighbp then fhas_alert := True;
  if fneed_authen then fhas_alert := True;
  if fallergy_cnt > 0 then fhas_alert := True;
  if fimplausible then fhas_alert := True;
  if fmiss_smoke or fmiss_drink then fhas_alert := True;
  if (fcontra_cnt > 0) or (fexceed_cnt > 0) or fegfr_low then fhas_alert := True;
  if fmiss_cc then fhas_alert := True;
  if fxray_unreported_cnt > 0 then fhas_alert := True;
  if fcancel_icd10 <> '' then fhas_alert := True;

  if not fhas_alert then
    exit;

  // ดึงชื่อ User ในระบบ HOSxP เพื่อเชื่อมต่อ SSO อัตโนมัติ
  fonlineid := get_onlineid;
  flgn := vartostr(getsqldata('select kskloginname from onlineuser where onlineid="' + fonlineid + '" limit 1'));

  // กำหนด Web URL และ Chrome Path
  fchrome := 'C:\Program Files\Google\Chrome\Application\chrome.exe';
  furl := 'http://192.168.1.214/sss/my-app/public/login?hosxp_user=' + flgn + '&vn=' + fvn;

  // สร้างหน้าต่างแจ้งเตือน (TForm) ตามแบบ rheu_check
  f := TForm.Create(nil);
  f.Caption := 'ระบบแจ้งเตือนความปลอดภัยคลินิก (SMH Alert)  HN ' + fhn;
  f.Position := poScreenCenter;
  f.BorderStyle := bsDialog;
  f.Width := 800;
  f.Height := 600;

  img := TImage.Create(f);
  img.Parent := f;
  img.Left := 0;
  img.Top := 0;
  img.Width := f.ClientWidth;
  img.Height := 900;
  img.Picture.Bitmap.Width := f.ClientWidth;
  img.Picture.Bitmap.Height := 900;

  cv := img.Picture.Bitmap.Canvas;
  cv.Brush.Color := clWhite;
  cv.Pen.Color := clWhite;
  cv.Rectangle(0, 0, f.ClientWidth, 900);
  cv.Font.Style := fsBold;
  cv.Font.Name := f.Font.Name;

  // หัวเรื่อง Header
  ftop := 16;
  cv.Font.Size := 15;
  cv.Font.Color := clNavy;
  cv.TextOut(24, ftop, 'ระบบแจ้งเตือนความปลอดภัยและคุณภาพบริการ (SMH Alert)');
  ftop := ftop + 32;

  // ข้อมูลคนไข้
  cv.Font.Size := 12;
  cv.Font.Color := clBlack;
  cv.TextOut(24, ftop, 'ชื่อ-สกุล:  ' + ffname + '  ' + flname + ' (อายุ ' + fage_str + ' ปี)');
  cv.TextOut(440, ftop, 'HN: ' + fhn);
  cv.TextOut(590, ftop, 'VN: ' + fvn);
  ftop := ftop + 24;

  cv.Pen.Color := clSilver;
  cv.MoveTo(24, ftop);
  cv.LineTo(f.ClientWidth - 24, ftop);
  ftop := ftop + 12;

  // 1. แจ้งเตือนความดันโลหิตสูง
  if fcrisis then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 3;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ภาวะความดันโลหิตสูงวิกฤต (Hypertensive Crisis) !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  พัก 15 นาที วัดซ้ำ และรายงานแพทย์ทันที');
    ftop := ftop + 70;
  end
  else if fhighbp then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ความดันโลหิตสูงระดับ 2 (High BP Alert)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'BP ปัจจุบัน: ' + fbps_str + '/' + fbpd_str + ' mmHg  ->  แนะนำจัดคิวเข้าห้องตรวจและวัดซ้ำ');
    ftop := ftop + 70;
  end;

  // 2. แจ้งเตือน eGFR และการปรับขนาดยาไต
  if fcontra_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ห้ามใช้ยาตามเกณฑ์ไตเสื่อม (Contraindicated Renal Drugs) !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min | พบยาที่ห้ามใช้: ' + fcontra_drugs);
    ftop := ftop + 70;
  end
  else if fexceed_cnt > 0 then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ขนาดยาเกินเพดาน Max ตามช่วง eGFR (Empagliflozin Max 10 mg/วัน)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min | สั่งเกิน 1 เม็ด/วัน (Max 10 mg): ' + fexceed_drugs);
    ftop := ftop + 70;
  end
  else if fegfr_low then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ผู้ป่วยไตวายเรื้อรังรุนแรง Stage 4-5 (eGFR < 30 ml/min/1.73m2)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 32, 'eGFR ล่าสุด: ' + fegfr_str + ' ml/min  ->  ระมัดระวังการสั่งใช้ยาทุกกลุ่มที่ขับออกทางไต');
    ftop := ftop + 70;
  end;

  // 3. แจ้งเตือนประวัติแพ้ยา (Deduplicated)
  if fallergy_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ประวัติการแพ้ยา (Drug Allergy Alert) - พบ ' + inttostr(fallergy_cnt) + ' รายการ');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รายการยาที่แพ้:  ' + fallergy_text);
    ftop := ftop + 70;
  end;

  // 4. แจ้งเตือนข้อมูลน้ำหนัก ส่วนสูง BMI ผิดปกติหรืออาจลงข้อมูลผิด (Plausibility Error)
  if fimplausible then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'โปรดตรวจสอบข้อมูล นน./ส่วนสูง/BMI อาจบันทึกผิดพลาด !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'อายุ ' + fage_str + ' ปี | นน. ' + fbw_str + ' กก. | สส. ' + fheight_str + ' ซม. | BMI ' + fbmi_str + ' (อาจพิมพ์ผิดหรือสลับช่อง)');
    ftop := ftop + 70;
  end;

  // 5. แจ้งเตือน Authen Code
  if fneed_authen then
  begin
    cv.Pen.Color := clBlue;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 56);
    cv.LineTo(24, ftop + 56);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 12;
    cv.Font.Color := clBlue;
    cv.TextOut(36, ftop + 6, 'ยังไม่มีเลข Authen / Approval Code (สิทธิจ่ายตรง pttype=12)');
    cv.Font.Size := 11;
    cv.Font.Color := clNavy;
    cv.TextOut(36, ftop + 28, 'ไม่พบเลข sss_approval_code ใน rcpt_debt กรุณาขอรหัสอนุมัติสิทธิจ่ายตรงให้เรียบร้อย');
    ftop := ftop + 66;
  end;

  // 6. แจ้งเตือนคัดกรองบุหรี่/สุรา/CC ไม่ครบ
  if fmiss_smoke or fmiss_drink or fmiss_cc then
  begin
    cv.Pen.Color := clGray;
    cv.Pen.Width := 1;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 56);
    cv.LineTo(24, ftop + 56);
    cv.LineTo(24, ftop);

    cv.Font.Size := 12;
    cv.Font.Color := clBlack;
    cv.TextOut(36, ftop + 6, 'ตรวจสอบความสมบูรณ์ของการบันทึกข้อมูลคัดกรอง:');
    cv.Font.Size := 10;
    cv.Font.Color := clGray;
    if fmiss_smoke and fmiss_drink then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการสูบบุหรี่และการดื่มสุรา')
    else if fmiss_smoke then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการสูบบุหรี่')
    else if fmiss_drink then
      cv.TextOut(36, ftop + 28, '- ยังไม่คัดกรองการดื่มสุรา')
    else if fmiss_cc then
      cv.TextOut(36, ftop + 28, '- ยังไม่ระบุอาการสำคัญ (CC)');
    ftop := ftop + 66;
  end;

  // 7. แจ้งเตือนผล X-Ray ล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ)
  if fxray_unreported_cnt > 0 then
  begin
    cv.Pen.Color := clRed;
    cv.Pen.Width := 2;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'ผล X-Ray ล้างฟิลม์แล้ว แต่ยังไม่ได้ลงผล (ปกติ/ผิดปกติ) !! (' + inttostr(fxray_unreported_cnt) + ' รายการ)');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รายการ: ' + fxray_unreported_items + '  -> กรุณาลงผลการอ่านฟิลม์');
    ftop := ftop + 70;
  end;

  // 8. แจ้งเตือนรหัสวินิจฉัยที่ถูกยกเลิก (เฉพาะหน้าระบบงานห้องตรวจแพทย์ - กรอบเตือนพิเศษ 2 ชั้น)
  if fcancel_icd10 <> '' then
  begin
    cv.Pen.Color := clYellow;
    cv.Pen.Width := 6;
    cv.MoveTo(22, ftop - 2);
    cv.LineTo(f.ClientWidth - 22, ftop - 2);
    cv.LineTo(f.ClientWidth - 22, ftop + 62);
    cv.LineTo(22, ftop + 62);
    cv.LineTo(22, ftop - 2);

    cv.Pen.Color := clRed;
    cv.Pen.Width := 3;
    cv.MoveTo(24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop);
    cv.LineTo(f.ClientWidth - 24, ftop + 60);
    cv.LineTo(24, ftop + 60);
    cv.LineTo(24, ftop);
    cv.Pen.Width := 1;

    cv.Font.Size := 13;
    cv.Font.Color := clRed;
    cv.TextOut(36, ftop + 6, 'พบรหัสวินิจฉัยที่ถูกยกเลิก (' + fcancel_icd10 + ') !!');
    cv.Font.Size := 11;
    cv.Font.Color := clMaroon;
    cv.TextOut(36, ftop + 32, 'รหัสนี้ไม่มีในระบบเรียกเก็บเงิน NHSO กรุณาตรวจสอบ พิจารณาใช้รหัสอื่น');
    ftop := ftop + 70;
  end;

  // กรอบสีน้ำเงินรอบทั้งหน้าต่าง
  cv.Pen.Color := clNavy;
  cv.Pen.Width := 3;
  cv.MoveTo(8, 8);
  cv.LineTo(f.ClientWidth - 8, 8);
  cv.LineTo(f.ClientWidth - 8, ftop + 6);
  cv.LineTo(8, ftop + 6);
  cv.LineTo(8, 8);
  cv.Pen.Width := 1;
  img.Height := ftop + 12;

  // ปุ่มกด รับทราบ / ปิดหน้าต่าง
  bt := TButton.Create(f);
  bt.Parent := f;
  bt.Caption := 'รับทราบ / ปิดหน้าต่าง (Enter)';
  bt.Width := 230;
  bt.Height := 44;
  bt.Font.Size := 12;
  bt.Font.Style := fsBold;
  bt.Default := True;
  bt.Cancel := True;
  bt.ModalResult := mrOk;
  bt.Left := 24;
  bt.Top := ftop + 16;

  // ปุ่มเปิดดูข้อมูลใน SMH
  bt2 := TButton.Create(f);
  bt2.Parent := f;
  bt2.Caption := 'เปิดดูข้อมูลใน SMH';
  bt2.Width := 250;
  bt2.Height := 44;
  bt2.Font.Size := 12;
  bt2.Font.Style := fsBold;
  bt2.ModalResult := mrYes;
  bt2.Left := bt.Left + bt.Width + 16;
  bt2.Top := bt.Top;

  f.Height := ftop + 115;

  fresult := f.ShowModal;
  while fresult = mrYes do
  begin
    WinExec('"'+fchrome+'" --new-window "'+furl+'"');
    fresult := f.ShowModal;
  end;
  f.Free;
end;
PASCAL;
    }

    /**
     * อัปเดตไฟล์สคริปต์ทั้งหมดบนดิสก์และสร้าง zip ใหม่
     */
    public function updateScriptFiles(?array $allowedDeps = null): void
    {
        $deps = $allowedDeps ?: $this->getAllowedDepartments();
        $scriptsDir = public_path('hosxp_scripts');
        if (! is_dir($scriptsDir)) {
            mkdir($scriptsDir, 0755, true);
        }
        $singleDir = public_path('hosxp_script');
        if (! is_dir($singleDir)) {
            mkdir($singleDir, 0755, true);
        }

        // 1. สร้างสคริปต์ fshh_alert.pas (Native HOSxP Architecture) เข้ารหัส TIS-620/Windows-874
        $prodScript = $this->generateFshhAlertPas($deps, false);
        $tis620ProdScript = @iconv('UTF-8', 'TIS-620//IGNORE', $prodScript) ?: $prodScript;
        
        file_put_contents($scriptsDir . '/fshh_alert.pas', $tis620ProdScript);
        file_put_contents($scriptsDir . '/fshh_alert.dfm', '');
        file_put_contents($singleDir . '/fshh_alert.pas', $tis620ProdScript);
        file_put_contents($singleDir . '/fshh_alert.dfm', '');

        // 2. สร้าง Hook Script สำหรับเรียก fshh_alert (เฉพาะ SYS_VN_SCRIPT เพื่อไม่ให้เด้งซ้ำ)
        $emptyHook = "begin\r\nend;\r\n";
        $hookScript = "begin\r\n  RunHOSxP_ScriptProgram('fshh_alert');\r\nend;\r\n";
        file_put_contents($scriptsDir . '/SYS_VN_PRE_SCRIPT.pas', $emptyHook);
        file_put_contents($scriptsDir . '/SYS_VN_SCRIPT.pas', $hookScript);
        file_put_contents($scriptsDir . '/SYS_VN_POST_SCRIPT.pas', $emptyHook);

        // 3. สร้างสคริปต์สำหรับทดสอบ (มี InputBox)
        $testScript = $this->generateFshhAlertPas($deps, true);
        $tis620TestScript = @iconv('UTF-8', 'TIS-620//IGNORE', $testScript) ?: $testScript;
        file_put_contents($scriptsDir . '/HOSXP_SQL_QUERY_SCRIPT.pas', $tis620TestScript);

        // 4. สร้างไฟล์คำสั่ง SQL ติดตั้งอัตโนมัติใน HOSxP
        $installSql = $this->generateHosxpInstallSql($deps);
        file_put_contents($scriptsDir . '/HOSXP_INSTALL_ALL_IN_ONE.sql', $installSql);
        file_put_contents($scriptsDir . '/fshh_alert_install.sql', $installSql);

        // 5. คู่มือ README_GUIDE.txt
        $readmeGuide = <<<README
================================================================================
ระบบแจ้งเตือนความปลอดภัยคลินิก SMH Clinical Alert สำหรับ HOSxP V3
โรงพยาบาลค่ายสุรสิงหนาท (Surasinghanat Military Hospital - SMH)
================================================================================

ไฟล์ในชุดติดตั้ง:
  - fshh_alert.pas             : สคริปต์หลัก (Windows-874 / TIS-620 ห้ามแปลงเป็น UTF-8)
  - fshh_alert.dfm             : ไฟล์คู่หูฟอร์ม (ไฟล์ว่าง ต้องวางคู่กับ .pas)
  - HOSXP_INSTALL_ALL_IN_ONE.sql: ไฟล์ SQL ติดตั้งอัตโนมัติ
  - fshh_alert_install.sql     : คำสั่ง SQL สำหรับลงทะเบียน fshh_alert ใน sys_app_script

การติดตั้งมี 2 วิธี (เลือกวิธีใดวิธีหนึ่ง):

--------------------------------------------------------------------------------
วิธีที่ 1: ติดตั้งผ่านคำสั่ง SQL (แนะนำ - รวดเร็วที่สุด)
--------------------------------------------------------------------------------
1. เปิดโปรแกรม Navicat หรือ HOSxP SQL Query Tool
2. เปิดไฟล์ HOSXP_INSTALL_ALL_IN_ONE.sql แล้วกด Exec / Run
3. ระบบจะทำการ:
   - บันทึกสคริปต์ fshh_alert เข้าสู่ sys_app_script (ID 20)
   - เชื่อมต่อจุดตรวจจับใน SYS_VN_PRE_SCRIPT, SYS_VN_SCRIPT, SYS_VN_POST_SCRIPT
   - อนุญาตจุดบริการ 002, 049, 032 ให้ใช้งานอัตโนมัติ

--------------------------------------------------------------------------------
วิธีที่ 2: ติดตั้งผ่านตัวแก้ไขสคริปต์ใน HOSxP (Script Editor)
--------------------------------------------------------------------------------
1. แตกไฟล์ zip และคัดลอกโฟลเดอร์ที่มี fshh_alert.pas และ fshh_alert.dfm วางคู่กัน
2. ใน HOSxP V3 ไปที่เมนู Tools > ตัวแก้ไขสคริปต์ (Script Editor)
3. กดปุ่ม Open / Load แล้วเลือกไฟล์ fshh_alert.pas
4. กดปุ่ม Execute เพื่อทดสอบกับคนไข้ปัจจุบัน
5. กดปุ่ม บันทึก (Save) โดยตั้งชื่อว่า "fshh_alert"
6. ใน SYS_VN_PRE_SCRIPT ใส่คำสั่ง:
   RunHOSxP_ScriptProgram('fshh_alert');
================================================================================
README;
        file_put_contents($scriptsDir . '/README_GUIDE.txt', @iconv('UTF-8', 'TIS-620//IGNORE', $readmeGuide) ?: $readmeGuide);

        // 6. อัปเดต ZIP (Silent fail if ZipArchive cannot write temp files)
        try {
            if (class_exists('ZipArchive')) {
                $zip = new \ZipArchive();
                $zipPath = $scriptsDir . '/hosxp_scripts.zip';
                if (file_exists($zipPath)) {
                    @unlink($zipPath);
                }
                if ($zip->open($zipPath, \ZipArchive::CREATE) === true) {
                    foreach (glob($scriptsDir . '/*.pas') as $f) {
                        $zip->addFile($f, basename($f));
                    }
                    foreach (glob($scriptsDir . '/*.dfm') as $f) {
                        $zip->addFile($f, basename($f));
                    }
                    foreach (glob($scriptsDir . '/*.sql') as $f) {
                        $zip->addFile($f, basename($f));
                    }
                    if (file_exists($scriptsDir . '/README_GUIDE.txt')) {
                        $zip->addFile($scriptsDir . '/README_GUIDE.txt', 'README_GUIDE.txt');
                    }
                    @$zip->close();
                }
            }
        } catch (\Throwable $e) {
            // Ignore zip failure on Windows Apache temp restrictions
        }
    }

    /**
     * สร้างคำสั่ง SQL สำหรับติดตั้งลง HOSxP อัตโนมัติ (One-Click SQL Setup)
     */
    public function generateHosxpInstallSql(?array $allowedDeps = null): string
    {
        $deps = $allowedDeps ?: $this->getAllowedDepartments();
        if (empty($deps) || count($deps) <= 3) {
            $deps = [
                '002', '003', '007', '008', '009', '010', '015', '016', '022',
                '026', '028', '031', '032', '033', '035', '036', '039',
                '041', '044', '047', '049', '053', '055', '056', '058',
                '060', '063',
            ];
        }

        // ดึงรายการรหัส ICD-10 ที่ถูกยกเลิกจาก app_db.cancel_icd10 มาฝังในสคริปต์ (แบ่งบรรทัดละ <= 180 ตัวอักษรสำหรับ FastScript)
        $cancelCodes = [];
        try {
            $cancelCodes = DB::connection('mysql')
                ->table('cancel_icd10')
                ->pluck('normalized_code')
                ->map(fn($c) => strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $c)))
                ->filter()
                ->unique()
                ->values()
                ->all();
        } catch (Throwable $e) {
            $cancelCodes = [];
        }

        $cancelSqlExpr = "''";
        if (! empty($cancelCodes)) {
            $quoted = array_map(fn($c) => '"' . $c . '"', $cancelCodes);
            $lines = [];
            $current = '';
            foreach ($quoted as $q) {
                $sep = ($current === '') ? '' : ',';
                if (strlen($current . $sep . $q) > 170) {
                    $lines[] = "    '" . $current . ",'";
                    $current = $q;
                } else {
                    $current .= $sep . $q;
                }
            }
            if ($current !== '') {
                $lines[] = "    '" . $current . "'";
            }
            $cancelSqlExpr = implode(" +\r\n", $lines);
        }

        $depValues = implode(",\n", array_map(fn($d) => "('{$d}')", $deps));
        $prodScript = $this->generateFshhAlertPas($deps, false);
        
        // แปลงข้อความสคริปต์เป็น TIS-620 แล้วแปลงเป็น Hex Literal แบ่งเป็นบรรทัดละ 120 ตัวอักษร
        // ป้องกัน buffer overflow และปัญหาภาษาไทยเพี้ยนใน HOSMy.exe
        $tis620Script = @iconv('UTF-8', 'TIS-620//IGNORE', $prodScript) ?: $prodScript;
        $hexChunks = str_split(bin2hex($tis620Script), 120);
        $hexScript = "CONCAT(\n    0x" . implode(",\n    0x", $hexChunks) . "\n  )";

        // Hook caller: ทำงานเฉพาะ SYS_VN_POST_SCRIPT (ตอนบันทึก) เพื่อไม่ให้เด้งหน้าทะเบียน/ตอนส่งตรวจ
        $emptyHook = "begin\r\nend;\r\n";
        $hexEmptyHook = '0x' . bin2hex($emptyHook);
        $hookScript = "begin\r\n  RunHOSxP_ScriptProgram('fshh_alert');\r\nend;\r\n";
        $hexHook = '0x' . bin2hex($hookScript);

        // DFM ฟอร์มว่างมาตรฐานสำหรับ HOSxP Script Engine
        $hexDfm = "''";

        return <<<SQL
-- =========================================================================
-- คำสั่ง SQL ติดตั้งระบบ FSHH Clinical Alert ในฐานข้อมูล HOSxP
-- พัฒนาตามสถาปัตยกรรม Native HOSxP Script (แบบเดียวกับ rheu_check)
-- =========================================================================

-- 1. เพิ่มห้องตรวจที่อนุญาตให้รันสคริปต์ (002 จุดซักประวัติ, 049, 032)
REPLACE INTO depcode_vn_script_allow (depcode) VALUES
{$depValues};

-- 2. ติดตั้งสคริปต์หลัก fshh_alert ใน sys_app_script (รหัส 20)
REPLACE INTO sys_app_script (app_script_id, script_name, allow_user_run, update_date_time, script_text, script_dfm)
VALUES 
(20, 'fshh_alert', 'Y', NOW(), {$hexScript}, {$hexDfm});

-- 3. เชื่อมต่อจุดตรวจจับตอนบันทึก (เฉพาะ SYS_VN_SCRIPT เพื่อไม่ให้ Popup เด้งซ้ำหลายรอบ):
--    - SYS_VN_PRE_SCRIPT  (รหัส 10: ปิดไว้ไม่ให้เด้งตอนส่งตรวจจากทะเบียน)
--    - SYS_VN_SCRIPT      (รหัส 11: ทำงานตอนบันทึกข้อมูลใน HOSxP V3 เพียงจุดเดียว)
--    - SYS_VN_POST_SCRIPT (รหัส 12: ปิดไว้ป้องกันเด้งซ้ำกับ SYS_VN_SCRIPT)
REPLACE INTO sys_app_script (app_script_id, script_name, allow_user_run, update_date_time, script_text, script_dfm)
VALUES 
(10, 'SYS_VN_PRE_SCRIPT', 'Y', NOW(), {$hexEmptyHook}, {$hexDfm}),
(11, 'SYS_VN_SCRIPT', 'Y', NOW(), {$hexHook}, {$hexDfm}),
(12, 'SYS_VN_POST_SCRIPT', 'Y', NOW(), {$hexEmptyHook}, {$hexDfm});
SQL;
    }

    /**
     * สร้างโค้ด Pascal Script สำหรับ SYS_VN_SCRIPT ใน System Setting (แนวทาง youant.net)
     */
    public function generateSystemEventScript(?string $customApiUrl = null): string
    {
        return $this->generatePascalScript($this->getAllowedDepartments(), false);
    }
    public function generatePascalProcedure(?string $customApiUrl = null): string
    {
        $apiUrl = $customApiUrl ?: url('/api/hosxp/vn-check');

        return <<<PASCAL
// =========================================================================
// เพิ่มโค้ด 2 ฟังก์ชันนี้ลงในส่วน implementation ของฟอร์มเดิม
// =========================================================================

function ExtractJsonValue(const JsonText, Key: string): string;
var
  SearchKey, Sub: string;
  P1, P2: Integer;
begin
  Result := '';
  SearchKey := '"' + Key + '":"';
  P1 := Pos(SearchKey, JsonText);
  if P1 > 0 then
  begin
    P1 := P1 + Length(SearchKey);
    Sub := Copy(JsonText, P1, Length(JsonText) - P1 + 1);
    P2 := Pos('"', Sub);
    if P2 > 0 then
      Result := Copy(Sub, 1, P2 - 1);
  end;
end;

procedure CheckVnWithWebApp(VN: string);
var
  Http: Variant;
  JsonPayload, ResponseText, DeepLinkUrl, Title: string;
  ApiUrl: string;
  UserChoice: Integer;
begin
  if Trim(VN) = '' then Exit;

  ApiUrl := '{$apiUrl}';

  try
    try
      Http := CreateOleObject('MSXML2.ServerXMLHTTP.6.0');
    except
      Http := CreateOleObject('MSXML2.ServerXMLHTTP');
    end;

    Http.Open('POST', ApiUrl, False);
    Http.SetRequestHeader('Content-Type', 'application/json; charset=utf-8');
    Http.SetRequestHeader('Accept', 'application/json');
    Http.SetTimeouts(500, 1000, 1000, 1500);

    JsonPayload := '{"vn":"' + VN + '","computer_name":"' + GetComputerName + '"}';
    Http.Send(JsonPayload);

    if Http.Status = 200 then
    begin
      ResponseText := Http.ResponseText;

      if Pos('"has_alert":true', ResponseText) > 0 then
      begin
        DeepLinkUrl := ExtractJsonValue(ResponseText, 'deep_link_url');
        Title := ExtractJsonValue(ResponseText, 'title');
        if Trim(Title) = '' then
          Title := 'Clinical Alert';

        UserChoice := MessageDlg(Title + #13#10#13#10 + 
                                 'Do you want to view details on Web App?', 
                                 mtInformation, [mbYes, mbNo], 0);

        if (UserChoice = mrYes) and (Trim(DeepLinkUrl) <> '') then
        begin
          ShellExecute(0, 'open', PChar(DeepLinkUrl), nil, nil, 1);
        end;
      end;
    end;

  except
    // Silent fail
  end;
end;
PASCAL;
    }
}
