import React, { useCallback, useEffect, useRef } from 'react';

export const A4_WIDTH_PX = 794;
export const A4_HEIGHT_PX = 1123;

export interface InkPoint {
    x: number;
    y: number;
    p?: number;
}

export interface InkStroke {
    id: string;
    tool: 'pen' | 'highlighter';
    color: string;
    width: number;
    points: InkPoint[];
}

export type InkToolType = 'pan' | 'pen' | 'highlighter' | 'eraser';

interface SheetInkOverlayProps {
    strokes: InkStroke[];
    writingEnabled: boolean;
    tool: InkToolType;
    color: string;
    strokeWidth: number;
    penOnly: boolean;
    onStrokesChange: (nextStrokes: InkStroke[]) => void;
}

function drawSmoothStroke(ctx: CanvasRenderingContext2D, stroke: InkStroke): void {
    const pts = stroke.points;
    if (pts.length === 0) return;

    ctx.save();
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = stroke.color;

    if (stroke.tool === 'highlighter') {
        ctx.globalAlpha = 0.34;
        ctx.globalCompositeOperation = 'multiply';
        ctx.lineWidth = stroke.width * 4.2;
    } else {
        ctx.globalAlpha = 0.96;
        ctx.lineWidth = stroke.width;
    }

    if (pts.length === 1) {
        ctx.fillStyle = stroke.color;
        ctx.beginPath();
        ctx.arc(pts[0].x, pts[0].y, ctx.lineWidth / 2, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();
        return;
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
    ctx.restore();
}

function distancePointToSegment(
    px: number,
    py: number,
    ax: number,
    ay: number,
    bx: number,
    by: number
): number {
    const dx = bx - ax;
    const dy = by - ay;
    const lenSq = dx * dx + dy * dy;
    if (lenSq === 0) return Math.hypot(px - ax, py - ay);
    const t = Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / lenSq));
    return Math.hypot(px - (ax + t * dx), py - (ay + t * dy));
}

function hitTestStroke(stroke: InkStroke, x: number, y: number, tolerance = 16): boolean {
    const pts = stroke.points;
    if (pts.length === 0) return false;
    if (pts.length === 1) {
        return Math.hypot(x - pts[0].x, y - pts[0].y) <= tolerance;
    }
    for (let i = 0; i < pts.length - 1; i++) {
        if (distancePointToSegment(x, y, pts[i].x, pts[i].y, pts[i + 1].x, pts[i + 1].y) <= tolerance) {
            return true;
        }
    }
    return false;
}

export function strokeToSvgPath(points: InkPoint[]): string {
    if (points.length === 0) return '';
    if (points.length === 1) {
        return `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)} L ${(points[0].x + 0.1).toFixed(1)} ${points[0].y.toFixed(1)}`;
    }
    let d = `M ${points[0].x.toFixed(1)} ${points[0].y.toFixed(1)}`;
    for (let i = 1; i < points.length - 1; i++) {
        const midX = ((points[i].x + points[i + 1].x) / 2).toFixed(1);
        const midY = ((points[i].y + points[i + 1].y) / 2).toFixed(1);
        d += ` Q ${points[i].x.toFixed(1)} ${points[i].y.toFixed(1)} ${midX} ${midY}`;
    }
    const last = points[points.length - 1];
    d += ` L ${last.x.toFixed(1)} ${last.y.toFixed(1)}`;
    return d;
}

export function InkSvgPrintOverlay({ strokes }: { strokes: InkStroke[] }) {
    if (!strokes || strokes.length === 0) return null;
    return (
        <svg
            viewBox={`0 0 ${A4_WIDTH_PX} ${A4_HEIGHT_PX}`}
            className="pointer-events-none absolute inset-0 z-20 h-full w-full"
            preserveAspectRatio="none"
        >
            {strokes.map((s) => (
                <path
                    key={s.id}
                    d={strokeToSvgPath(s.points)}
                    fill="none"
                    stroke={s.color}
                    strokeWidth={s.tool === 'highlighter' ? s.width * 4.2 : s.width}
                    strokeOpacity={s.tool === 'highlighter' ? 0.34 : 0.96}
                    strokeLinecap="round"
                    strokeLinejoin="round"
                />
            ))}
        </svg>
    );
}

/**
 * Resolution-independent PointerEvent Ink Overlay for Apple Pencil (iPad),
 * Android S-Pen/Stylus, Touch, and Mouse writing inside ScaledA4Sheet.
 */
export default function SheetInkOverlay({
    strokes,
    writingEnabled,
    tool,
    color,
    strokeWidth,
    penOnly,
    onStrokesChange,
}: SheetInkOverlayProps) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const activeStrokeRef = useRef<InkStroke | null>(null);
    const activePointerIdRef = useRef<number | null>(null);
    const erasedChangedRef = useRef(false);
    const workingStrokesRef = useRef<InkStroke[]>(strokes);

    useEffect(() => {
        workingStrokesRef.current = strokes;
    }, [strokes]);

    const redrawCanvas = useCallback((list: InkStroke[], draft?: InkStroke | null) => {
        const canvas = canvasRef.current;
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        ctx.save();
        ctx.setTransform(2, 0, 0, 2, 0, 0); // HiDPI 2x scale
        ctx.clearRect(0, 0, A4_WIDTH_PX, A4_HEIGHT_PX);

        for (const s of list) {
            drawSmoothStroke(ctx, s);
        }
        if (draft) {
            drawSmoothStroke(ctx, draft);
        }
        ctx.restore();
    }, []);

    useEffect(() => {
        redrawCanvas(strokes, activeStrokeRef.current);
    }, [strokes, redrawCanvas]);

    // Prevent iPadOS Safari from turning Apple Pencil slow strokes into page scroll or text selection
    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas) return;

        const handleTouchGuard = (e: TouchEvent) => {
            if (!writingEnabled || tool === 'pan') return;
            const touch: any = e.touches?.[0];
            if (!penOnly || touch?.touchType === 'stylus') {
                e.preventDefault();
            }
        };

        canvas.addEventListener('touchstart', handleTouchGuard, { passive: false });
        canvas.addEventListener('touchmove', handleTouchGuard, { passive: false });
        return () => {
            canvas.removeEventListener('touchstart', handleTouchGuard);
            canvas.removeEventListener('touchmove', handleTouchGuard);
        };
    }, [writingEnabled, tool, penOnly]);

    const getA4Coords = (e: React.PointerEvent<HTMLCanvasElement>): InkPoint => {
        const canvas = canvasRef.current;
        if (!canvas) return { x: 0, y: 0 };
        const rect = canvas.getBoundingClientRect();
        const x = Math.max(0, Math.min(A4_WIDTH_PX, ((e.clientX - rect.left) / rect.width) * A4_WIDTH_PX));
        const y = Math.max(0, Math.min(A4_HEIGHT_PX, ((e.clientY - rect.top) / rect.height) * A4_HEIGHT_PX));
        const p = e.pointerType === 'pen' && e.pressure > 0 ? Number(e.pressure.toFixed(2)) : undefined;
        return { x: Number(x.toFixed(1)), y: Number(y.toFixed(1)), p };
    };

    const isInteractive = writingEnabled && tool !== 'pan';

    const shouldIgnorePointer = (e: React.PointerEvent<HTMLCanvasElement>) => {
        if (!isInteractive) return true;
        if (e.pointerType === 'mouse' && e.button !== 0 && activePointerIdRef.current === null) return true;
        // Palm rejection: ignore finger/palm touches when Pen-Only mode is active
        if (penOnly && e.pointerType === 'touch') return true;
        return false;
    };

    const handlePointerDown = (e: React.PointerEvent<HTMLCanvasElement>) => {
        if (shouldIgnorePointer(e)) return;
        e.preventDefault();
        e.stopPropagation();

        try {
            e.currentTarget.setPointerCapture(e.pointerId);
        } catch {
            // Ignore capture error if synthetic
        }
        activePointerIdRef.current = e.pointerId;

        const pt = getA4Coords(e);

        if (tool === 'eraser') {
            erasedChangedRef.current = false;
            const remaining = workingStrokesRef.current.filter((s) => !hitTestStroke(s, pt.x, pt.y));
            if (remaining.length !== workingStrokesRef.current.length) {
                workingStrokesRef.current = remaining;
                erasedChangedRef.current = true;
                redrawCanvas(remaining, null);
            }
            return;
        }

        const effectiveWidth =
            e.pointerType === 'pen' && pt.p ? Number((strokeWidth * (0.75 + pt.p * 0.55)).toFixed(2)) : strokeWidth;

        const newStroke: InkStroke = {
            id: `ink-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`,
            tool: tool === 'highlighter' ? 'highlighter' : 'pen',
            color,
            width: effectiveWidth,
            points: [pt],
        };
        activeStrokeRef.current = newStroke;
        redrawCanvas(workingStrokesRef.current, newStroke);
    };

    const handlePointerMove = (e: React.PointerEvent<HTMLCanvasElement>) => {
        if (activePointerIdRef.current !== e.pointerId) return;
        if (penOnly && e.pointerType === 'touch') return;

        e.preventDefault();
        const pt = getA4Coords(e);

        if (tool === 'eraser') {
            const remaining = workingStrokesRef.current.filter((s) => !hitTestStroke(s, pt.x, pt.y));
            if (remaining.length !== workingStrokesRef.current.length) {
                workingStrokesRef.current = remaining;
                erasedChangedRef.current = true;
                redrawCanvas(remaining, null);
            }
            return;
        }

        const active = activeStrokeRef.current;
        if (!active) return;

        const prevPt = active.points[active.points.length - 1];
        if (prevPt && Math.hypot(pt.x - prevPt.x, pt.y - prevPt.y) < 1.2) {
            return;
        }

        active.points.push(pt);
        redrawCanvas(workingStrokesRef.current, active);
    };

    const finishPointer = (e: React.PointerEvent<HTMLCanvasElement>) => {
        if (activePointerIdRef.current !== e.pointerId) return;
        activePointerIdRef.current = null;

        if (e.currentTarget.hasPointerCapture(e.pointerId)) {
            try {
                e.currentTarget.releasePointerCapture(e.pointerId);
            } catch {
                // Ignore
            }
        }

        if (tool === 'eraser') {
            if (erasedChangedRef.current) {
                erasedChangedRef.current = false;
                onStrokesChange([...workingStrokesRef.current]);
            }
            return;
        }

        const finished = activeStrokeRef.current;
        activeStrokeRef.current = null;
        if (finished && finished.points.length > 0) {
            const next = [...workingStrokesRef.current, finished];
            workingStrokesRef.current = next;
            redrawCanvas(next, null);
            onStrokesChange(next);
        }
    };

    return (
        <canvas
            ref={canvasRef}
            width={A4_WIDTH_PX * 2}
            height={A4_HEIGHT_PX * 2}
            onPointerDown={handlePointerDown}
            onPointerMove={handlePointerMove}
            onPointerUp={finishPointer}
            onPointerCancel={finishPointer}
            onContextMenu={(e) => {
                if (isInteractive) e.preventDefault();
            }}
            style={{
                touchAction: isInteractive ? (penOnly ? 'pan-x pan-y' : 'none') : 'auto',
                WebkitUserSelect: 'none',
                userSelect: 'none',
            }}
            className={`absolute inset-0 z-20 h-full w-full print:hidden ${
                isInteractive
                    ? tool === 'eraser'
                        ? 'cursor-cell pointer-events-auto'
                        : 'cursor-crosshair pointer-events-auto'
                    : 'pointer-events-none'
            }`}
        />
    );
}
