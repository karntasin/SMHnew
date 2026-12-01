import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import { QualityMedicalProfile } from './types';
import { 
    Printer, 
    QrCode, 
    Search, 
    Filter, 
    ArrowLeft, 
    CheckSquare, 
    Square, 
    Stethoscope, 
    Scissors,
    Layers,
    Grid,
    Check,
    HelpCircle,
    Activity,
    ShieldAlert,
    BatteryCharging,
    Disc,
    Calendar
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import QRCode from 'qrcode';

interface Props {
    profiles: QualityMedicalProfile[];
    categories: string[];
    filters: {
        q?: string;
        device_category?: string;
        risk_level?: string;
    };
    hospitalName?: string;
}

export default function PrintQr({
    profiles,
    categories,
    filters,
    hospitalName = 'โรงพยาบาลค่ายสุรสิงหนาท',
}: Props) {
    const [q, setQ] = useState(filters.q || '');
    const [category, setCategory] = useState(filters.device_category || '');
    const [risk, setRisk] = useState(filters.risk_level || '');
    const [selectedIds, setSelectedIds] = useState<number[]>(profiles.map(p => p.id));
    const [format, setFormat] = useState<'a4_10' | 'a4_18' | 'thermal'>('a4_10');
    const [showCutLines, setShowCutLines] = useState<boolean>(true);
    const [qrUrls, setQrUrls] = useState<Record<string, string>>({});

    // Filter profiles based on selected IDs
    const filteredProfiles = profiles.filter((p) => {
        if (!selectedIds.includes(p.id)) return false;
        return true;
    });

    // Generate high-contrast, pure-black QR Data URLs for laser/inkjet/thermal printing
    useEffect(() => {
        const generateAllQr = async () => {
            const urls: Record<string, string> = {};
            for (const profile of profiles) {
                const scanUrl = profile.qr_url || `${window.location.origin}/quality/medical-equipment/scan/${profile.qr_token}`;
                if (!urls[profile.qr_token]) {
                    try {
                        urls[profile.qr_token] = await QRCode.toDataURL(scanUrl, {
                            width: 320,
                            margin: 1,
                            color: { dark: '#000000', light: '#ffffff' },
                            errorCorrectionLevel: 'M',
                        });
                    } catch (e) {
                        console.error(e);
                    }
                }
            }
            setQrUrls(urls);
        };

        generateAllQr();
    }, [profiles]);

    const handleSelectAll = () => {
        if (selectedIds.length === profiles.length) {
            setSelectedIds([]);
        } else {
            setSelectedIds(profiles.map(p => p.id));
        }
    };

    const toggleSelect = (id: number) => {
        setSelectedIds(prev => 
            prev.includes(id) ? prev.filter(i => i !== id) : [...prev, id]
        );
    };

    const handleFilterSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/quality/medical-equipment/print-qr', {
            q,
            device_category: category,
            risk_level: risk,
        }, {
            preserveState: true,
            replace: true,
        });
    };

    const handlePrint = () => {
        window.print();
    };

    // Calculate sheet count
    const estimatedSheets = format === 'a4_10' 
        ? Math.ceil(filteredProfiles.length / 10)
        : format === 'a4_18'
        ? Math.ceil(filteredProfiles.length / 18)
        : filteredProfiles.length;

    return (
        <AppLayout>
            <Head title="พิมพ์ป้าย QR Code เครื่องมือแพทย์" />
            
            {/* Screen View SubNav */}
            <div className="print:hidden">
                <MedicalEquipmentSubNav currentTab="print-qr" />
            </div>

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Print Control Toolbar (Hidden in Print Mode) */}
                <div className="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs space-y-4 print:hidden">
                    <div className="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div>
                            <h2 className="text-lg font-bold text-gray-900 tracking-tight flex items-center gap-2">
                                <QrCode className="w-5 h-5 text-cyan-600" />
                                สร้างและพิมพ์ป้าย QR Code เครื่องมือแพทย์
                            </h2>
                            <p className="text-xs text-gray-500">
                                รูปแบบ PDF สวยงาม เรียบร้อย ไม่มีเมนูส่วนเกิน พร้อมเส้นประสำหรับตัดง่ายพอดีหน้า A4
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            {/* Layout Selection */}
                            <div className="flex rounded-lg border border-gray-300 p-0.5 bg-gray-50 text-xs">
                                <button
                                    type="button"
                                    onClick={() => setFormat('a4_10')}
                                    className={`px-3 py-1.5 rounded-md font-semibold transition-colors flex items-center gap-1.5 ${
                                        format === 'a4_10' 
                                            ? 'bg-cyan-700 text-white shadow-xs' 
                                            : 'text-gray-600 hover:text-gray-900'
                                    }`}
                                    title="แนะนำ: ขนาด 97x54 มม. กว้างกำลังดี ชื่อเครื่องและข้อมูลไม่ล้นกรอบ สแกนง่าย"
                                >
                                    <Grid className="w-3.5 h-3.5" />
                                    A4 มาตรฐาน (10 ดวง/แผ่น: 2x5) ⭐
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setFormat('a4_18')}
                                    className={`px-3 py-1.5 rounded-md font-semibold transition-colors flex items-center gap-1.5 ${
                                        format === 'a4_18' 
                                            ? 'bg-cyan-700 text-white shadow-xs' 
                                            : 'text-gray-600 hover:text-gray-900'
                                    }`}
                                    title="ขนาด 65x45 มม. กะทัดรัด ประหยัดกระดาษ"
                                >
                                    A4 กะทัดรัด (18 ดวง/แผ่น: 3x6)
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setFormat('thermal')}
                                    className={`px-3 py-1.5 rounded-md font-semibold transition-colors flex items-center gap-1.5 ${
                                        format === 'thermal' 
                                            ? 'bg-cyan-700 text-white shadow-xs' 
                                            : 'text-gray-600 hover:text-gray-900'
                                    }`}
                                    title="ป้ายขนาด 80x50 มม. ดวงเดี่ยว สำหรับเครื่องพิมพ์สติกเกอร์ความร้อน"
                                >
                                    Thermal ม้วน (80x50 มม.)
                                </button>
                            </div>

                            {/* Cut Lines Toggle */}
                            <label className="flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 cursor-pointer text-xs text-gray-700 select-none">
                                <input
                                    type="checkbox"
                                    checked={showCutLines}
                                    onChange={(e) => setShowCutLines(e.target.checked)}
                                    className="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                />
                                <Scissors className="w-3.5 h-3.5 text-gray-500" />
                                <span>เส้นประแนวตัด</span>
                            </label>

                            {/* Print Button */}
                            <Button 
                                onClick={handlePrint}
                                disabled={selectedIds.length === 0}
                                className="bg-cyan-700 hover:bg-cyan-800 text-white font-semibold text-xs shadow-md"
                            >
                                <Printer className="w-4 h-4 mr-1.5" />
                                สั่งพิมพ์ / บันทึก PDF ({selectedIds.length} ดวง ~ {estimatedSheets} {format === 'thermal' ? 'ดวง' : 'แผ่น A4'})
                            </Button>
                        </div>
                    </div>

                    {/* Filter bar */}
                    <form onSubmit={handleFilterSubmit} className="grid grid-cols-1 sm:grid-cols-4 gap-3 pt-2 border-t border-gray-100">
                        <div className="sm:col-span-2 relative">
                            <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <Input
                                type="text"
                                placeholder="ค้นหาชื่อเครื่อง, เลขครุภัณฑ์, แผนก..."
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                className="pl-9 text-xs"
                            />
                        </div>

                        <select
                            value={category}
                            onChange={(e) => setCategory(e.target.value)}
                            className="text-xs rounded-lg border-gray-300 bg-white"
                        >
                            <option value="">หมวดหมู่ (ทั้งหมด)</option>
                            {categories.map((c) => (
                                <option key={c} value={c}>{c}</option>
                            ))}
                        </select>

                        <div className="flex gap-2">
                            <select
                                value={risk}
                                onChange={(e) => setRisk(e.target.value)}
                                className="flex-1 text-xs rounded-lg border-gray-300 bg-white"
                            >
                                <option value="">ความเสี่ยง (ทั้งหมด)</option>
                                <option value="A">Risk A (สูง/วิกฤติ)</option>
                                <option value="B">Risk B (ปานกลาง)</option>
                                <option value="C">Risk C (ทั่วไป)</option>
                            </select>
                            <Button type="submit" variant="secondary" className="text-xs shrink-0">
                                กรอง
                            </Button>
                        </div>
                    </form>

                    {/* Quick selection & Layout info row */}
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-gray-500 pt-1">
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                onClick={handleSelectAll}
                                className="inline-flex items-center gap-1.5 font-medium text-cyan-700 hover:underline"
                            >
                                {selectedIds.length === profiles.length ? (
                                    <><CheckSquare className="w-4 h-4" /> ยกเลิกการเลือกทั้งหมด</>
                                ) : (
                                    <><Square className="w-4 h-4" /> เลือกทั้งหมด ({profiles.length} รายการ)</>
                                )}
                            </button>
                            <span className="text-gray-400">|</span>
                            <span>เลือกแล้ว <strong>{selectedIds.length}</strong> จาก {profiles.length} รายการ</span>
                        </div>

                        <div className="text-2xs text-gray-500 flex items-center gap-1">
                            <HelpCircle className="w-3.5 h-3.5 text-gray-400" />
                            {format === 'a4_10' && (
                                <span>แผ่น A4 (10 ดวง: 2 คอลัมน์ x 5 แถว) ขนาดป้าย ~97x54 มม. กว้าง สแกนง่าย ข้อมูลคมชัดสวยงาม</span>
                            )}
                            {format === 'a4_18' && (
                                <span>แผ่น A4 (18 ดวง: 3 คอลัมน์ x 6 แถว) ขนาดป้าย ~65x45 มม. กะทัดรัด ประหยัดกระดาษ</span>
                            )}
                            {format === 'thermal' && (
                                <span>ป้าย Thermal ดวงเดี่ยว ขนาด 80x50 มม. เหมาะกับเครื่องพิมพ์สติกเกอร์ความร้อน</span>
                            )}
                        </div>
                    </div>
                </div>

                {/* Printable Labels Canvas */}
                <div className="print-canvas bg-white p-6 rounded-2xl border border-gray-200 shadow-xs print:p-0 print:border-none print:shadow-none print:bg-transparent">
                    {filteredProfiles.length === 0 ? (
                        <div className="p-12 text-center text-gray-400 text-sm print:hidden">
                            กรุณาเลือกรายการเครื่องมือแพทย์เพื่อพิมพ์ป้าย
                        </div>
                    ) : (
                        <div className={
                            format === 'a4_10'
                                ? 'grid grid-cols-1 md:grid-cols-2 gap-4 print:grid print:grid-cols-2 print:gap-0 print:w-[196mm] print:mx-auto'
                                : format === 'a4_18'
                                ? 'grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 print:grid print:grid-cols-3 print:gap-0 print:w-[196mm] print:mx-auto'
                                : 'flex flex-col gap-6 items-center print:gap-0 print:block'
                        }>
                            {filteredProfiles.map((profile) => {
                                const qr = qrUrls[profile.qr_token];
                                const isSelected = selectedIds.includes(profile.id);

                                // Colors based on risk level
                                const riskColor = 
                                    profile.risk_level === 'A' ? {
                                        topBorder: 'border-t-[3.5px] border-t-rose-600',
                                        badge: 'bg-rose-600 text-white',
                                        badgeText: 'Risk A',
                                    } : profile.risk_level === 'B' ? {
                                        topBorder: 'border-t-[3.5px] border-t-amber-500',
                                        badge: 'bg-amber-500 text-white',
                                        badgeText: 'Risk B',
                                    } : {
                                        topBorder: 'border-t-[3.5px] border-t-cyan-700',
                                        badge: 'bg-cyan-700 text-white',
                                        badgeText: 'Risk C',
                                    };

                                if (format === 'a4_10') {
                                    // 2 columns x 5 rows layout (10 stickers per A4 page, ~98mm x 54mm)
                                    return (
                                        <div
                                            key={profile.id}
                                            className={`sticker-item relative bg-white flex flex-col justify-between transition-shadow box-border overflow-hidden ${
                                                riskColor.topBorder
                                            } ${
                                                showCutLines 
                                                    ? 'border border-dashed border-gray-300 hover:border-cyan-500 print:border-dashed print:border-gray-400' 
                                                    : 'border border-solid border-gray-200 print:border-gray-300'
                                            } rounded-xl print:rounded-none p-3 print:p-2.5 print:w-[98mm] print:h-[54mm] print:max-h-[54mm] shadow-2xs print:shadow-none`}
                                        >
                                            {/* Screen-only toggle checkbox */}
                                            <div className="absolute top-2 right-2 print:hidden z-10">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleSelect(profile.id)}
                                                    className={`p-1 rounded-md transition-colors ${
                                                        isSelected ? 'bg-cyan-100 text-cyan-800' : 'bg-gray-100 text-gray-400'
                                                    }`}
                                                    title={isSelected ? 'คลิกเพื่อไม่พิมพ์ดวงนี้' : 'คลิกเพื่อเลือกพิมพ์ดวงนี้'}
                                                >
                                                    <Check className="w-3.5 h-3.5" />
                                                </button>
                                            </div>

                                            {/* Label Header */}
                                            <div className="border-b border-gray-100 print:border-gray-200 pb-1 flex items-center justify-between text-2xs">
                                                <div className="flex items-center gap-1.5 truncate pr-6 print:pr-0">
                                                    <div className="w-4 h-4 rounded-full bg-cyan-100 text-cyan-800 flex items-center justify-center shrink-0">
                                                        <Activity className="w-2.5 h-2.5" />
                                                    </div>
                                                    <div className="leading-tight truncate">
                                                        <span className="font-extrabold text-gray-900 text-[11px] tracking-tight uppercase block">
                                                            {hospitalName}
                                                        </span>
                                                        <span className="text-[8.5px] text-gray-600 block">
                                                            งานเครื่องมือแพทย์ · ศูนย์พัฒนาคุณภาพ
                                                        </span>
                                                    </div>
                                                </div>
                                                <span className={`px-2 py-0.5 rounded text-[10px] font-black shrink-0 uppercase tracking-wider ${riskColor.badge}`}>
                                                    {riskColor.badgeText}
                                                </span>
                                            </div>

                                            {/* Label Body: QR + Machine Details */}
                                            <div className="flex items-center gap-2.5 py-1 flex-1 min-h-0">
                                                {/* QR Code Container */}
                                                <div className="flex flex-col items-center shrink-0">
                                                    <div className="w-[30mm] h-[30mm] p-0.5 bg-white border border-gray-300 print:border-gray-800 rounded flex items-center justify-center shadow-2xs print:shadow-none">
                                                        {qr ? (
                                                            <img src={qr} alt="QR" className="w-full h-full object-contain" />
                                                        ) : (
                                                            <div className="w-full h-full bg-gray-100 animate-pulse" />
                                                        )}
                                                    </div>
                                                    <span className="text-[8.5px] text-gray-500 font-semibold tracking-tight mt-0.5">
                                                        สแกนตรวจเช็ค
                                                    </span>
                                                </div>

                                                {/* Machine Details */}
                                                <div className="flex-1 min-w-0 flex flex-col justify-center space-y-0.5 text-2xs overflow-hidden">
                                                    <div className="font-extrabold text-gray-950 text-[12.5px] leading-snug line-clamp-2 break-words" title={profile.asset?.name}>
                                                        {profile.asset?.name}
                                                    </div>

                                                    <div className="text-gray-700 leading-tight truncate text-[10px] pt-0.5">
                                                        เลขครุภัณฑ์: <strong className="font-mono text-black font-extrabold bg-gray-100 px-1 py-0.2 rounded border border-gray-200">{profile.asset?.stock_number || '-'}</strong>
                                                    </div>

                                                    {profile.asset?.serial_number && (
                                                        <div className="text-gray-600 leading-tight truncate text-[9.5px] font-mono">
                                                            S/N: {profile.asset.serial_number}
                                                        </div>
                                                    )}

                                                    <div className="text-gray-800 leading-tight truncate text-[10px]">
                                                        แผนก: <strong className="text-gray-950 font-bold">{profile.asset?.issue_location || profile.asset?.location || '-'}</strong>
                                                    </div>

                                                    {/* Maintenance badges */}
                                                    <div className="flex flex-wrap items-center gap-1 pt-0.5">
                                                        <span className="bg-cyan-50 text-cyan-900 border border-cyan-200 px-1.5 py-0.2 rounded text-[9.5px] font-bold">
                                                            รอบ PM: ทุก {profile.pm_cycle_months} เดือน
                                                        </span>
                                                        {profile.maintenance_parts && profile.maintenance_parts.length > 0 ? (
                                                            profile.maintenance_parts.slice(0, 2).map((part) => (
                                                                <span key={part.id} className="bg-amber-50 text-amber-900 border border-amber-200 px-1 py-0.2 rounded text-[8.5px] font-semibold truncate max-w-[80px]">
                                                                    {part.name}: {part.cycle_months} ด.
                                                                </span>
                                                            ))
                                                        ) : profile.battery_replace_cycle_months ? (
                                                            <span className="bg-amber-50 text-amber-900 border border-amber-200 px-1 py-0.2 rounded text-[8.5px] font-semibold">
                                                                ถ่าน: {profile.battery_replace_cycle_months} ด.
                                                            </span>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Label Footer */}
                                            <div className="border-t border-gray-100 print:border-gray-200 pt-0.5 flex items-center justify-between text-[9px] text-gray-400 font-medium">
                                                <span>ระบบบริหารเครื่องมือแพทย์ FSHH-Q</span>
                                                <span className="font-mono font-bold text-gray-500">ID: {profile.qr_token}</span>
                                            </div>
                                        </div>
                                    );
                                }

                                if (format === 'a4_18') {
                                    // 3 columns x 6 rows layout (18 stickers per A4 page, ~65mm x 45mm)
                                    return (
                                        <div
                                            key={profile.id}
                                            className={`sticker-item relative bg-white flex flex-col justify-between transition-shadow box-border overflow-hidden ${
                                                riskColor.topBorder
                                            } ${
                                                showCutLines 
                                                    ? 'border border-dashed border-gray-300 hover:border-cyan-500 print:border-dashed print:border-gray-400' 
                                                    : 'border border-solid border-gray-200 print:border-gray-300'
                                            } rounded-lg print:rounded-none p-2 print:p-1.5 print:w-[65.3mm] print:h-[45mm] print:max-h-[45mm] shadow-2xs print:shadow-none`}
                                        >
                                            {/* Screen-only toggle checkbox */}
                                            <div className="absolute top-1.5 right-1.5 print:hidden z-10">
                                                <button
                                                    type="button"
                                                    onClick={() => toggleSelect(profile.id)}
                                                    className={`p-0.5 rounded transition-colors ${
                                                        isSelected ? 'bg-cyan-100 text-cyan-800' : 'bg-gray-100 text-gray-400'
                                                    }`}
                                                    title={isSelected ? 'คลิกเพื่อไม่พิมพ์ดวงนี้' : 'คลิกเพื่อเลือกพิมพ์ดวงนี้'}
                                                >
                                                    <Check className="w-3 h-3" />
                                                </button>
                                            </div>

                                            {/* Label Header */}
                                            <div className="border-b border-gray-100 print:border-gray-200 pb-0.5 flex items-center justify-between text-3xs">
                                                <div className="flex items-center gap-1 truncate pr-5 print:pr-0">
                                                    <Activity className="w-2.5 h-2.5 text-cyan-800 shrink-0" />
                                                    <span className="truncate max-w-[38mm] print:max-w-[42mm] font-extrabold text-gray-900 text-[9.5px]">
                                                        {hospitalName}
                                                    </span>
                                                </div>
                                                <span className={`px-1 py-0.2 rounded text-[8.5px] font-black shrink-0 ${riskColor.badge}`}>
                                                    {riskColor.badgeText}
                                                </span>
                                            </div>

                                            {/* Label Body: QR + Machine Details */}
                                            <div className="flex items-center gap-1.5 py-0.5 flex-1 min-h-0">
                                                {/* QR Code */}
                                                <div className="w-[23mm] h-[23mm] shrink-0 p-0.5 bg-white border border-gray-300 print:border-gray-800 rounded flex items-center justify-center">
                                                    {qr ? (
                                                        <img src={qr} alt="QR" className="w-full h-full object-contain" />
                                                    ) : (
                                                        <div className="w-full h-full bg-gray-100 animate-pulse" />
                                                    )}
                                                </div>

                                                {/* Machine Details */}
                                                <div className="flex-1 min-w-0 space-y-0.5 text-3xs overflow-hidden">
                                                    <div className="font-extrabold text-gray-950 text-[10.5px] leading-tight line-clamp-2 break-words" title={profile.asset?.name}>
                                                        {profile.asset?.name}
                                                    </div>
                                                    <div className="text-gray-900 leading-tight truncate font-mono font-bold text-[9px]">
                                                        {profile.asset?.stock_number || '-'}
                                                    </div>
                                                    <div className="text-gray-700 leading-tight truncate text-[8.5px]">
                                                        {profile.asset?.issue_location || profile.asset?.location || '-'}
                                                    </div>
                                                    <div className="text-cyan-900 font-bold leading-tight text-[8.5px]">
                                                        PM: ทุก {profile.pm_cycle_months} ด.
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Label Footer */}
                                            <div className="border-t border-gray-100 print:border-gray-200 pt-0.5 flex items-center justify-between text-[8px] text-gray-400">
                                                <span>สแกนเพื่อตรวจเช็ค</span>
                                                <span className="font-mono font-bold text-gray-500">{profile.qr_token}</span>
                                            </div>
                                        </div>
                                    );
                                }

                                // Thermal roll format (80mm x 50mm single labels)
                                return (
                                    <div
                                        key={profile.id}
                                        className={`sticker-item w-[320px] h-[190px] ${riskColor.topBorder} border-2 border-dashed border-gray-300 print:border print:border-gray-900 rounded-xl p-3 bg-white flex flex-col justify-between print:break-after-page shadow-2xs print:shadow-none print:w-[80mm] print:h-[50mm] print:p-2.5 print:rounded-none`}
                                    >
                                        {/* Label Header */}
                                        <div className="border-b border-gray-200 pb-1 flex items-center justify-between">
                                            <div className="flex items-center gap-1.5">
                                                <Activity className="w-3.5 h-3.5 text-cyan-800" />
                                                <span className="text-xs font-extrabold text-gray-900 uppercase">
                                                    {hospitalName}
                                                </span>
                                            </div>
                                            <span className={`px-2 py-0.5 rounded text-[10px] font-black ${riskColor.badge}`}>
                                                {riskColor.badgeText}
                                            </span>
                                        </div>

                                        {/* Label Body: QR + Machine Details */}
                                        <div className="flex items-center gap-2.5 py-1 flex-1 min-h-0">
                                            {/* QR Code */}
                                            <div className="w-[26mm] h-[26mm] shrink-0 p-0.5 bg-white border border-gray-300 rounded flex items-center justify-center">
                                                {qr ? (
                                                    <img src={qr} alt="QR" className="w-full h-full object-contain" />
                                                ) : (
                                                    <div className="w-full h-full bg-gray-100 animate-pulse" />
                                                )}
                                            </div>

                                            {/* Machine Details */}
                                            <div className="flex-1 min-w-0 space-y-0.5 text-3xs overflow-hidden">
                                                <div className="font-extrabold text-gray-950 line-clamp-2 text-xs leading-tight break-words">
                                                    {profile.asset?.name}
                                                </div>
                                                <div className="text-gray-700 truncate text-[10px]">
                                                    เลขครุภัณฑ์: <strong className="font-mono text-black font-extrabold bg-gray-100 px-1 py-0.2 rounded border border-gray-200">{profile.asset?.stock_number || '-'}</strong>
                                                </div>
                                                {profile.asset?.serial_number && (
                                                    <div className="text-gray-600 truncate text-[9.5px]">
                                                        S/N: {profile.asset.serial_number}
                                                    </div>
                                                )}
                                                <div className="text-gray-700 truncate text-[10px]">
                                                    แผนก: <strong className="text-black">{profile.asset?.issue_location || profile.asset?.location || '-'}</strong>
                                                </div>
                                                <div className="text-cyan-800 font-bold text-[10px] pt-0.5">
                                                    รอบ PM: ทุก {profile.pm_cycle_months} เดือน
                                                </div>
                                            </div>
                                        </div>

                                        {/* Label Footer */}
                                        <div className="border-t border-gray-100 pt-1 flex items-center justify-between text-[9px] text-gray-400">
                                            <span>สแกนเพื่อตรวจเช็ค/บำรุงรักษา</span>
                                            <span className="font-mono font-bold text-gray-500">{profile.qr_token}</span>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </div>
            </div>

            {/* Embedded Print CSS */}
            <style>{`
                @media print {
                    /* Strict reset for PDF / Print */
                    html, body {
                        background: white !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        width: 100% !important;
                        height: auto !important;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }

                    /* Hide ALL headers, sidebars, navbars, floating action buttons (S-Chat), toasts, banners */
                    header,
                    nav,
                    aside,
                    footer,
                    [role="navigation"],
                    [data-sidebar="sidebar"],
                    [data-sidebar="wrapper"],
                    .print\\:hidden,
                    #fshh-chat-fab,
                    a[aria-label="เปิด S-Chat"],
                    a[title="เปิด S-Chat"],
                    div:has(> a[aria-label="เปิด S-Chat"]),
                    [class*="UrgentNotification"],
                    [class*="HosxpConnectionBanner"] {
                        display: none !important;
                        visibility: hidden !important;
                        height: 0 !important;
                        width: 0 !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        overflow: hidden !important;
                    }

                    /* Remove container padding and borders */
                    main,
                    div[class*="AppShell"],
                    div[class*="AppContent"],
                    .max-w-7xl,
                    .print-canvas {
                        margin: 0 !important;
                        padding: 0 !important;
                        max-width: 100% !important;
                        border: none !important;
                        box-shadow: none !important;
                        background: transparent !important;
                    }

                    @page {
                        size: ${format === 'thermal' ? '80mm 50mm' : 'A4 portrait'};
                        margin: ${format === 'thermal' ? '0' : '8mm 6mm'};
                    }

                    .sticker-item {
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                    }
                }
            `}</style>
        </AppLayout>
    );
}
