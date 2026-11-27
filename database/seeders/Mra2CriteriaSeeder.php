<?php

namespace Database\Seeders;

use App\Models\Mra2\Mra2Category;
use App\Models\Mra2\Mra2Criteria;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * เกณฑ์ MRA2 ปี 2563 จากไฟล์ Medical_Record_Audit_Guideline_OPD_ER_Part1.docx
 * และ Medical_Record_Audit_Guideline_IPD_Part1.docx
 */
class Mra2CriteriaSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedChannel('opd', config('mra2_criteria_opd'));
        $this->seedChannel('ipd', config('mra2_criteria_ipd'));

        // Seed dynamic menu if not exists
        $this->seedMenu();
    }

    private function seedChannel(string $auditType, ?array $config): void
    {
        if (!$config || empty($config['sections'])) {
            return;
        }

        foreach ($config['sections'] as $sectionKey => $section) {
            $number = (int) ($section['number'] ?? 0);
            $code = strtoupper($auditType) . '-' . str_pad((string) $number, 2, '0', STR_PAD_LEFT);

            $category = Mra2Category::updateOrCreate(
                [
                    'audit_type' => $auditType,
                    'section_key' => $sectionKey,
                ],
                [
                    'code' => $code,
                    'name' => $section['title'] ?? $sectionKey,
                    'name_en' => $sectionKey,
                    'description' => $config['subtitle'] ?? null,
                    'hint' => $section['hint'] ?? null,
                    'sort_order' => $number,
                    'weight' => 1.00,
                    'is_conditional' => (bool) ($section['conditional'] ?? false),
                    'is_required_section' => (bool) ($section['required'] ?? !($section['conditional'] ?? false)),
                    'is_active' => true,
                ]
            );

            $sort = 0;

            // 1. Items ปกติ
            foreach (($section['items'] ?? []) as $itemCode => $label) {
                $sort++;
                Mra2Criteria::updateOrCreate(
                    [
                        'mra2_category_id' => $category->id,
                        'code' => $itemCode,
                    ],
                    [
                        'group_key' => null,
                        'group_title' => null,
                        'name' => $label,
                        'name_en' => $itemCode,
                        'description' => null,
                        'audit_guide' => $section['hint'] ?? null,
                        'data_type' => 'both',
                        'max_score' => 1,
                        'sort_order' => $sort,
                        'is_required' => !($section['conditional'] ?? false),
                        'is_bonus' => false,
                        'is_deduction' => false,
                        'is_active' => true,
                    ]
                );
            }

            // 2. Bonus items (ถ้ามี)
            foreach (($section['bonus'] ?? []) as $itemCode => $label) {
                $sort++;
                Mra2Criteria::updateOrCreate(
                    [
                        'mra2_category_id' => $category->id,
                        'code' => $itemCode,
                    ],
                    [
                        'group_key' => 'bonus',
                        'group_title' => 'คะแนนเพิ่มพิเศษ',
                        'name' => $label,
                        'name_en' => $itemCode,
                        'description' => 'ให้คะแนนเพิ่มพิเศษตามเกณฑ์',
                        'audit_guide' => $section['hint'] ?? null,
                        'data_type' => 'manual',
                        'max_score' => 1,
                        'sort_order' => $sort,
                        'is_required' => false,
                        'is_bonus' => true,
                        'is_deduction' => false,
                        'is_active' => true,
                    ]
                );
            }

            // 3. Deduction items (ถ้ามี)
            foreach (($section['deduction'] ?? []) as $itemCode => $label) {
                $sort++;
                Mra2Criteria::updateOrCreate(
                    [
                        'mra2_category_id' => $category->id,
                        'code' => $itemCode,
                    ],
                    [
                        'group_key' => 'deduction',
                        'group_title' => 'เกณฑ์หักคะแนน',
                        'name' => $label,
                        'name_en' => $itemCode,
                        'description' => 'หักคะแนนกรณีไม่เป็นไปตามเกณฑ์',
                        'audit_guide' => $section['hint'] ?? null,
                        'data_type' => 'manual',
                        'max_score' => 1,
                        'sort_order' => $sort,
                        'is_required' => false,
                        'is_bonus' => false,
                        'is_deduction' => true,
                        'is_active' => true,
                    ]
                );
            }
        }
    }

    private function seedMenu(): void
    {
        // Parent is Quality Center (Menu 10: ศูนย์พัฒนาคุณภาพ)
        $qualityCenterId = DB::table('menus')->where('id', 10)->value('id')
            ?: DB::table('menus')->where('title', 'like', '%ศูนย์พัฒนาคุณภาพ%')->value('id')
            ?: DB::table('menus')->where('title', 'like', '%งานคุณภาพ%')->value('id');

        // 1. Create / Update Main MRA 2 Group Menu
        $mainMenu = DB::table('menus')->where('title', 'MRA 2 (เกณฑ์ 2563)')->first()
            ?: DB::table('menus')->where('route', 'mra2.index')->where('parent_id', $qualityCenterId)->first();

        if (!$mainMenu) {
            $mainMenuId = DB::table('menus')->insertGetId([
                'title' => 'MRA 2 (เกณฑ์ 2563)',
                'icon' => 'ClipboardCheck',
                'route' => 'mra2.index',
                'permission_name' => null,
                'parent_id' => $qualityCenterId,
                'order' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            $mainMenuId = $mainMenu->id;
            DB::table('menus')->where('id', $mainMenuId)->update([
                'title' => 'MRA 2 (เกณฑ์ 2563)',
                'icon' => 'ClipboardCheck',
                'route' => 'mra2.index',
                'permission_name' => null,
                'parent_id' => $qualityCenterId,
                'order' => 6,
            ]);
        }

        // Delete old submenus under mainMenuId if any to refresh
        DB::table('menus')->where('parent_id', $mainMenuId)->delete();

        // 2. Insert Submenus under MRA 2
        $submenus = [
            ['title' => 'ภาพรวม MRA 2', 'route' => 'mra2.dashboard', 'icon' => 'LayoutDashboard', 'order' => 1],
            ['title' => 'รายการตรวจ', 'route' => 'mra2.index', 'icon' => 'ClipboardList', 'order' => 2],
            ['title' => 'คิวตรวจ HOSxP', 'route' => 'mra2.queue', 'icon' => 'Layers', 'order' => 3],
            ['title' => 'สร้างการตรวจใหม่', 'route' => 'mra2.create', 'icon' => 'Plus', 'order' => 4],
            ['title' => 'รายงาน MRA 2', 'route' => 'mra2.reports', 'icon' => 'BarChart3', 'order' => 5],
            ['title' => 'คู่มือเกณฑ์ 2563', 'route' => 'mra2.guide', 'icon' => 'BookOpen', 'order' => 6],
        ];

        foreach ($submenus as $sub) {
            DB::table('menus')->insert([
                'title' => $sub['title'],
                'icon' => $sub['icon'],
                'route' => $sub['route'],
                'permission_name' => null,
                'parent_id' => $mainMenuId,
                'order' => $sub['order'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 3. Inject into user_hub_layouts next to child-165
        $cardKey = "child-{$mainMenuId}";
        $layouts = DB::table('user_hub_layouts')->get();
        foreach ($layouts as $row) {
            $layout = json_decode($row->layout, true) ?: [];
            $order = $layout['order'] ?? [];
            if (!in_array($cardKey, $order, true)) {
                $idx = array_search('child-165', $order, true);
                if ($idx !== false) {
                    array_splice($order, $idx + 1, 0, [$cardKey]);
                } else {
                    $order[] = $cardKey;
                }
                $layout['order'] = array_values(array_unique($order));
                DB::table('user_hub_layouts')->where('id', $row->id)->update([
                    'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
