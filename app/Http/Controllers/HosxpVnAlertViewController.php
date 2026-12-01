<?php

namespace App\Http\Controllers;

use App\Models\HosxpVnAlertTicket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HosxpVnAlertViewController extends Controller
{
    /**
     * หน้าจอแสดงผลเชิงลึกเมื่อกด Deep link มาจาก HOSxP
     */
    public function view(Request $request, string $token): Response|\Illuminate\Http\RedirectResponse
    {
        $ticket = HosxpVnAlertTicket::where('token', $token)->first();

        if (! $ticket) {
            return Inertia::render('settings/vn-script/AlertDetail', [
                'error' => 'not_found',
                'message' => 'ไม่พบข้อมูลตั๋วแจ้งเตือน หรือลิงก์ไม่ถูกต้อง',
            ]);
        }

        if ($ticket->isExpired()) {
            try {
                $eval = app(\App\Services\Hosxp\HosxpVnScriptService::class)->evaluateVn(
                    $ticket->vn,
                    session('hosxp_guest_user') ?? auth()->user()?->name ?? $ticket->staff_name ?? 'เจ้าหน้าที่'
                );
                if (!empty($eval['token'])) {
                    return redirect()->route('settings.vn-script.view', ['token' => $eval['token']]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Failed to auto-renew expired ticket {$token}: " . $e->getMessage());
            }

            return Inertia::render('settings/vn-script/AlertDetail', [
                'error' => 'expired',
                'message' => 'ตั๋วแจ้งเตือนนี้หมดอายุแล้ว และไม่สามารถประเมินผลอัตโนมัติได้',
                'ticket' => [
                    'vn' => $ticket->vn,
                    'created_at' => $ticket->created_at->format('d/m/Y H:i:s'),
                ],
            ]);
        }

        // บันทึกเวลาเปิดอ่านครั้งแรก
        if ($ticket->opened_at === null) {
            $ticket->opened_at = now();
            $ticket->save();
        }

        $isGuest = (bool) session('hosxp_guest_user');
        $guestUser = session('hosxp_guest_user');

        return Inertia::render('settings/vn-script/AlertDetail', [
            'ticket' => $ticket,
            'isGuest' => $isGuest,
            'guestUser' => $guestUser,
        ]);
    }

    /**
     * บันทึกการรับทราบ/จัดการแจ้งเตือน (Acknowledge)
     */
    public function acknowledge(Request $request, string $token): JsonResponse
    {
        $ticket = HosxpVnAlertTicket::where('token', $token)->firstOrFail();

        $userName = auth()->user()?->name ?? $request->input('acknowledged_by', 'เจ้าหน้าที่หน้างาน');

        $ticket->acknowledged_at = now();
        $ticket->acknowledged_by = $userName;
        $ticket->save();

        return response()->json([
            'ok' => true,
            'acknowledged_at' => $ticket->acknowledged_at->format('d/m/Y H:i:s'),
            'acknowledged_by' => $ticket->acknowledged_by,
        ]);
    }
}
