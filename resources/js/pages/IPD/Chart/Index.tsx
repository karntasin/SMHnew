import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import {
    Archive,
    BookOpen,
    ExternalLink,
    FileCheck2,
    FilePlus2,
    History,
    Search,
    Users,
} from 'lucide-react';
import DoctorIpdSubNav from '../components/DoctorIpdSubNav';
import { formatThaiDate } from './components/ipdChartHelpers';
import { hospitalLogoUrl } from '@/lib/hospital';

interface ChartSummaryCard {
    key: string;
    an: string | null;
    hn: string;
    patient_name: string;
    admit_date: string | null;
    dc_date: string | null;
    hosxp_dchdate?: string | null;
    is_discharged?: boolean;
    ward?: string | null;
    admission_notes_count: number;
    discharge_summaries_count: number;
    revisions_count: number;
    latest_updated_at: string | null;
}

interface HosxpAdmissionRow {
    an: string;
    hn: string;
    patient_name?: string;
    name?: string;
    ward_name?: string;
    ward?: string;
    regdate?: string;
    dchdate?: string;
    admit_date?: string;
    dc_date?: string;
}

interface Props {
    charts: ChartSummaryCard[];
    activeAdmissions?: HosxpAdmissionRow[];
    recentDischarges?: HosxpAdmissionRow[];
}

export default function IpdChartIndex({
    charts = [],
    activeAdmissions = [],
    recentDischarges = [],
}: Props) {
    const [activeTab, setActiveTab] = useState<'active' | 'discharged' | 'all'>('active');
    const [searchQuery, setSearchQuery] = useState('');
    const [directIdentifier, setDirectIdentifier] = useState('');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Doctor IPD', href: '/ipd' },
        { title: 'แฟ้มประวัติผู้ป่วยใน (IPD Chart)', href: '/ipd/charts' },
    ];

    const activeCharts = useMemo(
        () => charts.filter((c) => !c.is_discharged),
        [charts]
    );
    const dischargedCharts = useMemo(
        () => charts.filter((c) => !!c.is_discharged),
        [charts]
    );

    const visibleCharts = useMemo(() => {
        const base =
            activeTab === 'active'
                ? activeCharts
                : activeTab === 'discharged'
                ? dischargedCharts
                : charts;
        const q = searchQuery.trim().toLowerCase();
        if (!q) return base;
        return base.filter(
            (c) =>
                (c.an || '').toLowerCase().includes(q) ||
                (c.hn || '').toLowerCase().includes(q) ||
                (c.patient_name || '').toLowerCase().includes(q) ||
                (c.ward || '').toLowerCase().includes(q)
        );
    }, [activeTab, activeCharts, dischargedCharts, charts, searchQuery]);

    const visibleHosxpList = useMemo(() => {
        const list = activeTab === 'discharged' ? recentDischarges : activeAdmissions;
        const q = searchQuery.trim().toLowerCase();
        if (!q) return list;
        return list.filter(
            (r) =>
                (r.an || '').toLowerCase().includes(q) ||
                (r.hn || '').toLowerCase().includes(q) ||
                (r.patient_name || r.name || '').toLowerCase().includes(q) ||
                (r.ward_name || r.ward || '').toLowerCase().includes(q)
        );
    }, [activeTab, activeAdmissions, recentDischarges, searchQuery]);

    const handleDirectOpen = (e: React.FormEvent) => {
        e.preventDefault();
        const trimmed = directIdentifier.trim();
        if (!trimmed) return;
        router.visit(`/ipd/charts/${encodeURIComponent(trimmed)}`);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="แฟ้มประวัติผู้ป่วยใน (IPD Chart) — Doctor IPD" />

            <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <DoctorIpdSubNav activeSection="charts" />

                {/* Hero Banner + Direct AN/HN Open */}
                <div className="mb-6 rounded-2xl border border-indigo-200 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 p-6 text-white shadow-lg">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex items-center gap-4">
                            <div className="flex shrink-0 rounded-2xl bg-white p-1.5 shadow-md sm:p-2">
                                <img
                                    src={hospitalLogoUrl()}
                                    alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท"
                                    className="h-12 w-12 object-contain sm:h-14 sm:w-14"
                                />
                            </div>
                            <div>
                                <div className="mb-1 inline-flex items-center gap-2 rounded-full bg-indigo-500/20 px-3 py-1 text-xs font-semibold text-indigo-200">
                                    <BookOpen className="h-3.5 w-3.5" />
                                    <span>Digital IPD Medical Record Binder • โรงพยาบาลค่ายสุรสิงหนาท</span>
                                </div>
                                <h1 className="text-2xl font-bold sm:text-3xl">
                                    แฟ้มประวัติผู้ป่วยใน (IPD Chart Flipbook)
                                </h1>
                                <p className="mt-1 text-sm text-slate-300">
                                    แยกดูรายชื่อผู้ป่วยในปัจจุบันที่กำลังรักษา และเลือกแฟ้มเก่าที่จำหน่ายแล้วเพื่อเปิดอ่านหรือแก้ไขข้อมูลได้
                                </p>
                            </div>
                        </div>

                        <form
                            onSubmit={handleDirectOpen}
                            className="flex w-full max-w-md items-center gap-2 rounded-xl bg-white/10 p-2 backdrop-blur"
                        >
                            <input
                                type="text"
                                value={directIdentifier}
                                onChange={(e) => setDirectIdentifier(e.target.value)}
                                placeholder="กรอก AN หรือ HN เพื่อเปิดแฟ้มทันที (ทั้งเก่า/ใหม่)..."
                                className="w-full rounded-lg bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none"
                            />
                            <button
                                type="submit"
                                className="shrink-0 rounded-lg bg-indigo-500 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-400"
                            >
                                เปิดแฟ้ม
                            </button>
                        </form>
                    </div>
                </div>

                {/* Filter Tabs: Active Inpatients vs Legacy/Discharged vs All */}
                <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setActiveTab('active')}
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors ${
                                activeTab === 'active'
                                    ? 'bg-emerald-600 text-white shadow-sm'
                                    : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <Users className="h-4 w-4" />
                            <span>ผู้ป่วยในปัจจุบัน ({activeAdmissions.length})</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setActiveTab('discharged')}
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors ${
                                activeTab === 'discharged'
                                    ? 'bg-amber-600 text-white shadow-sm'
                                    : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <Archive className="h-4 w-4" />
                            <span>แฟ้มเก่า / จำหน่ายแล้ว ({dischargedCharts.length})</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setActiveTab('all')}
                            className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-colors ${
                                activeTab === 'all'
                                    ? 'bg-slate-900 text-white shadow-sm'
                                    : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                        >
                            <BookOpen className="h-4 w-4" />
                            <span>ทั้งหมดในระบบ ({charts.length})</span>
                        </button>
                    </div>

                    <div className="relative w-full sm:w-72">
                        <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="ค้นหา AN, HN, ชื่อ หรือ Ward..."
                            className="w-full rounded-lg border border-slate-200 bg-white py-2 pr-3 pl-9 text-sm focus:border-indigo-500 focus:outline-none"
                        />
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Left 2 Columns: Saved Chart Folders filtered cleanly by Active / Discharged / All */}
                    <div className="lg:col-span-2">
                        <h2 className="mb-3 text-base font-bold text-slate-900">
                            {activeTab === 'active'
                                ? `แฟ้มผู้ป่วยในปัจจุบันที่มีบันทึก (${visibleCharts.length})`
                                : activeTab === 'discharged'
                                ? `แฟ้มประวัติเก่า / จำหน่ายแล้วสำหรับดูและแก้ไข (${visibleCharts.length})`
                                : `แฟ้มประวัติที่มีข้อมูลทั้งหมด (${visibleCharts.length})`}
                        </h2>

                        {visibleCharts.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                                {activeTab === 'active' ? (
                                    <div className="space-y-2">
                                        <p>ยังไม่มีแฟ้มที่มีแบบบันทึกสำหรับผู้ป่วยในที่กำลัง Admit ขณะนี้</p>
                                        <p className="text-xs text-slate-400">
                                            คลิกรายชื่อจาก &ldquo;ผู้ป่วยในที่ยังรักษาอยู่ (HOSxP)&rdquo; ด้านขวาเพื่อเปิดแฟ้มใหม่ หรือกดแท็บ &ldquo;แฟ้มเก่า / จำหน่ายแล้ว&rdquo; เพื่อแก้ไขข้อมูลเก่า
                                        </p>
                                    </div>
                                ) : (
                                    'ไม่พบแฟ้มประวัติที่ตรงกับเงื่อนไขการค้นหา'
                                )}
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                {visibleCharts.map((chart) => {
                                    const identifier = chart.an || chart.hn;
                                    const dcDisplay = chart.hosxp_dchdate || chart.dc_date;
                                    return (
                                        <Link
                                            key={chart.key}
                                            href={`/ipd/charts/${encodeURIComponent(identifier)}`}
                                            className="group rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition-all hover:border-indigo-400 hover:shadow-md"
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="truncate font-bold text-slate-900 group-hover:text-indigo-700">
                                                            {chart.patient_name}
                                                        </span>
                                                        {chart.is_discharged ? (
                                                            <span className="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                                                                จำหน่ายแล้ว
                                                            </span>
                                                        ) : (
                                                            <span className="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                                                                กำลัง Admit
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="mt-1 flex flex-wrap items-center gap-2 font-mono text-xs text-slate-500">
                                                        {chart.an && (
                                                            <span className="rounded bg-indigo-50 px-1.5 py-0.5 font-semibold text-indigo-700">
                                                                AN: {chart.an}
                                                            </span>
                                                        )}
                                                        <span>HN: {chart.hn}</span>
                                                    </div>
                                                </div>
                                                <ExternalLink className="h-4 w-4 shrink-0 text-slate-400 group-hover:text-indigo-600" />
                                            </div>

                                            <div className="mt-3 flex flex-wrap items-center gap-2 text-xs">
                                                <span className="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-1 font-medium text-emerald-700">
                                                    <FilePlus2 className="h-3.5 w-3.5" />
                                                    Admission: {chart.admission_notes_count}
                                                </span>
                                                <span className="inline-flex items-center gap-1 rounded-md bg-teal-50 px-2 py-1 font-medium text-teal-700">
                                                    <FileCheck2 className="h-3.5 w-3.5" />
                                                    Discharge: {chart.discharge_summaries_count}
                                                </span>
                                                <span className="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-1 font-medium text-slate-600">
                                                    <History className="h-3.5 w-3.5" />
                                                    {chart.revisions_count} rev
                                                </span>
                                            </div>

                                            <div className="mt-2 flex items-center justify-between border-t border-slate-100 pt-2 text-[11px] text-slate-500">
                                                <span>Admit: {formatThaiDate(chart.admit_date)}</span>
                                                <span>D/C: {formatThaiDate(dcDisplay)}</span>
                                            </div>
                                        </Link>
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* Right Column: Live HOSxP List matched to selected tab */}
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="mb-3 flex items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
                            <div className="flex items-center gap-2">
                                {activeTab === 'discharged' ? (
                                    <Archive className="h-4 w-4 text-amber-600" />
                                ) : (
                                    <Users className="h-4 w-4 text-emerald-600" />
                                )}
                                <h2 className="text-sm font-bold text-slate-900">
                                    {activeTab === 'discharged'
                                        ? 'ผู้ป่วยจำหน่ายล่าสุด (HOSxP) • เปิดแก้ได้'
                                        : 'ผู้ป่วยในที่ยังรักษาอยู่ (HOSxP)'}
                                </h2>
                            </div>
                            <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">
                                {visibleHosxpList.length}
                            </span>
                        </div>

                        {visibleHosxpList.length === 0 ? (
                            <p className="py-6 text-center text-xs text-slate-500">
                                ไม่มีข้อมูลผู้ป่วยในหมวดหมู่นี้
                            </p>
                        ) : (
                            <div className="max-h-[540px] space-y-2 overflow-y-auto pr-1">
                                {visibleHosxpList.map((adm) => (
                                    <Link
                                        key={adm.an}
                                        href={`/ipd/charts/${encodeURIComponent(adm.an)}`}
                                        className={`block rounded-lg border p-2.5 transition-colors ${
                                            activeTab === 'discharged'
                                                ? 'border-amber-100 bg-amber-50/40 hover:border-amber-300 hover:bg-amber-50'
                                                : 'border-emerald-100 bg-emerald-50/40 hover:border-indigo-300 hover:bg-indigo-50/60'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="truncate text-xs font-bold text-slate-800">
                                                {adm.patient_name || adm.name || '-'}
                                            </span>
                                            <span className="shrink-0 font-mono text-[11px] font-semibold text-indigo-700">
                                                AN {adm.an}
                                            </span>
                                        </div>
                                        <div className="mt-1 flex items-center justify-between text-[11px] text-slate-500">
                                            <span>{adm.ward_name || adm.ward || 'หอผู้ป่วยใน'}</span>
                                            <span>
                                                {activeTab === 'discharged'
                                                    ? `D/C: ${adm.dc_date || formatThaiDate(adm.dchdate)}`
                                                    : `HN ${adm.hn}`}
                                            </span>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
