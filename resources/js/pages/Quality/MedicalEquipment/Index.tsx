import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import { QualityMedicalProfile, formatThaiDate } from './types';
import { 
    Search, 
    Filter, 
    QrCode, 
    RefreshCw, 
    AlertTriangle, 
    CheckCircle2, 
    Clock, 
    Stethoscope, 
    BatteryCharging, 
    Disc, 
    Compass, 
    Wrench,
    ChevronRight, 
    MapPin, 
    Printer,
    CheckSquare,
    Square
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import QRCode from 'qrcode';

interface Props {
    profiles: {
        data: QualityMedicalProfile[];
        current_page: number;
        last_page: number;
        total: number;
        from: number;
        to: number;
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: {
        q?: string;
        risk_level?: string;
        device_category?: string;
        status?: string;
    };
    categories: string[];
    metricsSummary: {
        total: number;
        normal: number;
        due_soon: number;
        overdue: number;
    };
    actionAlerts: {
        parts_due?: number;
        parts_overdue?: number;
        battery_due: number;
        gasket_due: number;
        cal_due: number;
    };
}

export default function Index({ profiles, filters, categories, metricsSummary, actionAlerts }: Props) {
    const [search, setSearch] = useState(filters.q || '');
    const [riskLevel, setRiskLevel] = useState(filters.risk_level || '');
    const [category, setCategory] = useState(filters.device_category || '');
    const [status, setStatus] = useState(filters.status || '');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [previewQr, setPreviewQr] = useState<{ name: string; url: string; qrSrc: string } | null>(null);
    const [isSyncing, setIsSyncing] = useState(false);

    const handleFilterChange = (newFilters: { q?: string; risk_level?: string; device_category?: string; status?: string }) => {
        router.get('/quality/medical-equipment/registry', {
            q: newFilters.q !== undefined ? newFilters.q : search,
            risk_level: newFilters.risk_level !== undefined ? newFilters.risk_level : riskLevel,
            device_category: newFilters.device_category !== undefined ? newFilters.device_category : category,
            status: newFilters.status !== undefined ? newFilters.status : status,
        }, {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        handleFilterChange({ q: search });
    };

    const handleSelectAll = () => {
        if (selectedIds.length === profiles.data.length) {
            setSelectedIds([]);
        } else {
            setSelectedIds(profiles.data.map(p => p.id));
        }
    };

    const toggleSelect = (id: number) => {
        setSelectedIds(prev => 
            prev.includes(id) ? prev.filter(i => i !== id) : [...prev, id]
        );
    };

    const handleShowQr = async (profile: QualityMedicalProfile) => {
        const qrUrl = profile.qr_url || `${window.location.origin}/quality/medical-equipment/scan/${profile.qr_token}`;
        try {
            const dataUrl = await QRCode.toDataURL(qrUrl, {
                width: 280,
                margin: 1.5,
                color: { dark: '#0e7490', light: '#ffffff' },
            });
            setPreviewQr({
                name: profile.asset?.name || 'เครื่องมือแพทย์',
                url: qrUrl,
                qrSrc: dataUrl,
            });
        } catch (e) {
            console.error(e);
        }
    };

    const handleSyncEnv = () => {
        if (confirm('ต้องการซิงค์ข้อมูลเครื่องมือแพทย์จากทะเบียนครุภัณฑ์ ENV สายแพทย์ (line_id = 5) ใช่หรือไม่?')) {
            setIsSyncing(true);
            router.post('/quality/medical-equipment/sync-env', {}, {
                onFinish: () => setIsSyncing(false),
            });
        }
    };

    return (
        <AppLayout>
            <Head title="ทะเบียนเครื่องมือทางการแพทย์ - ศูนย์พัฒนาคุณภาพ" />
            <MedicalEquipmentSubNav currentTab="registry" summary={metricsSummary} />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Header & Batch Operations Bar */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h2 className="text-xl font-bold text-gray-900 tracking-tight flex items-center gap-2">
                            <Stethoscope className="w-5 h-5 text-cyan-600" />
                            ทะเบียนเครื่องมือทางการแพทย์ (บัญชีคุมสิ่งอุปกรณ์ ENV)
                        </h2>
                        <p className="text-xs text-gray-500 mt-0.5">
                            แสดงรายการครุภัณฑ์สายแพทย์ทั้งหมด พร้อมวงรอบการบำรุงรักษาและป้าย QR Code
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {selectedIds.length > 0 ? (
                            <Link href={`/quality/medical-equipment/print-qr?ids=${selectedIds.join(',')}`}>
                                <Button className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs shadow-xs">
                                    <Printer className="w-4 h-4 mr-1.5" />
                                    พิมพ์ QR ({selectedIds.length} รายการ)
                                </Button>
                            </Link>
                        ) : (
                            <Link href="/quality/medical-equipment/print-qr">
                                <Button variant="outline" className="text-xs">
                                    <QrCode className="w-4 h-4 mr-1.5" />
                                    พิมพ์ป้าย QR Code
                                </Button>
                            </Link>
                        )}

                        <Button 
                            variant="secondary" 
                            onClick={handleSyncEnv} 
                            disabled={isSyncing}
                            className="text-xs bg-gray-100 hover:bg-gray-200 text-gray-700"
                        >
                            <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isSyncing ? 'animate-spin' : ''}`} />
                            ซิงค์กับ ENV
                        </Button>
                    </div>
                </div>

                {/* Filters Box */}
                <div className="bg-white p-4 rounded-2xl border border-gray-200 shadow-xs space-y-3">
                    <form onSubmit={handleSearchSubmit} className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                        {/* Search Input */}
                        <div className="lg:col-span-2 relative">
                            <Search className="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <Input
                                type="text"
                                placeholder="ค้นหาชื่อเครื่อง, เลขครุภัณฑ์, S/N, ยี่ห้อ, แผนก..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="pl-9 text-xs"
                            />
                        </div>

                        {/* Risk Level Filter */}
                        <div>
                            <select
                                value={riskLevel}
                                onChange={(e) => {
                                    setRiskLevel(e.target.value);
                                    handleFilterChange({ risk_level: e.target.value });
                                }}
                                className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500 bg-white py-2 px-2.5"
                            >
                                <option value="">ระดับความเสี่ยง (ทั้งหมด)</option>
                                <option value="A">Risk A - สูง (ช่วยชีวิต/วิกฤต)</option>
                                <option value="B">Risk B - กลาง (ติดตาม/วินิจฉัย)</option>
                                <option value="C">Risk C - ต่ำ (ทั่วไป)</option>
                                <option value="N">Risk N - ไม่ระบุ</option>
                            </select>
                        </div>

                        {/* Category Filter */}
                        <div>
                            <select
                                value={category}
                                onChange={(e) => {
                                    setCategory(e.target.value);
                                    handleFilterChange({ device_category: e.target.value });
                                }}
                                className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500 bg-white py-2 px-2.5"
                            >
                                <option value="">หมวดหมู่เครื่องมือ (ทั้งหมด)</option>
                                {categories.map((cat) => (
                                    <option key={cat} value={cat}>{cat}</option>
                                ))}
                            </select>
                        </div>

                        {/* Status Filter */}
                        <div>
                            <select
                                value={status}
                                onChange={(e) => {
                                    setStatus(e.target.value);
                                    handleFilterChange({ status: e.target.value });
                                }}
                                className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500 bg-white py-2 px-2.5 font-medium"
                            >
                                <option value="">สถานะวงรอบ (ทั้งหมด)</option>
                                <option value="overdue">🔴 เกินกำหนดบำรุงรักษา</option>
                                <option value="due_soon">🟡 ถึงกำหนดใน 30 วัน</option>
                                <option value="parts_due">🔧 ถึงกำหนดเปลี่ยนชิ้นส่วน</option>
                                <option value="parts_overdue">⚠️ ชิ้นส่วนเกินกำหนดเปลี่ยน</option>
                                <option value="normal">🟢 สถานะปกติ</option>
                            </select>
                        </div>
                    </form>

                    {/* Quick filter pills */}
                    <div className="flex flex-wrap items-center gap-2 pt-1 border-t border-gray-100 text-xs">
                        <span className="text-gray-400 text-2xs uppercase tracking-wider font-semibold">มุมมองด่วน:</span>
                        <button
                            type="button"
                            onClick={() => {
                                setStatus('');
                                setRiskLevel('');
                                setCategory('');
                                setSearch('');
                                handleFilterChange({ status: '', risk_level: '', device_category: '', q: '' });
                            }}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium transition-colors ${
                                !status && !riskLevel ? 'bg-cyan-700 text-white font-bold shadow-xs' : 'bg-white text-gray-700 border border-gray-200 hover:bg-gray-100'
                            }`}
                        >
                            ทั้งหมด ({metricsSummary.total})
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setStatus('overdue');
                                handleFilterChange({ status: 'overdue' });
                            }}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium transition-colors ${
                                status === 'overdue' ? 'bg-red-600 text-white' : 'bg-red-50 text-red-700 hover:bg-red-100'
                            }`}
                        >
                            เกินกำหนด ({metricsSummary.overdue})
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setStatus('due_soon');
                                handleFilterChange({ status: 'due_soon' });
                            }}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium transition-colors ${
                                status === 'due_soon' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'
                            }`}
                        >
                            ครบใน 30 วัน ({metricsSummary.due_soon})
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setStatus('parts_due');
                                handleFilterChange({ status: 'parts_due' });
                            }}
                            className={`px-2.5 py-1 rounded-md text-xs font-medium transition-colors ${
                                status === 'parts_due' ? 'bg-amber-600 text-white font-bold' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'
                            }`}
                        >
                            🔧 เตือนเปลี่ยนชิ้นส่วน ({actionAlerts.parts_due ?? ((actionAlerts.battery_due || 0) + (actionAlerts.gasket_due || 0))})
                        </button>
                    </div>
                </div>

                {/* Equipment Table */}
                <div className="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="bg-gray-50/80 text-gray-500 font-semibold border-b border-gray-200">
                                <tr>
                                    <th className="p-3.5 w-10 text-center">
                                        <button 
                                            type="button" 
                                            onClick={handleSelectAll} 
                                            className="text-gray-400 hover:text-gray-700"
                                        >
                                            {selectedIds.length === profiles.data.length && profiles.data.length > 0 ? (
                                                <CheckSquare className="w-4 h-4 text-cyan-600" />
                                            ) : (
                                                <Square className="w-4 h-4" />
                                            )}
                                        </button>
                                    </th>
                                    <th className="p-3.5">ชื่อเครื่องมือ & เลขครุภัณฑ์</th>
                                    <th className="p-3.5">แผนก/สถานที่</th>
                                    <th className="p-3.5 text-center">ระดับความเสี่ยง</th>
                                    <th className="p-3.5">สถานะวงรอบ PM</th>
                                    <th className="p-3.5">การปฏิบัติการเฉพาะ</th>
                                    <th className="p-3.5 text-right">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {profiles.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={7} className="p-12 text-center text-gray-500">
                                            <Stethoscope className="w-8 h-8 text-gray-300 mx-auto mb-2" />
                                            ไม่พบข้อมูลเครื่องมือแพทย์ตามเงื่อนไขที่ค้นหา
                                        </td>
                                    </tr>
                                ) : (
                                    profiles.data.map((profile) => {
                                        const isSelected = selectedIds.includes(profile.id);
                                        return (
                                            <tr 
                                                key={profile.id} 
                                                className={`hover:bg-cyan-50/30 transition-colors ${isSelected ? 'bg-cyan-50/40' : ''}`}
                                            >
                                                <td className="p-3.5 text-center">
                                                    <button 
                                                        type="button" 
                                                        onClick={() => toggleSelect(profile.id)}
                                                        className="text-gray-400 hover:text-gray-700"
                                                    >
                                                        {isSelected ? (
                                                            <CheckSquare className="w-4 h-4 text-cyan-600" />
                                                        ) : (
                                                            <Square className="w-4 h-4" />
                                                        )}
                                                    </button>
                                                </td>

                                                {/* Name & Identifiers */}
                                                <td className="p-3.5 space-y-1">
                                                    <Link 
                                                        href={`/quality/medical-equipment/${profile.id}`}
                                                        className="font-bold text-gray-900 hover:text-cyan-700 hover:underline line-clamp-1 text-sm"
                                                    >
                                                        {profile.asset?.name}
                                                    </Link>
                                                    <div className="flex flex-wrap items-center gap-x-2 text-2xs text-gray-500">
                                                        {profile.asset?.stock_number && (
                                                            <span className="font-mono bg-gray-100 px-1.5 py-0.5 rounded text-gray-700">
                                                                {profile.asset.stock_number}
                                                            </span>
                                                        )}
                                                        {profile.asset?.serial_number && (
                                                            <span>S/N: {profile.asset.serial_number}</span>
                                                        )}
                                                        {profile.asset?.brand && (
                                                            <span className="text-gray-600 font-medium">{profile.asset.brand}</span>
                                                        )}
                                                    </div>
                                                    {profile.device_category && (
                                                        <span className="inline-block px-1.5 py-0.5 text-3xs font-medium rounded bg-gray-100 text-gray-600">
                                                            {profile.device_category}
                                                        </span>
                                                    )}
                                                </td>

                                                {/* Department / Location */}
                                                <td className="p-3.5 text-gray-600 text-xs">
                                                    <div className="flex items-center gap-1 font-medium text-gray-800">
                                                        <MapPin className="w-3.5 h-3.5 text-gray-400 shrink-0" />
                                                        <span className="line-clamp-1">{profile.asset?.issue_location || profile.asset?.location || '-'}</span>
                                                    </div>
                                                </td>

                                                {/* Risk Level */}
                                                <td className="p-3.5 text-center">
                                                    <span className={`px-2 py-0.5 rounded-full text-2xs font-bold ${
                                                        profile.risk_level === 'A' ? 'bg-red-100 text-red-800' :
                                                        profile.risk_level === 'B' ? 'bg-amber-100 text-amber-800' :
                                                        profile.risk_level === 'C' ? 'bg-blue-100 text-blue-800' :
                                                        'bg-gray-100 text-gray-700'
                                                    }`}>
                                                        Risk {profile.risk_level}
                                                    </span>
                                                </td>

                                                {/* PM Status & Next Due */}
                                                <td className="p-3.5 space-y-1">
                                                    <div className="flex items-center gap-1.5">
                                                        {profile.pm_status === 'overdue' ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-semibold bg-red-100 text-red-800">
                                                                <AlertTriangle className="w-3 h-3" /> เกินกำหนด
                                                            </span>
                                                        ) : profile.pm_status === 'due_soon' ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-semibold bg-amber-100 text-amber-800">
                                                                <Clock className="w-3 h-3" /> ครบกำหนดเร็วๆ นี้
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-semibold bg-emerald-100 text-emerald-800">
                                                                <CheckCircle2 className="w-3 h-3" /> ปกติ
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="text-2xs text-gray-500">
                                                        ครบกำหนด: <strong className="text-gray-700">{formatThaiDate(profile.next_pm_date)}</strong>
                                                    </div>
                                                    <div className="text-3xs text-gray-400">
                                                        (รอบทุก {profile.pm_cycle_months} เดือน)
                                                    </div>
                                                </td>

                                                {/* Action Alerts: Maintenance Parts */}
                                                <td className="p-3.5 space-y-1 text-2xs">
                                                    {profile.maintenance_parts_with_status && profile.maintenance_parts_with_status.length > 0 ? (
                                                        <div className="space-y-1">
                                                            {profile.maintenance_parts_with_status.slice(0, 3).map((part) => (
                                                                <div key={part.id} className="flex items-center gap-1">
                                                                    <span className="text-gray-500 truncate max-w-[95px] font-medium">{part.name}:</span>
                                                                    {part.status === 'overdue' ? (
                                                                        <span className="text-red-700 font-bold">เกินกำหนด</span>
                                                                    ) : part.status === 'due_soon' ? (
                                                                        <span className="text-amber-700 font-semibold">เตือนเปลี่ยน</span>
                                                                    ) : (
                                                                        <span className="text-gray-600">{formatThaiDate(part.next_due_date)}</span>
                                                                    )}
                                                                </div>
                                                            ))}
                                                            {profile.maintenance_parts_with_status.length > 3 && (
                                                                <div className="text-3xs text-gray-400">+{profile.maintenance_parts_with_status.length - 3} รายการอื่น</div>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <span className="text-gray-400 italic">ไม่มีชิ้นส่วนกำหนด</span>
                                                    )}
                                                </td>

                                                {/* Action Buttons */}
                                                <td className="p-3.5 text-right whitespace-nowrap">
                                                    <div className="inline-flex items-center gap-1">
                                                        <button
                                                            onClick={() => handleShowQr(profile)}
                                                            className="p-1.5 text-gray-500 hover:text-cyan-700 hover:bg-cyan-50 rounded-lg transition-colors"
                                                            title="QR Code สำหรับสแกน"
                                                        >
                                                            <QrCode className="w-4 h-4" />
                                                        </button>
                                                        <Link href={`/quality/medical-equipment/${profile.id}`}>
                                                            <Button size="sm" variant="ghost" className="h-7 text-xs px-2 text-gray-700">
                                                                ดูข้อมูล
                                                            </Button>
                                                        </Link>
                                                        <Link href={`/quality/medical-equipment/${profile.id}/inspect`}>
                                                            <Button size="sm" className="h-7 text-xs px-2.5 bg-cyan-600 hover:bg-cyan-700 text-white shadow-2xs">
                                                                ตรวจเช็ค
                                                            </Button>
                                                        </Link>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    {profiles.total > profiles.data.length && (
                        <div className="p-4 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs text-gray-500">
                            <div>
                                แสดง {profiles.from} ถึง {profiles.to} จากทั้งหมด {profiles.total.toLocaleString()} เครื่อง
                            </div>
                            <div className="flex flex-wrap gap-1">
                                {profiles.links.map((link, idx) => (
                                    <Link
                                        key={idx}
                                        href={link.url || '#'}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        className={`px-3 py-1.5 rounded-md border text-xs font-medium transition-colors ${
                                            link.active
                                                ? 'bg-cyan-600 text-white border-cyan-600'
                                                : link.url
                                                ? 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
                                                : 'bg-gray-100 text-gray-400 border-gray-200 cursor-not-allowed'
                                        }`}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* QR Code Preview Modal */}
            {previewQr && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-sm w-full p-6 text-center space-y-4 shadow-2xl animate-in fade-in zoom-in-95">
                        <div className="mx-auto p-2 bg-white rounded-xl border border-gray-200 inline-block shadow-xs">
                            <img src={previewQr.qrSrc} alt="QR Code" className="w-48 h-48 mx-auto" />
                        </div>
                        <div>
                            <h4 className="font-bold text-gray-900 text-base">{previewQr.name}</h4>
                            <p className="text-xs text-gray-500 mt-1">สแกนด้วยโทรศัพท์เพื่อดูข้อมูลและเข้าเช็คลิสต์ตรวจเช็ค</p>
                        </div>
                        <div className="flex gap-2">
                            <a 
                                href={previewQr.qrSrc} 
                                download={`QR-${previewQr.name}.png`}
                                className="flex-1 inline-flex justify-center items-center py-2 px-3 bg-cyan-600 hover:bg-cyan-700 text-white rounded-lg text-xs font-semibold"
                            >
                                ดาวน์โหลด QR
                            </a>
                            <Button 
                                variant="outline" 
                                onClick={() => setPreviewQr(null)}
                                className="flex-1 text-xs"
                            >
                                ปิด
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
