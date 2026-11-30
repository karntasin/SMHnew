import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    BookOpen,
    ChevronLeft,
    ChevronRight,
    Columns2,
    Edit3,
    Eraser,
    FileCheck2,
    FilePlus2,
    FileText,
    Hand,
    Highlighter,
    History,
    List,
    Loader2,
    Maximize2,
    Minimize2,
    PenTool,
    Printer,
    Redo2,
    Save,
    ShieldCheck,
    Sparkles,
    Square,
    Trash2,
    Type,
    Undo2,
    X,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import PrintableA4Pages from '@/pages/IPD/AdmissionNote/components/PrintableA4Pages';
import PrintableDischargeA4 from '@/pages/IPD/DischargeSummary/components/PrintableDischargeA4';
import PrintableInpatientSummaryA4 from '@/pages/IPD/InpatientSummary/components/PrintableInpatientSummaryA4';
import {
    buildIpdFormUrl,
    IPD_FORMS_REGISTRY,
    IpdFormDefinition,
} from '@/pages/IPD/config/ipdFormsRegistry';
import { hospitalLogoUrl } from '@/lib/hospital';
import {
    ChartAdmissionNoteRecord,
    ChartAnnotationMap,
    ChartDischargeSummaryRecord,
    ChartInpatientSummaryRecord,
    ChartPatientInfo,
    ChartRevisionFormType,
    ChartRevisionItem,
    ChartTextBlockMap,
    formatThaiDate,
    getCsrfHeaders,
} from './ipdChartHelpers';
import { QuickEditTarget } from './ChartQuickEditDrawer';
import ScaledA4Sheet, { A4FitMode } from './ScaledA4Sheet';
import SheetInkOverlay, {
    InkStroke,
    InkSvgPrintOverlay,
    InkToolType,
} from './SheetInkOverlay';
import SheetTypedTextOverlay, {
    ChartTextBlock,
    TypedTextPrintOverlay,
} from './SheetTypedTextOverlay';
import {
    clusterStrokesIntoRegions,
    detectFormLineGeometry,
    renderStrokesToCleanPngDataUrl,
} from './handwritingOcrHelpers';

export interface FlipbookPageItem {
    id: string;
    sheetNumber: number;
    kind: 'cover' | 'inpatient_summary' | 'admission_note' | 'discharge_summary' | 'empty_form';
    formId?: string;
    formDef?: IpdFormDefinition;
    tabTitle: string;
    sectionLabel: string;
    subLabel: string;
    a4PageIndex?: number;
    inpatientRecord?: ChartInpatientSummaryRecord;
    admissionRecord?: ChartAdmissionNoteRecord;
    dischargeRecord?: ChartDischargeSummaryRecord;
}

interface ChartFlipbookProps {
    identifier: string;
    patient: ChartPatientInfo;
    inpatientSummaries?: ChartInpatientSummaryRecord[];
    admissionNotes: ChartAdmissionNoteRecord[];
    dischargeSummaries: ChartDischargeSummaryRecord[];
    revisions: ChartRevisionItem[];
    annotationsBySheet: ChartAnnotationMap;
    textBlocksBySheet: ChartTextBlockMap;
    onSaveAnnotation: (
        sheetKey: string,
        sheetLabel: string,
        strokes: InkStroke[],
        textBlocks: ChartTextBlock[]
    ) => Promise<void>;
    onApplyTextBlockToForm?: (
        page: FlipbookPageItem,
        block: ChartTextBlock,
        remainingBlocks: ChartTextBlock[],
        remainingStrokes: InkStroke[]
    ) => Promise<void>;
    onOpenQuickEdit: (target: QuickEditTarget) => void;
    onOpenRevisions: (filter?: { formType: 'all' | ChartRevisionFormType; formId?: number | null }) => void;
}

const PEN_COLORS = [
    { value: '#1d4ed8', label: 'น้ำเงิน' },
    { value: '#0f172a', label: 'ดำ' },
    { value: '#dc2626', label: 'แดง' },
    { value: '#15803d', label: 'เขียว' },
    { value: '#facc15', label: 'เหลืองไฮไลท์' },
];

export default function ChartFlipbook({
    identifier,
    patient,
    inpatientSummaries = [],
    admissionNotes,
    dischargeSummaries,
    revisions,
    annotationsBySheet,
    textBlocksBySheet,
    onSaveAnnotation,
    onApplyTextBlockToForm,
    onOpenQuickEdit,
    onOpenRevisions,
}: ChartFlipbookProps) {
    const [currentPageIdx, setCurrentPageIdx] = useState(0);
    const [viewMode, setViewMode] = useState<'single' | 'spread'>('single');
    const [flipDirection, setFlipDirection] = useState<'next' | 'prev' | null>(null);

    // Responsive zoom / fit & Fullscreen reader state
    const [fitMode, setFitMode] = useState<A4FitMode>('width');
    const [customScale, setCustomScale] = useState<number>(1);
    const [computedScale, setComputedScale] = useState<number>(1);
    const [isFullscreen, setIsFullscreen] = useState<boolean>(false);
    const [mobileTabsOpen, setMobileTabsOpen] = useState<boolean>(false);

    // Stylus / Apple Pencil + OCR Typed Text state
    const [writingEnabled, setWritingEnabled] = useState<boolean>(false);
    const [textEditEnabled, setTextEditEnabled] = useState<boolean>(false);
    const [inkTool, setInkTool] = useState<InkToolType>('pen');
    const [inkColor, setInkColor] = useState<string>('#1d4ed8');
    const [inkWidth, setInkWidth] = useState<number>(2.6);
    const [penOnly, setPenOnly] = useState<boolean>(true);
    const [ocrMode, setOcrMode] = useState<'hybrid' | 'openthai_only'>('hybrid');
    const [removeInkAfterOcr, setRemoveInkAfterOcr] = useState<boolean>(true);

    const [localStrokesMap, setLocalStrokesMap] = useState<ChartAnnotationMap>(annotationsBySheet || {});
    const [localTextBlocksMap, setLocalTextBlocksMap] = useState<ChartTextBlockMap>(
        textBlocksBySheet || {}
    );
    const [dirtySheets, setDirtySheets] = useState<Record<string, boolean>>({});
    const [undoStackBySheet, setUndoStackBySheet] = useState<
        Record<string, Array<{ strokes: InkStroke[]; textBlocks: ChartTextBlock[] }>>
    >({});
    const [redoStackBySheet, setRedoStackBySheet] = useState<
        Record<string, Array<{ strokes: InkStroke[]; textBlocks: ChartTextBlock[] }>>
    >({});
    const [savingInk, setSavingInk] = useState<boolean>(false);
    const [ocrBusy, setOcrBusy] = useState<boolean>(false);
    const [inkNotice, setInkNotice] = useState<string | null>(null);

    const touchStartX = useRef<number | null>(null);
    const sheetDomRefs = useRef<Record<string, HTMLDivElement | null>>({});

    // Sync incoming server annotations/textBlocks for non-dirty sheets
    useEffect(() => {
        setLocalStrokesMap((prev) => {
            const next: ChartAnnotationMap = { ...annotationsBySheet };
            for (const key of Object.keys(dirtySheets)) {
                if (dirtySheets[key] && prev[key]) {
                    next[key] = prev[key];
                }
            }
            return next;
        });
    }, [annotationsBySheet, dirtySheets]);

    useEffect(() => {
        setLocalTextBlocksMap((prev) => {
            const next: ChartTextBlockMap = { ...textBlocksBySheet };
            for (const key of Object.keys(dirtySheets)) {
                if (dirtySheets[key] && prev[key]) {
                    next[key] = prev[key];
                }
            }
            return next;
        });
    }, [textBlocksBySheet, dirtySheets]);

    useEffect(() => {
        const handleResize = () => {
            if (window.innerWidth < 1280 && viewMode === 'spread') {
                setViewMode('single');
            }
        };
        handleResize();
        window.addEventListener('resize', handleResize);
        return () => window.removeEventListener('resize', handleResize);
    }, [viewMode]);

    useEffect(() => {
        if (!isFullscreen) return;
        const prev = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        return () => {
            document.body.style.overflow = prev;
        };
    }, [isFullscreen]);

    const activeRegistryForms = useMemo(
        () =>
            IPD_FORMS_REGISTRY.filter((f) => f.status === 'active').sort(
                (a, b) => (a.binderOrder ?? 999) - (b.binderOrder ?? 999)
            ),
        []
    );

    const plannedRegistryForms = useMemo(
        () =>
            IPD_FORMS_REGISTRY.filter((f) => f.status === 'planned').sort(
                (a, b) => (a.binderOrder ?? 999) - (b.binderOrder ?? 999)
            ),
        []
    );

    const pages = useMemo<FlipbookPageItem[]>(() => {
        const list: FlipbookPageItem[] = [];
        let sheetNo = 1;

        list.push({
            id: 'chart-cover',
            sheetNumber: sheetNo++,
            kind: 'cover',
            tabTitle: 'หน้าปกแฟ้ม (Cover)',
            sectionLabel: 'IPD CHART COVER',
            subLabel: `AN ${patient.an || '-'} • HN ${patient.hn}`,
        });

        activeRegistryForms.forEach((form) => {
            if (form.id === 'inpatient_summary') {
                if (inpatientSummaries.length > 0) {
                    inpatientSummaries.forEach((summary, idx) => {
                        const labelPrefix =
                            inpatientSummaries.length > 1
                                ? `${form.shortTitle} #${idx + 1}`
                                : form.shortTitle;
                        list.push({
                            id: `sum-${summary.id}-p1`,
                            sheetNumber: sheetNo++,
                            kind: 'inpatient_summary',
                            formId: form.id,
                            formDef: form,
                            tabTitle: `${labelPrefix} (หน้า 1)`,
                            sectionLabel: labelPrefix,
                            subLabel: summary.admit_date
                                ? `รับวันที่ ${formatThaiDate(summary.admit_date)}${summary.an ? ` • AN ${summary.an}` : ''}`
                                : `สรุปผู้ป่วยใน${summary.an ? ` • AN ${summary.an}` : ''}`,
                            a4PageIndex: 1,
                            inpatientRecord: summary,
                        });
                    });
                } else {
                    list.push({
                        id: `empty-${form.id}`,
                        sheetNumber: sheetNo++,
                        kind: 'empty_form',
                        formId: form.id,
                        formDef: form,
                        tabTitle: `${form.shortTitle} (ยังไม่มีข้อมูล)`,
                        sectionLabel: form.thaiTitle,
                        subLabel: 'ยังไม่มีข้อมูล — คลิกเพื่อสร้างฟอร์ม',
                    });
                }
            } else if (form.id === 'admission_note') {
                if (admissionNotes.length > 0) {
                    admissionNotes.forEach((note, idx) => {
                        const labelPrefix =
                            admissionNotes.length > 1
                                ? `${form.shortTitle} #${idx + 1}`
                                : form.shortTitle;
                        for (let p = 1; p <= 3; p++) {
                            list.push({
                                id: `adm-${note.id}-p${p}`,
                                sheetNumber: sheetNo++,
                                kind: 'admission_note',
                                formId: form.id,
                                formDef: form,
                                tabTitle: `${labelPrefix} (หน้า ${p}/3)`,
                                sectionLabel: labelPrefix,
                                subLabel: note.admit_date
                                    ? `รับวันที่ ${formatThaiDate(note.admit_date)}${note.an ? ` • AN ${note.an}` : ''}`
                                    : `แบบบันทึกแรกรับ${note.an ? ` • AN ${note.an}` : ''}`,
                                a4PageIndex: p,
                                admissionRecord: note,
                            });
                        }
                    });
                } else {
                    list.push({
                        id: `empty-${form.id}`,
                        sheetNumber: sheetNo++,
                        kind: 'empty_form',
                        formId: form.id,
                        formDef: form,
                        tabTitle: `${form.shortTitle} (ยังไม่มีข้อมูล)`,
                        sectionLabel: form.thaiTitle,
                        subLabel: 'ยังไม่มีข้อมูล — คลิกเพื่อสร้างฟอร์ม',
                    });
                }
            } else if (form.id === 'discharge_summary') {
                if (dischargeSummaries.length > 0) {
                    dischargeSummaries.forEach((summary, idx) => {
                        const labelPrefix =
                            dischargeSummaries.length > 1
                                ? `${form.shortTitle} #${idx + 1}`
                                : form.shortTitle;
                        list.push({
                            id: `dc-${summary.id}-p1`,
                            sheetNumber: sheetNo++,
                            kind: 'discharge_summary',
                            formId: form.id,
                            formDef: form,
                            tabTitle: `${labelPrefix} (หน้า 1)`,
                            sectionLabel: labelPrefix,
                            subLabel: summary.dc_date
                                ? `จำหน่าย ${formatThaiDate(summary.dc_date)}${summary.an ? ` • AN ${summary.an}` : ''}`
                                : `สรุปผลการรักษา${summary.an ? ` • AN ${summary.an}` : ''}`,
                            a4PageIndex: 1,
                            dischargeRecord: summary,
                        });
                    });
                } else {
                    list.push({
                        id: `empty-${form.id}`,
                        sheetNumber: sheetNo++,
                        kind: 'empty_form',
                        formId: form.id,
                        formDef: form,
                        tabTitle: `${form.shortTitle} (ยังไม่มีข้อมูล)`,
                        sectionLabel: form.thaiTitle,
                        subLabel: 'ยังไม่มีข้อมูล — คลิกเพื่อสร้างฟอร์ม',
                    });
                }
            } else {
                list.push({
                    id: `empty-${form.id}`,
                    sheetNumber: sheetNo++,
                    kind: 'empty_form',
                    formId: form.id,
                    formDef: form,
                    tabTitle: `${form.shortTitle} (ยังไม่มีข้อมูล)`,
                    sectionLabel: form.thaiTitle,
                    subLabel: 'ยังไม่มีข้อมูล — คลิกเพื่อสร้างฟอร์ม',
                });
            }
        });

        return list;
    }, [patient, activeRegistryForms, inpatientSummaries, admissionNotes, dischargeSummaries]);

    useEffect(() => {
        if (currentPageIdx >= pages.length) {
            setCurrentPageIdx(Math.max(0, pages.length - 1));
        }
    }, [pages.length, currentPageIdx]);

    const stepSize = viewMode === 'spread' && !writingEnabled && !textEditEnabled ? 2 : 1;

    const goToPage = (targetIdx: number) => {
        const clamped = Math.max(0, Math.min(pages.length - 1, targetIdx));
        if (clamped === currentPageIdx) return;
        setFlipDirection(clamped > currentPageIdx ? 'next' : 'prev');
        setCurrentPageIdx(clamped);
        setMobileTabsOpen(false);
    };

    const goNext = () => goToPage(currentPageIdx + stepSize);
    const goPrev = () => goToPage(currentPageIdx - stepSize);

    useEffect(() => {
        const onKeyDown = (e: KeyboardEvent) => {
            const tag = (e.target as HTMLElement)?.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
            if (e.key === 'Escape' && isFullscreen) {
                setIsFullscreen(false);
                return;
            }
            if (e.key === 'ArrowRight') {
                e.preventDefault();
                goNext();
            } else if (e.key === 'ArrowLeft') {
                e.preventDefault();
                goPrev();
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    });

    useEffect(() => {
        if (!flipDirection) return;
        const timer = window.setTimeout(() => setFlipDirection(null), 240);
        return () => window.clearTimeout(timer);
    }, [flipDirection, currentPageIdx]);

    const currentPage = pages[currentPageIdx];
    const secondPage =
        viewMode === 'spread' && !writingEnabled && !textEditEnabled && currentPageIdx + 1 < pages.length
            ? pages[currentPageIdx + 1]
            : null;

    const currentSheetKey = currentPage?.id || 'chart-cover';
    const currentStrokes = localStrokesMap[currentSheetKey] || [];
    const currentTextBlocks = localTextBlocksMap[currentSheetKey] || [];
    const currentUndoStack = undoStackBySheet[currentSheetKey] || [];
    const currentRedoStack = redoStackBySheet[currentSheetKey] || [];
    const hasUnsavedCurrent = !!dirtySheets[currentSheetKey];

    const pushSheetHistory = useCallback(
        (sheetKey: string, nextStrokes: InkStroke[], nextTextBlocks: ChartTextBlock[]) => {
            setUndoStackBySheet((u) => ({
                ...u,
                [sheetKey]: [
                    ...(u[sheetKey] || []).slice(-25),
                    {
                        strokes: localStrokesMap[sheetKey] || [],
                        textBlocks: localTextBlocksMap[sheetKey] || [],
                    },
                ],
            }));
            setRedoStackBySheet((r) => ({ ...r, [sheetKey]: [] }));
            setLocalStrokesMap((prev) => ({ ...prev, [sheetKey]: nextStrokes }));
            setLocalTextBlocksMap((prev) => ({ ...prev, [sheetKey]: nextTextBlocks }));
            setDirtySheets((d) => ({ ...d, [sheetKey]: true }));
        },
        [localStrokesMap, localTextBlocksMap]
    );

    const handleStrokesChange = useCallback(
        (sheetKey: string, nextStrokes: InkStroke[]) => {
            pushSheetHistory(sheetKey, nextStrokes, localTextBlocksMap[sheetKey] || []);
        },
        [pushSheetHistory, localTextBlocksMap]
    );

    const handleTextBlocksChange = useCallback(
        (sheetKey: string, nextBlocks: ChartTextBlock[]) => {
            pushSheetHistory(sheetKey, localStrokesMap[sheetKey] || [], nextBlocks);
        },
        [pushSheetHistory, localStrokesMap]
    );

    const handleUndoInk = () => {
        if (currentUndoStack.length === 0) return;
        const prevSnapshot = currentUndoStack[currentUndoStack.length - 1];
        setUndoStackBySheet((u) => ({
            ...u,
            [currentSheetKey]: currentUndoStack.slice(0, -1),
        }));
        setRedoStackBySheet((r) => ({
            ...r,
            [currentSheetKey]: [
                ...(r[currentSheetKey] || []),
                { strokes: currentStrokes, textBlocks: currentTextBlocks },
            ],
        }));
        setLocalStrokesMap((prev) => ({ ...prev, [currentSheetKey]: prevSnapshot.strokes }));
        setLocalTextBlocksMap((prev) => ({ ...prev, [currentSheetKey]: prevSnapshot.textBlocks }));
        setDirtySheets((d) => ({ ...d, [currentSheetKey]: true }));
    };

    const handleRedoInk = () => {
        if (currentRedoStack.length === 0) return;
        const nextSnapshot = currentRedoStack[currentRedoStack.length - 1];
        setRedoStackBySheet((r) => ({
            ...r,
            [currentSheetKey]: currentRedoStack.slice(0, -1),
        }));
        setUndoStackBySheet((u) => ({
            ...u,
            [currentSheetKey]: [
                ...(u[currentSheetKey] || []),
                { strokes: currentStrokes, textBlocks: currentTextBlocks },
            ],
        }));
        setLocalStrokesMap((prev) => ({ ...prev, [currentSheetKey]: nextSnapshot.strokes }));
        setLocalTextBlocksMap((prev) => ({ ...prev, [currentSheetKey]: nextSnapshot.textBlocks }));
        setDirtySheets((d) => ({ ...d, [currentSheetKey]: true }));
    };

    const handleClearCurrentSheetInk = () => {
        if (currentStrokes.length === 0 && currentTextBlocks.length === 0) return;
        pushSheetHistory(currentSheetKey, [], []);
    };

    const handleSaveCurrentInk = async () => {
        if (!currentPage) return;
        setSavingInk(true);
        setInkNotice(null);
        try {
            await onSaveAnnotation(
                currentPage.id,
                currentPage.tabTitle,
                currentStrokes,
                currentTextBlocks
            );
            setDirtySheets((d) => ({ ...d, [currentPage.id]: false }));
            setInkNotice('บันทึกโน้ตและข้อความเรียบร้อย');
            window.setTimeout(() => setInkNotice(null), 2600);
        } catch (err: any) {
            setInkNotice(err?.message || 'บันทึกไม่สำเร็จ');
        } finally {
            setSavingInk(false);
        }
    };

    const handleConvertInkWithOcr = async () => {
        if (!currentPage) return;
        const sheetEl = sheetDomRefs.current[currentPage.id] || null;
        const clusters = clusterStrokesIntoRegions(currentStrokes, sheetEl);
        if (clusters.length === 0) {
            setInkNotice('ยังไม่มีเส้นปากกาสำหรับแปลงเป็นข้อความ');
            window.setTimeout(() => setInkNotice(null), 2500);
            return;
        }

        const tStart = performance.now();
        setOcrBusy(true);
        setInkNotice(`กำลังอ่านลายมือพร้อมกัน ${clusters.length} จุด...`);

        try {
            const prepared = clusters.map((region) => {
                const geom = detectFormLineGeometry(sheetEl, region.box, currentPage.kind);
                const imageBase64 = renderStrokesToCleanPngDataUrl(region.strokes, region.box);
                return {
                    region,
                    geom,
                    payload: {
                        id: region.id,
                        image_base64: imageBase64,
                        expected_lines: region.estimatedLines,
                        field_hint: geom.fieldLabel || currentPage.tabTitle,
                    },
                };
            });

            const res = await fetch(
                `/ipd/charts/${encodeURIComponent(identifier)}/ocr-handwriting-batch`,
                {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({
                        mode: ocrMode,
                        regions: prepared.map((p) => p.payload),
                    }),
                }
            );

            const json = await res.json();
            const resultItems: Array<{
                id: string;
                success: boolean;
                text: string;
                engine: string;
                error?: string | null;
            }> = json.results || [];

            if (!res.ok || !json.success || resultItems.length === 0) {
                throw new Error(
                    resultItems[0]?.error || json.message || 'ไม่สามารถอ่านข้อความจากลายมือได้'
                );
            }

            const newBlocks: ChartTextBlock[] = [];
            const convertedStrokeIds = new Set<string>();
            let usedEngine = '';

            for (const prep of prepared) {
                const match = resultItems.find((r) => r.id === prep.region.id);
                if (!match?.success || !match.text) continue;

                usedEngine = match.engine || usedEngine;
                prep.region.strokes.forEach((s) => convertedStrokeIds.add(s.id));

                newBlocks.push({
                    id: `ocr-txt-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
                    x: prep.geom.snappedX,
                    y: prep.geom.snappedY,
                    width: prep.geom.width,
                    lineHeight: prep.geom.lineHeight,
                    fontSizePt: prep.geom.fontSizePt,
                    fontWeight: 'normal',
                    color: '#000000',
                    text: String(match.text).trim(),
                    targetField: prep.geom.targetField,
                    ocrEngine: match.engine,
                });
            }

            if (newBlocks.length === 0) {
                throw new Error(resultItems[0]?.error || 'ไม่พบข้อความที่แปลงได้');
            }

            const nextStrokes = removeInkAfterOcr
                ? currentStrokes.filter((s) => !convertedStrokeIds.has(s.id))
                : currentStrokes;
            const nextBlocks = [...currentTextBlocks, ...newBlocks];

            pushSheetHistory(currentPage.id, nextStrokes, nextBlocks);
            setTextEditEnabled(true);
            setInkTool('pan');
            const totalSec = ((performance.now() - tStart) / 1000).toFixed(1);
            setInkNotice(`แปลง ${newBlocks.length} ข้อความใน ${totalSec} วิ (${usedEngine || 'Thai OCR'})`);
            window.setTimeout(() => setInkNotice(null), 4500);
        } catch (err: any) {
            setInkNotice(err?.message || 'เกิดข้อผิดพลาดในการแปลงลายมือ');
        } finally {
            setOcrBusy(false);
        }
    };

    const handleEditCurrentPage = () => {
        if (!currentPage) return;
        if (currentPage.kind === 'inpatient_summary' && currentPage.inpatientRecord) {
            onOpenQuickEdit({ type: 'inpatient_summary', record: currentPage.inpatientRecord });
        } else if (currentPage.kind === 'admission_note' && currentPage.admissionRecord) {
            onOpenQuickEdit({ type: 'admission_note', record: currentPage.admissionRecord });
        } else if (currentPage.kind === 'discharge_summary' && currentPage.dischargeRecord) {
            onOpenQuickEdit({ type: 'discharge_summary', record: currentPage.dischargeRecord });
        } else if (inpatientSummaries[0]) {
            onOpenQuickEdit({ type: 'inpatient_summary', record: inpatientSummaries[0] });
        } else if (admissionNotes[0]) {
            onOpenQuickEdit({ type: 'admission_note', record: admissionNotes[0] });
        } else if (dischargeSummaries[0]) {
            onOpenQuickEdit({ type: 'discharge_summary', record: dischargeSummaries[0] });
        }
    };

    const handleZoomDelta = (delta: number) => {
        const base = fitMode === 'custom' ? customScale : computedScale;
        const next = Math.min(1.75, Math.max(0.4, Number((base + delta).toFixed(2))));
        setFitMode('custom');
        setCustomScale(next);
    };

    const renderCoverContent = () => (
        <div className="a4-page mx-auto h-[297mm] min-h-[297mm] max-h-[297mm] w-[210mm] overflow-y-auto bg-white p-10">
            <div className="flex flex-col items-center border-b-2 border-slate-800 pb-5 text-center">
                <img
                    src={hospitalLogoUrl()}
                    alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท"
                    className="mb-2.5 h-20 w-auto object-contain"
                />
                <h2 className="text-xl font-bold text-slate-900">โรงพยาบาลค่ายสุรสิงหนาท</h2>
                <p className="text-xs font-semibold tracking-[0.2em] text-slate-500 uppercase">
                    Fort Surasinghanat Hospital • Inpatient Medical Record (IPD Chart)
                </p>
            </div>

            <div className="mt-5 rounded-xl border-2 border-slate-800 bg-slate-50/70 p-5">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-300 pb-3">
                    <div>
                        <div className="text-xs font-semibold text-slate-500">ชื่อ - สกุลผู้ป่วย</div>
                        <div className="text-2xl font-bold text-slate-900">
                            {patient.patient_name || '-'}
                        </div>
                    </div>
                    <div className="flex gap-3">
                        <div className="rounded-lg border border-indigo-300 bg-indigo-50 px-3 py-1.5 text-center">
                            <div className="text-[10px] font-bold text-indigo-600 uppercase">AN</div>
                            <div className="font-mono text-base font-bold text-indigo-900">
                                {patient.an || '-'}
                            </div>
                        </div>
                        <div className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-center">
                            <div className="text-[10px] font-bold text-slate-500 uppercase">HN</div>
                            <div className="font-mono text-base font-bold text-slate-900">
                                {patient.hn || '-'}
                            </div>
                        </div>
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-4 text-sm">
                    <div>
                        <span className="text-xs text-slate-500">อายุ / เพศ</span>
                        <div className="font-semibold text-slate-800">
                            {patient.age || '-'} ปี / {patient.gender || '-'}
                        </div>
                    </div>
                    <div>
                        <span className="text-xs text-slate-500">หอผู้ป่วย (Ward)</span>
                        <div className="font-semibold text-slate-800">{patient.ward || '-'}</div>
                    </div>
                    <div>
                        <span className="text-xs text-slate-500">สิทธิการรักษา</span>
                        <div className="font-semibold text-slate-800">{patient.pttype || '-'}</div>
                    </div>
                    <div>
                        <span className="text-xs text-slate-500">วันที่รับไว้รักษา (Admit)</span>
                        <div className="font-semibold text-slate-800">
                            {formatThaiDate(patient.admit_date)}
                        </div>
                    </div>
                    <div>
                        <span className="text-xs text-slate-500">วันที่จำหน่าย (D/C)</span>
                        <div className="font-semibold text-slate-800">
                            {formatThaiDate(patient.dc_date)}
                        </div>
                    </div>
                    <div>
                        <span className="text-xs text-slate-500">สังกัด / หน่วย</span>
                        <div className="font-semibold text-slate-800">{patient.affiliation || '-'}</div>
                    </div>
                </div>
            </div>

            <div className="mt-6">
                <h3 className="mb-2.5 flex items-center gap-2 text-sm font-bold text-slate-800">
                    <BookOpen className="h-4 w-4 text-indigo-600" />
                    <span>สารบัญเอกสารภายในแฟ้มประวัติ ({pages.length} แผ่น)</span>
                </h3>

                <div className="divide-y divide-slate-200 rounded-xl border border-slate-200">
                    {pages.map((p, idx) => {
                        const strokeCount = (localStrokesMap[p.id] || []).length;
                        const textCount = (localTextBlocksMap[p.id] || []).length;
                        return (
                            <button
                                key={p.id}
                                type="button"
                                onClick={() => goToPage(idx)}
                                className="flex w-full items-center justify-between px-4 py-2 text-left transition-colors hover:bg-indigo-50/70"
                            >
                                <div className="flex items-center gap-3">
                                    <span className="inline-flex h-6 w-6 items-center justify-center rounded-full bg-slate-100 font-mono text-xs font-bold text-slate-700">
                                        {p.sheetNumber}
                                    </span>
                                    <div>
                                        <div className="text-sm font-semibold text-slate-800">
                                            {p.tabTitle}
                                        </div>
                                        <div className="text-xs text-slate-500">{p.subLabel}</div>
                                    </div>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    {textCount > 0 && (
                                        <span className="rounded bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700">
                                            OCR {textCount}
                                        </span>
                                    )}
                                    {strokeCount > 0 && (
                                        <span className="rounded bg-blue-50 px-1.5 py-0.5 text-[10px] font-semibold text-blue-700">
                                            ปากกา {strokeCount}
                                        </span>
                                    )}
                                    <span className="text-xs font-semibold text-indigo-600">เปิดหน้านี้ →</span>
                                </div>
                            </button>
                        );
                    })}
                </div>

                <div className="mt-5 flex flex-wrap items-center gap-2 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5 print:hidden">
                    <span className="mr-auto text-xs font-medium text-slate-600">
                        ต้องการบันทึกแบบฟอร์มเพิ่มเติมในแฟ้มนี้?
                    </span>
                    {activeRegistryForms
                        .filter((f) => f.createUrl)
                        .map((form) => (
                            <Link
                                key={form.id}
                                href={buildIpdFormUrl(form.createUrl!, {
                                    an: patient.an,
                                    hn: patient.hn,
                                })}
                                className={`inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold ${
                                    form.binderButtonClass ||
                                    'border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100'
                                }`}
                            >
                                <FilePlus2 className="h-3.5 w-3.5" />
                                <span>+ {form.shortTitle}</span>
                            </Link>
                        ))}
                </div>
            </div>

            <div className="mt-6 border-t border-slate-200 pt-3 text-xs text-slate-500">
                บันทึกประวัติการแก้ไขทั้งหมดในแฟ้มนี้: <strong>{revisions.length}</strong> เวอร์ชัน
            </div>
        </div>
    );

    const renderPageSheet = (page: FlipbookPageItem) => {
        const sheetStrokes = localStrokesMap[page.id] || [];
        const sheetTextBlocks = localTextBlocksMap[page.id] || [];
        const isPrimaryCurrent = page.id === currentSheetKey;
        const canEditTextBlocks = isPrimaryCurrent && (textEditEnabled || (writingEnabled && inkTool === 'pan'));

        let innerSheet: React.ReactNode = null;
        if (page.kind === 'cover') {
            innerSheet = renderCoverContent();
        } else if (page.kind === 'inpatient_summary' && page.inpatientRecord) {
            innerSheet = (
                <PrintableInpatientSummaryA4
                    data={page.inpatientRecord.form_data as any}
                    hideToolbar
                />
            );
        } else if (page.kind === 'admission_note' && page.admissionRecord) {
            innerSheet = (
                <PrintableA4Pages
                    data={page.admissionRecord.form_data as any}
                    hideToolbar
                    layoutMode="3"
                    visiblePage={page.a4PageIndex}
                />
            );
        } else if (page.kind === 'discharge_summary' && page.dischargeRecord) {
            innerSheet = (
                <PrintableDischargeA4
                    data={page.dischargeRecord.form_data as any}
                    hideToolbar
                    layoutMode="1"
                    visiblePage={page.a4PageIndex}
                />
            );
        } else if (page.kind === 'empty_form' && page.formDef) {
            const f = page.formDef;
            innerSheet = (
                <div className="flex h-[297mm] w-[210mm] flex-col items-center justify-center bg-white p-12 text-center text-slate-800">
                    <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl border border-slate-200 bg-slate-50 text-indigo-600 shadow-xs">
                        <FileText className="h-8 w-8" />
                    </div>
                    <div className="mb-1 text-xs font-bold tracking-widest text-slate-400 uppercase">
                        ยังไม่มีบันทึกแบบฟอร์มนี้ในแฟ้ม
                    </div>
                    <h2 className="text-2xl font-bold text-slate-900">{f.thaiTitle}</h2>
                    <p className="mt-2 max-w-md text-sm text-slate-500">{f.description}</p>
                    <div className="mt-4 rounded-lg border border-slate-200 bg-slate-50 px-4 py-2 text-xs text-slate-600">
                        ผู้ป่วย: <strong className="text-slate-900">{patient.patient_name || '-'}</strong>
                        {patient.an ? ` • AN: ${patient.an}` : ''} • HN: {patient.hn || '-'}
                    </div>
                    {f.createUrl && (
                        <Link
                            href={buildIpdFormUrl(f.createUrl, {
                                an: patient.an,
                                hn: patient.hn,
                            })}
                            className="mt-6 inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow-md transition hover:bg-indigo-500"
                        >
                            <FilePlus2 className="h-4 w-4" />
                            <span>+ สร้าง {f.shortTitle} สำหรับผู้ป่วยนี้</span>
                        </Link>
                    )}
                </div>
            );
        }

        if (!innerSheet) return null;

        return (
            <ScaledA4Sheet
                fitMode={fitMode}
                customScale={customScale}
                containerMaxHeight={
                    isFullscreen && typeof window !== 'undefined'
                        ? window.innerHeight - (writingEnabled ? 185 : 105)
                        : undefined
                }
                onComputedScaleChange={isPrimaryCurrent ? setComputedScale : undefined}
                overlay={
                    <>
                        <SheetTypedTextOverlay
                            blocks={sheetTextBlocks}
                            editable={canEditTextBlocks}
                            onBlocksChange={(next) => handleTextBlocksChange(page.id, next)}
                            onApplyToField={
                                onApplyTextBlockToForm
                                    ? async (block) => {
                                          const remainingBlocks = sheetTextBlocks.filter(
                                              (b) => b.id !== block.id
                                          );
                                          await onApplyTextBlockToForm(
                                              page,
                                              block,
                                              remainingBlocks,
                                              sheetStrokes
                                          );
                                          setLocalTextBlocksMap((prev) => ({
                                              ...prev,
                                              [page.id]: remainingBlocks,
                                          }));
                                          setDirtySheets((d) => ({ ...d, [page.id]: false }));
                                      }
                                    : undefined
                            }
                        />
                        <SheetInkOverlay
                            strokes={sheetStrokes}
                            writingEnabled={writingEnabled && isPrimaryCurrent}
                            tool={inkTool}
                            color={inkColor}
                            strokeWidth={inkWidth}
                            penOnly={penOnly}
                            onStrokesChange={(next) => handleStrokesChange(page.id, next)}
                        />
                    </>
                }
            >
                <div
                    ref={(el) => {
                        sheetDomRefs.current[page.id] = el;
                    }}
                    className="h-full w-full"
                >
                    {innerSheet}
                </div>
            </ScaledA4Sheet>
        );
    };

    const currentRevFilter =
        currentPage?.kind === 'inpatient_summary' && currentPage.inpatientRecord
            ? { formType: 'inpatient_summary' as const, formId: currentPage.inpatientRecord.id }
            : currentPage?.kind === 'admission_note' && currentPage.admissionRecord
            ? { formType: 'admission_note' as const, formId: currentPage.admissionRecord.id }
            : currentPage?.kind === 'discharge_summary' && currentPage.dischargeRecord
            ? { formType: 'discharge_summary' as const, formId: currentPage.dischargeRecord.id }
            : { formType: 'all' as const, formId: null };

    const coverPageIndex = pages.findIndex((p) => p.kind === 'cover');

    const binderTabsList = (
        <div className="space-y-3">
            {/* 1. หน้าปกแฟ้ม */}
            {coverPageIndex >= 0 && (() => {
                const p = pages[coverPageIndex];
                const isCurrent =
                    coverPageIndex === currentPageIdx ||
                    (secondPage && coverPageIndex === currentPageIdx + 1);
                return (
                    <button
                        key={p.id}
                        type="button"
                        onClick={() => goToPage(coverPageIndex)}
                        className={`w-full rounded-lg border border-l-4 border-l-slate-700 px-3 py-2 text-left transition-all ${
                            isCurrent
                                ? 'border-indigo-400 bg-indigo-50/95 shadow-xs'
                                : 'border-slate-200 bg-slate-50/80 hover:bg-slate-100'
                        }`}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="truncate text-xs font-bold text-slate-800">{p.tabTitle}</span>
                            <span className="rounded bg-white px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-500 shadow-2xs">
                                #{p.sheetNumber}
                            </span>
                        </div>
                        <div className="mt-0.5 truncate text-[11px] text-slate-500">{p.subLabel}</div>
                    </button>
                );
            })()}

            {/* 2. ฟอร์มทั้งหมดของระบบ Doctor IPD (ขับเคลื่อนจาก IPD_FORMS_REGISTRY) */}
            {activeRegistryForms.map((form) => {
                const formPages = pages
                    .map((p, idx) => ({ p, idx }))
                    .filter((item) => item.p.formId === form.id);
                const savedPagesCount = formPages.filter((item) => item.p.kind !== 'empty_form').length;
                const hasRecords = savedPagesCount > 0;
                const tabAccent = form.binderAccentClass || 'border-l-indigo-500';

                return (
                    <div key={form.id} className="space-y-1">
                        <div className="flex items-center justify-between gap-1 px-1 pt-1">
                            <div className="flex min-w-0 items-center gap-1.5">
                                <span className="truncate text-[11px] font-bold text-slate-700">
                                    {form.shortTitle}
                                </span>
                                <span
                                    className={`shrink-0 rounded px-1.5 py-0.2 text-[10px] font-semibold ${
                                        hasRecords
                                            ? 'bg-emerald-50 text-emerald-700'
                                            : 'bg-slate-100 text-slate-500'
                                    }`}
                                >
                                    {hasRecords ? `${savedPagesCount} แผ่น` : 'ว่าง'}
                                </span>
                            </div>
                            {form.createUrl && (
                                <Link
                                    href={buildIpdFormUrl(form.createUrl, {
                                        an: patient.an,
                                        hn: patient.hn,
                                    })}
                                    className="shrink-0 rounded border border-indigo-200 bg-indigo-50 px-1.5 py-0.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100"
                                    title={`สร้าง ${form.shortTitle} ใหม่`}
                                >
                                    + สร้าง
                                </Link>
                            )}
                        </div>

                        {formPages.map(({ p, idx }) => {
                            const isCurrent =
                                idx === currentPageIdx || (secondPage && idx === currentPageIdx + 1);
                            const strokesCount = (localStrokesMap[p.id] || []).length;
                            const textCount = (localTextBlocksMap[p.id] || []).length;
                            const isDirty = !!dirtySheets[p.id];
                            const isEmpty = p.kind === 'empty_form';

                            return (
                                <button
                                    key={p.id}
                                    type="button"
                                    onClick={() => goToPage(idx)}
                                    className={`w-full rounded-lg border border-l-4 px-3 py-2 text-left transition-all ${tabAccent} ${
                                        isCurrent
                                            ? 'border-indigo-400 bg-indigo-50/95 shadow-xs'
                                            : isEmpty
                                            ? 'border-dashed border-slate-200 bg-white/70 opacity-80 hover:bg-slate-50 hover:opacity-100'
                                            : 'border-slate-200 bg-slate-50/80 hover:bg-slate-100'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span
                                            className={`truncate text-xs ${
                                                isEmpty
                                                    ? 'font-medium text-slate-500'
                                                    : 'font-bold text-slate-800'
                                            }`}
                                        >
                                            {p.tabTitle}
                                        </span>
                                        <div className="flex shrink-0 items-center gap-1">
                                            {(strokesCount > 0 || textCount > 0 || isDirty) && (
                                                <span
                                                    className={`rounded px-1.5 py-0.5 text-[10px] font-bold ${
                                                        isDirty
                                                            ? 'bg-amber-100 text-amber-800'
                                                            : 'bg-blue-100 text-blue-700'
                                                    }`}
                                                    title="มีโน้ตปากกาหรือข้อความ OCR"
                                                >
                                                    {textCount > 0 ? `T${textCount}` : ''}
                                                    {strokesCount > 0 ? ` ✎${strokesCount}` : ''}
                                                </span>
                                            )}
                                            <span className="rounded bg-white px-1.5 py-0.5 font-mono text-[10px] font-bold text-slate-500 shadow-2xs">
                                                #{p.sheetNumber}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="mt-0.5 truncate text-[11px] text-slate-500">
                                        {p.subLabel}
                                    </div>
                                </button>
                            );
                        })}
                    </div>
                );
            })}

            {/* 3. ฟอร์มเพิ่มเติมในระบบที่เตรียมเปิดใช้งาน */}
            {plannedRegistryForms.length > 0 && (
                <div className="border-t border-slate-200 pt-2.5">
                    <div className="mb-1.5 px-1 text-[10px] font-bold tracking-wide text-slate-400 uppercase">
                        ฟอร์มเพิ่มเติมในระบบ (เร็วๆ นี้)
                    </div>
                    <div className="space-y-1">
                        {plannedRegistryForms.map((form) => (
                            <div
                                key={form.id}
                                className={`flex items-center justify-between rounded-lg border border-dashed border-l-4 border-slate-200 bg-slate-50/50 px-2.5 py-1.5 text-slate-400 ${
                                    form.binderAccentClass || 'border-l-slate-300'
                                }`}
                                title={form.description}
                            >
                                <span className="truncate text-[11px] font-medium">{form.shortTitle}</span>
                                <span className="shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-[9px] font-semibold text-slate-500">
                                    เร็วๆ นี้
                                </span>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );

    const penStrokeCount = currentStrokes.filter((s) => s.tool === 'pen').length;

    return (
        <div
            className={
                isFullscreen
                    ? 'fixed inset-0 z-40 flex flex-col bg-slate-900 text-white print:static print:bg-white print:text-black'
                    : 'space-y-3'
            }
        >
            {/* Top Responsive Toolbar */}
            <div
                className={`z-30 flex flex-wrap items-center justify-between gap-2 border-b border-slate-700/80 bg-slate-900 px-3 py-2.5 text-white shadow-md print:hidden ${
                    isFullscreen ? 'shrink-0' : 'sticky top-0 rounded-xl border'
                }`}
            >
                <div className="flex items-center gap-1.5">
                    <button
                        type="button"
                        onClick={() => setMobileTabsOpen(true)}
                        className={`inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-700 ${
                            isFullscreen ? '' : 'lg:hidden'
                        }`}
                        title="สารบัญแฟ้ม"
                    >
                        <List className="h-4 w-4" />
                        <span className="hidden sm:inline">สารบัญ</span>
                    </button>

                    <button
                        type="button"
                        onClick={goPrev}
                        disabled={currentPageIdx === 0}
                        className="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-700 disabled:opacity-40"
                    >
                        <ChevronLeft className="h-4 w-4" />
                        <span className="hidden md:inline">ก่อนหน้า</span>
                    </button>

                    <div className="rounded-lg bg-slate-800/90 px-2.5 py-1.5 text-xs whitespace-nowrap">
                        <strong className="text-amber-300">{currentPageIdx + 1}</strong>
                        {secondPage ? `–${currentPageIdx + 2}` : ''} / {pages.length}
                        <span className="ml-2 hidden text-slate-300 xl:inline">
                            ({currentPage?.tabTitle})
                        </span>
                    </div>

                    <button
                        type="button"
                        onClick={goNext}
                        disabled={currentPageIdx >= pages.length - stepSize && !secondPage}
                        className="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-700 disabled:opacity-40"
                    >
                        <span className="hidden md:inline">ถัดไป</span>
                        <ChevronRight className="h-4 w-4" />
                    </button>
                </div>

                {/* Right Controls */}
                <div className="flex flex-wrap items-center gap-1.5">
                    <div className="inline-flex items-center rounded-lg border border-slate-700 bg-slate-800 p-0.5 text-[11px]">
                        <button
                            type="button"
                            onClick={() => setFitMode('width')}
                            className={`rounded-md px-2 py-1 font-semibold transition-colors ${
                                fitMode === 'width'
                                    ? 'bg-indigo-600 text-white'
                                    : 'text-slate-300 hover:text-white'
                            }`}
                        >
                            พอดีความกว้าง
                        </button>
                        <button
                            type="button"
                            onClick={() => setFitMode('page')}
                            className={`rounded-md px-2 py-1 font-semibold transition-colors ${
                                fitMode === 'page'
                                    ? 'bg-indigo-600 text-white'
                                    : 'text-slate-300 hover:text-white'
                            }`}
                        >
                            เต็มแผ่น
                        </button>
                        <button
                            type="button"
                            onClick={() => handleZoomDelta(-0.15)}
                            className="hidden rounded-md px-1.5 py-1 text-slate-300 hover:text-white sm:inline-flex"
                        >
                            <ZoomOut className="h-3.5 w-3.5" />
                        </button>
                        <span className="hidden px-1 font-mono text-[10px] text-slate-300 md:inline">
                            {Math.round(computedScale * 100)}%
                        </span>
                        <button
                            type="button"
                            onClick={() => handleZoomDelta(0.15)}
                            className="hidden rounded-md px-1.5 py-1 text-slate-300 hover:text-white sm:inline-flex"
                        >
                            <ZoomIn className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="hidden rounded-lg border border-slate-700 bg-slate-800 p-0.5 text-xs xl:inline-flex">
                        <button
                            type="button"
                            onClick={() => setViewMode('single')}
                            className={`inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium ${
                                viewMode === 'single' ? 'bg-indigo-600 text-white' : 'text-slate-300'
                            }`}
                        >
                            <Square className="h-3.5 w-3.5" />
                            <span>1 หน้า</span>
                        </button>
                        <button
                            type="button"
                            disabled={writingEnabled || textEditEnabled}
                            onClick={() => setViewMode('spread')}
                            className={`inline-flex items-center gap-1 rounded-md px-2 py-1 font-medium disabled:opacity-40 ${
                                viewMode === 'spread' ? 'bg-indigo-600 text-white' : 'text-slate-300'
                            }`}
                        >
                            <Columns2 className="h-3.5 w-3.5" />
                            <span>2 หน้า</span>
                        </button>
                    </div>

                    {/* Stylus / Pen Toggle */}
                    <button
                        type="button"
                        onClick={() => {
                            const next = !writingEnabled;
                            setWritingEnabled(next);
                            if (next && viewMode === 'spread') setViewMode('single');
                            if (next && inkTool === 'pan') setInkTool('pen');
                        }}
                        className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-bold transition-colors ${
                            writingEnabled
                                ? 'bg-sky-500 text-slate-950 shadow-sm ring-2 ring-sky-300'
                                : 'border border-sky-400/40 bg-sky-600/90 text-white hover:bg-sky-500'
                        }`}
                    >
                        <PenTool className="h-3.5 w-3.5" />
                        <span>{writingEnabled ? 'กำลังเขียนปากกา' : 'เขียนปากกา'}</span>
                    </button>

                    {/* Toggle Typed Text Edit */}
                    {currentTextBlocks.length > 0 && (
                        <button
                            type="button"
                            onClick={() => setTextEditEnabled((t) => !t)}
                            className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold ${
                                textEditEnabled
                                    ? 'border-indigo-300 bg-indigo-500 text-white'
                                    : 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700'
                            }`}
                            title="แก้ไขหรือจัดตำแหน่งข้อความที่แปลงจาก OCR"
                        >
                            <Type className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">จัดข้อความ OCR</span>
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => setIsFullscreen((f) => !f)}
                        className={`inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold ${
                            isFullscreen
                                ? 'border-amber-400 bg-amber-500 text-slate-950 hover:bg-amber-400'
                                : 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700'
                        }`}
                    >
                        {isFullscreen ? (
                            <Minimize2 className="h-3.5 w-3.5" />
                        ) : (
                            <Maximize2 className="h-3.5 w-3.5" />
                        )}
                        <span className="hidden sm:inline">{isFullscreen ? 'ออกเต็มจอ' : 'เต็มจอ'}</span>
                    </button>

                    {currentPage?.kind !== 'empty_form' &&
                        (inpatientSummaries.length > 0 ||
                            admissionNotes.length > 0 ||
                            dischargeSummaries.length > 0) && (
                        <button
                            type="button"
                            onClick={handleEditCurrentPage}
                            className="inline-flex items-center gap-1 rounded-lg bg-amber-500 px-2.5 py-1.5 text-xs font-bold text-slate-950 hover:bg-amber-400"
                        >
                            <Edit3 className="h-3.5 w-3.5" />
                            <span className="hidden sm:inline">แก้ไขฟอร์ม</span>
                        </button>
                    )}

                    <button
                        type="button"
                        onClick={() => onOpenRevisions(currentRevFilter)}
                        className="inline-flex items-center gap-1 rounded-lg border border-indigo-400/40 bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                    >
                        <History className="h-3.5 w-3.5" />
                        <span className="hidden md:inline">ประวัติ</span>
                        <span>({revisions.length})</span>
                    </button>

                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-500"
                    >
                        <Printer className="h-3.5 w-3.5" />
                        <span className="hidden md:inline">พิมพ์</span>
                    </button>
                </div>
            </div>

            {/* Active Stylus + Thai OCR Bar */}
            {(writingEnabled || textEditEnabled) && (
                <div className="z-20 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-sky-300 bg-sky-950/95 px-3 py-2 text-xs text-white shadow-lg print:hidden">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <div className="inline-flex rounded-lg border border-sky-800 bg-slate-900 p-0.5">
                            {[
                                { id: 'pan', label: 'เลื่อน / จัดข้อความ', icon: <Hand className="h-3.5 w-3.5" /> },
                                { id: 'pen', label: 'ปากกา', icon: <PenTool className="h-3.5 w-3.5" /> },
                                {
                                    id: 'highlighter',
                                    label: 'ไฮไลท์',
                                    icon: <Highlighter className="h-3.5 w-3.5" />,
                                },
                                { id: 'eraser', label: 'ยางลบ', icon: <Eraser className="h-3.5 w-3.5" /> },
                            ].map((t) => (
                                <button
                                    key={t.id}
                                    type="button"
                                    onClick={() => setInkTool(t.id as InkToolType)}
                                    className={`inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-semibold transition-colors ${
                                        inkTool === t.id
                                            ? 'bg-sky-500 text-slate-950'
                                            : 'text-slate-300 hover:text-white'
                                    }`}
                                >
                                    {t.icon}
                                    <span>{t.label}</span>
                                </button>
                            ))}
                        </div>

                        <button
                            type="button"
                            onClick={() => setPenOnly((p) => !p)}
                            className={`inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-semibold transition-colors ${
                                penOnly
                                    ? 'border-emerald-400 bg-emerald-600/90 text-white'
                                    : 'border-slate-600 bg-slate-800 text-slate-300 hover:bg-slate-700'
                            }`}
                        >
                            <ShieldCheck className="h-3.5 w-3.5" />
                            <span>{penOnly ? 'เฉพาะปากกา (กันฝ่ามือ)' : 'นิ้ว + ปากกา'}</span>
                        </button>

                        <div className="flex items-center gap-1.5 rounded-lg border border-sky-800 bg-slate-900 px-2 py-1">
                            {PEN_COLORS.map((c) => (
                                <button
                                    key={c.value}
                                    type="button"
                                    onClick={() => {
                                        setInkColor(c.value);
                                        if (inkTool === 'pan' || inkTool === 'eraser') {
                                            setInkTool(c.value === '#facc15' ? 'highlighter' : 'pen');
                                        }
                                    }}
                                    style={{ backgroundColor: c.value }}
                                    className={`h-5 w-5 rounded-full border-2 transition-transform ${
                                        inkColor === c.value
                                            ? 'scale-115 border-white ring-2 ring-sky-400'
                                            : 'border-slate-600'
                                    }`}
                                    title={c.label}
                                />
                            ))}
                        </div>

                        <div className="inline-flex items-center gap-1 rounded-lg border border-sky-800 bg-slate-900 p-0.5 text-[11px]">
                            {[
                                { w: 1.8, label: 'บาง' },
                                { w: 2.8, label: 'กลาง' },
                                { w: 4.8, label: 'หนา' },
                            ].map((s) => (
                                <button
                                    key={s.w}
                                    type="button"
                                    onClick={() => setInkWidth(s.w)}
                                    className={`rounded px-2 py-0.5 font-medium ${
                                        inkWidth === s.w ? 'bg-sky-500 text-slate-950' : 'text-slate-300'
                                    }`}
                                >
                                    {s.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Thai OCR Convert + Save Group */}
                    <div className="flex flex-wrap items-center gap-1.5">
                        {/* OCR Mode & Clear Ink Option */}
                        <select
                            value={ocrMode}
                            onChange={(e) => setOcrMode(e.target.value as 'hybrid' | 'openthai_only')}
                            className="rounded-lg border border-sky-700 bg-slate-900 px-2 py-1 text-[11px] font-medium text-sky-100 focus:outline-none"
                            title="เลือกระบบ Thai OCR"
                        >
                            <option value="hybrid">Hybrid เร็ว (~2 วิ • OpenThai + AI)</option>
                            <option value="openthai_only">ด่วนที่สุด: OpenThai LAN (~0.3 วิ)</option>
                        </select>

                        <label className="hidden cursor-pointer items-center gap-1 rounded-lg border border-sky-800 bg-slate-900 px-2 py-1 text-[11px] text-slate-200 sm:inline-flex">
                            <input
                                type="checkbox"
                                checked={removeInkAfterOcr}
                                onChange={(e) => setRemoveInkAfterOcr(e.target.checked)}
                                className="rounded border-slate-600"
                            />
                            <span>ซ่อนลายมือหลังแปลง</span>
                        </label>

                        <button
                            type="button"
                            disabled={ocrBusy || penStrokeCount === 0}
                            onClick={handleConvertInkWithOcr}
                            className="inline-flex items-center gap-1.5 rounded-lg bg-violet-500 px-3 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-violet-400 disabled:opacity-45"
                            title="อ่านลายมือด้วย Thai OCR แล้ววางเป็นฟอนต์ Sarabun ตรงบรรทัดแบบฟอร์ม"
                        >
                            {ocrBusy ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                                <Sparkles className="h-3.5 w-3.5" />
                            )}
                            <span>{ocrBusy ? 'กำลังแปลง...' : 'แปลงลายมือ (Thai OCR)'}</span>
                        </button>

                        <button
                            type="button"
                            disabled={currentUndoStack.length === 0}
                            onClick={handleUndoInk}
                            className="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2 py-1 text-[11px] font-medium hover:bg-slate-700 disabled:opacity-40"
                            title="เลิกทำ (Undo)"
                        >
                            <Undo2 className="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            disabled={currentRedoStack.length === 0}
                            onClick={handleRedoInk}
                            className="inline-flex items-center gap-1 rounded-lg bg-slate-800 px-2 py-1 text-[11px] font-medium hover:bg-slate-700 disabled:opacity-40"
                            title="ทำซ้ำ (Redo)"
                        >
                            <Redo2 className="h-3.5 w-3.5" />
                        </button>
                        <button
                            type="button"
                            disabled={currentStrokes.length === 0 && currentTextBlocks.length === 0}
                            onClick={handleClearCurrentSheetInk}
                            className="inline-flex items-center gap-1 rounded-lg bg-rose-900/70 px-2 py-1 text-[11px] font-medium text-rose-100 hover:bg-rose-800 disabled:opacity-40"
                            title="ล้างโน้ตทั้งหมดในหน้านี้"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </button>

                        {inkNotice && (
                            <span className="rounded bg-emerald-500/20 px-2 py-1 text-[11px] font-semibold text-emerald-300">
                                {inkNotice}
                            </span>
                        )}

                        <button
                            type="button"
                            disabled={savingInk}
                            onClick={handleSaveCurrentInk}
                            className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold shadow-sm transition-colors disabled:opacity-50 ${
                                hasUnsavedCurrent
                                    ? 'bg-emerald-500 text-slate-950 hover:bg-emerald-400'
                                    : 'bg-emerald-600 text-white hover:bg-emerald-500'
                            }`}
                        >
                            {savingInk ? (
                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                            ) : (
                                <Save className="h-3.5 w-3.5" />
                            )}
                            <span>{hasUnsavedCurrent ? 'บันทึกหน้านี้ *' : 'บันทึกหน้านี้'}</span>
                        </button>
                    </div>
                </div>
            )}

            {/* Main Reader Container */}
            <div
                className={
                    isFullscreen
                        ? 'flex-1 overflow-y-auto bg-slate-800/90 p-2 sm:p-4 print:hidden'
                        : 'grid grid-cols-1 gap-4 lg:grid-cols-12 print:hidden'
                }
            >
                {!isFullscreen && (
                    <aside className="hidden rounded-xl border border-slate-200 bg-white p-3 shadow-sm lg:col-span-3 lg:block">
                        <div className="mb-2 flex items-center justify-between border-b border-slate-100 pb-2">
                            <span className="text-xs font-bold tracking-wide text-slate-600 uppercase">
                                แถบคั่นแฟ้ม (Binder Tabs)
                            </span>
                            <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">
                                {pages.length} แผ่น
                            </span>
                        </div>
                        {binderTabsList}
                        <div className="mt-3 rounded-lg border border-slate-100 bg-slate-50 p-2.5 text-[11px] text-slate-500">
                            เขียนด้วยปากกาแล้วกด <strong>แปลงลายมือ (Thai OCR)</strong> เพื่อวางตัวอักษรฟอนต์ Sarabun ตรงบรรทัดแบบฟอร์ม
                        </div>
                    </aside>
                )}

                <section
                    className={`rounded-2xl border border-slate-300 bg-slate-200/85 p-2 shadow-inner sm:p-4 ${
                        isFullscreen ? 'mx-auto max-w-[1600px]' : 'lg:col-span-9'
                    }`}
                    onTouchStart={(e) => {
                        const touch: any = e.touches?.[0];
                        if (writingEnabled && (inkTool !== 'pan' || touch?.touchType === 'stylus')) {
                            touchStartX.current = null;
                            return;
                        }
                        touchStartX.current = e.changedTouches[0]?.clientX ?? null;
                    }}
                    onTouchEnd={(e) => {
                        if (touchStartX.current === null) return;
                        const endX = e.changedTouches[0]?.clientX ?? touchStartX.current;
                        const diff = endX - touchStartX.current;
                        touchStartX.current = null;
                        if (Math.abs(diff) > 65) {
                            if (diff < 0) goNext();
                            else goPrev();
                        }
                    }}
                >
                    <div
                        className={`flex flex-wrap justify-center gap-4 transition-all duration-200 ${
                            flipDirection === 'next'
                                ? 'translate-x-1 opacity-95'
                                : flipDirection === 'prev'
                                ? '-translate-x-1 opacity-95'
                                : 'translate-x-0 opacity-100'
                        }`}
                    >
                        {currentPage && (
                            <div className={secondPage ? 'w-full xl:w-[48%]' : 'w-full'}>
                                {renderPageSheet(currentPage)}
                            </div>
                        )}
                        {secondPage && (
                            <div className="hidden w-full xl:block xl:w-[48%]">
                                {renderPageSheet(secondPage)}
                            </div>
                        )}
                    </div>
                </section>
            </div>

            {mobileTabsOpen && (
                <div className="fixed inset-0 z-50 flex print:hidden">
                    <div
                        className="fixed inset-0 bg-slate-950/60 backdrop-blur-xs"
                        onClick={() => setMobileTabsOpen(false)}
                    />
                    <div className="relative z-10 flex h-full w-80 max-w-[85vw] flex-col bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                            <span className="text-sm font-bold text-slate-900">
                                สารบัญแฟ้ม ({pages.length} แผ่น)
                            </span>
                            <button
                                type="button"
                                onClick={() => setMobileTabsOpen(false)}
                                className="rounded-lg p-1 text-slate-500 hover:bg-slate-100"
                            >
                                <X className="h-5 w-5" />
                            </button>
                        </div>
                        <div className="flex-1 overflow-y-auto p-3">{binderTabsList}</div>
                    </div>
                </div>
            )}

            {/* Print-Only Full Binder Stack with Both Sarabun OCR Text & Ink Vector Overlays */}
            <div className="hidden print:block print:space-y-0">
                {inpatientSummaries.map((summary) => {
                    const key = `sum-${summary.id}-p1`;
                    return (
                        <div key={`print-${key}`} className="relative print:break-after-page">
                            <PrintableInpatientSummaryA4
                                data={summary.form_data as any}
                                hideToolbar
                            />
                            <TypedTextPrintOverlay blocks={localTextBlocksMap[key] || []} />
                            <InkSvgPrintOverlay strokes={localStrokesMap[key] || []} />
                        </div>
                    );
                })}
                {admissionNotes.map((note) =>
                    [1, 2, 3].map((p) => {
                        const key = `adm-${note.id}-p${p}`;
                        return (
                            <div key={`print-${key}`} className="relative print:break-after-page">
                                <PrintableA4Pages
                                    data={note.form_data as any}
                                    hideToolbar
                                    layoutMode="3"
                                    visiblePage={p}
                                />
                                <TypedTextPrintOverlay blocks={localTextBlocksMap[key] || []} />
                                <InkSvgPrintOverlay strokes={localStrokesMap[key] || []} />
                            </div>
                        );
                    })
                )}
                {dischargeSummaries.map((summary) => {
                    const key = `dc-${summary.id}-p1`;
                    return (
                        <div key={`print-${key}`} className="relative print:break-after-page">
                            <PrintableDischargeA4
                                data={summary.form_data as any}
                                hideToolbar
                                layoutMode="1"
                                visiblePage={1}
                            />
                            <TypedTextPrintOverlay blocks={localTextBlocksMap[key] || []} />
                            <InkSvgPrintOverlay strokes={localStrokesMap[key] || []} />
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
