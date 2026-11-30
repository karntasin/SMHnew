<?php

namespace App\Http\Controllers\Document;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentAction;
use App\Models\DocumentCircularRecipient;
use App\Models\User;
use App\Models\Department;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Notification;
use App\Notifications\DocumentNotification;
use App\Services\FshhChat\AdminHubChatNotifier;
use App\Services\ThaiPdfService;

class DocumentController extends Controller
{
    public function __construct()
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $query = Document::with(['creator', 'department', 'actions.sender', 'actions.receiverUser', 'actions.receiverDepartment'])
            ->latest();

        $this->scopeDocumentsForUser($query, $user);

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%")
                    ->orWhere('sender_name', 'like', "%{$search}%");
            });
        }

        $documents = $query->paginate(15)->withQueryString();

        $scopedCount = function (string $status = null) use ($user) {
            $q = Document::query();
            $this->scopeDocumentsForUser($q, $user);
            if ($status) {
                $q->where('status', $status);
            }

            return $q->count();
        };

        $statusCounts = [
            'all' => $scopedCount(),
            'registered' => $scopedCount('registered'),
            'pending_director' => $scopedCount('pending_director'),
            'approved' => $scopedCount('approved'),
            'in_progress' => $scopedCount('in_progress'),
            'completed' => $scopedCount('completed'),
            'archived' => $scopedCount('archived'),
        ];

        return Inertia::render('documents/Index', [
            'documents' => $documents,
            'filters' => [
                'status' => $request->query('status', 'all'),
                'search' => $request->query('search', ''),
            ],
            'statusCounts' => $statusCounts,
            'inboxCount' => $this->pendingInboxCount($user),
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'users' => User::orderBy('name')->get(['id', 'name', 'department_id']),
        ]);
    }

    public function inbox(Request $request)
    {
        $user = Auth::user();

        try {
            $query = DocumentAction::with([
                'document.creator',
                'document.department',
                'sender',
                'receiverDepartment',
            ])
                ->where('action_type', 'forward')
                ->whereNull('acknowledged_at')
                ->where('status', 'pending')
                ->where(function ($q) use ($user) {
                    $q->where('receiver_user_id', $user->id);

                    if ($user->department_id) {
                        $q->orWhere(function ($sub) use ($user) {
                            $sub->whereNull('receiver_user_id')
                                ->where('receiver_department_id', $user->department_id);
                        });
                    }
                })
                ->latest();

            if ($request->filled('search')) {
                $search = $request->search;
                $query->whereHas('document', function ($d) use ($search) {
                    $d->where('title', 'like', "%{$search}%")
                        ->orWhere('document_number', 'like', "%{$search}%");
                });
            }

            $transfers = $query->paginate(15)->withQueryString();
            $pending = $this->pendingInboxCount($user);
            $overdue = DocumentAction::where('action_type', 'forward')
                ->whereNull('acknowledged_at')
                ->where('status', 'pending')
                ->where('created_at', '<', now()->subHours(3))
                ->where(function ($q) use ($user) {
                    $q->where('receiver_user_id', $user->id);
                    if ($user->department_id) {
                        $q->orWhere(function ($sub) use ($user) {
                            $sub->whereNull('receiver_user_id')
                                ->where('receiver_department_id', $user->department_id);
                        });
                    }
                })
                ->count();
        } catch (\Throwable $e) {
            \Log::error('Document inbox failed: '.$e->getMessage());
            $transfers = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 15);
            $pending = 0;
            $overdue = 0;
        }

        return Inertia::render('documents/Inbox', [
            'transfers' => $transfers,
            'filters' => [
                'search' => $request->query('search', ''),
            ],
            'stats' => [
                'pending' => $pending,
                'overdue' => $overdue,
            ],
        ]);
    }

    public function outbox(Request $request)
    {
        $user = Auth::user();

        $query = DocumentAction::with([
            'document.creator',
            'document.department',
            'receiverDepartment',
            'receiverUser',
            'acknowledgedByUser',
        ])
            ->where('action_type', 'forward')
            ->where(function ($q) use ($user) {
                $q->where('sender_id', $user->id)
                    ->orWhereHas('document', function ($d) use ($user) {
                        $d->where('department_id', $user->department_id)
                            ->orWhere('user_id', $user->id);
                    });
            })
            ->latest();

        if ($request->filled('status')) {
            if ($request->status === 'pending') {
                $query->whereNull('acknowledged_at')->where('status', 'pending');
            } elseif ($request->status === 'received') {
                $query->whereNotNull('acknowledged_at');
            } elseif ($request->status === 'completed') {
                $query->whereIn('implementation_status', ['completed', 'not_relevant']);
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('document', function ($d) use ($search) {
                $d->where('title', 'like', "%{$search}%")
                    ->orWhere('document_number', 'like', "%{$search}%");
            });
        }

        $transfers = $query->paginate(15)->withQueryString();

        return Inertia::render('documents/Outbox', [
            'transfers' => $transfers,
            'filters' => [
                'status' => $request->query('status', 'all'),
                'search' => $request->query('search', ''),
            ],
            'stats' => [
                'total' => DocumentAction::where('action_type', 'forward')
                    ->where(function ($q) use ($user) {
                        $q->where('sender_id', $user->id)
                            ->orWhereHas('document', fn ($d) => $d->where('department_id', $user->department_id)->orWhere('user_id', $user->id));
                    })
                    ->count(),
                'pending' => DocumentAction::where('action_type', 'forward')
                    ->whereNull('acknowledged_at')
                    ->where('status', 'pending')
                    ->where(function ($q) use ($user) {
                        $q->where('sender_id', $user->id)
                            ->orWhereHas('document', fn ($d) => $d->where('department_id', $user->department_id)->orWhere('user_id', $user->id));
                    })
                    ->count(),
                'received' => DocumentAction::where('action_type', 'forward')
                    ->whereNotNull('acknowledged_at')
                    ->where(function ($q) use ($user) {
                        $q->where('sender_id', $user->id)
                            ->orWhereHas('document', fn ($d) => $d->where('department_id', $user->department_id)->orWhere('user_id', $user->id));
                    })
                    ->count(),
            ],
        ]);
    }

    public function archive(Document $document)
    {
        if (! in_array($document->status, ['completed', 'approved', 'rejected', 'distributed', 'registered'], true)) {
            return back()->with('error', 'เก็บเข้าคลังได้เมื่อหนังสือเสร็จสิ้น อนุมัติแล้ว ส่งกลับ หรือรับเข้าแล้วเท่านั้น');
        }

        $document->update([
            'status' => 'archived',
            'archived_at' => now(),
        ]);

        DocumentAction::create([
            'document_id' => $document->id,
            'sender_id' => Auth::id(),
            'action_type' => 'archive',
            'comment' => 'เก็บเข้าคลังหนังสือราชการ',
            'status' => 'completed',
        ]);

        return back()->with('success', 'เก็บหนังสือเข้าคลังเรียบร้อยแล้ว');
    }

    public function unarchive(Document $document)
    {
        if ($document->status !== 'archived') {
            return back()->with('error', 'หนังสือไม่ได้อยู่ในคลัง');
        }

        $hasForwards = $document->actions()->where('action_type', 'forward')->exists();
        $newStatus = $hasForwards ? 'completed' : ($document->director_signed_at ? 'approved' : 'registered');

        $document->update([
            'status' => $newStatus,
            'archived_at' => null,
        ]);

        DocumentAction::create([
            'document_id' => $document->id,
            'sender_id' => Auth::id(),
            'action_type' => 'unarchive',
            'comment' => 'นำหนังสือออกจากคลังกลับมาใช้งาน',
            'status' => 'completed',
        ]);

        return back()->with('success', 'นำหนังสือออกจากคลังเรียบร้อยแล้ว');
    }

    public function pendingReview(Request $request)
    {
        $documents = Document::with([
            'creator',
            'department',
            'actions' => fn ($q) => $q->where('action_type', 'submit_boss')->latest(),
            'actions.sender',
            'actions.receiverUser',
        ])
            ->where('status', 'pending_director')
            ->latest()
            ->paginate(15);

        return Inertia::render('documents/PendingReview', [
            'documents' => $documents,
        ]);
    }

    private function directorAccessFlags(User $user): array
    {
        $isDirector = $user->hasAnyRole(['boss', 'Boss'])
            || str_contains($user->position ?? '', 'ผู้อำนวยการ')
            || str_contains($user->position ?? '', 'ผอ.');
        $isAdmin = $user->hasAnyRole(['admin', 'Admin', 'superUser']);

        return [$isDirector, $isAdmin];
    }

    public function directorInbox(Request $request)
    {
        $user = Auth::user();
        [$isDirector, $isAdmin] = $this->directorAccessFlags($user);

        if (!$isDirector && !$isAdmin) {
            abort(403, 'เฉพาะตำแหน่งผู้อำนวยการและผู้ดูแลระบบเท่านั้นที่สามารถเข้าถึงกล่องงาน ผอ. ได้');
        }

        $pendingQuery = DocumentAction::where('action_type', 'submit_boss')
            ->where('status', 'pending');

        if (!$isAdmin) {
            $pendingQuery->where('receiver_user_id', $user->id);
        }

        $pendingActionIds = $pendingQuery->pluck('document_id');

        $documents = Document::with(['creator', 'department', 'actions' => function ($q) use ($user, $isAdmin) {
            $q->where('action_type', 'submit_boss')
                ->where('status', 'pending')
                ->when(!$isAdmin, fn ($query) => $query->where('receiver_user_id', $user->id))
                ->with('sender');
        }])
            ->whereIn('id', $pendingActionIds)
            ->latest()
            ->paginate(15);

        $stats = [
            'pending' => $pendingActionIds->count(),
            'approved_today' => DocumentAction::where('sender_id', $user->id)
                ->where('action_type', 'approve')
                ->whereDate('created_at', today())
                ->count(),
        ];

        return Inertia::render('documents/DirectorInbox', [
            'documents' => $documents,
            'stats' => $stats,
            'userSignatures' => [
                'signature_path' => $user->signature_path ?: 'users/signatures/director_signature.png',
                'stamp_path' => $user->stamp_path,
            ],
        ]);
    }

    public function directorShow(Document $document)
    {
        $user = Auth::user();
        [$isDirector, $isAdmin] = $this->directorAccessFlags($user);

        if (!$isDirector && !$isAdmin) {
            abort(403, 'เฉพาะตำแหน่งผู้อำนวยการและผู้ดูแลระบบเท่านั้นที่สามารถเข้าถึงกล่องงาน ผอ. ได้');
        }

        $pendingQuery = DocumentAction::where('document_id', $document->id)
            ->where('action_type', 'submit_boss')
            ->where('status', 'pending');

        if (!$isAdmin) {
            $pendingQuery->where('receiver_user_id', $user->id);
        }

        $pendingAction = $pendingQuery->first();

        if (! $pendingAction) {
            return redirect()->route('documents.director.index')
                ->with('info', 'ไม่พบรายการรอลงนาม หรือดำเนินการไปแล้ว');
        }

        $document->load([
            'creator',
            'department',
            'actions.sender',
            'actions.receiverUser',
        ]);

        $pendingAction->load('sender');

        return Inertia::render('documents/DirectorReview', [
            'document' => $document,
            'pendingAction' => $pendingAction,
            'departments' => Department::orderBy('name')->get(['id', 'name']),
            'userSignatures' => [
                'signature_path' => $user->signature_path ?: 'users/signatures/director_signature.png',
                'stamp_path' => $user->stamp_path,
            ],
        ]);
    }

    public function create()
    {
        $directors = User::role(['boss', 'Boss', 'admin', 'Admin'])->get();
        if ($directors->isEmpty()) {
            $directors = User::orderBy('name')->limit(20)->get();
        }

        return Inertia::render('documents/Create', [
            'departments' => Department::orderBy('name')->get(),
            'directors' => $directors,
            'users' => User::orderBy('name')->get(['id', 'name', 'department_id']),
        ]);
    }

    public function aiSummarizer()
    {
        return Inertia::render('documents/AiSummarizer');
    }

    public function exportDocx(Request $request)
    {
        $request->validate([
            'summary' => 'required|string',
        ]);

        $summary = $request->input('summary');
        
        $phpWord = new \PhpOffice\PhpWord\PhpWord();
        $phpWord->setDefaultFontName('TH SarabunPSK');
        $phpWord->setDefaultFontSize(16);
        
        $section = $phpWord->addSection();
        
        $section->addText('สรุปสาระสำคัญหนังสือ', ['bold' => true, 'size' => 20], ['alignment' => \PhpOffice\PhpWord\SimpleType\Jc::CENTER]);
        $section->addTextBreak(1);
        
        $lines = explode("\n", $summary);
        foreach ($lines as $line) {
            $line = trim($line);
            if (!empty($line)) {
                $section->addText($line);
            } else {
                $section->addTextBreak(1);
            }
        }
        
        $fileName = 'Document_Summary_' . date('Ymd_His') . '.docx';
        $tempFile = storage_path('app/temp/' . $fileName);
        
        if (!file_exists(storage_path('app/temp'))) {
            mkdir(storage_path('app/temp'), 0755, true);
        }
        
        $objWriter = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        $objWriter->save($tempFile);
        
        return response()->download($tempFile)->deleteFileAfterSend(true);
    }

    public function summarizeAi(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:pdf,jpeg,png,jpg,doc,docx|max:15360',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        $mimeType = $file->getMimeType();

        // 1. ตรวจสอบและประมวลผลผ่าน OpenThai 2.1 Hybrid OCR Microservice (บน Linux Server 192.168.1.191) ก่อน
        $ocrConfig = config('services.openthai_ocr');
        if (!empty($ocrConfig['enabled'])) {
            $ocrUrl = rtrim($ocrConfig['url'] ?? 'http://192.168.1.191:8001', '/');
            $timeout = (int) ($ocrConfig['timeout'] ?? 45);

            try {
                $ocrResponse = \Illuminate\Support\Facades\Http::timeout($timeout)
                    ->attach('file', file_get_contents($file->path()), $file->getClientOriginalName())
                    ->post("{$ocrUrl}/api/v1/summarize");

                if ($ocrResponse->successful()) {
                    $resData = $ocrResponse->json();
                    if (!empty($resData['success'])) {
                        return response()->json([
                            'success' => true,
                            'summary' => $resData['summary'] ?? '',
                            'data' => $resData['data'] ?? [],
                            'model_used' => $resData['engine'] ?? 'OpenThai 2.1 Hybrid OCR (Linux 192.168.1.191)',
                            'is_local_ocr' => true,
                            'markdown_preview' => $resData['markdown_preview'] ?? null,
                        ]);
                    }
                } else {
                    \Log::warning("OpenThai OCR Service at {$ocrUrl} returned {$ocrResponse->status()}: {$ocrResponse->body()}");
                }
            } catch (\Throwable $e) {
                \Log::info("OpenThai OCR Service offline or unreachable ({$ocrUrl}), falling back to Gemini Cloud: " . $e->getMessage());
            }
        }

        // 2. Fallback: หาก Local OCR ปิดอยู่หรือไม่พร้อมใช้งาน ให้ใช้ Gemini Cloud API
        $apiKey = config('services.gemini.api_key');
        if (empty($apiKey)) {
            return response()->json(['error' => 'ยังไม่ได้ตั้งค่า GEMINI_API_KEY ในระบบ (.env) และ OpenThai OCR Service ไม่พร้อมใช้งาน'], 400);
        }

        $departments = Department::orderBy('name')->get(['id', 'name']);
        $deptListStr = $departments->map(fn($d) => "ID {$d->id}: {$d->name}")->implode(', ');

        $prompt = <<<EOT
คุณเป็นผู้ช่วยงานสารบรรณและธุรการของโรงพยาบาล หน้าที่ของคุณคือการอ่านเอกสารหนังสือราชการฉบับนี้ แล้วสกัดข้อมูลสำคัญออกมาเป็นรูปแบบ JSON Object เท่านั้น โดยไม่มีคำอธิบายเพิ่มเติม นอกเหนือจาก JSON:
{
  "document_number": "เลขที่หนังสือ เช่น ศธ 0400/123 หรือเว้นว่างหากไม่พบ",
  "document_date": "วันที่ของหนังสือในรูปแบบ YYYY-MM-DD เช่น 2026-11-17 หรือเว้นว่างหากไม่พบ",
  "due_date": "กำหนดส่งหรือวันที่ต้องดำเนินการในรูปแบบ YYYY-MM-DD หรือเว้นว่างหากไม่มี",
  "title": "ชื่อเรื่องของหนังสือแบบเต็มและกระชับ",
  "sender_name": "ชื่อหน่วยงานหรือองค์กรต้นทางที่ออกหนังสือ",
  "summary": "สรุปสาระสำคัญของหนังสือสำหรับนำเรียนผู้อำนวยการ 3-5 บรรทัด (เรื่องอะไร, ใครส่งถึงใคร, วัตถุประสงค์, ข้อเสนอ/สั่งการ)",
  "urgency": "normal หรือ urgent หรือ very_urgent หรือ most_urgent (ดูจากคำว่า ด่วน ด่วนมาก ด่วนที่สุด บนหัวหนังสือ หากไม่ระบุให้เป็น normal)",
  "suggested_action": "ข้อเสนอแนะ เช่น นำเรียน ผอ. เพื่อโปรดพิจารณาลงนาม หรือ แจกจ่ายเพื่อทราบและถือปฏิบัติ",
  "suggested_department_ids": [ตัวเลข ID แผนกที่คาดว่าเกี่ยวข้อง จากรายชื่อนี้: {$deptListStr}]
}
EOT;

        // เตรียม Contents สำหรับ Gemini API
        $parts = [['text' => $prompt]];

        if (in_array($ext, ['docx', 'doc'])) {
            // สกัดข้อความจาก docx
            $extractedText = '';
            if ($ext === 'docx' && class_exists('\ZipArchive')) {
                $zip = new \ZipArchive();
                if ($zip->open($file->path()) === true) {
                    $xml = $zip->getFromName('word/document.xml');
                    $zip->close();
                    if ($xml) {
                        $extractedText = trim(strip_tags($xml));
                    }
                }
            }
            if (!empty($extractedText)) {
                $parts[] = ['text' => "เนื้อหาในไฟล์เอกสาร:\n" . substr($extractedText, 0, 30000)];
            } else {
                $base64Data = base64_encode(file_get_contents($file->path()));
                $parts[] = [
                    'inline_data' => [
                        'mime_type' => 'application/pdf',
                        'data' => $base64Data,
                    ]
                ];
            }
        } else {
            // PDF และรูปภาพ (JPEG, PNG)
            $base64Data = base64_encode(file_get_contents($file->path()));
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $mimeType,
                    'data' => $base64Data,
                ]
            ];
        }

        // รายชื่อโมเดลสำรองเพื่อป้องกันปัญหา 503 Service Unavailable / High Demand
        $candidateModels = ['gemini-2.5-flash', 'gemini-3.5-flash', 'gemini-3-flash-preview'];

        foreach ($candidateModels as $model) {
            try {
                $response = \Illuminate\Support\Facades\Http::timeout(35)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                        [
                            'contents' => [
                                ['parts' => $parts]
                            ],
                            'generationConfig' => [
                                'responseMimeType' => 'application/json',
                            ]
                        ]
                    );

                if ($response->successful()) {
                    $rawText = $response->json('candidates.0.content.parts.0.text');
                    $decoded = json_decode(trim($rawText ?? ''), true);

                    if (is_array($decoded)) {
                        return response()->json([
                            'success' => true,
                            'summary' => $decoded['summary'] ?? '',
                            'data' => $decoded,
                            'model_used' => $model,
                        ]);
                    }

                    return response()->json([
                        'success' => true,
                        'summary' => trim($rawText ?? ''),
                        'data' => [
                            'summary' => trim($rawText ?? ''),
                        ],
                        'model_used' => $model,
                    ]);
                }

                $status = $response->status();
                \Log::warning("Gemini model {$model} returned status {$status}", [
                    'user_id' => $request->user()?->id,
                ]);

                // หากเป็น 503 (High demand) หรือ 429 (Rate limit) ให้ลองโมเดลถัดไป
                if (in_array($status, [429, 503, 500])) {
                    continue;
                }
            } catch (\Throwable $e) {
                \Log::error("Gemini model {$model} request exception: " . $e->getMessage(), [
                    'user_id' => $request->user()?->id,
                ]);
                continue;
            }
        }

        return response()->json([
            'error' => 'ระบบ AI กำลังมีผู้ใช้งานจำนวนมาก กรุณาลองกดวิเคราะห์ใหม่อีกครั้งในอีกสักครู่ (Server Busy)'
        ], 503);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'document_number' => 'nullable|string|max:50',
            'document_date' => 'required|date',
            'origin_type' => 'required|in:internal,external',
            'sender_name' => 'nullable|required_if:origin_type,external|string',
            'department_id' => 'nullable|required_if:origin_type,internal|exists:departments,id',
            'due_date' => 'nullable|date',
            'description' => 'nullable|string',
            'summary_for_director' => 'nullable|string',
            'file' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
            'type' => 'required|in:normal,circular',
            'urgency' => 'nullable|in:normal,urgent,very_urgent,most_urgent',
            'next_action' => 'nullable|in:save,submit_boss,forward',
            'boss_id' => 'nullable|required_if:next_action,submit_boss|exists:users,id',
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'exists:departments,id',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'exists:users,id',
            'forward_comment' => 'nullable|string',
        ]);

        $path = $request->file('file')->store('documents', 'public');
        $nextAction = $validated['next_action'] ?? 'save';

        // กำหนดสถานะเริ่มต้นตาม next_action
        $initialStatus = match ($nextAction) {
            'submit_boss' => 'pending_director',
            'forward' => 'in_progress',
            default => 'registered',
        };

        $document = Document::create([
            'title' => $validated['title'],
            'document_number' => $validated['document_number'],
            'document_date' => $validated['document_date'],
            'due_date' => $validated['due_date'] ?? null,
            'origin_type' => $validated['origin_type'],
            'sender_name' => $validated['sender_name'] ?? null,
            'department_id' => $validated['department_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'summary_for_director' => $validated['summary_for_director'] ?? null,
            'file_path' => $path,
            'type' => $validated['type'],
            'urgency' => $validated['urgency'] ?? 'normal',
            'status' => $initialStatus,
            'user_id' => Auth::id(),
        ]);

        // 1. บันทึก Action การรับเข้า
        DocumentAction::create([
            'document_id' => $document->id,
            'sender_id' => Auth::id(),
            'action_type' => 'register',
            'comment' => 'ลงทะเบียนรับหนังสือและอัปโหลดไฟล์',
            'status' => 'completed',
        ]);

        // 2. หากเลือกนำเรียน ผอ. ทันที
        if ($nextAction === 'submit_boss' && !empty($validated['boss_id'])) {
            DocumentAction::create([
                'document_id' => $document->id,
                'sender_id' => Auth::id(),
                'receiver_user_id' => $validated['boss_id'],
                'action_type' => 'submit_boss',
                'comment' => $validated['summary_for_director'] ?: 'นำเรียนผู้อำนวยการเพื่อพิจารณา',
                'status' => 'pending',
            ]);

            $boss = User::find($validated['boss_id']);
            if ($boss) {
                $boss->notify(new DocumentNotification($document, 'submit_boss', Auth::user()->name));
            }

            return redirect()->route('documents.show', $document->id)
                ->with('success', 'ลงทะเบียนและนำเรียนผู้อำนวยการเรียบร้อยแล้ว');
        }

        // 3. หากเลือกแจกจ่าย/ส่งต่อทันที
        if ($nextAction === 'forward') {
            $departmentIds = $validated['department_ids'] ?? [];
            $userIds = $validated['user_ids'] ?? [];
            $senderName = Auth::user()?->name ?? 'ระบบ';

            foreach ($departmentIds as $deptId) {
                DocumentAction::create([
                    'document_id' => $document->id,
                    'sender_id' => Auth::id(),
                    'receiver_department_id' => $deptId,
                    'action_type' => 'forward',
                    'comment' => $validated['forward_comment'] ?? 'ส่งต่อเพื่อทราบและดำเนินการ',
                    'status' => 'pending',
                    'is_current' => true,
                ]);

                $deptUsers = User::where('department_id', $deptId)->get();
                if ($deptUsers->isNotEmpty()) {
                    Notification::send($deptUsers, new DocumentNotification($document, 'forward', $senderName, false));
                }

                $department = Department::find($deptId);
                if ($department) {
                    app(AdminHubChatNotifier::class)->documentToDepartment($document, $department, 'forward', $senderName);
                }
            }

            foreach ($userIds as $userId) {
                DocumentAction::create([
                    'document_id' => $document->id,
                    'sender_id' => Auth::id(),
                    'receiver_user_id' => $userId,
                    'action_type' => 'forward',
                    'comment' => $validated['forward_comment'] ?? 'ส่งต่อเพื่อทราบและดำเนินการ',
                    'status' => 'pending',
                    'is_current' => true,
                ]);

                $targetUser = User::find($userId);
                if ($targetUser) {
                    $targetUser->notify(new DocumentNotification($document, 'forward', $senderName, false));
                }
            }

            $count = count($departmentIds) + count($userIds);
            return redirect()->route('documents.show', $document->id)
                ->with('success', "ลงทะเบียนและส่งต่อหนังสือเรียบร้อยแล้ว ({$count} รายการ)");
        }

        return redirect()->route('documents.show', $document->id)
            ->with('success', 'ลงทะเบียนรับหนังสือเรียบร้อยแล้ว');
    }

    public function show(Document $document)
    {
        $user = Auth::user();

        $document->load([
            'creator',
            'department',
            'actions.sender',
            'actions.receiverUser',
            'actions.receiverDepartment',
            'actions.acknowledgedByUser',
            'circularRecipients.user',
        ]);

        $canViewAll = false;
        try {
            $canViewAll = (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'Admin', 'superUser', 'boss', 'Boss']))
                || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('Admin') || $user->hasRole('superUser') || $user->hasRole('boss') || $user->hasRole('Boss')));
        } catch (\Throwable $e) {
            $canViewAll = false;
        }

        if (!$canViewAll) {
            $hasAccess = $document->department_id === $user->department_id
                || $document->user_id === $user->id
                || $document->actions()->where(function ($q) use ($user) {
                    $q->where('receiver_user_id', $user->id)
                        ->orWhere('receiver_department_id', $user->department_id)
                        ->orWhere('sender_id', $user->id);
                })->exists();

            if (!$hasAccess) {
                abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหนังสือของแผนกอื่น');
            }
        }

        $directors = User::role(['boss', 'Boss', 'admin', 'Admin'])->get();
        if ($directors->isEmpty()) {
            $directors = User::orderBy('name')->limit(20)->get();
        }

        return Inertia::render('documents/Show', [
            'document' => $document,
            'departments' => Department::orderBy('name')->get(),
            'users' => User::orderBy('name')->get(['id', 'name', 'department_id']),
            'directors' => $directors,
            'currentUser' => $user->load('department'),
            'userSignatures' => [
                'signature_path' => $user->signature_path,
                'stamp_path' => $user->stamp_path,
            ],
        ]);
    }

    public function submitBoss(Request $request, Document $document)
    {
        $user = Auth::user();
        $canSubmit = $document->user_id === $user->id
            || $document->department_id === $user->department_id
            || $user->hasAnyRole(['header', 'Header', 'admin', 'Admin', 'superUser', 'boss', 'Boss']);

        if (!$canSubmit) {
            return back()->with('error', 'เฉพาะผู้สร้างหนังสือ แผนกต้นเรื่อง หรือหัวหน้าแผนกเท่านั้นที่สามารถนำเรียนผู้อำนวยการได้');
        }

        if (! in_array($document->status, ['registered', 'pending', 'rejected'])) {
            return back()->with('error', 'ไม่สามารถนำเรียนผู้อำนวยการในสถานะปัจจุบันได้');
        }

        $validated = $request->validate([
            'boss_id' => 'required|exists:users,id',
            'summary' => 'required|string',
            'comment' => 'nullable|string',
        ]);

        $document->update([
            'summary_for_director' => $validated['summary'],
            'status' => 'pending_director',
        ]);

        DocumentAction::create([
            'document_id' => $document->id,
            'sender_id' => Auth::id(),
            'receiver_user_id' => $validated['boss_id'],
            'action_type' => 'submit_boss',
            'comment' => $validated['comment'] ?? $validated['summary'],
            'status' => 'pending',
        ]);

        $boss = User::find($validated['boss_id']);
        if ($boss) {
            $boss->notify(new DocumentNotification($document, 'submit_boss', Auth::user()->name));
        }

        return back()->with('success', 'นำเรียนผู้อำนวยการเรียบร้อยแล้ว');
    }

    public function approve(Request $request, Document $document, DocumentAction $action)
    {
        $user = Auth::user();
        [, $isAdmin] = $this->directorAccessFlags($user);

        if ((int) $action->document_id !== (int) $document->id) {
            abort(404);
        }

        if ((int) Auth::id() !== (int) $action->receiver_user_id && !$isAdmin) {
            abort(403, 'คุณไม่มีสิทธิ์พิจารณาและลงนามหนังสือฉบับนี้');
        }

        if ($action->action_type !== 'submit_boss' || $action->status !== 'pending') {
            return back()->with('error', 'ไม่พบรายการรอพิจารณา');
        }

        $validated = $request->validate([
            'comment' => 'nullable|string',
            'status' => 'required|in:approved,rejected',
            'signature' => 'nullable|image|max:2048',
            'stamp' => 'nullable|image|max:2048',
            'use_saved_signature' => 'nullable|boolean',
            'use_saved_stamp' => 'nullable|boolean',
            'assigned_department_ids' => 'nullable|array',
            'assigned_department_ids.*' => 'exists:departments,id',
            'auto_forward' => 'nullable|boolean',
        ]);

        $user = Auth::user();
        $signaturePath = $document->director_signature_path;
        $stampPath = $document->stamp_path;
        $assignedDeptIds = $validated['assigned_department_ids'] ?? [];

        if ($validated['status'] === 'approved') {
            if ($request->boolean('use_saved_signature')) {
                $signaturePath = $user->signature_path ?: 'users/signatures/director_signature.png';
            } elseif ($request->hasFile('signature')) {
                $signaturePath = $request->file('signature')->store('documents/signatures', 'public');
            } elseif (!$signaturePath) {
                $signaturePath = $user->signature_path ?: 'users/signatures/director_signature.png';
            }

            if ($request->boolean('use_saved_stamp') && $user->stamp_path) {
                $stampPath = $user->stamp_path;
            } elseif ($request->hasFile('stamp')) {
                $stampPath = $request->file('stamp')->store('documents/stamps', 'public');
            }
        }

        $action->update([
            'status' => 'completed',
            'comment' => $validated['comment'],
        ]);

        DocumentAction::create([
            'document_id' => $document->id,
            'sender_id' => Auth::id(),
            'action_type' => $validated['status'] === 'approved' ? 'approve' : 'reject',
            'comment' => $validated['comment'],
            'status' => 'completed',
        ]);

        if ($validated['status'] === 'approved') {
            $isAutoForward = $request->boolean('auto_forward') && count($assignedDeptIds) > 0;
            $newStatus = $isAutoForward ? 'in_progress' : 'approved';

            $document->update([
                'status' => $newStatus,
                'director_comment' => $validated['comment'],
                'director_assigned_departments' => $assignedDeptIds,
                'director_signature_path' => $signaturePath,
                'stamp_path' => $stampPath,
                'director_signed_at' => now(),
            ]);

            $senderName = "ผู้อำนวยการ ({$user->name})";

            // 1. หากเลือกแผนกมอบหมาย: ส่งต่อไปยังแผนกที่เลือกโดยอัตโนมัติ
            if ($isAutoForward) {
                foreach ($assignedDeptIds as $deptId) {
                    DocumentAction::create([
                        'document_id' => $document->id,
                        'sender_id' => Auth::id(),
                        'receiver_department_id' => $deptId,
                        'action_type' => 'forward',
                        'comment' => $validated['comment'] ? "คำสั่งการ ผอ.: {$validated['comment']}" : 'คำสั่งการผู้อำนวยการเพื่อดำเนินการ',
                        'status' => 'pending',
                        'is_current' => true,
                    ]);

                    $deptUsers = User::where('department_id', $deptId)->get();
                    if ($deptUsers->isNotEmpty()) {
                        Notification::send($deptUsers, new DocumentNotification($document, 'forward', $senderName, false));
                    }

                    $department = Department::find($deptId);
                    if ($department) {
                        app(AdminHubChatNotifier::class)->documentToDepartment($document, $department, 'forward', $senderName);
                    }
                }
            } else {
                // 2. ถ้าไม่ได้เลือกมอบหมายแผนก: ส่งกลับไปหาคนส่ง (ผู้ส่งนำเรียน หรือ ผู้สร้างหนังสือ)
                $returnUserId = $action->sender_id ?? $document->user_id;
                $returnUser = User::find($returnUserId);

                if ($returnUser) {
                    $returnComment = $validated['comment']
                        ? "คำสั่งการ ผอ. (ส่งกลับผู้ส่ง): {$validated['comment']}"
                        : 'ผู้อำนวยการลงนามอนุมัติแล้ว ส่งกลับผู้ส่งเพื่อดำเนินการ';

                    DocumentAction::create([
                        'document_id' => $document->id,
                        'sender_id' => Auth::id(),
                        'receiver_user_id' => $returnUserId,
                        'receiver_department_id' => $returnUser->department_id,
                        'action_type' => 'forward',
                        'comment' => $returnComment,
                        'status' => 'pending',
                        'is_current' => true,
                    ]);

                    Notification::send($returnUser, new DocumentNotification($document, 'forward', $senderName, false));

                    if ($returnUser->department) {
                        app(AdminHubChatNotifier::class)->documentToDepartment($document, $returnUser->department, 'forward', $senderName);
                    }
                }
            }
        } else {
            $document->update([
                'status' => 'rejected',
                'director_comment' => $validated['comment'],
            ]);
        }

        $this->notifyOriginDepartment($document, $validated['status'] === 'approved' ? 'approve' : 'reject', Auth::user()->name);

        return back()->with('success', $validated['status'] === 'approved'
            ? 'ลงนามอนุมัติและบันทึกคำสั่งการเรียบร้อยแล้ว'
            : 'ส่งกลับต้นทางเรียบร้อยแล้ว');
    }

    public function forward(Request $request, Document $document)
    {
        $user = Auth::user();
        $canForward = $document->user_id === $user->id
            || $document->department_id === $user->department_id
            || $user->hasAnyRole(['header', 'Header', 'admin', 'Admin', 'superUser', 'boss', 'Boss']);

        if (!$canForward) {
            return back()->with('error', 'เฉพาะผู้สร้างหนังสือ แผนกต้นเรื่อง หรือหัวหน้าแผนกเท่านั้นที่สามารถส่งต่อหนังสือได้');
        }

        if ($document->status === 'cancelled') {
            return back()->with('error', 'ไม่สามารถส่งต่อหนังสือที่ถูกยกเลิกแล้วได้');
        }

        $validated = $request->validate([
            'department_ids' => 'nullable|array',
            'department_ids.*' => 'exists:departments,id',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'exists:users,id',
            'comment' => 'nullable|string',
            'forward_all' => 'nullable|boolean',
            'due_date' => 'nullable|date',
        ]);

        $departmentIds = $validated['department_ids'] ?? [];
        $userIds = $validated['user_ids'] ?? [];

        if ($request->boolean('forward_all')) {
            $departmentIds = Department::pluck('id')->all();
        }

        if (empty($departmentIds) && empty($userIds)) {
            return back()->with('error', 'กรุณาระบุแผนกหรือบุคคลที่ต้องการส่งต่ออย่างน้อย 1 รายการ');
        }

        // อัปเดตกำหนดส่งหากมีการระบุใหม่
        if (!empty($validated['due_date'])) {
            $document->due_date = $validated['due_date'];
        }

        // อัปเดตสถานะเอกสารเป็น in_progress
        $document->status = 'in_progress';
        if ($document->archived_at) {
            $document->archived_at = null;
        }
        $document->save();

        $senderName = Auth::user()?->name ?? 'ระบบ';

        \Log::info("Document forwarded: {$document->id} to departments: " . json_encode($departmentIds) . ", users: " . json_encode($userIds));

        // 1. ส่งต่อให้แผนก (Departments)
        foreach ($departmentIds as $deptId) {
            DocumentAction::create([
                'document_id' => $document->id,
                'sender_id' => Auth::id(),
                'receiver_department_id' => $deptId,
                'action_type' => 'forward',
                'comment' => $validated['comment'] ?? null,
                'status' => 'pending',
                'is_current' => true,
            ]);

            $users = User::where('department_id', $deptId)->get();
            if ($users->isNotEmpty()) {
                Notification::send($users, new DocumentNotification($document, 'forward', $senderName, false));
            }

            $department = Department::find($deptId);
            if ($department) {
                app(AdminHubChatNotifier::class)->documentToDepartment(
                    $document,
                    $department,
                    'forward',
                    $senderName
                );
            }
        }

        // 2. ส่งต่อให้รายบุคคล (Individuals / Users)
        foreach ($userIds as $userId) {
            DocumentAction::create([
                'document_id' => $document->id,
                'sender_id' => Auth::id(),
                'receiver_user_id' => $userId,
                'action_type' => 'forward',
                'comment' => $validated['comment'] ?? null,
                'status' => 'pending',
                'is_current' => true,
            ]);

            $targetUser = User::find($userId);
            if ($targetUser) {
                $targetUser->notify(new DocumentNotification($document, 'forward', $senderName, false));
            }
        }

        $recipientCount = count($departmentIds) + count($userIds);
        return back()->with('success', "ส่งหนังสือเรียบร้อยแล้ว (ส่งต่อ {$recipientCount} รายการ)");
    }

    public function acknowledgeDocument(Request $request, DocumentAction $action)
    {
        $user = Auth::user();

        if ($action->action_type !== 'forward') {
            return back()->with('error', 'ไม่สามารถรับทราบรายการนี้ได้');
        }

        $canAcknowledge = ($action->receiver_department_id && $user->department_id == $action->receiver_department_id)
            || ($action->receiver_user_id && $user->id == $action->receiver_user_id);

        if (! $canAcknowledge) {
            abort(403, 'คุณไม่มีสิทธิ์รับทราบหนังสือนี้');
        }

        if ($action->acknowledged_at) {
            return back()->with('info', 'หนังสือนี้ได้รับการรับทราบแล้ว');
        }

        $action->update([
            'acknowledged_at' => now(),
            'acknowledged_by' => $user->id,
            'status' => 'completed',
            'implementation_status' => 'received',
            'implementation_updated_at' => now(),
        ]);

        DocumentAction::create([
            'document_id' => $action->document_id,
            'sender_id' => $user->id,
            'receiver_department_id' => $action->document->department_id,
            'action_type' => 'acknowledge',
            'comment' => 'รับหนังสือแล้ว',
            'status' => 'completed',
        ]);

        $document = $action->document;
        $this->notifyOriginDepartment($document, 'acknowledged', $user->name);

        return back()->with('success', 'รับหนังสือเรียบร้อยแล้ว');
    }

    public function updateImplementation(Request $request, DocumentAction $action)
    {
        $user = Auth::user();

        if ($action->action_type !== 'forward' || ! $action->acknowledged_at) {
            return back()->with('error', 'ต้องรับหนังสือก่อนจึงจะอัปเดตสถานะการปฏิบัติได้');
        }

        $canUpdate = ($action->receiver_department_id && $user->department_id == $action->receiver_department_id)
            || ($action->receiver_user_id && $user->id == $action->receiver_user_id);

        if (! $canUpdate) {
            abort(403);
        }

        $validated = $request->validate([
            'implementation_status' => 'required|in:in_progress,completed,not_relevant',
            'implementation_comment' => 'nullable|string',
            'attachment' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:10240',
        ]);

        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('documents/responses', 'public');
        }

        $action->update([
            'implementation_status' => $validated['implementation_status'],
            'implementation_comment' => $validated['implementation_comment'],
            'attachment_path' => $attachmentPath ?: $action->attachment_path,
            'implementation_updated_at' => now(),
        ]);

        $statusLabels = [
            'in_progress' => 'กำลังดำเนินการ',
            'completed' => 'ดำเนินการเสร็จสิ้นแล้ว',
            'not_relevant' => 'ไม่เกี่ยวข้องกับงาน — ส่งกลับต้นทาง',
        ];

        DocumentAction::create([
            'document_id' => $action->document_id,
            'sender_id' => $user->id,
            'receiver_department_id' => $action->document->department_id,
            'action_type' => 'implementation_update',
            'comment' => ($statusLabels[$validated['implementation_status']] ?? '')
                .($validated['implementation_comment'] ? ': '.$validated['implementation_comment'] : ''),
            'attachment_path' => $attachmentPath,
            'status' => 'completed',
        ]);

        $document = $action->document;
        $notifyType = $validated['implementation_status'] === 'not_relevant'
            ? 'return_origin'
            : 'implementation_update';

        $this->notifyOriginDepartment($document, $notifyType, $user->name);
        $this->checkDocumentCompletion($document);

        return back()->with('success', 'อัปเดตสถานะการปฏิบัติเรียบร้อยแล้ว');
    }

    public function remindAction(Request $request, DocumentAction $action)
    {
        $user = Auth::user();

        if ($action->action_type !== 'forward') {
            return back()->with('error', 'สามารถส่งแจ้งเตือนซ้ำได้เฉพาะหนังสือที่ส่งต่อเท่านั้น');
        }

        if ($action->acknowledged_at) {
            return back()->with('info', 'แผนก/ผู้รับได้ลงนามรับหนังสือแล้ว');
        }

        $action->update(['reminder_sent_at' => now()]);

        $document = $action->document;
        $senderName = $user->name;

        if ($action->receiver_department_id) {
            $deptUsers = User::where('department_id', $action->receiver_department_id)->get();
            if ($deptUsers->isNotEmpty()) {
                Notification::send($deptUsers, new DocumentNotification($document, 'forward', "{$senderName} (แจ้งเตือนเร่งรัด)", true));
            }
            $department = Department::find($action->receiver_department_id);
            if ($department) {
                app(AdminHubChatNotifier::class)->documentToDepartment(
                    $document,
                    $department,
                    'forward',
                    "{$senderName} (แจ้งเตือนเร่งรัด)"
                );
            }
        } elseif ($action->receiver_user_id) {
            $targetUser = User::find($action->receiver_user_id);
            if ($targetUser) {
                $targetUser->notify(new DocumentNotification($document, 'forward', "{$senderName} (แจ้งเตือนเร่งรัด)", true));
            }
        }

        return back()->with('success', 'ส่งข้อความแจ้งเตือนเร่งรัดเรียบร้อยแล้ว');
    }

    public function uploadSignatures(Request $request)
    {
        $validated = $request->validate([
            'signature' => 'nullable|image|max:2048',
            'stamp' => 'nullable|image|max:2048',
        ]);

        $user = Auth::user();
        $updates = [];

        if ($request->hasFile('signature')) {
            if ($user->signature_path) {
                Storage::disk('public')->delete($user->signature_path);
            }
            $updates['signature_path'] = $request->file('signature')->store('users/signatures', 'public');
        }

        if ($request->hasFile('stamp')) {
            if ($user->stamp_path) {
                Storage::disk('public')->delete($user->stamp_path);
            }
            $updates['stamp_path'] = $request->file('stamp')->store('users/stamps', 'public');
        }

        if (! empty($updates)) {
            $user->update($updates);
        }

        return back()->with('success', 'บันทึกลายเซ็นและตราประทับเรียบร้อยแล้ว');
    }

    public function getPendingAcknowledgments()
    {
        $user = Auth::user();

        $pendingActions = DocumentAction::with(['document', 'sender'])
            ->where('action_type', 'forward')
            ->whereNull('acknowledged_at')
            ->where('status', 'pending')
            ->where(function ($query) use ($user) {
                $query->where('receiver_department_id', $user->department_id)
                    ->orWhere('receiver_user_id', $user->id);
            })
            ->get();

        return response()->json([
            'pending' => $pendingActions,
            'count' => $pendingActions->count(),
        ]);
    }

    public function getOverdueDocuments()
    {
        $user = Auth::user();
        $threeHoursAgo = now()->subHours(3);

        $sentOverdue = DocumentAction::with(['document', 'receiverDepartment', 'receiverUser'])
            ->where('sender_id', $user->id)
            ->where('action_type', 'forward')
            ->whereNull('acknowledged_at')
            ->where('created_at', '<', $threeHoursAgo)
            ->get();

        $receivedOverdue = DocumentAction::with(['document', 'sender'])
            ->where('action_type', 'forward')
            ->whereNull('acknowledged_at')
            ->where('created_at', '<', $threeHoursAgo)
            ->where(function ($query) use ($user) {
                $query->where('receiver_department_id', $user->department_id)
                    ->orWhere('receiver_user_id', $user->id);
            })
            ->get();

        return response()->json([
            'sent_overdue' => $sentOverdue,
            'received_overdue' => $receivedOverdue,
            'has_overdue' => $sentOverdue->count() > 0 || $receivedOverdue->count() > 0,
        ]);
    }

    public function distributeCircular(Request $request, Document $document)
    {
        $users = User::all();

        foreach ($users as $user) {
            DocumentCircularRecipient::firstOrCreate([
                'document_id' => $document->id,
                'user_id' => $user->id,
            ]);
        }

        Notification::send($users, new DocumentNotification($document, 'circular', Auth::user()->name));

        $document->update(['type' => 'circular', 'status' => 'distributed']);

        return back()->with('success', 'ส่งหนังสือเวียนแจ้งทราบเรียบร้อยแล้ว');
    }

    public function acknowledge(Request $request, Document $document)
    {
        $recipient = DocumentCircularRecipient::where('document_id', $document->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($recipient) {
            $recipient->update(['read_at' => now()]);
        } else {
            DocumentCircularRecipient::create([
                'document_id' => $document->id,
                'user_id' => Auth::id(),
                'read_at' => now(),
            ]);
        }

        return back()->with('success', 'รับทราบเรียบร้อยแล้ว');
    }

    public function dashboard()
    {
        $user = Auth::user();

        $base = Document::query();
        $this->scopeDocumentsForUser($base, $user);

        $total = (clone $base)->count();
        $pending = (clone $base)->whereIn('status', ['registered', 'pending', 'pending_director'])->count();
        $inProgress = (clone $base)->whereIn('status', ['approved', 'in_progress'])->count();
        $completed = (clone $base)->where('status', 'completed')->count();
        $archived = (clone $base)->where('status', 'archived')->count();
        $inboxCount = $this->pendingInboxCount($user);

        $deptStats = Department::withCount(['receivedDocuments' => function ($query) {
            $query->where('action_type', 'forward');
        }])->orderBy('name')->get()->map(function ($dept) {
            return [
                'name' => $dept->name,
                'received_count' => $dept->received_documents_count,
            ];
        });

        $recent = (clone $base)->with(['creator', 'department'])->latest()->take(8)->get();

        $pendingInbox = DocumentAction::with(['document', 'sender', 'receiverDepartment'])
            ->where('action_type', 'forward')
            ->whereNull('acknowledged_at')
            ->where('status', 'pending')
            ->where(function ($q) use ($user) {
                $q->where('receiver_user_id', $user->id)
                    ->orWhere(function ($sub) use ($user) {
                        $sub->whereNull('receiver_user_id')
                            ->where('receiver_department_id', $user->department_id);
                    });
            })
            ->latest()
            ->take(5)
            ->get();

        return Inertia::render('documents/Dashboard', [
            'stats' => [
                'total' => $total,
                'pending' => $pending,
                'in_progress' => $inProgress,
                'completed' => $completed,
                'archived' => $archived,
                'inbox' => $inboxCount,
            ],
            'deptStats' => $deptStats,
            'recent' => $recent,
            'pendingInbox' => $pendingInbox,
        ]);
    }

    private function scopeDocumentsForUser($query, $user)
    {
        $canViewAll = false;
        try {
            $canViewAll = (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'Admin', 'superUser', 'boss', 'Boss']))
                || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('Admin') || $user->hasRole('superUser') || $user->hasRole('boss') || $user->hasRole('Boss')));
        } catch (\Throwable $e) {
            $canViewAll = false;
        }

        if ($canViewAll) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            $q->where('department_id', $user->department_id)
                ->orWhere('user_id', $user->id)
                ->orWhereHas('actions', function ($a) use ($user) {
                    $a->where('receiver_user_id', $user->id)
                        ->orWhere('receiver_department_id', $user->department_id)
                        ->orWhere('sender_id', $user->id);
                });
        });
    }

    private function pendingInboxCount($user): int
    {
        return DocumentAction::where('action_type', 'forward')
            ->whereNull('acknowledged_at')
            ->where('status', 'pending')
            ->where(function ($q) use ($user) {
                $q->where('receiver_user_id', $user->id)
                    ->orWhere(function ($sub) use ($user) {
                        $sub->whereNull('receiver_user_id')
                            ->where('receiver_department_id', $user->department_id);
                    });
            })
            ->count();
    }

    private function notifyOriginDepartment(Document $document, string $action, string $actorName): void
    {
        $users = collect();

        if ($document->department_id) {
            $users = User::where('department_id', $document->department_id)->get();
        }

        if ($document->creator) {
            $users = $users->push($document->creator)->unique('id');
        }

        if ($users->isNotEmpty()) {
            Notification::send($users, new DocumentNotification($document, $action, $actorName, false));
        }

        if ($document->department_id) {
            $department = Department::find($document->department_id);
            if ($department) {
                app(AdminHubChatNotifier::class)->documentToDepartment($document, $department, $action, $actorName);
            }
        }
    }

    private function checkDocumentCompletion(Document $document): void
    {
        $forwardActions = $document->actions()->where('action_type', 'forward')->get();

        if ($forwardActions->isEmpty()) {
            return;
        }

        $allResolved = $forwardActions->every(function ($action) {
            return $action->acknowledged_at
                && in_array($action->implementation_status, ['completed', 'not_relevant'], true);
        });

        if ($allResolved) {
            $document->update(['status' => 'completed']);
            $this->notifyOriginDepartment($document, 'completed', 'ระบบ');
        }
    }

    private function canViewDocument(User $user, Document $document): bool
    {
        try {
            $canViewAll = $user->hasAnyRole(['admin', 'Admin', 'superUser', 'boss', 'Boss']);
        } catch (\Throwable $e) {
            $canViewAll = false;
        }

        if ($canViewAll) {
            return true;
        }

        return (int) $document->department_id === (int) $user->department_id
            || (int) $document->user_id === (int) $user->id
            || $document->actions()->where(function ($q) use ($user) {
                $q->where('receiver_user_id', $user->id)
                    ->orWhere('receiver_department_id', $user->department_id)
                    ->orWhere('sender_id', $user->id);
            })->exists();
    }

    private function toImageDataUri(?string $relativePath, ?string $fallbackPublicPath = null): ?string
    {
        if ($relativePath) {
            $fullPath = storage_path('app/public/' . ltrim($relativePath, '/'));
            if (file_exists($fullPath)) {
                $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) ?: 'png';
                return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($fullPath));
            }
        }

        if ($fallbackPublicPath && file_exists($fallbackPublicPath)) {
            $ext = strtolower(pathinfo($fallbackPublicPath, PATHINFO_EXTENSION)) ?: 'png';
            return 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($fallbackPublicPath));
        }

        return null;
    }

    /**
     * Load a signature image, strip white/near-white background to transparent,
     * and tightly crop empty padding so text sits exactly 1 line below the ink.
     */
    private function toSignatureDataUri(?string $relativePath, ?string $fallbackPublicPath = null): ?string
    {
        $resolvedPath = null;
        if ($relativePath) {
            $candidate = storage_path('app/public/' . ltrim($relativePath, '/'));
            if (file_exists($candidate)) {
                $resolvedPath = $candidate;
            }
        }
        if (!$resolvedPath && $fallbackPublicPath && file_exists($fallbackPublicPath)) {
            $resolvedPath = $fallbackPublicPath;
        }
        if (!$resolvedPath) {
            return null;
        }

        if (!function_exists('imagecreatefromstring')) {
            return $this->toImageDataUri($relativePath, $fallbackPublicPath);
        }

        $raw = @file_get_contents($resolvedPath);
        if ($raw === false) {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if (!$src) {
            return $this->toImageDataUri($relativePath, $fallbackPublicPath);
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefill($dst, 0, 0, $transparent);

        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgba = imagecolorat($src, $x, $y);
                $a = ($rgba >> 24) & 0x7F;
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                // Treat already transparent or light gray/white halo pixels as transparent for a thinner, crisper stroke
                if ($a >= 100 || ($r >= 185 && $g >= 185 && $b >= 185)) {
                    continue;
                }

                $col = imagecolorallocatealpha($dst, $r, $g, $b, $a);
                imagesetpixel($dst, $x, $y, $col);

                if ($x < $minX) $minX = $x;
                if ($y < $minY) $minY = $y;
                if ($x > $maxX) $maxX = $x;
                if ($y > $maxY) $maxY = $y;
            }
        }

        imagedestroy($src);

        if ($maxX >= $minX && $maxY >= $minY) {
            $cropped = imagecrop($dst, [
                'x' => $minX,
                'y' => $minY,
                'width' => $maxX - $minX + 1,
                'height' => $maxY - $minY + 1,
            ]);
            if ($cropped !== false) {
                imagedestroy($dst);
                $dst = $cropped;
                imagesavealpha($dst, true);
            }
        }

        ob_start();
        imagepng($dst);
        $png = ob_get_clean();
        imagedestroy($dst);

        return $png ? 'data:image/png;base64,' . base64_encode($png) : $this->toImageDataUri($relativePath, $fallbackPublicPath);
    }

    public function exportMemoPdf(Request $request, Document $document, ThaiPdfService $pdf)
    {
        $user = Auth::user();
        if ($user && !$this->canViewDocument($user, $document)) {
            abort(403, 'คุณไม่มีสิทธิ์เข้าถึงหนังสือของแผนกอื่น');
        }

        $document->load(['creator', 'department', 'actions.sender', 'actions.receiverUser']);

        // ข้อมูลผู้ส่ง / นำเรียน
        $submitAction = $document->actions
            ->where('action_type', 'submit_boss')
            ->first();

        $decisionAction = $document->actions
            ->whereIn('action_type', ['approve', 'reject'])
            ->sortByDesc('id')
            ->first();

        $senderUser = $submitAction?->sender ?? $document->creator;
        $senderPrefix = trim((string) ($senderUser?->prefix ?? ''));
        $senderName = trim((string) ($senderUser?->name ?? ($document->sender_name ?: 'เจ้าหน้าที่')));
        if ($senderPrefix !== '' && str_starts_with($senderName, $senderPrefix)) {
            $senderName = trim(mb_substr($senderName, mb_strlen($senderPrefix)));
        }
        $senderPosition = $senderUser?->position ?? 'เจ้าหน้าที่';
        $submitDate = $submitAction?->created_at ?? $document->created_at;

        // รูปครุฑ Base64
        $garudaSrc = $this->toImageDataUri(null, public_path('images/official/garuda.png'));

        // สถานะการพิจารณาของ ผอ.
        $isApproved = in_array($document->status, ['approved', 'in_progress', 'completed']);
        $isSigned = $isApproved || $document->status === 'rejected' || !empty($document->director_signed_at);

        // รูปลายเซ็นและตราประทับ ผอ. (แสดงเมื่อมีการลงนามแล้ว)
        $directorSigSrc = null;
        $directorStampSrc = null;
        if ($isSigned) {
            $sigRelative = $document->director_signature_path ?: 'users/signatures/director_signature.png';
            $directorSigSrc = $this->toSignatureDataUri($sigRelative, public_path('images/official/director_signature.png'));
            $directorStampSrc = $this->toImageDataUri($document->stamp_path);
        }

        // ชื่อ ชั้นยศ/คำนำหน้า และตำแหน่ง ผอ.
        $directorUser = $submitAction?->receiverUser;
        if (!$directorUser && $decisionAction?->sender && $this->directorAccessFlags($decisionAction->sender)[0]) {
            $directorUser = $decisionAction->sender;
        }
        if (!$directorUser) {
            $directorUser = User::where('name', 'like', '%สิทธินัย%')
                ->orWhere('position', 'like', '%ผู้อำนวยการโรงพยาบาล%')
                ->first();
        }
        $directorPrefix = trim((string) ($directorUser?->prefix ?? ''));
        $directorName = trim((string) ($directorUser?->name ?: 'สิทธินัย มณีแสง'));
        if ($directorPrefix !== '' && str_starts_with($directorName, $directorPrefix)) {
            $directorName = trim(mb_substr($directorName, mb_strlen($directorPrefix)));
        }
        $directorPosition = $directorUser?->position ?: 'ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท';

        [$fontRegularUri, $fontBoldUri] = $pdf->fontUris('thsarabunnew');

        $agencyName = 'โรงพยาบาลค่ายสุรสิงหนาท' . ($document->department ? ' (' . $document->department->name . ')' : '');

        $memoParagraphs = $this->formatMemoParagraphs(
            $document->summary_for_director,
            $submitAction?->comment,
            $document->description
        );

        $html = view('pdf.document-memo', [
            'document' => $document,
            'agencyName' => $agencyName,
            'thaiDate' => $this->toThaiDate($document->document_date ?: now()),
            'memoParagraphs' => $memoParagraphs,
            'senderPrefix' => $senderPrefix,
            'senderName' => $senderName,
            'senderPosition' => $senderPosition,
            'submitThaiDate' => $this->toThaiDate($submitDate),
            'isApproved' => $isApproved,
            'isSigned' => $isSigned,
            'directorComment' => $document->director_comment ?: $decisionAction?->comment,
            'directorPrefix' => $directorPrefix,
            'directorName' => $directorName,
            'directorPosition' => $directorPosition,
            'directorSigSrc' => $directorSigSrc,
            'directorStampSrc' => $directorStampSrc,
            'directorSignedDate' => $document->director_signed_at ? $this->toThaiDate($document->director_signed_at) : null,
            'fontRegularUri' => $fontRegularUri,
            'fontBoldUri' => $fontBoldUri,
            'garudaSrc' => $garudaSrc,
        ])->render();

        $binary = $pdf->render($html, 'portrait', false, 'thsarabunnew');
        $cleanNumber = $document->document_number ? str_replace(['/', '\\', ' '], '-', $document->document_number) : 'doc-' . $document->id;
        $filename = 'memo-' . $cleanNumber . '.pdf';
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
        ]);
    }

    /**
     * Format memo body into clean paragraphs without duplicating summary/description
     * and without turning mid-sentence newlines into separate indented paragraphs.
     *
     * @return string[]
     */
    private function formatMemoParagraphs(?string $summary, ?string $submitComment, ?string $description): array
    {
        $raw = trim((string) ($summary ?: $submitComment ?: $description ?: ''));
        if ($raw === '') {
            return [];
        }

        // Normalize line endings and collapse consecutive spaces/tabs
        $normalized = str_replace(["\r\n", "\r"], "\n", $raw);
        $blocks = preg_split('/\n\s*\n+/', $normalized) ?: [$normalized];
        $paragraphs = [];

        foreach ($blocks as $block) {
            $lines = explode("\n", trim($block));
            $current = '';

            foreach ($lines as $line) {
                $clean = trim((string) preg_replace('/[ \t]+/u', ' ', $line));
                if ($clean === '') {
                    continue;
                }

                // Start a new paragraph for numbered or bulleted list items
                if ($current !== '' && preg_match('/^(?:\d+[.)]|[-•])\s+/u', $clean)) {
                    $paragraphs[] = $current;
                    $current = $clean;
                } else {
                    $current = $current === '' ? $clean : $current . ' ' . $clean;
                }
            }

            if ($current !== '') {
                $paragraphs[] = $this->insertThaiWordBreaks($current);
            }
        }

        return $paragraphs;
    }

    /**
     * Insert zero-width break hints before common Thai word boundaries
     * so Dompdf can wrap long unspaced Thai clauses without leaving orphan lines.
     */
    private function insertThaiWordBreaks(string $text): string
    {
        $words = [
            'โรงพยาบาล', 'กำลังพล', 'สนับสนุน', 'ยานพาหนะ', 'เรียบร้อย', 'มอบหมาย',
            'เนื่องจาก', 'เกี่ยวกับ', 'ปฏิบัติ', 'ซักซ้อม', 'พระราช', 'พระบรม', 'พระเพลิง',
            'สำหรับ', 'ระหว่าง', 'ตั้งแต่', 'ทั้งนี้', 'ดังนั้น', 'เพื่อให้', 'ได้รับ', 'แจ้งว่า',
            'ทำการ', 'ขอรับ', 'ขอยืม', 'จำนวน', 'วันที่', 'ในช่วง', 'ถวาย', 'พร้อม',
            'เดือน', 'หน่วย', 'และ', 'หรือ', 'เพื่อ', 'โดย', 'ตาม', 'จาก', 'ถึง', 'ซึ่ง', 'เนื่อง', 'ด้วย', 'คือ',
        ];

        $pattern = '/(?<=[ก-๙])(?=' . implode('|', array_map(fn ($w) => preg_quote($w, '/'), $words)) . ')/u';

        return (string) preg_replace($pattern, "\u{200B}", $text);
    }

    private function toThaiDate($date): string
    {
        if (!$date) return '';
        $c = \Carbon\Carbon::parse($date);
        $thaiMonths = [
            1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
            5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
            9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
        ];
        $year = $c->year + 543;
        return $c->day . ' ' . $thaiMonths[$c->month] . ' ' . $year;
    }
}
