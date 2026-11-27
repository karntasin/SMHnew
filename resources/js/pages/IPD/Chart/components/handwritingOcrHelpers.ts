import { A4_HEIGHT_PX, A4_WIDTH_PX, InkStroke } from './SheetInkOverlay';

export interface StrokeBoundingBox {
    minX: number;
    minY: number;
    maxX: number;
    maxY: number;
    width: number;
    height: number;
    centerX: number;
    centerY: number;
}

export interface StrokeRegionCluster {
    id: string;
    strokes: InkStroke[];
    box: StrokeBoundingBox;
    estimatedLines: number;
}

export interface DetectedFormLineGeometry {
    snappedX: number;
    snappedY: number;
    width: number;
    lineHeight: number;
    fontSizePt: number;
    targetField: string | null;
    fieldLabel: string | null;
}

export const IPD_FIELD_LABELS: Record<string, string> = {
    chief_complaint: 'Chief Complaint (อาการสำคัญ)',
    present_illness: 'Present Illness (ประวัติปัจจุบัน)',
    labs_text: 'Investigations / Lab',
    problem_list: 'Problem List',
    provisional_diagnosis: 'Provisional Diagnosis',
    plan_of_management: 'Plan of Management',
    cause_of_admission: 'Cause of Admission',
    final_diag: 'Final Diagnosis',
    investigation: 'Investigation',
    treatment: 'Treatment',
    result: 'Result',
    rehabilitation_empowerment: 'Rehabilitation & Empowerment',
    home_medication: 'Home Medication',
};

export function computeStrokeBox(stroke: InkStroke): StrokeBoundingBox {
    let minX = A4_WIDTH_PX;
    let minY = A4_HEIGHT_PX;
    let maxX = 0;
    let maxY = 0;
    for (const pt of stroke.points) {
        if (pt.x < minX) minX = pt.x;
        if (pt.y < minY) minY = pt.y;
        if (pt.x > maxX) maxX = pt.x;
        if (pt.y > maxY) maxY = pt.y;
    }
    if (stroke.points.length === 0) {
        minX = 0;
        minY = 0;
    }
    return {
        minX,
        minY,
        maxX,
        maxY,
        width: Math.max(1, maxX - minX),
        height: Math.max(1, maxY - minY),
        centerX: (minX + maxX) / 2,
        centerY: (minY + maxY) / 2,
    };
}

export function mergeBoundingBoxes(boxes: StrokeBoundingBox[]): StrokeBoundingBox {
    let minX = A4_WIDTH_PX;
    let minY = A4_HEIGHT_PX;
    let maxX = 0;
    let maxY = 0;
    for (const b of boxes) {
        if (b.minX < minX) minX = b.minX;
        if (b.minY < minY) minY = b.minY;
        if (b.maxX > maxX) maxX = b.maxX;
        if (b.maxY > maxY) maxY = b.maxY;
    }
    return {
        minX,
        minY,
        maxX,
        maxY,
        width: Math.max(1, maxX - minX),
        height: Math.max(1, maxY - minY),
        centerX: (minX + maxX) / 2,
        centerY: (minY + maxY) / 2,
    };
}

function estimateVisualLines(strokes: InkStroke[], lineThreshold = 15): number {
    const centersY = strokes
        .map((s) => computeStrokeBox(s).centerY)
        .sort((a, b) => a - b);
    if (centersY.length === 0) return 1;

    let lines = 1;
    let currentBaseline = centersY[0];
    for (let i = 1; i < centersY.length; i++) {
        if (centersY[i] - currentBaseline > lineThreshold) {
            lines++;
            currentBaseline = centersY[i];
        } else {
            currentBaseline = (currentBaseline + centersY[i]) / 2;
        }
    }
    return Math.max(1, lines);
}

function getFieldRects(sheetContainer: HTMLElement | null): Array<{
    field: string;
    left: number;
    top: number;
    right: number;
    bottom: number;
}> {
    const a4Page = sheetContainer?.querySelector<HTMLElement>('.a4-page') || null;
    if (!a4Page) return [];
    const pageRect = a4Page.getBoundingClientRect();
    const scale = pageRect.width > 0 ? pageRect.width / A4_WIDTH_PX : 1;

    return Array.from(a4Page.querySelectorAll<HTMLElement>('[data-ipd-field]')).map((el) => {
        const r = el.getBoundingClientRect();
        return {
            field: el.getAttribute('data-ipd-field') || '',
            left: (r.left - pageRect.left) / scale,
            top: (r.top - pageRect.top) / scale,
            right: (r.right - pageRect.left) / scale,
            bottom: (r.bottom - pageRect.top) / scale,
        };
    });
}

/**
 * Group pen strokes into paragraph/field clusters using field awareness and generous
 * multi-word thresholds so one handwritten note is sent as 1 clean region instead of fragmented words.
 */
export function clusterStrokesIntoRegions(
    strokes: InkStroke[],
    sheetContainer?: HTMLElement | null
): StrokeRegionCluster[] {
    const penStrokes = strokes.filter((s) => s.tool === 'pen' && s.points.length > 0);
    if (penStrokes.length === 0) return [];

    const fieldRects = getFieldRects(sheetContainer || null);
    const findFieldForBox = (box: StrokeBoundingBox): string | null => {
        for (const f of fieldRects) {
            if (
                box.centerX >= f.left - 12 &&
                box.centerX <= f.right + 12 &&
                box.centerY >= f.top - 16 &&
                box.centerY <= f.bottom + 24
            ) {
                return f.field;
            }
        }
        return null;
    };

    const items = penStrokes
        .map((stroke) => {
            const box = computeStrokeBox(stroke);
            return { stroke, box, field: findFieldForBox(box) };
        })
        .sort((a, b) => a.box.minY - b.box.minY);

    const groups: Array<{
        field: string | null;
        items: Array<{ stroke: InkStroke; box: StrokeBoundingBox; field: string | null }>;
    }> = [];

    const VERTICAL_GAP = 46;
    const HORIZONTAL_GAP = 240;

    for (const item of items) {
        let matchedGroup: (typeof groups)[number] | null = null;

        for (const group of groups) {
            // Merge automatically if both belong to the same clinical [data-ipd-field] section and are within paragraph distance
            if (item.field && group.field === item.field) {
                const gBox = mergeBoundingBoxes(group.items.map((g) => g.box));
                if (item.box.minY <= gBox.maxY + 72 && item.box.maxY >= gBox.minY - 72) {
                    matchedGroup = group;
                    break;
                }
            }

            // Otherwise group by spatial proximity (only when neither conflicts on different fields)
            if (item.field && group.field && item.field !== group.field) {
                continue;
            }
            const gBox = mergeBoundingBoxes(group.items.map((g) => g.box));
            const vClose =
                item.box.minY <= gBox.maxY + VERTICAL_GAP &&
                item.box.maxY >= gBox.minY - VERTICAL_GAP;
            const hClose =
                item.box.minX <= gBox.maxX + HORIZONTAL_GAP &&
                item.box.maxX >= gBox.minX - HORIZONTAL_GAP;
            if (vClose && hClose) {
                matchedGroup = group;
                break;
            }
        }

        if (matchedGroup) {
            matchedGroup.items.push(item);
            if (!matchedGroup.field && item.field) matchedGroup.field = item.field;
        } else {
            groups.push({ field: item.field, items: [item] });
        }
    }

    return groups.map((group, idx) => {
        const groupStrokes = group.items.map((g) => g.stroke);
        const box = mergeBoundingBoxes(group.items.map((g) => g.box));
        return {
            id: `ocr-region-${Date.now()}-${idx}`,
            strokes: groupStrokes,
            box,
            estimatedLines: estimateVisualLines(groupStrokes),
        };
    });
}

/**
 * Inspect live DOM line geometry on the rendered A4 sheet and snap OCR placement
 * flush with the exact dotted line & typography where the clinician wrote.
 */
export function detectFormLineGeometry(
    sheetContainer: HTMLElement | null,
    box: StrokeBoundingBox,
    formKind: 'cover' | 'admission_note' | 'discharge_summary'
): DetectedFormLineGeometry {
    const defaultFontPt = formKind === 'discharge_summary' ? 9.5 : 9.8;
    const defaultLineHeight = 21;

    const a4Page = sheetContainer?.querySelector<HTMLElement>('.a4-page') || null;
    if (!a4Page) {
        const snappedX = Math.max(40, Math.round(box.minX));
        return {
            snappedX,
            snappedY: Math.max(40, Math.round(box.minY)),
            width: Math.max(180, A4_WIDTH_PX - 46 - snappedX),
            lineHeight: defaultLineHeight,
            fontSizePt: defaultFontPt,
            targetField: null,
            fieldLabel: null,
        };
    }

    const pageRect = a4Page.getBoundingClientRect();
    const scale = pageRect.width > 0 ? pageRect.width / A4_WIDTH_PX : 1;

    const toA4 = (r: DOMRect) => ({
        left: (r.left - pageRect.left) / scale,
        top: (r.top - pageRect.top) / scale,
        right: (r.right - pageRect.left) / scale,
        bottom: (r.bottom - pageRect.top) / scale,
        width: r.width / scale,
        height: r.height / scale,
    });

    let matchedFieldEl: HTMLElement | null = null;
    let targetField: string | null = null;

    const fieldEls = Array.from(a4Page.querySelectorAll<HTMLElement>('[data-ipd-field]'));
    for (const el of fieldEls) {
        const r = toA4(el.getBoundingClientRect());
        if (
            box.centerX >= r.left - 12 &&
            box.centerX <= r.right + 12 &&
            box.minY >= r.top - 16 &&
            box.minY <= r.bottom + 24
        ) {
            matchedFieldEl = el;
            targetField = el.getAttribute('data-ipd-field');
            break;
        }
    }

    const searchScope: HTMLElement = matchedFieldEl || a4Page;

    const multilineEls = Array.from(searchScope.querySelectorAll<HTMLElement>('.dotted-multiline'));
    for (const ml of multilineEls) {
        const r = toA4(ml.getBoundingClientRect());
        if (r.width < 100) continue;
        if (box.minY >= r.top - 12 && box.minY <= r.bottom + 36 && box.centerX >= r.left - 12 && box.centerX <= r.right + 12) {
            const lh = 21;
            const lineIdx = Math.max(0, Math.round((box.minY - r.top) / lh));
            const snappedY = Number((r.top + lineIdx * lh).toFixed(1));
            const snappedX = Number(Math.max(r.left, Math.min(box.minX, r.right - 140)).toFixed(1));
            return {
                snappedX,
                snappedY,
                width: Math.max(140, Number((r.right - snappedX).toFixed(1))),
                lineHeight: lh,
                fontSizePt: defaultFontPt,
                targetField,
                fieldLabel: targetField ? IPD_FIELD_LABELS[targetField] || targetField : null,
            };
        }
    }

    const rowEls = Array.from(searchScope.querySelectorAll<HTMLElement>('.dotted-line-text'))
        .map((el) => ({ el, r: toA4(el.getBoundingClientRect()) }))
        .filter(({ r }) => r.width >= 110);

    if (rowEls.length > 0) {
        let rowSpacing = defaultLineHeight;
        for (let i = 0; i < rowEls.length - 1; i++) {
            const a = rowEls[i].r;
            const b = rowEls[i + 1].r;
            if (Math.abs(a.left - b.left) < 25 && b.top > a.top) {
                const diff = b.top - a.top;
                if (diff >= 15 && diff <= 30) {
                    rowSpacing = Number(diff.toFixed(1));
                    break;
                }
            }
        }

        let best = rowEls[0];
        let bestScore = Infinity;
        for (const item of rowEls) {
            const xPenalty =
                box.centerX >= item.r.left - 15 && box.centerX <= item.r.right + 15 ? 0 : 500;
            const dy = Math.abs(box.minY - item.r.top);
            const score = xPenalty + dy;
            if (score < bestScore) {
                bestScore = score;
                best = item;
            }
        }

        if (bestScore < 160) {
            const stepsFromBest = Math.round((box.minY - best.r.top) / rowSpacing);
            const snappedY = Number((best.r.top + stepsFromBest * rowSpacing).toFixed(1));
            const snappedX = Number(
                Math.max(best.r.left, Math.min(box.minX, best.r.right - 130)).toFixed(1)
            );
            return {
                snappedX,
                snappedY,
                width: Math.max(130, Number((best.r.right - snappedX).toFixed(1))),
                lineHeight: rowSpacing,
                fontSizePt: defaultFontPt,
                targetField,
                fieldLabel: targetField ? IPD_FIELD_LABELS[targetField] || targetField : null,
            };
        }
    }

    const fallbackLeft = matchedFieldEl
        ? toA4(matchedFieldEl.getBoundingClientRect()).left
        : Math.max(42, box.minX);
    const fallbackRight = matchedFieldEl
        ? toA4(matchedFieldEl.getBoundingClientRect()).right
        : A4_WIDTH_PX - 46;
    const snappedX = Number(Math.max(fallbackLeft, Math.min(box.minX, fallbackRight - 140)).toFixed(1));

    return {
        snappedX,
        snappedY: Number(Math.max(40, box.minY).toFixed(1)),
        width: Math.max(140, Number((fallbackRight - snappedX).toFixed(1))),
        lineHeight: defaultLineHeight,
        fontSizePt: defaultFontPt,
        targetField,
        fieldLabel: targetField ? IPD_FIELD_LABELS[targetField] || targetField : null,
    };
}

/**
 * Render ONLY ink strokes onto a fast, compact white PNG data URL (max dim 1024px)
 * so uploads & Gemini/OpenThai tokenization stay fast while preserving Thai vowel clarity.
 */
export function renderStrokesToCleanPngDataUrl(
    strokes: InkStroke[],
    box: StrokeBoundingBox
): string {
    const pad = 16;
    const cropWidth = Math.max(60, Math.ceil(box.width + pad * 2));
    const cropHeight = Math.max(40, Math.ceil(box.height + pad * 2));
    const maxDim = Math.max(cropWidth, cropHeight);
    const scale = Math.min(1.75, 1024 / maxDim);

    const canvas = document.createElement('canvas');
    canvas.width = Math.max(100, Math.round(cropWidth * scale));
    canvas.height = Math.max(60, Math.round(cropHeight * scale));

    const ctx = canvas.getContext('2d');
    if (!ctx) {
        throw new Error('Cannot initialize offscreen canvas for OCR');
    }

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);

    ctx.save();
    ctx.scale(scale, scale);
    ctx.translate(pad - box.minX, pad - box.minY);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#000000';
    ctx.fillStyle = '#000000';

    for (const stroke of strokes) {
        const pts = stroke.points;
        if (pts.length === 0) continue;
        const w = Math.max(2.0, Math.min(3.8, stroke.width));
        ctx.lineWidth = w;

        if (pts.length === 1) {
            ctx.beginPath();
            ctx.arc(pts[0].x, pts[0].y, w / 2, 0, Math.PI * 2);
            ctx.fill();
            continue;
        }

        ctx.beginPath();
        ctx.moveTo(pts[0].x, pts[0].y);
        for (let i = 1; i < pts.length - 1; i++) {
            const midX = (pts[i].x + pts[i + 1].x) / 2;
            const midY = (pts[i].y + pts[i + 1].y) / 2;
            ctx.quadraticCurveTo(pts[i].x, pts[i].y, midX, midY);
        }
        const last = pts[pts.length - 1];
        ctx.lineTo(last.x, last.y);
        ctx.stroke();
    }

    ctx.restore();
    return canvas.toDataURL('image/png');
}
