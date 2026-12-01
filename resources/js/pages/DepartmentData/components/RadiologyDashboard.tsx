import React, { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Activity,
    ArrowUpDown,
    BarChart3,
    Building2,
    CheckCircle2,
    Clock3,
    FileDown,
    FileSpreadsheet,
    Layers,
    Receipt,
    Scan,
    Search,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { cn } from '@/lib/utils';

export interface XrayServiceFeeRow {
    code: string;
    name: string;
    unit?: string;
    billcode?: string;
    orders: number;
    visits: number;
    qty: number;
    opd_qty: number;
    ipd_qty: number;
    unit_price: number;
    master_price?: number;
    opd_revenue: number;
    ipd_revenue: number;
    revenue: number;
    share_pct: number;
}

export interface XrayPaymentStatusRow {
    code: string;
    name: string;
    total: number;
    qty: number;
    revenue: number;
    share_pct: number;
}

export interface XrayRightRow {
    code: string;
    name: string;
    visits: number;
    orders?: number;
    qty?: number;
    opd_revenue?: number;
    ipd_revenue?: number;
    revenue: number;
    share_pct?: number;
}

export interface XrayRankRow {
    code: string;
    name: string;
    total: number;
    revenue?: number;
}

export interface XrayTrendRow {
    date: string;
    label: string;
    visits: number;
    patients: number;
    revenue?: number;
}

export interface XraySummary {
    visits: number;
    patients: number;
    revenue: number;
    avg_revenue: number;
    male: number;
    female: number;
    unknown_sex: number;
    orders?: number;
    exams?: number;
    opd?: number;
    ipd?: number;
    confirmed?: number;
    pending?: number;
    read_film?: number;
    avg_tat_minutes?: number;
    opd_revenue?: number;
    ipd_revenue?: number;
    xray_report_revenue?: number;
    direct_charge_revenue?: number;
    total_qty?: number;
    fee_items_count?: number;
    fee_orders?: number;
}

interface Props {
    departmentColor: string;
    sections: Record<string, string>;
    summary: XraySummary;
    serviceFees: XrayServiceFeeRow[];
    paymentStatus: XrayPaymentStatusRow[];
    rights: XrayRightRow[];
    trend: XrayTrendRow[];
    items: XrayRankRow[];
    groups: XrayRankRow[];
    departments: XrayRankRow[];
    hourly: { hour: string; visits: number }[];
    sectionPdf: (section: string) => string;
    excelHref: string;
}

type ViewTab = 'all' | 'finance' | 'operations';
type FeeScope = 'all' | 'opd' | 'ipd';
type SortKey = 'revenue' | 'qty' | 'unit_price' | 'opd_revenue' | 'ipd_revenue';

const PIE_COLORS = ['#6366f1', '#0ea5e9', '#14b8a6', '#f59e0b', '#f43f5e', '#8b5cf6', '#84cc16', '#06b6d4'];

const formatNum = (n: number, digits = 0) =>
    Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: digits, maximumFractionDigits: digits });

function SectionShell({
    id,
    title,
    description,
    pdfHref,
    excelHref,
    extraAction,
    children,
}: {
    id: string;
    title: string;
    description: string;
    pdfHref: string;
    excelHref?: string;
    extraAction?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <section
            id={id}
            className="scroll-mt-6 rounded-[2rem] border border-slate-200/80 bg-white/95 p-5 shadow-xl shadow-slate-900/5 backdrop-blur md:p-6"
        >
            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 className="text-lg font-bold text-slate-800">{title}</h2>
                    <p className="text-sm text-slate-500">{description}</p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {extraAction}
                    {excelHref ? (
                        <a href={excelHref}>
                            <Button
                                type="button"
                                variant="outline"
                                className="rounded-xl border-emerald-200 text-emerald-700 hover:bg-emerald-50"
                            >
                                <FileSpreadsheet className="mr-2 h-4 w-4" />
                                Excel
                            </Button>
                        </a>
                    ) : null}
                    <a href={pdfHref} target="_blank" rel="noreferrer">
                        <Button type="button" variant="outline" className="rounded-xl border-sky-200 text-sky-800 hover:bg-sky-50">
                            <FileDown className="mr-2 h-4 w-4" />
                            PDF หัวข้อนี้
                        </Button>
                    </a>
                </div>
            </div>
            {children}
        </section>
    );
}

function RankBars({
    rows,
    valueLabel,
    accentColor,
    showRevenue = false,
}: {
    rows: XrayRankRow[];
    valueLabel: string;
    accentColor: string;
    showRevenue?: boolean;
}) {
    if (rows.length === 0) {
        return <p className="text-sm text-slate-500">ไม่มีข้อมูลในช่วงที่เลือก</p>;
    }

    const max = Math.max(...rows.map((r) => r.total), 1);

    return (
        <div className="space-y-2.5">
            {rows.map((row, idx) => (
                <div key={`${row.code}-${row.name}-${idx}`} className="rounded-2xl border border-slate-100 bg-slate-50/70 px-4 py-3">
                    <div className="mb-1.5 flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <div className="flex items-center gap-2">
                                <span className="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-[11px] font-bold text-indigo-700">
                                    {idx + 1}
                                </span>
                                <span className="truncate text-sm font-semibold text-slate-800">{row.name}</span>
                            </div>
                            {row.code && row.code !== row.name ? (
                                <div className="ml-7 text-xs text-slate-500">รหัส {row.code}</div>
                            ) : null}
                        </div>
                        <div className="shrink-0 text-right">
                            <div className="text-base font-bold text-indigo-800 tabular-nums">{formatNum(row.total)}</div>
                            <div className="text-[11px] text-slate-500">{valueLabel}</div>
                        </div>
                    </div>
                    <div className="h-1.5 overflow-hidden rounded-full bg-slate-200">
                        <div
                            className="h-full rounded-full transition-all"
                            style={{ width: `${(row.total / max) * 100}%`, backgroundColor: accentColor }}
                        />
                    </div>
                    {showRevenue && row.revenue != null && row.revenue > 0 ? (
                        <div className="mt-1.5 text-right text-xs font-medium text-teal-700 tabular-nums">
                            มูลค่า {formatNum(row.revenue, 2)} บาท
                        </div>
                    ) : null}
                </div>
            ))}
        </div>
    );
}

export default function RadiologyDashboard({
    departmentColor,
    sections,
    summary,
    serviceFees,
    paymentStatus,
    rights,
    trend,
    items,
    groups,
    departments,
    hourly,
    sectionPdf,
    excelHref,
}: Props) {
    const [activeTab, setActiveTab] = useState<ViewTab>('all');
    const [feeQuery, setFeeQuery] = useState('');
    const [feeScope, setFeeScope] = useState<FeeScope>('all');
    const [sortKey, setSortKey] = useState<SortKey>('revenue');
    const [sortDir, setSortDir] = useState<'desc' | 'asc'>('desc');
    const [pieMode, setPieMode] = useState<'revenue' | 'count'>('revenue');
    const [trendMetric, setTrendMetric] = useState<'revenue' | 'visits'>('revenue');

    const accent = departmentColor || '#6366f1';
    const showFinance = activeTab === 'all' || activeTab === 'finance';
    const showOps = activeTab === 'all' || activeTab === 'operations';

    const examsTotal = summary.exams ?? summary.visits ?? 0;
    const confirmedPct = examsTotal > 0 ? Math.min(100, ((summary.confirmed ?? 0) / examsTotal) * 100) : 0;
    const readFilmPct = examsTotal > 0 ? Math.min(100, ((summary.read_film ?? 0) / examsTotal) * 100) : 0;

    const opdIpdChartData = useMemo(() => {
        if (pieMode === 'revenue') {
            return [
                { name: 'ผู้ป่วยนอก (OPD)', value: summary.opd_revenue ?? 0 },
                { name: 'ผู้ป่วยใน (IPD)', value: summary.ipd_revenue ?? 0 },
            ].filter((x) => x.value > 0);
        }

        return [
            { name: 'OPD', value: summary.opd ?? 0 },
            { name: 'IPD', value: summary.ipd ?? 0 },
        ].filter((x) => x.value > 0);
    }, [pieMode, summary]);

    const filteredFees = useMemo(() => {
        const q = feeQuery.trim().toLowerCase();
        const filtered = serviceFees.filter((row) => {
            if (feeScope === 'opd' && row.opd_revenue <= 0) return false;
            if (feeScope === 'ipd' && row.ipd_revenue <= 0) return false;
            if (!q) return true;
            return (
                row.code.toLowerCase().includes(q) ||
                row.name.toLowerCase().includes(q) ||
                (row.billcode ?? '').toLowerCase().includes(q)
            );
        });

        return [...filtered].sort((a, b) => {
            const av = a[sortKey] ?? 0;
            const bv = b[sortKey] ?? 0;
            return sortDir === 'desc' ? bv - av : av - bv;
        });
    }, [serviceFees, feeQuery, feeScope, sortKey, sortDir]);

    const feeTotals = useMemo(
        () =>
            filteredFees.reduce(
                (acc, r) => ({
                    orders: acc.orders + r.orders,
                    qty: acc.qty + r.qty,
                    opd_revenue: acc.opd_revenue + r.opd_revenue,
                    ipd_revenue: acc.ipd_revenue + r.ipd_revenue,
                    revenue: acc.revenue + r.revenue,
                    share_pct: acc.share_pct + r.share_pct,
                }),
                { orders: 0, qty: 0, opd_revenue: 0, ipd_revenue: 0, revenue: 0, share_pct: 0 },
            ),
        [filteredFees],
    );

    const topFeeChart = useMemo(
        () =>
            serviceFees.slice(0, 8).map((r) => ({
                name: r.name.length > 26 ? `${r.name.slice(0, 26)}…` : r.name,
                fullName: r.name,
                OPD: r.opd_revenue,
                IPD: r.ipd_revenue,
                total: r.revenue,
            })),
        [serviceFees],
    );

    const rightsPieData = useMemo(
        () =>
            rights
                .filter((r) => r.revenue > 0)
                .slice(0, 7)
                .map((r) => ({ name: r.name, value: r.revenue })),
        [rights],
    );

    const rightsTotals = useMemo(
        () =>
            rights.reduce(
                (acc, r) => ({
                    visits: acc.visits + r.visits,
                    orders: acc.orders + (r.orders ?? 0),
                    opd_revenue: acc.opd_revenue + (r.opd_revenue ?? 0),
                    ipd_revenue: acc.ipd_revenue + (r.ipd_revenue ?? 0),
                    revenue: acc.revenue + r.revenue,
                }),
                { visits: 0, orders: 0, opd_revenue: 0, ipd_revenue: 0, revenue: 0 },
            ),
        [rights],
    );

    const groupChart = useMemo(
        () => groups.slice(0, 8).map((g) => ({ name: g.name, total: g.total, revenue: g.revenue ?? 0 })),
        [groups],
    );

    const hourlyActive = useMemo(() => hourly.filter((h) => h.visits > 0), [hourly]);
    const maxHour = useMemo(() => Math.max(...hourly.map((h) => h.visits), 1), [hourly]);

    const toggleSort = (key: SortKey) => {
        if (sortKey === key) {
            setSortDir((d) => (d === 'desc' ? 'asc' : 'desc'));
        } else {
            setSortKey(key);
            setSortDir('desc');
        }
    };

    const SortButton = ({ col, label }: { col: SortKey; label: string }) => (
        <button
            type="button"
            onClick={() => toggleSort(col)}
            className={cn(
                'inline-flex items-center justify-end gap-1 font-semibold transition hover:text-indigo-700',
                sortKey === col ? 'text-indigo-700' : 'text-slate-600',
            )}
        >
            <span>{label}</span>
            <ArrowUpDown className="h-3 w-3" />
        </button>
    );

    return (
        <div className="space-y-6">
            {/* Workspace View Switcher */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-100 bg-white/90 p-2 shadow-sm backdrop-blur">
                <div className="flex flex-wrap items-center gap-1.5">
                    {(
                        [
                            { id: 'all', label: 'มุมมองทั้งหมด', icon: Layers },
                            { id: 'finance', label: `ค่าบริการ & ค่าใช้จ่าย (${serviceFees.length})`, icon: Receipt },
                            { id: 'operations', label: 'ปริมาณงาน & หน่วยงานส่งตรวจ', icon: BarChart3 },
                        ] as const
                    ).map((tab) => {
                        const TabIcon = tab.icon;
                        const active = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => setActiveTab(tab.id)}
                                className={cn(
                                    'inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-semibold transition sm:text-sm',
                                    active
                                        ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/25'
                                        : 'text-slate-600 hover:bg-indigo-50 hover:text-indigo-700',
                                )}
                            >
                                <TabIcon className="h-4 w-4" />
                                {tab.label}
                            </button>
                        );
                    })}
                </div>
                <div className="px-2 text-xs text-slate-500">
                    แหล่งข้อมูลค่าบริการ: <span className="font-semibold text-indigo-700">opitemrece (income = 08)</span>
                </div>
            </div>

            {/* Summary Section */}
            <SectionShell
                id="sec-summary"
                title={sections.summary || 'สรุปภาพรวมรังสี'}
                description="ภาพรวมรายได้ค่าบริการจริง (OPD / IPD), สถานะการชำระเงิน, ความครบถ้วนการยืนยันผล และสัดส่วนเพศ"
                pdfHref={sectionPdf('summary')}
            >
                <div className="grid gap-4 lg:grid-cols-3">
                    {/* Col 1: Sex + Confirmation Progress */}
                    <div className="space-y-3">
                        <div className="grid grid-cols-3 gap-2">
                            {[
                                { label: 'ชาย', value: summary.male, className: 'bg-sky-50 text-sky-800 border-sky-100' },
                                { label: 'หญิง', value: summary.female, className: 'bg-rose-50 text-rose-800 border-rose-100' },
                                { label: 'ไม่ระบุ', value: summary.unknown_sex, className: 'bg-slate-50 text-slate-700 border-slate-200' },
                            ].map((item) => (
                                <div key={item.label} className={cn('rounded-2xl border px-3 py-2.5', item.className)}>
                                    <div className="text-xl font-bold tabular-nums">{formatNum(item.value)}</div>
                                    <div className="text-[11px] opacity-75">{item.label}</div>
                                </div>
                            ))}
                        </div>

                        <div className="space-y-2.5 rounded-2xl border border-slate-100 bg-slate-50/70 p-3.5">
                            <div className="flex items-center justify-between text-xs font-semibold text-slate-700">
                                <span className="flex items-center gap-1.5">
                                    <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600" />
                                    ยืนยันผลตรวจ (confirm)
                                </span>
                                <span className="tabular-nums text-emerald-700">
                                    {formatNum(summary.confirmed ?? 0)} / {formatNum(examsTotal)} ({formatNum(confirmedPct, 1)}%)
                                </span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full bg-slate-200">
                                <div className="h-full rounded-full bg-emerald-500" style={{ width: `${confirmedPct}%` }} />
                            </div>

                            <div className="flex items-center justify-between pt-1 text-xs font-semibold text-slate-700">
                                <span className="flex items-center gap-1.5">
                                    <Scan className="h-3.5 w-3.5 text-indigo-600" />
                                    ยืนยันอ่านฟิล์ม (read film)
                                </span>
                                <span className="tabular-nums text-indigo-700">
                                    {formatNum(summary.read_film ?? 0)} / {formatNum(examsTotal)} ({formatNum(readFilmPct, 1)}%)
                                </span>
                            </div>
                            <div className="h-2 overflow-hidden rounded-full bg-slate-200">
                                <div className="h-full rounded-full bg-indigo-500" style={{ width: `${readFilmPct}%` }} />
                            </div>
                        </div>
                    </div>

                    {/* Col 2: OPD / IPD Donut */}
                    <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-3.5">
                        <div className="mb-2 flex items-center justify-between gap-2">
                            <span className="text-xs font-semibold text-slate-700">สัดส่วน OPD / IPD</span>
                            <div className="inline-flex rounded-lg bg-slate-200/70 p-0.5 text-[11px]">
                                <button
                                    type="button"
                                    onClick={() => setPieMode('revenue')}
                                    className={cn(
                                        'rounded-md px-2 py-0.5 font-medium transition',
                                        pieMode === 'revenue' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600',
                                    )}
                                >
                                    มูลค่า (บาท)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setPieMode('count')}
                                    className={cn(
                                        'rounded-md px-2 py-0.5 font-medium transition',
                                        pieMode === 'count' ? 'bg-white text-indigo-700 shadow-xs' : 'text-slate-600',
                                    )}
                                >
                                    ใบสั่ง
                                </button>
                            </div>
                        </div>
                        {opdIpdChartData.length === 0 ? (
                            <div className="flex h-44 items-center justify-center text-xs text-slate-400">ไม่มีข้อมูล OPD / IPD</div>
                        ) : (
                            <div className="grid grid-cols-2 items-center gap-2">
                                <div className="h-40">
                                    <ResponsiveContainer width="100%" height="100%">
                                        <PieChart>
                                            <Pie data={opdIpdChartData} dataKey="value" nameKey="name" innerRadius={36} outerRadius={60} paddingAngle={3}>
                                                {opdIpdChartData.map((_, i) => (
                                                    <Cell key={i} fill={PIE_COLORS[i % PIE_COLORS.length]} />
                                                ))}
                                            </Pie>
                                            <Tooltip formatter={(v: number) => formatNum(v, pieMode === 'revenue' ? 2 : 0)} />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </div>
                                <div className="space-y-2 text-xs">
                                    <div className="rounded-xl bg-white p-2.5 shadow-2xs">
                                        <div className="text-slate-500">OPD</div>
                                        <div className="font-bold text-indigo-700 tabular-nums">{formatNum(summary.opd_revenue ?? 0, 2)} ฿</div>
                                        <div className="text-[11px] text-slate-400">{formatNum(summary.opd ?? 0)} ใบสั่ง</div>
                                    </div>
                                    <div className="rounded-xl bg-white p-2.5 shadow-2xs">
                                        <div className="text-slate-500">IPD</div>
                                        <div className="font-bold text-sky-700 tabular-nums">{formatNum(summary.ipd_revenue ?? 0, 2)} ฿</div>
                                        <div className="text-[11px] text-slate-400">{formatNum(summary.ipd ?? 0)} ใบสั่ง</div>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Col 3: Charge Source & Payment Status */}
                    <div className="space-y-3 rounded-2xl border border-slate-100 bg-slate-50/60 p-3.5">
                        <div className="text-xs font-semibold text-slate-700">ที่มาค่าบริการ & สถานะชำระเงิน (paidst)</div>
                        <div className="grid grid-cols-2 gap-2 text-xs">
                            <div className="rounded-xl border border-indigo-100 bg-white p-2.5">
                                <div className="text-[11px] text-slate-500">เชื่อม xray_report</div>
                                <div className="mt-0.5 font-bold text-indigo-700 tabular-nums">
                                    {formatNum(summary.xray_report_revenue ?? 0, 2)} ฿
                                </div>
                            </div>
                            <div className="rounded-xl border border-teal-100 bg-white p-2.5">
                                <div className="text-[11px] text-slate-500">คีย์ตรง opitemrece</div>
                                <div className="mt-0.5 font-bold text-teal-700 tabular-nums">
                                    {formatNum(summary.direct_charge_revenue ?? 0, 2)} ฿
                                </div>
                            </div>
                        </div>

                        {paymentStatus.length === 0 ? (
                            <p className="text-xs text-slate-400">ไม่มีข้อมูลสถานะการชำระเงิน</p>
                        ) : (
                            <div className="space-y-2">
                                {paymentStatus.map((ps, idx) => (
                                    <div key={`${ps.code}-${idx}`} className="rounded-xl bg-white px-3 py-2 text-xs shadow-2xs">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="truncate font-medium text-slate-700">{ps.name}</span>
                                            <span className="shrink-0 font-bold text-slate-900 tabular-nums">
                                                {formatNum(ps.revenue, 2)} ฿
                                            </span>
                                        </div>
                                        <div className="mt-1 flex items-center justify-between text-[11px] text-slate-400">
                                            <span>{formatNum(ps.total)} รายการ · {formatNum(ps.qty)} หน่วย</span>
                                            <span>{formatNum(ps.share_pct, 1)}%</span>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </SectionShell>

            {/* Service Fees by Expense Item */}
            {showFinance && (
                <SectionShell
                    id="sec-service_fees"
                    title={sections.service_fees || 'รายละเอียดค่าบริการตามค่าใช้จ่าย'}
                    description="สรุปค่าตรวจวินิจฉัยและรักษาทางรังสีวิทยา (opitemrece income = 08 + nondrugitems) แยกรายการ OPD/IPD และราคาเฉลี่ยต่อหน่วย"
                    pdfHref={sectionPdf('service_fees')}
                    excelHref={excelHref}
                >
                    {serviceFees.length === 0 ? (
                        <p className="text-sm text-slate-500">ไม่มีรายการค่าบริการรังสีในช่วงที่เลือก</p>
                    ) : (
                        <div className="space-y-5">
                            {/* Mini Highlight Strip */}
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div className="rounded-2xl border border-indigo-100 bg-indigo-50/60 px-4 py-3">
                                    <div className="flex items-center gap-1.5 text-xs text-indigo-700">
                                        <Wallet className="h-3.5 w-3.5" />
                                        ยอดค่าบริการรวมทั้งหมด
                                    </div>
                                    <div className="mt-1 text-xl font-bold text-indigo-950 tabular-nums">
                                        {formatNum(summary.revenue, 2)} ฿
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-sky-100 bg-sky-50/60 px-4 py-3">
                                    <div className="flex items-center gap-1.5 text-xs text-sky-700">
                                        <Receipt className="h-3.5 w-3.5" />
                                        ชนิดค่าใช้จ่าย / หน่วยบริการ
                                    </div>
                                    <div className="mt-1 text-xl font-bold text-sky-950 tabular-nums">
                                        {formatNum(serviceFees.length)} รายการ · {formatNum(summary.total_qty ?? 0)} หน่วย
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-teal-100 bg-teal-50/60 px-4 py-3">
                                    <div className="flex items-center gap-1.5 text-xs text-teal-700">
                                        <Activity className="h-3.5 w-3.5" />
                                        ผู้ป่วยนอก (OPD)
                                    </div>
                                    <div className="mt-1 text-xl font-bold text-teal-950 tabular-nums">
                                        {formatNum(summary.opd_revenue ?? 0, 2)} ฿
                                    </div>
                                </div>
                                <div className="rounded-2xl border border-amber-100 bg-amber-50/60 px-4 py-3">
                                    <div className="flex items-center gap-1.5 text-xs text-amber-700">
                                        <Building2 className="h-3.5 w-3.5" />
                                        ผู้ป่วยใน (IPD)
                                    </div>
                                    <div className="mt-1 text-xl font-bold text-amber-950 tabular-nums">
                                        {formatNum(summary.ipd_revenue ?? 0, 2)} ฿
                                    </div>
                                </div>
                            </div>

                            {/* Top 8 Expense Chart */}
                            {topFeeChart.length > 0 && (
                                <div className="rounded-2xl border border-slate-100 bg-slate-50/50 p-4">
                                    <div className="mb-2 text-xs font-semibold text-slate-600">
                                        Top {topFeeChart.length} รายการค่าบริการตามมูลค่า (OPD / IPD)
                                    </div>
                                    <div className="h-72 w-full">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart data={topFeeChart} layout="vertical" margin={{ left: 12, right: 16 }}>
                                                <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                                <XAxis type="number" tick={{ fontSize: 11 }} tickFormatter={(v: number) => formatNum(v)} />
                                                <YAxis type="category" dataKey="name" width={180} tick={{ fontSize: 11 }} />
                                                <Tooltip
                                                    formatter={(v: number) => `${formatNum(v, 2)} บาท`}
                                                    labelFormatter={(_, payload) => payload?.[0]?.payload?.fullName || ''}
                                                />
                                                <Bar dataKey="OPD" stackId="rev" fill="#6366f1" radius={[0, 0, 0, 0]} />
                                                <Bar dataKey="IPD" stackId="rev" fill="#0ea5e9" radius={[0, 6, 6, 0]} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>
                                </div>
                            )}

                            {/* Filter & Search Bar */}
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="relative max-w-sm flex-1">
                                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                                    <Input
                                        value={feeQuery}
                                        onChange={(e) => setFeeQuery(e.target.value)}
                                        placeholder="ค้นหารหัส icode หรือชื่อค่าบริการ..."
                                        className="rounded-xl border-slate-200 pl-9"
                                    />
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {(
                                        [
                                            { id: 'all', label: 'ทั้งหมด' },
                                            { id: 'opd', label: 'มี OPD' },
                                            { id: 'ipd', label: 'มี IPD' },
                                        ] as const
                                    ).map((s) => (
                                        <button
                                            key={s.id}
                                            type="button"
                                            onClick={() => setFeeScope(s.id)}
                                            className={cn(
                                                'rounded-xl border px-3 py-1.5 text-xs font-medium transition',
                                                feeScope === s.id
                                                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700'
                                                    : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50',
                                            )}
                                        >
                                            {s.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            {/* Detailed Table */}
                            <div className="overflow-x-auto rounded-2xl border border-slate-200/80">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-200 bg-slate-50/90 text-left text-xs text-slate-600">
                                            <th className="px-3 py-3 font-semibold">#</th>
                                            <th className="px-3 py-3 font-semibold">รหัส (icode)</th>
                                            <th className="px-3 py-3 font-semibold">รายการค่าบริการ / ค่าใช้จ่าย</th>
                                            <th className="px-3 py-3 text-right font-semibold">ครั้ง</th>
                                            <th className="px-3 py-3 text-right">
                                                <SortButton col="qty" label="หน่วย" />
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                <SortButton col="unit_price" label="ราคา/หน่วย" />
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                <SortButton col="opd_revenue" label="OPD (฿)" />
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                <SortButton col="ipd_revenue" label="IPD (฿)" />
                                            </th>
                                            <th className="px-3 py-3 text-right">
                                                <SortButton col="revenue" label="ยอดรวม (฿)" />
                                            </th>
                                            <th className="px-3 py-3 text-right font-semibold">สัดส่วน</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredFees.length === 0 ? (
                                            <tr>
                                                <td colSpan={10} className="px-4 py-6 text-center text-sm text-slate-500">
                                                    ไม่พบรายการที่ตรงกับคำค้นหา
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredFees.map((row, idx) => (
                                                <tr key={`${row.code}-${idx}`} className="border-b border-slate-100 transition hover:bg-indigo-50/30">
                                                    <td className="px-3 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="font-mono text-xs font-semibold text-indigo-700">{row.code}</div>
                                                        {row.billcode ? (
                                                            <span className="mt-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] font-medium text-slate-600">
                                                                Bill {row.billcode}
                                                            </span>
                                                        ) : null}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="font-medium text-slate-800">{row.name}</div>
                                                        <div className="text-[11px] text-slate-400">
                                                            หน่วย: {row.unit || 'ครั้ง'}
                                                            {row.billcode ? ` · Bill Code: ${row.billcode}` : ''}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right text-slate-600 tabular-nums">{formatNum(row.orders)}</td>
                                                    <td className="px-3 py-2.5 text-right font-medium text-slate-700 tabular-nums">{formatNum(row.qty)}</td>
                                                    <td className="px-3 py-2.5 text-right text-slate-600 tabular-nums">{formatNum(row.unit_price, 2)}</td>
                                                    <td className="px-3 py-2.5 text-right text-slate-700 tabular-nums">{formatNum(row.opd_revenue, 2)}</td>
                                                    <td className="px-3 py-2.5 text-right text-slate-700 tabular-nums">{formatNum(row.ipd_revenue, 2)}</td>
                                                    <td className="px-3 py-2.5 text-right font-bold text-indigo-900 tabular-nums">
                                                        {formatNum(row.revenue, 2)}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right">
                                                        <div className="inline-flex w-20 flex-col items-end gap-1">
                                                            <span className="text-xs font-semibold text-slate-700 tabular-nums">
                                                                {formatNum(row.share_pct, 1)}%
                                                            </span>
                                                            <div className="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                                <div
                                                                    className="h-full rounded-full bg-indigo-500"
                                                                    style={{ width: `${Math.min(100, row.share_pct)}%` }}
                                                                />
                                                            </div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {filteredFees.length > 0 && (
                                        <tfoot>
                                            <tr className="border-t-2 border-indigo-200 bg-indigo-50/70 font-bold text-indigo-950">
                                                <td colSpan={3} className="px-3 py-3 text-right">
                                                    รวมตามที่แสดง ({formatNum(filteredFees.length)} รายการ)
                                                </td>
                                                <td className="px-3 py-3 text-right tabular-nums">{formatNum(feeTotals.orders)}</td>
                                                <td className="px-3 py-3 text-right tabular-nums">{formatNum(feeTotals.qty)}</td>
                                                <td className="px-3 py-3 text-right text-slate-400">-</td>
                                                <td className="px-3 py-3 text-right tabular-nums">{formatNum(feeTotals.opd_revenue, 2)}</td>
                                                <td className="px-3 py-3 text-right tabular-nums">{formatNum(feeTotals.ipd_revenue, 2)}</td>
                                                <td className="px-3 py-3 text-right text-indigo-800 tabular-nums">{formatNum(feeTotals.revenue, 2)}</td>
                                                <td className="px-3 py-3 text-right tabular-nums">{formatNum(feeTotals.share_pct, 1)}%</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    )}
                </SectionShell>
            )}

            {/* Rights Breakdown */}
            {showFinance && (
                <SectionShell
                    id="sec-rights"
                    title={sections.rights || 'ค่าบริการแยกตามสิทธิการรักษา'}
                    description="สรุปมูลค่าค่าบริการทางรังสีวิทยาแยกตามสิทธิการรักษา (pttype)"
                    pdfHref={sectionPdf('rights')}
                >
                    {rights.length === 0 ? (
                        <p className="text-sm text-slate-500">ไม่มีข้อมูลสิทธิการรักษาในช่วงที่เลือก</p>
                    ) : (
                        <div className="grid gap-5 lg:grid-cols-12">
                            <div className="rounded-2xl border border-slate-100 bg-slate-50/60 p-4 lg:col-span-4">
                                <div className="mb-2 flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <ShieldCheck className="h-4 w-4 text-indigo-600" />
                                    สัดส่วนมูลค่าตามสิทธิ
                                </div>
                                <div className="h-56">
                                    <ResponsiveContainer width="100%" height="100%">
                                        <PieChart>
                                            <Pie data={rightsPieData} dataKey="value" nameKey="name" innerRadius={44} outerRadius={78} paddingAngle={3}>
                                                {rightsPieData.map((_, i) => (
                                                    <Cell key={i} fill={PIE_COLORS[i % PIE_COLORS.length]} />
                                                ))}
                                            </Pie>
                                            <Tooltip formatter={(v: number) => `${formatNum(v, 2)} บาท`} />
                                        </PieChart>
                                    </ResponsiveContainer>
                                </div>
                            </div>

                            <div className="overflow-x-auto rounded-2xl border border-slate-200/80 lg:col-span-8">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-200 bg-slate-50/90 text-left text-xs text-slate-600">
                                            <th className="px-3 py-2.5 font-semibold">รหัส</th>
                                            <th className="px-3 py-2.5 font-semibold">สิทธิการรักษา</th>
                                            <th className="px-3 py-2.5 text-right font-semibold">Visit</th>
                                            <th className="px-3 py-2.5 text-right font-semibold">OPD (฿)</th>
                                            <th className="px-3 py-2.5 text-right font-semibold">IPD (฿)</th>
                                            <th className="px-3 py-2.5 text-right font-semibold">ยอดรวม (฿)</th>
                                            <th className="px-3 py-2.5 text-right font-semibold">%</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rights.map((row) => (
                                            <tr key={row.code + row.name} className="border-b border-slate-100 hover:bg-indigo-50/30">
                                                <td className="px-3 py-2.5 font-mono text-xs text-indigo-700">{row.code}</td>
                                                <td className="px-3 py-2.5 font-medium text-slate-800">{row.name}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums text-slate-700">{formatNum(row.visits)}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums text-slate-600">{formatNum(row.opd_revenue ?? 0, 2)}</td>
                                                <td className="px-3 py-2.5 text-right tabular-nums text-slate-600">{formatNum(row.ipd_revenue ?? 0, 2)}</td>
                                                <td className="px-3 py-2.5 text-right font-bold tabular-nums text-indigo-900">{formatNum(row.revenue, 2)}</td>
                                                <td className="px-3 py-2.5 text-right text-xs font-semibold tabular-nums text-slate-600">
                                                    {formatNum(row.share_pct ?? 0, 1)}%
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t-2 border-indigo-200 bg-indigo-50/70 font-bold text-indigo-950">
                                            <td colSpan={2} className="px-3 py-2.5 text-right">รวมทั้งหมด</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{formatNum(rightsTotals.visits)}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{formatNum(rightsTotals.opd_revenue, 2)}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{formatNum(rightsTotals.ipd_revenue, 2)}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">{formatNum(rightsTotals.revenue, 2)}</td>
                                            <td className="px-3 py-2.5 text-right tabular-nums">100.0%</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    )}
                </SectionShell>
            )}

            {/* Trend Section */}
            {showOps && (
                <SectionShell
                    id="sec-trend"
                    title={sections.trend || 'แนวโน้มปริมาณตรวจและมูลค่ารายวัน'}
                    description="แสดงปริมาณรายการตรวจ (xray_report) และมูลค่าค่าบริการรังสีรายวัน (opitemrece income = 08)"
                    pdfHref={sectionPdf('trend')}
                    extraAction={
                        <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-1 text-xs">
                            <button
                                type="button"
                                onClick={() => setTrendMetric('revenue')}
                                className={cn(
                                    'rounded-lg px-3 py-1 font-semibold transition',
                                    trendMetric === 'revenue' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:text-slate-900',
                                )}
                            >
                                มูลค่า (บาท)
                            </button>
                            <button
                                type="button"
                                onClick={() => setTrendMetric('visits')}
                                className={cn(
                                    'rounded-lg px-3 py-1 font-semibold transition',
                                    trendMetric === 'visits' ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:text-slate-900',
                                )}
                            >
                                จำนวนตรวจ
                            </button>
                        </div>
                    }
                >
                    {trend.length === 0 ? (
                        <p className="text-sm text-slate-500">ไม่มีข้อมูลในช่วงที่เลือก</p>
                    ) : (
                        <div className="h-72 w-full">
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart data={trend}>
                                    <CartesianGrid strokeDasharray="3 3" vertical={false} />
                                    <XAxis dataKey="label" tick={{ fontSize: 11 }} interval="preserveStartEnd" />
                                    <YAxis tick={{ fontSize: 11 }} tickFormatter={(v: number) => formatNum(v)} />
                                    <Tooltip
                                        formatter={(v: number) =>
                                            trendMetric === 'revenue' ? `${formatNum(v, 2)} บาท` : `${formatNum(v)} รายการ`
                                        }
                                    />
                                    <Bar
                                        dataKey={trendMetric}
                                        name={trendMetric === 'revenue' ? 'มูลค่า (บาท)' : 'รายการตรวจ'}
                                        fill={trendMetric === 'revenue' ? '#0d9488' : accent}
                                        radius={[6, 6, 0, 0]}
                                    />
                                </BarChart>
                            </ResponsiveContainer>
                        </div>
                    )}
                </SectionShell>
            )}

            {/* Items & Groups */}
            {showOps && (
                <div className="grid gap-6 xl:grid-cols-2">
                    <SectionShell
                        id="sec-items"
                        title={sections.items || 'รายการตรวจ X-ray ยอดนิยม'}
                        description="รายการตรวจตามรหัส xray_report + xray_items พร้อมมูลค่าที่เรียกเก็บจริง"
                        pdfHref={sectionPdf('items')}
                    >
                        <RankBars rows={items} valueLabel="exam" accentColor={accent} showRevenue />
                    </SectionShell>

                    <div className="space-y-6">
                        <SectionShell
                            id="sec-groups"
                            title={sections.groups || 'กลุ่ม/ชนิดการตรวจ'}
                            description="จำแนกตามกลุ่มการตรวจ (xray_items_group) พร้อมปริมาณและมูลค่า"
                            pdfHref={sectionPdf('groups')}
                        >
                            {groupChart.length === 0 ? (
                                <p className="text-sm text-slate-500">ไม่มีข้อมูลในช่วงที่เลือก</p>
                            ) : (
                                <div className="space-y-4">
                                    <div className="h-56">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart data={groupChart} layout="vertical" margin={{ left: 12, right: 12 }}>
                                                <CartesianGrid strokeDasharray="3 3" horizontal={false} />
                                                <XAxis type="number" tick={{ fontSize: 11 }} />
                                                <YAxis type="category" dataKey="name" width={100} tick={{ fontSize: 11 }} />
                                                <Tooltip formatter={(v: number) => formatNum(v)} />
                                                <Bar dataKey="total" name="จำนวน" fill={accent} radius={[0, 6, 6, 0]} />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>
                                    <RankBars rows={groups} valueLabel="รายการ" accentColor={accent} showRevenue />
                                </div>
                            )}
                        </SectionShell>

                        <SectionShell
                            id="sec-departments"
                            title={sections.departments || 'หน่วยงานที่ส่งตรวจ'}
                            description="หน่วยงานที่ส่งตรวจรังสีมากที่สุด (xray_report.request_depcode)"
                            pdfHref={sectionPdf('departments')}
                        >
                            <RankBars rows={departments} valueLabel="exam" accentColor="#0ea5e9" />
                        </SectionShell>
                    </div>
                </div>
            )}

            {/* Hourly Distribution */}
            {showOps && (
                <SectionShell
                    id="sec-hourly"
                    title={sections.hourly || 'ช่วงเวลาขอตรวจ'}
                    description="กระจายปริมาณขอตรวจตามชั่วโมง (xray_report.request_time)"
                    pdfHref={sectionPdf('hourly')}
                >
                    {hourlyActive.length === 0 ? (
                        <p className="text-sm text-slate-500">ไม่มีข้อมูลช่วงเวลาในช่วงที่เลือก</p>
                    ) : (
                        <div className="grid gap-x-6 gap-y-2 md:grid-cols-2">
                            {hourly.map((row) => (
                                <div key={row.hour} className="flex items-center gap-3">
                                    <div className="flex w-14 items-center gap-1 text-xs font-medium text-slate-500">
                                        <Clock3 className="h-3 w-3" />
                                        {row.hour}
                                    </div>
                                    <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                        <div
                                            className="h-full rounded-full transition-all"
                                            style={{
                                                width: `${(row.visits / maxHour) * 100}%`,
                                                backgroundColor: accent,
                                            }}
                                        />
                                    </div>
                                    <div className="w-12 text-right text-xs font-semibold text-slate-700 tabular-nums">{formatNum(row.visits)}</div>
                                </div>
                            ))}
                        </div>
                    )}
                </SectionShell>
            )}
        </div>
    );
}
