import React, { useState, useEffect } from 'react';
import { Sparkles, Brain, FileSearch, CheckCircle2, Cpu } from 'lucide-react';

interface AiReadingLoadingModalProps {
    isOpen: boolean;
    estimatedSeconds?: number;
    title?: string;
    subtitle?: string;
}

const STEPS = [
    { from: 13, text: 'กำลังเปิดไฟล์และตรวจจับโครงสร้างหน้ากระดาษ...', icon: FileSearch },
    { from: 8, text: 'สแกนตัวอักษรภาษาไทยและตารางด้วย OpenThai 2.1 OCR...', icon: Cpu },
    { from: 4, text: 'วิเคราะห์สาระสำคัญสำหรับนำเรียนและข้อเสนอแนะ...', icon: Brain },
    { from: 0, text: 'ตรวจสอบความถูกต้องและจัดเตรียมข้อมูล...', icon: Sparkles },
];

export default function AiReadingLoadingModal({
    isOpen,
    estimatedSeconds = 15,
    title = 'AI กำลังอ่านและสรุปเอกสาร',
    subtitle = 'ระบบกำลังถอดรหัสข้อความ วิเคราะห์โครงสร้าง และจัดทำสรุปสาระสำคัญ...',
}: AiReadingLoadingModalProps) {
    const [timeLeft, setTimeLeft] = useState(estimatedSeconds);

    useEffect(() => {
        if (!isOpen) {
            setTimeLeft(estimatedSeconds);
            return;
        }

        setTimeLeft(estimatedSeconds);
        const timer = setInterval(() => {
            setTimeLeft((prev) => (prev > 0 ? prev - 1 : 0));
        }, 1000);

        return () => clearInterval(timer);
    }, [isOpen, estimatedSeconds]);

    if (!isOpen) return null;

    // Calculate circular progress percentage (100% to 0%)
    const progressPercent = Math.max(0, Math.min(100, (timeLeft / estimatedSeconds) * 100));
    const strokeDashoffset = 100 - progressPercent;

    // Determine current status message
    const currentStep = STEPS.find((s) => timeLeft >= s.from) || STEPS[STEPS.length - 1];
    const StepIcon = currentStep.icon;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4">
            {/* Backdrop with heavy blur */}
            <div className="fixed inset-0 bg-slate-950/70 backdrop-blur-md transition-opacity duration-300 animate-in fade-in" />

            {/* Modal Card */}
            <div className="relative w-full max-w-lg overflow-hidden rounded-[2.5rem] border border-white/20 bg-gradient-to-b from-white via-indigo-50/50 to-white p-7 text-center shadow-2xl shadow-indigo-950/30 animate-in zoom-in-95 duration-200">
                {/* Decorative Top Glow */}
                <div className="absolute -top-24 left-1/2 h-48 w-48 -translate-x-1/2 rounded-full bg-gradient-to-tr from-indigo-500/20 via-violet-400/30 to-fuchsia-400/20 blur-3xl pointer-events-none" />

                {/* Animated Cartoon Reading Book Illustration */}
                <div className="relative mx-auto mb-4 flex h-48 w-48 items-center justify-center">
                    {/* Glowing background halo */}
                    <div className="absolute h-36 w-36 rounded-full bg-gradient-to-tr from-indigo-200 via-sky-100 to-violet-200 opacity-70 blur-xl animate-pulse" />

                    {/* Cute Cartoon Character SVG */}
                    <div className="relative z-10 animate-character-bob">
                        <svg
                            viewBox="0 0 200 200"
                            className="h-44 w-44 drop-shadow-lg"
                            fill="none"
                            xmlns="http://www.w3.org/2000/svg"
                        >
                            {/* Sparks around head */}
                            <circle cx="45" cy="45" r="3" fill="#fbbf24" className="animate-float-star" />
                            <circle cx="160" cy="55" r="4" fill="#a855f7" className="animate-float-star" style={{ animationDelay: '0.4s' }} />
                            <circle cx="150" cy="30" r="2.5" fill="#38bdf8" className="animate-float-star" style={{ animationDelay: '0.8s' }} />

                            {/* Cute Character Body (Nurse/Doctor/Assistant Mascot) */}
                            {/* Torso/Coat */}
                            <path
                                d="M65 145 C65 118, 135 118, 135 145 L145 185 C145 190, 55 190, 55 185 Z"
                                fill="#ffffff"
                                stroke="#475569"
                                strokeWidth="3.5"
                                strokeLinejoin="round"
                            />
                            {/* Coat Collar & Tie */}
                            <path d="M85 125 L100 145 L115 125" fill="#e0e7ff" stroke="#475569" strokeWidth="2.5" />
                            <path d="M97 142 L103 142 L100 165 Z" fill="#6366f1" />

                            {/* Head */}
                            <ellipse cx="100" cy="85" rx="38" ry="34" fill="#fed7aa" stroke="#475569" strokeWidth="3.5" />

                            {/* Hair */}
                            <path
                                d="M64 80 C60 55, 140 55, 136 80 C130 65, 70 65, 64 80 Z"
                                fill="#78350f"
                            />
                            <path
                                d="M62 82 C65 60, 95 62, 100 75 C105 62, 135 60, 138 82 C142 95, 138 105, 138 105 C138 105, 134 76, 122 78 C110 80, 105 92, 100 92 C95 92, 90 80, 78 78 C66 76, 62 105, 62 105 Z"
                                fill="#92400e"
                            />

                            {/* Cute Nurse/Official Cap */}
                            <path
                                d="M78 52 C78 44, 122 44, 122 52 L126 62 L74 62 Z"
                                fill="#ffffff"
                                stroke="#475569"
                                strokeWidth="3"
                                strokeLinejoin="round"
                            />
                            {/* Red cross on cap */}
                            <path d="M100 48 L100 58 M95 53 L105 53" stroke="#ef4444" strokeWidth="2.5" strokeLinecap="round" />

                            {/* Eyeglasses (Studying/Reading look) */}
                            <rect x="76" y="80" width="18" height="14" rx="4" fill="#e0f2fe" fillOpacity="0.6" stroke="#4f46e5" strokeWidth="2.5" />
                            <rect x="106" y="80" width="18" height="14" rx="4" fill="#e0f2fe" fillOpacity="0.6" stroke="#4f46e5" strokeWidth="2.5" />
                            <line x1="94" y1="87" x2="106" y2="87" stroke="#4f46e5" strokeWidth="2.5" />

                            {/* Eyes (Looking down at the book intently) */}
                            <ellipse cx="85" cy="88" rx="3.5" ry="4" fill="#1e293b" />
                            <circle cx="86.5" cy="86.5" r="1.2" fill="#ffffff" />
                            <ellipse cx="115" cy="88" rx="3.5" ry="4" fill="#1e293b" />
                            <circle cx="116.5" cy="86.5" r="1.2" fill="#ffffff" />

                            {/* Cute Blush Cheeks */}
                            <ellipse cx="73" cy="95" rx="5" ry="3" fill="#fca5a5" opacity="0.8" />
                            <ellipse cx="127" cy="95" rx="5" ry="3" fill="#fca5a5" opacity="0.8" />

                            {/* Happy Focused Mouth */}
                            <path d="M96 98 Q100 102 104 98" stroke="#475569" strokeWidth="2" strokeLinecap="round" fill="none" />

                            {/* Arms Holding the Book */}
                            <path d="M55 140 C55 155, 68 165, 78 160" stroke="#475569" strokeWidth="3.5" fill="#ffffff" />
                            <path d="M145 140 C145 155, 132 165, 122 160" stroke="#475569" strokeWidth="3.5" fill="#ffffff" />

                            {/* OPEN BOOK (Desk & Document) */}
                            {/* Book Spine & Cover */}
                            <path
                                d="M50 156 Q100 168 150 156 L155 186 Q100 196 45 186 Z"
                                fill="#4338ca"
                                stroke="#312e81"
                                strokeWidth="3"
                                strokeLinejoin="round"
                            />
                            {/* Left Page */}
                            <path
                                d="M52 155 Q98 166 98 184 L50 183 Q75 168 52 155 Z"
                                fill="#ffffff"
                                stroke="#64748b"
                                strokeWidth="1.5"
                            />
                            {/* Right Page */}
                            <path
                                d="M102 184 Q102 166 148 155 Q125 168 150 183 Z"
                                fill="#f8fafc"
                                stroke="#64748b"
                                strokeWidth="1.5"
                            />
                            {/* Center Spine */}
                            <line x1="100" y1="165" x2="100" y2="185" stroke="#94a3b8" strokeWidth="2" />

                            {/* Flipping Page (Animated) */}
                            <g className="animate-book-flip origin-center">
                                <path
                                    d="M100 165 Q115 150 120 178 L100 185 Z"
                                    fill="#e0e7ff"
                                    stroke="#6366f1"
                                    strokeWidth="1.5"
                                    opacity="0.85"
                                />
                            </g>

                            {/* Laser Scanner Beam over the book */}
                            <line
                                x1="55"
                                y1="170"
                                x2="145"
                                y2="170"
                                stroke="#06b6d4"
                                strokeWidth="2.5"
                                strokeLinecap="round"
                                className="animate-laser-scan"
                            />

                            {/* Lines of Text on the Pages */}
                            <line x1="62" y1="164" x2="88" y2="167" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                            <line x1="64" y1="170" x2="86" y2="173" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                            <line x1="63" y1="176" x2="85" y2="179" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                            <line x1="112" y1="167" x2="138" y2="164" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                            <line x1="114" y1="173" x2="136" y2="170" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                            <line x1="115" y1="179" x2="137" y2="176" stroke="#94a3b8" strokeWidth="1.5" strokeLinecap="round" />
                        </svg>
                    </div>
                </div>

                {/* Title & Subtitle */}
                <h3 className="text-2xl font-extrabold tracking-tight text-slate-800">
                    {title}
                </h3>
                <p className="mt-1.5 text-xs text-slate-500 max-w-sm mx-auto leading-relaxed">
                    {subtitle}
                </p>

                {/* Countdown Timer with Circular Ring */}
                <div className="my-5 flex items-center justify-center gap-4">
                    {/* Circular Countdown Ring */}
                    <div className="relative flex h-20 w-20 items-center justify-center">
                        <svg className="h-20 w-20 -rotate-90 transform" viewBox="0 0 36 36">
                            {/* Background Track */}
                            <path
                                className="text-slate-200"
                                strokeWidth="3"
                                stroke="currentColor"
                                fill="none"
                                d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                            />
                            {/* Animated Progress Ring */}
                            <path
                                className="text-indigo-600 transition-all duration-1000 ease-linear"
                                strokeDasharray="100, 100"
                                strokeDashoffset={strokeDashoffset}
                                strokeWidth="3.2"
                                strokeLinecap="round"
                                stroke="currentColor"
                                fill="none"
                                d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                            />
                        </svg>
                        {/* Countdown digits */}
                        <div className="absolute flex flex-col items-center justify-center">
                            <span className="text-2xl font-black tabular-nums tracking-tight text-indigo-950">
                                {timeLeft}
                            </span>
                            <span className="text-[10px] font-semibold text-slate-400 -mt-1">วินาที</span>
                        </div>
                    </div>

                    {/* Step Description Card */}
                    <div className="flex-1 text-left bg-white/90 rounded-2xl border border-indigo-100 p-3 shadow-sm">
                        <div className="flex items-center gap-2 text-indigo-700 font-bold text-xs mb-1">
                            <StepIcon className="h-4 w-4 shrink-0 animate-pulse" />
                            <span>
                                {timeLeft > 0 ? `ขั้นตอนการประมวลผล (~${timeLeft}s)` : 'กำลังเสร็จสิ้น...'}
                            </span>
                        </div>
                        <p className="text-xs text-slate-700 leading-snug font-medium">
                            {timeLeft > 0
                                ? currentStep.text
                                : '⏳ กำลังประมวลผลขั้นตอนสุดท้าย กรุณารอสักครู่...'}
                        </p>
                    </div>
                </div>

                {/* Engine Badge Footnote */}
                <div className="mt-3 flex items-center justify-center gap-1.5 text-[11px] text-slate-400">
                    <span className="inline-block h-2 w-2 rounded-full bg-emerald-500 animate-ping" />
                    <span>OpenThai 2.1 Hybrid OCR & AI Assistant</span>
                </div>
            </div>
        </div>
    );
}
