import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import { DashboardMetrics, QualityMedicalProfile, InspectionRecord, formatThaiDate } from './types';
import { 
    CheckCircle2, 
    Clock, 
    AlertTriangle, 
    XCircle, 
    BatteryCharging, 
    Disc, 
    Compass, 
    Wrench,
    ArrowRight, 
    QrCode, 
    ShieldCheck, 
    Camera, 
    RefreshCw, 
    Calendar,
    Stethoscope,
    MapPin,
    Eye
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import QRCode from 'qrcode';

interface Props {
    metrics: DashboardMetrics;
}

export default function Dashboard({ metrics }: Props) {
    const { summary, action_alerts, by_risk, urgent_actions, recent_inspections } = metrics;
    const [previewQr, setPreviewQr] = useState<{ name: string; url: string; qrSrc: string } | null>(null);
    const [selectedPhoto, setSelectedPhoto] = useState<string | null>(null);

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

    return (
        <AppLayout>
            <Head title="Dashboard เครื่องมือทางการแพทย์ - ศูนย์พัฒนาคุณภาพ" />
            <MedicalEquipmentSubNav currentTab="dashboard" summary={summary} />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* 1. Header & Quick Actions */}
                <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-4 bg-gradient-to-r from-cyan-900 via-teal-900 to-blue-950 p-6 rounded-2xl text-white shadow-lg">
                    <div className="space-y-1">
                        <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-cyan-500/20 text-cyan-200 text-xs font-medium border border-cyan-400/30">
                            <ShieldCheck className="w-3.5 h-3.5" />
                            มาตรฐาน HA (2-8 & 2-9) คุณภาพและความปลอดภัย
                        </div>
                        <h2 className="text-2xl font-bold tracking-tight text-white">
                            ภาพรวมการบำรุงรักษาและตรวจสอบเครื่องมือแพทย์
                        </h2>
                        <p className="text-cyan-200/80 text-sm max-w-2xl">
                            ติดตามวงรอบการบำรุงรักษาเชิงป้องกัน (PM) การสอบเทียบ และการแจ้งเตือนเปลี่ยนชิ้นส่วนสิ้นเปลือง (ถ่าน/แบตเตอรี่, ยางรอง) จากทะเบียนครุภัณฑ์ ENV
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5">
                        <Link href="/quality/medical-equipment/registry">
                            <Button variant="secondary" className="bg-white/10 hover:bg-white/20 text-white border-white/20">
                                <Stethoscope className="w-4 h-4 mr-2" />
                                ดูทะเบียนทั้งหมด
                            </Button>
                        </Link>
                        <Link href="/quality/medical-equipment/print-qr">
                            <Button className="bg-cyan-500 hover:bg-cyan-400 text-cyan-950 font-semibold shadow-md">
                                <QrCode className="w-4 h-4 mr-2" />
                                พิมพ์ป้าย QR Code
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* 2. Key Metrics Summary Cards */}
                <div className="grid grid-cols-2 lg:grid-cols-5 gap-4">
                    <div className="bg-white p-4 rounded-xl border border-gray-200 shadow-xs hover:border-cyan-300 transition-colors">
                        <div className="flex items-center justify-between text-gray-500 text-xs font-medium">
                            <span>เครื่องมือทั้งหมด</span>
                            <Stethoscope className="w-4 h-4 text-cyan-600" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-gray-900">{summary.total.toLocaleString()}</div>
                        <div className="text-xs text-gray-500 mt-1">ในระบบศูนย์คุณภาพ</div>
                    </div>

                    <div className="bg-white p-4 rounded-xl border border-gray-200 shadow-xs hover:border-emerald-300 transition-colors">
                        <div className="flex items-center justify-between text-emerald-700 text-xs font-medium">
                            <span>สถานะปกติ / ยังไม่ครบกำหนด</span>
                            <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-emerald-600">{summary.normal.toLocaleString()}</div>
                        <div className="text-xs text-emerald-600/80 mt-1">พร้อมใช้งานตามเกณฑ์</div>
                    </div>

                    <div className="bg-white p-4 rounded-xl border border-gray-200 shadow-xs hover:border-amber-300 transition-colors">
                        <div className="flex items-center justify-between text-amber-700 text-xs font-medium">
                            <span>ครบกำหนดใน 30 วัน</span>
                            <Clock className="w-4 h-4 text-amber-600" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-amber-600">{summary.due_soon.toLocaleString()}</div>
                        <div className="text-xs text-amber-600/80 mt-1">ต้องเตรียมแผนตรวจ</div>
                    </div>

                    <div className="bg-white p-4 rounded-xl border border-gray-200 shadow-xs hover:border-rose-300 transition-colors">
                        <div className="flex items-center justify-between text-rose-700 text-xs font-medium">
                            <span>เกินกำหนดบำรุงรักษา</span>
                            <AlertTriangle className="w-4 h-4 text-rose-600" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-rose-600">{summary.overdue.toLocaleString()}</div>
                        <div className="text-xs text-rose-600/80 mt-1">ต้องเข้าตรวจเร่งด่วน</div>
                    </div>

                    <div className="bg-white p-4 rounded-xl border border-gray-200 shadow-xs hover:border-blue-300 transition-colors col-span-2 lg:col-span-1">
                        <div className="flex items-center justify-between text-blue-700 text-xs font-medium">
                            <span>ตรวจแล้วเดือนนี้</span>
                            <Calendar className="w-4 h-4 text-blue-600" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-blue-600">{summary.inspected_this_month.toLocaleString()}</div>
                        <div className="text-xs text-blue-600/80 mt-1">รายการบันทึกผล</div>
                    </div>
                </div>

                {/* 3. Action Alerts Banner (การแจ้งเตือนการปฏิบัติกับอุปกรณ์ เช่น เปลี่ยนถ่าน เปลี่ยนยางรอง สอบเทียบ) */}
                <div className="bg-amber-50/70 border border-amber-200 rounded-2xl p-5 shadow-xs">
                    <div className="flex items-center justify-between mb-4">
                        <div className="flex items-center gap-2">
                            <div className="p-2 rounded-lg bg-amber-500 text-white">
                                <AlertTriangle className="w-5 h-5" />
                            </div>
                            <div>
                                <h3 className="text-base font-bold text-amber-950">
                                    การแจ้งเตือนการปฏิบัติการเฉพาะ (Action Alerts)
                                </h3>
                                <p className="text-xs text-amber-800">
                                    แจ้งเตือนเปลี่ยนอะไหล่สิ้นเปลือง/ชิ้นส่วนตามรอบอายุการใช้งานเพื่อความปลอดภัยของผู้ป่วย
                                </p>
                            </div>
                        </div>
                        <Link 
                            href="/quality/medical-equipment/registry?status=parts_due"
                            className="text-xs font-medium text-amber-800 hover:text-amber-950 inline-flex items-center gap-1 hover:underline"
                        >
                            จัดการรายการเตือน <ArrowRight className="w-3.5 h-3.5" />
                        </Link>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        {/* Parts alert */}
                        <div className="bg-white p-4 rounded-xl border border-amber-200/80 flex flex-col justify-between shadow-2xs">
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-gray-700">
                                        <Wrench className="w-4 h-4 text-amber-600" />
                                        <span className="font-bold text-gray-900">ชิ้นส่วน / อุปกรณ์ถึงกำหนดเปลี่ยน</span>
                                    </div>
                                    <Link 
                                        href="/quality/medical-equipment/registry?status=parts_due"
                                        className="px-2.5 py-1 text-xs bg-amber-100 hover:bg-amber-200 text-amber-900 rounded-lg font-medium transition-colors"
                                    >
                                        ตรวจสอบ
                                    </Link>
                                </div>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-bold text-gray-900">{action_alerts.parts_due ?? 0}</span>
                                    <span className="text-xs text-gray-500">เครื่องถึงกำหนดเปลี่ยน</span>
                                </div>
                                {(action_alerts.parts_overdue ?? 0) > 0 && (
                                    <div className="text-xs text-red-600 font-semibold flex items-center gap-1">
                                        <AlertTriangle className="w-3.5 h-3.5 shrink-0" />
                                        เกินกำหนดแล้ว {action_alerts.parts_overdue} เครื่อง
                                    </div>
                                )}
                                {action_alerts.due_part_names && Object.keys(action_alerts.due_part_names).length > 0 && (
                                    <div className="pt-2 border-t border-gray-100 flex flex-wrap gap-1.5">
                                        {Object.entries(action_alerts.due_part_names).map(([partName, count]) => (
                                            <span key={partName} className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 text-2xs font-medium">
                                                <span>{partName}:</span>
                                                <span className="font-bold">{count}</span>
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Calibration alert */}
                        <div className="bg-white p-4 rounded-xl border border-amber-200/80 flex flex-col justify-between shadow-2xs">
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-gray-700">
                                        <Compass className="w-4 h-4 text-purple-600" />
                                        <span className="font-bold text-gray-900">สอบเทียบความเที่ยงตรง (Calibration)</span>
                                    </div>
                                    <Link 
                                        href="/quality/medical-equipment/registry"
                                        className="px-2.5 py-1 text-xs bg-purple-100 hover:bg-purple-200 text-purple-900 rounded-lg font-medium transition-colors"
                                    >
                                        ดูรายการ
                                    </Link>
                                </div>
                                <div className="flex items-baseline gap-2">
                                    <span className="text-2xl font-bold text-gray-900">{action_alerts.cal_due}</span>
                                    <span className="text-xs text-gray-500">เครื่องครบกำหนด</span>
                                </div>
                                <div className="text-xs text-purple-700">
                                    ตามเกณฑ์มาตรฐานความเที่ยงตรงประจำปี
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                {/* 4. Risk Level Breakdown & Quick Info */}
                <div className="grid grid-cols-1 lg:grid-cols-4 gap-4">
                    <div className="bg-white p-5 rounded-2xl border border-gray-200 shadow-xs lg:col-span-4">
                        <h3 className="text-sm font-bold text-gray-900 mb-3">
                            การจำแนกตามระดับความเสี่ยงของเครื่องมือ (Risk Categorization)
                        </h3>
                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-3">
                            <div className="p-3.5 rounded-xl bg-red-50/70 border border-red-200 flex items-center justify-between">
                                <div>
                                    <span className="inline-block px-2 py-0.5 rounded text-xs font-bold bg-red-600 text-white mb-1">
                                        Risk A (ความเสี่ยงสูง)
                                    </span>
                                    <div className="text-xs text-red-800">เครื่องช่วยชีวิต/ผ่าตัด/ICU (PM ทุก 3 เดือน)</div>
                                </div>
                                <span className="text-2xl font-black text-red-700">{by_risk.A}</span>
                            </div>

                            <div className="p-3.5 rounded-xl bg-amber-50/70 border border-amber-200 flex items-center justify-between">
                                <div>
                                    <span className="inline-block px-2 py-0.5 rounded text-xs font-bold bg-amber-600 text-white mb-1">
                                        Risk B (ความเสี่ยงกลาง)
                                    </span>
                                    <div className="text-xs text-amber-800">เครื่องวินิจฉัย/ติดตาม (PM ทุก 6 เดือน)</div>
                                </div>
                                <span className="text-2xl font-black text-amber-700">{by_risk.B}</span>
                            </div>

                            <div className="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 flex items-center justify-between">
                                <div>
                                    <span className="inline-block px-2 py-0.5 rounded text-xs font-bold bg-blue-600 text-white mb-1">
                                        Risk C (ความเสี่ยงต่ำ)
                                    </span>
                                    <div className="text-xs text-blue-800">อุปกรณ์กายภาพ/ทั่วไป (PM ทุก 12 เดือน)</div>
                                </div>
                                <span className="text-2xl font-black text-blue-700">{by_risk.C}</span>
                            </div>

                            <div className="p-3.5 rounded-xl bg-gray-50/70 border border-gray-200 flex items-center justify-between">
                                <div>
                                    <span className="inline-block px-2 py-0.5 rounded text-xs font-bold bg-gray-600 text-white mb-1">
                                        Risk N (ไม่ระบุ)
                                    </span>
                                    <div className="text-xs text-gray-700">เครื่องมือทั่วไป/รอกำหนด</div>
                                </div>
                                <span className="text-2xl font-black text-gray-700">{by_risk.N}</span>
                            </div>
                        </div>
                    </div>
                </div>

                {/* 5. Two Columns: Urgent Actions & Recent Inspections with Photos */}
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* Left: Urgent Action Items (2 cols) */}
                    <div className="lg:col-span-2 bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                        <div className="p-5 border-b border-gray-100 flex items-center justify-between">
                            <div>
                                <h3 className="font-bold text-gray-900 text-base">
                                    รายการเร่งด่วนที่ต้องบำรุงรักษา / เปลี่ยนชิ้นส่วน
                                </h3>
                                <p className="text-xs text-gray-500">
                                    เครื่องที่เกินกำหนด หรือครบกำหนดตรวจเร็วๆ นี้
                                </p>
                            </div>
                            <Link
                                href="/quality/medical-equipment/registry?status=overdue"
                                className="text-xs text-cyan-700 hover:text-cyan-900 font-semibold inline-flex items-center gap-1"
                            >
                                ดูทั้งหมด ({summary.overdue + summary.due_soon})
                                <ArrowRight className="w-3.5 h-3.5" />
                            </Link>
                        </div>

                        {urgent_actions.length === 0 ? (
                            <div className="p-8 text-center text-gray-500 text-sm">
                                <CheckCircle2 className="w-10 h-10 text-emerald-500 mx-auto mb-2" />
                                ไม่พบรายการเครื่องมือที่เกินกำหนดในขณะนี้ ทุกเครื่องได้รับการบำรุงรักษาตามแผน
                            </div>
                        ) : (
                            <div className="divide-y divide-gray-100">
                                {urgent_actions.map((profile) => (
                                    <div key={profile.id} className="p-4 hover:bg-gray-50/80 transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div className="space-y-1">
                                            <div className="flex items-center gap-2">
                                                <span className={`px-2 py-0.5 rounded text-2xs font-bold ${
                                                    profile.risk_level === 'A' ? 'bg-red-100 text-red-800' :
                                                    profile.risk_level === 'B' ? 'bg-amber-100 text-amber-800' :
                                                    'bg-blue-100 text-blue-800'
                                                }`}>
                                                    Risk {profile.risk_level}
                                                </span>
                                                <h4 className="font-semibold text-gray-900 text-sm">
                                                    {profile.asset?.name}
                                                </h4>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500">
                                                {profile.asset?.stock_number && (
                                                    <span>เลขครุภัณฑ์: <strong className="text-gray-700">{profile.asset.stock_number}</strong></span>
                                                )}
                                                {profile.asset?.issue_location && (
                                                    <span className="flex items-center gap-1">
                                                        <MapPin className="w-3 h-3 text-gray-400" />
                                                        {profile.asset.issue_location}
                                                    </span>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2 pt-1 text-xs">
                                                {profile.pm_status === 'overdue' && (
                                                    <span className="text-red-700 font-medium inline-flex items-center gap-1">
                                                        <AlertTriangle className="w-3 h-3" /> เกินกำหนด PM: {formatThaiDate(profile.next_pm_date)}
                                                    </span>
                                                )}
                                                {profile.maintenance_parts_with_status?.filter(p => p.status === 'overdue' || p.status === 'due_soon').map(p => (
                                                    <span key={p.id} className={`font-medium inline-flex items-center gap-1 ${p.status === 'overdue' ? 'text-red-700' : 'text-amber-700'}`}>
                                                        <Wrench className="w-3 h-3" /> {p.status === 'overdue' ? 'เกินกำหนด' : 'ถึงกำหนด'}เปลี่ยน {p.name}
                                                    </span>
                                                ))}
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-2 self-end sm:self-center">
                                            <button
                                                onClick={() => handleShowQr(profile)}
                                                className="p-2 text-gray-500 hover:text-cyan-700 hover:bg-cyan-50 rounded-lg transition-colors"
                                                title="ดู QR Code"
                                            >
                                                <QrCode className="w-4 h-4" />
                                            </button>
                                            <Link href={`/quality/medical-equipment/${profile.id}`}>
                                                <Button size="sm" variant="outline" className="text-xs">
                                                    รายละเอียด
                                                </Button>
                                            </Link>
                                            <Link href={`/quality/medical-equipment/${profile.id}/inspect`}>
                                                <Button size="sm" className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs">
                                                    เข้าตรวจเช็ค
                                                </Button>
                                            </Link>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Right: Recent Inspections & Photos (1 col) */}
                    <div className="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden flex flex-col">
                        <div className="p-5 border-b border-gray-100 flex items-center justify-between">
                            <div>
                                <h3 className="font-bold text-gray-900 text-base">
                                    บันทึกผลการตรวจล่าสุด
                                </h3>
                                <p className="text-xs text-gray-500">
                                    พร้อมรูปถ่ายและผลเช็คลิสต์
                                </p>
                            </div>
                            <Camera className="w-5 h-5 text-cyan-600" />
                        </div>

                        {recent_inspections.length === 0 ? (
                            <div className="p-8 text-center text-gray-500 text-sm my-auto">
                                <Camera className="w-8 h-8 text-gray-300 mx-auto mb-2" />
                                ยังไม่มีการบันทึกผลการตรวจในระบบ สามารถเริ่มสแกน QR Code เพื่อบันทึกได้ทันที
                            </div>
                        ) : (
                            <div className="divide-y divide-gray-100 overflow-y-auto max-h-[500px]">
                                {recent_inspections.map((rec) => (
                                    <div key={rec.id} className="p-4 hover:bg-gray-50/60 transition-colors space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <h4 className="font-semibold text-gray-900 text-xs line-clamp-1">
                                                    {rec.asset?.name || 'เครื่องมือแพทย์'}
                                                </h4>
                                                <div className="text-2xs text-gray-500">
                                                    {formatThaiDate(rec.inspection_date)} · โดย {rec.inspector_name}
                                                </div>
                                            </div>
                                            <span className={`px-2 py-0.5 rounded text-2xs font-bold shrink-0 ${
                                                rec.overall_result === 'pass' ? 'bg-emerald-100 text-emerald-800' :
                                                rec.overall_result === 'conditional_pass' ? 'bg-amber-100 text-amber-800' :
                                                'bg-rose-100 text-rose-800'
                                            }`}>
                                                {rec.result_label}
                                            </span>
                                        </div>

                                        <div className="flex items-center gap-2 text-2xs text-gray-600">
                                            <span className="bg-gray-100 px-2 py-0.5 rounded">
                                                {rec.type_label}
                                            </span>
                                            {rec.action_battery_replaced && (
                                                <span className="bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded">
                                                    🔋 เปลี่ยนถ่านแล้ว
                                                </span>
                                            )}
                                            {rec.action_gasket_replaced && (
                                                <span className="bg-cyan-100 text-cyan-800 px-1.5 py-0.5 rounded">
                                                    ⚙️ เปลี่ยนยางแล้ว
                                                </span>
                                            )}
                                        </div>

                                        {/* Photo thumbnail */}
                                        {rec.photo_url && (
                                            <div className="pt-1">
                                                <div 
                                                    onClick={() => setSelectedPhoto(rec.photo_url || null)}
                                                    className="relative cursor-pointer group rounded-lg overflow-hidden border border-gray-200 w-24 h-16 bg-gray-100"
                                                >
                                                    <img 
                                                        src={rec.photo_url} 
                                                        alt="หลักฐานหลังตรวจ" 
                                                        className="w-full h-full object-cover group-hover:scale-105 transition-transform" 
                                                    />
                                                    <div className="absolute inset-0 bg-black/30 opacity-0 group-hover:opacity-100 flex items-center justify-center transition-opacity text-white text-xs">
                                                        <Eye className="w-4 h-4" />
                                                    </div>
                                                </div>
                                                {rec.photo_notes && (
                                                    <p className="text-2xs text-gray-500 mt-1 italic line-clamp-1">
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
                                ดาวน์โหลดภาพ QR
                            </a>
                            <Button 
                                variant="outline" 
                                onClick={() => setPreviewQr(null)}
                                className="flex-1 text-xs"
                            >
                                ปิดหน้าต่าง
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Photo Lightbox Modal */}
            {selectedPhoto && (
                <div 
                    onClick={() => setSelectedPhoto(null)}
                    className="fixed inset-0 z-50 bg-black/80 flex items-center justify-center p-4 cursor-pointer"
                >
                    <div className="max-w-3xl max-h-[90vh] p-2 bg-white rounded-2xl shadow-2xl overflow-hidden">
                        <img src={selectedPhoto} alt="หลักฐานหลังตรวจสอบ" className="max-w-full max-h-[85vh] object-contain rounded-xl" />
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
