import React, { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { 
    Stethoscope, 
    CheckCircle2, 
    AlertTriangle, 
    Clock, 
    BatteryCharging, 
    Disc, 
    Compass, 
    Wrench,
    Camera, 
    MapPin, 
    ShieldCheck, 
    ArrowRight, 
    Eye,
    QrCode
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { QualityMedicalProfile, EnvAsset, InspectionRecord, formatThaiDate } from './types';

interface Props {
    profile: QualityMedicalProfile;
    asset: EnvAsset;
    recentInspections: InspectionRecord[];
}

export default function Scan({ profile, asset, recentInspections }: Props) {
    const [selectedPhoto, setSelectedPhoto] = useState<string | null>(null);

    return (
        <div className="min-h-screen bg-gray-50 text-gray-900 pb-12">
            <Head title={`สแกนเครื่องมือ: ${asset.name}`} />

            {/* Top Bar for Mobile */}
            <div className="bg-cyan-900 text-white px-4 py-3 sticky top-0 z-20 shadow-md">
                <div className="max-w-md mx-auto flex items-center justify-between">
                    <div className="flex items-center gap-2">
                        <div className="p-1.5 rounded-lg bg-cyan-700">
                            <Stethoscope className="w-4 h-4" />
                        </div>
                        <div className="leading-tight">
                            <h1 className="text-sm font-bold">FSHH Medical Device</h1>
                            <p className="text-3xs text-cyan-200">ศูนย์พัฒนาคุณภาพ รพ.ค่ายสุรสิงหนาท</p>
                        </div>
                    </div>
                    <Link 
                        href="/quality/medical-equipment" 
                        className="text-2xs bg-white/10 hover:bg-white/20 px-2.5 py-1 rounded-md text-white transition-colors"
                    >
                        เข้า Dashboard
                    </Link>
                </div>
            </div>

            <div className="max-w-md mx-auto px-4 pt-4 space-y-4">
                {/* 1. Status Banner */}
                {profile.pm_status === 'overdue' ? (
                    <div className="p-4 rounded-2xl bg-red-600 text-white shadow-md flex items-center gap-3">
                        <AlertTriangle className="w-8 h-8 text-white shrink-0 animate-bounce" />
                        <div>
                            <div className="font-bold text-sm">เกินกำหนดการบำรุงรักษา (PM Overdue)</div>
                            <div className="text-2xs text-red-100">
                                ครบกำหนดเมื่อ: {formatThaiDate(profile.next_pm_date)} กรุณาเข้าตรวจเช็คทันที
                            </div>
                        </div>
                    </div>
                ) : profile.battery_status === 'overdue' ? (
                    <div className="p-4 rounded-2xl bg-amber-600 text-white shadow-md flex items-center gap-3">
                        <BatteryCharging className="w-8 h-8 text-white shrink-0" />
                        <div>
                            <div className="font-bold text-sm">ครบกำหนดเปลี่ยนถ่าน / แบตเตอรี่</div>
                            <div className="text-2xs text-amber-100">
                                กรุณาเปลี่ยนแบตเตอรี่ก้อนใหม่และบันทึกผล
                            </div>
                        </div>
                    </div>
                ) : profile.pm_status === 'due_soon' ? (
                    <div className="p-4 rounded-2xl bg-amber-500 text-white shadow-md flex items-center gap-3">
                        <Clock className="w-8 h-8 text-white shrink-0" />
                        <div>
                            <div className="font-bold text-sm">ใกล้ครบกำหนดตรวจเช็ค (Due Soon)</div>
                            <div className="text-2xs text-amber-100">
                                ครบกำหนดวันที่: {formatThaiDate(profile.next_pm_date)}
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className="p-4 rounded-2xl bg-emerald-600 text-white shadow-md flex items-center gap-3">
                        <CheckCircle2 className="w-8 h-8 text-white shrink-0" />
                        <div>
                            <div className="font-bold text-sm">เครื่องอยู่ในเกณฑ์ปกติ พร้อมใช้งาน</div>
                            <div className="text-2xs text-emerald-100">
                                รอบบำรุงรักษาถัดไป: {formatThaiDate(profile.next_pm_date)}
                            </div>
                        </div>
                    </div>
                )}

                {/* 2. Machine Profile Card */}
                <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-3">
                    <div className="flex items-center justify-between">
                        <span className={`px-2.5 py-0.5 rounded-full text-2xs font-bold ${
                            profile.risk_level === 'A' ? 'bg-red-100 text-red-800' :
                            profile.risk_level === 'B' ? 'bg-amber-100 text-amber-800' :
                            'bg-blue-100 text-blue-800'
                        }`}>
                            ความเสี่ยง Risk {profile.risk_level}
                        </span>
                        {profile.device_category && (
                            <span className="text-2xs font-medium text-cyan-700 bg-cyan-50 px-2 py-0.5 rounded-md">
                                {profile.device_category}
                            </span>
                        )}
                    </div>

                    <h2 className="text-base font-bold text-gray-900 leading-snug">
                        {asset.name}
                    </h2>

                    <div className="bg-gray-50 rounded-xl p-3 space-y-2 text-xs divide-y divide-gray-100">
                        {asset.stock_number && (
                            <div className="flex justify-between py-1">
                                <span className="text-gray-500">เลขครุภัณฑ์:</span>
                                <span className="font-mono font-bold text-gray-900">{asset.stock_number}</span>
                            </div>
                        )}
                        {asset.serial_number && (
                            <div className="flex justify-between py-1">
                                <span className="text-gray-500">Serial No.:</span>
                                <span className="font-mono text-gray-800">{asset.serial_number}</span>
                            </div>
                        )}
                        <div className="flex justify-between py-1">
                            <span className="text-gray-500">ยี่ห้อ / รุ่น:</span>
                            <span className="text-gray-800 font-medium">{asset.brand || '-'} {asset.model || ''}</span>
                        </div>
                        <div className="flex justify-between py-1">
                            <span className="text-gray-500">แผนกประจำการ:</span>
                            <span className="text-cyan-800 font-semibold flex items-center gap-1">
                                <MapPin className="w-3 h-3 text-cyan-600" />
                                {asset.issue_location || asset.location || '-'}
                            </span>
                        </div>
                    </div>
                </div>

                {/* 3. Big Start Inspection Button */}
                <div className="pt-1">
                    <Link href={`/quality/medical-equipment/scan/${profile.qr_token}/inspect`}>
                        <Button className="w-full h-14 bg-cyan-600 hover:bg-cyan-700 text-white rounded-2xl shadow-lg font-bold text-base flex items-center justify-center gap-2">
                            <CheckCircle2 className="w-5 h-5" />
                            เริ่มทำเช็คลิสต์ตรวจเช็คเครื่องนี้
                            <ArrowRight className="w-4 h-4 ml-1" />
                        </Button>
                    </Link>
                </div>

                {/* 4. Action Cycles Status */}
                <div className="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs space-y-2.5">
                    <h3 className="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                        <Clock className="w-3.5 h-3.5 text-cyan-600" />
                        สถานะวงรอบการบำรุงรักษา
                    </h3>

                    <div className="grid grid-cols-2 gap-2 text-2xs">
                        <div className="p-2.5 rounded-xl bg-gray-50 border border-gray-100">
                            <div className="text-gray-500 font-medium">Preventive Maint. (PM):</div>
                            <div className="font-bold text-gray-900 mt-0.5">{formatThaiDate(profile.next_pm_date)}</div>
                            <div className="text-3xs text-gray-400">รอบทุก {profile.pm_cycle_months} เดือน</div>
                        </div>

                        <div className="p-2.5 rounded-xl bg-purple-50/60 border border-purple-200">
                            <div className="text-purple-800 font-medium flex items-center gap-1">
                                <Compass className="w-3 h-3 text-purple-600" /> สอบเทียบ (Cal):
                            </div>
                            <div className="font-bold text-purple-950 mt-0.5">{formatThaiDate(profile.next_calibration_date)}</div>
                            <div className="text-3xs text-purple-700">รอบทุก {profile.calibration_cycle_months || 12} เดือน</div>
                        </div>

                        {(profile.maintenance_parts_with_status || profile.maintenance_parts || []).map((part) => (
                            <div key={part.id} className={`p-2.5 rounded-xl border ${
                                part.status === 'overdue' ? 'bg-red-50/70 border-red-200 text-red-950' :
                                part.status === 'due_soon' ? 'bg-amber-50/70 border-amber-200 text-amber-950' :
                                'bg-emerald-50/50 border-emerald-200 text-emerald-950'
                            }`}>
                                <div className="font-medium flex items-center gap-1 truncate">
                                    <Wrench className="w-3 h-3 shrink-0" /> <span className="truncate">{part.name}:</span>
                                </div>
                                <div className="font-bold mt-0.5">{formatThaiDate(part.next_due_date)}</div>
                                <div className="text-3xs opacity-75">รอบทุก {part.cycle_months} เดือน</div>
                            </div>
                        ))}
                    </div>
                </div>

                {/* 5. Recent Inspections & Photos */}
                <div className="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs space-y-3">
                    <h3 className="text-xs font-bold text-gray-900 flex items-center justify-between">
                        <span className="flex items-center gap-1.5">
                            <Camera className="w-3.5 h-3.5 text-cyan-600" />
                            ประวัติการตรวจล่าสุด
                        </span>
                        <Link 
                            href={`/quality/medical-equipment/${profile.id}`} 
                            className="text-2xs text-cyan-700 font-semibold"
                        >
                            ดูทั้งหมด
                        </Link>
                    </h3>

                    {recentInspections.length === 0 ? (
                        <div className="p-6 text-center text-xs text-gray-400">
                            ยังไม่มีการบันทึกผลการตรวจก่อนหน้านี้
                        </div>
                    ) : (
                        <div className="divide-y divide-gray-100">
                            {recentInspections.map((rec) => (
                                <div key={rec.id} className="py-2.5 space-y-1.5">
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-bold text-gray-900">{formatThaiDate(rec.inspection_date)}</span>
                                        <span className={`px-2 py-0.5 rounded text-3xs font-bold ${
                                            rec.overall_result === 'pass' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'
                                        }`}>
                                            {rec.result_label}
                                        </span>
                                    </div>
                                    <div className="text-2xs text-gray-500">
                                        ผู้ตรวจ: {rec.inspector_name} · {rec.type_label}
                                    </div>
                                    {rec.photo_url && (
                                        <div 
                                            onClick={() => setSelectedPhoto(rec.photo_url || null)}
                                            className="cursor-pointer rounded-lg overflow-hidden border border-gray-200 w-28 h-20 bg-gray-100 relative group"
                                        >
                                            <img src={rec.photo_url} alt="หลักฐาน" className="w-full h-full object-cover" />
                                            <div className="absolute inset-0 bg-black/30 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white text-2xs">
                                                <Eye className="w-3.5 h-3.5" />
                                            </div>
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* Photo Lightbox Modal */}
            {selectedPhoto && (
                <div 
                    onClick={() => setSelectedPhoto(null)}
                    className="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4 cursor-pointer"
                >
                    <div className="max-w-md max-h-[90vh] p-2 bg-white rounded-2xl shadow-2xl overflow-hidden">
                        <img src={selectedPhoto} alt="หลักฐานหลังตรวจสอบ" className="max-w-full max-h-[85vh] object-contain rounded-xl" />
                    </div>
                </div>
            )}
        </div>
    );
}
