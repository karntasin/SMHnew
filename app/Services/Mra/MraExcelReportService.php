<?php

namespace App\Services\Mra;

use App\Models\Mra\MraAudit;
use App\Models\Mra\MraAuditDetail;
use App\Models\Mra\MraCategory;
use App\Models\Mra\MraCriteria;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MraExcelReportService
{
    private const HOSPITAL_NAME = 'โรงพยาบาลค่ายสุรสิงหนาท';
    private const FONT_FAMILY = 'TH SarabunPSK';

    /**
     * สร้าง Spreadsheet รายงาน MRA ที่มี 3 Sheet:
     * Sheet 1: IPD (ตามโครงสร้าง mra.xlsx)
     * Sheet 2: OPD-ER (ตามโครงสร้าง mra2.xlsx)
     * Sheet 3: รายละเอียดทุกแฟ้ม (All Charts Case Details)
     */
    public function generateReport(string $fromDate, string $toDate, string $auditTarget = 'all'): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0); // ลบ default sheet

        // 1. สร้าง Sheet ผู้ป่วยใน (IPD)
        $ipdSheet = $spreadsheet->createSheet();
        $ipdSheet->setTitle('IPD');
        $this->buildIpdSheet($ipdSheet, $fromDate, $toDate, $auditTarget);

        // 2. สร้าง Sheet ผู้ป่วยนอก/ฉุกเฉิน (OPD-ER)
        $opdSheet = $spreadsheet->createSheet();
        $opdSheet->setTitle('OPD-ER');
        $this->buildOpdSheet($opdSheet, $fromDate, $toDate, $auditTarget);

        // 3. สร้าง Sheet รายละเอียดผลการตรวจรายแฟ้ม (รายละเอียดทุกแฟ้มพร้อมสรุปผล)
        $detailSheet = $spreadsheet->createSheet();
        $detailSheet->setTitle('รายละเอียดทุกแฟ้ม');
        $this->buildAllFilesSheet($detailSheet, $fromDate, $toDate, $auditTarget);

        // ให้เปิดที่หน้า IPD เสมอ
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * สร้าง Sheet IPD ตามแบบ mra.xlsx
     */
    private function buildIpdSheet(Worksheet $sheet, string $fromDate, string $toDate, string $auditTarget = 'all'): void
    {
        $fromCarbon = Carbon::parse($fromDate);
        $toCarbon = Carbon::parse($toDate);
        $buddhistYear = $toCarbon->year + 543;
        $periodText = $this->formatThaiDate($fromCarbon) . ' - ' . $this->formatThaiDate($toCarbon);

        $targetLabel = match ($auditTarget) {
            'internal' => ' [วัตถุประสงค์: ตรวจสอบภายใน (Internal Audit)]',
            'rta' => ' [วัตถุประสงค์: ส่ง ทบ.]',
            default => '',
        };
        $dateTypeLabel = match ($auditTarget) {
            'internal' => 'ช่วงวันที่รับบริการ',
            'rta' => 'ช่วงวันที่ตรวจสอบ',
            default => 'ช่วงวันที่',
        };

        // ดึงข้อมูลการตรวจ IPD ตามเงื่อนไขวัตถุประสงค์และช่วงเวลา
        $ipdQuery = MraAudit::where('audit_type', 'ipd')
            ->whereIn('status', ['audited', 'corrected']);

        if ($auditTarget === 'internal') {
            $ipdQuery->where('audit_target', 'internal')
                ->whereDate('visit_date', '>=', $fromDate)
                ->whereDate('visit_date', '<=', $toDate);
        } elseif ($auditTarget === 'rta') {
            $ipdQuery->where('audit_target', 'rta')
                ->whereDate('audited_at', '>=', $fromDate)
                ->whereDate('audited_at', '<=', $toDate);
        } else {
            $ipdQuery->where(function ($q) use ($fromDate, $toDate) {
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

        $ipdAudits = $ipdQuery->get();

        $ipdAuditIds = $ipdAudits->pluck('id')->toArray();
        $totalIpdCharts = count($ipdAuditIds);

        // ดึงรายละเอียดผลตรวจทั้งหมดของกลุ่มนี้
        $details = empty($ipdAuditIds)
            ? collect()
            : MraAuditDetail::whereIn('mra_audit_id', $ipdAuditIds)->get();

        // หมวดหมู่ IPD 12 หมวด
        $categories = MraCategory::active()
            ->forAuditType('ipd')
            ->orderBy('sort_order')
            ->with(['criteria' => function ($q) {
                $q->where('is_active', true)->orderBy('sort_order');
            }])
            ->get();

        // 1. หัวตาราง
        $sheet->mergeCells('A1:O1');
        $sheet->setCellValue('A1', 'รายงานสรุปผลการตรวจประเมินคุณภาพการบันทึกเวชระเบียน ผู้ป่วยใน (รวมคะแนนทุกแฟ้มที่รับตรวจ)');

        $sheet->mergeCells('A2:O2');
        $sheet->setCellValue('A2', "Medical Record Audit Report (IPD) ประจำปี {$buddhistYear} ({$dateTypeLabel} {$periodText}){$targetLabel}");

        $sheet->mergeCells('A3:O3');
        $sheet->setCellValue('A3', 'ชื่อหน่วย รพ. ' . self::HOSPITAL_NAME);

        // กำหนดหัวคอลัมน์แถว 4 และ 5
        $sheet->mergeCells('A4:A5');
        $sheet->setCellValue('A4', 'No');

        $sheet->mergeCells('B4:B5');
        $sheet->setCellValue('B4', 'Content of medical record');

        $sheet->mergeCells('C4:K4');
        $sheet->setCellValue('C4', 'เกณฑ์ข้อที่ (คะแนน)');

        // แถว 5: เกณฑ์ข้อที่ 1-9
        for ($i = 1; $i <= 9; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2 + $i); // C=3 ... K=11
            $sheet->setCellValue($colLetter . '5', $i);
        }

        $sheet->mergeCells('L4:L5');
        $sheet->setCellValue('L4', 'จำนวนแฟ้ม');

        $sheet->mergeCells('M4:M5');
        $sheet->setCellValue('M4', 'คะแนนเต็ม (Full score)');

        $sheet->mergeCells('N4:N5');
        $sheet->setCellValue('N4', 'คะแนนที่ได้ (Sum Score)');

        $sheet->mergeCells('O4:O5');
        $sheet->setCellValue('O4', 'ค่าเฉลี่ย(%)');

        // 2. เติมข้อมูลแถว 6 ถึง 17 (12 หมวด)
        $currentRow = 6;
        $totalFullScore = 0;
        $totalSumScore = 0;

        foreach ($categories as $index => $cat) {
            $catNum = $index + 1;
            $catCriteria = $cat->criteria->sortBy('sort_order')->values();
            $critIds = $catCriteria->pluck('id')->toArray();

            // รายละเอียดของหมวดนี้
            $catDetails = $details->whereIn('mra_criteria_id', $critIds);

            // จำนวนแฟ้มที่ตรวจประเมินหมวดนี้ (มีผลที่ไม่ใช่ na)
            $catChartsCount = $catDetails->where('result', '!=', 'na')
                ->pluck('mra_audit_id')
                ->unique()
                ->count();

            // ถ้าหมวดบังคับและมีแฟ้ม ให้ยึดจำนวนแฟ้มทั้งหมด
            if ($catChartsCount === 0 && $cat->is_required_section && $totalIpdCharts > 0) {
                $catChartsCount = $totalIpdCharts;
            }

            $catFullScore = (float) $catDetails->where('result', '!=', 'na')->sum('max_score');
            $catSumScore = (float) $catDetails->sum('obtained_score');
            $catPercent = $catFullScore > 0 ? round(($catSumScore / $catFullScore) * 100, 2) : 0;

            $totalFullScore += $catFullScore;
            $totalSumScore += $catSumScore;

            $sheet->setCellValue("A{$currentRow}", $catNum);
            $sheet->setCellValue("B{$currentRow}", $cat->name);

            // เกณฑ์ข้อที่ 1-9
            for ($k = 1; $k <= 9; $k++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2 + $k);
                if (isset($catCriteria[$k - 1])) {
                    $critId = $catCriteria[$k - 1]->id;
                    $itemScore = (float) $details->where('mra_criteria_id', $critId)->sum('obtained_score');
                    $sheet->setCellValue("{$colLetter}{$currentRow}", $itemScore == (int) $itemScore ? (int) $itemScore : $itemScore);
                } else {
                    $sheet->setCellValue("{$colLetter}{$currentRow}", '-');
                }
            }

            $sheet->setCellValue("L{$currentRow}", $catChartsCount);
            $sheet->setCellValue("M{$currentRow}", $catFullScore == (int) $catFullScore ? (int) $catFullScore : $catFullScore);
            $sheet->setCellValue("N{$currentRow}", $catSumScore == (int) $catSumScore ? (int) $catSumScore : $catSumScore);
            $sheet->setCellValue("O{$currentRow}", $catPercent > 0 ? number_format($catPercent, 2) : '0.00');

            $currentRow++;
        }

        // 3. แถวรวม (Summary Row)
        $summaryRow = $currentRow; // 18
        $sheet->mergeCells("A{$summaryRow}:K{$summaryRow}");
        $sheet->setCellValue("A{$summaryRow}", 'รวม');
        $sheet->setCellValue("L{$summaryRow}", $totalIpdCharts);
        $sheet->setCellValue("M{$summaryRow}", $totalFullScore);
        $sheet->setCellValue("N{$summaryRow}", $totalSumScore);
        $overallPercent = $totalFullScore > 0 ? round(($totalSumScore / $totalFullScore) * 100, 2) : 0;
        $sheet->setCellValue("O{$summaryRow}", number_format($overallPercent, 2));

        // 4. ส่วนลงลายมือชื่อ (ตรวจถูกต้อง, ช่องลงลายมือชื่อ, วันที่)
        $signStartRow = $summaryRow + 2; // 20
        $sheet->mergeCells("M" . ($signStartRow) . ":O" . ($signStartRow));
        $sheet->setCellValue("M" . ($signStartRow), 'ตรวจถูกต้อง');

        $sheet->mergeCells("M" . ($signStartRow + 1) . ":O" . ($signStartRow + 1));
        $sheet->setCellValue("M" . ($signStartRow + 1), '( ........................................ )');

        $sheet->mergeCells("M" . ($signStartRow + 2) . ":O" . ($signStartRow + 2));
        $sheet->setCellValue("M" . ($signStartRow + 2), 'วันที่ ........................................');

        // จัดการสไตล์และฟอนต์ทั้งชีต
        $this->applySheetStyling($sheet, 'O', $summaryRow, $signStartRow + 2);
    }

    /**
     * สร้าง Sheet OPD-ER ตามแบบ mra2.xlsx
     */
    private function buildOpdSheet(Worksheet $sheet, string $fromDate, string $toDate, string $auditTarget = 'all'): void
    {
        $fromCarbon = Carbon::parse($fromDate);
        $toCarbon = Carbon::parse($toDate);
        $buddhistYear = $toCarbon->year + 543;
        $periodText = $this->formatThaiDate($fromCarbon) . ' - ' . $this->formatThaiDate($toCarbon);

        $targetLabel = match ($auditTarget) {
            'internal' => ' [วัตถุประสงค์: ตรวจสอบภายใน (Internal Audit)]',
            'rta' => ' [วัตถุประสงค์: ส่ง ทบ.]',
            default => '',
        };
        $dateTypeLabel = match ($auditTarget) {
            'internal' => 'ช่วงวันที่รับบริการ',
            'rta' => 'ช่วงวันที่ตรวจสอบ',
            default => 'ช่วงวันที่',
        };

        // ดึงข้อมูลการตรวจ OPD/ER ตามเงื่อนไขวัตถุประสงค์และช่วงเวลา
        $opdQuery = MraAudit::where('audit_type', 'opd')
            ->whereIn('status', ['audited', 'corrected']);

        if ($auditTarget === 'internal') {
            $opdQuery->where('audit_target', 'internal')
                ->whereDate('visit_date', '>=', $fromDate)
                ->whereDate('visit_date', '<=', $toDate);
        } elseif ($auditTarget === 'rta') {
            $opdQuery->where('audit_target', 'rta')
                ->whereDate('audited_at', '>=', $fromDate)
                ->whereDate('audited_at', '<=', $toDate);
        } else {
            $opdQuery->where(function ($q) use ($fromDate, $toDate) {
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

        $opdAudits = $opdQuery->get();

        $opdAuditIds = $opdAudits->pluck('id')->toArray();
        $totalOpdCharts = count($opdAuditIds);

        $details = empty($opdAuditIds)
            ? collect()
            : MraAuditDetail::whereIn('mra_audit_id', $opdAuditIds)->get();

        // 1. หัวตาราง
        $sheet->mergeCells('A1:M1');
        $sheet->setCellValue('A1', 'รายงานสรุปผลการตรวจประเมินคุณภาพการบันทึกเวชระเบียน ผู้ป่วยนอก/ฉุกเฉิน (รวมคะแนนทุกแฟ้มที่รับการตรวจ)');

        $sheet->mergeCells('A2:M2');
        $sheet->setCellValue('A2', "Medical Record Audit Report (OPD/ER) ประจำปี {$buddhistYear} ({$dateTypeLabel} {$periodText}){$targetLabel}");

        $sheet->mergeCells('A3:M3');
        $sheet->setCellValue('A3', 'ชื่อหน่วย รพ. ' . self::HOSPITAL_NAME);

        // หัวคอลัมน์แถว 4 และ 5 (13 คอลัมน์ A ถึง M)
        $sheet->mergeCells('A4:A5');
        $sheet->setCellValue('A4', 'No');

        $sheet->mergeCells('B4:B5');
        $sheet->setCellValue('B4', 'Content');

        $sheet->mergeCells('C4:I4');
        $sheet->setCellValue('C4', 'เกณฑ์ข้อที่ (คะแนน)');

        for ($i = 1; $i <= 7; $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2 + $i); // C=3 ... I=9
            $sheet->setCellValue($colLetter . '5', $i);
        }

        $sheet->mergeCells('J4:J5');
        $sheet->setCellValue('J4', 'จำนวนแฟ้ม');

        $sheet->mergeCells('K4:K5');
        $sheet->setCellValue('K4', 'คะแนนเต็ม (Full score)');

        $sheet->mergeCells('L4:L5');
        $sheet->setCellValue('L4', 'คะแนนที่ได้ (Sum score)');

        $sheet->mergeCells('M4:M5');
        $sheet->setCellValue('M4', 'ค่าเฉลี่ย(%)');

        // นิยามแถวของ OPD ตามแบบ mra2.xlsx (9 แถว: 1..4, 5 Follow up 1..3, 6 Operative note, 7 Informed consent)
        $categories = MraCategory::active()
            ->forAuditType('opd')
            ->with(['criteria' => function ($q) {
                $q->where('is_active', true)->orderBy('sort_order');
            }])
            ->get()
            ->keyBy('code');

        $opdRows = [
            [
                'no' => 1,
                'name' => "Patient's profile",
                'criteria' => $categories->get('OPD-01')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
            [
                'no' => 2,
                'name' => 'History (1st visit)',
                'criteria' => $categories->get('OPD-02')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
            [
                'no' => 3,
                'name' => 'Physical examination',
                'criteria' => $categories->get('OPD-03')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
            [
                'no' => 4,
                'name' => 'Treatment / Investigation',
                'criteria' => $categories->get('OPD-04')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
            [
                'no' => 5,
                'name' => 'Follow up ครั้งที่ 1',
                'criteria' => MraCriteria::where('mra_category_id', $categories->get('OPD-05')?->id ?? 5)
                    ->where('is_active', true)
                    ->where(fn($q) => $q->where('group_key', 'fu_visit_1')->orWhere('code', 'like', 'fu1_%'))
                    ->orderBy('sort_order')
                    ->get(),
            ],
            [
                'no' => '',
                'name' => 'Follow up ครั้งที่ 2',
                'criteria' => MraCriteria::where('mra_category_id', $categories->get('OPD-05')?->id ?? 5)
                    ->where('is_active', true)
                    ->where(fn($q) => $q->where('group_key', 'fu_visit_2')->orWhere('code', 'like', 'fu2_%'))
                    ->orderBy('sort_order')
                    ->get(),
            ],
            [
                'no' => '',
                'name' => 'Follow up ครั้งที่ 3',
                'criteria' => MraCriteria::where('mra_category_id', $categories->get('OPD-05')?->id ?? 5)
                    ->where('is_active', true)
                    ->where(fn($q) => $q->where('group_key', 'fu_visit_3')->orWhere('code', 'like', 'fu3_%'))
                    ->orderBy('sort_order')
                    ->get(),
            ],
            [
                'no' => 6,
                'name' => 'Operative note',
                'criteria' => $categories->get('OPD-06')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
            [
                'no' => 7,
                'name' => 'Informed consent',
                'criteria' => $categories->get('OPD-07')?->criteria->sortBy('sort_order')->values() ?? collect(),
            ],
        ];

        $currentRow = 6;
        $totalFullScore = 0;
        $totalSumScore = 0;

        foreach ($opdRows as $row) {
            $critIds = $row['criteria']->pluck('id')->toArray();
            $rowDetails = $details->whereIn('mra_criteria_id', $critIds);

            $chartsCount = $rowDetails->where('result', '!=', 'na')
                ->pluck('mra_audit_id')
                ->unique()
                ->count();

            if ($chartsCount === 0 && in_array($row['no'], [1, 2, 3, 4], true) && $totalOpdCharts > 0) {
                $chartsCount = $totalOpdCharts;
            }

            $fullScore = (float) $rowDetails->where('result', '!=', 'na')->sum('max_score');
            $sumScore = (float) $rowDetails->sum('obtained_score');
            $percent = $fullScore > 0 ? round(($sumScore / $fullScore) * 100, 2) : 0;

            $totalFullScore += $fullScore;
            $totalSumScore += $sumScore;

            $sheet->setCellValue("A{$currentRow}", $row['no']);
            $sheet->setCellValue("B{$currentRow}", $row['name']);

            // เกณฑ์ข้อที่ 1-7
            for ($k = 1; $k <= 7; $k++) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2 + $k);
                if (isset($row['criteria'][$k - 1])) {
                    $critId = $row['criteria'][$k - 1]->id;
                    $itemScore = (float) $details->where('mra_criteria_id', $critId)->sum('obtained_score');
                    $sheet->setCellValue("{$colLetter}{$currentRow}", $itemScore == (int) $itemScore ? (int) $itemScore : $itemScore);
                } else {
                    $sheet->setCellValue("{$colLetter}{$currentRow}", '-');
                }
            }

            $sheet->setCellValue("J{$currentRow}", $chartsCount);
            $sheet->setCellValue("K{$currentRow}", $fullScore == (int) $fullScore ? (int) $fullScore : $fullScore);
            $sheet->setCellValue("L{$currentRow}", $sumScore == (int) $sumScore ? (int) $sumScore : $sumScore);
            $sheet->setCellValue("M{$currentRow}", $percent > 0 ? number_format($percent, 2) : '0.00');

            $currentRow++;
        }

        // แถวรวม (Summary Row)
        $summaryRow = $currentRow; // 15
        $sheet->mergeCells("A{$summaryRow}:I{$summaryRow}");
        $sheet->setCellValue("A{$summaryRow}", 'รวม');
        $sheet->setCellValue("J{$summaryRow}", $totalOpdCharts);
        $sheet->setCellValue("K{$summaryRow}", $totalFullScore == (int) $totalFullScore ? (int) $totalFullScore : $totalFullScore);
        $sheet->setCellValue("L{$summaryRow}", $totalSumScore == (int) $totalSumScore ? (int) $totalSumScore : $totalSumScore);
        $overallPercent = $totalFullScore > 0 ? round(($totalSumScore / $totalFullScore) * 100, 2) : 0;
        $sheet->setCellValue("M{$summaryRow}", number_format($overallPercent, 2));

        // ส่วนลงลายมือชื่อ (ตรวจถูกต้อง, ช่องลงลายมือชื่อ, วันที่)
        $signStartRow = $summaryRow + 2; // 17
        $sheet->mergeCells("K" . ($signStartRow) . ":M" . ($signStartRow));
        $sheet->setCellValue("K" . ($signStartRow), 'ตรวจถูกต้อง');

        $sheet->mergeCells("K" . ($signStartRow + 1) . ":M" . ($signStartRow + 1));
        $sheet->setCellValue("K" . ($signStartRow + 1), '( ........................................ )');

        $sheet->mergeCells("K" . ($signStartRow + 2) . ":M" . ($signStartRow + 2));
        $sheet->setCellValue("K" . ($signStartRow + 2), 'วันที่ ........................................');

        $this->applySheetStyling($sheet, 'M', $summaryRow, $signStartRow + 2);
    }

    /**
     * จัดการสไตล์ตาราง ฟอนต์ เส้นขอบ และความกว้างคอลัมน์
     */
    private function applySheetStyling(Worksheet $sheet, string $lastCol, int $summaryRow, int $lastRow): void
    {
        // กำหนดฟอนต์ทั้งชีต
        $sheet->getParent()->getDefaultStyle()->getFont()->setName(self::FONT_FAMILY)->setSize(16);

        // หัวรายงาน แถว 1-3
        $sheet->getStyle("A1:{$lastCol}3")->getFont()->setName(self::FONT_FAMILY)->setSize(16)->setBold(true);
        $sheet->getStyle("A1:{$lastCol}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(24);

        // หัวตาราง แถว 4-5
        $sheet->getStyle("A4:{$lastCol}5")->getFont()->setName(self::FONT_FAMILY)->setSize(16)->setBold(true);
        $sheet->getStyle("A4:{$lastCol}5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->getRowDimension(4)->setRowHeight(24);
        $sheet->getRowDimension(5)->setRowHeight(24);

        // เส้นขอบตารางข้อมูลทั้งหมด (A4 ถึง lastCol + summaryRow)
        $tableRange = "A4:{$lastCol}{$summaryRow}";
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->setColor(new Color('FF000000'));

        $lastColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($lastCol);
        $colChartsLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex - 3);
        $colFullLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex - 2);

        // จัดตำแหน่งเนื้อหาในตาราง
        for ($r = 6; $r <= $summaryRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(22);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);

            // ตัวเลขเกณฑ์และจำนวนแฟ้ม (C ถึง colChartsLetter): จัดกึ่งกลาง
            $sheet->getStyle("C{$r}:{$colChartsLetter}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            // คะแนนเต็ม, คะแนนที่ได้, ค่าเฉลี่ย: ชิดขวา
            $sheet->getStyle("{$colFullLetter}{$r}:{$lastCol}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
        }

        // แถวสรุปรวม (Summary Row)
        $sheet->getStyle("A{$summaryRow}:{$lastCol}{$summaryRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("{$colChartsLetter}{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // ส่วนลายเซ็น
        $signRange = "A" . ($summaryRow + 1) . ":{$lastCol}{$lastRow}";
        $sheet->getStyle($signRange)->getFont()->setName(self::FONT_FAMILY)->setSize(16);
        for ($r = $summaryRow + 1; $r <= $lastRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(22);
        }

        // ความกว้างคอลัมน์
        $sheet->getColumnDimension('A')->setWidth(6);
        $sheet->getColumnDimension('B')->setWidth(38);

        // คอลัมน์เกณฑ์ C เป็นต้นไป
        $lastColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($lastCol);
        for ($c = 3; $c <= $lastColIndex - 4; $c++) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $sheet->getColumnDimension($letter)->setWidth(8);
        }

        // คอลัมน์สถิติ 4 ตัวท้าย
        $colCharts = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex - 3);
        $colFull = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex - 2);
        $colSum = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex - 1);
        $colAvg = $lastCol;

        $sheet->getColumnDimension($colCharts)->setWidth(13);
        $sheet->getColumnDimension($colFull)->setWidth(16);
        $sheet->getColumnDimension($colSum)->setWidth(16);
        $sheet->getColumnDimension($colAvg)->setWidth(12);

        // เปิดแสดง Gridlines เสมอ
        $sheet->setShowGridLines(true);
    }

    /**
     * สร้าง Sheet รายละเอียดผลการตรวจรายแฟ้ม (รายละเอียดทุกแฟ้มพร้อมสรุปผล)
     */
    private function buildAllFilesSheet(Worksheet $sheet, string $fromDate, string $toDate, string $auditTarget = 'all'): void
    {
        $fromCarbon = Carbon::parse($fromDate);
        $toCarbon = Carbon::parse($toDate);
        $buddhistYear = $toCarbon->year + 543;
        $periodText = $this->formatThaiDate($fromCarbon) . ' - ' . $this->formatThaiDate($toCarbon);

        $targetLabel = match ($auditTarget) {
            'internal' => ' [วัตถุประสงค์: ตรวจสอบภายใน (Internal Audit)]',
            'rta' => ' [วัตถุประสงค์: ส่ง ทบ.]',
            default => '',
        };
        $dateTypeLabel = match ($auditTarget) {
            'internal' => 'ช่วงวันที่รับบริการ',
            'rta' => 'ช่วงวันที่ตรวจสอบ',
            default => 'ช่วงวันที่',
        };

        $query = MraAudit::whereIn('status', ['audited', 'corrected'])
            ->with(['auditor', 'details.criteria']);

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

        $audits = $query->orderByDesc('visit_date')->orderByDesc('id')->get();

        // 1. หัวรายงาน
        $sheet->mergeCells('A1:U1');
        $sheet->setCellValue('A1', 'รายงานผลการตรวจประเมินคุณภาพการบันทึกเวชระเบียน รายละเอียดแต่ละแฟ้มพร้อมสรุปผล');

        $sheet->mergeCells('A2:U2');
        $sheet->setCellValue('A2', "Medical Record Audit Case Details ประจำปี {$buddhistYear} ({$dateTypeLabel} {$periodText}){$targetLabel}");

        $sheet->mergeCells('A3:U3');
        $sheet->setCellValue('A3', 'ชื่อหน่วย รพ. ' . self::HOSPITAL_NAME);

        // 2. หัวตาราง แถว 4
        $headers = [
            'A4' => 'ลำดับ',
            'B4' => 'วันที่รับบริการ',
            'C4' => 'วันที่ตรวจ',
            'D4' => 'HN',
            'E4' => 'VN / AN',
            'F4' => 'ชื่อ-สกุล ผู้ป่วย',
            'G4' => 'สิทธิการรักษา',
            'H4' => 'แผนก/คลินิก',
            'I4' => 'แพทย์ผู้รักษา',
            'J4' => 'การวินิจฉัยหลัก (PDX)',
            'K4' => 'ICD-10',
            'L4' => 'ประเภท',
            'M4' => 'วัตถุประสงค์',
            'N4' => 'ข้อที่ตรวจ',
            'O4' => 'ข้อที่ผ่าน',
            'P4' => 'คะแนนเต็ม',
            'Q4' => 'คะแนนที่ได้',
            'R4' => 'ความถูกต้อง (%)',
            'S4' => 'ผลการประเมิน',
            'T4' => 'ผู้ตรวจ',
            'U4' => 'รายการที่ไม่ผ่าน / ข้อเสนอแนะ',
        ];

        foreach ($headers as $cell => $text) {
            $sheet->setCellValue($cell, $text);
        }

        // 3. ใส่ข้อมูลแต่ละแถว
        $currentRow = 5;
        $totalAuditsCount = $audits->count();
        $passedCount = 0;
        $failedCount = 0;
        $sumFullScore = 0;
        $sumObtainedScore = 0;

        foreach ($audits as $index => $audit) {
            $num = $index + 1;
            $visitDate = $audit->visit_date ? $this->formatThaiDate(Carbon::parse($audit->visit_date)) : '-';
            $auditDate = $audit->audited_at ? $this->formatThaiDate(Carbon::parse($audit->audited_at)) : '-';
            $vnan = $audit->audit_type === 'ipd' ? ($audit->an ?: '-') : ($audit->vn ?: '-');
            $patientName = \App\Support\PiiMask::patientName($audit->patient_name);
            $typeLabel = strtoupper($audit->audit_type ?: 'OPD');
            $targetLabelText = match ($audit->audit_target) {
                'internal' => 'ตรวจสอบภายใน',
                'rta' => 'ส่ง ทบ.',
                default => 'ทั่วไป',
            };
            $accuracy = (float) $audit->accuracy_percentage;
            $isPassed = $accuracy >= 80;
            if ($isPassed) {
                $passedCount++;
            } else {
                $failedCount++;
            }
            $sumFullScore += (float) $audit->total_max_score;
            $sumObtainedScore += (float) $audit->total_obtained_score;

            // รวบรวมข้อที่ไม่ผ่าน
            $failedCriteria = $audit->details->where('result', 'fail')->map(function ($d) {
                $code = $d->criteria?->code ?? $d->item_code ?? '';
                $name = $d->criteria?->name ?? $d->item_description ?? '';
                $comment = $d->auditor_comment ? " ({$d->auditor_comment})" : '';
                return ($code ? "[$code] " : "") . $name . $comment;
            })->implode('; ');

            if (empty($failedCriteria) && !empty($audit->summary_notes)) {
                $failedCriteria = "หมายเหตุ: " . $audit->summary_notes;
            }

            $sheet->setCellValue("A{$currentRow}", $num);
            $sheet->setCellValue("B{$currentRow}", $visitDate);
            $sheet->setCellValue("C{$currentRow}", $auditDate);
            $sheet->setCellValueExplicit("D{$currentRow}", (string) $audit->hn, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("E{$currentRow}", (string) $vnan, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue("F{$currentRow}", $patientName);
            $sheet->setCellValue("G{$currentRow}", $audit->pttype_name ?: '-');
            $sheet->setCellValue("H{$currentRow}", $audit->department ?: '-');
            $sheet->setCellValue("I{$currentRow}", $audit->doctor_name ?: '-');
            $sheet->setCellValue("J{$currentRow}", $audit->pdx ?: '-');
            $sheet->setCellValue("K{$currentRow}", $audit->pdx_icd10 ?: '-');
            $sheet->setCellValue("L{$currentRow}", $typeLabel);
            $sheet->setCellValue("M{$currentRow}", $targetLabelText);
            $sheet->setCellValue("N{$currentRow}", (int) $audit->total_items);
            $sheet->setCellValue("O{$currentRow}", (int) $audit->correct_items);
            $sheet->setCellValue("P{$currentRow}", (float) $audit->total_max_score);
            $sheet->setCellValue("Q{$currentRow}", (float) $audit->total_obtained_score);
            $sheet->setCellValue("R{$currentRow}", number_format($accuracy, 2));
            $sheet->setCellValue("S{$currentRow}", $isPassed ? 'ผ่านเกณฑ์ (≥80%)' : 'ไม่ผ่านเกณฑ์ (<80%)');
            $sheet->setCellValue("T{$currentRow}", $audit->auditor?->name ?: 'ไม่ระบุ');
            $sheet->setCellValue("U{$currentRow}", $failedCriteria ?: 'ผ่านทุกเกณฑ์');

            $currentRow++;
        }

        // 4. แถวสรุปรวม (Summary Row)
        $summaryRow = $currentRow;
        $sheet->mergeCells("A{$summaryRow}:M{$summaryRow}");
        $sheet->setCellValue("A{$summaryRow}", "สรุปผลรวมทั้งหมด ({$totalAuditsCount} แฟ้ม | ผ่าน {$passedCount} แฟ้ม | ไม่ผ่าน {$failedCount} แฟ้ม)");
        if ($totalAuditsCount > 0) {
            $sheet->setCellValue("N{$summaryRow}", "=SUM(N5:N" . ($summaryRow - 1) . ")");
            $sheet->setCellValue("O{$summaryRow}", "=SUM(O5:O" . ($summaryRow - 1) . ")");
            $sheet->setCellValue("P{$summaryRow}", "=SUM(P5:P" . ($summaryRow - 1) . ")");
            $sheet->setCellValue("Q{$summaryRow}", "=SUM(Q5:Q" . ($summaryRow - 1) . ")");
        } else {
            $sheet->setCellValue("N{$summaryRow}", 0);
            $sheet->setCellValue("O{$summaryRow}", 0);
            $sheet->setCellValue("P{$summaryRow}", 0);
            $sheet->setCellValue("Q{$summaryRow}", 0);
        }
        $overallPercent = $sumFullScore > 0 ? round(($sumObtainedScore / $sumFullScore) * 100, 2) : 0;
        $sheet->setCellValue("R{$summaryRow}", number_format($overallPercent, 2));
        $passRate = $totalAuditsCount > 0 ? round(($passedCount / $totalAuditsCount) * 100, 1) : 0;
        $sheet->setCellValue("S{$summaryRow}", "ผ่าน {$passRate}%");
        $sheet->setCellValue("T{$summaryRow}", "-");
        $sheet->setCellValue("U{$summaryRow}", "-");

        // 5. สไตล์
        $sheet->getParent()->getDefaultStyle()->getFont()->setName(self::FONT_FAMILY)->setSize(14);
        $sheet->getStyle("A1:U3")->getFont()->setName(self::FONT_FAMILY)->setSize(16)->setBold(true);
        $sheet->getStyle("A1:U3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(24);

        $sheet->getStyle("A4:U4")->getFont()->setName(self::FONT_FAMILY)->setSize(14)->setBold(true);
        $sheet->getStyle("A4:U4")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A4:U4")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
        $sheet->getRowDimension(4)->setRowHeight(26);

        $tableRange = "A4:U{$summaryRow}";
        $sheet->getStyle($tableRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->setColor(new Color('FFCBD5E1'));

        for ($r = 5; $r < $summaryRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(22);
            $sheet->getStyle("A{$r}:C{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("D{$r}:E{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("F{$r}:J{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("K{$r}:M{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("N{$r}:R{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("S{$r}:T{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle("U{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
        }

        // Summary row styling
        $sheet->getStyle("A{$summaryRow}:U{$summaryRow}")->getFont()->setBold(true);
        $sheet->getStyle("A{$summaryRow}:U{$summaryRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE2E8F0');
        $sheet->getStyle("A{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("N{$summaryRow}:R{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("S{$summaryRow}:U{$summaryRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($summaryRow)->setRowHeight(24);

        // Column widths
        $sheet->getColumnDimension('A')->setWidth(7);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(12);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(24);
        $sheet->getColumnDimension('G')->setWidth(20);
        $sheet->getColumnDimension('H')->setWidth(20);
        $sheet->getColumnDimension('I')->setWidth(20);
        $sheet->getColumnDimension('J')->setWidth(28);
        $sheet->getColumnDimension('K')->setWidth(10);
        $sheet->getColumnDimension('L')->setWidth(10);
        $sheet->getColumnDimension('M')->setWidth(16);
        $sheet->getColumnDimension('N')->setWidth(11);
        $sheet->getColumnDimension('O')->setWidth(11);
        $sheet->getColumnDimension('P')->setWidth(12);
        $sheet->getColumnDimension('Q')->setWidth(12);
        $sheet->getColumnDimension('R')->setWidth(15);
        $sheet->getColumnDimension('S')->setWidth(18);
        $sheet->getColumnDimension('T')->setWidth(18);
        $sheet->getColumnDimension('U')->setWidth(45);

        $sheet->setShowGridLines(true);
    }

    private function formatThaiDate(Carbon $dt): string
    {
        $months = [
            1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.', 5 => 'พ.ค.', 6 => 'มิ.ย.',
            7 => 'ก.ค.', 8 => 'ส.ค.', 9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
        ];

        return $dt->day . ' ' . $months[(int) $dt->month] . ' ' . ($dt->year + 543);
    }
}
