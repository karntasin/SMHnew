import React, { useState, useEffect, useMemo, useRef } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Progress } from '@/components/ui/progress';
import {
    Save,
    CheckCircle2,
    XCircle,
    MinusCircle,
    Zap,
    Loader2,
    Sparkles,
    Keyboard,
    QrCode,
    Check,
    ChevronDown,
    ChevronUp,
    FileSearch,
    AlertTriangle,
    Info,
} from 'lucide-react';
import axios from '@/lib/axios';
import { toast } from 'sonner';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { QualityPage, Panel, StatusPill, qualityInput } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import ChartStickerModal from './ChartStickerModal';

interface Criteria {
    id: number;
    code: string;
    group_key?: string | null;
    group_title?: string | null;
    name: string;
    name_en: string | null;
    description: string | null;
    audit_guide: string | null;
    data_type: string;
    max_score: number;
    is_required: boolean;
    is_bonus: boolean;
    is_deduction: boolean;
}

interface Category {
    id: number;
    code: string;
    audit_type: string;
    section_key: string;
    name: string;
    hint?: string | null;
    is_conditional: boolean;
    criteria: Criteria[];
}

interface AuditDetail {
    id: number;
    mra2_criteria_id: number;
    category?: string | null;
    item_code?: string | null;
    item_description?: string | null;
    result: 'pass' | 'fail' | 'na' | 'pending';
    max_score: number;
    obtained_score: number;
    auditor_comment?: string | null;
    error_type?: string | null;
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
    discharge_date: string | null;
    department: string | null;
    ward_name: string | null;
    doctor_name: string | null;
    chief_complaint: string | null;
    pdx: string | null;
    status: 'pending' | 'in_progress' | 'audited' | 'corrected';
    audit_type: 'opd' | 'ipd';
    audit_target: string;
    summary_notes?: string | null;
    details: AuditDetail[];
}

interface Props {
    audit: Audit;
    categories: Category[];
}

const COMMON_REASONS = [
    'ไม่พบลายมือชื่อแพทย์',
    'ใช้คำย่อไม่เป็นไปตามมาตรฐาน',
    'ขาดการบันทึกประวัติ 5W 2H',
    'ไม่มีการระบุเหตุผลการใช้ยา NED',
    'ไม่พบใบยินยอมการรักษา/หัตถการ',
    'บันทึกสัญญาณชีพไม่ครบถ้วน',
    'ไม่มีการลงวันเวลาที่สั่งการรักษา',
];

export default function Mra2AuditForm({ audit, categories }: Props) {
    // Flatten criteria list with detail references
    const [detailMap, setDetailMap] = useState<Record<number, AuditDetail>>(() => {
        const map: Record<number, AuditDetail> = {};
        audit.details.forEach((d) => {
            map[d.mra2_criteria_id] = { ...d };
        });
        return map;
    });

    const [summaryNotes, setSummaryNotes] = useState(audit.summary_notes || '');
    const [saving, setSaving] = useState(false);
    const [autoChecking, setAutoChecking] = useState(false);
    const [autoEvidence, setAutoEvidence] = useState<Record<string, any>>({});
    const [focusedIndex, setFocusedIndex] = useState<number>(0);
    const [showStickerModal, setShowStickerModal] = useState(false);
    const [expandedCategories, setExpandedCategories] = useState<Record<number, boolean>>(() => {
        const exp: Record<number, boolean> = {};
        categories.forEach((cat) => {
            exp[cat.id] = true;
        });
        return exp;
    });

    // All active criteria in order
    const allCriteria = useMemo(() => {
        const list: { crit: Criteria; cat: Category }[] = [];
        categories.forEach((cat) => {
            cat.criteria.forEach((crit) => {
                list.push({ crit, cat });
            });
        });
        return list;
    }, [categories]);

    // Live Score Calculator
    const { totalMax, totalObtained, percentage, passCount, failCount, naCount } = useMemo(() => {
        let max = 0;
        let obtained = 0;
        let p = 0;
        let f = 0;
        let na = 0;

        Object.values(detailMap).forEach((d) => {
            const crit = categories
                .flatMap((c) => c.criteria)
                .find((c) => c.id === d.mra2_criteria_id);

            if (!crit) return;

            if (d.result === 'na') {
                na++;
                return;
            }

            const pts = Number(crit.max_score) || 1;

            if (crit.is_bonus) {
                // โบนัส: ไม่นำมาคิดเป็นตัวหาร (ไม่เพิ่ม max), เพิ่มคะแนนเฉพาะเมื่อผ่าน
                if (d.result === 'pass') {
                    p++;
                    obtained += pts;
                } else if (d.result === 'fail') {
                    f++;
                }
            } else if (crit.is_deduction) {
                // เกณฑ์หักคะแนน: ไม่เป็นตัวหาร, หักเมื่อไม่ผ่าน
                if (d.result === 'pass') {
                    p++;
                } else if (d.result === 'fail') {
                    f++;
                    obtained = Math.max(0, obtained - pts);
                }
            } else {
                // เกณฑ์มาตรฐาน: คิดเป็นตัวหาร (ยกเว้น N/A)
                max += pts;
                if (d.result === 'pass') {
                    p++;
                    obtained += pts;
                } else if (d.result === 'fail') {
                    f++;
                }
            }
        });

        const pct = max > 0 ? Math.min(100, Math.max(0, Math.round((obtained / max) * 1000) / 10)) : 0;
        return {
            totalMax: max,
            totalObtained: obtained,
            percentage: pct,
            passCount: p,
            failCount: f,
            naCount: na,
        };
    }, [detailMap, categories]);

    // Change result for a criteria
    const setResult = (criteriaId: number, result: 'pass' | 'fail' | 'na') => {
        setDetailMap((prev) => {
            const current = prev[criteriaId] || {};
            return {
                ...prev,
                [criteriaId]: {
                    ...current,
                    result,
                    obtained_score: result === 'pass' ? 1 : 0,
                },
            };
        });
    };

    // Set comment
    const setComment = (criteriaId: number, comment: string) => {
        setDetailMap((prev) => {
            const current = prev[criteriaId] || {};
            return {
                ...prev,
                [criteriaId]: {
                    ...current,
                    auditor_comment: comment,
                },
            };
        });
    };

    // Append common reason
    const appendCommonReason = (criteriaId: number, reason: string) => {
        setDetailMap((prev) => {
            const current = prev[criteriaId] || {};
            const old = current.auditor_comment ? current.auditor_comment + '; ' : '';
            return {
                ...prev,
                [criteriaId]: {
                    ...current,
                    result: 'fail',
                    auditor_comment: old + reason,
                },
            };
        });
    };

    // Auto-check against HOSxP
    const handleAutoCheck = async () => {
        setAutoChecking(true);
        try {
            const res = await axios.get(route('mra2.auto-check', audit.id));
            if (res.data.auto_checks) {
                setAutoEvidence(res.data.auto_checks);
                toast.success(
                    `ตรวจพบหลักฐานอัตโนมัติ ${res.data.evidence_found_count || 0} ข้อ (แนะนำผ่าน ${
                        res.data.auto_pass_count || 0
                    } ข้อ)`
                );
            }
        } catch (err: any) {
            toast.error(err.response?.data?.error || 'ไม่สามารถดึงหลักฐานจาก HOSxP ได้');
        } finally {
            setAutoChecking(false);
        }
    };

    // Auto-apply all verified pass items
    const handleApplyAutoPass = () => {
        let applied = 0;
        setDetailMap((prev) => {
            const next = { ...prev };
            allCriteria.forEach(({ crit }) => {
                const ev = autoEvidence[crit.code];
                if (ev && ev.passed === true) {
                    next[crit.id] = {
                        ...(next[crit.id] || {}),
                        result: 'pass',
                        obtained_score: 1,
                    };
                    applied++;
                }
            });
            return next;
        });
        toast.success(`อนุมัติข้อที่พบหลักฐานแล้ว ${applied} ข้อ`);
    };

    // Pass All remaining
    const handlePassAll = () => {
        setDetailMap((prev) => {
            const next = { ...prev };
            allCriteria.forEach(({ crit }) => {
                if (!next[crit.id] || next[crit.id].result === 'pending') {
                    next[crit.id] = {
                        ...(next[crit.id] || {}),
                        result: 'pass',
                        obtained_score: 1,
                    };
                }
            });
            return next;
        });
        toast.info('ตั้งค่าข้อที่เหลือเป็นผ่าน (Pass) ทั้งหมด');
    };

    // Save
    const handleSave = async (status: 'in_progress' | 'audited' = 'audited') => {
        setSaving(true);
        const payload = {
            results: Object.entries(detailMap).map(([criteriaId, d]) => ({
                id: d.id,
                result: d.result || 'pending',
                obtained_score: d.result === 'pass' ? 1 : 0,
                auditor_comment: d.auditor_comment || null,
                error_type: d.error_type || null,
            })),
            summary_notes: summaryNotes,
            status,
        };

        try {
            await axios.post(route('mra2.audit.save', audit.id), payload);
            toast.success(status === 'audited' ? 'บันทึกการตรวจประเมินเสร็จสมบูรณ์!' : 'บันทึกฉบับร่างสำเร็จ');
            if (status === 'audited') {
                setShowStickerModal(true);
            }
        } catch (err: any) {
            toast.error('เกิดข้อผิดพลาดในการบันทึกข้อมูล');
        } finally {
            setSaving(false);
        }
    };

    // Hotkey navigation
    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (['input', 'textarea'].includes((e.target as HTMLElement).tagName.toLowerCase())) {
                return;
            }

            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                handleSave('audited');
                return;
            }

            const current = allCriteria[focusedIndex];
            if (!current) return;

            if (e.key === '1') {
                e.preventDefault();
                setResult(current.crit.id, 'pass');
            } else if (e.key === '2') {
                e.preventDefault();
                setResult(current.crit.id, 'fail');
            } else if (e.key === '3') {
                e.preventDefault();
                setResult(current.crit.id, 'na');
            } else if (e.key === 'ArrowDown' || e.key === 'j') {
                e.preventDefault();
                setFocusedIndex((prev) => Math.min(allCriteria.length - 1, prev + 1));
            } else if (e.key === 'ArrowUp' || e.key === 'k') {
                e.preventDefault();
                setFocusedIndex((prev) => Math.max(0, prev - 1));
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [focusedIndex, allCriteria]);

    // Auto-scroll to focused criteria
    useEffect(() => {
        const current = allCriteria[focusedIndex];
        if (current) {
            const el = document.getElementById(`criteria-card-${current.crit.id}`);
            if (el) {
                el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }, [focusedIndex, allCriteria]);

    return (
        <QualityPage
            tone="emerald"
            icon={FileSearch}
            badge={`MRA 2 Audit · ${audit.audit_type.toUpperCase()}`}
            title={`ฟอร์มตรวจประเมิน MRA 2 (${audit.audit_type.toUpperCase()})`}
            subtitle={`ผู้ป่วย: ${maskPatientName(audit.patient_name)} (HN: ${audit.hn}) • ผู้ประเมินสามารถกดคีย์ลัด 1=ผ่าน, 2=ไม่ผ่าน, 3=N/A`}
            breadcrumbs={mra2Breadcrumbs({ title: 'ตรวจประเมิน', href: route('mra2.audit', audit.id) })}
            subNav={<Mra2SubNav active="mra2.index" />}
        >
            {/* Sticky Header: Score Bar & Hotkeys */}
            <div className="sticky top-2 z-20 bg-white/95 backdrop-blur shadow-md border border-slate-200 rounded-xl p-4 mb-6">
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    {/* Patient & Case Summary */}
                    <div>
                        <div className="flex items-center gap-2">
                            <span
                                className={cn(
                                    'text-xs font-bold px-2 py-0.5 rounded uppercase',
                                    audit.audit_type === 'ipd'
                                        ? 'bg-purple-100 text-purple-800'
                                        : 'bg-blue-100 text-blue-800'
                                )}
                            >
                                {audit.audit_type}
                            </span>
                            <span className="font-bold text-slate-800 text-sm">
                                {maskPatientName(audit.patient_name)}
                            </span>
                            <span className="text-xs font-mono text-slate-500">
                                HN: {audit.hn} {audit.an ? `• AN: ${audit.an}` : audit.vn ? `• VN: ${audit.vn}` : ''}
                            </span>
                        </div>
                        <div className="text-xs text-slate-500 mt-1">
                            {audit.ward_name || audit.department || 'แผนกผู้ป่วย'} • แพทย์:{' '}
                            {audit.doctor_name || '-'}
                        </div>
                    </div>

                    {/* Live Score Radial / Meter */}
                    <div className="flex items-center gap-6">
                        <div className="text-right">
                            <div className="text-2xl font-black text-slate-900 leading-none">
                                {percentage.toFixed(1)}%
                            </div>
                            <div className="text-[11px] font-semibold text-slate-500 mt-1">
                                {percentage >= 90 ? (
                                    <span className="text-emerald-700 font-bold">เกรด A • ดีเยี่ยม</span>
                                ) : percentage >= 80 ? (
                                    <span className="text-blue-700 font-bold">เกรด B • ดี</span>
                                ) : percentage >= 70 ? (
                                    <span className="text-amber-700 font-bold">เกรด C • ผ่านเกณฑ์</span>
                                ) : (
                                    <span className="text-rose-700 font-bold">เกรด D • ต้องปรับปรุง</span>
                                )}
                            </div>
                        </div>

                        {/* Counts Pill */}
                        <div className="flex items-center gap-1.5 text-xs">
                            <span className="px-2 py-1 bg-emerald-100 text-emerald-800 font-bold rounded">
                                ผ่าน: {passCount}
                            </span>
                            <span className="px-2 py-1 bg-rose-100 text-rose-800 font-bold rounded">
                                ไม่ผ่าน: {failCount}
                            </span>
                            <span className="px-2 py-1 bg-slate-100 text-slate-700 font-medium rounded">
                                N/A: {naCount}
                            </span>
                        </div>

                        {/* Save Buttons */}
                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={saving}
                                onClick={() => handleSave('in_progress')}
                                className="text-xs border-slate-300"
                            >
                                บันทึกฉบับร่าง
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                disabled={saving}
                                onClick={() => handleSave('audited')}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5 shadow-sm"
                            >
                                {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                บันทึกผลการตรวจ
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Progress bar */}
                <div className="mt-3">
                    <Progress
                        value={percentage}
                        className={cn(
                            'h-2',
                            percentage >= 80
                                ? '[&>div]:bg-emerald-600'
                                : percentage >= 70
                                ? '[&>div]:bg-amber-500'
                                : '[&>div]:bg-rose-500'
                        )}
                    />
                </div>

                {/* Quick Action Toolbar */}
                <div className="mt-3 pt-2.5 border-t flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            disabled={autoChecking}
                            onClick={handleAutoCheck}
                            className="h-7 text-xs gap-1.5 border-emerald-300 text-emerald-800 hover:bg-emerald-50"
                        >
                            {autoChecking ? (
                                <Loader2 className="w-3.5 h-3.5 animate-spin" />
                            ) : (
                                <Zap className="w-3.5 h-3.5 text-emerald-600" />
                            )}
                            ตรวจจับหลักฐาน HOSxP อัตโนมัติ
                        </Button>

                        {Object.keys(autoEvidence).length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={handleApplyAutoPass}
                                className="h-7 text-xs gap-1 border-blue-300 text-blue-800 hover:bg-blue-50"
                            >
                                <Sparkles className="w-3.5 h-3.5 text-blue-600" />
                                อนุมัติข้อที่มีหลักฐาน
                            </Button>
                        )}

                        <Button
                            type="button"
                            size="sm"
                            variant="ghost"
                            onClick={handlePassAll}
                            className="h-7 text-xs text-slate-600 hover:text-slate-900"
                        >
                            ตั้งเป็นผ่านทั้งหมด
                        </Button>
                    </div>

                    <div className="hidden sm:flex items-center gap-2 text-[11px] text-slate-400 font-mono">
                        <Keyboard className="w-3.5 h-3.5 text-slate-400" />
                        <span>คีย์ลัด: 1=ผ่าน | 2=ไม่ผ่าน | 3=N/A | ↓/↑=เลื่อนข้อ | Ctrl+S=บันทึก</span>
                    </div>
                </div>
            </div>

            {/* Categories & Criteria List */}
            <div className="space-y-6">
                {categories.map((cat, catIdx) => {
                    const isExpanded = expandedCategories[cat.id] ?? true;
                    const catCriteria = cat.criteria;

                    // Category Score (ไม่นำข้อโบนัส/หักคะแนน/NA มาคิดเป็นตัวหาร)
                    const regularCriteria = catCriteria.filter(
                        (c) => !c.is_bonus && !c.is_deduction && detailMap[c.id]?.result !== 'na'
                    );
                    const catPassed = regularCriteria.filter((c) => detailMap[c.id]?.result === 'pass').length;
                    const catTotal = regularCriteria.length;
                    const catBonusPassed = catCriteria.filter(
                        (c) => c.is_bonus && detailMap[c.id]?.result === 'pass'
                    ).length;

                    return (
                        <div
                            key={cat.id}
                            className="bg-white border rounded-xl overflow-hidden shadow-sm transition-all"
                        >
                            {/* Category Header */}
                            <div
                                onClick={() =>
                                    setExpandedCategories((prev) => ({
                                        ...prev,
                                        [cat.id]: !isExpanded,
                                    }))
                                }
                                className="p-4 bg-slate-50/80 hover:bg-slate-100/80 cursor-pointer flex items-center justify-between border-b"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="w-7 h-7 rounded-lg bg-emerald-100 text-emerald-800 font-bold flex items-center justify-center text-xs">
                                        {catIdx + 1}
                                    </span>
                                    <div>
                                        <h3 className="font-bold text-slate-900 text-sm">{cat.name}</h3>
                                        {cat.hint && (
                                            <p className="text-slate-500 text-xs mt-0.5">{cat.hint}</p>
                                        )}
                                    </div>
                                </div>

                                <div className="flex items-center gap-2">
                                    {catBonusPassed > 0 && (
                                        <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-purple-100 text-purple-800">
                                            +{catBonusPassed} โบนัส
                                        </span>
                                    )}
                                    <span className="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-200/70 text-slate-700">
                                        {catPassed} / {catTotal} ผ่าน
                                    </span>
                                    {isExpanded ? (
                                        <ChevronUp className="w-4 h-4 text-slate-400" />
                                    ) : (
                                        <ChevronDown className="w-4 h-4 text-slate-400" />
                                    )}
                                </div>
                            </div>

                            {/* Category Criteria Items */}
                            {isExpanded && (
                                <div className="divide-y divide-slate-100">
                                    {catCriteria.map((crit) => {
                                        const detail = detailMap[crit.id] || {};
                                        const res = detail.result || 'pending';
                                        const evidence = autoEvidence[crit.code];
                                        const isFocused =
                                            allCriteria[focusedIndex]?.crit.id === crit.id;

                                        return (
                                            <div
                                                id={`criteria-card-${crit.id}`}
                                                key={crit.id}
                                                onClick={() => {
                                                    const idx = allCriteria.findIndex(
                                                        (item) => item.crit.id === crit.id
                                                    );
                                                    if (idx !== -1) setFocusedIndex(idx);
                                                }}
                                                className={cn(
                                                    'p-4 transition-all',
                                                    isFocused
                                                        ? 'bg-emerald-50/40 ring-1 ring-inset ring-emerald-400'
                                                        : 'hover:bg-slate-50/60'
                                                )}
                                            >
                                                <div className="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                                                    {/* Criteria Title & Description */}
                                                    <div className="flex-1 space-y-1">
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-bold text-slate-800 text-xs">
                                                                {crit.name}
                                                            </span>
                                                            {crit.is_bonus && (
                                                                <span className="bg-purple-100 text-purple-800 text-[10px] font-bold px-1.5 py-0.5 rounded">
                                                                    โบนัส (+1)
                                                                </span>
                                                            )}
                                                            {crit.is_deduction && (
                                                                <span className="bg-rose-100 text-rose-800 text-[10px] font-bold px-1.5 py-0.5 rounded">
                                                                    หักคะแนน (-1)
                                                                </span>
                                                            )}
                                                        </div>

                                                        {crit.audit_guide && (
                                                            <p className="text-slate-500 text-xs">
                                                                {crit.audit_guide}
                                                            </p>
                                                        )}

                                                        {/* Auto Evidence Snippet */}
                                                        {evidence && (
                                                            <div className="mt-2 p-2.5 bg-slate-100 rounded-lg text-xs space-y-1 border">
                                                                <div className="flex items-center justify-between">
                                                                    <span className="font-semibold text-slate-700 flex items-center gap-1.5">
                                                                        <FileSearch className="w-3.5 h-3.5 text-slate-500" />
                                                                        ข้อมูลจาก HOSxP:
                                                                    </span>
                                                                    {evidence.evidence_found ? (
                                                                        <span className="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded">
                                                                            พบหลักฐาน
                                                                        </span>
                                                                    ) : (
                                                                        <span className="text-[10px] font-medium text-slate-500 bg-slate-200 px-1.5 py-0.5 rounded">
                                                                            ไม่พบหลักฐานตรง
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                {evidence.message && (
                                                                    <div className="text-slate-600 text-[11px]">
                                                                        {evidence.message}
                                                                    </div>
                                                                )}
                                                                {evidence.details &&
                                                                    evidence.details.map((d: any, i: number) => (
                                                                        <div
                                                                            key={i}
                                                                            className="text-[11px] text-slate-500 flex gap-1"
                                                                        >
                                                                            <strong className="text-slate-700">
                                                                                {d.label}:
                                                                            </strong>{' '}
                                                                            <span>{d.value}</span>
                                                                        </div>
                                                                    ))}
                                                            </div>
                                                        )}
                                                    </div>

                                                    {/* Action Buttons: Pass / Fail / NA */}
                                                    <div className="flex items-center gap-1.5 flex-shrink-0">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() => setResult(crit.id, 'pass')}
                                                            className={cn(
                                                                'h-8 px-3 text-xs font-bold gap-1 transition-all',
                                                                res === 'pass'
                                                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow'
                                                                    : 'bg-white hover:bg-emerald-50 text-slate-700 border'
                                                            )}
                                                        >
                                                            <CheckCircle2 className="w-3.5 h-3.5 text-current" />
                                                            ผ่าน (1)
                                                        </Button>

                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() => setResult(crit.id, 'fail')}
                                                            className={cn(
                                                                'h-8 px-3 text-xs font-bold gap-1 transition-all',
                                                                res === 'fail'
                                                                    ? 'bg-rose-600 hover:bg-rose-700 text-white shadow'
                                                                    : 'bg-white hover:bg-rose-50 text-slate-700 border'
                                                            )}
                                                        >
                                                            <XCircle className="w-3.5 h-3.5 text-current" />
                                                            ไม่ผ่าน (2)
                                                        </Button>

                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() => setResult(crit.id, 'na')}
                                                            className={cn(
                                                                'h-8 px-3 text-xs font-bold gap-1 transition-all',
                                                                res === 'na'
                                                                    ? 'bg-slate-700 hover:bg-slate-800 text-white shadow'
                                                                    : 'bg-white hover:bg-slate-100 text-slate-500 border'
                                                            )}
                                                        >
                                                            <MinusCircle className="w-3.5 h-3.5 text-current" />
                                                            N/A (3)
                                                        </Button>
                                                    </div>
                                                </div>

                                                {/* Auditor Comment & Quick Reasons (Show when Fail or editing) */}
                                                {(res === 'fail' || detail.auditor_comment) && (
                                                    <div className="mt-3 pt-3 border-t space-y-2">
                                                        {/* Common Reason Pills */}
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <span className="text-[10px] font-semibold text-slate-500">
                                                                เหตุผลด่วน:
                                                            </span>
                                                            {COMMON_REASONS.map((reason, rIdx) => (
                                                                <button
                                                                    type="button"
                                                                    key={rIdx}
                                                                    onClick={() =>
                                                                        appendCommonReason(crit.id, reason)
                                                                    }
                                                                    className="text-[10px] bg-slate-100 hover:bg-slate-200 text-slate-700 px-2 py-0.5 rounded-full transition-colors"
                                                                >
                                                                    + {reason}
                                                                </button>
                                                            ))}
                                                        </div>

                                                        {/* Textarea */}
                                                        <input
                                                            type="text"
                                                            placeholder="ระบุข้อบกพร่องหรือข้อคิดเห็นสำหรับข้อนี้..."
                                                            value={detail.auditor_comment || ''}
                                                            onChange={(e) =>
                                                                setComment(crit.id, e.target.value)
                                                            }
                                                            className={cn(
                                                                qualityInput,
                                                                'h-8 text-xs bg-slate-50'
                                                            )}
                                                        />
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    );
                })}

                {/* Overall Summary Notes Panel */}
                <Panel title="ข้อคิดเห็นและข้อเสนอแนะภาพรวมการตรวจ (Summary Notes)">
                    <div className="p-4 space-y-3">
                        <Textarea
                            placeholder="บันทึกข้อเสนอแนะในการปรับปรุงเวชระเบียนภาพรวมสำหรับแพทย์และหอผู้ป่วย..."
                            value={summaryNotes}
                            onChange={(e) => setSummaryNotes(e.target.value)}
                            className="text-xs min-h-[90px]"
                        />

                        <div className="flex justify-end gap-2 pt-2 border-t">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={saving}
                                onClick={() => handleSave('in_progress')}
                            >
                                บันทึกฉบับร่าง
                            </Button>
                            <Button
                                type="button"
                                disabled={saving}
                                onClick={() => handleSave('audited')}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                            >
                                {saving ? <Loader2 className="w-4 h-4 animate-spin" /> : <Save className="w-4 h-4" />}
                                บันทึกผลการตรวจเสร็จสิ้น
                            </Button>
                        </div>
                    </div>
                </Panel>
            </div>

            {/* Sticker Modal on completion */}
            <ChartStickerModal
                open={showStickerModal}
                onOpenChange={setShowStickerModal}
                audit={audit}
            />
        </QualityPage>
    );
}
