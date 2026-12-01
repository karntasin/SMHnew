<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepartmentDataExcelService
{
    private const FONT_NAME = 'TH Sarabun New';

    public function download(array $data, string $start, string $end): StreamedResponse
    {
        $spreadsheet = $this->buildWorkbook($data, $start, $end);
        $dept = $data['department'] ?? [];
        $code = (string) ($dept['code'] ?? 'dept');
        $filename = 'รายงานแผนก-'.$code.'-'.$start.'_'.$end.'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(true);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    public function buildWorkbook(array $data, string $start, string $end): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()->setName(self::FONT_NAME)->setSize(14);

        $source = (string) ($data['source'] ?? 'ovst');
        $dept = $data['department'] ?? [];
        $hospitalName = (string) config('department_data.hospital_name', 'โรงพยาบาลค่ายสุรสิงหนาท');
        $periodLabel = 'ช่วงวันที่ '.$this->thaiDate($start).' – '.$this->thaiDate($end);
        $titlePrefix = $hospitalName.' · แผนก '.($dept['name'] ?? $dept['short'] ?? '');

        if ($source === 'xray') {
            $this->buildXrayWorkbook($spreadsheet, $data, $titlePrefix, $periodLabel);
        } else {
            $this->buildGenericWorkbook($spreadsheet, $data, $titlePrefix, $periodLabel);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function buildXrayWorkbook(Spreadsheet $spreadsheet, array $data, string $titlePrefix, string $periodLabel): void
    {
        $summary = $data['summary'] ?? [];
        $serviceFees = $data['service_fees'] ?? [];
        $paymentStatus = $data['payment_status'] ?? [];
        $rights = $data['rights'] ?? [];
        $items = $data['items'] ?? [];
        $groups = $data['groups'] ?? [];
        $departments = $data['departments'] ?? [];
        $trend = $data['trend'] ?? [];
        $hourly = array_values(array_filter($data['hourly'] ?? [], fn ($r) => ($r['visits'] ?? 0) > 0));

        // Sheet 1: สรุปภาพรวม
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('สรุปภาพรวม');
        $row = $this->writeBanner($s1, $titlePrefix, 'สรุปภาพรวมการให้บริการและรายได้ค่ารังสีวิทยา · '.$periodLabel, 4);

        $kpiRows = [
            ['รายการตรวจ (xray_report)', (int) ($summary['exams'] ?? $summary['visits'] ?? 0), '#,##0', 'รายการ'],
            ['ใบสั่งตรวจ (xray_head)', (int) ($summary['orders'] ?? 0), '#,##0', 'ใบสั่ง'],
            ['จำนวนผู้ป่วย (HN)', (int) ($summary['patients'] ?? 0), '#,##0', 'คน'],
            ['ยืนยันผลแล้ว', (int) ($summary['confirmed'] ?? 0), '#,##0', 'รายการ'],
            ['ยืนยันอ่านฟิล์มแล้ว', (int) ($summary['read_film'] ?? 0), '#,##0', 'รายการ'],
            ['ระยะเวลารอ/TAT เฉลี่ย', (float) ($summary['avg_tat_minutes'] ?? 0), '#,##0.0', 'นาที'],
            ['จำนวนรายการค่าบริการ (opitemrece income=08)', (int) ($summary['fee_orders'] ?? 0), '#,##0', 'รายการ'],
            ['จำนวนหน่วยบริการรวม (qty)', (int) ($summary['total_qty'] ?? 0), '#,##0', 'หน่วย'],
            ['มูลค่าค่าบริการรังสีรวม (OPD + IPD)', (float) ($summary['revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['มูลค่าผู้ป่วยนอก (OPD)', (float) ($summary['opd_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['มูลค่าผู้ป่วยใน (IPD)', (float) ($summary['ipd_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['ค่าบริการเฉลี่ยต่อ Visit', (float) ($summary['avg_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['ค่าบริการที่เชื่อม xray_report', (float) ($summary['xray_report_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['ค่าบริการที่คีย์ตรงใน opitemrece', (float) ($summary['direct_charge_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['ผู้ป่วยนอก (OPD)', (int) ($summary['opd'] ?? 0), '#,##0', 'ใบสั่ง'],
            ['ผู้ป่วยใน (IPD)', (int) ($summary['ipd'] ?? 0), '#,##0', 'ใบสั่ง'],
            ['เพศชาย / หญิง / ไม่ระบุ', (int) ($summary['male'] ?? 0).' / '.(int) ($summary['female'] ?? 0).' / '.(int) ($summary['unknown_sex'] ?? 0), '@', 'คน'],
        ];

        $row = $this->writeKeyValueSection($s1, $row, 'ตัวชี้วัดหลักแผนกรังสีกรรม', ['หัวข้อ', 'ค่า', 'หน่วย'], $kpiRows);

        if (! empty($paymentStatus)) {
            $row++;
            $psRows = array_map(fn ($r) => [
                $r['code'],
                $r['name'],
                (int) ($r['total'] ?? 0),
                (int) ($r['qty'] ?? 0),
                (float) ($r['revenue'] ?? 0),
                (float) ($r['share_pct'] ?? 0),
            ], $paymentStatus);

            $this->writeTable(
                $s1,
                $row,
                'สรุปตามสถานะการชำระเงิน / ลูกหนี้ (paidst)',
                ['รหัส', 'สถานะการชำระเงิน', 'จำนวนรายการ', 'จำนวนหน่วย', 'มูลค่ารวม (บาท)', 'สัดส่วน (%)'],
                $psRows,
                [2 => '#,##0', 3 => '#,##0', 4 => '#,##0.00', 5 => '0.0'],
                [2, 3, 4, 5]
            );
        }
        $this->autoSizeColumns($s1, 6, [1 => 14, 2 => 44, 3 => 18, 4 => 18, 5 => 20, 6 => 16]);

        // Sheet 2: ค่าบริการตามค่าใช้จ่าย
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('ค่าบริการตามค่าใช้จ่าย');
        $row = $this->writeBanner($s2, $titlePrefix, 'รายละเอียดค่าบริการตามรายการค่าใช้จ่าย (opitemrece หมวด income = 08) · '.$periodLabel, 12);
        $feeRows = [];
        foreach ($serviceFees as $idx => $r) {
            $feeRows[] = [
                $idx + 1,
                $r['code'],
                $r['billcode'] ?? '',
                $r['name'],
                $r['unit'] ?? 'ครั้ง',
                (int) ($r['orders'] ?? 0),
                (int) ($r['qty'] ?? 0),
                (float) ($r['unit_price'] ?? 0),
                (float) ($r['opd_revenue'] ?? 0),
                (float) ($r['ipd_revenue'] ?? 0),
                (float) ($r['revenue'] ?? 0),
                (float) ($r['share_pct'] ?? 0),
            ];
        }
        $this->writeTable(
            $s2,
            $row,
            'รายการค่าบริการรังสีวิทยาทั้งหมด (เรียงตามมูลค่ารวม)',
            ['ลำดับ', 'รหัส (icode)', 'Bill Code', 'รายการค่าบริการ / ค่าใช้จ่าย', 'หน่วย', 'จำนวนครั้ง', 'จำนวนหน่วย', 'ราคาเฉลี่ย/หน่วย', 'OPD (บาท)', 'IPD (บาท)', 'ยอดรวม (บาท)', 'สัดส่วน (%)'],
            $feeRows,
            [0 => '#,##0', 5 => '#,##0', 6 => '#,##0', 7 => '#,##0.00', 8 => '#,##0.00', 9 => '#,##0.00', 10 => '#,##0.00', 11 => '0.0'],
            [5, 6, 8, 9, 10, 11]
        );
        $this->autoSizeColumns($s2, 12, [1 => 8, 2 => 14, 3 => 13, 4 => 42, 5 => 10, 6 => 13, 7 => 13, 8 => 16, 9 => 16, 10 => 16, 11 => 18, 12 => 13]);

        // Sheet 3: สิทธิการรักษา
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('สิทธิการรักษา');
        $row = $this->writeBanner($s3, $titlePrefix, 'ค่าบริการทางรังสีวิทยาแยกตามสิทธิการรักษา (pttype) · '.$periodLabel, 8);
        $rightRows = [];
        foreach ($rights as $idx => $r) {
            $rightRows[] = [
                $idx + 1,
                $r['code'],
                $r['name'],
                (int) ($r['visits'] ?? 0),
                (int) ($r['orders'] ?? 0),
                (float) ($r['opd_revenue'] ?? 0),
                (float) ($r['ipd_revenue'] ?? 0),
                (float) ($r['revenue'] ?? 0),
                (float) ($r['share_pct'] ?? 0),
            ];
        }
        $this->writeTable(
            $s3,
            $row,
            'สรุปค่าบริการแยกตามสิทธิการรักษา',
            ['ลำดับ', 'รหัสสิทธิ', 'ชื่อสิทธิการรักษา', 'Visit (VN/AN)', 'จำนวนรายการ', 'OPD (บาท)', 'IPD (บาท)', 'ยอดรวม (บาท)', 'สัดส่วน (%)'],
            $rightRows,
            [0 => '#,##0', 3 => '#,##0', 4 => '#,##0', 5 => '#,##0.00', 6 => '#,##0.00', 7 => '#,##0.00', 8 => '0.0'],
            [3, 4, 5, 6, 7, 8]
        );
        $this->autoSizeColumns($s3, 9, [1 => 8, 2 => 12, 3 => 40, 4 => 14, 5 => 14, 6 => 16, 7 => 16, 8 => 18, 9 => 13]);

        // Sheet 4: รายการตรวจและกลุ่ม
        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('รายการตรวจและกลุ่ม');
        $row = $this->writeBanner($s4, $titlePrefix, 'รายการตรวจและกลุ่มชนิดการตรวจรังสี (xray_report / xray_items) · '.$periodLabel, 5);
        $itemRows = [];
        foreach ($items as $idx => $r) {
            $itemRows[] = [$idx + 1, $r['code'], $r['name'], (int) ($r['total'] ?? 0), (float) ($r['revenue'] ?? 0)];
        }
        $row = $this->writeTable(
            $s4,
            $row,
            'รายการตรวจ X-ray / Ultrasound ยอดนิยม (Top 15)',
            ['ลำดับ', 'รหัส', 'ชื่อรายการตรวจ', 'จำนวน (exam)', 'มูลค่า (บาท)'],
            $itemRows,
            [0 => '#,##0', 3 => '#,##0', 4 => '#,##0.00'],
            [3, 4]
        );
        $row += 2;
        $groupRows = [];
        foreach ($groups as $idx => $r) {
            $groupRows[] = [$idx + 1, $r['name'], (int) ($r['total'] ?? 0), (float) ($r['revenue'] ?? 0)];
        }
        $this->writeTable(
            $s4,
            $row,
            'กลุ่ม / ชนิดการตรวจ (xray_items_group)',
            ['ลำดับ', 'กลุ่มการตรวจ', 'จำนวน (exam)', 'มูลค่า (บาท)'],
            $groupRows,
            [0 => '#,##0', 2 => '#,##0', 3 => '#,##0.00'],
            [2, 3]
        );
        $this->autoSizeColumns($s4, 5, [1 => 8, 2 => 14, 3 => 42, 4 => 16, 5 => 18]);

        // Sheet 5: หน่วยงานและแนวโน้ม
        $s5 = $spreadsheet->createSheet();
        $s5->setTitle('หน่วยงานและแนวโน้ม');
        $row = $this->writeBanner($s5, $titlePrefix, 'หน่วยงานส่งตรวจ แนวโน้มรายวัน และช่วงเวลาขอตรวจ · '.$periodLabel, 5);
        $deptRows = [];
        foreach ($departments as $idx => $r) {
            $deptRows[] = [$idx + 1, $r['code'], $r['name'], (int) ($r['total'] ?? 0)];
        }
        $row = $this->writeTable(
            $s5,
            $row,
            'หน่วยงานที่ส่งตรวจ (Top 15)',
            ['ลำดับ', 'รหัสหน่วยงาน', 'ชื่อหน่วยงาน', 'จำนวน (exam)'],
            $deptRows,
            [0 => '#,##0', 3 => '#,##0'],
            [3]
        );
        $row += 2;
        $trendRows = array_map(fn ($r) => [
            $r['label'],
            $r['date'],
            (int) ($r['visits'] ?? 0),
            (int) ($r['patients'] ?? 0),
            (float) ($r['revenue'] ?? 0),
        ], $trend);
        $row = $this->writeTable(
            $s5,
            $row,
            'แนวโน้มรายวัน (ปริมาณตรวจและมูลค่า)',
            ['วันที่', 'ISO Date', 'รายการตรวจ', 'ผู้ป่วย (HN)', 'มูลค่าค่าบริการ (บาท)'],
            $trendRows,
            [2 => '#,##0', 3 => '#,##0', 4 => '#,##0.00'],
            [2, 3, 4]
        );
        if (! empty($hourly)) {
            $row += 2;
            $hourlyRows = array_map(fn ($r) => [$r['hour'], (int) ($r['visits'] ?? 0)], $hourly);
            $this->writeTable(
                $s5,
                $row,
                'กระจายตามช่วงเวลาขอตรวจ',
                ['ช่วงเวลา', 'รายการตรวจ'],
                $hourlyRows,
                [1 => '#,##0'],
                [1]
            );
        }
        $this->autoSizeColumns($s5, 5, [1 => 14, 2 => 16, 3 => 36, 4 => 16, 5 => 22]);
    }

    private function buildGenericWorkbook(Spreadsheet $spreadsheet, array $data, string $titlePrefix, string $periodLabel): void
    {
        $summary = $data['summary'] ?? [];
        $trend = $data['trend'] ?? [];
        $rights = $data['rights'] ?? [];
        $items = $data['items'] ?? [];
        $diagnoses = $data['diagnoses'] ?? [];

        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('สรุปภาพรวม');
        $row = $this->writeBanner($s1, $titlePrefix, 'รายงานสรุปข้อมูลแผนก · '.$periodLabel, 4);
        $kpiRows = [
            ['จำนวนครั้ง/รายการ (visits)', (int) ($summary['visits'] ?? 0), '#,##0', 'ครั้ง'],
            ['จำนวนผู้ป่วย (HN)', (int) ($summary['patients'] ?? 0), '#,##0', 'คน'],
            ['มูลค่ารวม', (float) ($summary['revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['มูลค่าเฉลี่ยต่อครั้ง', (float) ($summary['avg_revenue'] ?? 0), '#,##0.00', 'บาท'],
            ['ชาย / หญิง / ไม่ระบุ', (int) ($summary['male'] ?? 0).' / '.(int) ($summary['female'] ?? 0).' / '.(int) ($summary['unknown_sex'] ?? 0), '@', 'คน'],
        ];
        $row = $this->writeKeyValueSection($s1, $row, 'สรุปภาพรวม', ['หัวข้อ', 'ค่า', 'หน่วย'], $kpiRows);

        if (! empty($rights)) {
            $row++;
            $rightRows = array_map(fn ($r) => [
                $r['code'] ?? '',
                $r['name'] ?? '',
                (int) ($r['visits'] ?? 0),
                (float) ($r['revenue'] ?? 0),
            ], $rights);
            $row = $this->writeTable(
                $s1,
                $row,
                'สิทธิการรักษา',
                ['รหัส', 'สิทธิการรักษา', 'จำนวน', 'มูลค่า (บาท)'],
                $rightRows,
                [2 => '#,##0', 3 => '#,##0.00'],
                [2, 3]
            );
        }

        if (! empty($items)) {
            $row += 2;
            $itemRows = array_map(fn ($r) => [
                $r['code'] ?? '',
                $r['name'] ?? '',
                (int) ($r['total'] ?? 0),
                (float) ($r['revenue'] ?? 0),
            ], $items);
            $this->writeTable(
                $s1,
                $row,
                'รายการยอดนิยม',
                ['รหัส', 'ชื่อรายการ', 'จำนวน', 'มูลค่า (บาท)'],
                $itemRows,
                [2 => '#,##0', 3 => '#,##0.00'],
                [2, 3]
            );
        } elseif (! empty($diagnoses)) {
            $row += 2;
            $dxRows = array_map(fn ($r) => [
                $r['icd10'] ?? '',
                $r['name'] ?? '',
                (int) ($r['total'] ?? 0),
            ], $diagnoses);
            $this->writeTable(
                $s1,
                $row,
                'วินิจฉัยโรคยอดนิยม',
                ['ICD-10', 'ชื่อโรค', 'จำนวน'],
                $dxRows,
                [2 => '#,##0'],
                [2]
            );
        }
        $this->autoSizeColumns($s1, 4, [1 => 16, 2 => 44, 3 => 16, 4 => 18]);

        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('แนวโน้มรายวัน');
        $row = $this->writeBanner($s2, $titlePrefix, 'แนวโน้มรายวัน · '.$periodLabel, 4);
        $trendRows = array_map(fn ($r) => [
            $r['label'] ?? '',
            $r['date'] ?? '',
            (int) ($r['visits'] ?? 0),
            (int) ($r['patients'] ?? 0),
        ], $trend);
        $this->writeTable(
            $s2,
            $row,
            'ข้อมูลรายวัน',
            ['วันที่', 'ISO Date', 'ครั้ง/รายการ', 'ผู้ป่วย (HN)'],
            $trendRows,
            [2 => '#,##0', 3 => '#,##0'],
            [2, 3]
        );
        $this->autoSizeColumns($s2, 4, [1 => 18, 2 => 16, 3 => 18, 4 => 18]);
    }

    private function writeBanner(Worksheet $sheet, string $title, string $subtitle, int $colCount): int
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $sheet->setCellValue('A1', $title);
        $sheet->setCellValue('A2', $subtitle);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->mergeCells("A2:{$lastCol}2");

        $sheet->getStyle("A1:{$lastCol}2")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0F172A');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A2')->getFont()->setSize(13)->getColor()->setARGB('FFBAE6FD');
        $sheet->getStyle("A1:{$lastCol}2")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setIndent(1);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(22);

        return 4;
    }

    /**
     * @param  array<int, array{0: string, 1: mixed, 2: string, 3: string}>  $rows
     */
    private function writeKeyValueSection(Worksheet $sheet, int $startRow, string $heading, array $headers, array $rows): int
    {
        $sheet->setCellValue("A{$startRow}", $heading);
        $sheet->mergeCells("A{$startRow}:C{$startRow}");
        $sheet->getStyle("A{$startRow}")->getFont()->setBold(true)->setSize(15)->getColor()->setARGB('FF0E7490');
        $startRow++;

        foreach ($headers as $i => $h) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}{$startRow}", $h);
        }
        $this->styleHeaderRow($sheet, $startRow, count($headers));
        $r = $startRow + 1;

        foreach ($rows as $item) {
            $sheet->setCellValue("A{$r}", $item[0]);
            $sheet->setCellValue("B{$r}", $item[1]);
            $sheet->setCellValue("C{$r}", $item[3]);
            $sheet->getStyle("B{$r}")->getNumberFormat()->setFormatCode($item[2]);
            $sheet->getStyle("B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $this->styleDataRow($sheet, $r, 3, ($r % 2) === 0);
            $r++;
        }

        return $r;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array<int, string>  $numberFormats  0-based column index => format string
     * @param  array<int, int>  $sumCols  0-based column index
     */
    private function writeTable(
        Worksheet $sheet,
        int $startRow,
        string $heading,
        array $headers,
        array $rows,
        array $numberFormats = [],
        array $sumCols = []
    ): int {
        $colCount = count($headers);
        $lastCol = Coordinate::stringFromColumnIndex($colCount);

        $sheet->setCellValue("A{$startRow}", $heading);
        $sheet->mergeCells("A{$startRow}:{$lastCol}{$startRow}");
        $sheet->getStyle("A{$startRow}")->getFont()->setBold(true)->setSize(15)->getColor()->setARGB('FF0E7490');
        $headerRow = $startRow + 1;

        foreach ($headers as $i => $h) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue("{$col}{$headerRow}", $h);
            if (isset($numberFormats[$i]) && $i > 0) {
                $sheet->getStyle("{$col}{$headerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }
        $this->styleHeaderRow($sheet, $headerRow, $colCount);

        $firstDataRow = $headerRow + 1;
        $r = $firstDataRow;

        if (empty($rows)) {
            $sheet->setCellValue("A{$r}", 'ไม่มีข้อมูลในช่วงที่เลือก');
            $sheet->mergeCells("A{$r}:{$lastCol}{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setItalic(true)->getColor()->setARGB('FF64748B');

            return $r + 1;
        }

        foreach ($rows as $rowIdx => $values) {
            foreach ($values as $colIdx => $val) {
                $col = Coordinate::stringFromColumnIndex($colIdx + 1);
                $sheet->setCellValue("{$col}{$r}", $val);
                if (isset($numberFormats[$colIdx])) {
                    $sheet->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode($numberFormats[$colIdx]);
                    $sheet->getStyle("{$col}{$r}")->getAlignment()->setHorizontal(
                        $colIdx === 0 ? Alignment::HORIZONTAL_CENTER : Alignment::HORIZONTAL_RIGHT
                    );
                }
            }
            $this->styleDataRow($sheet, $r, $colCount, ($rowIdx % 2) === 1);
            $r++;
        }

        if (! empty($sumCols)) {
            $lastDataRow = $r - 1;
            $labelColIdx = in_array(1, $sumCols, true) ? 1 : 2;
            $labelCol = Coordinate::stringFromColumnIndex($labelColIdx);
            $sheet->setCellValue("{$labelCol}{$r}", 'รวมทั้งหมด');
            foreach ($sumCols as $colIdx) {
                $col = Coordinate::stringFromColumnIndex($colIdx + 1);
                $sheet->setCellValue("{$col}{$r}", "=SUM({$col}{$firstDataRow}:{$col}{$lastDataRow})");
                if (isset($numberFormats[$colIdx])) {
                    $sheet->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode($numberFormats[$colIdx]);
                }
                $sheet->getStyle("{$col}{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
            $this->styleTotalRow($sheet, $r, $colCount);
            $r++;
        }

        return $r;
    }

    private function styleHeaderRow(Worksheet $sheet, int $row, int $colCount): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $range = "A{$row}:{$lastCol}{$row}";
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFECFEFF');
        $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setARGB('FF0E7490');
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF67E8F9');
        $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    private function styleDataRow(Worksheet $sheet, int $row, int $colCount, bool $zebra): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $range = "A{$row}:{$lastCol}{$row}";
        if ($zebra) {
            $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF8FAFC');
        }
        $sheet->getStyle($range)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FFE2E8F0');
        $sheet->getStyle($range)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    private function styleTotalRow(Worksheet $sheet, int $row, int $colCount): void
    {
        $lastCol = Coordinate::stringFromColumnIndex($colCount);
        $range = "A{$row}:{$lastCol}{$row}";
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFE0F2FE');
        $sheet->getStyle($range)->getFont()->setBold(true)->getColor()->setARGB('FF0C4A6E');
        $sheet->getStyle($range)->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setARGB('FF0284C7');
        $sheet->getStyle($range)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE)->getColor()->setARGB('FF0284C7');
        $sheet->getRowDimension($row)->setRowHeight(24);
    }

    /**
     * @param  array<int, int>  $widths  1-based column index => width
     */
    private function autoSizeColumns(Worksheet $sheet, int $colCount, array $widths = []): void
    {
        for ($i = 1; $i <= $colCount; $i++) {
            $col = Coordinate::stringFromColumnIndex($i);
            if (isset($widths[$i])) {
                $sheet->getColumnDimension($col)->setWidth($widths[$i]);
            } else {
                $sheet->getColumnDimension($col)->setAutoSize(true);
            }
        }
    }

    private function thaiDate(string $date): string
    {
        $c = Carbon::parse($date);

        return $c->format('d/m/').($c->year + 543);
    }
}
