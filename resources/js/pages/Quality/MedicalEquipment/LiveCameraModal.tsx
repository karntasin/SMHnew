import React, { useEffect, useRef, useState } from 'react';
import { Camera, X, RefreshCw, Check, AlertCircle } from 'lucide-react';
import { Button } from '@/components/ui/button';

interface LiveCameraModalProps {
    isOpen: boolean;
    onClose: () => void;
    onCapture: (file: File, previewUrl: string) => void;
}

export default function LiveCameraModal({ isOpen, onClose, onCapture }: LiveCameraModalProps) {
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);

    const [facingMode, setFacingMode] = useState<'environment' | 'user'>('environment');
    const [capturedPreview, setCapturedPreview] = useState<string | null>(null);
    const [capturedFile, setCapturedFile] = useState<File | null>(null);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const [isLoading, setIsLoading] = useState<boolean>(true);

    const startCamera = async (mode: 'environment' | 'user') => {
        setIsLoading(true);
        setErrorMsg(null);
        setCapturedPreview(null);
        setCapturedFile(null);

        // Stop any existing stream
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }

        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('เบราว์เซอร์นี้ไม่รองรับการเปิดกล้องโดยตรง กรุณาใช้การเลือกไฟล์ภาพ');
            }

            let stream: MediaStream;
            try {
                // Try with ideal facingMode
                stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        facingMode: { ideal: mode },
                        width: { ideal: 1920 },
                        height: { ideal: 1080 },
                    },
                    audio: false,
                });
            } catch {
                // Fallback to basic video without facingMode constraint
                stream = await navigator.mediaDevices.getUserMedia({
                    video: true,
                    audio: false,
                });
            }

            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }
            setIsLoading(false);
        } catch (err: any) {
            console.error('Camera open error:', err);
            setIsLoading(false);
            setErrorMsg(err.message || 'ไม่สามารถเปิดกล้องได้ กรุณาตรวจสอบสิทธิ์การเข้าถึงกล้อง');
        }
    };

    useEffect(() => {
        if (isOpen) {
            startCamera(facingMode);
        } else {
            stopCamera();
        }

        return () => {
            stopCamera();
        };
    }, [isOpen, facingMode]);

    const stopCamera = () => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
    };

    const handleSwitchCamera = () => {
        setFacingMode((prev) => (prev === 'environment' ? 'user' : 'environment'));
    };

    const handleTakePhoto = () => {
        if (!videoRef.current || !canvasRef.current) return;

        const video = videoRef.current;
        const canvas = canvasRef.current;

        const width = video.videoWidth || 1280;
        const height = video.videoHeight || 720;

        canvas.width = width;
        canvas.height = height;

        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        // If front camera, mirror image
        if (facingMode === 'user') {
            ctx.translate(width, 0);
            ctx.scale(-1, 1);
        }

        ctx.drawImage(video, 0, 0, width, height);

        canvas.toBlob(
            (blob) => {
                if (!blob) return;
                const timestamp = new Date().toISOString().replace(/[:.-]/g, '');
                const file = new File([blob], `medical_inspection_${timestamp}.jpg`, {
                    type: 'image/jpeg',
                });
                const dataUrl = canvas.toDataURL('image/jpeg', 0.88);

                setCapturedPreview(dataUrl);
                setCapturedFile(file);

                // Pause video while reviewing
                video.pause();
            },
            'image/jpeg',
            0.88
        );
    };

    const handleRetake = () => {
        setCapturedPreview(null);
        setCapturedFile(null);
        if (videoRef.current) {
            videoRef.current.play();
        }
    };

    const handleConfirm = () => {
        if (capturedFile && capturedPreview) {
            onCapture(capturedFile, capturedPreview);
            stopCamera();
            onClose();
        }
    };

    if (!isOpen) return null;

    return (
        <div className="fixed inset-0 z-50 bg-black/90 flex flex-col justify-between p-3 sm:p-6 animate-in fade-in">
            {/* Top Bar */}
            <div className="flex items-center justify-between text-white z-10 py-1">
                <div className="flex items-center gap-2">
                    <Camera className="w-5 h-5 text-cyan-400" />
                    <span className="font-bold text-sm">ถ่ายภาพอุปกรณ์หลังตรวจเสร็จ</span>
                </div>
                <button
                    type="button"
                    onClick={() => {
                        stopCamera();
                        onClose();
                    }}
                    className="p-2 bg-white/20 hover:bg-white/30 rounded-full text-white transition-colors"
                >
                    <X className="w-5 h-5" />
                </button>
            </div>

            {/* Viewfinder Canvas / Video */}
            <div className="relative flex-1 flex items-center justify-center overflow-hidden my-2 rounded-2xl bg-black border border-white/10">
                {errorMsg ? (
                    <div className="p-6 text-center text-white max-w-sm space-y-3">
                        <AlertCircle className="w-12 h-12 text-rose-500 mx-auto" />
                        <h4 className="font-bold text-base">ไม่สามารถเปิดกล้องได้</h4>
                        <p className="text-xs text-white/70">{errorMsg}</p>
                        <p className="text-3xs text-white/50">
                            บนคอมพิวเตอร์ตั้งโต๊ะ หรือหากเบราว์เซอร์ไม่อนุญาต สามารถใช้ปุ่ม "เลือกรูปภาพจากเครื่อง" เพื่ออัปโหลดไฟล์รูปภาพได้
                        </p>
                        <Button
                            type="button"
                            variant="secondary"
                            onClick={() => startCamera(facingMode)}
                            className="text-xs mt-2"
                        >
                            ลองเปิดกล้องใหม่อีกครั้ง
                        </Button>
                    </div>
                ) : (
                    <>
                        {/* Live Video Stream */}
                        <video
                            ref={videoRef}
                            playsInline
                            autoPlay
                            muted
                            className={`w-full h-full object-cover rounded-2xl ${
                                capturedPreview ? 'hidden' : 'block'
                            }`}
                        />

                        {/* Captured Preview */}
                        {capturedPreview && (
                            <img
                                src={capturedPreview}
                                alt="ภาพที่ถ่าย"
                                className="w-full h-full object-contain rounded-2xl"
                            />
                        )}

                        {/* Hidden canvas used to snap frame */}
                        <canvas ref={canvasRef} className="hidden" />

                        {isLoading && !capturedPreview && (
                            <div className="absolute inset-0 flex items-center justify-center bg-black/60 text-white text-xs gap-2">
                                <RefreshCw className="w-5 h-5 animate-spin text-cyan-400" />
                                <span>กำลังเชื่อมต่อกล้อง...</span>
                            </div>
                        )}
                    </>
                )}
            </div>

            {/* Bottom Controls Bar */}
            <div className="flex items-center justify-around py-3 z-10 max-w-md mx-auto w-full">
                {capturedPreview ? (
                    /* Review Action Buttons */
                    <div className="flex items-center gap-4 w-full justify-center">
                        <button
                            type="button"
                            onClick={handleRetake}
                            className="px-5 py-3 rounded-xl bg-white/20 hover:bg-white/30 text-white font-bold text-xs flex items-center gap-2 transition-colors"
                        >
                            <RefreshCw className="w-4 h-4" /> ถ่ายใหม่
                        </button>
                        <button
                            type="button"
                            onClick={handleConfirm}
                            className="px-6 py-3 rounded-xl bg-cyan-600 hover:bg-cyan-500 text-white font-bold text-xs flex items-center gap-2 shadow-lg transition-colors"
                        >
                            <Check className="w-4 h-4" /> ใช้ภาพนี้
                        </button>
                    </div>
                ) : (
                    /* Live Viewfinder Controls */
                    <div className="flex items-center justify-around w-full">
                        {/* Switch camera button */}
                        <button
                            type="button"
                            onClick={handleSwitchCamera}
                            disabled={isLoading || Boolean(errorMsg)}
                            className="p-3.5 rounded-full bg-white/20 hover:bg-white/30 text-white disabled:opacity-30 transition-colors"
                            title="สลับกล้องหน้า/กล้องหลัง"
                        >
                            <RefreshCw className="w-5 h-5" />
                        </button>

                        {/* Big Shutter Button */}
                        <button
                            type="button"
                            onClick={handleTakePhoto}
                            disabled={isLoading || Boolean(errorMsg)}
                            className="w-18 h-18 rounded-full border-4 border-white bg-cyan-500 hover:bg-cyan-400 active:scale-95 disabled:opacity-40 transition-all flex items-center justify-center shadow-xl"
                            title="กดเพื่อถ่ายภาพ"
                        >
                            <div className="w-14 h-14 rounded-full bg-white" />
                        </button>

                        {/* Close button */}
                        <button
                            type="button"
                            onClick={() => {
                                stopCamera();
                                onClose();
                            }}
                            className="p-3.5 rounded-full bg-white/20 hover:bg-white/30 text-white transition-colors"
                            title="ยกเลิก"
                        >
                            <X className="w-5 h-5" />
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
}
