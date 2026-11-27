<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DetectSuspiciousRequests
{
    public function __construct(
        protected readonly SecurityMonitor $monitor,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        $userId = $request->user()?->id;

        $haystack = $this->buildNormalizedHaystack($request);

        $patterns = [
            'union select' => 'SQL injection pattern',
            'union all select' => 'SQL injection pattern',
            'information_schema' => 'SQL injection pattern',
            'sleep(' => 'SQL injection pattern',
            'pg_sleep(' => 'SQL injection pattern',
            'waitfor delay' => 'SQL injection pattern',
            'benchmark(' => 'SQL injection pattern',
            '../' => 'path traversal',
            '..\\' => 'path traversal',
            '<script' => 'XSS probe',
            'onerror=' => 'XSS probe',
            '${jndi:' => 'obfuscated JNDI probe',
            'php://input' => 'obfuscated PHP wrapper probe',
            'php://filter' => 'obfuscated PHP wrapper probe',
            'base64_decode(' => 'obfuscated payload probe',
            'wp-admin' => 'scanner probe',
            'phpmyadmin' => 'scanner probe',
            '/.env' => 'secrets probe',
            '/.git/config' => 'secrets probe',
            'actuator' => 'scanner probe',
        ];

        foreach ($patterns as $needle => $reason) {
            if (str_contains($haystack, $needle)) {
                $this->monitor->recordSuspiciousRequest(
                    $ip,
                    $request->path(),
                    $reason,
                    $userId,
                );
                break;
            }
        }

        /** @var Response $response */
        $response = $next($request);
        $status = $response->getStatusCode();

        if ($status === 403 && $request->user()) {
            $this->monitor->recordForbidden($ip, $request->path(), $request->user()->id);
            $this->monitor->recordBehavioralSignal($ip, 'forbidden_burst', [
                'path' => $request->path(),
                'reason' => 'เข้าถึงพื้นที่ไม่มีสิทธิ์ (403)',
            ], $request->user()->id);
        } elseif (in_array($status, [404, 422], true)) {
            $this->monitor->trackResponseAnomaly($ip, $status, $request->path(), $userId);
        }

        if ($this->looksLikeExport($request) && $response->isSuccessful()) {
            $this->monitor->recordExport($ip, $request->path(), $userId);
        }

        return $response;
    }

    /**
     * Multi-decode URI, query string, User-Agent, and bounded body to catch polymorphic/AI payloads.
     */
    private function buildNormalizedHaystack(Request $request): string
    {
        $rawQuery = (string) $request->getQueryString();
        $decodedOnce = rawurldecode($rawQuery);
        $decodedTwice = rawurldecode($decodedOnce);

        $bodySample = '';
        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            $rawContent = (string) $request->getContent();
            if ($rawContent !== '') {
                $bodySample = mb_substr($rawContent, 0, 4096);
            }
        }

        $combined = implode(' ', [
            $request->getRequestUri(),
            $request->header('User-Agent', ''),
            $decodedOnce,
            $decodedTwice,
            $bodySample,
        ]);

        // Collapse inline SQL comments / excessive whitespace used in evasion
        $normalized = preg_replace('/\/\*.*?\*\//s', ' ', strtolower($combined)) ?? strtolower($combined);

        return preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
    }

    private function looksLikeExport(Request $request): bool
    {
        $path = strtolower($request->path());
        $name = strtolower((string) optional($request->route())->getName());

        return str_contains($path, 'export')
            || str_contains($path, 'download')
            || str_contains($name, 'export')
            || str_contains($name, 'download')
            || $request->query('export') !== null
            || $request->query('format') === 'xlsx'
            || $request->query('format') === 'csv';
    }
}
