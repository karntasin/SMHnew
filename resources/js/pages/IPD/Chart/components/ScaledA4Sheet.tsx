import React, { useEffect, useRef, useState } from 'react';
import { A4_HEIGHT_PX, A4_WIDTH_PX } from './SheetInkOverlay';

export type A4FitMode = 'width' | 'page' | 'custom';

interface ScaledA4SheetProps {
    fitMode: A4FitMode;
    customScale?: number;
    containerMaxHeight?: number;
    onComputedScaleChange?: (scale: number) => void;
    overlay?: React.ReactNode;
    children: React.ReactNode;
}

/**
 * Scales fixed 210mm × 297mm (794×1123 px) A4 sheets smoothly to fit mobile phones,
 * tablets, iPads, and desktop containers without clipping or breaking overlay coordinates.
 */
export default function ScaledA4Sheet({
    fitMode,
    customScale = 1,
    containerMaxHeight,
    onComputedScaleChange,
    overlay,
    children,
}: ScaledA4SheetProps) {
    const outerRef = useRef<HTMLDivElement>(null);
    const [stageSize, setStageSize] = useState<{ width: number; height: number }>({
        width: A4_WIDTH_PX,
        height: typeof window !== 'undefined' ? window.innerHeight - 180 : 720,
    });

    useEffect(() => {
        const el = outerRef.current;
        if (!el) return;

        const updateSize = () => {
            const rect = el.getBoundingClientRect();
            const availH =
                containerMaxHeight ||
                (typeof window !== 'undefined' ? Math.max(360, window.innerHeight - 210) : 700);
            setStageSize({
                width: Math.max(240, rect.width),
                height: Math.max(320, availH),
            });
        };

        updateSize();
        const observer = new ResizeObserver(updateSize);
        observer.observe(el);
        window.addEventListener('resize', updateSize);
        window.addEventListener('orientationchange', updateSize);

        return () => {
            observer.disconnect();
            window.removeEventListener('resize', updateSize);
            window.removeEventListener('orientationchange', updateSize);
        };
    }, [containerMaxHeight]);

    let scale = customScale;
    if (fitMode === 'width') {
        scale = Math.min(1.15, Math.max(0.28, stageSize.width / A4_WIDTH_PX));
    } else if (fitMode === 'page') {
        scale = Math.min(
            1.15,
            Math.max(0.25, Math.min(stageSize.width / A4_WIDTH_PX, stageSize.height / A4_HEIGHT_PX))
        );
    } else {
        scale = Math.min(1.75, Math.max(0.35, customScale));
    }

    useEffect(() => {
        onComputedScaleChange?.(scale);
    }, [scale, onComputedScaleChange]);

    const scaledWidth = Math.round(A4_WIDTH_PX * scale);
    const scaledHeight = Math.round(A4_HEIGHT_PX * scale);

    return (
        <div ref={outerRef} className="flex w-full justify-center overflow-x-auto">
            <div
                className="relative shrink-0 overflow-hidden rounded-sm bg-white shadow-xl ring-1 ring-slate-300"
                style={{
                    width: `${scaledWidth}px`,
                    height: `${scaledHeight}px`,
                }}
            >
                <div
                    className="relative origin-top-left"
                    style={{
                        width: `${A4_WIDTH_PX}px`,
                        height: `${A4_HEIGHT_PX}px`,
                        transform: `scale(${scale})`,
                    }}
                >
                    <div className="h-full w-full [&_.a4-page]:mb-0! [&_.a4-page]:shadow-none!">
                        {children}
                    </div>
                    {overlay}
                </div>
            </div>
        </div>
    );
}
