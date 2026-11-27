import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import {
    FolderCheck,
    FolderOpen,
    FileText,
    CheckCircle2,
    XCircle,
    BarChart3,
    Target,
    ChevronDown,
    ChevronUp,
    Search,
    ExternalLink,
    AlertTriangle,
    Layers,
    Eye,
    Printer,
    Download,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { StatCard, StatusPill, EmptyState } from '@/components/quality/quality-ui';
import { formatThaiDateFromIso } from '@/components/ui/thai-date-picker';
import type { AuditCase, AuditsSummary } from './Reports';

interface AuditsDetailSectionProps {
    audits: AuditCase[];
    summary?: AuditsSummary;
    targetLabel: string;
    activeChannel: 'all' | 'opd' | 'ipd';
}

export default function AuditsDetailSection({
    audits,
    summary,
    targetLabel,
    activeChannel,
}: AuditsDetailSectionProps) {
    const [searchQuery, setSearchQuery] = useState('');
    const [resultFilter, setResultFilter] = useState<'all' | 'pass' | 'fail'>('all');
    const [typeFilter, setTypeFilter] = useState<'all' | 'opd' | 'ipd'>('all');
    const [sortBy, setSortBy] = useState<
        'visit_date_desc' | 'visit_date_asc' | 'score_desc' | 'score_asc' | 'hn_asc'
    >('visit_date_desc');
    const [expandedIds, setExpandedIds] = useState<Set<number>>(new Set());
    const [currentPage, setCurrentPage] = useState(1);
    const [perPage, setPerPage] = useState<number>(20);

    const toggleExpand = (id: number) => {
        setExpandedIds((prev) => {
            const next = new Set(prev);
            if (next.has(id)) next.delete(id);
            else next.add(id);
            return next;
        });
    };

    const expandAll = (list: AuditCase[]) => {
        setExpandedIds(new Set(list.map((a) => a.id)));
    };

    const collapseAll = () => {
        setExpandedIds(new Set());
    };

    const filteredAudits = useMemo(() => {
        let list = [...audits];

        if (resultFilter === 'pass') {
            list = list.filter((a) => a.is_passed);
        } else if (resultFilter === 'fail') {
            list = list.filter((a) => !a.is_passed);
        }

        if (typeFilter !== 'all') {
            list = list.filter((a) => a.audit_type === typeFilter);
        }

        if (searchQuery.trim()) {
            const q = searchQuery.toLowerCase().trim();
            list = list.filter(
                (a) =>
                    (a.hn && a.hn.toLowerCase().includes(q)) ||
                    (a.vn && a.vn.toLowerCase().includes(q)) ||
                    (a.an && a.an.toLowerCase().includes(q)) ||
                    (a.patient_name && a.patient_name.toLowerCase().includes(q)) ||
                    (a.department && a.department.toLowerCase().includes(q)) ||
                    (a.doctor_name && a.doctor_name.toLowerCase().includes(q)) ||
                    (a.pdx && a.pdx.toLowerCase().includes(q)) ||
                    (a.pdx_icd10 && a.pdx_icd10.toLowerCase().includes(q)) ||
                    (a.auditor_name && a.auditor_name.toLowerCase().includes(q)),
            );
        }

        list.sort((a, b) => {
            if (sortBy === 'visit_date_desc') {
                return (b.visit_date || '').localeCompare(a.visit_date || '') || b.id - a.id;
            }
            if (sortBy === 'visit_date_asc') {
                return (a.visit_date || '').localeCompare(b.visit_date || '') || a.id - b.id;
            }
            if (sortBy === 'score_desc') {
                return b.accuracy_percentage - a.accuracy_percentage;
            }
            if (sortBy === 'score_asc') {
                return a.accuracy_percentage - b.accuracy_percentage;
            }
            if (sortBy === 'hn_asc') {
                return a.hn.localeCompare(b.hn);
            }
            return 0;
        });

        return list;
    }, [audits, resultFilter, typeFilter, searchQuery, sortBy]);

    const filteredStats = useMemo(() => {
        const total = filteredAudits.length;
        const passed = filteredAudits.filter((a) => a.is_passed).length;
        const failed = total - passed;
        const passRate = total > 0 ? ((passed / total) * 100).toFixed(1) : '0.0';
        const avgAcc =
            total > 0
                ? (
                      filteredAudits.reduce((acc, a) => acc + a.accuracy_percentage, 0) /
                      total
                  ).toFixed(1)
                : '0.0';
        const sumObtained = filteredAudits.reduce((acc, a) => acc + a.total_obtained_score, 0);
        const sumMax = filteredAudits.reduce((acc, a) => acc + a.total_max_score, 0);
        return { total, passed, failed, passRate, avgAcc, sumObtained, sumMax };
    }, [filteredAudits]);

    const totalPages = perPage === -1 ? 1 : Math.ceil(filteredAudits.length / perPage);
    const paginatedAudits = useMemo(() => {
        if (perPage === -1) return filteredAudits;
        const start = (currentPage - 1) * perPage;
        return filteredAudits.slice(start, start + perPage);
    }, [filteredAudits, currentPage, perPage]);

    const targetBadge = (target?: string | null) => {
        if (target === 'internal') {
            return (
                <StatusPill
                    label="ตรวจสอบภายใน"
                    className="border-indigo-200 bg-indigo-50 text-indigo-700 text-[10px]"
                />
            );
        }
        if (target === 'rta') {
            return (
                <StatusPill
                    label="ส่ง ทบ."
                    className="border-emerald-200 bg-emerald-50 text-emerald-700 text-[10px]"
                />
            );
        }
        return (
            <StatusPill
                label="ทั่วไป"
                className="border-slate-200 bg-slate-50 text-slate-600 text-[10px]"
            />
        );
    };

    return (
        <section className="space-y-4 rounded-[1.75rem] border border-indigo-200 bg-gradient-to-br from-indigo-50/60 via-white to-white p-4 shadow-sm sm:p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <div className="flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-white shadow-sm">
                        <FolderCheck className="h-6 w-6" />
                    </div>
                    <div>
                        <div className="flex items-center gap-2">
                            <h2 className="text-xl font-bold text-slate-900">
                                รายงานผลการตรวจรายแฟ้ม (รายละเอียดทุกแฟ้มพร้อมสรุปผล)
                            </h2>
                            <StatusPill
                                label={`${filteredAudits.length} แฟ้ม`}
                                className="border-indigo-200 bg-indigo-50 text-indigo-800 font-semibold text-xs"
                            />
                        </div>
                        <p className="text-sm text-slate-500">
                            แสดงรายละเอียดผลตรวจประเมินรายเวชระเบียนทุกแฟ้มในงวดที่เลือก พร้อมคะแนนรายหมวดและข้อที่ตรวจไม่ผ่าน
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2 print:hidden">
                    {expandedIds.size > 0 ? (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={collapseAll}
                            className="rounded-xl text-xs text-slate-600 hover:text-slate-900"
                        >
                            <ChevronUp className="mr-1 h-3.5 w-3.5" />
                            ยุบรายละเอียดทั้งหมด
                        </Button>
                    ) : (
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => expandAll(filteredAudits)}
                            disabled={filteredAudits.length === 0}
                            className="rounded-xl text-xs text-slate-600 hover:text-slate-900"
                        >
                            <ChevronDown className="mr-1 h-3.5 w-3.5" />
                            ขยายรายละเอียดทั้งหมด
                        </Button>
                    )}
                </div>
            </div>

            {/* Summary KPI Cards for Audited Files */}
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <StatCard
                    label="แฟ้มที่ตรวจทั้งหมด"
                    value={`${filteredStats.total} แฟ้ม`}
                    sub={activeChannel === 'all' ? 'OPD + IPD' : activeChannel.toUpperCase()}
                    icon={FileText}
                    tone="indigo"
                />
                <StatCard
                    label="ผ่านเกณฑ์ (≥80%)"
                    value={`${filteredStats.passed} แฟ้ม`}
                    sub={`คิดเป็น ${filteredStats.passRate}%`}
                    icon={CheckCircle2}
                    tone="emerald"
                />
                <StatCard
                    label="ไม่ผ่านเกณฑ์ (<80%)"
                    value={`${filteredStats.failed} แฟ้ม`}
                    sub={
                        filteredStats.total > 0
                            ? `คิดเป็น ${(100 - Number(filteredStats.passRate)).toFixed(1)}%`
                            : undefined
                    }
                    icon={XCircle}
                    tone={filteredStats.failed > 0 ? 'rose' : 'slate'}
                />
                <StatCard
                    label="ความถูกต้องเฉลี่ยทุกแฟ้ม"
                    value={`${filteredStats.avgAcc}%`}
                    sub="เป้าหมาย ≥80%"
                    icon={BarChart3}
                    tone={
                        Number(filteredStats.avgAcc) >= 80
                            ? 'emerald'
                            : Number(filteredStats.avgAcc) >= 70
                              ? 'amber'
                              : 'rose'
                    }
                />
                <StatCard
                    label="คะแนนรวม / คะแนนเต็ม"
                    value={`${filteredStats.sumObtained.toFixed(0)} / ${filteredStats.sumMax.toFixed(0)}`}
                    sub="รวมคะแนนทุกแฟ้มที่ตรวจ"
                    icon={Target}
                    tone="violet"
                />
            </div>

            {/* Toolbar: Search, Filters, Sorting */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/90 p-3 shadow-xs print:hidden">
                <div className="flex flex-1 flex-wrap items-center gap-2">
                    <div className="relative min-w-[240px] flex-1 max-w-sm">
                        <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                        <input
                            type="text"
                            placeholder="ค้นหา HN, VN, AN, ชื่อผู้ป่วย, แผนก, แพทย์, PDX, ผู้ตรวจ..."
                            value={searchQuery}
                            onChange={(e) => {
                                setSearchQuery(e.target.value);
                                setCurrentPage(1);
                            }}
                            className="h-9 w-full rounded-xl border border-slate-200 pl-9 pr-3 text-xs focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>

                    <div className="flex items-center gap-1 border-l border-slate-200 pl-2">
                        <span className="text-xs text-slate-500 font-medium mr-1">ผล:</span>
                        {(
                            [
                                ['all', 'ทั้งหมด'],
                                ['pass', 'ผ่านเกณฑ์ (≥80%)'],
                                ['fail', 'ไม่ผ่านเกณฑ์'],
                            ] as const
                        ).map(([val, label]) => (
                            <Button
                                key={val}
                                type="button"
                                size="sm"
                                variant={resultFilter === val ? 'default' : 'ghost'}
                                className={cn(
                                    'h-8 rounded-lg px-2.5 text-xs',
                                    resultFilter === val &&
                                        val === 'pass' &&
                                        'bg-emerald-600 hover:bg-emerald-700 text-white',
                                    resultFilter === val &&
                                        val === 'fail' &&
                                        'bg-rose-600 hover:bg-rose-700 text-white',
                                    resultFilter === val && val === 'all' && 'bg-slate-800 text-white',
                                )}
                                onClick={() => {
                                    setResultFilter(val);
                                    setCurrentPage(1);
                                }}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>

                    {activeChannel === 'all' && (
                        <div className="flex items-center gap-1 border-l border-slate-200 pl-2">
                            <span className="text-xs text-slate-500 font-medium mr-1">ช่องทาง:</span>
                            {(
                                [
                                    ['all', 'ทั้งหมด'],
                                    ['opd', 'OPD'],
                                    ['ipd', 'IPD'],
                                ] as const
                            ).map(([val, label]) => (
                                <Button
                                    key={val}
                                    type="button"
                                    size="sm"
                                    variant={typeFilter === val ? 'default' : 'ghost'}
                                    className={cn(
                                        'h-8 rounded-lg px-2.5 text-xs',
                                        typeFilter === val &&
                                            'bg-indigo-600 text-white hover:bg-indigo-700',
                                    )}
                                    onClick={() => {
                                        setTypeFilter(val);
                                        setCurrentPage(1);
                                    }}
                                >
                                    {label}
                                </Button>
                            ))}
                        </div>
                    )}
                </div>

                <div className="flex items-center gap-2">
                    <span className="text-xs text-slate-500">เรียงตาม:</span>
                    <select
                        value={sortBy}
                        onChange={(e) => setSortBy(e.target.value as any)}
                        className="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700 focus:border-indigo-500 focus:outline-none"
                    >
                        <option value="visit_date_desc">วันที่รับบริการ (ใหม่ไปเก่า)</option>
                        <option value="visit_date_asc">วันที่รับบริการ (เก่าไปใหม่)</option>
                        <option value="score_desc">คะแนนความถูกต้อง (มากไปน้อย)</option>
                        <option value="score_asc">คะแนนความถูกต้อง (น้อยไปมาก)</option>
                        <option value="hn_asc">รหัส HN (ก-ฮ)</option>
                    </select>

                    <select
                        value={perPage}
                        onChange={(e) => {
                            setPerPage(Number(e.target.value));
                            setCurrentPage(1);
                        }}
                        className="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-700 focus:border-indigo-500 focus:outline-none"
                    >
                        <option value={10}>10 / หน้า</option>
                        <option value={20}>20 / หน้า</option>
                        <option value={50}>50 / หน้า</option>
                        <option value={100}>100 / หน้า</option>
                        <option value={-1}>แสดงทั้งหมด</option>
                    </select>
                </div>
            </div>

            {/* Main Table */}
            {filteredAudits.length === 0 ? (
                <EmptyState
                    icon={FolderOpen}
                    title="ไม่พบรายการแฟ้มเวชระเบียนที่ตรวจ"
                    description={
                        searchQuery || resultFilter !== 'all' || typeFilter !== 'all'
                            ? 'ไม่พบข้อมูลที่ตรงตามเงื่อนไขการค้นหา/ตัวกรอง กรุณาลองปรับเงื่อนไข'
                            : 'ยังไม่มีข้อมูลการตรวจเวชระเบียนที่เสร็จสมบูรณ์ในช่วงเวลานี้'
                    }
                />
            ) : (
                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-slate-200 bg-slate-50/90 text-slate-600 font-semibold">
                                <tr>
                                    <th className="w-10 px-2 py-3 text-center print:hidden"></th>
                                    <th className="w-12 px-2 py-3 text-center">#</th>
                                    <th className="min-w-[100px] px-3 py-3">วันที่รับบริการ</th>
                                    <th className="min-w-[130px] px-3 py-3">เลขที่แฟ้ม (HN / VN-AN)</th>
                                    <th className="min-w-[160px] px-3 py-3">ผู้ป่วย / สิทธิ</th>
                                    <th className="min-w-[150px] px-3 py-3">แผนก / แพทย์</th>
                                    <th className="min-w-[180px] px-3 py-3">การวินิจฉัย (PDX)</th>
                                    <th className="w-24 px-2 py-3 text-center">ช่องทาง / เป้าหมาย</th>
                                    <th className="w-24 px-2 py-3 text-right">คะแนน (ได้/เต็ม)</th>
                                    <th className="w-32 px-3 py-3 text-center">ความถูกต้อง (%)</th>
                                    <th className="w-28 px-2 py-3 text-center">ผลการตรวจ</th>
                                    <th className="min-w-[110px] px-3 py-3">ผู้ตรวจ</th>
                                    <th className="w-20 px-3 py-3 text-right print:hidden"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-slate-700">
                                {paginatedAudits.map((item, index) => {
                                    const rowNum =
                                        perPage === -1
                                            ? index + 1
                                            : (currentPage - 1) * perPage + index + 1;
                                    const isExpanded = expandedIds.has(item.id);

                                    return (
                                        <React.Fragment key={item.id}>
                                            <tr
                                                className={cn(
                                                    'transition-colors hover:bg-slate-50/80 cursor-pointer',
                                                    isExpanded && 'bg-indigo-50/40 hover:bg-indigo-50/60',
                                                    !item.is_passed && 'hover:bg-rose-50/30',
                                                )}
                                                onClick={() => toggleExpand(item.id)}
                                            >
                                                <td className="px-2 py-2.5 text-center print:hidden">
                                                    <button
                                                        type="button"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            toggleExpand(item.id);
                                                        }}
                                                        className="flex h-6 w-6 items-center justify-center rounded-md border border-slate-200 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                                                    >
                                                        {isExpanded ? (
                                                            <ChevronUp className="h-3.5 w-3.5" />
                                                        ) : (
                                                            <ChevronDown className="h-3.5 w-3.5" />
                                                        )}
                                                    </button>
                                                </td>
                                                <td className="px-2 py-2.5 text-center text-slate-500 font-mono">
                                                    {rowNum}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium text-slate-800">
                                                        {item.visit_date
                                                            ? formatThaiDateFromIso(item.visit_date)
                                                            : '-'}
                                                    </div>
                                                    {item.visit_time && (
                                                        <div className="text-[10px] text-slate-400 font-mono">
                                                            เวลา {item.visit_time} น.
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-mono font-bold text-indigo-700">
                                                        HN: {item.hn}
                                                    </div>
                                                    <div className="font-mono text-[11px] text-slate-500">
                                                        {item.audit_type === 'ipd'
                                                            ? `AN: ${item.an || '-'}`
                                                            : `VN: ${item.vn || '-'}`}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium text-slate-900">
                                                        {maskPatientName(item.patient_name)}
                                                    </div>
                                                    {item.pttype_name && (
                                                        <div
                                                            className="text-[11px] text-slate-500 truncate max-w-[180px]"
                                                            title={item.pttype_name}
                                                        >
                                                            {item.pttype_name}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="font-medium text-slate-800">
                                                        {item.department || '-'}
                                                    </div>
                                                    <div className="text-[11px] text-slate-500">
                                                        {item.doctor_name || 'ไม่ระบุแพทย์'}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div
                                                        className="font-medium text-slate-900 max-w-[220px] truncate"
                                                        title={item.pdx || ''}
                                                    >
                                                        {item.pdx || '-'}
                                                    </div>
                                                    {item.pdx_icd10 && (
                                                        <span className="inline-block rounded-md bg-indigo-50 px-1.5 py-0.5 font-mono text-[10px] font-bold text-indigo-700 border border-indigo-200/60">
                                                            {item.pdx_icd10}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-2 py-2.5 text-center">
                                                    <div className="flex flex-col items-center gap-1">
                                                        <StatusPill
                                                            label={item.audit_type.toUpperCase()}
                                                            className={cn(
                                                                'font-bold text-[10px] px-2 py-0.5',
                                                                item.audit_type === 'ipd'
                                                                    ? 'border-violet-200 bg-violet-50 text-violet-700'
                                                                    : 'border-emerald-200 bg-emerald-50 text-emerald-700',
                                                            )}
                                                        />
                                                        {targetBadge(item.audit_target)}
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2.5 text-right font-mono">
                                                    <div className="font-bold text-slate-900">
                                                        {item.total_obtained_score} / {item.total_max_score}
                                                    </div>
                                                    <div className="text-[10px] text-slate-400">
                                                        ถูก {item.correct_items}/{item.total_items} ข้อ
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <Progress
                                                            value={item.accuracy_percentage}
                                                            className={cn(
                                                                'h-2 flex-1',
                                                                item.accuracy_percentage >= 80
                                                                    ? '[&>div]:bg-emerald-500'
                                                                    : item.accuracy_percentage >= 70
                                                                      ? '[&>div]:bg-amber-500'
                                                                      : '[&>div]:bg-rose-500',
                                                            )}
                                                        />
                                                        <span
                                                            className={cn(
                                                                'font-mono font-bold text-xs w-11 text-right',
                                                                item.accuracy_percentage >= 80
                                                                    ? 'text-emerald-600'
                                                                    : item.accuracy_percentage >= 70
                                                                      ? 'text-amber-600'
                                                                      : 'text-rose-600',
                                                            )}
                                                        >
                                                            {item.accuracy_percentage}%
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2.5 text-center">
                                                    {item.is_passed ? (
                                                        <StatusPill
                                                            label="ผ่านเกณฑ์"
                                                            className="border-emerald-200 bg-emerald-50 text-emerald-700 font-semibold text-[11px]"
                                                        />
                                                    ) : (
                                                        <StatusPill
                                                            label="ไม่ผ่านเกณฑ์"
                                                            className="border-rose-200 bg-rose-50 text-rose-700 font-semibold text-[11px]"
                                                        />
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="text-slate-800 text-[11px]">
                                                        {item.auditor_name}
                                                    </div>
                                                    {item.audited_at && (
                                                        <div className="text-[10px] text-slate-400">
                                                            ตรวจ {item.audited_at.split(' ')[0]}
                                                        </div>
                                                    )}
                                                </td>
                                                <td
                                                    className="px-3 py-2.5 text-right print:hidden"
                                                    onClick={(e) => e.stopPropagation()}
                                                >
                                                    <div className="flex items-center justify-end gap-1">
                                                        <Link
                                                            href={`/mra/${item.id}`}
                                                            title="เปิดดูผลตรวจฉบับเต็ม"
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 w-7 p-0 rounded-lg text-slate-500 hover:text-indigo-600 hover:bg-indigo-50"
                                                            >
                                                                <Eye className="h-3.5 w-3.5" />
                                                            </Button>
                                                        </Link>
                                                        <a
                                                            href={`/mra/${item.id}/export-pdf`}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            title="พิมพ์ PDF ผลตรวจแฟ้มนี้"
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 w-7 p-0 rounded-lg text-slate-500 hover:text-emerald-600 hover:bg-emerald-50"
                                                            >
                                                                <Printer className="h-3.5 w-3.5" />
                                                            </Button>
                                                        </a>
                                                    </div>
                                                </td>
                                            </tr>

                                            {/* Expanded Detailed Breakdown */}
                                            {isExpanded && (
                                                <tr className="bg-slate-50/70 border-b border-indigo-100">
                                                    <td colSpan={13} className="p-4 sm:p-5">
                                                        <div className="space-y-4 rounded-xl border border-indigo-100 bg-white p-4 shadow-2xs">
                                                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                                                                <div className="flex items-center gap-2">
                                                                    <span className="font-bold text-slate-900 text-sm">
                                                                        รายละเอียดผลตรวจแฟ้ม: HN {item.hn} (
                                                                        {maskPatientName(item.patient_name)})
                                                                    </span>
                                                                    <StatusPill
                                                                        label={`คะแนนรวม ${item.total_obtained_score} / ${item.total_max_score} (${item.accuracy_percentage}%)`}
                                                                        className={cn(
                                                                            'font-mono text-xs',
                                                                            item.is_passed
                                                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800 font-bold'
                                                                                : 'border-rose-200 bg-rose-50 text-rose-800 font-bold',
                                                                        )}
                                                                    />
                                                                </div>

                                                                <div className="flex items-center gap-2">
                                                                    <Link href={`/mra/${item.id}`}>
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 rounded-lg text-xs border-indigo-200 text-indigo-700 hover:bg-indigo-50"
                                                                        >
                                                                            <ExternalLink className="mr-1 h-3 w-3" />
                                                                            เปิดหน้าตรวจฉบับเต็ม #{item.id}
                                                                        </Button>
                                                                    </Link>
                                                                    <a
                                                                        href={`/mra/${item.id}/export-pdf`}
                                                                        target="_blank"
                                                                        rel="noreferrer"
                                                                    >
                                                                        <Button
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 rounded-lg text-xs border-emerald-200 text-emerald-700 hover:bg-emerald-50"
                                                                        >
                                                                            <Download className="mr-1 h-3 w-3" />
                                                                            ส่งออก PDF แฟ้มนี้
                                                                        </Button>
                                                                    </a>
                                                                </div>
                                                            </div>

                                                            {/* Additional Medical Context if present */}
                                                            {(item.chief_complaint || item.summary_notes) && (
                                                                <div className="grid grid-cols-1 md:grid-cols-2 gap-3 bg-slate-50/80 p-3 rounded-xl border border-slate-100 text-xs">
                                                                    {item.chief_complaint && (
                                                                        <div>
                                                                            <span className="font-semibold text-slate-700">
                                                                                อาการสำคัญ (CC):{' '}
                                                                            </span>
                                                                            <span className="text-slate-600">
                                                                                {item.chief_complaint}
                                                                            </span>
                                                                        </div>
                                                                    )}
                                                                    {item.summary_notes && (
                                                                        <div>
                                                                            <span className="font-semibold text-slate-700">
                                                                                บันทึกสรุปของผู้ตรวจ:{' '}
                                                                            </span>
                                                                            <span className="text-slate-600">
                                                                                {item.summary_notes}
                                                                            </span>
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            )}

                                                            {/* Category Score Breakdown */}
                                                            <div>
                                                                <div className="text-xs font-bold text-slate-700 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                                                                    <Layers className="h-3.5 w-3.5 text-indigo-600" />
                                                                    สรุปคะแนนแยกตามหมวด ({item.category_scores.length} หมวด)
                                                                </div>
                                                                <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2">
                                                                    {item.category_scores.map((cat) => {
                                                                        const acc = cat.accuracy;
                                                                        const isNa = acc === null;
                                                                        return (
                                                                            <div
                                                                                key={cat.category_id}
                                                                                className={cn(
                                                                                    'rounded-xl border p-2 text-xs transition-all',
                                                                                    isNa
                                                                                        ? 'border-slate-200 bg-slate-50 text-slate-400'
                                                                                        : acc >= 80
                                                                                          ? 'border-emerald-200 bg-emerald-50/50 text-emerald-900'
                                                                                          : acc >= 70
                                                                                            ? 'border-amber-200 bg-amber-50/50 text-amber-900'
                                                                                            : 'border-rose-200 bg-rose-50/50 text-rose-900',
                                                                                )}
                                                                            >
                                                                                <div className="flex items-center justify-between font-mono text-[10px] font-bold">
                                                                                    <span>{cat.code}</span>
                                                                                    <span>
                                                                                        {isNa ? 'N/A' : `${acc}%`}
                                                                                    </span>
                                                                                </div>
                                                                                <div
                                                                                    className="truncate font-medium text-[11px] mt-0.5"
                                                                                    title={cat.name}
                                                                                >
                                                                                    {cat.name}
                                                                                </div>
                                                                                <div className="mt-1 flex items-center justify-between text-[10px] text-slate-500 font-mono">
                                                                                    <span>
                                                                                        {cat.obtained_score}/
                                                                                        {cat.max_score} คะแนน
                                                                                    </span>
                                                                                    {cat.fail_count > 0 && (
                                                                                        <span className="text-rose-600 font-bold">
                                                                                            ตก {cat.fail_count}
                                                                                        </span>
                                                                                    )}
                                                                                </div>
                                                                            </div>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </div>

                                                            {/* Failed Criteria in this chart */}
                                                            <div>
                                                                <div className="text-xs font-bold text-slate-700 uppercase tracking-wide mb-2 flex items-center gap-1.5">
                                                                    <AlertTriangle className="h-3.5 w-3.5 text-rose-600" />
                                                                    เกณฑ์ที่ไม่ผ่านในแฟ้มนี้ ({item.failed_items.length} รายการ)
                                                                </div>

                                                                {item.failed_items.length === 0 ? (
                                                                    <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-3 text-xs text-emerald-800 flex items-center gap-2 font-medium">
                                                                        <CheckCircle2 className="h-4 w-4 text-emerald-600 shrink-0" />
                                                                        <span>
                                                                            แฟ้มนี้ผ่านการประเมินครบทุกเกณฑ์ที่กำหนด (ไม่พบข้อผิดพลาด)
                                                                        </span>
                                                                    </div>
                                                                ) : (
                                                                    <div className="space-y-2">
                                                                        {item.failed_items.map((fail, fIdx) => (
                                                                            <div
                                                                                key={`${fail.criteria_id}-${fIdx}`}
                                                                                className="rounded-xl border border-rose-200 bg-rose-50/40 p-3 text-xs transition-colors hover:bg-rose-50/70"
                                                                            >
                                                                                <div className="flex flex-wrap items-center justify-between gap-1">
                                                                                    <div className="flex items-center gap-2">
                                                                                        <span className="rounded-md bg-rose-100 px-2 py-0.5 font-mono text-[10px] font-bold text-rose-800 border border-rose-200">
                                                                                            {fail.code}
                                                                                        </span>
                                                                                        <span className="font-semibold text-rose-950">
                                                                                            {fail.name}
                                                                                        </span>
                                                                                        <span className="text-[11px] text-slate-500">
                                                                                            ({fail.category_name})
                                                                                        </span>
                                                                                    </div>
                                                                                    <div className="font-mono text-xs text-rose-700 font-semibold">
                                                                                        คะแนนที่เสีย: -{fail.max_score}
                                                                                    </div>
                                                                                </div>

                                                                                {fail.hosxp_value && (
                                                                                    <div className="mt-1.5 text-[11px] text-slate-600">
                                                                                        <span className="font-medium text-slate-700">
                                                                                            ข้อมูลที่พบในระบบ:{' '}
                                                                                        </span>
                                                                                        <span className="font-mono bg-white/80 px-1 py-0.5 rounded border border-slate-200">
                                                                                            {fail.hosxp_value}
                                                                                        </span>
                                                                                    </div>
                                                                                )}

                                                                                {fail.comment && (
                                                                                    <div className="mt-1 text-[11px] text-rose-800">
                                                                                        <span className="font-medium">
                                                                                            ข้อคิดเห็นผู้ตรวจ:{' '}
                                                                                        </span>
                                                                                        <span>{fail.comment}</span>
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            )}
                                        </React.Fragment>
                                    );
                                })}
                            </tbody>
                            <tfoot className="border-t-2 border-slate-300 bg-slate-100/90 font-bold text-slate-800">
                                <tr>
                                    <td colSpan={7} className="px-4 py-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span>
                                                สรุปผลรวมที่แสดงทั้งหมด ({filteredStats.total} แฟ้ม | ผ่านเกณฑ์{' '}
                                                {filteredStats.passed} แฟ้ม | ไม่ผ่านเกณฑ์{' '}
                                                {filteredStats.failed} แฟ้ม)
                                            </span>
                                            <span className="text-xs text-slate-500 font-normal">
                                                อัตราผ่าน: {filteredStats.passRate}%
                                            </span>
                                        </div>
                                    </td>
                                    <td className="px-2 py-3 text-center">
                                        <span className="text-xs font-mono">{filteredStats.total} ราย</span>
                                    </td>
                                    <td className="px-2 py-3 text-right font-mono text-xs">
                                        {filteredStats.sumObtained.toFixed(1)} /{' '}
                                        {filteredStats.sumMax.toFixed(1)}
                                    </td>
                                    <td className="px-3 py-3 text-center">
                                        <span
                                            className={cn(
                                                'font-mono text-sm font-bold',
                                                Number(filteredStats.avgAcc) >= 80
                                                    ? 'text-emerald-700'
                                                    : 'text-rose-700',
                                            )}
                                        >
                                            {filteredStats.avgAcc}%
                                        </span>
                                    </td>
                                    <td className="px-2 py-3 text-center">
                                        <StatusPill
                                            label={
                                                Number(filteredStats.avgAcc) >= 80
                                                    ? 'ผ่านรวม'
                                                    : 'ไม่ผ่าน'
                                            }
                                            className={cn(
                                                'font-bold text-xs',
                                                Number(filteredStats.avgAcc) >= 80
                                                    ? 'border-emerald-300 bg-emerald-100 text-emerald-800'
                                                    : 'border-rose-300 bg-rose-100 text-rose-800',
                                            )}
                                        />
                                    </td>
                                    <td colSpan={2} className="px-3 py-3"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {/* Pagination Bar */}
                    {perPage !== -1 && totalPages > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 print:hidden">
                            <div>
                                แสดง {(currentPage - 1) * perPage + 1} -{' '}
                                {Math.min(currentPage * perPage, filteredAudits.length)} จาก{' '}
                                <span className="font-bold text-slate-900">{filteredAudits.length}</span> แฟ้ม
                            </div>
                            <div className="flex items-center gap-1">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={currentPage === 1}
                                    onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                                    className="h-8 rounded-lg text-xs"
                                >
                                    ก่อนหน้า
                                </Button>
                                <div className="px-2 text-xs font-semibold text-slate-700">
                                    หน้า {currentPage} จาก {totalPages}
                                </div>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={currentPage >= totalPages}
                                    onClick={() => setCurrentPage((p) => Math.min(totalPages, p + 1))}
                                    className="h-8 rounded-lg text-xs"
                                >
                                    ถัดไป
                                </Button>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </section>
    );
}
