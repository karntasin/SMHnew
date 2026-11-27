import React, { useState } from 'react';
import { router, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Layers,
    Calendar,
    Search,
    CheckCircle2,
    Clock,
    ArrowRight,
    Shuffle,
    Eye,
    Filter,
    FileText,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { QualityPage, Panel, EmptyState, qualityInput } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';

interface CaseItem {
    an?: string | null;
    vn?: string | null;
    hn: string;
    patient_name: string;
    birthdate?: string | null;
    visit_date?: string | null;
    discharge_date?: string | null;
    department?: string | null;
    doctor_name?: string | null;
    audit_type: 'opd' | 'ipd';
    is_audited: boolean;
    audit_id?: number | null;
}

interface Ward {
    code: string;
    name: string;
}

interface Props {
    cases: CaseItem[];
    wards: Ward[];
    filters: {
        audit_type: 'opd' | 'ipd';
        date_from?: string;
        date_to?: string;
        ward?: string;
        search?: string;
    };
    error?: string;
}

export default function Mra2Queue({ cases, wards, filters, error }: Props) {
    const [auditType, setAuditType] = useState<'opd' | 'ipd'>(filters.audit_type || 'ipd');
    const [dateFrom, setDateFrom] = useState(filters.date_from || '');
    const [dateTo, setDateTo] = useState(filters.date_to || '');
    const [ward, setWard] = useState(filters.ward || '');
    const [searchQuery, setSearchQuery] = useState(filters.search || '');
    const [highlightIndex, setHighlightIndex] = useState<number | null>(null);

    const handleApplyFilter = () => {
        router.get(
            route('mra2.queue'),
            {
                audit_type: auditType,
                date_from: dateFrom,
                date_to: dateTo,
                ward: ward || undefined,
                search: searchQuery.trim() || undefined,
            },
            { preserveState: true }
        );
    };

    const handleStartAudit = (c: CaseItem) => {
        router.post(route('mra2.store'), {
            hn: c.hn,
            vn: c.vn,
            an: c.an,
            audit_type: c.audit_type,
            audit_target: 'internal',
        });
    };

    // Random sampling assistant
    const handleRandomSample = () => {
        const unAudited = cases
            .map((c, idx) => ({ c, idx }))
            .filter((item) => !item.c.is_audited);

        if (unAudited.length > 0) {
            const randomItem = unAudited[Math.floor(Math.random() * unAudited.length)];
            setHighlightIndex(randomItem.idx);
            const el = document.getElementById(`case-row-${randomItem.idx}`);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    };

    const auditedCount = cases.filter((c) => c.is_audited).length;
    const pendingCount = cases.length - auditedCount;

    return (
        <QualityPage
            tone="emerald"
            icon={Layers}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="คิวรอตรวจเวชระเบียนจาก HOSxP (MRA 2 Queue)"
            subtitle="ดึงรายชื่อผู้ป่วยที่จำหน่ายล่าสุด (IPD) หรือมารับบริการ (OPD) พร้อมระบบสุ่มเลือกแฟ้ม (Random Sampling)"
            breadcrumbs={mra2Breadcrumbs({ title: 'คิวตรวจ HOSxP', href: route('mra2.queue') })}
            subNav={<Mra2SubNav active="mra2.queue" />}
        >
            {/* Filter Panel */}
            <Panel title="ดึงข้อมูลผู้ป่วยอัตโนมัติจากระบบ HOSxP">
                <div className="p-4 grid grid-cols-1 md:grid-cols-4 lg:grid-cols-5 gap-3 bg-slate-50/70 border-b">
                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">ประเภทการตรวจ</label>
                        <Select
                            value={auditType}
                            onValueChange={(val: any) => {
                                setAuditType(val);
                            }}
                        >
                            <SelectTrigger className="h-9 text-xs bg-white">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="ipd">ผู้ป่วยใน (IPD Discharged)</SelectItem>
                                <SelectItem value="opd">ผู้ป่วยนอก (OPD Completed)</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">
                            {auditType === 'ipd' ? 'วันที่จำหน่าย (ตั้งแต่)' : 'วันที่รับบริการ (ตั้งแต่)'}
                        </label>
                        <input
                            type="date"
                            value={dateFrom}
                            onChange={(e) => setDateFrom(e.target.value)}
                            className={cn(qualityInput, 'h-9 text-xs')}
                        />
                    </div>

                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">ถึงวันที่</label>
                        <input
                            type="date"
                            value={dateTo}
                            onChange={(e) => setDateTo(e.target.value)}
                            className={cn(qualityInput, 'h-9 text-xs')}
                        />
                    </div>

                    {auditType === 'ipd' && (
                        <div>
                            <label className="block text-xs font-semibold text-slate-600 mb-1">หอผู้ป่วย (Ward)</label>
                            <Select value={ward || 'all'} onValueChange={(val) => setWard(val === 'all' ? '' : val)}>
                                <SelectTrigger className="h-9 text-xs bg-white">
                                    <SelectValue placeholder="ทุกหอผู้ป่วย" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">ทุกหอผู้ป่วย</SelectItem>
                                    {wards.map((w) => (
                                        <SelectItem key={w.code} value={w.code}>
                                            {w.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div>
                        <label className="block text-xs font-semibold text-slate-600 mb-1">ค้นหาชื่อ / HN / AN</label>
                        <input
                            type="text"
                            placeholder="ระบุชื่อหรือ HN..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && handleApplyFilter()}
                            className={cn(qualityInput, 'h-9 text-xs')}
                        />
                    </div>

                    <div className="flex items-end gap-2">
                        <Button
                            type="button"
                            size="sm"
                            onClick={handleApplyFilter}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white h-9 px-4 gap-1.5 flex-1"
                        >
                            <Filter className="w-3.5 h-3.5" />
                            ดึงข้อมูล
                        </Button>
                        {cases.length > 0 && pendingCount > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={handleRandomSample}
                                className="h-9 px-3 gap-1 border-purple-300 text-purple-700 hover:bg-purple-50"
                                title="สุ่มเลือกเคสที่ยังไม่ตรวจตามเกณฑ์ HA"
                            >
                                <Shuffle className="w-3.5 h-3.5" />
                                สุ่มเคส
                            </Button>
                        )}
                    </div>
                </div>

                {/* Queue Summary */}
                <div className="px-5 py-2.5 bg-white border-b flex flex-wrap items-center justify-between text-xs text-slate-600">
                    <div className="flex items-center gap-4">
                        <span>
                            พบรายการในคิว: <strong className="text-slate-900">{cases.length}</strong> แฟ้ม
                        </span>
                        <span className="flex items-center gap-1 text-emerald-700 font-semibold">
                            <CheckCircle2 className="w-3.5 h-3.5" />
                            ตรวจแล้ว: {auditedCount}
                        </span>
                        <span className="flex items-center gap-1 text-amber-700 font-semibold">
                            <Clock className="w-3.5 h-3.5" />
                            ยังไม่ได้ตรวจ: {pendingCount}
                        </span>
                    </div>
                    <div className="text-[11px] text-slate-400">
                        * ดึงข้อมูลผู้ป่วยที่สิ้นสุดการรักษาจาก HOSxP โดยตรง
                    </div>
                </div>

                {/* Case List Table */}
                <div className="overflow-x-auto">
                    {cases.length === 0 ? (
                        <EmptyState
                            icon={Layers}
                            title="ไม่พบเคสในคิวตรวจ"
                            description={error || 'ลองเปลี่ยนช่วงวันที่หรือเลือกหอผู้ป่วยอื่นเพื่อดึงข้อมูล'}
                        />
                    ) : (
                        <table className="w-full text-left text-xs text-slate-600">
                            <thead className="bg-slate-100/70 text-slate-700 font-semibold uppercase tracking-wider border-b">
                                <tr>
                                    <th className="px-4 py-3">ผู้ป่วย / HN</th>
                                    <th className="px-3 py-3">AN / VN</th>
                                    <th className="px-3 py-3">วันที่ Admit</th>
                                    <th className="px-3 py-3">วันที่ จำหน่าย</th>
                                    <th className="px-3 py-3">หอผู้ป่วย / แผนก</th>
                                    <th className="px-3 py-3">แพทย์เจ้าของไข้</th>
                                    <th className="px-3 py-3 text-center">สถานะ</th>
                                    <th className="px-4 py-3 text-right">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {cases.map((c, idx) => {
                                    const isHighlighted = highlightIndex === idx;
                                    return (
                                        <tr
                                            id={`case-row-${idx}`}
                                            key={`${c.an || c.vn}-${idx}`}
                                            className={cn(
                                                'transition-colors',
                                                isHighlighted
                                                    ? 'bg-purple-100/80 ring-2 ring-purple-500'
                                                    : c.is_audited
                                                    ? 'bg-slate-50/50 hover:bg-slate-100/60'
                                                    : 'hover:bg-emerald-50/40'
                                            )}
                                        >
                                            <td className="px-4 py-3">
                                                <div className="font-bold text-slate-800">
                                                    {maskPatientName(c.patient_name)}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    HN: {c.hn}
                                                </div>
                                            </td>
                                            <td className="px-3 py-3 font-mono text-[11px] text-slate-700">
                                                {c.an ? `AN: ${c.an}` : c.vn ? `VN: ${c.vn}` : '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600">
                                                {c.visit_date || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600">
                                                {c.discharge_date || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[150px]">
                                                {c.department || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[140px]">
                                                {c.doctor_name || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-center">
                                                {c.is_audited ? (
                                                    <span className="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-800 bg-emerald-100 px-2 py-0.5 rounded-full">
                                                        <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                                                        ตรวจแล้ว
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-[11px] font-medium text-slate-600 bg-slate-100 px-2 py-0.5 rounded-full">
                                                        <Clock className="w-3 h-3 text-slate-400" />
                                                        รอตรวจ
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                {c.is_audited && c.audit_id ? (
                                                    <Link href={route('mra2.show', c.audit_id)}>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 text-xs gap-1 border-slate-300"
                                                        >
                                                            <Eye className="w-3.5 h-3.5" />
                                                            ดูผล
                                                        </Button>
                                                    </Link>
                                                ) : (
                                                    <Button
                                                        size="sm"
                                                        onClick={() => handleStartAudit(c)}
                                                        className="h-7 text-xs bg-emerald-600 hover:bg-emerald-700 text-white gap-1"
                                                    >
                                                        <ArrowRight className="w-3.5 h-3.5" />
                                                        ตรวจเคสนี้
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </div>
            </Panel>
        </QualityPage>
    );
}
