<?php

namespace App\Services\Ipd;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class IpdHandwritingOcrService
{
    private const GEMINI_MODEL = 'gemini-2.5-flash';

    /**
     * Single-image wrapper delegating cleanly to parallel batch implementation.
     *
     * @return array{
     *   success: bool,
     *   text: string,
     *   lines: list<string>,
     *   engine: string,
     *   openthai_raw: string|null,
     *   error: string|null
     * }
     */
    public function recognizeInkPng(
        string $pngBinary,
        string $mode = 'hybrid',
        int $expectedLines = 1,
        ?string $fieldHint = null
    ): array {
        $batch = $this->recognizeInkBatch([
            [
                'id' => 'single',
                'png_binary' => $pngBinary,
                'expected_lines' => $expectedLines,
                'field_hint' => $fieldHint,
            ],
        ], $mode);

        return $batch[0] ?? [
            'success' => false,
            'text' => '',
            'lines' => [],
            'engine' => 'unavailable',
            'openthai_raw' => null,
            'error' => 'ไม่สามารถแปลงลายมือได้',
        ];
    }

    /**
     * Parallel Batch Handwriting OCR using Http::pool() across all regions on a sheet.
     *
     * @param  list<array{id: string, png_binary: string, expected_lines?: int, field_hint?: string|null}>  $items
     * @return list<array{
     *   id: string,
     *   success: bool,
     *   text: string,
     *   lines: list<string>,
     *   engine: string,
     *   openthai_raw: string|null,
     *   error: string|null
     * }>
     */
    public function recognizeInkBatch(array $items, string $mode = 'hybrid'): array
    {
        if (count($items) === 0) {
            return [];
        }

        $mode = in_array($mode, ['hybrid', 'openthai_only', 'gemini_only'], true) ? $mode : 'hybrid';
        $openthaiConfig = config('services.openthai_ocr', []);
        $openthaiEnabled = ! empty($openthaiConfig['enabled']);
        $ocrUrl = rtrim((string) ($openthaiConfig['url'] ?? 'http://192.168.1.191:8001'), '/');
        $apiKey = (string) config('services.gemini.api_key', '');

        // Step 1: Parallel OpenThai 2.1 LAN OCR (tight connectTimeout=1.5s, timeout=4s)
        $openthaiRawByIdx = array_fill(0, count($items), null);
        if ($mode !== 'gemini_only' && $openthaiEnabled) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($items, $ocrUrl) {
                    foreach ($items as $idx => $item) {
                        $pool->as((string) $idx)
                            ->connectTimeout(1.5)
                            ->timeout(4)
                            ->attach('file', $item['png_binary'], "crop_{$idx}.png")
                            ->post("{$ocrUrl}/api/v1/ocr-text");
                    }
                });

                foreach ($items as $idx => $_) {
                    $resp = $responses[(string) $idx] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $json = $resp->json();
                        if (! empty($json['success']) && isset($json['text'])) {
                            $cleaned = trim((string) str_replace("\f", '', (string) $json['text']));
                            $openthaiRawByIdx[$idx] = $cleaned !== '' ? $cleaned : null;
                        }
                    } elseif ($resp instanceof \Throwable) {
                        Log::info("IPD OpenThai pool error [{$idx}]: {$resp->getMessage()}");
                    }
                }
            } catch (\Throwable $e) {
                Log::info("IPD OpenThai batch pool skipped: {$e->getMessage()}");
            }
        }

        if ($mode === 'openthai_only') {
            $results = [];
            foreach ($items as $idx => $item) {
                $raw = $openthaiRawByIdx[$idx];
                if ($raw !== null && $raw !== '') {
                    $lines = $this->splitLines($raw);
                    $results[] = [
                        'id' => $item['id'],
                        'success' => true,
                        'text' => implode("\n", $lines),
                        'lines' => $lines,
                        'engine' => 'OpenThai 2.1 Local OCR',
                        'openthai_raw' => $raw,
                        'error' => null,
                    ];
                } else {
                    $results[] = [
                        'id' => $item['id'],
                        'success' => false,
                        'text' => '',
                        'lines' => [],
                        'engine' => 'OpenThai 2.1 Local OCR',
                        'openthai_raw' => $raw,
                        'error' => 'OpenThai OCR ไม่พบข้อความในลายเส้น (ลองใช้โหมด Hybrid หรือเขียนให้ชัดขึ้น)',
                    ];
                }
            }

            return $results;
        }

        // Step 2: Parallel Gemini 2.5 Flash Vision with thinkingBudget = 0 (~1.8s total for all regions!)
        $geminiByIdx = array_fill(0, count($items), null);
        if ($apiKey !== '') {
            $endpoint = sprintf(
                'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
                self::GEMINI_MODEL,
                $apiKey
            );

            try {
                $geminiResponses = Http::pool(function (Pool $pool) use ($items, $openthaiRawByIdx, $endpoint) {
                    foreach ($items as $idx => $item) {
                        $expectedLines = max(1, min(30, (int) ($item['expected_lines'] ?? 1)));
                        $payload = $this->buildGeminiPayload(
                            $item['png_binary'],
                            $expectedLines,
                            $item['field_hint'] ?? null,
                            $openthaiRawByIdx[$idx]
                        );
                        $pool->as((string) $idx)
                            ->connectTimeout(3)
                            ->timeout(12)
                            ->post($endpoint, $payload);
                    }
                });

                foreach ($items as $idx => $_) {
                    $resp = $geminiResponses[(string) $idx] ?? null;
                    if ($resp instanceof Response && $resp->successful()) {
                        $parsed = $this->parseGeminiResponse($resp);
                        if ($parsed !== null) {
                            $geminiByIdx[$idx] = $parsed;
                        }
                    } elseif ($resp instanceof Response) {
                        Log::warning("Gemini Handwriting OCR [{$idx}] status {$resp->status()}");
                    } elseif ($resp instanceof \Throwable) {
                        Log::warning("Gemini Handwriting OCR [{$idx}] error: {$resp->getMessage()}");
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini Handwriting batch pool error: {$e->getMessage()}");
            }
        }

        // Merge results cleanly with automatic OpenThai fallback
        $results = [];
        foreach ($items as $idx => $item) {
            $openThaiRaw = $openthaiRawByIdx[$idx];
            $gemini = $geminiByIdx[$idx];

            if ($gemini !== null) {
                $engine = ($openThaiRaw !== null && $openThaiRaw !== '')
                    ? 'OpenThai 2.1 + Gemini 2.5 Flash'
                    : self::GEMINI_MODEL;

                $results[] = [
                    'id' => $item['id'],
                    'success' => true,
                    'text' => $gemini['text'],
                    'lines' => $gemini['lines'],
                    'engine' => $engine,
                    'openthai_raw' => $openThaiRaw,
                    'error' => null,
                ];
                continue;
            }

            if ($openThaiRaw !== null && $openThaiRaw !== '') {
                $lines = $this->splitLines($openThaiRaw);
                $results[] = [
                    'id' => $item['id'],
                    'success' => true,
                    'text' => implode("\n", $lines),
                    'lines' => $lines,
                    'engine' => 'OpenThai 2.1 Local OCR (Fallback)',
                    'openthai_raw' => $openThaiRaw,
                    'error' => null,
                ];
                continue;
            }

            $results[] = [
                'id' => $item['id'],
                'success' => false,
                'text' => '',
                'lines' => [],
                'engine' => 'unavailable',
                'openthai_raw' => $openThaiRaw,
                'error' => 'ไม่สามารถแปลงลายมือได้ กรุณาตรวจสอบการเชื่อมต่อ OpenThai OCR หรือ GEMINI_API_KEY',
            ];
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildGeminiPayload(
        string $pngBinary,
        int $expectedLines,
        ?string $fieldHint,
        ?string $openthaiRaw
    ): array {
        $hintLine = $fieldHint ? "หัวข้อเวชระเบียน: {$fieldHint}\n" : '';
        $openThaiHint = ($openthaiRaw !== null && trim($openthaiRaw) !== '')
            ? "OpenThai hint: {$openthaiRaw}\n"
            : '';

        $prompt = "อ่านลายมือแพทย์ไทย/อังกฤษและตัวย่อทางการแพทย์จากภาพ แยกตามบรรทัดจริง (~{$expectedLines} บรรทัด) ห้ามแต่งเติมข้อความ\n"
            .$hintLine
            .$openThaiHint
            .'ตอบ JSON เท่านั้น: {"lines":["บรรทัด 1","บรรทัด 2"]}';

        return [
            'contents' => [[
                'parts' => [
                    ['text' => $prompt],
                    [
                        'inline_data' => [
                            'mime_type' => 'image/png',
                            'data' => base64_encode($pngBinary),
                        ],
                    ],
                ],
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature' => 0.1,
                'maxOutputTokens' => 512,
                'thinkingConfig' => [
                    'thinkingBudget' => 0,
                ],
            ],
        ];
    }

    /**
     * @return array{text: string, lines: list<string>}|null
     */
    private function parseGeminiResponse(Response $response): ?array
    {
        $rawText = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
        if ($rawText === '') {
            return null;
        }

        $decoded = json_decode($rawText, true);
        if (! is_array($decoded)) {
            return null;
        }

        $lines = [];
        if (! empty($decoded['lines']) && is_array($decoded['lines'])) {
            foreach ($decoded['lines'] as $l) {
                $trimmed = trim((string) $l);
                if ($trimmed !== '') {
                    $lines[] = $trimmed;
                }
            }
        } elseif (! empty($decoded['text'])) {
            $lines = $this->splitLines((string) $decoded['text']);
        }

        if (count($lines) === 0) {
            return null;
        }

        return [
            'text' => implode("\n", $lines),
            'lines' => $lines,
        ];
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed !== '') {
                $out[] = $trimmed;
            }
        }

        return $out;
    }
}
