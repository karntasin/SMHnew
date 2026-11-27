import React from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    XCircle,
    AlertCircle,
    FileText,
    Calendar,
    User,
    Clock,
    ShieldCheck,
    ArrowRight,
    QrCode,
    Sparkles,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { Button } from '@/components/ui/button';

interface Criteria {
    id: number;
    code: string;
    name: string;
    audit_guide?: string | null;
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
    auditor_comment?: string | null;
    criteria?: Criteria;
}

interface Audit {
    id: number;
    uuid: string;
    vn: string | null;
    an: string | null;
    hn: string;
    patient_name: string;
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
    failedItems: AuditDetail[];
    qualityGrade: {
        grade: string;
        label: string;
        color: string;
    };
}

export default function ChartScanView({ audit, categories, failedItems, qualityGrade }: Props) {
    const score = Number(audit.accuracy_percentage);
    const isPassed = score >= 70;

    return (
        <div className="min-h-screen bg-slate-100 text-slate-800 pb-12">
            <Head title={`ประวัติการตรวจเวชระเบียน: ${maskPatientName(audit.patient_name)}`} />

            {/* Mobile Header */}
            <header className="bg-slate-900 text-white px-4 py-4 sticky top-0 z-30 shadow-md">
                <div className="max-w-md mx-auto flex items-center justify-between">
                    <div>
                        <div className="text-xs uppercase tracking-wider font-semibold text-emerald-400">
                            โรงพยาบาลค่ายสุรสิงหนาท
                        </div>
                        <div className="text-sm font-bold flex items-center gap-1.5 mt-0.5">
                            <ShieldCheck className="w-4 h-4 text-emerald-400" />
                            ประวัติการตรวจประเมินเวชระเบียน (MRA 2)
                        </div>
                    </div>
                    <span
                        className={cn(
                            'text-[10px] font-black px-2 py-0.5 rounded uppercase',
                            audit.audit_type === 'ipd'
                                ? 'bg-purple-500/20 text-purple-300 border border-purple-500/30'
                                : 'bg-blue-500/20 text-blue-300 border border-blue-500/30'
                        )}
                    >
                        {audit.audit_type}
                    </span>
                </div>
            </header>

            <main className="max-w-md mx-auto p-4 space-y-4">
                {/* Result Hero Card */}
                <div
                    className={cn(
                        'rounded-2xl p-6 text-white text-center shadow-lg transition-all',
                        isPassed
                            ? 'bg-gradient-to-br from-emerald-600 to-teal-800'
                            : 'bg-gradient-to-br from-rose-600 to-amber-700'
                    )}
                >
                    <div className="inline-flex items-center gap-1 px-3 py-1 rounded-full bg-white/20 text-xs font-bold mb-3 backdrop-blur-sm">
                        {isPassed ? (
                            <CheckCircle2 className="w-3.5 h-3.5" />
                        ) : (
                            <AlertCircle className="w-3.5 h-3.5" />
                        )}
                        {isPassed ? 'ผ่านเกณฑ์มาตรฐานความสมบูรณ์' : 'ต้องปรับปรุงแก้ไขข้อมูล'}
                    </div>

                    <div className="text-5xl font-black tracking-tight">{score.toFixed(1)}%</div>
                    <div className="text-sm font-semibold text-white/90 mt-1">
                        เกรด {qualityGrade.grade} • {qualityGrade.label}
                    </div>

                    <div className="grid grid-cols-2 gap-2 mt-5 text-xs text-white/90">
                        <div className="bg-black/15 rounded-xl p-2.5 backdrop-blur-sm">
                            <div className="text-[10px] uppercase text-white/70">ผู้ตรวจประเมิน</div>
                            <div className="font-bold truncate mt-0.5">
                                {audit.auditor?.name || 'คณะกรรมการ MTC'}
                            </div>
                        </div>
                        <div className="bg-black/15 rounded-xl p-2.5 backdrop-blur-sm">
                            <div className="text-[10px] uppercase text-white/70">วันที่ตรวจ</div>
                            <div className="font-bold truncate mt-0.5">
                                {audit.audited_at ? audit.audited_at.split(' ')[0] : 'ยังไม่ระบุ'}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Patient Summary Card */}
                <div className="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 space-y-3">
                    <div className="flex items-center gap-3 pb-3 border-b">
                        <div className="w-10 h-10 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold">
                            <User className="w-5 h-5" />
                        </div>
                        <div>
                            <div className="font-bold text-slate-900 text-sm">
                                {maskPatientName(audit.patient_name)}
                            </div>
                            <div className="text-xs font-mono text-slate-500">
                                HN: <strong>{audit.hn}</strong>
                                {audit.an ? ` • AN: ${audit.an}` : audit.vn ? ` • VN: ${audit.vn}` : ''}
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-2 gap-2 text-xs text-slate-600">
                        <div>
                            <span className="text-slate-400 block text-[10px]">แผนก / วอร์ด:</span>
                            <span className="font-semibold text-slate-800 truncate block">
                                {audit.ward_name || audit.department || '-'}
                            </span>
                        </div>
                        <div>
                            <span className="text-slate-400 block text-[10px]">แพทย์ผู้ดูแล:</span>
                            <span className="font-semibold text-slate-800 truncate block">
                                {audit.doctor_name || '-'}
                            </span>
                        </div>
                        <div>
                            <span className="text-slate-400 block text-[10px]">วันที่รับบริการ:</span>
                            <span className="font-semibold text-slate-800">
                                {audit.visit_date || '-'}
                            </span>
                        </div>
                        {audit.discharge_date && (
                            <div>
                                <span className="text-slate-400 block text-[10px]">วันที่จำหน่าย:</span>
                                <span className="font-semibold text-slate-800">
                                    {audit.discharge_date}
                                </span>
                            </div>
                        )}
                    </div>

                    {audit.pdx && (
                        <div className="pt-2 border-t text-xs">
                            <span className="text-slate-400 block text-[10px]">การวินิจฉัยหลัก (PDX):</span>
                            <span className="font-bold font-mono text-emerald-800">{audit.pdx}</span>
                        </div>
                    )}
                </div>

                {/* Deficiencies Found Section */}
                {failedItems.length > 0 ? (
                    <div className="bg-white rounded-2xl p-5 shadow-sm border border-rose-200 space-y-3">
                        <div className="flex items-center gap-2 text-rose-700 font-bold text-sm">
                            <XCircle className="w-4 h-4 flex-shrink-0" />
                            ข้อบกพร่องที่ตรวจพบ ({failedItems.length} ข้อ)
                        </div>
                        <p className="text-xs text-slate-500">
                            กรุณาตรวจสอบและปรับปรุงการบันทึกข้อมูลในระบบ HOSxP ตามคำแนะนำ:
                        </p>

                        <div className="space-y-2 pt-1">
                            {failedItems.map((item, idx) => (
                                <div
                                    key={item.id}
                                    className="p-3 bg-rose-50/70 border border-rose-100 rounded-xl text-xs space-y-1"
                                >
                                    <div className="font-bold text-slate-900 flex items-start gap-1.5">
                                        <span className="text-rose-600 font-mono">{idx + 1}.</span>
                                        <span>{item.criteria?.name}</span>
                                    </div>
                                    {item.auditor_comment && (
                                        <div className="text-rose-800 bg-white/80 p-2 rounded-lg border border-rose-200/50 font-medium text-[11px] mt-1">
                                            ข้อเสนอแนะ: {item.auditor_comment}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    </div>
                ) : (
                    <div className="bg-white rounded-2xl p-5 shadow-sm border border-emerald-200 text-center space-y-2">
                        <div className="w-12 h-12 bg-emerald-100 text-emerald-700 rounded-full flex items-center justify-center mx-auto">
                            <CheckCircle2 className="w-6 h-6" />
                        </div>
                        <div className="font-bold text-slate-900 text-sm">เวชระเบียนสมบูรณ์ครบถ้วน</div>
                        <p className="text-xs text-slate-500">
                            ไม่พบข้อบกพร่องตามเกณฑ์การตรวจประเมินคุณภาพปี 2563
                        </p>
                    </div>
                )}

                {/* Summary Notes */}
                {audit.summary_notes && (
                    <div className="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 space-y-1.5 text-xs">
                        <div className="font-bold text-slate-800">บันทึกข้อเสนอแนะจากผู้ตรวจ:</div>
                        <p className="text-slate-600 bg-slate-50 p-3 rounded-xl border">
                            {audit.summary_notes}
                        </p>
                    </div>
                )}

                {/* Categories Breakdown */}
                <div className="bg-white rounded-2xl p-5 shadow-sm border border-slate-200 space-y-3">
                    <div className="font-bold text-slate-900 text-sm">สรุปคะแนนรายหมวดการประเมิน</div>
                    <div className="space-y-2">
                        {categories.map((cat, idx) => {
                            const critIds = cat.criteria.map((c) => c.id);
                            const details = audit.details.filter((d) => critIds.includes(d.mra2_criteria_id));
                            const passed = details.filter((d) => d.result === 'pass').length;
                            const total = details.filter((d) => d.result !== 'na').length;
                            const pct = total > 0 ? Math.round((passed / total) * 100) : 100;

                            return (
                                <div key={cat.id} className="p-2.5 bg-slate-50 rounded-xl text-xs space-y-1">
                                    <div className="flex items-center justify-between">
                                        <span className="font-medium text-slate-700 truncate pr-2">
                                            {idx + 1}. {cat.name}
                                        </span>
                                        <span
                                            className={cn(
                                                'font-bold text-[11px] px-1.5 py-0.5 rounded',
                                                pct >= 80
                                                    ? 'bg-emerald-100 text-emerald-800'
                                                    : pct >= 70
                                                    ? 'bg-amber-100 text-amber-800'
                                                    : 'bg-rose-100 text-rose-800'
                                            )}
                                        >
                                            {pct}%
                                        </span>
                                    </div>
                                    <div className="w-full bg-slate-200 h-1 rounded-full overflow-hidden">
                                        <div
                                            className={cn(
                                                'h-full rounded-full',
                                                pct >= 80 ? 'bg-emerald-600' : pct >= 70 ? 'bg-amber-500' : 'bg-rose-500'
                                            )}
                                            style={{ width: `${pct}%` }}
                                        />
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>

                {/* Login / Full Management Button */}
                <div className="pt-2 text-center">
                    <Link href={route('mra2.show', audit.id)}>
                        <Button className="w-full bg-slate-900 hover:bg-slate-800 text-white rounded-xl h-11 text-xs font-bold gap-2 shadow-sm">
                            เข้าสู่ระบบเพื่อแก้ไขหรือตรวจซ้ำ
                            <ArrowRight className="w-4 h-4" />
                        </Button>
                    </Link>
                    <div className="text-[11px] text-slate-400 mt-2">
                        ระบบบริหารงานคุณภาพ โรงพยาบาลค่ายสุรสิงหนาท
                    </div>
                </div>
            </main>
        </div>
    );
}
