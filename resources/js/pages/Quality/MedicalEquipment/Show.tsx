import React, { useEffect, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import { QualityMedicalProfile, EnvAsset, InspectionRecord, MaintenancePart, MasterPartPreset, formatThaiDate } from './types';
import { 
    Stethoscope, 
    QrCode, 
    Calendar, 
    Clock, 
    CheckCircle2, 
    AlertTriangle, 
    Compass, 
    Camera, 
    ArrowLeft, 
    Printer, 
    MapPin, 
    Tag, 
    DollarSign, 
    ShieldCheck, 
    FileText, 
    ExternalLink,
    Eye,
    Wrench,
    Plus,
    Trash2,
    X,
    Save
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import QRCode from 'qrcode';

interface Props {
    profile: QualityMedicalProfile;
    asset: EnvAsset;
    inspections: InspectionRecord[];
    masterParts?: MasterPartPreset[];
}

export default function Show({ profile, asset, inspections, masterParts = [] }: Props) {
    const [qrSrc, setQrSrc] = useState<string>('');
    const [selectedPhoto, setSelectedPhoto] = useState<string | null>(null);
    const [isPartsModalOpen, setIsPartsModalOpen] = useState(false);

    // Maintenance Parts Form
    const partsForm = useForm({
        parts: (profile.maintenance_parts_with_status || profile.maintenance_parts || []) as MaintenancePart[],
    });

    const [selectedPresetId, setSelectedPresetId] = useState('');
    const [customPartName, setCustomPartName] = useState('');
    const [customPartCycle, setCustomPartCycle] = useState('6');

    const handleAddPartFromForm = () => {
        let name = customPartName.trim();
        let cycle = parseInt(customPartCycle, 10) || 6;

        if (selectedPresetId) {
            const preset = masterParts.find(p => p.id === selectedPresetId);
            if (preset) {
                name = preset.name;
                cycle = preset.default_cycle_months;
            }
        }

        if (!name) return;

        const newPart: MaintenancePart = {
            id: `part_${Date.now()}`,
            name,
            cycle_months: cycle,
            last_replaced_date: new Date().toISOString().split('T')[0],
        };

        partsForm.setData('parts', [...partsForm.data.parts, newPart]);
        setSelectedPresetId('');
        setCustomPartName('');
        setCustomPartCycle('6');
    };

    const handleRemovePart = (id: string) => {
        partsForm.setData('parts', partsForm.data.parts.filter(p => p.id !== id));
    };

    const handleSaveParts = (e: React.FormEvent) => {
        e.preventDefault();
        partsForm.post(`/quality/medical-equipment/${profile.id}/parts`, {
            onSuccess: () => {
                setIsPartsModalOpen(false);
            },
        });
    };

    const scanUrl = profile.qr_url || `${window.location.origin}/quality/medical-equipment/scan/${profile.qr_token}`;

    useEffect(() => {
        QRCode.toDataURL(scanUrl, {
            width: 320,
            margin: 1.5,
            color: { dark: '#0e7490', light: '#ffffff' },
        }).then(setQrSrc).catch(console.error);
    }, [scanUrl]);

    return (
        <AppLayout>
            <Head title={`${asset.name} - ข้อมูลเครื่องมือแพทย์`} />
            <MedicalEquipmentSubNav currentTab="registry" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Navigation Back */}
                <div className="flex items-center justify-between">
                    <Link
                        href="/quality/medical-equipment/registry"
                        className="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-2xs transition-colors"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" />
                        กลับหน้ารายการทะเบียน
                    </Link>

                    <div className="flex items-center gap-2">
                        <Link href={`/quality/medical-equipment/print-qr?ids=${profile.id}`}>
                            <Button variant="outline" size="sm" className="text-xs">
                                <Printer className="w-3.5 h-3.5 mr-1.5" />
                                พิมพ์ป้าย QR เครื่องนี้
                            </Button>
                        </Link>
                        <Link href={`/quality/medical-equipment/${profile.id}/inspect`}>
                            <Button size="sm" className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs shadow-xs">
                                <CheckCircle2 className="w-3.5 h-3.5 mr-1.5" />
                                เข้าตรวจเช็คลิสต์รอบใหม่
                            </Button>
                        </Link>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Left Column: Machine Details & QR Code (1 col) */}
                    <div className="space-y-6">
                        {/* Equipment Basic Info */}
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <span className={`px-2.5 py-0.5 rounded-full text-xs font-bold ${
                                        profile.risk_level === 'A' ? 'bg-red-100 text-red-800' :
                                        profile.risk_level === 'B' ? 'bg-amber-100 text-amber-800' :
                                        profile.risk_level === 'C' ? 'bg-blue-100 text-blue-800' :
                                        'bg-gray-100 text-gray-700'
                                    }`}>
                                        ระดับความเสี่ยง: Risk {profile.risk_level}
                                    </span>
                                    <h3 className="text-lg font-bold text-gray-900 mt-2">
                                        {asset.name}
                                    </h3>
                                    {profile.device_category && (
                                        <p className="text-xs text-cyan-700 font-medium">
                                            หมวด: {profile.device_category}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="divide-y divide-gray-100 text-xs space-y-2.5 pt-2">
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">หมายเลขครุภัณฑ์:</span>
                                    <span className="font-mono font-semibold text-gray-900">{asset.stock_number || '-'}</span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">Serial Number:</span>
                                    <span className="font-mono text-gray-800">{asset.serial_number || '-'}</span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">ยี่ห้อ / รุ่น:</span>
                                    <span className="font-medium text-gray-900">{asset.brand || '-'} {asset.model || ''}</span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">สถานที่ประจำการ / แผนก:</span>
                                    <span className="font-medium text-gray-900 flex items-center gap-1">
                                        <MapPin className="w-3 h-3 text-cyan-600" />
                                        {asset.issue_location || asset.location || '-'}
                                    </span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">ราคาจัดซื้อ:</span>
                                    <span className="text-gray-900">{asset.price ? `${Number(asset.price).toLocaleString()} บาท` : '-'}</span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">วันที่จัดซื้อ / รับมอบ:</span>
                                    <span className="text-gray-900">{formatThaiDate(asset.purchase_date || asset.delivery_date)}</span>
                                </div>
                                <div className="flex justify-between py-1">
                                    <span className="text-gray-500">สถานะทะเบียน ENV:</span>
                                    <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-medium">
                                        {asset.registry_status || 'ปกติ'}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* QR Code Card */}
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs text-center space-y-3">
                            <h4 className="text-sm font-bold text-gray-900 flex items-center justify-center gap-2">
                                <QrCode className="w-4 h-4 text-cyan-600" />
                                ป้าย QR Code ประจำเครื่อง
                            </h4>
                            <p className="text-2xs text-gray-500">
                                สแกนด้วยกล้องมือถือเพื่อดูประวัติและเข้าทำแบบเช็คลิสต์ ณ จุดใช้งาน
                            </p>
                            {qrSrc ? (
                                <div className="p-3 bg-cyan-50/40 rounded-xl inline-block border border-cyan-100">
                                    <img src={qrSrc} alt="QR Code" className="w-44 h-44 mx-auto" />
                                </div>
                            ) : (
                                <div className="w-44 h-44 bg-gray-100 animate-pulse mx-auto rounded-xl" />
                            )}
                            <div className="text-2xs font-mono text-gray-400 break-all px-2">
                                Token: {profile.qr_token}
                            </div>
                            <div className="pt-1 flex gap-2">
                                <a 
                                    href={qrSrc} 
                                    download={`QR-${asset.stock_number || asset.name}.png`}
                                    className="flex-1 inline-flex items-center justify-center py-2 px-3 bg-cyan-600 hover:bg-cyan-700 text-white rounded-lg text-xs font-semibold"
                                >
                                    ดาวน์โหลด QR
                                </a>
                                <Link 
                                    href={`/quality/medical-equipment/scan/${profile.qr_token}`}
                                    className="flex-1 inline-flex items-center justify-center py-2 px-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-semibold"
                                >
                                    ลองเปิดหน้าสแกน
                                </Link>
                            </div>
                        </div>

                        {/* Maintenance Cycles & Alerts */}
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-3">
                            <h4 className="text-sm font-bold text-gray-900 flex items-center gap-2">
                                <Clock className="w-4 h-4 text-cyan-600" />
                                วงรอบการบำรุงรักษาและการแจ้งเตือน
                            </h4>

                            <div className="space-y-2.5 text-xs">
                                {/* PM Cycle */}
                                <div className="p-3 rounded-xl bg-gray-50 border border-gray-200 space-y-1">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-gray-900">Preventive Maintenance (PM)</span>
                                        <span className="text-2xs font-medium text-gray-500">ทุก {profile.pm_cycle_months} เดือน</span>
                                    </div>
                                    <div className="flex items-center justify-between text-2xs">
                                        <span className="text-gray-500">ตรวจล่าสุด: {formatThaiDate(profile.last_pm_date)}</span>
                                        <span className={`font-semibold ${
                                            profile.pm_status === 'overdue' ? 'text-red-600' :
                                            profile.pm_status === 'due_soon' ? 'text-amber-600' : 'text-emerald-600'
                                        }`}>
                                            ครบกำหนด: {formatThaiDate(profile.next_pm_date)}
                                        </span>
                                    </div>
                                </div>

                                {/* Dynamic Maintenance Parts Section */}
                                <div className="space-y-2 pt-1 border-t border-gray-100">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-1.5 text-xs font-bold text-gray-900">
                                            <Wrench className="w-3.5 h-3.5 text-cyan-700" />
                                            <span>ชิ้นส่วนและอุปกรณ์ที่ต้องเปลี่ยนตามวงรอบ</span>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() => setIsPartsModalOpen(true)}
                                            className="text-3xs h-6 px-2 bg-cyan-700 hover:bg-cyan-800 text-white rounded-lg shadow-2xs"
                                        >
                                            <Wrench className="w-2.5 h-2.5 mr-1" />
                                            จัดการชิ้นส่วน ({(profile.maintenance_parts_with_status || profile.maintenance_parts || []).length})
                                        </Button>
                                    </div>

                                    {(profile.maintenance_parts_with_status || profile.maintenance_parts || []).length === 0 ? (
                                        <div className="p-3 rounded-xl bg-gray-50 border border-dashed border-gray-300 text-center space-y-1.5">
                                            <p className="text-2xs text-gray-500">
                                                ยังไม่ได้ตั้งค่าชิ้นส่วนที่ต้องเปลี่ยนสำหรับเครื่องนี้ (เช่น ไส้กรอง, แบตเตอรี่, ปะเก็น, เซ็นเซอร์)
                                            </p>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setIsPartsModalOpen(true)}
                                                className="text-3xs h-6 text-cyan-800 border-cyan-300 hover:bg-cyan-50"
                                            >
                                                <Plus className="w-3 h-3 mr-1" /> เพิ่มชิ้นส่วนที่ต้องเปลี่ยน
                                            </Button>
                                        </div>
                                    ) : (
                                        <div className="space-y-2">
                                            {(profile.maintenance_parts_with_status || profile.maintenance_parts || []).map((part) => {
                                                const isOverdue = part.status === 'overdue';
                                                const isDueSoon = part.status === 'due_soon';

                                                return (
                                                    <div 
                                                        key={part.id} 
                                                        className={`p-3 rounded-xl border transition-colors space-y-1 ${
                                                            isOverdue ? 'bg-red-50/70 border-red-200' :
                                                            isDueSoon ? 'bg-amber-50/70 border-amber-200' :
                                                            'bg-slate-50/80 border-slate-200'
                                                        }`}
                                                    >
                                                        <div className="flex items-center justify-between">
                                                            <span className="font-bold text-gray-900 text-xs flex items-center gap-1.5">
                                                                <Tag className="w-3 h-3 text-cyan-700" />
                                                                {part.name}
                                                            </span>
                                                            <span className="text-3xs font-semibold px-1.5 py-0.2 rounded bg-white border border-gray-200 text-gray-700">
                                                                ทุก {part.cycle_months} เดือน
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center justify-between text-2xs pt-0.5">
                                                            <span className="text-gray-500 text-3xs">
                                                                เปลี่ยนล่าสุด: {formatThaiDate(part.last_replaced_date)}
                                                            </span>
                                                            <span className={`font-semibold ${
                                                                isOverdue ? 'text-red-700 font-bold' :
                                                                isDueSoon ? 'text-amber-800 font-bold' :
                                                                'text-gray-700'
                                                            }`}>
                                                                ครบกำหนด: {formatThaiDate(part.next_due_date)}
                                                                {isOverdue && <span className="ml-1 text-3xs bg-red-600 text-white px-1 rounded font-bold">เกินกำหนด</span>}
                                                                {isDueSoon && <span className="ml-1 text-3xs bg-amber-500 text-white px-1 rounded font-bold">ใกล้ถึงรอบ</span>}
                                                            </span>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {/* Calibration Cycle */}
                                <div className="p-3 rounded-xl bg-purple-50/60 border border-purple-200 space-y-1">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-purple-950 flex items-center gap-1.5">
                                            <Compass className="w-3.5 h-3.5 text-purple-600" />
                                            การสอบเทียบความเที่ยงตรง (Calibration)
                                        </span>
                                        <span className="text-2xs font-medium text-purple-700">ทุก {profile.calibration_cycle_months || 12} เดือน</span>
                                    </div>
                                    <div className="flex items-center justify-between text-2xs">
                                        <span className="text-purple-800">สอบเทียบล่าสุด: {formatThaiDate(profile.last_calibration_date)}</span>
                                        <span className="font-semibold text-purple-900">
                                            ครบกำหนด: {formatThaiDate(profile.next_calibration_date)}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Right Column: Inspection History Timeline & Photos (2 cols) */}
                    <div className="lg:col-span-2 space-y-4">
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs flex items-center justify-between">
                            <div>
                                <h3 className="text-base font-bold text-gray-900">
                                    ประวัติการตรวจสอบและบำรุงรักษา (Inspection & Maintenance Log)
                                </h3>
                                <p className="text-xs text-gray-500">
                                    บันทึกผลการเช็คลิสต์ การเปลี่ยนชิ้นส่วน และภาพถ่ายอุปกรณ์หลังตรวจเสร็จ
                                </p>
                            </div>
                            <Link href={`/quality/medical-equipment/${profile.id}/inspect`}>
                                <Button size="sm" className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs">
                                    <CheckCircle2 className="w-4 h-4 mr-1.5" />
                                    บันทึกผลการตรวจ
                                </Button>
                            </Link>
                        </div>

                        {inspections.length === 0 ? (
                            <div className="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-500 space-y-3">
                                <CheckCircle2 className="w-12 h-12 text-gray-300 mx-auto" />
                                <div className="text-sm font-medium text-gray-700">ยังไม่มีประวัติการบันทึกผลการตรวจสำหรับอุปกรณ์นี้</div>
                                <p className="text-xs text-gray-400 max-w-sm mx-auto">
                                    เมื่อช่างหรือเจ้าหน้าที่เข้าตรวจเช็คตามวงรอบ สามารถกรอกเช็คลิสต์และถ่ายภาพอุปกรณ์เพื่อจัดเก็บเป็นหลักฐานในระบบได้
                                </p>
                                <Link href={`/quality/medical-equipment/${profile.id}/inspect`}>
                                    <Button className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs mt-2">
                                        เริ่มบันทึกการตรวจครั้งแรก
                                    </Button>
                                </Link>
                            </div>
                        ) : (
                            <div className="space-y-4">
                                {inspections.map((rec, index) => (
                                    <div key={rec.id} className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-3.5">
                                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-gray-100">
                                            <div className="flex items-center gap-2.5">
                                                <div className="w-8 h-8 rounded-full bg-cyan-100 text-cyan-800 flex items-center justify-center font-bold text-xs">
                                                    #{inspections.length - index}
                                                </div>
                                                <div>
                                                    <div className="font-bold text-gray-900 text-sm flex items-center gap-2">
                                                        <span>{rec.type_label}</span>
                                                        <span className={`px-2 py-0.5 rounded text-2xs font-bold ${
                                                            rec.overall_result === 'pass' ? 'bg-emerald-100 text-emerald-800' :
                                                            rec.overall_result === 'conditional_pass' ? 'bg-amber-100 text-amber-800' :
                                                            'bg-rose-100 text-rose-800'
                                                        }`}>
                                                            {rec.result_label}
                                                        </span>
                                                    </div>
                                                    <div className="text-2xs text-gray-500">
                                                        วันที่ตรวจ: <strong>{formatThaiDate(rec.inspection_date)}</strong> · ผู้ตรวจ: <strong>{rec.inspector_name}</strong>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Action tags */}
                                            <div className="flex flex-wrap items-center gap-1.5 text-2xs">
                                                {rec.replaced_parts && rec.replaced_parts.length > 0 ? (
                                                    rec.replaced_parts.map((p, pIdx) => (
                                                        <span key={pIdx} className="px-2 py-0.5 rounded-full bg-cyan-100 text-cyan-800 font-medium inline-flex items-center gap-1">
                                                            <Wrench className="w-3 h-3 text-cyan-700" /> เปลี่ยน {p.name} แล้ว
                                                        </span>
                                                    ))
                                                ) : (
                                                    <>
                                                        {rec.action_battery_replaced && (
                                                            <span className="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-medium inline-flex items-center gap-1">
                                                                <Wrench className="w-3 h-3" /> เปลี่ยนถ่านแล้ว
                                                            </span>
                                                        )}
                                                        {rec.action_gasket_replaced && (
                                                            <span className="px-2 py-0.5 rounded-full bg-cyan-100 text-cyan-800 font-medium inline-flex items-center gap-1">
                                                                <Wrench className="w-3 h-3" /> เปลี่ยนยางรองแล้ว
                                                            </span>
                                                        )}
                                                    </>
                                                )}
                                                {rec.action_calibrated && (
                                                    <span className="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 font-medium inline-flex items-center gap-1">
                                                        <Compass className="w-3 h-3" /> สอบเทียบแล้ว
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        {/* Findings & Recommendations */}
                                        {(rec.findings || rec.recommendations) && (
                                            <div className="bg-gray-50 p-3 rounded-xl text-xs space-y-1.5 border border-gray-100">
                                                {rec.findings && (
                                                    <div>
                                                        <span className="font-semibold text-gray-700">ข้อตรวจพบ: </span>
                                                        <span className="text-gray-600">{rec.findings}</span>
                                                    </div>
                                                )}
                                                {rec.recommendations && (
                                                    <div>
                                                        <span className="font-semibold text-gray-700">ข้อเสนอแนะ: </span>
                                                        <span className="text-gray-600">{rec.recommendations}</span>
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        {/* Checklist Results Table */}
                                        {rec.checklist_results && rec.checklist_results.length > 0 && (
                                            <div className="border border-gray-100 rounded-xl overflow-hidden">
                                                <div className="bg-gray-50 px-3 py-1.5 text-2xs font-bold text-gray-500 uppercase tracking-wider">
                                                    รายละเอียดรายการเช็คลิสต์ ({rec.checklist_results.length} ข้อ)
                                                </div>
                                                <div className="divide-y divide-gray-100 text-xs">
                                                    {rec.checklist_results.map((item, i) => (
                                                        <div key={i} className="px-3 py-2 flex items-center justify-between gap-2">
                                                            <span className="text-gray-800 font-medium">{item.title}</span>
                                                            <div className="flex items-center gap-2 shrink-0">
                                                                {item.value && (
                                                                    <span className="font-mono text-2xs bg-gray-100 px-1.5 py-0.5 rounded text-gray-700">
                                                                        ค่าวัด: {item.value}
                                                                    </span>
                                                                )}
                                                                <span className={`px-2 py-0.5 rounded text-2xs font-semibold ${
                                                                    item.status === 'pass' ? 'bg-emerald-100 text-emerald-800' :
                                                                    item.status === 'fail' ? 'bg-rose-100 text-rose-800' :
                                                                    'bg-gray-100 text-gray-600'
                                                                }`}>
                                                                    {item.status === 'pass' ? 'ผ่าน' : item.status === 'fail' ? 'ไม่ผ่าน' : 'N/A'}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {/* Inspection Photo Section (ภาพถ่ายอุปกรณ์หลังตรวจเสร็จ) */}
                                        {rec.photo_url && (
                                            <div className="pt-2">
                                                <div className="text-2xs font-bold text-gray-500 flex items-center gap-1.5 mb-1.5">
                                                    <Camera className="w-3.5 h-3.5 text-cyan-600" />
                                                    ภาพถ่ายอุปกรณ์หลังการตรวจสอบเสร็จ:
                                                </div>
                                                <div 
                                                    onClick={() => setSelectedPhoto(rec.photo_url || null)}
                                                    className="inline-block cursor-pointer group rounded-xl overflow-hidden border border-gray-200 bg-gray-100 relative max-w-xs"
                                                >
                                                    <img 
                                                        src={rec.photo_url} 
                                                        alt="ภาพถ่ายหลังการตรวจ" 
                                                        className="w-full h-48 object-cover group-hover:scale-105 transition-transform" 
                                                    />
                                                    <div className="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white text-xs font-semibold gap-1">
                                                        <Eye className="w-4 h-4" /> คลิกเพื่อขยายภาพ
                                                    </div>
                                                </div>
                                                {rec.photo_notes && (
                                                    <p className="text-2xs text-gray-500 mt-1 italic">
                                                        "{rec.photo_notes}"
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* Manage Maintenance Parts Modal */}
            {isPartsModalOpen && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 animate-in fade-in">
                    <div className="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-gray-200 space-y-4 max-h-[90vh] flex flex-col">
                        <div className="flex items-center justify-between pb-3 border-b border-gray-100 shrink-0">
                            <div>
                                <h3 className="text-base font-bold text-gray-900 flex items-center gap-2">
                                    <Wrench className="w-5 h-5 text-cyan-700" />
                                    จัดการชิ้นส่วนหรืออุปกรณ์ที่ต้องเปลี่ยน
                                </h3>
                                <p className="text-xs text-gray-500">
                                    กำหนดชิ้นส่วนเฉพาะสำหรับ {asset.name} ({profile.qr_token})
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setIsPartsModalOpen(false)}
                                className="p-1 rounded-full text-gray-400 hover:text-gray-600 hover:bg-gray-100"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        {/* Form Body - Scrollable */}
                        <form onSubmit={handleSaveParts} className="space-y-4 flex-1 overflow-y-auto pr-1">
                            {/* Quick Add Section */}
                            <div className="p-3.5 bg-cyan-50/60 rounded-xl border border-cyan-200 space-y-2.5">
                                <span className="text-xs font-bold text-cyan-950 block">
                                    + เพิ่มชิ้นส่วนใหม่
                                </span>
                                
                                <div className="space-y-2">
                                    {masterParts.length > 0 && (
                                        <div>
                                            <label className="block text-3xs font-semibold text-gray-600 mb-0.5">เลือกจากรายการมาตรฐาน:</label>
                                            <select
                                                value={selectedPresetId}
                                                onChange={(e) => {
                                                    setSelectedPresetId(e.target.value);
                                                    const preset = masterParts.find(p => p.id === e.target.value);
                                                    if (preset) {
                                                        setCustomPartName(preset.name);
                                                        setCustomPartCycle(String(preset.default_cycle_months));
                                                    }
                                                }}
                                                className="w-full text-xs rounded-lg border-gray-300 bg-white h-8"
                                            >
                                                <option value="">-- เลือกรายการมาตรฐาน หรือพิมพ์เองด้านล่าง --</option>
                                                {masterParts.map(p => (
                                                    <option key={p.id} value={p.id}>{p.name} (รอบ {p.default_cycle_months} ด.)</option>
                                                ))}
                                            </select>
                                        </div>
                                    )}

                                    <div className="flex gap-2">
                                        <div className="flex-1">
                                            <label className="block text-3xs font-semibold text-gray-600 mb-0.5">ชื่อชิ้นส่วน / อุปกรณ์:</label>
                                            <Input
                                                type="text"
                                                placeholder="เช่น ไส้กรอง HEPA, เซ็นเซอร์ O2, แบตเตอรี่, ปะเก็น"
                                                value={customPartName}
                                                onChange={(e) => {
                                                    setCustomPartName(e.target.value);
                                                    setSelectedPresetId('');
                                                }}
                                                className="text-xs h-8 bg-white"
                                            />
                                        </div>
                                        <div className="w-24 shrink-0">
                                            <label className="block text-3xs font-semibold text-gray-600 mb-0.5">รอบ (เดือน):</label>
                                            <Input
                                                type="number"
                                                value={customPartCycle}
                                                onChange={(e) => setCustomPartCycle(e.target.value)}
                                                className="text-xs h-8 text-center bg-white"
                                                min={1}
                                                max={120}
                                            />
                                        </div>
                                    </div>

                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={!customPartName.trim()}
                                        onClick={handleAddPartFromForm}
                                        className="w-full bg-cyan-700 hover:bg-cyan-800 text-white text-xs h-8"
                                    >
                                        <Plus className="w-3.5 h-3.5 mr-1" /> เพิ่มในรายการ
                                    </Button>
                                </div>
                            </div>

                            {/* Current Parts List */}
                            <div className="space-y-2">
                                <label className="block text-xs font-bold text-gray-800">
                                    รายการชิ้นส่วนประจำเครื่อง ({partsForm.data.parts.length} รายการ):
                                </label>

                                {partsForm.data.parts.length === 0 ? (
                                    <p className="text-xs text-gray-400 text-center py-4">
                                        ยังไม่มีชิ้นส่วนที่กำหนด กรุณาเพิ่มชิ้นส่วนที่ด้านบน
                                    </p>
                                ) : (
                                    <div className="space-y-2 max-h-60 overflow-y-auto">
                                        {partsForm.data.parts.map((p, idx) => (
                                            <div key={p.id || idx} className="p-2.5 rounded-xl border border-gray-200 bg-white flex items-center justify-between gap-2 shadow-2xs">
                                                <div className="flex-1 min-w-0">
                                                    <span className="font-bold text-gray-900 text-xs block truncate">
                                                        {p.name}
                                                    </span>
                                                    <div className="flex items-center gap-2 text-3xs text-gray-500">
                                                        <span>รอบ: ทุก {p.cycle_months} เดือน</span>
                                                        {p.last_replaced_date && (
                                                            <span>· ล่าสุด: {formatThaiDate(p.last_replaced_date)}</span>
                                                        )}
                                                    </div>
                                                </div>

                                                <button
                                                    type="button"
                                                    onClick={() => handleRemovePart(p.id)}
                                                    className="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50 transition-colors shrink-0"
                                                    title="ลบชิ้นส่วนนี้"
                                                >
                                                    <Trash2 className="w-4 h-4" />
                                                </button>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* Actions */}
                            <div className="flex items-center justify-end gap-2 pt-3 border-t border-gray-100 shrink-0">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsPartsModalOpen(false)}
                                    className="text-xs"
                                >
                                    ยกเลิก
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={partsForm.processing}
                                    className="bg-cyan-700 hover:bg-cyan-800 text-white text-xs px-5 shadow-xs"
                                >
                                    <Save className="w-3.5 h-3.5 mr-1.5" />
                                    {partsForm.processing ? 'กำลังบันทึก...' : 'บันทึกรายการชิ้นส่วน'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Photo Lightbox Modal */}
            {selectedPhoto && (
                <div 
                    onClick={() => setSelectedPhoto(null)}
                    className="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4 cursor-pointer"
                >
                    <div className="max-w-4xl max-h-[90vh] p-2 bg-white rounded-2xl shadow-2xl overflow-hidden">
                        <img src={selectedPhoto} alt="หลักฐานหลังตรวจสอบ" className="max-w-full max-h-[85vh] object-contain rounded-xl" />
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
