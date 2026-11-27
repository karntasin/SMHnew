import React, { useRef, useState } from 'react';
import { ArrowDown, ArrowUp, Check, FileInput, GripVertical, Trash2 } from 'lucide-react';
import { A4_HEIGHT_PX, A4_WIDTH_PX } from './SheetInkOverlay';
import { IPD_FIELD_LABELS } from './handwritingOcrHelpers';

export interface ChartTextBlock {
    id: string;
    x: number;
    y: number;
    width: number;
    lineHeight: number;
    fontSizePt: number;
    fontWeight?: 'normal' | 'semibold';
    color: string;
    text: string;
    targetField?: string | null;
    ocrEngine?: string;
}

interface SheetTypedTextOverlayProps {
    blocks: ChartTextBlock[];
    editable: boolean;
    onBlocksChange: (nextBlocks: ChartTextBlock[]) => void;
    onApplyToField?: (block: ChartTextBlock) => Promise<void> | void;
}

/**
 * Interactive Sarabun typed-text overlay rendered in exact A4 form coordinates (794×1123 px).
 * Snaps cleanly onto dotted form lines and allows inline editing, line nudging, dragging,
 * or applying recognized text straight into the structured clinical form field.
 */
export default function SheetTypedTextOverlay({
    blocks,
    editable,
    onBlocksChange,
    onApplyToField,
}: SheetTypedTextOverlayProps) {
    const [selectedId, setSelectedId] = useState<string | null>(null);
    const [editingId, setEditingId] = useState<string | null>(null);
    const [applyingId, setApplyingId] = useState<string | null>(null);
    const containerRef = useRef<HTMLDivElement>(null);
    const dragRef = useRef<{
        id: string;
        startClientX: number;
        startClientY: number;
        origX: number;
        origY: number;
        scale: number;
    } | null>(null);

    if (blocks.length === 0 && !editable) return null;

    const updateBlock = (id: string, patch: Partial<ChartTextBlock>) => {
        onBlocksChange(blocks.map((b) => (b.id === id ? { ...b, ...patch } : b)));
    };

    const deleteBlock = (id: string) => {
        onBlocksChange(blocks.filter((b) => b.id !== id));
        if (selectedId === id) setSelectedId(null);
        if (editingId === id) setEditingId(null);
    };

    const nudgeY = (block: ChartTextBlock, deltaPx: number) => {
        updateBlock(block.id, {
            y: Math.max(24, Math.min(A4_HEIGHT_PX - 30, Number((block.y + deltaPx).toFixed(1)))),
        });
    };

    const startDrag = (e: React.PointerEvent, block: ChartTextBlock) => {
        if (!editable) return;
        e.preventDefault();
        e.stopPropagation();

        const rect = containerRef.current?.getBoundingClientRect();
        const scale = rect && rect.width > 0 ? rect.width / A4_WIDTH_PX : 1;

        try {
            (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
        } catch {
            // Ignore synthetic capture error
        }

        setSelectedId(block.id);
        dragRef.current = {
            id: block.id,
            startClientX: e.clientX,
            startClientY: e.clientY,
            origX: block.x,
            origY: block.y,
            scale,
        };
    };

    const onDragMove = (e: React.PointerEvent) => {
        const d = dragRef.current;
        if (!d) return;
        e.preventDefault();
        const dx = (e.clientX - d.startClientX) / d.scale;
        const dy = (e.clientY - d.startClientY) / d.scale;
        updateBlock(d.id, {
            x: Math.max(20, Math.min(A4_WIDTH_PX - 120, Number((d.origX + dx).toFixed(1)))),
            y: Math.max(20, Math.min(A4_HEIGHT_PX - 30, Number((d.origY + dy).toFixed(1)))),
        });
    };

    const stopDrag = (e: React.PointerEvent) => {
        if (!dragRef.current) return;
        dragRef.current = null;
        try {
            if ((e.currentTarget as HTMLElement).hasPointerCapture(e.pointerId)) {
                (e.currentTarget as HTMLElement).releasePointerCapture(e.pointerId);
            }
        } catch {
            // Ignore
        }
    };

    return (
        <div
            ref={containerRef}
            className="pointer-events-none absolute inset-0 z-15 h-full w-full print:hidden"
        >
            {blocks.map((block) => {
                const isSelected = editable && (selectedId === block.id || editingId === block.id);
                const isEditing = editable && editingId === block.id;
                const fieldLabel = block.targetField
                    ? IPD_FIELD_LABELS[block.targetField] || block.targetField
                    : null;

                return (
                    <div
                        key={block.id}
                        style={{
                            position: 'absolute',
                            left: `${block.x}px`,
                            top: `${block.y}px`,
                            width: `${block.width}px`,
                            fontFamily: "'Sarabun', 'TH Sarabun New', sans-serif",
                            fontSize: `${block.fontSizePt}pt`,
                            lineHeight: `${block.lineHeight}px`,
                            color: block.color || '#000000',
                            fontWeight: block.fontWeight === 'semibold' ? 600 : 400,
                        }}
                        className={`group rounded-xs transition-shadow ${
                            editable
                                ? isSelected
                                    ? 'pointer-events-auto bg-indigo-50/45 ring-2 ring-indigo-500'
                                    : 'pointer-events-auto bg-amber-50/20 ring-1 ring-dashed ring-indigo-300/80 hover:bg-indigo-50/35'
                                : 'pointer-events-none'
                        }`}
                        onClick={(e) => {
                            if (!editable) return;
                            e.stopPropagation();
                            setSelectedId(block.id);
                        }}
                    >
                        {/* Floating Adjustment Bar above selected text block */}
                        {isSelected && (
                            <div
                                className="absolute -top-8 left-0 z-30 flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-900 px-1.5 py-1 text-[10px] text-white shadow-lg whitespace-nowrap"
                                onClick={(e) => e.stopPropagation()}
                            >
                                <button
                                    type="button"
                                    onPointerDown={(e) => startDrag(e, block)}
                                    onPointerMove={onDragMove}
                                    onPointerUp={stopDrag}
                                    onPointerCancel={stopDrag}
                                    className="inline-flex cursor-grab items-center gap-0.5 rounded bg-slate-800 px-1.5 py-0.5 text-slate-200 hover:bg-slate-700 active:cursor-grabbing touch-none"
                                    title="ลากย้ายตำแหน่ง"
                                >
                                    <GripVertical className="h-3 w-3" />
                                    <span>ย้าย</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => nudgeY(block, -block.lineHeight / 2)}
                                    className="rounded bg-slate-800 p-0.5 hover:bg-slate-700"
                                    title="ขยับขึ้นครึ่งบรรทัด"
                                >
                                    <ArrowUp className="h-3 w-3" />
                                </button>
                                <button
                                    type="button"
                                    onClick={() => nudgeY(block, block.lineHeight / 2)}
                                    className="rounded bg-slate-800 p-0.5 hover:bg-slate-700"
                                    title="ขยับลงครึ่งบรรทัด"
                                >
                                    <ArrowDown className="h-3 w-3" />
                                </button>

                                {block.targetField && onApplyToField && (
                                    <button
                                        type="button"
                                        disabled={applyingId === block.id}
                                        onClick={async () => {
                                            setApplyingId(block.id);
                                            try {
                                                await onApplyToField(block);
                                            } finally {
                                                setApplyingId(null);
                                            }
                                        }}
                                        className="inline-flex items-center gap-1 rounded bg-emerald-600 px-1.5 py-0.5 font-semibold text-white hover:bg-emerald-500 disabled:opacity-50"
                                        title={`ผนวกข้อความลงข้อมูลฟอร์มหลัก (${fieldLabel})`}
                                    >
                                        <FileInput className="h-3 w-3" />
                                        <span>ลงช่องฟอร์ม</span>
                                    </button>
                                )}

                                <button
                                    type="button"
                                    onClick={() => setEditingId(isEditing ? null : block.id)}
                                    className={`inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 font-semibold ${
                                        isEditing ? 'bg-indigo-500 text-white' : 'bg-slate-800 hover:bg-slate-700'
                                    }`}
                                >
                                    <Check className="h-3 w-3" />
                                    <span>{isEditing ? 'เสร็จ' : 'แก้คำ'}</span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => deleteBlock(block.id)}
                                    className="rounded bg-rose-700 p-0.5 text-white hover:bg-rose-600"
                                    title="ลบข้อความนี้"
                                >
                                    <Trash2 className="h-3 w-3" />
                                </button>
                            </div>
                        )}

                        {isEditing ? (
                            <textarea
                                autoFocus
                                rows={Math.max(1, block.text.split('\n').length)}
                                value={block.text}
                                onChange={(e) => updateBlock(block.id, { text: e.target.value })}
                                style={{
                                    fontFamily: "'Sarabun', 'TH Sarabun New', sans-serif",
                                    fontSize: `${block.fontSizePt}pt`,
                                    lineHeight: `${block.lineHeight}px`,
                                }}
                                className="w-full resize-none border-0 bg-white/95 p-0 text-black outline-none ring-1 ring-indigo-400"
                            />
                        ) : (
                            <div
                                onDoubleClick={() => {
                                    if (editable) setEditingId(block.id);
                                }}
                                className="whitespace-pre-wrap break-words px-0.5"
                            >
                                {block.text}
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

/**
 * Print-ready layer rendering converted OCR text in exact form Sarabun font & line spacing.
 */
export function TypedTextPrintOverlay({ blocks }: { blocks: ChartTextBlock[] }) {
    if (!blocks || blocks.length === 0) return null;

    return (
        <div className="pointer-events-none absolute inset-0 z-15 h-full w-full">
            {blocks.map((block) => (
                <div
                    key={block.id}
                    style={{
                        position: 'absolute',
                        left: `${block.x}px`,
                        top: `${block.y}px`,
                        width: `${block.width}px`,
                        fontFamily: "'Sarabun', 'TH Sarabun New', sans-serif",
                        fontSize: `${block.fontSizePt}pt`,
                        lineHeight: `${block.lineHeight}px`,
                        color: block.color || '#000000',
                        fontWeight: block.fontWeight === 'semibold' ? 600 : 400,
                    }}
                    className="whitespace-pre-wrap break-words px-0.5"
                >
                    {block.text}
                </div>
            ))}
        </div>
    );
}
