import React, { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    Activity,
    BookOpen,
    ChevronDown,
    ClipboardList,
    FileCheck2,
    FilePlus2,
    LayoutGrid,
    MessageSquarePlus,
    Mic,
    Plus,
    Search,
    Sparkles,
    Stethoscope,
} from 'lucide-react';
import {
    buildIpdFormUrl,
    IPD_FORM_CATEGORIES,
    IPD_FORMS_REGISTRY,
    IpdFormDefinition,
} from '../config/ipdFormsRegistry';

export type DoctorIpdNavSection =
    | 'hub'
    | 'charts'
    | 'admission_note'
    | 'inpatient_summary'
    | 'discharge_summary';

interface DoctorIpdSubNavProps {
    activeSection: DoctorIpdNavSection;
    patientContext?: {
        an?: string | null;
        hn?: string | null;
        patientName?: string | null;
    };
}

export function renderIpdFormIcon(icon: IpdFormDefinition['icon'], className = 'w-4 h-4') {
    switch (icon) {
        case 'admission':
            return <FilePlus2 className={className} />;
        case 'discharge':
            return <FileCheck2 className={className} />;
        case 'progress':
            return <ClipboardList className={className} />;
        case 'order':
            return <Stethoscope className={className} />;
        case 'operative':
            return <Activity className={className} />;
        case 'consult':
            return <MessageSquarePlus className={className} />;
    }
}

export default function DoctorIpdSubNav({ activeSection, patientContext }: DoctorIpdSubNavProps) {
    const [switcherOpen, setSwitcherOpen] = useState(false);
    const [searchQuery, setSearchQuery] = useState('');

    const activeForms = useMemo(
        () => IPD_FORMS_REGISTRY.filter((f) => f.status === 'active'),
        []
    );

    const filteredForms = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return IPD_FORMS_REGISTRY;
        return IPD_FORMS_REGISTRY.filter(
            (f) =>
                f.title.toLowerCase().includes(q) ||
                f.thaiTitle.toLowerCase().includes(q) ||
                f.description.toLowerCase().includes(q)
        );
    }, [searchQuery]);

    const chartIdentifier = patientContext?.an || patientContext?.hn;

    return (
        <div className="mb-4 rounded-xl border border-slate-200 bg-white/95 shadow-sm backdrop-blur print:hidden">
            <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5 sm:px-4">
                {/* Left primary tabs */}
                <div className="flex flex-wrap items-center gap-1.5">
                    <Link
                        href="/ipd"
                        className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-all ${
                            activeSection === 'hub'
                                ? 'bg-slate-900 text-white shadow-sm'
                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                        }`}
                    >
                        <LayoutGrid className="h-3.5 w-3.5" />
                        <span>ศูนย์รวม Doctor IPD</span>
                    </Link>

                    <Link
                        href={chartIdentifier ? `/ipd/charts/${encodeURIComponent(chartIdentifier)}` : '/ipd/charts'}
                        className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-all ${
                            activeSection === 'charts'
                                ? 'bg-indigo-600 text-white shadow-sm'
                                : 'text-slate-600 hover:bg-indigo-50 hover:text-indigo-700'
                        }`}
                    >
                        <BookOpen className="h-3.5 w-3.5" />
                        <span>แฟ้มประวัติ (IPD Chart)</span>
                    </Link>

                    <span className="mx-1 hidden h-4 w-px bg-slate-200 sm:inline-block" />

                    {activeForms.map((form) => {
                        const isCurrent =
                            (form.id === 'admission_note' && activeSection === 'admission_note') ||
                            (form.id === 'inpatient_summary' && activeSection === 'inpatient_summary') ||
                            (form.id === 'discharge_summary' && activeSection === 'discharge_summary');
                        const targetUrl = form.indexUrl || '/ipd';
                        return (
                            <Link
                                key={form.id}
                                href={targetUrl}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-all ${
                                    isCurrent
                                        ? form.id === 'discharge_summary'
                                            ? 'bg-teal-600 text-white shadow-sm'
                                            : form.id === 'inpatient_summary'
                                                ? 'bg-blue-600 text-white shadow-sm'
                                                : 'bg-emerald-600 text-white shadow-sm'
                                        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                }`}
                            >
                                {renderIpdFormIcon(form.icon, 'h-3.5 w-3.5')}
                                <span>{form.shortTitle}</span>
                            </Link>
                        );
                    })}
                </div>

                {/* Right: Scalable Form Switcher + Context Pill */}
                <div className="relative flex items-center gap-2">
                    {patientContext?.an && (
                        <span className="hidden items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-medium text-indigo-700 lg:inline-flex">
                            AN: <strong className="font-mono">{patientContext.an}</strong>
                            {patientContext.patientName ? ` • ${patientContext.patientName}` : ''}
                        </span>
                    )}

                    <span
                        className="hidden items-center gap-1 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-medium text-emerald-700 md:inline-flex"
                        title="ฟอร์มรองรับการพิมพ์ด้วยเสียงบน Android, Apple และคอมพิวเตอร์"
                    >
                        <Mic className="h-3 w-3" />
                        <span>Voice Ready</span>
                    </span>

                    <div className="relative">
                        <button
                            type="button"
                            onClick={() => setSwitcherOpen((prev) => !prev)}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                        >
                            <Sparkles className="h-3.5 w-3.5 text-amber-500" />
                            <span>เลือกแบบฟอร์มทั้งหมด</span>
                            <span className="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-700">
                                {IPD_FORMS_REGISTRY.length}
                            </span>
                            <ChevronDown className={`h-3.5 w-3.5 transition-transform ${switcherOpen ? 'rotate-180' : ''}`} />
                        </button>

                        {switcherOpen && (
                            <>
                                <div
                                    className="fixed inset-0 z-30"
                                    onClick={() => setSwitcherOpen(false)}
                                />
                                <div className="absolute right-0 z-40 mt-2 w-[340px] max-w-[calc(100vw-2rem)] rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                                    <div className="relative mb-2.5">
                                        <Search className="pointer-events-none absolute top-2.5 left-2.5 h-3.5 w-3.5 text-slate-400" />
                                        <input
                                            type="text"
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            placeholder="ค้นหาชื่อแบบฟอร์ม IPD..."
                                            className="w-full rounded-lg border border-slate-200 bg-slate-50 py-1.5 pr-3 pl-8 text-xs text-slate-800 placeholder:text-slate-400 focus:border-emerald-500 focus:bg-white focus:outline-none"
                                        />
                                    </div>

                                    <div className="max-h-80 space-y-3 overflow-y-auto pr-1">
                                        {IPD_FORM_CATEGORIES.map((category) => {
                                            const items = filteredForms.filter((f) => f.category === category.id);
                                            if (items.length === 0) return null;
                                            return (
                                                <div key={category.id}>
                                                    <div className="mb-1 flex items-center justify-between px-1">
                                                        <span className="text-[11px] font-bold tracking-wide text-slate-500 uppercase">
                                                            {category.thaiLabel}
                                                        </span>
                                                        <span className="text-[10px] text-slate-400">{category.label}</span>
                                                    </div>
                                                    <div className="space-y-1">
                                                        {items.map((form) => {
                                                            const isActive = form.status === 'active';
                                                            const createHref = form.createUrl
                                                                ? buildIpdFormUrl(form.createUrl, patientContext)
                                                                : undefined;
                                                            return (
                                                                <div
                                                                    key={form.id}
                                                                    className={`flex items-center justify-between gap-2 rounded-lg border p-2 transition-colors ${
                                                                        isActive
                                                                            ? 'border-slate-200 bg-white hover:border-emerald-300 hover:bg-emerald-50/40'
                                                                            : 'border-dashed border-slate-200 bg-slate-50/70 opacity-75'
                                                                    }`}
                                                                >
                                                                    <div className="flex min-w-0 items-start gap-2">
                                                                        <div
                                                                            className={`mt-0.5 rounded-md p-1.5 ${
                                                                                isActive
                                                                                    ? 'bg-emerald-100 text-emerald-700'
                                                                                    : 'bg-slate-200 text-slate-500'
                                                                            }`}
                                                                        >
                                                                            {renderIpdFormIcon(form.icon, 'h-3.5 w-3.5')}
                                                                        </div>
                                                                        <div className="min-w-0">
                                                                            <div className="flex items-center gap-1.5">
                                                                                <span className="truncate text-xs font-semibold text-slate-800">
                                                                                    {form.title}
                                                                                </span>
                                                                                {!isActive && (
                                                                                    <span className="shrink-0 rounded bg-slate-200 px-1.5 py-0.5 text-[9px] font-medium text-slate-600">
                                                                                        Planned
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                            <p className="truncate text-[11px] text-slate-500">
                                                                                {form.description}
                                                                            </p>
                                                                        </div>
                                                                    </div>

                                                                    {isActive && createHref && (
                                                                        <div className="flex shrink-0 items-center gap-1">
                                                                            {form.indexUrl && (
                                                                                <Link
                                                                                    href={form.indexUrl}
                                                                                    onClick={() => setSwitcherOpen(false)}
                                                                                    className="rounded border border-slate-200 px-2 py-1 text-[11px] font-medium text-slate-600 hover:bg-slate-100"
                                                                                >
                                                                                    รายการ
                                                                                </Link>
                                                                            )}
                                                                            <Link
                                                                                href={createHref}
                                                                                onClick={() => setSwitcherOpen(false)}
                                                                                className="inline-flex items-center gap-0.5 rounded bg-emerald-600 px-2 py-1 text-[11px] font-semibold text-white hover:bg-emerald-700"
                                                                            >
                                                                                <Plus className="h-3 w-3" />
                                                                                สร้าง
                                                                            </Link>
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            );
                                                        })}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
