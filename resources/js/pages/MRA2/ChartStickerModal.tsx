import React, { useEffect, useState, useRef } from 'react';
import QRCode from 'qrcode';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Printer, QrCode, CheckCircle2, AlertCircle, Copy, Check } from 'lucide-react';
import { maskPatientName } from '@/lib/pii';

interface AuditData {
    id: number;
    uuid: string;
    hn: string;
    vn?: string | null;
    an?: string | null;
    patient_name: string;
    visit_date?: string | null;
    discharge_date?: string | null;
    department?: string | null;
    ward_name?: string | null;
    doctor_name?: string | null;
    audit_type: 'opd' | 'ipd';
    status: string;
    accuracy_percentage: number;
    auditor?: { name: string } | null;
    audited_at?: string | null;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    audit: AuditData;
}

export default function ChartStickerModal({ open, onOpenChange, audit }: Props) {
    const [qrDataUrl, setQrDataUrl] = useState<string>('');
    const [size, setSize] = useState<'80x50' | '50x30' | 'slip'>('80x50');
    const [copied, setCopied] = useState(false);
    const printAreaRef = useRef<HTMLDivElement>(null);

    const scanUrl = `${window.location.origin}/mra2/chart/${audit.uuid}`;

    useEffect(() => {
        if (open && audit.uuid) {
            QRCode.toDataURL(scanUrl, {
                width: 280,
                margin: 1,
                color: {
                    dark: '#0f172a',
                    light: '#ffffff',
                },
                errorCorrectionLevel: 'M',
            })
                .then((url) => setQrDataUrl(url))
                .catch((err) => console.error('Failed to generate QR code', err));
        }
    }, [open, audit.uuid, scanUrl]);

    const handlePrint = () => {
        window.print();
    };

    const handleCopyLink = () => {
        navigator.clipboard.writeText(scanUrl);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    const isPassed = Number(audit.accuracy_percentage) >= 70;
    const scoreText = audit.status === 'pending' ? 'รอตรวจ' : `${Number(audit.accuracy_percentage).toFixed(1)}%`;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2 text-xl font-bold">
                        <QrCode className="h-6 w-6 text-emerald-600" />
                        สติกเกอร์ QR Code ติดเวชระเบียน (Chart Sticker)
                    </DialogTitle>
                    <DialogDescription>
                        พิมพ์สติกเกอร์สำหรับติดหน้าแฟ้มเวชระเบียน เพื่อให้แพทย์และเจ้าหน้าที่สแกนดูผลการตรวจผ่านมือถือได้ทันที
                    </DialogDescription>
                </DialogHeader>

                {/* Size Selector */}
                <div className="flex flex-wrap items-center gap-2 border-y py-2.5">
                    <span className="text-xs font-medium text-slate-500">เลือกขนาดสติกเกอร์:</span>
                    <Button
                        type="button"
                        size="sm"
                        variant={size === '80x50' ? 'default' : 'outline'}
                        className={size === '80x50' ? 'bg-emerald-600 hover:bg-emerald-700' : ''}
                        onClick={() => setSize('80x50')}
                    >
                        80 x 50 มม. (มาตรฐานหน้าแฟ้ม)
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={size === '50x30' ? 'default' : 'outline'}
                        className={size === '50x30' ? 'bg-emerald-600 hover:bg-emerald-700' : ''}
                        onClick={() => setSize('50x30')}
                    >
                        50 x 30 มม. (สันแฟ้ม)
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant={size === 'slip' ? 'default' : 'outline'}
                        className={size === 'slip' ? 'bg-emerald-600 hover:bg-emerald-700' : ''}
                        onClick={() => setSize('slip')}
                    >
                        ใบสรุปผลขนาด A5 (Slip)
                    </Button>
                </div>

                {/* Preview Box */}
                <div className="flex justify-center bg-slate-100 p-6 rounded-lg overflow-x-auto">
                    <div
                        ref={printAreaRef}
                        id="mra-printable-sticker"
                        className={`bg-white text-slate-900 border-2 border-slate-800 shadow-sm transition-all duration-200 select-none ${
                            size === '80x50'
                                ? 'w-[360px] p-3 rounded-md'
                                : size === '50x30'
                                ? 'w-[280px] p-2 rounded-sm'
                                : 'w-[480px] p-5 rounded-lg'
                        }`}
                    >
                        {/* Header */}
                        <div className="flex items-center justify-between border-b pb-1.5 mb-2">
                            <div>
                                <div className="text-[11px] font-bold tracking-tight text-slate-900 leading-none">
                                    โรงพยาบาลค่ายสุรสิงหนาท
                                </div>
                                <div className="text-[9px] font-semibold text-emerald-700 uppercase mt-0.5">
                                    MRA 2 AUDIT CERTIFIED (เกณฑ์ 2563)
                                </div>
                            </div>
                            <span
                                className={`text-[10px] font-bold px-1.5 py-0.5 rounded ${
                                    audit.audit_type === 'ipd'
                                        ? 'bg-purple-100 text-purple-800'
                                        : 'bg-blue-100 text-blue-800'
                                }`}
                            >
                                {audit.audit_type.toUpperCase()}
                            </span>
                        </div>

                        {/* Content Body */}
                        <div className="flex items-center gap-3">
                            {/* QR Code */}
                            <div className="flex-shrink-0 text-center">
                                {qrDataUrl ? (
                                    <img
                                        src={qrDataUrl}
                                        alt="QR Code"
                                        className={size === '50x30' ? 'w-16 h-16' : 'w-24 h-24'}
                                    />
                                ) : (
                                    <div className="w-20 h-20 bg-slate-200 animate-pulse" />
                                )}
                                <div className="text-[8px] text-slate-500 font-mono mt-0.5">สแกนดูผล</div>
                            </div>

                            {/* Patient Info */}
                            <div className="flex-1 min-w-0 text-left space-y-0.5">
                                <div className="text-xs font-bold truncate text-slate-900">
                                    {maskPatientName(audit.patient_name)}
                                </div>
                                <div className="text-[11px] font-semibold font-mono text-slate-800">
                                    HN: {audit.hn}
                                    {audit.an ? ` • AN: ${audit.an}` : audit.vn ? ` • VN: ${audit.vn}` : ''}
                                </div>
                                <div className="text-[10px] text-slate-600 truncate">
                                    {audit.department || audit.ward_name || 'แผนกผู้ป่วย'}
                                </div>
                                <div className="text-[10px] text-slate-500">
                                    วันที่: {audit.visit_date || '-'}
                                </div>

                                {/* Score Pill */}
                                <div className="pt-1 flex items-center gap-1.5">
                                    <span
                                        className={`inline-flex items-center gap-1 text-[10px] font-bold px-1.5 py-0.5 rounded ${
                                            isPassed
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-rose-100 text-rose-800'
                                        }`}
                                    >
                                        {isPassed ? (
                                            <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                                        ) : (
                                            <AlertCircle className="w-3 h-3 text-rose-600" />
                                        )}
                                        คะแนน: {scoreText}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Footer on slip/standard */}
                        {size !== '50x30' && (
                            <div className="mt-2 pt-1 border-t text-[8px] text-slate-400 flex justify-between items-center font-mono">
                                <span>ผู้ตรวจ: {audit.auditor?.name || 'เวชระเบียน'}</span>
                                <span>Surasinghanat MRA2</span>
                            </div>
                        )}
                    </div>
                </div>

                {/* Direct Link bar */}
                <div className="flex items-center gap-2 bg-slate-50 border rounded-md p-2 text-xs">
                    <span className="text-slate-500 flex-shrink-0">ลิงก์ประวัติ:</span>
                    <input
                        type="text"
                        readOnly
                        value={scanUrl}
                        className="bg-transparent border-0 font-mono text-xs w-full text-slate-700 outline-none select-all"
                    />
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        className="h-7 px-2 text-xs gap-1"
                        onClick={handleCopyLink}
                    >
                        {copied ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                        {copied ? 'คัดลอกแล้ว' : 'คัดลอก'}
                    </Button>
                </div>

                <DialogFooter className="flex sm:justify-between items-center gap-2">
                    <div className="text-xs text-slate-500">
                        * ปรับขนาดกระดาษในหน้าต่างพิมพ์ตามขนาดสติกเกอร์ที่เลือก
                    </div>
                    <div className="flex items-center gap-2">
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            ปิด
                        </Button>
                        <Button
                            type="button"
                            onClick={handlePrint}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                        >
                            <Printer className="w-4 h-4" />
                            พิมพ์สติกเกอร์
                        </Button>
                    </div>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
