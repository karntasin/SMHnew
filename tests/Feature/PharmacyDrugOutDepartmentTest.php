<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureProfileIsCompleted;
use App\Http\Middleware\RedirectSubdirectoryOnDocumentRoot;
use App\Models\Department;
use App\Models\Pharmacy\PharmacyItem;
use App\Models\Pharmacy\PharmacyLocation;
use App\Models\Pharmacy\PharmacyLot;
use App\Models\Pharmacy\PharmacyStockBalance;
use App\Models\Pharmacy\PharmacyStockMovement;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PharmacyDrugOutDepartmentTest extends TestCase
{
    use DatabaseTransactions;

    private function actingUser(): User
    {
        $user = User::query()->first() ?? User::factory()->create([
            'must_change_password' => false,
            'profile_completed' => true,
        ]);

        $this->actingAs($user);
        $this->withoutMiddleware([
            CheckMenuPermission::class,
            EnsureProfileIsCompleted::class,
            EnsurePasswordChanged::class,
            RedirectSubdirectoryOnDocumentRoot::class,
            ValidateCsrfToken::class,
        ]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractInertiaPage(string $html): array
    {
        $this->assertSame(1, preg_match('/data-page=(["\'])(.*?)\1/s', $html, $matches));
        $page = json_decode(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        $this->assertIsArray($page);

        return $page;
    }

    private function createStockFixture(string $catalog): array
    {
        $suffix = Str::upper(Str::random(6));

        $location = PharmacyLocation::query()->create([
            'code' => "TEST_LOC_{$suffix}",
            'name' => "จุดทดสอบ {$suffix}",
            'type' => 'pharmacy',
            'catalog' => $catalog,
            'is_active' => true,
            'sort_order' => 999,
        ]);

        $item = PharmacyItem::query()->create([
            'icode' => "T{$suffix}",
            'name' => "รายการทดสอบ {$suffix}",
            'item_type' => $catalog,
            'unit' => 'ชิ้น',
            'base_unit' => 'ชิ้น',
            'is_active' => true,
        ]);

        PharmacyStockBalance::query()->create([
            'location_id' => $location->id,
            'item_id' => $item->id,
            'qty_on_hand' => 20,
            'qty_reserved' => 0,
            'reorder_level' => 2,
            'min_level' => 1,
        ]);

        PharmacyLot::query()->create([
            'item_id' => $item->id,
            'location_id' => $location->id,
            'lot_no' => "LOT-{$suffix}",
            'received_at' => now()->toDateString(),
            'expires_at' => now()->addMonths(6)->toDateString(),
            'qty_received' => 20,
            'qty_remaining' => 20,
            'qr_token' => Str::lower((string) Str::ulid()),
            'status' => 'active',
        ]);

        return [$location, $item];
    }

    public function test_drug_out_and_supply_out_pages_receive_only_active_departments(): void
    {
        $this->actingUser();

        $activeDept = Department::query()->create([
            'name' => 'แผนกทดสอบเปิดใช้งาน '.Str::random(5),
            'code' => 'ACT99',
            'is_active' => true,
        ]);

        $inactiveDept = Department::query()->create([
            'name' => 'แผนกทดสอบปิดใช้งาน '.Str::random(5),
            'code' => 'INA99',
            'is_active' => false,
        ]);

        foreach (['/pharmacy/inventory/drug-out', '/pharmacy/supplies/drug-out'] as $url) {
            $response = $this->get("http://localhost{$url}");
            $response->assertOk();

            $page = $this->extractInertiaPage((string) $response->getContent());
            $this->assertSame('Pharmacy/Inventory/DrugOut', $page['component'] ?? null);

            $departments = collect($page['props']['departments'] ?? []);
            $this->assertTrue($departments->contains(fn (array $d) => $d['name'] === $activeDept->name && $d['code'] === 'ACT99'));
            $this->assertFalse($departments->contains(fn (array $d) => $d['name'] === $inactiveDept->name));
        }
    }

    public function test_issue_accepts_active_department_and_rejects_arbitrary_or_inactive_recipient(): void
    {
        $this->actingUser();

        $activeDept = Department::query()->create([
            'name' => 'แผนกผู้รับที่ถูกต้อง '.Str::random(5),
            'code' => 'VAL01',
            'is_active' => true,
        ]);

        $inactiveDept = Department::query()->create([
            'name' => 'แผนกผู้รับที่ปิดใช้งาน '.Str::random(5),
            'code' => 'INV01',
            'is_active' => false,
        ]);

        foreach ([
            ['catalog' => 'drug', 'endpoint' => '/pharmacy/inventory/drug-out/issue'],
            ['catalog' => 'nondrug', 'endpoint' => '/pharmacy/supplies/drug-out/issue'],
        ] as $case) {
            [$location, $item] = $this->createStockFixture($case['catalog']);

            $invalidFreeText = $this->post("http://localhost{$case['endpoint']}", [
                'location_id' => $location->id,
                'icode' => $item->icode,
                'qty' => 1,
                'reason' => 'department',
                'recipient' => 'แผนกที่พิมพ์เองไม่มีในระบบ',
            ]);
            $invalidFreeText->assertSessionHasErrors('recipient');

            $invalidInactive = $this->post("http://localhost{$case['endpoint']}", [
                'location_id' => $location->id,
                'icode' => $item->icode,
                'qty' => 1,
                'reason' => 'department',
                'recipient' => $inactiveDept->name,
            ]);
            $invalidInactive->assertSessionHasErrors('recipient');

            $validResponse = $this->post("http://localhost{$case['endpoint']}", [
                'location_id' => $location->id,
                'icode' => $item->icode,
                'qty' => 2,
                'reason' => 'department',
                'recipient' => $activeDept->name,
            ]);
            $validResponse->assertSessionHasNoErrors();
            $validResponse->assertSessionHas('success');

            $movement = PharmacyStockMovement::query()
                ->where('item_id', $item->id)
                ->where('from_location_id', $location->id)
                ->latest('id')
                ->first();

            $this->assertNotNull($movement);
            $this->assertStringContainsString("[{$activeDept->name}]", (string) $movement->note);

            $nullableResponse = $this->post("http://localhost{$case['endpoint']}", [
                'location_id' => $location->id,
                'icode' => $item->icode,
                'qty' => 1,
                'reason' => 'damaged',
                'recipient' => null,
            ]);
            $nullableResponse->assertSessionHasNoErrors();
        }
    }
}
