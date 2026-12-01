<?php

namespace App\Http\Controllers\AdminDocs;

use App\Http\Controllers\Controller;
use App\Services\AdminDocs\PdfToWordDocxService;
use App\Services\AdminDocs\ThaiPdfOcrService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfToWordController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('AdminDocs/PdfToWord', [
            'ocrStatus' => [
                'openthai_enabled' => ! empty(config('services.openthai_ocr.enabled')),
                'openthai_url' => (string) config('services.openthai_ocr.url', 'http://192.168.1.191:8001'),
                'gemini_configured' => ! empty(config('services.gemini.api_key')),
            ],
        ]);
    }

    public function ocr(Request $request, ThaiPdfOcrService $ocrService): JsonResponse
    {
        $validated = $request->validate([
            'file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:20480',
            'mode' => 'nullable|in:openthai_only,hybrid,gemini_only',
            'smart_pdf' => 'nullable|boolean',
        ]);

        $file = $request->file('file');
        $mode = (string) ($validated['mode'] ?? 'openthai_only');
        $smartPdf = array_key_exists('smart_pdf', $validated)
            ? filter_var($validated['smart_pdf'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $result = $ocrService->extract(
            $file->path(),
            $file->getClientOriginalName(),
            (string) $file->getMimeType(),
            $mode,
            $smartPdf
        );

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'ไม่สามารถถอดข้อความจากไฟล์ได้',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'text' => $result['text'],
            'engine' => $result['engine'],
            'is_local_ocr' => $result['is_local_ocr'],
            'pages_estimated' => $result['pages_estimated'],
            'text_layer_pages' => $result['text_layer_pages'],
            'ocr_pages' => $result['ocr_pages'],
        ]);
    }

    public function export(Request $request, PdfToWordDocxService $docxService): BinaryFileResponse
    {
        $validated = $request->validate([
            'content' => 'required|string',
            'filename' => 'nullable|string|max:180',
            'font_family' => 'nullable|in:TH Sarabun New,TH SarabunPSK',
            'font_size' => 'nullable|integer|in:14,16,18',
            'margin_preset' => 'nullable|in:official,normal',
            'include_page_numbers' => 'nullable|boolean',
            'preserve_page_breaks' => 'nullable|boolean',
        ]);

        return $docxService->download($validated['content'], [
            'filename' => $validated['filename'] ?? '',
            'font_family' => $validated['font_family'] ?? 'TH Sarabun New',
            'font_size' => $validated['font_size'] ?? 16,
            'margin_preset' => $validated['margin_preset'] ?? 'official',
            'include_page_numbers' => $validated['include_page_numbers'] ?? true,
            'preserve_page_breaks' => $validated['preserve_page_breaks'] ?? true,
        ]);
    }
}
