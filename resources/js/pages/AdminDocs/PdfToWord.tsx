import { Head } from '@inertiajs/react';
import axios from 'axios';
import {
    Check,
    Copy,
    Cpu,
    Download,
    FileText,
    FileUp,
    Loader2,
    RotateCcw,
    ShieldCheck,
    Sparkles,
    Upload,
} from 'lucide-react';
import { useRef, useState, type DragEvent } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { downloadDocx } from './Memos/downloadDocx';
import MemoSubNav from './Memos/MemoSubNav';

type OcrMode = 'openthai_only' | 'hybrid' | 'gemini_only';
type FontFamily = 'TH Sarabun New' | 'TH SarabunPSK';
type MarginPreset = 'official' | 'normal';

interface Props {
    ocrStatus: {
        openthai_enabled: boolean;
        openthai_url: string;
        gemini_configured: boolean;
    };
}

const breadcrumbs = [
    { title: 'งานธุรการ', href: '/admin-hub' },
    { title: 'จัดการงานเอกสาร', href: route('admin-docs.memos.index') },
    { title: 'แปลง PDF เป็น Word', href: route('admin-docs.pdf_to_word.index') },
];

const OCR_MODE_OPTIONS: {
    id: OcrMode;
    label: string;
    badge: string;
    description: string;
}[] = [
    {
        id: 'openthai_only',
        label: 'OpenThai 2.1 OCR Markdown (Local)',
        badge: 'ค่าเริ่มต้น · ปลอดภัยสูง',
        description: 'ใช้ OpenThai 2.1 OCR Markdown ในเครือข่ายโรงพยาบาล + ปรับอักขระไทยอัตโนมัติ',
    },
    {
        id: 'hybrid',
        label: 'Hybrid (OpenThai Markdown + Gemini)',
        badge: 'สำรองอัตโนมัติ',
        description: 'อ่านด้วย OpenThai 2.1 OCR Markdown ก่อน และใช้ Gemini ช่วยกรณีหน้าสแกนอ่านยาก',
    },
    {
        id: 'gemini_only',
        label: 'Gemini Vision OCR',
        badge: 'ตาราง/หลายหน้าซับซ้อน',
        description: 'ส่งไฟล์ให้ Gemini 2.5 Flash ถอดข้อความและจัดรูปแบบ Markdown โดยตรง',
    },
];

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export default function PdfToWord({ ocrStatus }: Props) {
    const fileInputRef = useRef<HTMLInputElement | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const [isDragging, setIsDragging] = useState(false);
    const [mode, setMode] = useState<OcrMode>('openthai_only');
    const [smartPdf, setSmartPdf] = useState(true);

    const [content, setContent] = useState('');
    const [engineUsed, setEngineUsed] = useState('');
    const [isLocalOcr, setIsLocalOcr] = useState(true);
    const [pagesEstimated, setPagesEstimated] = useState(0);
    const [textLayerPages, setTextLayerPages] = useState(0);
    const [ocrPages, setOcrPages] = useState(0);

    const [filename, setFilename] = useState('');
    const [fontFamily, setFontFamily] = useState<FontFamily>('TH Sarabun New');
    const [fontSize, setFontSize] = useState<14 | 16 | 18>(16);
    const [marginPreset, setMarginPreset] = useState<MarginPreset>('official');
    const [includePageNumbers, setIncludePageNumbers] = useState(true);
    const [preservePageBreaks, setPreservePageBreaks] = useState(true);

    const [isProcessing, setIsProcessing] = useState(false);
    const [isDownloading, setIsDownloading] = useState(false);
    const [copied, setCopied] = useState(false);

    const selectFile = (selected: File | null) => {
        if (!selected) return;
        const allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg'];
        const ext = selected.name.split('.').pop()?.toLowerCase() ?? '';
        if (!allowed.includes(selected.type) && !['pdf', 'jpg', 'jpeg', 'png'].includes(ext)) {
            toast.error('รองรับเฉพาะไฟล์ PDF, JPG และ PNG เท่านั้น');
            return;
        }
        if (selected.size > 20 * 1024 * 1024) {
            toast.error('ขนาดไฟล์ต้องไม่เกิน 20 MB');
            return;
        }

        setFile(selected);
        const baseName = selected.name.replace(/\.[^/.]+$/, '');
        setFilename(baseName);
    };

    const handleDrop = (e: DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        setIsDragging(false);
        const dropped = e.dataTransfer.files?.[0] ?? null;
        selectFile(dropped);
    };

    const handleRunOcr = async () => {
        if (!file) {
            toast.error('กรุณาเลือกไฟล์ PDF หรือรูปภาพก่อนเริ่มแปลง');
            return;
        }

        setIsProcessing(true);
        const formData = new FormData();
        formData.append('file', file);
        formData.append('mode', mode);
        formData.append('smart_pdf', smartPdf ? '1' : '0');

        try {
            const res = await axios.post(route('admin-docs.pdf_to_word.ocr'), formData);
            setContent(res.data.text || '');
            setEngineUsed(res.data.engine || '');
            setIsLocalOcr(Boolean(res.data.is_local_ocr));
            setPagesEstimated(Number(res.data.pages_estimated || 1));
            setTextLayerPages(Number(res.data.text_layer_pages || 0));
            setOcrPages(Number(res.data.ocr_pages || 0));
            toast.success('ถอดข้อความภาษาไทยสำเร็จแล้ว');
        } catch (error: any) {
            const msg = error.response?.data?.error || 'เกิดข้อผิดพลาดในการประมวลผล Thai OCR';
            toast.error(msg);
        } finally {
            setIsProcessing(false);
        }
    };

    const handleDownloadWord = async () => {
        if (!content.trim()) {
            toast.error('ยังไม่มีข้อความสำหรับส่งออกเป็นไฟล์ Word');
            return;
        }

        setIsDownloading(true);
        try {
            await downloadDocx(
                route('admin-docs.pdf_to_word.export'),
                {
                    content,
                    filename: filename.trim() || 'PDF_to_Word',
                    font_family: fontFamily,
                    font_size: fontSize,
                    margin_preset: marginPreset,
                    include_page_numbers: includePageNumbers,
                    preserve_page_breaks: preservePageBreaks,
                },
                `${filename.trim() || 'PDF_to_Word'}.docx`
            );
            toast.success('ดาวน์โหลดไฟล์ Word (.docx) เรียบร้อยแล้ว');
        } catch (error: any) {
            toast.error(error?.message || 'เกิดข้อผิดพลาดในการสร้างไฟล์ Word');
        } finally {
            setIsDownloading(false);
        }
    };

    const handleCopy = async () => {
        if (!content) return;
        await navigator.clipboard.writeText(content);
        setCopied(true);
        toast.success('คัดลอกข้อความไปยังคลิปบอร์ดแล้ว');
        setTimeout(() => setCopied(false), 1800);
    };

    const handleReset = () => {
        setFile(null);
        setContent('');
        setEngineUsed('');
        setPagesEstimated(0);
        setTextLayerPages(0);
        setOcrPages(0);
        setFilename('');
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="แปลง PDF เป็น Word (Thai OCR)" />

            <div className="container mx-auto space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900">
                            แปลง PDF เป็น Word ด้วย Thai OCR
                        </h1>
                        <p className="mt-1 text-sm text-slate-500">
                            ถอดข้อความภาษาไทยจากไฟล์ PDF หรือเอกสารสแกน แล้วส่งออกเป็นไฟล์ Word (.docx) ฟอนต์ TH Sarabun New พร้อมเลขหน้า
                        </p>
                    </div>
                    <MemoSubNav />
                </div>

                {/* Status Bar */}
                <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-emerald-100 bg-emerald-50/70 px-4 py-3 text-xs text-emerald-900">
                    <span className="inline-flex items-center gap-1.5 font-semibold">
                        <ShieldCheck className="size-4 text-emerald-600" />
                        สถานะ Thai OCR:
                    </span>
                    <Badge
                        variant="outline"
                        className={cn(
                            'border',
                            ocrStatus.openthai_enabled
                                ? 'border-emerald-300 bg-white text-emerald-800'
                                : 'border-rose-300 bg-rose-50 text-rose-700'
                        )}
                    >
                        OpenThai Local ({ocrStatus.openthai_enabled ? 'พร้อมใช้งาน' : 'ปิดใช้งาน'})
                    </Badge>
                    <Badge
                        variant="outline"
                        className={cn(
                            'border',
                            ocrStatus.gemini_configured
                                ? 'border-indigo-200 bg-white text-indigo-700'
                                : 'border-slate-200 bg-white text-slate-500'
                        )}
                    >
                        Gemini Fallback ({ocrStatus.gemini_configured ? 'พร้อมใช้งาน' : 'ไม่ได้ตั้งค่า'})
                    </Badge>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left Column: Upload & OCR Options */}
                    <div className="space-y-5 rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-5">
                        <div className="space-y-2">
                            <Label className="text-base font-semibold text-slate-800">
                                1. เลือกไฟล์ PDF หรือรูปภาพ
                            </Label>
                            <div
                                onDragOver={(e) => {
                                    e.preventDefault();
                                    setIsDragging(true);
                                }}
                                onDragLeave={() => setIsDragging(false)}
                                onDrop={handleDrop}
                                onClick={() => fileInputRef.current?.click()}
                                className={cn(
                                    'cursor-pointer rounded-2xl border-2 border-dashed p-6 text-center transition-all',
                                    isDragging
                                        ? 'border-emerald-500 bg-emerald-50/70'
                                        : 'border-slate-200 bg-slate-50/70 hover:border-emerald-400 hover:bg-emerald-50/40'
                                )}
                            >
                                <Upload className="mx-auto mb-2.5 size-9 text-emerald-600" />
                                <p className="text-sm font-medium text-slate-700">
                                    คลิกเพื่อเลือกไฟล์ หรือลากไฟล์มาวางที่นี่
                                </p>
                                <p className="mt-1 text-xs text-slate-400">
                                    รองรับ .pdf, .jpg, .png (สูงสุด 20 MB)
                                </p>
                                <input
                                    ref={fileInputRef}
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    onChange={(e) => selectFile(e.target.files?.[0] ?? null)}
                                    className="hidden"
                                />
                            </div>

                            {file && (
                                <div className="flex items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-sm">
                                    <div className="flex min-w-0 items-center gap-2.5">
                                        <FileUp className="size-4 shrink-0 text-emerald-700" />
                                        <span className="truncate font-medium text-emerald-950">
                                            {file.name}
                                        </span>
                                    </div>
                                    <span className="shrink-0 text-xs text-emerald-700">
                                        {formatBytes(file.size)}
                                    </span>
                                </div>
                            )}
                        </div>

                        <div className="space-y-2.5">
                            <Label className="text-base font-semibold text-slate-800">
                                2. โหมดการอ่าน Thai OCR
                            </Label>
                            <div className="space-y-2">
                                {OCR_MODE_OPTIONS.map((opt) => {
                                    const active = mode === opt.id;
                                    return (
                                        <button
                                            key={opt.id}
                                            type="button"
                                            onClick={() => setMode(opt.id)}
                                            className={cn(
                                                'w-full rounded-2xl border p-3.5 text-left transition-all',
                                                active
                                                    ? 'border-emerald-500 bg-emerald-50/70 ring-1 ring-emerald-500/30'
                                                    : 'border-slate-200 bg-white hover:border-slate-300'
                                            )}
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-sm font-semibold text-slate-900">
                                                    {opt.label}
                                                </span>
                                                <Badge
                                                    variant="secondary"
                                                    className={cn(
                                                        'text-[11px]',
                                                        active
                                                            ? 'bg-emerald-600 text-white'
                                                            : 'bg-slate-100 text-slate-600'
                                                    )}
                                                >
                                                    {opt.badge}
                                                </Badge>
                                            </div>
                                            <p className="mt-1 text-xs text-slate-500">
                                                {opt.description}
                                            </p>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="flex items-center justify-between rounded-2xl border border-emerald-100 bg-emerald-50/50 px-3.5 py-2.5">
                            <div>
                                <div className="text-sm font-medium text-slate-800">
                                    ดึงข้อความ Digital PDF + ปรับภาพ 300 DPI (แนะนำ)
                                </div>
                                <div className="text-xs text-slate-500">
                                    ดึง Text Layer ตรงๆ (100%) และแปลงหน้าสแกนเป็น 300 DPI ก่อนส่ง OCR
                                </div>
                            </div>
                            <Switch
                                checked={smartPdf}
                                onCheckedChange={setSmartPdf}
                            />
                        </div>

                        <div className="flex gap-2 pt-1">
                            <Button
                                type="button"
                                onClick={handleRunOcr}
                                disabled={!file || isProcessing}
                                className="flex-1 rounded-xl bg-emerald-600 py-5 text-base font-semibold hover:bg-emerald-700"
                            >
                                {isProcessing ? (
                                    <>
                                        <Loader2 className="mr-2 size-5 animate-spin" />
                                        กำลังถอดข้อความ Thai OCR...
                                    </>
                                ) : (
                                    <>
                                        <Sparkles className="mr-2 size-5" />
                                        เริ่มถอดข้อความจากไฟล์
                                    </>
                                )}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleReset}
                                disabled={isProcessing}
                                className="rounded-xl px-3.5"
                                title="ล้างข้อมูล"
                            >
                                <RotateCcw className="size-4" />
                            </Button>
                        </div>

                        {/* Word Export Settings */}
                        <div className="space-y-4 border-t border-slate-100 pt-5">
                            <Label className="text-base font-semibold text-slate-800">
                                3. ตั้งค่าเอกสาร Word (.docx)
                            </Label>

                            <div className="space-y-1.5">
                                <Label htmlFor="docx-filename" className="text-xs text-slate-600">
                                    ชื่อไฟล์ผลลัพธ์
                                </Label>
                                <Input
                                    id="docx-filename"
                                    value={filename}
                                    onChange={(e) => setFilename(e.target.value)}
                                    placeholder="เช่น หนังสือราชการ_ถอดข้อความ"
                                    className="rounded-xl"
                                />
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1.5">
                                    <Label className="text-xs text-slate-600">แบบอักษร</Label>
                                    <select
                                        value={fontFamily}
                                        onChange={(e) => setFontFamily(e.target.value as FontFamily)}
                                        className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-500 focus:outline-none"
                                    >
                                        <option value="TH Sarabun New">TH Sarabun New</option>
                                        <option value="TH SarabunPSK">TH SarabunPSK</option>
                                    </select>
                                </div>
                                <div className="space-y-1.5">
                                    <Label className="text-xs text-slate-600">ขนาดอักษร</Label>
                                    <select
                                        value={fontSize}
                                        onChange={(e) => setFontSize(Number(e.target.value) as 14 | 16 | 18)}
                                        className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-500 focus:outline-none"
                                    >
                                        <option value={14}>14 pt</option>
                                        <option value={16}>16 pt (มาตรฐาน)</option>
                                        <option value={18}>18 pt</option>
                                    </select>
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label className="text-xs text-slate-600">ขอบกระดาษ A4</Label>
                                <select
                                    value={marginPreset}
                                    onChange={(e) => setMarginPreset(e.target.value as MarginPreset)}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-emerald-500 focus:outline-none"
                                >
                                    <option value="official">หนังสือราชการ (ซ้าย 3 ซม. / ขวา 2 ซม.)</option>
                                    <option value="normal">เอกสารทั่วไป (2.54 ซม. ทุกด้าน)</option>
                                </select>
                            </div>

                            <div className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5">
                                <div>
                                    <div className="text-sm font-medium text-slate-800">
                                        ใส่เลขหน้าอัตโนมัติ
                                    </div>
                                    <div className="text-xs text-slate-500">
                                        แสดง "หน้า X / Y" ที่ท้ายกระดาษ
                                    </div>
                                </div>
                                <Switch
                                    checked={includePageNumbers}
                                    onCheckedChange={setIncludePageNumbers}
                                />
                            </div>

                            <div className="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5">
                                <div>
                                    <div className="text-sm font-medium text-slate-800">
                                        คงการขึ้นหน้าใหม่ (---)
                                    </div>
                                    <div className="text-xs text-slate-500">
                                        แปลงเส้นคั่น --- เป็น Page Break ใน Word
                                    </div>
                                </div>
                                <Switch
                                    checked={preservePageBreaks}
                                    onCheckedChange={setPreservePageBreaks}
                                />
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Editable OCR Preview & Download */}
                    <div className="flex flex-col rounded-3xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-7">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Label className="text-base font-semibold text-slate-800">
                                    4. ตรวจสอบและแก้ไขข้อความก่อนส่งออก
                                </Label>
                                {engineUsed && (
                                    <Badge
                                        className={cn(
                                            'flex items-center gap-1 border',
                                            isLocalOcr
                                                ? 'border-emerald-300 bg-emerald-100 text-emerald-800'
                                                : 'border-indigo-300 bg-indigo-100 text-indigo-800'
                                        )}
                                    >
                                        <Cpu className="size-3" />
                                        {engineUsed}
                                    </Badge>
                                )}
                                {pagesEstimated > 0 && (
                                    <Badge variant="outline" className="text-xs text-slate-600">
                                        ~{pagesEstimated} หน้า
                                        {textLayerPages > 0 ? ` (Text ${textLayerPages}` : ''}
                                        {textLayerPages > 0 && ocrPages > 0 ? ` · OCR ${ocrPages})` : textLayerPages > 0 ? ')' : ''}
                                    </Badge>
                                )}
                            </div>

                            <div className="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleCopy}
                                    disabled={!content}
                                    className="rounded-xl"
                                >
                                    {copied ? (
                                        <>
                                            <Check className="mr-1.5 size-4 text-emerald-600" />
                                            คัดลอกแล้ว
                                        </>
                                    ) : (
                                        <>
                                            <Copy className="mr-1.5 size-4" />
                                            คัดลอก
                                        </>
                                    )}
                                </Button>
                                <Button
                                    type="button"
                                    onClick={handleDownloadWord}
                                    disabled={!content.trim() || isDownloading}
                                    className="rounded-xl bg-sky-600 text-white hover:bg-sky-700"
                                >
                                    {isDownloading ? (
                                        <>
                                            <Loader2 className="mr-2 size-4 animate-spin" />
                                            กำลังสร้างไฟล์...
                                        </>
                                    ) : (
                                        <>
                                            <Download className="mr-2 size-4" />
                                            ดาวน์โหลด Word (.docx)
                                        </>
                                    )}
                                </Button>
                            </div>
                        </div>

                        <Textarea
                            value={content}
                            onChange={(e) => setContent(e.target.value)}
                            placeholder="ข้อความภาษาไทยที่ถอดได้จาก PDF จะแสดงที่นี่ คุณสามารถแก้ไขเพิ่มเติม หรือพิมพ์ข้อความ Markdown (# หัวข้อ, - รายการ, | ตาราง |, --- ขึ้นหน้าใหม่) ก่อนกดดาวน์โหลดเป็น Word ได้..."
                            className="min-h-[540px] flex-1 resize-y rounded-2xl border-slate-200 p-4 font-sans text-base leading-relaxed text-slate-800 focus:border-emerald-500"
                        />

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400">
                            <span className="flex items-center gap-1.5">
                                <FileText className="size-3.5" />
                                รองรับการจัดรูปแบบ Markdown & ตำแหน่ง: # หัวข้อ, **ตัวหนา**, - รายการ, | ตาราง |, [center], [right], [indent] และ --- ขึ้นหน้าใหม่
                            </span>
                            <span>{content.length.toLocaleString()} ตัวอักษร</span>
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
