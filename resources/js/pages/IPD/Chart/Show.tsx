import React, { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { BookOpen, FileCheck2, FilePlus2, FileText, History } from 'lucide-react';
import { DoctorItem } from '@/pages/IPD/AdmissionNote/components/DoctorPicker';
import DoctorIpdSubNav from '@/pages/IPD/components/DoctorIpdSubNav';
import { buildIpdFormUrl } from '@/pages/IPD/config/ipdFormsRegistry';
import ChartFlipbook, { FlipbookPageItem } from './components/ChartFlipbook';
import ChartQuickEditDrawer, { QuickEditTarget } from './components/ChartQuickEditDrawer';
import ChartRevisionModal from './components/ChartRevisionModal';
import {
    ChartAdmissionNoteRecord,
    ChartAnnotationMap,
    ChartDischargeSummaryRecord,
    ChartInpatientSummaryRecord,
    ChartPatientInfo,
    ChartRevisionFormType,
    ChartRevisionItem,
    ChartTextBlockMap,
    getCsrfHeaders,
} from './components/ipdChartHelpers';
import { InkStroke } from './components/SheetInkOverlay';
import { ChartTextBlock } from './components/SheetTypedTextOverlay';

interface Props {
    identifier: string;
    patient: ChartPatientInfo;
    inpatientSummaries?: ChartInpatientSummaryRecord[];
    admissionNotes: ChartAdmissionNoteRecord[];
    dischargeSummaries: ChartDischargeSummaryRecord[];
    revisions: ChartRevisionItem[];
    annotations?: ChartAnnotationMap;
    textBlocks?: ChartTextBlockMap;
    doctors: DoctorItem[];
}

export default function IpdChartShow({
    identifier,
    patient,
    inpatientSummaries: initialInpatientSummaries,
    admissionNotes: initialNotes,
    dischargeSummaries: initialSummaries,
    revisions: initialRevisions,
    annotations: initialAnnotations = {},
    textBlocks: initialTextBlocks = {},
    doctors = [],
}: Props) {
    const [inpatientSummaries, setInpatientSummaries] = useState<ChartInpatientSummaryRecord[]>(
        initialInpatientSummaries || []
    );
    const [admissionNotes, setAdmissionNotes] = useState<ChartAdmissionNoteRecord[]>(
        initialNotes || []
    );
    const [dischargeSummaries, setDischargeSummaries] = useState<ChartDischargeSummaryRecord[]>(
        initialSummaries || []
    );
    const [revisions, setRevisions] = useState<ChartRevisionItem[]>(initialRevisions || []);
    const [annotationsBySheet, setAnnotationsBySheet] = useState<ChartAnnotationMap>(
        initialAnnotations || {}
    );
    const [textBlocksBySheet, setTextBlocksBySheet] = useState<ChartTextBlockMap>(
        initialTextBlocks || {}
    );

    const [editDrawerOpen, setEditDrawerOpen] = useState(false);
    const [editTarget, setEditTarget] = useState<QuickEditTarget | null>(null);

    const [revisionModalOpen, setRevisionModalOpen] = useState(false);
    const [revisionFilter, setRevisionFilter] = useState<{
        formType: 'all' | ChartRevisionFormType;
        formId?: number | null;
    }>({ formType: 'all', formId: null });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Doctor IPD', href: '/ipd' },
        { title: 'แฟ้มประวัติ (IPD Chart)', href: '/ipd/charts' },
        {
            title: patient.an ? `AN ${patient.an}` : `HN ${patient.hn || identifier}`,
            href: `/ipd/charts/${encodeURIComponent(identifier)}`,
        },
    ];

    const handleQuickEditSaved = (payload: {
        form_type: 'admission_note' | 'discharge_summary' | 'inpatient_summary';
        record:
            | ChartAdmissionNoteRecord
            | ChartDischargeSummaryRecord
            | ChartInpatientSummaryRecord;
        revision?: ChartRevisionItem | null;
    }) => {
        if (payload.form_type === 'admission_note') {
            const updated = payload.record as ChartAdmissionNoteRecord;
            setAdmissionNotes((prev) => prev.map((n) => (n.id === updated.id ? updated : n)));
        } else if (payload.form_type === 'discharge_summary') {
            const updated = payload.record as ChartDischargeSummaryRecord;
            setDischargeSummaries((prev) => prev.map((s) => (s.id === updated.id ? updated : s)));
        } else if (payload.form_type === 'inpatient_summary') {
            const updated = payload.record as ChartInpatientSummaryRecord;
            setInpatientSummaries((prev) => prev.map((s) => (s.id === updated.id ? updated : s)));
        }

        if (payload.revision) {
            setRevisions((prev) => [payload.revision!, ...prev]);
        }
    };

    const handleSaveAnnotation = async (
        sheetKey: string,
        sheetLabel: string,
        strokes: InkStroke[],
        textBlocks: ChartTextBlock[]
    ) => {
        const res = await fetch(`/ipd/charts/${encodeURIComponent(identifier)}/annotations`, {
            method: 'PUT',
            headers: getCsrfHeaders(),
            body: JSON.stringify({
                sheet_key: sheetKey,
                sheet_label: sheetLabel,
                patient_hn: patient.hn || identifier,
                patient_an: patient.an || null,
                strokes,
                text_blocks: textBlocks,
            }),
        });
        const data = await res.json();
        if (!res.ok || !data.success) {
            throw new Error(data.message || 'ไม่สามารถบันทึกโน้ตได้');
        }
        setAnnotationsBySheet((prev) => ({
            ...prev,
            [sheetKey]: data.annotation?.strokes_json || strokes,
        }));
        setTextBlocksBySheet((prev) => ({
            ...prev,
            [sheetKey]: data.annotation?.text_blocks_json || textBlocks,
        }));
        if (data.revision) {
            setRevisions((prev) => [data.revision, ...prev]);
        }
    };

    const handleApplyTextBlockToForm = async (
        page: FlipbookPageItem,
        block: ChartTextBlock,
        remainingBlocks: ChartTextBlock[],
        remainingStrokes: InkStroke[]
    ) => {
        if (!block.targetField) return;

        if (page.kind === 'admission_note' && page.admissionRecord) {
            const rec = page.admissionRecord;
            const prevFormData = { ...(rec.form_data || {}) };
            const existingVal = String(prevFormData[block.targetField] || '').trim();
            const mergedVal = existingVal ? `${existingVal}\n${block.text}` : block.text;
            const nextFormData = { ...prevFormData, [block.targetField]: mergedVal };

            const res = await fetch(`/ipd/admission-notes/${rec.id}`, {
                method: 'PUT',
                headers: getCsrfHeaders(),
                body: JSON.stringify({
                    hn: nextFormData.hn || rec.hn,
                    an: nextFormData.an || rec.an,
                    patient_name: nextFormData.patient_name || rec.patient_name,
                    admit_date: nextFormData.admit_date || rec.admit_date,
                    doctor_name: nextFormData.doctor_name || '',
                    doctor_license: nextFormData.doctor_license || '',
                    provisional_diagnosis: nextFormData.provisional_diagnosis || '',
                    chief_complaint: nextFormData.chief_complaint || '',
                    form_data: nextFormData,
                    change_summary: `เพิ่มข้อความจาก Thai OCR ลงหัวข้อ ${block.targetField}`,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถบันทึกข้อความลงฟอร์ม Admission Note ได้');
            }
            handleQuickEditSaved({
                form_type: 'admission_note',
                record: json.note,
                revision: json.revision || null,
            });
            await handleSaveAnnotation(page.id, page.tabTitle, remainingStrokes, remainingBlocks);
            return;
        }

        if (page.kind === 'discharge_summary' && page.dischargeRecord) {
            const rec = page.dischargeRecord;
            const prevFormData = { ...(rec.form_data || {}) };
            const existingVal = String(prevFormData[block.targetField] || '').trim();
            const mergedVal = existingVal ? `${existingVal}\n${block.text}` : block.text;
            const nextFormData = { ...prevFormData, [block.targetField]: mergedVal };

            const res = await fetch(`/ipd/discharge-summaries/${rec.id}`, {
                method: 'PUT',
                headers: getCsrfHeaders(),
                body: JSON.stringify({
                    hn: nextFormData.hn || rec.hn,
                    an: nextFormData.an || rec.an,
                    patient_name: nextFormData.patient_name || rec.patient_name,
                    admit_date: nextFormData.admit_date || rec.admit_date,
                    dc_date: nextFormData.dc_date || rec.dc_date,
                    doctor_name: nextFormData.doctor_name || '',
                    doctor_license: nextFormData.doctor_license || '',
                    final_diag: nextFormData.final_diag || '',
                    cause_of_admission: nextFormData.cause_of_admission || '',
                    form_data: nextFormData,
                    change_summary: `เพิ่มข้อความจาก Thai OCR ลงหัวข้อ ${block.targetField}`,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถบันทึกข้อความลงฟอร์ม Discharge Summary ได้');
            }
            handleQuickEditSaved({
                form_type: 'discharge_summary',
                record: json.summary,
                revision: json.revision || null,
            });
            await handleSaveAnnotation(page.id, page.tabTitle, remainingStrokes, remainingBlocks);
            return;
        }

        if (page.kind === 'inpatient_summary' && page.inpatientRecord) {
            const rec = page.inpatientRecord;
            const prevFormData = { ...(rec.form_data || {}) };
            const existingVal = String(prevFormData[block.targetField] || '').trim();
            const mergedVal = existingVal ? `${existingVal}\n${block.text}` : block.text;
            const nextFormData = { ...prevFormData, [block.targetField]: mergedVal };

            const res = await fetch(`/ipd/inpatient-summaries/${rec.id}`, {
                method: 'PUT',
                headers: getCsrfHeaders(),
                body: JSON.stringify({
                    hn: nextFormData.hn || rec.hn,
                    an: nextFormData.an || rec.an,
                    patient_name: nextFormData.patient_name || rec.patient_name,
                    admit_date: nextFormData.admit_date || rec.admit_date,
                    dc_date: nextFormData.dc_date || rec.dc_date,
                    attending_physician: nextFormData.attending_physician || '',
                    doctor_license: nextFormData.doctor_license || '',
                    principal_diagnosis: nextFormData.principal_diagnosis || '',
                    principal_icd: nextFormData.principal_icd || '',
                    form_data: nextFormData,
                    change_summary: `เพิ่มข้อความจาก Thai OCR ลงหัวข้อ ${block.targetField}`,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถบันทึกข้อความลงฟอร์ม Admit Summary ได้');
            }
            handleQuickEditSaved({
                form_type: 'inpatient_summary',
                record: json.summary,
                revision: json.revision || null,
            });
            await handleSaveAnnotation(page.id, page.tabTitle, remainingStrokes, remainingBlocks);
        }
    };

    const handleRevisionRestored = (payload: {
        form_type: ChartRevisionFormType;
        form_id: number;
        record: ChartAdmissionNoteRecord | ChartDischargeSummaryRecord | Record<string, any>;
        revision: ChartRevisionItem;
    }) => {
        if (payload.form_type === 'chart_annotation') {
            const annRec = payload.record as Record<string, any>;
            const sheetKey = annRec?.sheet_key;
            const strokes = annRec?.strokes_json || [];
            const textBlocks = annRec?.text_blocks_json || [];
            if (sheetKey) {
                setAnnotationsBySheet((prev) => ({
                    ...prev,
                    [sheetKey]: strokes,
                }));
                setTextBlocksBySheet((prev) => ({
                    ...prev,
                    [sheetKey]: textBlocks,
                }));
            }
            if (payload.revision) {
                setRevisions((prev) => [payload.revision, ...prev]);
            }
            return;
        }

        handleQuickEditSaved({
            form_type: payload.form_type as any,
            record: payload.record as
                | ChartAdmissionNoteRecord
                | ChartDischargeSummaryRecord
                | ChartInpatientSummaryRecord,
            revision: payload.revision,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`IPD Chart ${patient.an ? `AN ${patient.an}` : `HN ${patient.hn}`}`} />

            <div className="mx-auto max-w-[1600px] px-2.5 py-4 sm:px-6 sm:py-5">
                <DoctorIpdSubNav
                    activeSection="charts"
                    patientContext={{
                        an: patient.an,
                        hn: patient.hn,
                        patientName: patient.patient_name,
                    }}
                />

                {/* Patient Chart Header Card */}
                <div className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3 shadow-xs print:hidden">
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-700">
                            <BookOpen className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="truncate text-base font-bold text-slate-900 sm:text-lg">
                                    {patient.patient_name || 'ไม่ระบุชื่อผู้ป่วย'}
                                </h1>
                                {patient.an && (
                                    <span className="rounded-md bg-indigo-50 px-2 py-0.5 font-mono text-xs font-bold text-indigo-700">
                                        AN: {patient.an}
                                    </span>
                                )}
                                <span className="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-xs font-semibold text-slate-700">
                                    HN: {patient.hn || '-'}
                                </span>
                            </div>
                            <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-slate-500">
                                <span>Ward: {patient.ward || '-'}</span>
                                <span>อายุ: {patient.age || '-'} ปี</span>
                                <span>สิทธิ: {patient.pttype || '-'}</span>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={buildIpdFormUrl('/ipd/inpatient-summaries/create', {
                                an: patient.an,
                                hn: patient.hn,
                            })}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-purple-200 bg-purple-50 px-2.5 py-1.5 text-xs font-semibold text-purple-700 hover:bg-purple-100"
                        >
                            <FileText className="h-3.5 w-3.5" />
                            <span>+ Admit Summary</span>
                        </Link>
                        <Link
                            href={buildIpdFormUrl('/ipd/admission-notes/create', {
                                an: patient.an,
                                hn: patient.hn,
                            })}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-100"
                        >
                            <FilePlus2 className="h-3.5 w-3.5" />
                            <span>+ Admission Note</span>
                        </Link>
                        <Link
                            href={buildIpdFormUrl('/ipd/discharge-summaries/create', {
                                an: patient.an,
                                hn: patient.hn,
                            })}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-teal-200 bg-teal-50 px-2.5 py-1.5 text-xs font-semibold text-teal-700 hover:bg-teal-100"
                        >
                            <FileCheck2 className="h-3.5 w-3.5" />
                            <span>+ Discharge Summary</span>
                        </Link>
                        <button
                            type="button"
                            onClick={() => {
                                setRevisionFilter({ formType: 'all', formId: null });
                                setRevisionModalOpen(true);
                            }}
                            className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <History className="h-3.5 w-3.5 text-indigo-600" />
                            <span>ประวัติทั้งแฟ้ม ({revisions.length})</span>
                        </button>
                    </div>
                </div>

                {/* Flipbook Reader + Stylus Annotations + OCR Typed Text */}
                <ChartFlipbook
                    identifier={identifier}
                    patient={patient}
                    inpatientSummaries={inpatientSummaries}
                    admissionNotes={admissionNotes}
                    dischargeSummaries={dischargeSummaries}
                    revisions={revisions}
                    annotationsBySheet={annotationsBySheet}
                    textBlocksBySheet={textBlocksBySheet}
                    onSaveAnnotation={handleSaveAnnotation}
                    onApplyTextBlockToForm={handleApplyTextBlockToForm}
                    onOpenQuickEdit={(target) => {
                        setEditTarget(target);
                        setEditDrawerOpen(true);
                    }}
                    onOpenRevisions={(filter) => {
                        setRevisionFilter(filter || { formType: 'all', formId: null });
                        setRevisionModalOpen(true);
                    }}
                />
            </div>

            <ChartQuickEditDrawer
                open={editDrawerOpen}
                target={editTarget}
                doctors={doctors}
                onClose={() => setEditDrawerOpen(false)}
                onSaved={handleQuickEditSaved}
            />

            <ChartRevisionModal
                open={revisionModalOpen}
                onClose={() => setRevisionModalOpen(false)}
                revisions={revisions}
                filterFormType={revisionFilter.formType}
                filterFormId={revisionFilter.formId}
                onRestored={handleRevisionRestored}
            />
        </AppLayout>
    );
}
