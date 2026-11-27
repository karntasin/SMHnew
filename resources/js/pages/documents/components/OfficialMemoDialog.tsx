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
        creator?: { name: string; position?: string } | null;
        status?: string;
        director_comment?: string | null;
        director_signature_path?: string | null;
        director_signed_at?: string | null;
    };
    senderInfo?: {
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

export default function OfficialMemoDialog({
    open,
    onOpenChange,
    document,
    senderInfo,
    overrideComment,
    overrideStatus,
}: OfficialMemoDialogProps) {
    const handlePrint = () => {
        window.print();
    };

    const handleDownloadPdf = () => {
        window.open(route('documents.memoPdf', document.id), '_blank');
    };

    const currentStatus = overrideStatus || document.status;
    const isApproved = ['approved', 'in_progress', 'completed'].includes(currentStatus || '');
    const isRejected = currentStatus === 'rejected';
    const comment = overrideComment !== undefined ? overrideComment : document.director_comment;

    const senderName = senderInfo?.name || document.creator?.name || document.sender_name || 'เจ้าหน้าที่ผู้เสนอ';
    const senderPosition = senderInfo?.position || document.creator?.position || 'เจ้าหน้าที่';
    const submitDate = senderInfo?.submitted_at || document.document_date;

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
                        className="w-full max-w-[210mm] min-h-[297mm] bg-white text-black p-[20mm_18mm_20mm_22mm] shadow-xl border border-slate-300 print:shadow-none print:border-none print:m-0 print:w-full print:p-0 leading-relaxed font-sans"
                        style={{ fontFamily: "'TH Sarabun New', 'Sarabun', Tahoma, sans-serif" }}
                    >
                        {/* Header: Garuda & Title */}
                        <div className="flex items-center justify-between mb-4">
                            <div className="w-20">
                                <img
                                    src={assetUrl('images/official/garuda.png')}
                                    alt="ตราครุฑ"
                                    className="h-16 w-auto object-contain"
                                    onError={(e) => {
                                        (e.target as HTMLElement).style.display = 'none';
                                    }}
                                />
                            </div>
                            <div className="flex-1 text-center pr-20">
                                <h1 className="text-3xl font-extrabold tracking-wide">บันทึกข้อความ</h1>
                            </div>
                        </div>

                        {/* Metadata table */}
                        <div className="text-base space-y-1.5 border-b border-black pb-3 mb-4">
                            <div className="flex">
                                <span className="font-bold w-24 shrink-0">ส่วนราชการ</span>
                                <span className="flex-1">
                                    โรงพยาบาลค่ายสุรสิงหนาท
                                    {document.department ? ` (${document.department.name})` : ''}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <div className="flex">
                                    <span className="font-bold w-24 shrink-0">ที่</span>
                                    <span>{document.document_number || '-'}</span>
                                </div>
                                <div className="flex">
                                    <span className="font-bold mr-2">วันที่</span>
                                    <span>{formatThaiDateLong(document.document_date)}</span>
                                </div>
                            </div>
                            <div className="flex">
                                <span className="font-bold w-24 shrink-0">เรื่อง</span>
                                <span className="flex-1 font-semibold">{document.title}</span>
                            </div>
                            <div className="flex">
                                <span className="font-bold w-24 shrink-0">เรียน</span>
                                <span className="flex-1">ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท</span>
                            </div>
                        </div>

                        {/* Body Content */}
                        <div className="text-base space-y-4 text-justify min-h-[160px]">
                            {document.summary_for_director && (
                                <div>
                                    <p className="font-bold text-slate-900 mb-1">
                                        สรุปสาระสำคัญสำหรับนำเรียน ผอ. (AI Summary):
                                    </p>
                                    <p className="indent-8 whitespace-pre-line text-slate-800 leading-relaxed">
                                        {document.summary_for_director}
                                    </p>
                                </div>
                            )}

                            {document.description && (
                                <div>
                                    <p className="font-bold text-slate-900 mb-1">รายละเอียดเพิ่มเติม:</p>
                                    <p className="indent-8 whitespace-pre-line text-slate-800 leading-relaxed">
                                        {document.description}
                                    </p>
                                </div>
                            )}
                        </div>

                        {/* Submitter Signature Block */}
                        <div className="mt-8 flex justify-end">
                            <div className="text-center w-72 space-y-1 text-sm">
                                <p className="mb-6">(ลงชื่อ).................................................................</p>
                                <p className="font-semibold">( {senderName} )</p>
                                <p className="text-slate-700">ตำแหน่ง {senderPosition}</p>
                                <p className="text-slate-600">{formatThaiDateLong(submitDate)}</p>
                            </div>
                        </div>

                        {/* Director Decision & Order Block */}
                        <div className="mt-8 border-2 border-slate-900 rounded-lg p-4 bg-slate-50/50 print:bg-transparent">
                            <h2 className="font-bold text-base border-b border-dashed border-slate-400 pb-2 mb-3 text-slate-900">
                                ความเห็น / คำสั่งการผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท
                            </h2>

                            <div className="text-sm space-y-2.5">
                                <div className="flex items-center gap-4">
                                    <span className="font-bold">ผลการพิจารณา:</span>
                                    <span className={`inline-flex items-center gap-1 ${isApproved ? 'font-bold text-emerald-800' : 'text-slate-400'}`}>
                                        [ {isApproved ? '✓' : ' '} ] อนุมัติ / สั่งการ
                                    </span>
                                    <span className={`inline-flex items-center gap-1 ${isRejected ? 'font-bold text-rose-800' : 'text-slate-400'}`}>
                                        [ {isRejected ? '✓' : ' '} ] ไม่อนุมัติ / ส่งกลับแก้ไข
                                    </span>
                                </div>

                                <div>
                                    <span className="font-bold">ข้อสั่งการผู้อำนวยการ *:</span>
                                    <div className="mt-1 p-2.5 bg-white border-l-4 border-slate-900 rounded text-slate-800 min-h-[50px] whitespace-pre-line text-sm print:bg-transparent">
                                        {comment || '................................................................................................................................................................'}
                                    </div>
                                </div>

                                {/* Director Signature Block */}
                                <div className="pt-4 flex justify-end">
                                    <div className="text-center w-72 space-y-1">
                                        <div className="h-14 flex items-center justify-center">
                                            <img
                                                src={storageUrl(signaturePath)}
                                                alt="ลายเซ็น ผอ."
                                                className="h-12 max-w-[160px] object-contain"
                                                onError={(e) => {
                                                    // fallback to public asset if storage fails
                                                    (e.target as HTMLImageElement).src = assetUrl('images/official/director_signature.png');
                                                }}
                                            />
                                        </div>
                                        <p className="font-bold text-sm">( สิทธินัย มณีแสง )</p>
                                        <p className="text-sm font-medium">ผู้อำนวยการโรงพยาบาลค่ายสุรสิงหนาท</p>
                                        <p className="text-xs text-slate-600">
                                            {formatThaiDateLong(document.director_signed_at || new Date().toISOString())}
                                        </p>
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
