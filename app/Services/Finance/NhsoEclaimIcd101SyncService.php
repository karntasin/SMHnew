<?php

namespace App\Services\Finance;

use Carbon\Carbon;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * นำเข้าและส่งออกข้อมูลรหัสวินิจฉัยโรค ICD-10 (icd101s) จาก NHSO New e-Claim
 * บันทึกลงตาราง nhso_eclaim_icd101s ใน app_db (mysql) พร้อมสร้างไฟล์ Excel (.xlsx) และ JSON
 */
class NhsoEclaimIcd101SyncService
{
    private const AUTH_INFO_ENDPOINT = 'https://eclaim.nhso.go.th/Client/backend/api/auth/info';
    private const SEARCH_ENDPOINT = 'https://eclaim.nhso.go.th/Client/backend/api/v1/lookup/icd101s/_search';
    private const EXPORT_DIR = 'app/eclaim/icd101s';

    /**
     * ดึงข้อมูลทั้งหมดจาก e-Claim API โดยใช้ Bearer JWT Token ที่ได้หลังล็อกอิน
     *
     * @return array<string, mixed>
     */
    public function syncWithBearerToken(string $bearerToken, int $pageSize = 2000): array
    {
        @set_time_limit(300);
        $token = trim(preg_replace('/^Bearer\s+/i', '', $bearerToken) ?? '');
        $token = trim($token, "\"' \t\n\r\0\x0B");
        if ($token === '' || strtolower($token) === 'null') {
            throw new RuntimeException('ไม่พบ Bearer token (อาจคัดลอกจากแท็บที่ยังไม่ได้ล็อกอิน) — กรุณาคัดลอก token จากแท็บ eclaim.nhso.go.th');
        }

        $this->assertJwtNotExpired($token);

        $client = new Client([
            'verify' => (bool) config('cgd_eclaim.verify_ssl', false),
            'timeout' => 60,
            'connect_timeout' => 20,
            'http_errors' => false,
        ]);

        $cMenuId = $this->resolveIcd101MenuId($client, $token);
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Origin' => 'https://eclaim.nhso.go.th',
            'Referer' => 'https://eclaim.nhso.go.th/Client/data-mgt/icd101s',
        ];
        if ($cMenuId !== null) {
            $headers['C-Menu'] = (string) $cMenuId;
        }

        $allRecords = [];
        $page = 0;
        $totalExpected = null;

        while (true) {
            $res = $client->post(self::SEARCH_ENDPOINT, [
                'json' => [
                    'isSelectAll' => true,
                    'page' => $page,
                    'size' => $pageSize,
                    'sort' => [],
                    'where' => [],
                ],
                'headers' => $headers,
            ]);

            $status = $res->getStatusCode();
            $body = json_decode((string) $res->getBody(), true);
            if ($status >= 400 || ! is_array($body)) {
                throw new RuntimeException("เรียก API icd101s ไม่สำเร็จ (HTTP {$status}): ".(string) $res->getBody());
            }

            $rows = $this->extractRows($body);
            if ($totalExpected === null) {
                $totalExpected = $this->extractTotal($body);
            }

            foreach ($rows as $row) {
                if (is_array($row)) {
                    $allRecords[] = $row;
                }
            }

            if ($rows === [] || count($rows) < $pageSize) {
                break;
            }
            if ($totalExpected !== null && count($allRecords) >= $totalExpected) {
                break;
            }

            $page++;
            if ($page > 500) {
                throw new RuntimeException('เกินจำนวนหน้าสูงสุดที่กำหนด (500 หน้า)');
            }
        }

        $summary = $this->importRecords($allRecords);
        $summary['api_total_reported'] = $totalExpected;
        $summary['pages_fetched'] = $page + 1;

        return $summary;
    }

    /**
     * นำเข้าข้อมูลจากไฟล์ JSON ที่ดาวน์โหลดมาจากเบราว์เซอร์
     *
     * @return array<string, mixed>
     */
    public function importFromJsonFile(string $filePath): array
    {
        if (! File::exists($filePath)) {
            throw new RuntimeException("ไม่พบไฟล์ JSON: {$filePath}");
        }

        $raw = File::get($filePath);
        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new RuntimeException('ไฟล์ JSON ไม่ถูกต้องหรือไม่สามารถถอดรหัสได้');
        }

        $rows = array_is_list($decoded) ? $decoded : $this->extractRows($decoded);
        $summary = $this->importRecords($rows);
        $summary['source_file'] = $filePath;
        if (! array_is_list($decoded) && isset($decoded['total'])) {
            $summary['api_total_reported'] = (int) $decoded['total'];
        }

        return $summary;
    }

    /**
     * บันทึก/อัปเดตข้อมูลทั้งหมดลงตาราง nhso_eclaim_icd101s (app_db) และส่งออก .xlsx + .json
     *
     * @param  list<array<string, mixed>>  $records
     * @return array<string, mixed>
     */
    public function importRecords(array $records): array
    {
        @set_time_limit(300);
        $now = now();
        $nowStr = $now->toDateTimeString();

        $deduped = [];
        $skipped = 0;

        foreach ($records as $item) {
            if (! is_array($item)) {
                $skipped++;
                continue;
            }

            $code = trim((string) ($item['code'] ?? $item['icd10'] ?? ''));
            if ($code === '') {
                $skipped++;
                continue;
            }

            $deduped[$code] = [
                'remote_id' => isset($item['id']) ? (string) $item['id'] : null,
                'code' => mb_substr($code, 0, 32),
                'desc_r' => isset($item['descR']) ? (string) $item['descR'] : (isset($item['desc_r']) ? (string) $item['desc_r'] : null),
                'start_date' => $this->normalizeDate($item['startDate'] ?? $item['start_date'] ?? null),
                'end_date' => $this->normalizeDate($item['endDate'] ?? $item['end_date'] ?? null),
                'sex' => isset($item['sex']) && $item['sex'] !== '' ? mb_substr((string) $item['sex'], 0, 16) : null,
                'ptype' => isset($item['ptype']) && $item['ptype'] !== '' ? mb_substr((string) $item['ptype'], 0, 32) : null,
                'valid' => array_key_exists('valid', $item) && $item['valid'] !== null ? (bool) $item['valid'] : null,
                'raw_payload' => json_encode($item, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'synced_at' => $nowStr,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];
        }

        $rowsToUpsert = array_values($deduped);
        $upsertedCount = 0;

        foreach (array_chunk($rowsToUpsert, 500) as $chunk) {
            DB::connection('mysql')->table('nhso_eclaim_icd101s')->upsert(
                $chunk,
                ['code'],
                ['remote_id', 'desc_r', 'start_date', 'end_date', 'sex', 'ptype', 'valid', 'raw_payload', 'synced_at', 'updated_at']
            );
            $upsertedCount += count($chunk);
        }

        $exports = $this->writeExports($records, $rowsToUpsert, $now);
        $dbTotal = DB::connection('mysql')->table('nhso_eclaim_icd101s')->count();

        return [
            'received_count' => count($records),
            'unique_codes_upserted' => $upsertedCount,
            'skipped_count' => $skipped,
            'db_total_rows' => $dbTotal,
            'exports' => $exports,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rawRecords
     * @param  list<array<string, mixed>>  $normalizedRows
     * @return array{json_path:string,xlsx_path:string,xlsx_latest_path:string}
     */
    private function writeExports(array $rawRecords, array $normalizedRows, Carbon $now): array
    {
        $exportDir = storage_path(self::EXPORT_DIR);
        File::ensureDirectoryExists($exportDir);

        $stamp = $now->format('Ymd_His');
        $jsonPath = $exportDir.DIRECTORY_SEPARATOR.'icd101s_latest.json';
        $xlsxPath = $exportDir.DIRECTORY_SEPARATOR."icd101s_{$stamp}.xlsx";
        $xlsxLatestPath = $exportDir.DIRECTORY_SEPARATOR.'icd101s_latest.xlsx';

        File::put(
            $jsonPath,
            json_encode([
                'synced_at' => $now->toIso8601String(),
                'count' => count($rawRecords),
                'data' => $rawRecords,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE)
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('icd101s');

        $headers = ['remote_id', 'code', 'descR', 'startDate', 'endDate', 'sex', 'ptype', 'valid'];
        foreach ($headers as $colIdx => $header) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValue("{$colLetter}1", $header);
        }

        $rowNum = 2;
        foreach ($normalizedRows as $row) {
            $sheet->setCellValueExplicit("A{$rowNum}", (string) ($row['remote_id'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$rowNum}", (string) $row['code'], DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowNum}", (string) ($row['desc_r'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("D{$rowNum}", $row['start_date'] ?? '');
            $sheet->setCellValue("E{$rowNum}", $row['end_date'] ?? '');
            $sheet->setCellValueExplicit("F{$rowNum}", (string) ($row['sex'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("G{$rowNum}", (string) ($row['ptype'] ?? ''), DataType::TYPE_STRING);
            $sheet->setCellValue("H{$rowNum}", $row['valid'] === null ? '' : ($row['valid'] ? 'TRUE' : 'FALSE'));
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($xlsxPath);
        File::copy($xlsxPath, $xlsxLatestPath);

        return [
            'json_path' => $jsonPath,
            'xlsx_path' => $xlsxPath,
            'xlsx_latest_path' => $xlsxLatestPath,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function extractRows(array $body): array
    {
        foreach (['data', 'content', 'items', 'records', 'rows'] as $key) {
            if (isset($body[$key]) && is_array($body[$key])) {
                return array_values($body[$key]);
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractTotal(array $body): ?int
    {
        foreach (['totalSize', 'totalElements', 'total', 'totalRecords', 'recordsTotal', 'count'] as $key) {
            if (isset($body[$key]) && is_numeric($body[$key])) {
                return (int) $body[$key];
            }
        }

        return null;
    }

    private function assertJwtNotExpired(string $token): void
    {
        $parts = explode('.', $token);
        if (count($parts) < 2) {
            return;
        }
        $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')) ?: '', true);
        if (is_array($payload) && isset($payload['exp']) && is_numeric($payload['exp'])) {
            $exp = (int) $payload['exp'];
            if ($exp < time()) {
                $expTime = Carbon::createFromTimestamp($exp, 'Asia/Bangkok')->format('d/m/Y H:i:s');
                throw new RuntimeException("Token หมดอายุแล้ว (หมดอายุเมื่อ {$expTime}) — กรุณากด Refresh หน้า eclaim.nhso.go.th/Client/data-mgt/icd101s (หรือสแกน ThaiD ใหม่ถ้าหลุดออก) แล้วคัดลอก token ใหม่อีกครั้ง");
            }
        }
    }

    private function resolveIcd101MenuId(Client $client, string $token): ?string
    {
        $res = $client->post(self::AUTH_INFO_ENDPOINT, [
            'json' => ['token' => $token],
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'Origin' => 'https://eclaim.nhso.go.th',
                'Referer' => 'https://eclaim.nhso.go.th/Client/data-mgt/icd101s',
            ],
        ]);

        if ($res->getStatusCode() >= 400) {
            return null;
        }

        $info = json_decode((string) $res->getBody(), true);
        if (! is_array($info) || empty($info['menus']) || ! is_array($info['menus'])) {
            return null;
        }

        return $this->findMenuIdByUrl($info['menus'], 'icd101');
    }

    /**
     * @param  array<int|string, mixed>  $menus
     */
    private function findMenuIdByUrl(array $menus, string $needle): ?string
    {
        foreach ($menus as $item) {
            if (! is_array($item)) {
                continue;
            }
            $refMenu = $item['refMenu'] ?? $item;
            $url = is_array($refMenu) ? (string) ($refMenu['url'] ?? $item['url'] ?? '') : '';
            if ($url !== '' && stripos($url, $needle) !== false) {
                $id = $refMenu['id'] ?? $item['id'] ?? null;
                if ($id !== null && $id !== '') {
                    return (string) $id;
                }
            }
            if (! empty($item['children']) && is_array($item['children'])) {
                $found = $this->findMenuIdByUrl($item['children'], $needle);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function normalizeDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
