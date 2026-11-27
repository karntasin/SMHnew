import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import {
    Archive,
    BookOpen,
    Clock,
    FileCheck2,
    FilePlus2,
    History,
    Mic,
    Plus,
    Search,
    Sparkles,
    Users,
} from 'lucide-react';
import DoctorIpdSubNav, { renderIpdFormIcon } from './components/DoctorIpdSubNav';
import DoctorVoicePermissionBar from './components/DoctorVoicePermissionBar';
import {
    buildIpdFormUrl,
    IPD_FORM_CATEGORIES,
    IPD_FORMS_REGISTRY,
    IpdFormCategoryId,
} from './config/ipdFormsRegistry';
import { formatThaiDate } from './Chart/components/ipdChartHelpers';

interface RecentNote {
    id: number;
    hn: string;
    an?: string | null;
    patient_name: string;
    admit_date?: string | null;
    provisional_diagnosis?: string | null;
    doctor_name?: string | null;
    is_discharged?: boolean;
    hosxp_dchdate?: string | null;
    updated_at?: string;
}

interface RecentSummary {
    id: number;
    hn: string;
    an?: string | null;
    patient_name: string;
    admit_date?: string | null;
    dc_date?: string | null;
    final_diag?: string | null;
    doctor_name?: string | null;
    is_discharged?: boolean;
    hosxp_dchdate?: string | null;
    updated_at?: string;
}

interface HosxpPatientRow {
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
    recentNotes?: RecentNote[];
    recentSummaries?: RecentSummary[];
    activeAdmissions?: HosxpPatientRow[];
    recentDischarges?: HosxpPatientRow[];
    stats?: {
        total_notes?: number;
        total_summaries?: number;
        total_inpatient_summaries?: number;
        total_revisions?: number;
        active_ward_count?: number;
    };
}

function StatusPill({ isDischarged, dcDate }: { isDischarged?: boolean; dcDate?: string | null }) {
    if (isDischarged) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                จำหน่ายแล้ว{dcDate ? ` (${formatThaiDate(dcDate)})` : ''}
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
            กำลัง Admit
        </span>
    );
}

export default function DoctorIpdHub({
    recentNotes = [],
    recentSummaries = [],
    activeAdmissions = [],
    recentDischarges = [],
    stats = {},
}: Props) {
    const [selectedCategory, setSelectedCategory] = useState<'all' | IpdFormCategoryId>('all');
    const [formSearch, setFormSearch] = useState('');
    const [quickAnHn, setQuickAnHn] = useState('');
    const [censusTab, setCensusTab] = useState<'active' | 'legacy'>('active');
    const [patientFilter, setPatientFilter] = useState('');

    const breadcrumbs: BreadcrumbItem[] = [{ title: 'Doctor IPD', href: '/ipd' }];

    const filteredForms = useMemo(() => {
        const q = formSearch.trim().toLowerCase();
        return IPD_FORMS_REGISTRY.filter((form) => {
            if (selectedCategory !== 'all' && form.category !== selectedCategory) return false;
            if (!q) return true;
            return (
                form.title.toLowerCase().includes(q) ||
                form.thaiTitle.toLowerCase().includes(q) ||
                form.description.toLowerCase().includes(q)
            );
        });
    }, [selectedCategory, formSearch]);

    const filteredActive = useMemo(() => {
        const q = patientFilter.trim().toLowerCase();
        if (!q) return activeAdmissions;
        return activeAdmissions.filter(
            (r) =>
                (r.patient_name || r.name || '').toLowerCase().includes(q) ||
                (r.an || '').toLowerCase().includes(q) ||
                (r.hn || '').toLowerCase().includes(q) ||
                (r.ward_name || r.ward || '').toLowerCase().includes(q)
        );
    }, [activeAdmissions, patientFilter]);

    const filteredDischarges = useMemo(() => {
        const q = patientFilter.trim().toLowerCase();
        if (!q) return recentDischarges;
        return recentDischarges.filter(
            (r) =>
                (r.patient_name || r.name || '').toLowerCase().includes(q) ||
                (r.an || '').toLowerCase().includes(q) ||
                (r.hn || '').toLowerCase().includes(q) ||
                (r.ward_name || r.ward || '').toLowerCase().includes(q)
        );
    }, [recentDischarges, patientFilter]);

    const handleOpenQuickChart = (e: React.FormEvent) => {
        e.preventDefault();
        const val = quickAnHn.trim();
        if (!val) return;
        router.visit(`/ipd/charts/${encodeURIComponent(val)}`);
    };

    const patientContext = quickAnHn.trim() ? { an: quickAnHn.trim() } : undefined;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Doctor IPD — ศูนย์รวมเอกสารและแฟ้มประวัติผู้ป่วยใน" />

            <div className="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                <DoctorIpdSubNav activeSection="hub" patientContext={patientContext} />

                {/* Hero Command Hub Banner */}
                <div className="mb-5 rounded-2xl border border-slate-200 bg-gradient-to-br from-slate-900 via-emerald-950 to-slate-900 p-6 text-white shadow-lg">
                    <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="space-y-2">
                            <div className="inline-flex items-center gap-2 rounded-full bg-emerald-500/20 px-3 py-1 text-xs font-semibold text-emerald-200">
                                <Sparkles className="h-3.5 w-3.5" />
                                <span>Doctor IPD Workspace • โรงพยาบาลค่ายสุรสิงหนาท</span>
                            </div>
                            <h1 className="text-2xl font-bold sm:text-3xl">
                                ศูนย์รวมงานแพทย์ผู้ป่วยใน (Doctor IPD)
                            </h1>
                            <p className="max-w-2xl text-sm text-slate-300">
                                เปิดอ่านแฟ้มประวัติผู้ป่วยในแบบพลิกหน้า (IPD Chart), เขียนด้วยปากกา + Thai OCR, บันทึกด้วยเสียง และค้นหาเคสเก่าที่จำหน่ายแล้วมาแก้ไข
                            </p>
                        </div>

                        <div className="w-full max-w-md space-y-2 rounded-xl border border-white/15 bg-white/10 p-3 backdrop-blur">
                            <div className="text-xs font-semibold text-emerald-200">
                                เปิดแฟ้มประวัติผู้ป่วยปัจจุบัน หรือค้นหาข้อมูลเก่าด้วย AN / HN
                            </div>
                            <form onSubmit={handleOpenQuickChart} className="flex gap-2">
                                <input
                                    type="text"
                                    value={quickAnHn}
                                    onChange={(e) => setQuickAnHn(e.target.value)}
                                    placeholder="ระบุ AN หรือ HN (เช่น 690001234)"
                                    className="w-full rounded-lg bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none"
                                />
                                <button
                                    type="submit"
                                    className="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-indigo-500 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-400"
                                >
                                    <BookOpen className="h-4 w-4" />
                                    <span>เปิดแฟ้ม</span>
                                </button>
                            </form>
                        </div>
                    </div>

                    {/* Quick KPI Row */}
                    <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
                        <Link
                            href="/ipd/charts"
                            className="rounded-xl border border-white/10 bg-white/5 p-3 transition-colors hover:bg-white/10"
                        >
                            <div className="text-xs text-slate-300">ผู้ป่วยในปัจจุบัน</div>
                            <div className="mt-1 text-2xl font-bold text-white">
                                {stats.active_ward_count ?? activeAdmissions.length}
                            </div>
                        </Link>
                        <Link
                            href="/ipd/admission-notes"
                            className="rounded-xl border border-white/10 bg-white/5 p-3 transition-colors hover:bg-white/10"
                        >
                            <div className="text-xs text-slate-300">Admission Note</div>
                            <div className="mt-1 text-2xl font-bold text-emerald-300">
                                {stats.total_notes ?? recentNotes.length}
                            </div>
                        </Link>
                        <Link
                            href="/ipd/inpatient-summaries"
                            className="rounded-xl border border-white/10 bg-white/5 p-3 transition-colors hover:bg-white/10"
                        >
                            <div className="text-xs text-slate-300">Admit Summary</div>
                            <div className="mt-1 text-2xl font-bold text-blue-300">
                                {stats.total_inpatient_summaries ?? 0}
                            </div>
                        </Link>
                        <Link
                            href="/ipd/discharge-summaries"
                            className="rounded-xl border border-white/10 bg-white/5 p-3 transition-colors hover:bg-white/10"
                        >
                            <div className="text-xs text-slate-300">Discharge Summary</div>
                            <div className="mt-1 text-2xl font-bold text-teal-300">
                                {stats.total_summaries ?? recentSummaries.length}
                            </div>
                        </Link>
                        <Link
                            href="/ipd/charts"
                            className="rounded-xl border border-white/10 bg-white/5 p-3 transition-colors hover:bg-white/10"
                        >
                            <div className="text-xs text-slate-300">ประวัติการแก้ไข (Revisions)</div>
                            <div className="mt-1 flex items-center gap-2 text-2xl font-bold text-indigo-300">
                                <History className="h-5 w-5" />
                                <span>{stats.total_revisions ?? 0}</span>
                            </div>
                        </Link>
                    </div>
                </div>

                {/* Microphone & Platform Permission Bar */}
                <div className="mb-6">
                    <DoctorVoicePermissionBar />
                </div>

                {/* Primary Patient Roster: Current Active Inpatients vs Archive/Old Discharged Cases */}
                <div className="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setCensusTab('active')}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all ${
                                    censusTab === 'active'
                                        ? 'bg-emerald-600 text-white shadow-sm'
                                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                }`}
                            >
                                <Users className="h-4 w-4" />
                                <span>ผู้ป่วยในปัจจุบัน (กำลังรักษาอยู่)</span>
                                <span
                                    className={`rounded-full px-2 py-0.5 text-[11px] ${
                                        censusTab === 'active'
                                            ? 'bg-emerald-800 text-emerald-100'
                                            : 'bg-white text-slate-700'
                                    }`}
                                >
                                    {activeAdmissions.length}
                                </span>
                            </button>

                            <button
                                type="button"
                                onClick={() => setCensusTab('legacy')}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-bold transition-all ${
                                    censusTab === 'legacy'
                                        ? 'bg-amber-600 text-white shadow-sm'
                                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200'
                                }`}
                            >
                                <Archive className="h-4 w-4" />
                                <span>เลือกข้อมูลเก่า / จำหน่ายแล้วมาแก้ไข</span>
                                <span
                                    className={`rounded-full px-2 py-0.5 text-[11px] ${
                                        censusTab === 'legacy'
                                            ? 'bg-amber-800 text-amber-100'
                                            : 'bg-white text-slate-700'
                                    }`}
                                >
                                    {recentDischarges.length}
                                </span>
                            </button>
                        </div>

                        <div className="flex items-center gap-2">
                            <div className="relative w-full sm:w-64">
                                <Search className="pointer-events-none absolute top-2.5 left-3 h-3.5 w-3.5 text-slate-400" />
                                <input
                                    type="text"
                                    value={patientFilter}
                                    onChange={(e) => setPatientFilter(e.target.value)}
                                    placeholder="กรองชื่อ, AN, HN หรือ Ward..."
                                    className="w-full rounded-lg border border-slate-200 bg-slate-50 py-1.5 pr-3 pl-8 text-xs focus:border-indigo-500 focus:bg-white focus:outline-none"
                                />
                            </div>
                            <Link
                                href="/ipd/charts"
                                className="shrink-0 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                            >
                                ค้นหาในคลังแฟ้มทั้งหมด →
                            </Link>
                        </div>
                    </div>

                    {censusTab === 'active' ? (
                        filteredActive.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 py-8 text-center text-xs text-slate-500">
                                ไม่พบผู้ป่วยในที่กำลังรักษาอยู่ในขณะนี้ (ดูข้อมูลผู้ป่วยที่จำหน่ายแล้วได้ที่แท็บ &ldquo;เลือกข้อมูลเก่า / จำหน่ายแล้วมาแก้ไข&rdquo;)
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                                {filteredActive.map((adm) => (
                                    <div
                                        key={adm.an}
                                        className="flex flex-col justify-between rounded-xl border border-emerald-200/80 bg-emerald-50/30 p-3.5 shadow-2xs"
                                    >
                                        <div>
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <div className="truncate text-sm font-bold text-slate-900">
                                                        {adm.patient_name || adm.name || '-'}
                                                    </div>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-2 font-mono text-[11px] text-slate-600">
                                                        <span className="rounded bg-indigo-50 px-1.5 py-0.5 font-semibold text-indigo-700">
                                                            AN {adm.an}
                                                        </span>
                                                        <span>HN {adm.hn}</span>
                                                    </div>
                                                </div>
                                                <StatusPill isDischarged={false} />
                                            </div>
                                            <div className="mt-2 text-xs text-slate-600">
                                                {adm.ward_name || adm.ward || 'หอผู้ป่วยใน'} • Admit:{' '}
                                                {adm.admit_date || formatThaiDate(adm.regdate)}
                                            </div>
                                        </div>

                                        <div className="mt-3 flex flex-wrap items-center gap-1.5 border-t border-emerald-100 pt-2.5">
                                            <Link
                                                href={`/ipd/charts/${encodeURIComponent(adm.an)}`}
                                                className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700"
                                            >
                                                <BookOpen className="h-3.5 w-3.5" />
                                                <span>เปิดแฟ้ม IPD Chart</span>
                                            </Link>
                                            <Link
                                                href={buildIpdFormUrl('/ipd/admission-notes/create', {
                                                    an: adm.an,
                                                    hn: adm.hn,
                                                })}
                                                className="rounded-lg border border-emerald-300 bg-white px-2 py-1.5 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50"
                                                title="บันทึก Admission Note"
                                            >
                                                + Admit
                                            </Link>
                                            <Link
                                                href={buildIpdFormUrl('/ipd/inpatient-summaries/create', {
                                                    an: adm.an,
                                                    hn: adm.hn,
                                                })}
                                                className="rounded-lg border border-blue-300 bg-white px-2 py-1.5 text-[11px] font-semibold text-blue-700 hover:bg-blue-50"
                                                title="บันทึก Admit Summary"
                                            >
                                                + Admit Summary
                                            </Link>
                                            <Link
                                                href={buildIpdFormUrl('/ipd/discharge-summaries/create', {
                                                    an: adm.an,
                                                    hn: adm.hn,
                                                })}
                                                className="rounded-lg border border-teal-300 bg-white px-2 py-1.5 text-[11px] font-semibold text-teal-700 hover:bg-teal-50"
                                                title="บันทึก Discharge Summary"
                                            >
                                                + D/C
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )
                    ) : filteredDischarges.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 py-8 text-center text-xs text-slate-500">
                            ไม่พบประวัติผู้ป่วยที่จำหน่ายแล้วตรงตามคำค้นหา
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                            {filteredDischarges.map((d) => (
                                <div
                                    key={`legacy-${d.an}`}
                                    className="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 shadow-2xs"
                                >
                                    <div>
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <div className="truncate text-sm font-bold text-slate-900">
                                                    {d.patient_name || d.name || '-'}
                                                </div>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-2 font-mono text-[11px] text-slate-600">
                                                    <span className="rounded bg-slate-200/80 px-1.5 py-0.5 font-semibold text-slate-800">
                                                        AN {d.an}
                                                    </span>
                                                    <span>HN {d.hn}</span>
                                                </div>
                                            </div>
                                            <StatusPill
                                                isDischarged
                                                dcDate={d.dchdate || d.dc_date || null}
                                            />
                                        </div>
                                        <div className="mt-2 text-xs text-slate-600">
                                            {d.ward_name || d.ward || '-'} • Admit:{' '}
                                            {d.admit_date || formatThaiDate(d.regdate)}
                                        </div>
                                    </div>

                                    <div className="mt-3 flex flex-wrap items-center gap-1.5 border-t border-slate-200/80 pt-2.5">
                                        <Link
                                            href={`/ipd/charts/${encodeURIComponent(d.an)}`}
                                            className="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-amber-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-amber-700"
                                        >
                                            <BookOpen className="h-3.5 w-3.5" />
                                            <span>เปิดแฟ้มเก่า / แก้ไข</span>
                                        </Link>
                                        <Link
                                            href={buildIpdFormUrl('/ipd/discharge-summaries/create', {
                                                an: d.an,
                                                hn: d.hn,
                                            })}
                                            className="rounded-lg border border-teal-300 bg-white px-2.5 py-1.5 text-[11px] font-semibold text-teal-700 hover:bg-teal-50"
                                        >
                                            + D/C Summary
                                        </Link>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Scalable Categorized Form Catalog */}
                <div className="mb-8 rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
                    <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-lg font-bold text-slate-900">
                                หมวดหมู่แบบฟอร์ม Doctor IPD
                            </h2>
                            <p className="text-xs text-slate-500">
                                เลือกสร้างเอกสารหรือจัดการแบบฟอร์มแยกตามระยะการดูแลผู้ป่วยใน (พร้อมรองรับฟอร์มใหม่ในอนาคต)
                            </p>
                        </div>

                        <div className="relative w-full sm:w-64">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-slate-400" />
                            <input
                                type="text"
                                value={formSearch}
                                onChange={(e) => setFormSearch(e.target.value)}
                                placeholder="ค้นหาแบบฟอร์ม..."
                                className="w-full rounded-lg border border-slate-200 bg-slate-50 py-1.5 pr-3 pl-9 text-sm focus:border-emerald-500 focus:bg-white focus:outline-none"
                            />
                        </div>
                    </div>

                    <div className="mb-4 flex flex-wrap gap-1.5">
                        <button
                            type="button"
                            onClick={() => setSelectedCategory('all')}
                            className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                                selectedCategory === 'all'
                                    ? 'bg-slate-900 text-white'
                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                            }`}
                        >
                            ทั้งหมด ({IPD_FORMS_REGISTRY.length})
                        </button>
                        {IPD_FORM_CATEGORIES.map((cat) => (
                            <button
                                key={cat.id}
                                type="button"
                                onClick={() => setSelectedCategory(cat.id)}
                                className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                                    selectedCategory === cat.id
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                }`}
                            >
                                {cat.thaiLabel}
                            </button>
                        ))}
                    </div>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {filteredForms.map((form) => {
                            const isActive = form.status === 'active';
                            const catInfo = IPD_FORM_CATEGORIES.find((c) => c.id === form.category);
                            const createUrl = form.createUrl
                                ? buildIpdFormUrl(form.createUrl, patientContext)
                                : undefined;

                            return (
                                <div
                                    key={form.id}
                                    className={`flex flex-col justify-between rounded-xl border p-4 transition-all ${
                                        isActive
                                            ? 'border-slate-200 bg-white shadow-2xs hover:border-emerald-300 hover:shadow-md'
                                            : 'border-dashed border-slate-200 bg-slate-50/70'
                                    }`}
                                >
                                    <div>
                                        <div className="mb-2 flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-2.5">
                                                <div
                                                    className={`rounded-lg p-2 ${
                                                        isActive
                                                            ? form.id === 'discharge_summary'
                                                                ? 'bg-teal-100 text-teal-700'
                                                                : 'bg-emerald-100 text-emerald-700'
                                                            : 'bg-slate-200 text-slate-500'
                                                    }`}
                                                >
                                                    {renderIpdFormIcon(form.icon, 'h-5 w-5')}
                                                </div>
                                                <div>
                                                    <h3 className="text-sm font-bold text-slate-900">
                                                        {form.title}
                                                    </h3>
                                                    {catInfo && (
                                                        <span
                                                            className={`inline-block rounded border px-1.5 py-0.5 text-[10px] font-medium ${catInfo.accentClass}`}
                                                        >
                                                            {catInfo.thaiLabel}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            <span
                                                className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                    isActive
                                                        ? 'bg-emerald-100 text-emerald-700'
                                                        : 'bg-slate-200 text-slate-600'
                                                }`}
                                            >
                                                {form.badgeText || (isActive ? 'พร้อมใช้งาน' : 'Planned')}
                                            </span>
                                        </div>

                                        <p className="mt-2 text-xs leading-relaxed text-slate-600">
                                            {form.description}
                                        </p>
                                    </div>

                                    <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                                        {form.voiceReady ? (
                                            <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                                                <Mic className="h-3 w-3" />
                                                รองรับกรอกเสียง
                                            </span>
                                        ) : (
                                            <span className="text-[11px] text-slate-400">
                                                โครงสร้างรอเปิดใช้งาน
                                            </span>
                                        )}

                                        {isActive && createUrl ? (
                                            <div className="flex items-center gap-1.5">
                                                {form.indexUrl && (
                                                    <Link
                                                        href={form.indexUrl}
                                                        className="rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100"
                                                    >
                                                        รายการทั้งหมด
                                                    </Link>
                                                )}
                                                <Link
                                                    href={createUrl}
                                                    className={`inline-flex items-center gap-1 rounded-lg px-3 py-1 text-xs font-semibold text-white ${
                                                        form.id === 'discharge_summary'
                                                            ? 'bg-teal-600 hover:bg-teal-700'
                                                            : 'bg-emerald-600 hover:bg-emerald-700'
                                                    }`}
                                                >
                                                    <Plus className="h-3.5 w-3.5" />
                                                    <span>สร้างฟอร์ม</span>
                                                </Link>
                                            </div>
                                        ) : (
                                            <span className="rounded-lg bg-slate-200/80 px-2.5 py-1 text-[11px] font-medium text-slate-500">
                                                Coming Soon
                                            </span>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </div>

                {/* Saved Documents History (with explicit กำลัง Admit / จำหน่ายแล้ว badges) */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Saved Admission Notes */}
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="mb-3 flex items-center justify-between border-b border-slate-100 pb-2">
                            <div className="flex items-center gap-2">
                                <FilePlus2 className="h-4 w-4 text-emerald-600" />
                                <h3 className="text-sm font-bold text-slate-900">
                                    เอกสาร Admission Note ที่บันทึกไว้ (กดเปิดแก้ไขได้)
                                </h3>
                            </div>
                            <Link
                                href="/ipd/admission-notes"
                                className="text-xs font-semibold text-emerald-600 hover:underline"
                            >
                                ดูทั้งหมด
                            </Link>
                        </div>

                        {recentNotes.length === 0 ? (
                            <p className="py-8 text-center text-xs text-slate-400">
                                ยังไม่มี Admission Note ที่บันทึกไว้
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {recentNotes.slice(0, 6).map((note) => (
                                    <div
                                        key={note.id}
                                        className="rounded-lg border border-slate-100 bg-slate-50/70 p-2.5"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex min-w-0 items-center gap-2">
                                                <Link
                                                    href={`/ipd/admission-notes/${note.id}/edit`}
                                                    className="truncate text-xs font-bold text-slate-800 hover:text-emerald-700"
                                                >
                                                    {note.patient_name}
                                                </Link>
                                                <StatusPill
                                                    isDischarged={note.is_discharged}
                                                    dcDate={note.hosxp_dchdate}
                                                />
                                            </div>
                                            <span className="font-mono text-[11px] text-slate-500">
                                                AN {note.an || note.hn}
                                            </span>
                                        </div>
                                        <div className="mt-1.5 flex items-center justify-between text-[11px] text-slate-500">
                                            <span className="truncate">
                                                {note.provisional_diagnosis || 'ไม่ระบุ Dx'}
                                            </span>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <Link
                                                    href={`/ipd/admission-notes/${note.id}/edit`}
                                                    className="font-semibold text-emerald-700 hover:underline"
                                                >
                                                    แก้ไขฟอร์ม
                                                </Link>
                                                <Link
                                                    href={`/ipd/charts/${encodeURIComponent(
                                                        note.an || note.hn
                                                    )}`}
                                                    className="font-semibold text-indigo-600 hover:underline"
                                                >
                                                    เปิดแฟ้ม →
                                                </Link>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Saved Discharge Summaries */}
                    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
                        <div className="mb-3 flex items-center justify-between border-b border-slate-100 pb-2">
                            <div className="flex items-center gap-2">
                                <FileCheck2 className="h-4 w-4 text-teal-600" />
                                <h3 className="text-sm font-bold text-slate-900">
                                    เอกสาร Discharge Summary ที่บันทึกไว้ (กดเปิดแก้ไขได้)
                                </h3>
                            </div>
                            <Link
                                href="/ipd/discharge-summaries"
                                className="text-xs font-semibold text-teal-600 hover:underline"
                            >
                                ดูทั้งหมด
                            </Link>
                        </div>

                        {recentSummaries.length === 0 ? (
                            <div className="py-8 text-center text-xs text-slate-400">
                                <p>ยังไม่มี Discharge Summary ที่บันทึกไว้</p>
                                <p className="mt-1 text-[11px]">
                                    สามารถเลือกผู้ป่วยจากแท็บ &ldquo;เลือกข้อมูลเก่า / จำหน่ายแล้วมาแก้ไข&rdquo; ด้านบนเพื่อสร้างหรือแก้ไขได้เลย
                                </p>
                            </div>
                        ) : (
                            <div className="space-y-2">
                                {recentSummaries.slice(0, 6).map((sum) => (
                                    <div
                                        key={sum.id}
                                        className="rounded-lg border border-slate-100 bg-slate-50/70 p-2.5"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex min-w-0 items-center gap-2">
                                                <Link
                                                    href={`/ipd/discharge-summaries/${sum.id}/edit`}
                                                    className="truncate text-xs font-bold text-slate-800 hover:text-teal-700"
                                                >
                                                    {sum.patient_name}
                                                </Link>
                                                <StatusPill
                                                    isDischarged={sum.is_discharged}
                                                    dcDate={sum.hosxp_dchdate || sum.dc_date}
                                                />
                                            </div>
                                            <span className="font-mono text-[11px] text-slate-500">
                                                AN {sum.an || sum.hn}
                                            </span>
                                        </div>
                                        <div className="mt-1.5 flex items-center justify-between text-[11px] text-slate-500">
                                            <span className="truncate">{sum.final_diag || 'ไม่ระบุ Final Dx'}</span>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <Link
                                                    href={`/ipd/discharge-summaries/${sum.id}/edit`}
                                                    className="font-semibold text-teal-700 hover:underline"
                                                >
                                                    แก้ไขฟอร์ม
                                                </Link>
                                                <Link
                                                    href={`/ipd/charts/${encodeURIComponent(
                                                        sum.an || sum.hn
                                                    )}`}
                                                    className="font-semibold text-indigo-600 hover:underline"
                                                >
                                                    เปิดแฟ้ม →
                                                </Link>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
