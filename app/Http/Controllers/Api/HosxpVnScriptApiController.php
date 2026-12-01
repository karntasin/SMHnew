<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Hosxp\HosxpVnScriptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HosxpVnScriptApiController extends Controller
{
    public function __construct(
        protected HosxpVnScriptService $vnScriptService
    ) {}

    /**
     * Endpoint รับ HTTP POST จาก HOSxP vn_script (Pascal Script)
     * Response ต้องกระชับ รวดเร็ว และ Low-latency (< 50ms)
     */
    public function check(Request $request): JsonResponse
    {
        $expectedToken = (string) config('services.hosxp_vn.api_token', '');
        $requireToken = (bool) config('services.hosxp_vn.require_token', false);
        $providedToken = (string) ($request->header('X-Vn-Token', '') ?: $request->bearerToken() ?: '');

        if ($expectedToken !== '') {
            if ($providedToken !== '' && ! hash_equals($expectedToken, $providedToken)) {
                return response()->json(['has_alert' => false, 'message' => 'Unauthorized'], 401);
            }
            if ($requireToken && $providedToken === '') {
                return response()->json(['has_alert' => false, 'message' => 'Missing X-Vn-Token'], 401);
            }
        }

        $vn = trim((string) ($request->json('vn') ?? $request->input('vn') ?? $request->query('vn', '')));
        $staff = (string) ($request->json('staff') ?? $request->input('staff') ?? $request->input('staff_name', ''));
        $computerName = (string) ($request->json('computer_name') ?? $request->input('computer_name') ?? $request->ip());

        if ($vn === '') {
            return response()->json([
                'has_alert' => false,
                'message' => 'Missing VN parameter',
            ], 400);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{1,32}$/', $vn)) {
            return response()->json([
                'has_alert' => false,
                'message' => 'Invalid VN format',
            ], 422);
        }

        $result = $this->vnScriptService->evaluateVn($vn, $staff, $computerName);

        // แปลง Title และ Message เป็น Hex (TIS-620) สำหรับ HOSxP Pascal Script ป้องกันภาษาไทยเพี้ยนเป็น ?????
        if (! empty($result['title'])) {
            $result['title_hex'] = bin2hex(iconv('UTF-8', 'TIS-620//IGNORE', (string) $result['title']));
        }
        if (! empty($result['message'])) {
            $result['message_hex'] = bin2hex(iconv('UTF-8', 'TIS-620//IGNORE', (string) $result['message']));
        }

        return response()->json($result, 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
