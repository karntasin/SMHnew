import React from 'react';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Printer, Download, FileText, CheckCircle2, XCircle } from 'lucide-react';
import { assetUrl, storageUrl } from '@/lib/asset';

interface OfficialMemoDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    document: {
        id: number;
        document_number: string | null;
        title: string;
        description: string | null;
        summary_for_director: string | null;
        document_date: string;
        department?: { name: string } | null;
        sender_name?: string | null;
        creator?: { name: string; prefix?: string | null; position?: string } | null;
        status?: string;
        director_comment?: string | null;
        director_signature_path?: string | null;
        stamp_path?: string | null;
        director_signed_at?: string | null;
        actions?: {
            action_type: string;
            sender?: { name: string; prefix?: string | null; position?: string } | null;
            receiver_user?: { name: string; prefix?: string | null; position?: string } | null;
        }[];
    };
    senderInfo?: {
        prefix?: string | null;
        name: string;
        position?: string;
        submitted_at?: string;
    };
    overrideComment?: string;
    overrideStatus?: string;
}

function formatThaiDateLong(dateStr?: string | null): string {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return '-';
    const months = [
        'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน',
        'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม',
    ];
    return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear() + 543}`;
}

function formatMemoParagraphs(summary?: string | null, description?: string | null): string[] {
    const raw = (summary || description || '').trim();
    if (!raw) return [];

    const normalized = raw.replace(/\r\n|\r/g, '\n');
    const blocks = normalized.split(/\n\s*\n+/);
    const paragraphs: string[] = [];

    for (const block of blocks) {
        const lines = block.trim().split('\n');
        let current = '';

        for (const line of lines) {
            const clean = line.replace(/[ \t]+/g, ' ').trim();
            if (!clean) continue;

            if (current && /^(?:\d+[.)]|[-•])\s+/.test(clean)) {
                paragraphs.push(current);
                current = clean;
            } else {
                current = current ? `${current} ${clean}` : clean;
            }
        }

        if (current) {
            paragraphs.push(current);
        }
    }

    return paragraphs;
}

export default function OfficialMemoDialog({
    open,
    onOpenChange,
    document,
    senderInfo,
    overrideComment,
    overrideStatus,
}: OfficialMemoDialogProps) {
    const handlePrint = () => {
        window.open(route('documents.memoPdf', document.id), '_blank');
    };

    const handleDownloadPdf = () => {
        window.open(`${route('documents.memoPdf', document.id)}?download=1`, '_blank');
    };

    const currentStatus = overrideStatus || document.status;
    const isApproved = ['approved', 'in_progress', 'completed'].includes(currentStatus || '');
    const isRejected = currentStatus === 'rejected';
    const isSigned = isApproved || isRejected || !!document.director_signed_at;
    const comment = overrideComment !== undefined ? overrideComment : document.director_comment;

    const stripPrefix = (name: string, prefix: string) => {
        if (prefix && name.startsWith(prefix)) {
            return name.slice(prefix.length).trim();
        }
        return name;
    };

    const senderPrefix = (senderInfo?.prefix || document.creator?.prefix || '').trim();
    const senderName = stripPrefix((senderInfo?.name || document.creator?.name || document.sender_name || 'เจ้าหน้าที่ผู้เสนอ').trim(), senderPrefix);
    const senderPosition = senderInfo?.position || document.creator?.position || 'เจ้าหน้าที่';
    const submitDate = senderInfo?.submitted_at || document.document_date;

    const submitAction = document.actions?.find((a) => a.action_type === 'submit_boss');
    const decisionAction = document.actions?.find((a) => a.action_type === 'approve' || a.action_type === 'reject');
    const directorUser = submitAction?.receiver_user || decisionAction?.sender;
    const directorPrefix = (directorUser?.prefix || '').trim();
    const directorName = stripPrefix((directorUser?.name || 'สิทธินัย มณีแสง').trim(), directorPrefix);
    const directorPosition = directorUser?.position || 'ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท';

    const signaturePath = document.director_signature_path || 'users/signatures/director_signature.png';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-4xl max-h-[92vh] flex flex-col p-0 overflow-hidden bg-slate-100">
                <DialogHeader className="p-4 bg-white border-b flex flex-row items-center justify-between no-print">
                    <DialogTitle className="text-lg font-bold text-slate-800 flex items-center gap-2">
                        <FileText className="h-5 w-5 text-indigo-600" />
                        แบบฟอร์มบันทึกข้อความภายใน
                    </DialogTitle>
                    <div className="flex items-center gap-2 mr-6">
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={handlePrint}
                            className="rounded-xl border-slate-300 hover:bg-slate-50 gap-1.5"
                        >
                            <Printer className="h-4 w-4" /> พิมพ์บันทึกข้อความ
                        </Button>
                        <Button
                            size="sm"
                            onClick={handleDownloadPdf}
                            className="rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white gap-1.5"
                        >
                            <Download className="h-4 w-4" /> ดาวน์โหลด PDF
                        </Button>
                    </div>
                </DialogHeader>

                <div className="flex-1 overflow-y-auto p-4 md:p-8 flex justify-center print:p-0 print:m-0 print:overflow-visible">
                    {/* A4 Paper Container */}
                    <div
                        id="official-memo-print-area"
                        className="w-full max-w-[210mm] min-h-[297mm] bg-white text-black p-[15mm_20mm_15mm_30mm] shadow-xl border border-slate-300 print:shadow-none print:border-none print:m-0 print:w-full print:p-0 leading-[1.3] font-sans"
                        style={{ fontFamily: "'TH Sarabun New', 'Sarabun', Tahoma, sans-serif" }}
                    >
                        {/* Header: Garuda (1.5cm x 1.38cm) & Title */}
                        <div className="grid grid-cols-12 items-end mb-2">
                            <div className="col-span-2">
                                <img
                                    src={assetUrl('images/official/garuda.png')}
                                    alt="ตราครุฑ"
                                    className="h-[15mm] w-[13.8mm] object-contain"
                                    onError={(e) => {
                                        (e.target as HTMLElement).style.display = 'none';
                                    }}
                                />
                            </div>
                            <div className="col-span-8 text-center">
                                <h1 className="text-[29pt] font-bold leading-none">บันทึกข้อความ</h1>
                            </div>
                            <div className="col-span-2" />
                        </div>

                        {/* Metadata */}
                        <div className="text-base space-y-1">
                            <div>
                                <span className="font-bold">ส่วนราชการ</span>
                                <span className="ml-2">
                                    โรงพยาบาลค่ายสุรสิงหนาท
                                    {document.department ? ` (${document.department.name})` : ''}
                                </span>
                            </div>
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <span className="font-bold">ที่</span>
                                    <span className="ml-2">{document.document_number || '-'}</span>
                                </div>
                                <div>
                                    <span className="font-bold">วันที่</span>
                                    <span className="ml-2">{formatThaiDateLong(document.document_date)}</span>
                                </div>
                            </div>
                            <div>
                                <span className="font-bold">เรื่อง</span>
                                <span className="ml-2">{document.title}</span>
                            </div>
                        </div>

                        {/* Salutation */}
                        <div className="mt-2.5 text-base">
                            เรียน<span className="ml-2">ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท</span>
                        </div>

                        {/* Body Content */}
                        <div className="text-base space-y-2 text-left min-h-[100px]">
                            {formatMemoParagraphs(document.summary_for_director, document.description).map((para, idx) => (
                                <p key={`memo-para-${idx}`} className="indent-[25mm] mt-1.5 leading-snug">
                                    {para}
                                </p>
                            ))}
                        </div>

                        {/* Submitter Signature Block (starts at 50% center) */}
                        <div className="mt-8 grid grid-cols-2">
                            <div />
                            <div className="flex justify-center">
                                <div className="inline-grid grid-cols-[auto_1fr] items-end gap-x-1.5 text-sm">
                                    <div className="text-right">{senderPrefix}</div>
                                    <div className="text-center">.............................................................</div>
                                    <div />
                                    <div className="text-center space-y-0.5 mt-1">
                                        <p>( {senderName} )</p>
                                        <p>{senderPosition}</p>
                                        <p className="text-xs text-slate-600">{formatThaiDateLong(submitDate)}</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Director Decision & Order Block */}
                        <div className="mt-7 border-t border-slate-800 pt-4 bg-white">
                            <h2 className="font-bold text-base mb-2.5 text-slate-900">
                                ความเห็น / คำสั่งการผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท
                            </h2>

                            <div className="text-sm space-y-2.5">
                                <div className="flex items-center gap-4">
                                    <span className="font-bold">ผลการพิจารณา:</span>
                                    <span className={`inline-flex items-center gap-1 ${isApproved ? 'font-bold text-slate-900' : 'text-slate-400'}`}>
                                        [ {isApproved ? '✓' : ' '} ] อนุมัติ / สั่งการ
                                    </span>
                                    <span className={`inline-flex items-center gap-1 ${isRejected ? 'font-bold text-slate-900' : 'text-slate-400'}`}>
                                        [ {isRejected ? '✓' : ' '} ] ไม่อนุมัติ / ส่งกลับแก้ไข
                                    </span>
                                </div>

                                <div>
                                    <span className="font-bold">คำสั่งการ: </span>
                                    <span className="whitespace-pre-line text-slate-900">
                                        {comment?.trim() || '........................................................................................................................'}
                                    </span>
                                </div>

                                {/* Director Signature Block */}
                                <div className="pt-4 flex items-center justify-between gap-4">
                                    <div className="w-36 flex items-center justify-center">
                                        {isSigned && document.stamp_path && (
                                            <img
                                                src={storageUrl(document.stamp_path)}
                                                alt="ตราประทับ"
                                                className="h-16 max-w-[120px] object-contain"
                                            />
                                        )}
                                    </div>
                                    <div className="flex justify-center flex-1">
                                        <div className="inline-grid grid-cols-[auto_1fr] items-center gap-x-1.5">
                                            <div className="text-right font-semibold text-sm self-center">
                                                {directorPrefix}
                                            </div>
                                            <div className="text-center">
                                                {isSigned ? (
                                                    <div className="flex items-center justify-center mb-3">
                                                        <img
                                                            src={storageUrl(signaturePath)}
                                                            alt="ลายเซ็น ผอ."
                                                            className="h-7 w-auto max-w-[96px] object-contain mix-blend-multiply"
                                                            onError={(e) => {
                                                                (e.target as HTMLImageElement).src = assetUrl('images/official/director_signature.png');
                                                            }}
                                                        />
                                                    </div>
                                                ) : (
                                                    <p className="mb-4 pt-4">
                                                        {!directorPrefix ? '(ลงชื่อ)' : ''}.............................................................
                                                    </p>
                                                )}
                                            </div>
                                            <div />
                                            <div className="text-center space-y-0.5">
                                                <p className="font-bold text-sm">( {directorName} )</p>
                                                <p className="text-sm font-medium">{directorPosition}</p>
                                                {document.director_signed_at && (
                                                    <p className="text-xs text-slate-600">
                                                        {formatThaiDateLong(document.director_signed_at)}
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter className="p-3 bg-white border-t flex justify-end no-print">
                    <Button variant="outline" onClick={() => onOpenChange(false)} className="rounded-xl">
                        ปิดหน้าต่าง
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
