<?php

namespace App\Services\AdminDocs;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ThaiPdfOcrService
{
    private const GEMINI_CANDIDATE_MODELS = [
        'gemini-2.5-flash',
        'gemini-3-flash-preview',
    ];

    /**
     * Extract Thai text / Markdown from PDF or image using Smart PDF (pymupdf/pdfplumber) + OpenThai 2.1 OCR Markdown.
     *
     * @return array{
     *   success: bool,
     *   text: string,
     *   engine: string,
     *   is_local_ocr: bool,
     *   pages_estimated: int,
     *   text_layer_pages: int,
     *   ocr_pages: int,
     *   error: string|null
     * }
     */
    public function extract(
        string $filePath,
        string $originalName,
        string $mimeType,
        string $mode = 'openthai_only',
        bool $smartPdf = true
    ): array {
        $mode = in_array($mode, ['openthai_only', 'hybrid', 'gemini_only'], true)
            ? $mode
            : 'openthai_only';

        $openthaiConfig = config('services.openthai_ocr', []);
        $openthaiEnabled = ! empty($openthaiConfig['enabled']);
        $ocrUrl = rtrim((string) ($openthaiConfig['url'] ?? 'http://192.168.1.191:8001'), '/');
        $markdownEndpoint = '/' . ltrim((string) ($openthaiConfig['markdown_endpoint'] ?? '/api/v1/summarize'), '/');
        $timeout = max(20, (int) ($openthaiConfig['timeout'] ?? 60));
        $apiKey = (string) config('services.gemini.api_key', '');

        $tempDir = storage_path('app/temp/ocr_' . uniqid('', true));

        try {
            $prepared = $smartPdf ? $this->runPythonPrepare($filePath, $originalName, $tempDir) : null;

            // If Python preparation succeeded and ALL pages are digital text layers -> 100% exact!
            if ($prepared !== null && ! empty($prepared['pages'])) {
                $textLayerPages = (int) ($prepared['text_layer_pages'] ?? 0);
                $ocrPages = (int) ($prepared['ocr_pages'] ?? 0);

                if ($ocrPages === 0 && $textLayerPages > 0) {
                    $combined = $this->joinPageTexts(array_map(
                        fn (array $p) => (string) ($p['text'] ?? ''),
                        $prepared['pages']
                    ));

                    return [
                        'success' => true,
                        'text' => $combined,
                        'engine' => 'Digital PDF Text Layer (PyMuPDF + pdfplumber)',
                        'is_local_ocr' => true,
                        'pages_estimated' => $textLayerPages,
                        'text_layer_pages' => $textLayerPages,
                        'ocr_pages' => 0,
                        'error' => null,
                    ];
                }

                // Mixed or Scanned PDF/Image: run OCR per 300-DPI preprocessed PNG page
                return $this->processPreparedPages(
                    $prepared['pages'],
                    $textLayerPages,
                    $ocrPages,
                    $mode,
                    $openthaiEnabled,
                    $ocrUrl,
                    $markdownEndpoint,
                    $timeout,
                    $apiKey
                );
            }

            // Fallback when smartPdf is disabled or Python helper is unavailable
            return $this->processWholeFileFallback(
                $filePath,
                $originalName,
                $mimeType,
                $mode,
                $openthaiEnabled,
                $ocrUrl,
                $markdownEndpoint,
                $timeout,
                $apiKey
            );
        } finally {
            $this->cleanupDirectory($tempDir);
        }
    }

    /**
     * @param  list<array{page: int, type: string, text?: string, path?: string}>  $pages
     * @return array{
     *   success: bool,
     *   text: string,
     *   engine: string,
     *   is_local_ocr: bool,
     *   pages_estimated: int,
     *   text_layer_pages: int,
     *   ocr_pages: int,
     *   error: string|null
     * }
     */
    private function processPreparedPages(
        array $pages,
        int $textLayerPages,
        int $ocrPages,
        string $mode,
        bool $openthaiEnabled,
        string $ocrUrl,
        string $markdownEndpoint,
        int $timeout,
        string $apiKey
    ): array {
        $imagePages = array_values(array_filter($pages, fn (array $p) => ($p['type'] ?? '') === 'image' && ! empty($p['path'])));
        $ocrResultsByPage = [];
        $usedEngines = [];

        if ($mode !== 'gemini_only') {
            if (! $openthaiEnabled) {
                if ($mode === 'openthai_only') {
                    return $this->errorResult('OpenThai OCR ถูกปิดใช้งานในระบบ (.env OPENTHAI_OCR_ENABLED=false)');
                }
            } else {
                // Step A: Call OpenThai 2.1 OCR Markdown endpoint in parallel per 300-DPI PNG page
                $mdResponses = $this->poolUploadImages($imagePages, "{$ocrUrl}{$markdownEndpoint}", $timeout);
                $needPlainFallback = [];

                foreach ($imagePages as $idx => $imgPage) {
                    $pageNum = (int) $imgPage['page'];
                    $resp = $mdResponses[(string) $idx] ?? null;
                    $extracted = $this->extractMarkdownFromOpenThaiResponse($resp);

                    if ($extracted !== null) {
                        $ocrResultsByPage[$pageNum] = $extracted;
                        $usedEngines['OpenThai 2.1 OCR Markdown'] = true;
                    } else {
                        $needPlainFallback[] = $imgPage;
                    }
                }

                // Step B: Fallback to /api/v1/ocr-text only for pages where markdown_preview was empty
                if (count($needPlainFallback) > 0) {
                    $plainResponses = $this->poolUploadImages($needPlainFallback, "{$ocrUrl}/api/v1/ocr-text", $timeout);
                    foreach ($needPlainFallback as $idx => $imgPage) {
                        $pageNum = (int) $imgPage['page'];
                        $resp = $plainResponses[(string) $idx] ?? null;
                        if ($resp instanceof Response && $resp->successful()) {
                            $json = $resp->json();
                            $rawText = trim((string) ($json['text'] ?? ''));
                            if (! empty($json['success']) && $rawText !== '') {
                                $ocrResultsByPage[$pageNum] = $rawText;
                                $usedEngines['OpenThai 2.1 OCR Text'] = true;
                            }
                        }
                    }
                }
            }
        }

        // Step C: Gemini Vision for gemini_only or hybrid missing pages
        if ($mode !== 'openthai_only' && $apiKey !== '') {
            $missingPages = array_values(array_filter(
                $imagePages,
                fn (array $p) => empty($ocrResultsByPage[(int) $p['page']])
            ));

            foreach ($missingPages as $imgPage) {
                $pageNum = (int) $imgPage['page'];
                $binary = @file_get_contents((string) $imgPage['path']);
                if ($binary === false || $binary === '') {
                    continue;
                }
                $geminiRes = $this->callGeminiVision($apiKey, $binary, 'image/png');
                if ($geminiRes !== null) {
                    $ocrResultsByPage[$pageNum] = $geminiRes['text'];
                    $usedEngines[$geminiRes['model']] = true;
                }
            }
        }

        // Assemble final document in page order
        $finalChunks = [];
        $failedPages = [];

        foreach ($pages as $p) {
            $pageNum = (int) $p['page'];
            if (($p['type'] ?? '') === 'text') {
                $finalChunks[] = (string) ($p['text'] ?? '');
            } else {
                $ocrText = $ocrResultsByPage[$pageNum] ?? '';
                if ($ocrText !== '') {
                    $finalChunks[] = $this->normalizeThaiWithPython($ocrText);
                } else {
                    $failedPages[] = $pageNum;
                }
            }
        }

        $combined = $this->joinPageTexts($finalChunks);
        if ($combined === '') {
            return $this->errorResult(
                'ไม่สามารถถอดข้อความจากหน้าสแกนได้ กรุณาตรวจสอบการเชื่อมต่อเซิร์ฟเวอร์ OpenThai OCR (' . $ocrUrl . ')'
            );
        }

        if ($textLayerPages > 0) {
            $usedEngines = array_merge(['Digital PDF Text' => true], $usedEngines);
        }

        $engineLabel = implode(' + ', array_keys($usedEngines));
        if (count($failedPages) > 0) {
            $engineLabel .= ' (ข้ามหน้า ' . implode(',', $failedPages) . ')';
        }

        return [
            'success' => true,
            'text' => $combined,
            'engine' => $engineLabel !== '' ? $engineLabel : 'OpenThai 2.1 OCR Markdown',
            'is_local_ocr' => ! isset($usedEngines['gemini-2.5-flash']) && ! isset($usedEngines['gemini-3-flash-preview']),
            'pages_estimated' => count($pages),
            'text_layer_pages' => $textLayerPages,
            'ocr_pages' => $ocrPages,
            'error' => null,
        ];
    }

    /**
     * @return array{
     *   success: bool,
     *   text: string,
     *   engine: string,
     *   is_local_ocr: bool,
     *   pages_estimated: int,
     *   text_layer_pages: int,
     *   ocr_pages: int,
     *   error: string|null
     * }
     */
    private function processWholeFileFallback(
        string $filePath,
        string $originalName,
        string $mimeType,
        string $mode,
        bool $openthaiEnabled,
        string $ocrUrl,
        string $markdownEndpoint,
        int $timeout,
        string $apiKey
    ): array {
        $fileBinary = @file_get_contents($filePath);
        if ($fileBinary === false || $fileBinary === '') {
            return $this->errorResult('ไม่สามารถอ่านไฟล์ที่อัปโหลดได้');
        }

        $openThaiText = null;
        $openThaiError = null;

        if ($mode !== 'gemini_only') {
            if (! $openthaiEnabled) {
                $openThaiError = 'OpenThai OCR ถูกปิดใช้งานในระบบ (.env OPENTHAI_OCR_ENABLED=false)';
            } else {
                try {
                    $resp = Http::connectTimeout(3)
                        ->timeout($timeout)
                        ->attach('file', $fileBinary, $originalName)
                        ->post("{$ocrUrl}{$markdownEndpoint}");
                    $openThaiText = $this->extractMarkdownFromOpenThaiResponse($resp);

                    if ($openThaiText === null) {
                        $plainResp = Http::connectTimeout(3)
                            ->timeout($timeout)
                            ->attach('file', $fileBinary, $originalName)
                            ->post("{$ocrUrl}/api/v1/ocr-text");
                        if ($plainResp->successful()) {
                            $json = $plainResp->json();
                            if (! empty($json['success']) && ! empty($json['text'])) {
                                $openThaiText = (string) $json['text'];
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    $openThaiError = 'ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ OpenThai OCR ได้ (' . $ocrUrl . ')';
                    Log::warning("OpenThai fallback error: {$e->getMessage()}");
                }
            }
        }

        if ($openThaiText !== null && trim($openThaiText) !== '') {
            $normalized = $this->normalizeThaiWithPython($openThaiText);

            return [
                'success' => true,
                'text' => $normalized,
                'engine' => 'OpenThai 2.1 OCR Markdown',
                'is_local_ocr' => true,
                'pages_estimated' => $this->estimatePages($normalized),
                'text_layer_pages' => 0,
                'ocr_pages' => $this->estimatePages($normalized),
                'error' => null,
            ];
        }

        if ($mode === 'openthai_only') {
            return $this->errorResult($openThaiError ?? 'OpenThai Local OCR ไม่พบข้อความในเอกสาร');
        }

        if ($apiKey === '') {
            return $this->errorResult($openThaiError ?? 'ยังไม่ได้ตั้งค่า GEMINI_API_KEY และ OpenThai OCR ไม่พร้อมใช้งาน');
        }

        $gemini = $this->callGeminiVision($apiKey, $fileBinary, $mimeType);
        if ($gemini !== null) {
            $normalized = $this->normalizeThaiWithPython($gemini['text']);

            return [
                'success' => true,
                'text' => $normalized,
                'engine' => $gemini['model'],
                'is_local_ocr' => false,
                'pages_estimated' => $this->estimatePages($normalized),
                'text_layer_pages' => 0,
                'ocr_pages' => $this->estimatePages($normalized),
                'error' => null,
            ];
        }

        return $this->errorResult($openThaiError ?? 'ระบบ OCR ไม่สามารถประมวลผลไฟล์นี้ได้');
    }

    /**
     * @param  list<array{page: int, path?: string}>  $imagePages
     * @return array<string, mixed>
     */
    private function poolUploadImages(array $imagePages, string $endpointUrl, int $timeout): array
    {
        if (count($imagePages) === 0) {
            return [];
        }

        try {
            return Http::pool(function (Pool $pool) use ($imagePages, $endpointUrl, $timeout) {
                foreach ($imagePages as $idx => $imgPage) {
                    $path = (string) ($imgPage['path'] ?? '');
                    $binary = $path !== '' ? @file_get_contents($path) : false;
                    if ($binary === false || $binary === '') {
                        continue;
                    }
                    $pool->as((string) $idx)
                        ->connectTimeout(3)
                        ->timeout($timeout)
                        ->attach('file', $binary, "page_{$imgPage['page']}.png")
                        ->post($endpointUrl);
                }
            });
        } catch (\Throwable $e) {
            Log::warning("OpenThai OCR pool error ({$endpointUrl}): {$e->getMessage()}");

            return [];
        }
    }

    private function extractMarkdownFromOpenThaiResponse(mixed $resp): ?string
    {
        if (! ($resp instanceof Response) || ! $resp->successful()) {
            return null;
        }

        $json = $resp->json();
        if (! is_array($json) || empty($json['success'])) {
            return null;
        }

        foreach (['markdown_preview', 'markdown', 'ocr_markdown', 'text'] as $key) {
            if (! empty($json[$key]) && is_string($json[$key])) {
                $cleaned = trim((string) str_replace("\f", "\n\n---\n\n", $json[$key]));
                if ($cleaned !== '') {
                    return $cleaned;
                }
            }
        }

        return null;
    }

    /**
     * @return array{
     *   success: bool,
     *   total_pages: int,
     *   text_layer_pages: int,
     *   ocr_pages: int,
     *   pages: list<array{page: int, type: string, text?: string, path?: string}>
     * }|null
     */
    private function runPythonPrepare(string $filePath, string $originalName, string $tempDir): ?array
    {
        $python = $this->resolvePythonBinary();
        $script = base_path('scripts/pdf_ocr_prepare.py');
        if ($python === null || ! is_file($script)) {
            return null;
        }

        // Copy uploaded temp file with proper extension so fitz/PIL detects format reliably
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) ?: 'pdf';
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0755, true);
        }
        $inputCopy = $tempDir . DIRECTORY_SEPARATOR . 'source.' . $ext;
        if (! @copy($filePath, $inputCopy)) {
            return null;
        }

        $cmd = sprintf(
            '%s %s prepare %s %s',
            escapeshellarg($python),
            escapeshellarg($script),
            escapeshellarg($inputCopy),
            escapeshellarg($tempDir)
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($cmd, $descriptors, $pipes, base_path());
        if (! is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        $stderr = stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            Log::warning('pdf_ocr_prepare.py failed', ['exit' => $exitCode, 'stderr' => mb_substr($stderr, 0, 500)]);

            return null;
        }

        $decoded = json_decode(trim($stdout), true);

        return is_array($decoded) && ! empty($decoded['success']) ? $decoded : null;
    }

    private function normalizeThaiWithPython(string $text): string
    {
        $text = trim(str_replace("\f", "\n\n---\n\n", $text));
        if ($text === '') {
            return '';
        }

        $python = $this->resolvePythonBinary();
        $script = base_path('scripts/pdf_ocr_prepare.py');
        if ($python === null || ! is_file($script)) {
            return $this->basicThaiNormalize($text);
        }

        $cmd = sprintf('%s %s normalize --layout', escapeshellarg($python), escapeshellarg($script));
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($cmd, $descriptors, $pipes, base_path());
        if (! is_resource($process)) {
            return $this->basicThaiNormalize($text);
        }

        fwrite($pipes[0], $text);
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode === 0 && trim($stdout) !== '') {
            return trim($stdout);
        }

        return $this->basicThaiNormalize($text);
    }

    private function basicThaiNormalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{200B}", "\u{FEFF}"], ["\n", "\n", '', ''], $text);
        $text = str_replace("\u{0E4D}\u{0E32}", "\u{0E33}", $text);

        return trim($text);
    }

    private function resolvePythonBinary(): ?string
    {
        $configured = trim((string) config('services.openthai_ocr.python_bin', ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $candidates = [
            'C:\\Users\\Karntasin\\AppData\\Local\\Programs\\Python\\Python313\\python.exe',
            'C:\\Python313\\python.exe',
            'C:\\Python312\\python.exe',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }

        return 'python';
    }

    /**
     * @return array{text: string, model: string}|null
     */
    private function callGeminiVision(string $apiKey, string $fileBinary, string $mimeType): ?array
    {
        $prompt = <<<'EOT'
คุณคือระบบ Thai OCR ที่มีความแม่นยำสูง หน้าที่ของคุณคือถอดข้อความทั้งหมดจากเอกสาร PDF หรือรูปภาพนี้ทุกหน้าทุกบรรทัด เพื่อนำไปแปลงเป็นไฟล์ Microsoft Word (.docx)

กติกาสำคัญ:
1. ถอดข้อความภาษาไทย ภาษาอังกฤษ ตัวเลขไทย/อารบิก วันที่ และเลขที่หนังสือให้ตรงตามต้นฉบับ 100% ห้ามสรุปและห้ามแต่งเติมข้อความที่ไม่มีในเอกสาร
2. จัดโครงสร้างด้วย Markdown อย่างเป็นระเบียบ:
   - หัวข้อหลักใช้ `# `, หัวข้อรองใช้ `## `
   - รายการแบบจุดใช้ `- `, รายการแบบตัวเลขใช้ `1. `
   - ตารางให้ใช้รูปแบบ Markdown Table (`| คอลัมน์ 1 | คอลัมน์ 2 |`)
   - หากมีหลายหน้า ให้คั่นระหว่างหน้าด้วยบรรทัด `---`
3. ตอบกลับเป็นข้อความ Markdown ล้วนเท่านั้น ไม่ต้องใส่ ```markdown ครอบ
EOT;

        $parts = [
            ['text' => $prompt],
            [
                'inline_data' => [
                    'mime_type' => $mimeType !== '' ? $mimeType : 'application/pdf',
                    'data' => base64_encode($fileBinary),
                ],
            ],
        ];

        foreach (self::GEMINI_CANDIDATE_MODELS as $model) {
            try {
                $response = Http::timeout(60)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                        [
                            'contents' => [
                                ['parts' => $parts],
                            ],
                            'generationConfig' => [
                                'temperature' => 0.1,
                            ],
                        ]
                    );

                if ($response->successful()) {
                    $text = trim((string) $response->json('candidates.0.content.parts.0.text', ''));
                    if ($text !== '') {
                        return [
                            'text' => $this->stripMarkdownFence($text),
                            'model' => $model,
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini OCR {$model} exception: {$e->getMessage()}");
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $chunks
     */
    private function joinPageTexts(array $chunks): string
    {
        $nonEmpty = array_values(array_filter(array_map('trim', $chunks), fn (string $c) => $c !== ''));

        return implode("\n\n---\n\n", $nonEmpty);
    }

    private function stripMarkdownFence(string $text): string
    {
        if (preg_match('/^```(?:markdown|md)?\s*\n(.*)\n```$/s', $text, $matches)) {
            return trim($matches[1]);
        }

        return $text;
    }

    private function estimatePages(string $text): int
    {
        $breaks = substr_count($text, "\n---\n");

        return max(1, $breaks + 1);
    }

    private function cleanupDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->cleanupDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * @return array{
     *   success: bool,
     *   text: string,
     *   engine: string,
     *   is_local_ocr: bool,
     *   pages_estimated: int,
     *   text_layer_pages: int,
     *   ocr_pages: int,
     *   error: string
     * }
     */
    private function errorResult(string $message): array
    {
        return [
            'success' => false,
            'text' => '',
            'engine' => 'unavailable',
            'is_local_ocr' => false,
            'pages_estimated' => 0,
            'text_layer_pages' => 0,
            'ocr_pages' => 0,
            'error' => $message,
        ];
    }
}
