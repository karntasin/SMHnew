import React, { useEffect, useMemo, useState } from 'react';
import {
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    History,
    Loader2,
    RotateCcw,
    User,
    X,
} from 'lucide-react';
import {
    ChartAdmissionNoteRecord,
    ChartDischargeSummaryRecord,
    ChartInpatientSummaryRecord,
    ChartRevisionFormType,
    ChartRevisionItem,
    formatThaiDateTime,
    getCsrfHeaders,
} from './ipdChartHelpers';

interface ChartRevisionModalProps {
    open: boolean;
    onClose: () => void;
    revisions: ChartRevisionItem[];
    filterFormType?: 'all' | ChartRevisionFormType;
    filterFormId?: number | null;
    onRestored: (payload: {
        form_type: ChartRevisionFormType;
        form_id: number;
        record:
            | ChartAdmissionNoteRecord
            | ChartDischargeSummaryRecord
            | ChartInpatientSummaryRecord
            | Record<string, any>;
        revision: ChartRevisionItem;
    }) => void;
}

const ACTION_BADGES: Record<ChartRevisionItem['action'], { label: string; className: string }> = {
    created: {
        label: 'สร้างใหม่',
        className: 'bg-emerald-100 text-emerald-700 border-emerald-200',
    },
    updated: {
        label: 'แก้ไขข้อมูล',
        className: 'bg-amber-100 text-amber-800 border-amber-200',
    },
    restored: {
        label: 'ย้อนคืนเวอร์ชัน',
        className: 'bg-indigo-100 text-indigo-700 border-indigo-200',
    },
};

export default function ChartRevisionModal({
    open,
    onClose,
    revisions,
    filterFormType = 'all',
    filterFormId = null,
    onRestored,
}: ChartRevisionModalProps) {
    const [activeFilter, setActiveFilter] = useState<'all' | ChartRevisionFormType>(filterFormType);
    const [expandedSnapshotId, setExpandedSnapshotId] = useState<number | null>(null);
    const [restoringId, setRestoringId] = useState<number | null>(null);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const [successMsg, setSuccessMsg] = useState<string | null>(null);

    useEffect(() => {
        if (open) {
            setActiveFilter(filterFormType);
            setErrorMsg(null);
            setSuccessMsg(null);
        }
    }, [open, filterFormType]);

    const visibleRevisions = useMemo(() => {
        return revisions.filter((rev) => {
            if (activeFilter !== 'all' && rev.form_type !== activeFilter) return false;
            if (filterFormId && activeFilter !== 'all' && rev.form_id !== filterFormId) return false;
            return true;
        });
    }, [revisions, activeFilter, filterFormId]);

    if (!open) return null;

    const handleRestore = async (rev: ChartRevisionItem) => {
        setRestoringId(rev.id);
        setErrorMsg(null);
        setSuccessMsg(null);
        try {
            const response = await fetch(`/ipd/revisions/${rev.id}/restore`, {
                method: 'POST',
                headers: getCsrfHeaders(),
                body: JSON.stringify({}),
            });
            const data = await response.json();
            if (!response.ok || !data.success) {
                throw new Error(data.message || 'ไม่สามารถย้อนคืนเวอร์ชันได้');
            }
            onRestored({
                form_type: data.form_type,
                form_id: data.form_id,
                record: data.record,
                revision: data.revision,
            });
            setSuccessMsg(`ย้อนคืนข้อมูลเป็นเวอร์ชัน v${rev.version_number} เรียบร้อยแล้ว`);
        } catch (err: any) {
            setErrorMsg(err?.message || 'เกิดข้อผิดพลาดในการย้อนคืนข้อมูล');
        } finally {
            setRestoringId(null);
        }
    };

    const getFormLabel = (formType: ChartRevisionFormType) => {
        if (formType === 'inpatient_summary') return 'Admit Summary';
        if (formType === 'admission_note') return 'Admission Note';
        if (formType === 'discharge_summary') return 'Discharge Summary';
        return 'โน้ตลายมือ (Pen)';
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs print:hidden">
            <div className="flex max-h-[88vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                {/* Header */}
                <div className="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-5 py-4">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700">
                            <History className="h-5 w-5" />
                        </div>
                        <div>
                            <h3 className="text-base font-bold text-slate-900">
                                ประวัติการแก้ไขแฟ้มประวัติ (Revision History)
                            </h3>
                            <p className="text-xs text-slate-500">
                                ตรวจสอบรายละเอียดการเปลี่ยนแปลงรายเวอร์ชัน ทั้งข้อมูลฟอร์มและโน้ตลายมือ และย้อนคืนได้ทันที
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-200 hover:text-slate-700"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {/* Filter Tabs */}
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-white px-5 py-2.5">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {[
                            { id: 'all', label: 'ทั้งหมด' },
                            { id: 'inpatient_summary', label: 'Admit Summary' },
                            { id: 'admission_note', label: 'Admission Note' },
                            { id: 'discharge_summary', label: 'Discharge Summary' },
                            { id: 'chart_annotation', label: 'โน้ตลายมือ (Pen)' },
                        ].map((tab) => (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => setActiveFilter(tab.id as any)}
                                className={`rounded-lg px-3 py-1 text-xs font-semibold transition-colors ${
                                    activeFilter === tab.id
                                        ? 'bg-indigo-600 text-white'
                                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                    <span className="text-xs text-slate-500">พบ {visibleRevisions.length} รายการ</span>
                </div>

                {(errorMsg || successMsg) && (
                    <div className="px-5 pt-3">
                        {errorMsg && (
                            <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                                {errorMsg}
                            </div>
                        )}
                        {successMsg && (
                            <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-700">
                                <CheckCircle2 className="h-4 w-4 shrink-0" />
                                <span>{successMsg}</span>
                            </div>
                        )}
                    </div>
                )}

                {/* Timeline Body */}
                <div className="flex-1 space-y-3 overflow-y-auto px-5 py-4">
                    {visibleRevisions.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-slate-200 py-12 text-center text-sm text-slate-500">
                            ยังไม่มีประวัติการบันทึกหรือแก้ไขในหมวดนี้
                        </div>
                    ) : (
                        visibleRevisions.map((rev) => {
                            const badge = ACTION_BADGES[rev.action] || ACTION_BADGES.updated;
                            const isExpanded = expandedSnapshotId === rev.id;
                            const formTitle = getFormLabel(rev.form_type);

                            return (
                                <div
                                    key={rev.id}
                                    className="rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition-shadow hover:shadow-sm"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="rounded-md bg-slate-900 px-2 py-0.5 font-mono text-xs font-bold text-white">
                                                    v{rev.version_number}
                                                </span>
                                                <span
                                                    className={`rounded-md border px-2 py-0.5 text-[11px] font-semibold ${badge.className}`}
                                                >
                                                    {badge.label}
                                                </span>
                                                <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-700">
                                                    {formTitle} #{rev.form_id}
                                                </span>
                                            </div>
                                            <p className="text-xs font-medium text-slate-700">
                                                {rev.change_summary || 'บันทึกข้อมูลเอกสาร'}
                                            </p>
                                            <div className="flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
                                                <span className="inline-flex items-center gap-1">
                                                    <User className="h-3 w-3" />
                                                    {rev.editor?.name || 'ผู้ใช้งานระบบ'}
                                                </span>
                                                <span>{formatThaiDateTime(rev.created_at)}</span>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setExpandedSnapshotId(isExpanded ? null : rev.id)
                                                }
                                                className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2.5 py-1 text-xs font-medium text-slate-600 hover:bg-slate-50"
                                            >
                                                <span>ดู Snapshot</span>
                                                {isExpanded ? (
                                                    <ChevronUp className="h-3.5 w-3.5" />
                                                ) : (
                                                    <ChevronDown className="h-3.5 w-3.5" />
                                                )}
                                            </button>
                                            <button
                                                type="button"
                                                disabled={restoringId !== null}
                                                onClick={() => handleRestore(rev)}
                                                className="inline-flex items-center gap-1 rounded-lg bg-indigo-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-indigo-700 disabled:opacity-50"
                                            >
                                                {restoringId === rev.id ? (
                                                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                ) : (
                                                    <RotateCcw className="h-3.5 w-3.5" />
                                                )}
                                                <span>ย้อนคืนเวอร์ชันนี้</span>
                                            </button>
                                        </div>
                                    </div>

                                    {rev.changed_fields && rev.changed_fields.length > 0 && (
                                        <div className="mt-3 space-y-1.5 rounded-lg border border-slate-100 bg-slate-50 p-2.5">
                                            <div className="text-[11px] font-semibold text-slate-500">
                                                หัวข้อที่มีการเปลี่ยนแปลง ({rev.changed_fields.length} รายการ)
                                            </div>
                                            {rev.changed_fields.map((diff, idx) => (
                                                <div
                                                    key={`${rev.id}-diff-${idx}`}
                                                    className="grid grid-cols-1 gap-1 rounded border border-slate-200/80 bg-white p-2 text-xs sm:grid-cols-12"
                                                >
                                                    <div className="font-semibold text-slate-700 sm:col-span-3">
                                                        {diff.label || diff.field}
                                                    </div>
                                                    <div className="rounded bg-rose-50 px-2 py-1 text-rose-700 sm:col-span-4">
                                                        <span className="mr-1 font-bold">เดิม:</span>
                                                        <span className="whitespace-pre-wrap">
                                                            {diff.before || '(ว่าง)'}
                                                        </span>
                                                    </div>
                                                    <div className="rounded bg-emerald-50 px-2 py-1 text-emerald-800 sm:col-span-5">
                                                        <span className="mr-1 font-bold">ใหม่:</span>
                                                        <span className="whitespace-pre-wrap">
                                                            {diff.after || '(ว่าง)'}
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {isExpanded && (
                                        <div className="mt-3 rounded-lg border border-slate-200 bg-slate-900 p-3 text-[11px] text-slate-100">
                                            <div className="mb-1 font-semibold text-slate-300">
                                                ข้อมูล Snapshot ณ เวอร์ชัน v{rev.version_number}
                                            </div>
                                            <pre className="max-h-56 overflow-auto whitespace-pre-wrap font-mono leading-relaxed">
                                                {JSON.stringify(
                                                    rev.form_type === 'chart_annotation'
                                                        ? {
                                                              sheet_key: rev.snapshot_data?.sheet_key,
                                                              sheet_label: rev.snapshot_data?.sheet_label,
                                                              stroke_count: Array.isArray(rev.snapshot_data?.strokes)
                                                                  ? rev.snapshot_data.strokes.length
                                                                  : 0,
                                                              text_block_count: Array.isArray(rev.snapshot_data?.text_blocks)
                                                                  ? rev.snapshot_data.text_blocks.length
                                                                  : 0,
                                                          }
                                                        : rev.snapshot_data,
                                                    null,
                                                    2
                                                )}
                                            </pre>
                                        </div>
                                    )}
                                </div>
                            );
                        })
                    )}
                </div>

                {/* Footer */}
                <div className="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-3">
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg border border-slate-300 bg-white px-4 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                    >
                        ปิดหน้าต่าง
                    </button>
                </div>
            </div>
        </div>
    );
}
