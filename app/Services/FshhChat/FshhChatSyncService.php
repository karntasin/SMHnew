<?php

namespace App\Services\FshhChat;

use App\Models\Department;
use App\Models\TeamHa;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class FshhChatSyncService
{
    public function __construct(
        protected readonly FshhChatClient $client,
    ) {}

    public function syncUser(User $user): void
    {
        if (! $this->client->isConfigured()) {
            return;
        }

        // ผู้ใช้ไม่มี LINE ก็ sync ได้ (Worker จะใช้ web:{laravelUserId})
        $this->client->call('syncUser', $this->userPayload($user));
    }

    /**
     * สร้างเซสชันแชทแล้วคืน sessionToken (ใช้กับ password / web login)
     *
     * @return array{success: bool, sessionToken?: string, error?: string}
     */
    public function createChatSession(User $user): array
    {
        if (! $this->client->isConfigured()) {
            return ['success' => false, 'error' => 'ยังไม่ได้ตั้งค่า S-Chat'];
        }

        $result = $this->client->call('createWebSession', $this->userPayload($user));
        $token = is_array($result) ? (string) ($result['sessionToken'] ?? '') : '';
        if (($result['success'] ?? false) !== true || $token === '') {
            return [
                'success' => false,
                'error' => (string) ($result['error'] ?? 'เปิด S-Chat ไม่สำเร็จ'),
            ];
        }

        return [
            'success' => true,
            'sessionToken' => $token,
        ];
    }

    /**
     * สร้างเซสชันแชทให้ผู้ใช้ที่ล็อกอินเว็บอยู่ แล้วคืน URL เปิด S-Chat
     *
     * @return array{success: bool, url?: string, error?: string}
     */
    public function openWebSession(User $user): array
    {
        $session = $this->createChatSession($user);
        if (($session['success'] ?? false) !== true) {
            return [
                'success' => false,
                'error' => (string) ($session['error'] ?? 'เปิด S-Chat ไม่สำเร็จ'),
            ];
        }

        $base = rtrim((string) config('services.fshh_chat.url'), '/');

        return [
            'success' => true,
            'url' => $base.'/chat?sessionToken='.rawurlencode((string) $session['sessionToken']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function userPayload(User $user): array
    {
        $user->loadMissing(['departments', 'haTeams']);
        $departments = $user->departments
            ->map(fn ($dept) => [
                'id' => $dept->id,
                'name' => $dept->name,
                'code' => $dept->code,
            ])
            ->values()
            ->all();

        $haTeams = $user->haTeams
            ->map(fn ($team) => [
                'id' => $team->id,
                'abbreviation' => $team->abbreviation,
                'name' => $team->abbreviation ? "{$team->abbreviation} ({$team->name_th})" : $team->name_th,
                'name_th' => $team->name_th,
            ])
            ->values()
            ->all();

        $avatar = (string) ($user->avatar_url ?? '');
        if ($avatar !== '' && ! str_starts_with($avatar, 'http')) {
            $avatar = url(ltrim($avatar, '/'));
        }
        if ($avatar === '' || ! str_starts_with($avatar, 'http')) {
            $avatar = (string) ($user->line_picture_url ?? '');
        }
        if ($avatar === '') {
            $name = urlencode($user->chat_name ?: $user->display_name ?: 'User');
            $avatar = "https://ui-avatars.com/api/?name={$name}&background=0D8ABC&color=fff&size=200";
        }

        return [
            'lineUserId' => trim((string) $user->line_id),
            'laravelUserId' => $user->id,
            'displayName' => $user->chat_name,
            'email' => (string) ($user->email ?? ''),
            'avatar' => $avatar,
            'departments' => $departments,
            'haTeams' => $haTeams,
        ];
    }

    /**
     * ดึงจำนวนข้อความ/แจ้งเตือนที่ยังไม่ได้อ่านจาก S-Chat (ทั้งแชทส่วนตัวและกลุ่ม)
     *
     * @return array{unread_count: int, group_unread_count: int, dm_unread_count: int, supported: bool}
     */
    public function getUnreadCount(User $user): array
    {
        $default = [
            'unread_count' => 0,
            'group_unread_count' => 0,
            'dm_unread_count' => 0,
            'supported' => false,
        ];

        if (! $this->client->isConfigured()) {
            return $default;
        }

        return Cache::remember("fshh_chat_unread:{$user->id}", 10, function () use ($user, $default) {
            $result = $this->client->call('getUnreadCount', [
                'lineUserId' => trim((string) $user->line_id),
                'laravelUserId' => $user->id,
            ], 5);

            if (($result['success'] ?? false) !== true) {
                return $default;
            }

            $groupUnread = (int) ($result['groupUnreadCount'] ?? $result['group_unread_count'] ?? 0);
            $dmUnread = (int) ($result['dmUnreadCount'] ?? $result['dm_unread_count'] ?? 0);
            $totalUnread = (int) ($result['unreadCount'] ?? $result['unread_count'] ?? ($groupUnread + $dmUnread));

            return [
                'unread_count' => max(0, $totalUnread),
                'group_unread_count' => max(0, $groupUnread),
                'dm_unread_count' => max(0, $dmUnread),
                'supported' => true,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function notifyUser(User $user, array $data): array
    {
        if (! $this->client->isConfigured()) {
            return ['success' => false, 'error' => 'ยังไม่ได้ตั้งค่า S-Chat'];
        }

        $lineId = trim((string) $user->line_id);
        $this->syncUser($user);

        $title = trim((string) ($data['title'] ?? 'แจ้งเตือนจากระบบ'));
        $message = trim((string) ($data['message'] ?? ''));
        $actionUrl = trim((string) ($data['action_url'] ?? $data['url'] ?? ''));

        $payload = [
            'lineUserId' => $lineId,
            'laravelUserId' => $user->id,
            'title' => $title,
            'message' => $message,
        ];

        if ($actionUrl !== '') {
            $payload['actionUrl'] = $actionUrl;
        }

        $fields = $this->normalizeChatFields($data['fields'] ?? []);
        $color = $this->sanitizeColor((string) ($data['color'] ?? ''));
        $priority = trim((string) ($data['priority'] ?? ''));
        if ($fields !== [] || $color !== '' || $priority !== '') {
            $payload['messageType'] = 'card';
            $payload['fields'] = $fields;
            $payload['color'] = $color;
            $payload['priority'] = $priority;
        }

        $result = $this->client->call('notifyUser', $payload);

        if (($result['success'] ?? false) !== true) {
            Log::info('S-Chat notify skipped', [
                'user_id' => $user->id,
                'error' => $result['error'] ?? 'unknown',
            ]);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function notifyDepartment(?Department $department, array $data): void
    {
        if (! $department || ! $this->client->isConfigured()) {
            return;
        }

        $title = trim((string) ($data['title'] ?? 'แจ้งเตือนจากระบบ'));
        $message = trim((string) ($data['message'] ?? ''));
        $text = trim($title.($message !== '' ? "\n\n".$message : ''));
        if ($text === '') {
            return;
        }

        $fields = $this->normalizeChatFields($data['fields'] ?? []);
        $color = $this->sanitizeColor((string) ($data['color'] ?? ''));
        $priority = trim((string) ($data['priority'] ?? ''));
        $payload = [
            'departmentId' => $department->id,
            'departmentName' => $department->name,
            'title' => $title,
            'message' => $text,
        ];
        if ($fields !== [] || $color !== '' || $priority !== '') {
            $payload['messageType'] = 'card';
            $payload['fields'] = $fields;
            $payload['color'] = $color;
            $payload['priority'] = $priority;
        }

        $result = $this->client->call('notifyDepartment', $payload);

        if (($result['success'] ?? false) !== true) {
            Log::info('S-Chat department notify skipped', [
                'department_id' => $department->id,
                'error' => $result['error'] ?? 'unknown',
            ]);
        }
    }

    public function itDepartment(): ?Department
    {
        return $this->findDepartmentByAliases(['ศูนย์สารสนเทศ', 'สารสนเทศ']);
    }

    public function logisticsDepartment(): ?Department
    {
        return $this->findDepartmentByAliases([
            'แผนกส่งกำลังและบริการ+ยานยนต์',
            'แผนกส่งกำลังและบริการ',
            'แผนกส่งกำลังบำรุง',
        ]);
    }

    public function adminDepartment(): ?Department
    {
        return $this->findDepartmentByAliases([
            'ฝ่ายธุรการ',
            'แผนกธุรการและกำลังพล',
            'แผนกธุรการ',
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function notifyCard(?Department $department, string $title, array $fields, string $color = '#64748B', string $priority = ''): void
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $lines[] = $label.': '.$value;
        }

        $this->notifyDepartment($department, [
            'title' => $title,
            'message' => implode("\n", $lines),
            'fields' => $fields,
            'color' => $color,
            'priority' => $priority,
        ]);
    }

    /**
     * ส่งข้อความ/การแจ้งเตือนเข้ากลุ่มทีม HA ใน S-Chat
     *
     * @param  array<string, mixed>  $data
     */
    public function notifyHaTeam(?TeamHa $team, array $data): void
    {
        if (! $team || ! $this->client->isConfigured()) {
            return;
        }

        $teamDisplayName = $team->abbreviation ? "{$team->abbreviation} ({$team->name_th})" : $team->name_th;
        $title = trim((string) ($data['title'] ?? 'แจ้งเตือนทีม HA'));
        $message = trim((string) ($data['message'] ?? ''));
        $text = trim($title.($message !== '' ? "\n\n".$message : ''));
        if ($text === '') {
            return;
        }

        $fields = $this->normalizeChatFields($data['fields'] ?? []);
        $color = $this->sanitizeColor((string) ($data['color'] ?? ''));
        $priority = trim((string) ($data['priority'] ?? ''));
        $payload = [
            'teamId' => $team->id,
            'teamName' => $teamDisplayName,
            'title' => $title,
            'message' => $text,
        ];
        if ($fields !== [] || $color !== '' || $priority !== '') {
            $payload['messageType'] = 'card';
            $payload['fields'] = $fields;
            $payload['color'] = $color ?: '#2563EB';
            $payload['priority'] = $priority;
        }

        $result = $this->client->call('notifyHaTeam', $payload);

        if (($result['success'] ?? false) !== true) {
            Log::info('S-Chat HA team notify skipped', [
                'team_id' => $team->id,
                'error' => $result['error'] ?? 'unknown',
            ]);
        }
    }

    /**
     * ส่งการแจ้งเตือนแบบการ์ดเข้ากลุ่มทีม HA ใน S-Chat
     *
     * @param  array<string, mixed>  $fields
     */
    public function notifyCardToHaTeam(?TeamHa $team, string $title, array $fields, string $color = '#2563EB', string $priority = ''): void
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            $lines[] = $label.': '.$value;
        }

        $this->notifyHaTeam($team, [
            'title' => $title,
            'message' => implode("\n", $lines),
            'fields' => $fields,
            'color' => $color,
            'priority' => $priority,
        ]);
    }
    /**
     * @param  list<string>  $aliases
     */
    public function findDepartmentByAliases(array $aliases): ?Department
    {
        foreach ($aliases as $alias) {
            $exact = Department::query()->where('name', $alias)->first();
            if ($exact) {
                return $exact;
            }
        }

        foreach ($aliases as $alias) {
            $like = Department::query()->where('name', 'like', '%'.$alias.'%')->first();
            if ($like) {
                return $like;
            }
        }

        return null;
    }

    /**
     * @param  mixed  $fields
     * @return list<array{label: string, value: string}>
     */
    private function normalizeChatFields(mixed $fields): array
    {
        if (! is_array($fields)) {
            return [];
        }

        $out = [];
        foreach ($fields as $key => $item) {
            if (is_array($item) && (isset($item['label']) || isset($item['value']))) {
                $label = trim((string) ($item['label'] ?? ''));
                $value = trim((string) ($item['value'] ?? ''));
            } else {
                $label = trim((string) $key);
                $value = trim((string) $item);
            }
            if ($label === '' || $value === '') {
                continue;
            }
            $out[] = ['label' => $label, 'value' => $value];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function syncAiContext(): array
    {
        if (! $this->client->isConfigured()) {
            return ['success' => false, 'error' => 'ยังไม่ได้ตั้งค่า S-Chat'];
        }

        $payload = app(FshhChatAiContextService::class)->build();

        return $this->client->call('syncAiContext', ['payload' => $payload], 25);
    }

    private function sanitizeColor(string $color): string
    {
        $color = strtoupper(trim($color));

        return preg_match('/^#[0-9A-F]{6}$/', $color) ? $color : '';
    }
}
