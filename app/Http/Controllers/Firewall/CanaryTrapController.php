<?php

namespace App\Http\Controllers\Firewall;

use App\Http\Controllers\Controller;
use App\Services\Security\SecurityMonitor;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deception / Canary Trap endpoints to detect automated scanners & AI pentesting agents with zero false positives.
 */
class CanaryTrapController extends Controller
{
    public function trap(Request $request, SecurityMonitor $monitor): Response
    {
        $monitor->recordBehavioralSignal(
            (string) $request->ip(),
            'canary_hit',
            [
                'path' => '/'.ltrim($request->path(), '/'),
                'method' => $request->method(),
                'reason' => 'เรียก Honeypot/Canary path ('.'/'.ltrim($request->path(), '/').') ที่ไม่มีในระบบจริง',
            ],
            $request->user()?->id,
        );

        abort(404);
    }
}
