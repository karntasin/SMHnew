import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Edit,
    Printer,
    CheckCircle2,
    XCircle,
    MinusCircle,
    QrCode,
    Sparkles,
    User,
    Calendar,
    ArrowLeft,
    Share2,
    AlertTriangle,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName, maskCid } from '@/lib/pii';
import { QualityPage, Panel, StatusPill } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import ChartStickerModal from './ChartStickerModal';

interface Criteria {
    id: number;
    code: string;
    name: string;
    max_score: number;
    is_bonus: boolean;
    is_deduction: boolean;
}

interface Category {
    id: number;
    code: string;
    name: string;
    criteria: Criteria[];
}

interface AuditDetail {
    id: number;
    mra2_criteria_id: number;
    result: 'pass' | 'fail' | 'na' | 'pending';
    obtained_score: number;
    auditor_comment?: string | null;
    criteria?: Criteria;
}

interface Audit {
    id: number;
    uuid: string;
    vn: string | null;
    an: string | null;
    hn: string;
    cid?: string | null;
    patient_name: string;
    birthdate?: string | null;
    visit_date: string | null;
    discharge_date?: string | null;
    department: string | null;
    ward_name: string | null;
    doctor_name: string | null;
    chief_complaint: string | null;
    pdx: string | null;
    status: 'pending' | 'in_progress' | 'audited' | 'corrected';
    audit_type: 'opd' | 'ipd';
    audit_target: string;
    total_score: number;
    total_max_score: number;
    accuracy_percentage: number;
    summary_notes?: string | null;
    auditor?: { name: string } | null;
    audited_at?: string | null;
    details: AuditDetail[];
}

interface Props {
    audit: Audit;
    categories: Category[];
    qrCodeUrl: string;
}

export default function Mra2Show({ audit, categories, qrCodeUrl }: Props) {
    const [stickerOpen, setStickerOpen] = useState(false);

    const score = Number(audit.accuracy_percentage);
    const isPassed = score >= 70;

    // Filter failed items
    const failedItems = audit.details.filter((d) => d.result === 'fail');

    return (
        <QualityPage
            tone="emerald"
            icon={CheckCircle2}
            badge={`MRA 2 Audit Report · ${audit.audit_type.toUpperCase()}`}
            title={`ผลการตรวจประเมินเวชระเบียน: ${maskPatientName(audit.patient_name)}`}
            subtitle={`HN: ${audit.hn} ${audit.an ? `• AN: ${audit.an}` : audit.vn ? `• VN: ${audit.vn}` : ''} • ตรวจเมื่อ: ${audit.audited_at || '-'}`}
            breadcrumbs={mra2Breadcrumbs({ title: 'รายละเอียดการตรวจ', href: route('mra2.show', audit.id) })}
            subNav={<Mra2SubNav active="mra2.index" />}
        >
            <div className="space-y-6">
                {/* Header Profile & Score Card */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Patient & Case Card */}
                    <div className="lg:col-span-2 bg-white rounded-2xl border p-6 shadow-sm flex flex-col justify-between">
                        <div>
                            <div className="flex items-center justify-between pb-3 border-b mb-4">
                                <div className="flex items-center gap-2.5">
                                    <span
                                        className={cn(
                                            'text-xs font-bold px-2.5 py-1 rounded-full uppercase',
                                            audit.audit_type === 'ipd'
                                                ? 'bg-purple-100 text-purple-800'
                                                : 'bg-blue-100 text-blue-800'
                                        )}
                                    >
                                        {audit.audit_type.toUpperCase()}
                                    </span>
                                    <StatusPill
                                        status={
                                            audit.status === 'audited'
                                                ? 'success'
                                                : audit.status === 'in_progress'
                                                ? 'warning'
                                                : 'slate'
                                        }
                                        label={
                                            audit.status === 'audited'
                                                ? 'ตรวจสมบูรณ์แล้ว'
                                                : audit.status === 'in_progress'
                                                ? 'กำลังตรวจ'
                                                : 'รอตรวจ'
                                        }
                                    />
                                </div>
                                <div className="text-xs text-slate-400 font-mono">
                                    UUID: {audit.uuid.substring(0, 8)}...
                                </div>
                            </div>

                            <div className="flex items-start gap-4">
                                <div className="w-14 h-14 rounded-2xl bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-xl flex-shrink-0">
                                    <User className="w-7 h-7" />
                                </div>
                                <div className="space-y-1">
                                    <h2 className="text-xl font-bold text-slate-900">
                                        {maskPatientName(audit.patient_name)}
                                    </h2>
                                    <div className="text-xs text-slate-600 font-mono flex flex-wrap gap-x-4 gap-y-1">
                                        <span>HN: <strong className="text-slate-900">{audit.hn}</strong></span>
                                        {audit.an && <span>AN: <strong className="text-slate-900">{audit.an}</strong></span>}
                                        {audit.vn && <span>VN: <strong className="text-slate-900">{audit.vn}</strong></span>}
                                        {audit.cid && <span>CID: {maskCid(audit.cid)}</span>}
                                    </div>
                                    <div className="text-xs text-slate-500 pt-1">
                                        แผนก/วอร์ด: <strong className="text-slate-700">{audit.ward_name || audit.department || '-'}</strong> •{' '}
                                        แพทย์: <strong className="text-slate-700">{audit.doctor_name || '-'}</strong>
                                    </div>
                                    {audit.pdx && (
                                        <div className="text-xs text-emerald-700 font-semibold font-mono">
                                            การวินิจฉัยหลัก (PDX): {audit.pdx}
                                        </div>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Audit Meta Footer */}
                        <div className="mt-6 pt-4 border-t flex flex-wrap items-center justify-between text-xs text-slate-500 gap-2">
                            <div>
                                ผู้ตรวจ: <strong className="text-slate-700">{audit.auditor?.name || 'ไม่ระบุ'}</strong>
                                {audit.audited_at && <span className="ml-2">({audit.audited_at})</span>}
                            </div>
                            <div className="flex items-center gap-2">
                                <Link href={route('mra2.audit', audit.id)}>
                                    <Button size="sm" variant="outline" className="gap-1.5 h-8 text-xs">
                                        <Edit className="w-3.5 h-3.5" />
                                        แก้ไข/ตรวจประเมินต่อ
                                    </Button>
                                </Link>
                                <Button
                                    size="sm"
                                    onClick={() => setStickerOpen(true)}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5 h-8 text-xs"
                                >
                                    <QrCode className="w-3.5 h-3.5" />
                                    พิมพ์สติกเกอร์ QR Code
                                </Button>
                            </div>
                        </div>
                    </div>

                    {/* Score & QR Sticker Promo Card */}
                    <div className="bg-gradient-to-br from-emerald-500 to-teal-700 text-white rounded-2xl p-6 shadow-md flex flex-col justify-between">
                        <div>
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold uppercase tracking-wider text-emerald-100">
                                    ผลการประเมินคุณภาพ
                                </span>
                                <span className="text-xs bg-white/20 px-2 py-0.5 rounded-full font-bold">
                                    {audit.audit_target.toUpperCase()}
                                </span>
                            </div>

                            <div className="mt-4 text-center">
                                <div className="text-5xl font-black tracking-tight">{score.toFixed(1)}%</div>
                                <div className="text-sm font-semibold text-emerald-100 mt-1">
                                    {score >= 90 ? 'ระดับดีเยี่ยม (Grade A)' : score >= 80 ? 'ระดับดี (Grade B)' : score >= 70 ? 'ผ่านเกณฑ์ (Grade C)' : 'ต้องปรับปรุง (Grade D)'}
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-2 mt-6 text-center text-xs">
                                <div className="bg-white/10 rounded-lg p-2">
                                    <div className="text-emerald-200">คะแนนที่ได้</div>
                                    <div className="font-bold text-base mt-0.5">{audit.total_score}</div>
                                </div>
                                <div className="bg-white/10 rounded-lg p-2">
                                    <div className="text-emerald-200">คะแนนเต็ม</div>
                                    <div className="font-bold text-base mt-0.5">{audit.total_max_score}</div>
                                </div>
                            </div>
                        </div>

                        <div className="mt-4 pt-4 border-t border-white/20 flex items-center justify-between text-xs">
                            <span className="text-emerald-100">ติดสติกเกอร์แฟ้มเวชระเบียน</span>
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => setStickerOpen(true)}
                                className="h-7 text-xs gap-1 font-bold bg-white text-emerald-900 hover:bg-emerald-50"
                            >
                                <Printer className="w-3.5 h-3.5" />
                                พิมพ์สติกเกอร์
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Deficiencies Found (ข้อบกพร่องที่ต้องปรับปรุง) */}
                {failedItems.length > 0 && (
                    <Panel
                        title={`ข้อบกพร่องที่ตรวจพบ (${failedItems.length} รายการ)`}
                    >
                        <div className="p-4 space-y-2">
                            {failedItems.map((item, idx) => (
                                <div
                                    key={item.id}
                                    className="p-3 bg-rose-50 border border-rose-200 rounded-lg text-xs flex items-start gap-3"
                                >
                                    <div className="w-5 h-5 rounded-full bg-rose-200 text-rose-800 flex items-center justify-center font-bold text-[11px] flex-shrink-0 mt-0.5">
                                        {idx + 1}
                                    </div>
                                    <div className="flex-1">
                                        <div className="font-bold text-rose-900">
                                            {item.criteria?.name || 'เกณฑ์การประเมิน'}
                                        </div>
                                        {item.auditor_comment && (
                                            <div className="text-rose-700 mt-1 font-medium bg-white/70 p-2 rounded border border-rose-100">
                                                ข้อเสนอแนะ: {item.auditor_comment}
                                            </div>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </Panel>
                )}

                {/* Categories Breakdown */}
                <Panel title="สรุปคะแนนแยกตามหมวดการประเมิน">
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 p-5">
                        {categories.map((cat, idx) => {
                            const regularCritIds = cat.criteria.filter((c) => !c.is_bonus && !c.is_deduction).map((c) => c.id);
                            const bonusCritIds = cat.criteria.filter((c) => c.is_bonus).map((c) => c.id);

                            const regularDetails = audit.details.filter(
                                (d) => regularCritIds.includes(d.mra2_criteria_id) && d.result !== 'na'
                            );
                            const passed = regularDetails.filter((d) => d.result === 'pass').length;
                            const total = regularDetails.length;
                            const bonusPassed = audit.details.filter(
                                (d) => bonusCritIds.includes(d.mra2_criteria_id) && d.result === 'pass'
                            ).length;
                            const catPct = total > 0 ? Math.min(100, Math.round(((passed + bonusPassed) / total) * 100)) : 100;

                            return (
                                <div
                                    key={cat.id}
                                    className="p-4 border rounded-xl bg-slate-50/60 hover:bg-slate-50 transition-all flex flex-col justify-between"
                                >
                                    <div>
                                        <div className="flex items-center justify-between mb-2">
                                            <span className="text-xs font-bold text-slate-800 truncate">
                                                {idx + 1}. {cat.name}
                                            </span>
                                            <span
                                                className={cn(
                                                    'text-xs font-bold px-2 py-0.5 rounded',
                                                    catPct >= 80
                                                        ? 'bg-emerald-100 text-emerald-800'
                                                        : catPct >= 70
                                                        ? 'bg-amber-100 text-amber-800'
                                                        : 'bg-rose-100 text-rose-800'
                                                )}
                                            >
                                                {catPct}%
                                            </span>
                                        </div>
                                        <div className="text-xs text-slate-500 flex items-center gap-1.5 flex-wrap">
                                            <span>ผ่าน {passed} จาก {total} ข้อ</span>
                                            {bonusPassed > 0 && (
                                                <span className="bg-purple-100 text-purple-800 text-[10px] font-bold px-1.5 py-0.5 rounded">
                                                    +{bonusPassed} โบนัส
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <div className="mt-3 w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                        <div
                                            className={cn(
                                                'h-full rounded-full',
                                                catPct >= 80 ? 'bg-emerald-600' : catPct >= 70 ? 'bg-amber-500' : 'bg-rose-500'
                                            )}
                                            style={{ width: `${catPct}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </Panel>

                {/* Overall Summary Notes */}
                {audit.summary_notes && (
                    <Panel title="ข้อคิดเห็นภาพรวมของผู้ตรวจประเมิน">
                        <div className="p-4 text-xs text-slate-700 bg-slate-50 rounded-lg">
                            {audit.summary_notes}
                        </div>
                    </Panel>
                )}
            </div>

            {/* Sticker Modal */}
            <ChartStickerModal
                open={stickerOpen}
                onOpenChange={setStickerOpen}
                audit={audit}
            />
        </QualityPage>
    );
}
