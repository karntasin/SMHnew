<?php

namespace App\Services\Finance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * เปรียบเทียบข้อมูลตาราง icd101 (HOSxP Read-Only) กับ nhso_eclaim_icd101s (app_db)
 * แล้วบันทึกรายการที่ไม่ตรงกันลงในตาราง cancel_icd10 (app_db) พร้อมส่งออกไฟล์ .xlsx
 */
class CancelIcd10SyncService
{
    private const EXPORT_DIR = 'app/eclaim/icd101s';

    /**
     * ดึงข้อมูลจาก hosxp.icd101 ที่ไม่พบใน app_db.nhso_eclaim_icd101s มาเก็บใน app_db.cancel_icd10
     *
     * @return array<string, mixed>
     */
    public function sync(bool $exportExcel = true): array
    {
        @set_time_limit(300);
        $now = now();
        $nowStr = $now->toDateTimeString();

        // โหลดรหัสอ้างอิงจาก NHSO e-Claim (app_db) เข้า set ใน memory
        $exactSet = [];
        $noDotSet = [];
        DB::connection('mysql')
            ->table('nhso_eclaim_icd101s')
            ->orderBy('id')
            ->chunk(5000, function ($rows) use (&$exactSet, &$noDotSet): void {
                foreach ($rows as $row) {
                    $norm = $this->normalizeCode((string) ($row->code ?? ''));
                    if ($norm === '') {
                        continue;
                    }
                    $exactSet[$norm] = true;
                    $noDotSet[str_replace('.', '', $norm)] = true;
                }
            });

        $hosxpTotal = 0;
        $unmatchedRows = [];
        $unmatchedCodes = [];
        $activeYCount = 0;
        $activeNCount = 0;

        // อ่านจาก HOSxP แบบ Read-Only เท่านั้น
        DB::connection('hosxp')
            ->table('icd101')
            ->orderBy('code')
            ->chunk(2000, function ($rows) use (
                &$hosxpTotal,
                &$unmatchedRows,
                &$unmatchedCodes,
                &$activeYCount,
                &$activeNCount,
                $exactSet,
                $noDotSet,
                $nowStr
            ): void {
                foreach ($rows as $row) {
                    $hosxpTotal++;
                    $rawCode = (string) ($row->code ?? '');
                    $norm = $this->normalizeCode($rawCode);
                    $noDot = str_replace('.', '', $norm);

                    if ($norm !== '' && (isset($exactSet[$norm]) || isset($noDotSet[$noDot]))) {
                        continue;
                    }

                    $activeStatus = $this->cleanNullable($row->active_status ?? null, 1);
                    if (strtoupper((string) $activeStatus) === 'Y') {
                        $activeYCount++;
                    } elseif (strtoupper((string) $activeStatus) === 'N') {
                        $activeNCount++;
                    }

                    $unmatchedCodes[] = $rawCode;
                    $unmatchedRows[] = [
                        'code' => mb_substr($rawCode, 0, 16),
                        'normalized_code' => mb_substr($norm, 0, 16),
                        'name' => $this->cleanNullable($row->name ?? null, 200),
                        'spclty' => $this->cleanNullable($row->spclty ?? null, 2),
                        'tname' => $this->cleanNullable($row->tname ?? null, 150),
                        'code3' => $this->cleanNullable($row->code3 ?? null, 3),
                        'code4' => $this->cleanNullable($row->code4 ?? null, 1),
                        'code5' => $this->cleanNullable($row->code5 ?? null, 1),
                        'sex' => isset($row->sex) && $row->sex !== '' ? (int) $row->sex : null,
                        'ipd_valid' => $this->cleanNullable($row->ipd_valid ?? null, 1),
                        'icd10compat' => $this->cleanNullable($row->icd10compat ?? null, 1),
                        'icd10tmcompat' => $this->cleanNullable($row->icd10tmcompat ?? null, 1),
                        'active_status' => $activeStatus,
                        'hos_guid' => $this->cleanNullable($row->hos_guid ?? null, 38),
                        'hos_guid_ext' => $this->cleanNullable($row->hos_guid_ext ?? null, 64),
                        'codeset' => $this->cleanNullable($row->codeset ?? null, 5),
                        'synced_at' => $nowStr,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }
            });

        // บันทึกลง app_db.cancel_icd10 โดยใช้ upsert + delete (หลีกเลี่ยง TRUNCATE ตาม AppDbSafetyServiceProvider)
        DB::connection('mysql')->transaction(function () use ($unmatchedRows, $unmatchedCodes): void {
            if ($unmatchedCodes === []) {
                DB::connection('mysql')->table('cancel_icd10')->delete();

                return;
            }

            foreach (array_chunk($unmatchedRows, 500) as $chunk) {
                DB::connection('mysql')->table('cancel_icd10')->upsert(
                    $chunk,
                    ['code'],
                    [
                        'normalized_code', 'name', 'spclty', 'tname', 'code3', 'code4', 'code5',
                        'sex', 'ipd_valid', 'icd10compat', 'icd10tmcompat', 'active_status',
                        'hos_guid', 'hos_guid_ext', 'codeset', 'synced_at', 'updated_at',
                    ]
                );
            }

            DB::connection('mysql')
                ->table('cancel_icd10')
                ->whereNotIn('code', $unmatchedCodes)
                ->delete();
        });

        $dbTotal = DB::connection('mysql')->table('cancel_icd10')->count();
        $xlsxPath = $exportExcel ? $this->exportToExcel($unmatchedRows) : null;

        return [
            'hosxp_total' => $hosxpTotal,
            'nhso_total' => count($exactSet),
            'cancel_count' => count($unmatchedRows),
            'active_y_count' => $activeYCount,
            'active_n_count' => $activeNCount,
            'db_total_rows' => $dbTotal,
            'xlsx_path' => $xlsxPath,
        ];
    }

    /**
     * สร้าง Query สำหรับดึงข้อมูลจากตาราง cancel_icd10 ตามตัวกรอง
     *
     * @param  array{search?:?string,active_status?:?string,icd10tmcompat?:?string}  $filters
     */
    public function filteredQuery(array $filters = []): Builder
    {
        $query = DB::connection('mysql')->table('cancel_icd10');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->where('code', 'like', $like)
                    ->orWhere('normalized_code', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('tname', 'like', $like)
                    ->orWhere('code3', 'like', $like);
            });
        }

        $activeStatus = strtoupper(trim((string) ($filters['active_status'] ?? '')));
        if (in_array($activeStatus, ['Y', 'N'], true)) {
            $query->where('active_status', $activeStatus);
        }

        $tmCompat = strtoupper(trim((string) ($filters['icd10tmcompat'] ?? '')));
        if ($tmCompat === 'Y') {
            $query->where('icd10tmcompat', 'Y');
        } elseif ($tmCompat === 'N') {
            $query->where(function (Builder $q): void {
                $q->whereNull('icd10tmcompat')->orWhere('icd10tmcompat', '!=', 'Y');
            });
        }

        return $query->orderBy('normalized_code')->orderBy('code');
    }

    /**
     * สร้าง Spreadsheet จากชุดข้อมูลที่กรองแล้ว (ใช้ร่วมกันทั้ง export และ sync snapshot)
     *
     * @param  iterable<int, array<string, mixed>|object>  $rows
     */
    public function buildSpreadsheet(iterable $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('cancel_icd10');

        $headers = [
            'ลำดับ',
            'รหัสวินิจฉัย (code)',
            'รหัสมาตรฐาน',
            'ชื่อโรค (EN)',
            'ชื่อโรค (TH)',
            'กลุ่มโรค (code3)',
            'code4',
            'code5',
            'เพศ',
            'แผนก (spclty)',
            'IPD Valid',
            'ICD10 Compat',
            'ICD10-TM Compat',
            'สถานะใช้งาน (active)',
            'Codeset',
        ];

        $keys = [
            null,
            'code',
            'normalized_code',
            'name',
            'tname',
            'code3',
            'code4',
            'code5',
            'sex',
            'spclty',
            'ipd_valid',
            'icd10compat',
            'icd10tmcompat',
            'active_status',
            'codeset',
        ];

        foreach ($headers as $idx => $header) {
            $col = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$col}1", $header);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $rowNum = 2;
        $seq = 1;
        foreach ($rows as $rawRow) {
            $row = is_array($rawRow) ? $rawRow : (array) $rawRow;
            foreach ($keys as $idx => $key) {
                $col = Coordinate::stringFromColumnIndex($idx + 1);
                if ($key === null) {
                    $sheet->setCellValue("{$col}{$rowNum}", $seq);
                    continue;
                }
                $val = $row[$key] ?? '';
                if ($key === 'sex' && $val !== '' && $val !== null) {
                    $sheet->setCellValue("{$col}{$rowNum}", (int) $val);
                } else {
                    $sheet->setCellValueExplicit("{$col}{$rowNum}", (string) $val, DataType::TYPE_STRING);
                }
            }
            $seq++;
            $rowNum++;
        }

        foreach (range(1, count($headers)) as $idx) {
            $col = Coordinate::stringFromColumnIndex($idx);
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return $spreadsheet;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function exportToExcel(array $rows): string
    {
        $exportDir = storage_path(self::EXPORT_DIR);
        File::ensureDirectoryExists($exportDir);
        $xlsxPath = $exportDir.DIRECTORY_SEPARATOR.'cancel_icd10_latest.xlsx';

        $spreadsheet = $this->buildSpreadsheet($rows);
        $writer = new Xlsx($spreadsheet);
        $writer->save($xlsxPath);

        return $xlsxPath;
    }

    private function normalizeCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private function cleanNullable(mixed $value, int $maxLen): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = mb_convert_encoding((string) $value, 'UTF-8', 'UTF-8');

        return mb_substr($str, 0, $maxLen);
    }
}
