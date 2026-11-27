<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureProfileIsCompleted;
use App\Http\Middleware\RedirectSubdirectoryOnDocumentRoot;
use App\Models\User;
use App\Services\DepartmentDataExcelService;
use App\Services\DepartmentDataService;
use Mockery;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class DepartmentDataRadiologyTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function sampleRadiologyPayload(): array
    {
        return [
            'department' => [
                'code' => '005',
                'name' => 'แผนกรังสีกรรม',
                'short' => 'รังสีกรรม',
                'icon' => 'Scan',
                'color' => '#6366f1',
                'source' => 'xray',
                'resolved_wards' => [],
            ],
            'connection' => ['connected' => true],
            'filters' => ['start_date' => '2026-11-01', 'end_date' => '2026-11-26'],
            'source' => 'xray',
            'sections' => config('department_data.sections_xray'),
            'zones' => config('department_data.zones_xray'),
            'summary' => [
                'visits' => 356,
                'exams' => 356,
                'orders' => 260,
                'patients' => 240,
                'opd' => 245,
                'ipd' => 15,
                'confirmed' => 350,
                'pending' => 6,
                'read_film' => 320,
                'avg_tat_minutes' => 18.5,
                'revenue' => 150010.00,
                'opd_revenue' => 142960.00,
                'ipd_revenue' => 7050.00,
                'avg_revenue' => 576.96,
                'xray_report_revenue' => 88280.00,
                'direct_charge_revenue' => 61730.00,
                'total_qty' => 431,
                'fee_items_count' => 8,
                'fee_orders' => 396,
                'male' => 140,
                'female' => 118,
                'unknown_sex' => 2,
            ],
            'service_fees' => [
                [
                    'code' => '3001377',
                    'name' => 'ภาพถ่ายเอ็กซเรย์ดิจิตัล',
                    'unit' => 'ครั้ง',
                    'billcode' => '51001',
                    'orders' => 340,
                    'visits' => 220,
                    'qty' => 340,
                    'opd_qty' => 325,
                    'ipd_qty' => 15,
                    'unit_price' => 252.65,
                    'master_price' => 250.00,
                    'opd_revenue' => 82150.00,
                    'ipd_revenue' => 3750.00,
                    'revenue' => 85900.00,
                    'share_pct' => 57.3,
                ],
                [
                    'code' => '3001404',
                    'name' => 'Bone density: X-Rays whole body',
                    'unit' => 'ครั้ง',
                    'billcode' => '51008',
                    'orders' => 17,
                    'visits' => 17,
                    'qty' => 17,
                    'opd_qty' => 17,
                    'ipd_qty' => 0,
                    'unit_price' => 2000.00,
                    'master_price' => 2000.00,
                    'opd_revenue' => 34000.00,
                    'ipd_revenue' => 0.00,
                    'revenue' => 34000.00,
                    'share_pct' => 22.7,
                ],
            ],
            'payment_status' => [
                ['code' => '02', 'name' => 'ลูกหนี้สิทธิ', 'total' => 312, 'qty' => 330, 'revenue' => 122850.00, 'share_pct' => 81.9],
                ['code' => '01', 'name' => 'ชำระเองเบิกได้', 'total' => 33, 'qty' => 50, 'revenue' => 14410.00, 'share_pct' => 9.6],
            ],
            'rights' => [
                ['code' => '12', 'name' => 'สิทธิจ่ายตรง สกส (กรมบัญชีกลาง)', 'visits' => 164, 'orders' => 224, 'qty' => 224, 'opd_revenue' => 88000.00, 'ipd_revenue' => 4560.00, 'revenue' => 92560.00, 'share_pct' => 61.7],
                ['code' => '06', 'name' => 'ชำระเงินเอง', 'visits' => 58, 'orders' => 60, 'qty' => 60, 'opd_revenue' => 16490.00, 'ipd_revenue' => 0.00, 'revenue' => 16490.00, 'share_pct' => 11.0],
            ],
            'trend' => [
                ['date' => '2026-11-01', 'label' => '1 พ.ย.', 'visits' => 15, 'patients' => 12, 'revenue' => 6250.00],
                ['date' => '2026-11-02', 'label' => '2 พ.ย.', 'visits' => 22, 'patients' => 18, 'revenue' => 9100.00],
            ],
            'items' => [
                ['code' => '7', 'name' => 'Chest', 'total' => 181, 'revenue' => 45250.00],
            ],
            'groups' => [
                ['code' => 'X-Ray', 'name' => 'X-Ray', 'total' => 310, 'revenue' => 78000.00],
            ],
            'departments' => [
                ['code' => '002', 'name' => 'ห้องตรวจโรคผู้ป่วยนอก', 'total' => 190],
            ],
            'hourly' => [
                ['hour' => '09:00', 'visits' => 45],
            ],
        ];
    }

    private function actingUser(): User
    {
        $user = (new User())->forceFill([
            'id' => 999999,
            'name' => 'Test User',
            'username' => 'testuser',
            'email' => 'test@example.com',
            'must_change_password' => false,
            'profile_completed' => true,
        ]);
        $this->actingAs($user);
        $this->withoutMiddleware([
            CheckMenuPermission::class,
            EnsureProfileIsCompleted::class,
            EnsurePasswordChanged::class,
            RedirectSubdirectoryOnDocumentRoot::class,
        ]);

        return $user;
    }

    public function test_radiology_dashboard_returns_service_fees_and_rights_props(): void
    {
        $this->actingUser();
        $payload = $this->sampleRadiologyPayload();

        $mock = Mockery::mock(DepartmentDataService::class)->makePartial();
        $mock->shouldReceive('findDepartment')->with('005')->andReturn($payload['department']);
        $mock->shouldReceive('dashboard')->with('005', '2026-11-01', '2026-11-26')->andReturn($payload);
        $this->app->instance(DepartmentDataService::class, $mock);

        $response = $this->get('http://localhost/department-data/005?start_date=2026-11-01&end_date=2026-11-26');
        $this->assertSame(200, $response->status(), 'Redirected to: '.(string) $response->headers->get('Location'));

        $html = $response->getContent();
        $this->assertIsString($html);
        $this->assertSame(1, preg_match('/data-page=(["\'])(.*?)\1/s', $html, $matches), 'Expected Inertia data-page attribute in HTML.');
        $page = json_decode(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

        $this->assertIsArray($page);
        $this->assertSame('DepartmentData/Show', $page['component'] ?? null);
        $props = $page['props'] ?? [];
        $this->assertSame('xray', $props['source'] ?? null);
        $this->assertCount(2, $props['service_fees'] ?? []);
        $this->assertCount(2, $props['payment_status'] ?? []);
        $this->assertCount(2, $props['rights'] ?? []);
        $this->assertEquals(150010, $props['summary']['revenue'] ?? null);
    }

    public function test_radiology_pdf_exports_render_successfully_for_full_and_sections(): void
    {
        $this->actingUser();
        $payload = $this->sampleRadiologyPayload();

        $mock = Mockery::mock(DepartmentDataService::class)->makePartial();
        $mock->shouldReceive('findDepartment')->with('005')->andReturn($payload['department']);
        $mock->shouldReceive('sectionsFor')->andReturn($payload['sections']);
        $mock->shouldReceive('dashboard')->with('005', '2026-11-01', '2026-11-26')->andReturn($payload);
        $this->app->instance(DepartmentDataService::class, $mock);

        $this->assertFileExists(public_path('images/official/hospital-logo.jpg'));

        foreach ([
            'http://localhost/department-data/005/export-pdf?start_date=2026-11-01&end_date=2026-11-26',
            'http://localhost/department-data/005/export-pdf/service_fees?start_date=2026-11-01&end_date=2026-11-26',
            'http://localhost/department-data/005/export-pdf/rights?start_date=2026-11-01&end_date=2026-11-26',
        ] as $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->status(), "URL {$url} redirected to: ".(string) $res->headers->get('Location'));
            $res->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $res->getContent());
            $this->assertGreaterThan(15000, strlen($res->getContent()));
        }
    }

    public function test_radiology_excel_export_generates_valid_multisheet_workbook(): void
    {
        $this->actingUser();
        $payload = $this->sampleRadiologyPayload();

        $mock = Mockery::mock(DepartmentDataService::class)->makePartial();
        $mock->shouldReceive('findDepartment')->with('005')->andReturn($payload['department']);
        $mock->shouldReceive('dashboard')->with('005', '2026-11-01', '2026-11-26')->andReturn($payload);
        $this->app->instance(DepartmentDataService::class, $mock);

        $res = $this->get('http://localhost/department-data/005/export-excel?start_date=2026-11-01&end_date=2026-11-26');
        $res->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $res->headers->get('Content-Type')
        );

        $content = $res->streamedContent();
        $tmp = tempnam(sys_get_temp_dir(), 'xray_xlsx_');
        file_put_contents($tmp, $content);

        try {
            $book = IOFactory::load($tmp);
            $this->assertSame(
                ['สรุปภาพรวม', 'ค่าบริการตามค่าใช้จ่าย', 'สิทธิการรักษา', 'รายการตรวจและกลุ่ม', 'หน่วยงานและแนวโน้ม'],
                $book->getSheetNames()
            );

            $feeSheet = $book->getSheetByName('ค่าบริการตามค่าใช้จ่าย');
            $this->assertNotNull($feeSheet);
            $this->assertSame('3001377', (string) $feeSheet->getCell('B6')->getValue());
            $this->assertSame('51001', (string) $feeSheet->getCell('C6')->getValue());
            $this->assertSame('ภาพถ่ายเอ็กซเรย์ดิจิตัล', (string) $feeSheet->getCell('D6')->getValue());
            $this->assertEqualsWithDelta(119900.0, (float) $feeSheet->getCell('K8')->getCalculatedValue(), 0.01);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_live_hosxp_radiology_service_exposes_no_pii_and_builds_workbook(): void
    {
        $service = app(DepartmentDataService::class);
        $data = $service->dashboard('005', date('Y-m-01'), date('Y-m-d'));

        $this->assertSame('xray', $data['source']);
        $this->assertArrayHasKey('service_fees', $data);
        $this->assertArrayHasKey('payment_status', $data);
        $this->assertArrayHasKey('rights', $data);

        $portable = collect($data['service_fees'])->firstWhere('code', '3006059');
        $this->assertNotNull($portable, 'Expected icode 3006059 (Portable X-ray) in live service_fees.');
        $this->assertSame('41004', $portable['billcode']);

        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertIsString($json);
        $this->assertStringNotContainsString('"cid"', $json);

        $excel = app(DepartmentDataExcelService::class);
        $book = $excel->buildWorkbook($data, date('Y-m-01'), date('Y-m-d'));
        $this->assertCount(5, $book->getAllSheets());
    }
}
