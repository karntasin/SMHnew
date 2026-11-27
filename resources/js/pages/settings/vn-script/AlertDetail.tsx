import React, { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
  AlertTriangle,
  AlertCircle,
  Info,
  CheckCircle2,
  Clock,
  User,
  Activity,
  Heart,
  Pill,
  ShieldAlert,
  ShieldCheck,
  ArrowLeft,
  Check,
  Calendar,
  FileText,
  X
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

interface TicketData {
  id: number;
  token: string;
  vn: string;
  hn: string;
  alert_type: string;
  severity: 'danger' | 'warning' | 'info';
  title: string;
  message: string;
  recommendation: string | null;
  payload: {
    patient_name?: string;
    vstdate?: string;
    pttype?: string;
    pttype_name?: string;
    quality_score?: number;
    quality_checklist?: Array<{
      key: string;
      name: string;
      passed: boolean;
      severity: string;
      detail: string;
    }>;
    authen_code?: string;
    is_nhso_right?: boolean;
    vital_signs?: {
      bps?: number;
      bpd?: number;
      pulse?: number;
      temperature?: number;
      rr?: number;
      bw?: number;
      height?: number;
      bmi?: number;
    } | null;
    allergies?: Array<{ agent: string; symptom?: string }>;
    ordered_drugs?: Array<{ name: string; strength?: string }>;
    xray_orders?: Array<{
      xn?: number;
      name: string;
      film_confirmed: boolean;
      result_status: 'normal' | 'abnormal' | 'unrecorded';
      examined_date?: string;
      examined_time?: string;
      staff?: string;
      doctor_name?: string;
    }>;
    cancelled_icd10_list?: Array<{
      code: string;
      normalized_code: string;
      name?: string;
    }>;
    all_alerts?: Array<{ type: string; severity: string; title: string; message: string; recommendation?: string }>;
  } | null;
  source_host: string;
  staff_name: string | null;
  computer_name: string | null;
  opened_at: string;
  acknowledged_at: string | null;
  acknowledged_by: string | null;
  created_at: string;
}

interface Props {
  ticket?: TicketData;
  error?: 'not_found' | 'expired';
  message?: string;
  isGuest?: boolean;
  guestUser?: string;
}

export default function AlertDetail({ ticket, error, message, isGuest, guestUser }: Props) {
  const [isAcking, setIsAcking] = useState(false);
  const [ackData, setAckData] = useState<{ at: string; by: string } | null>(
    ticket?.acknowledged_at
      ? { at: new Date(ticket.acknowledged_at).toLocaleString('th-TH'), by: ticket.acknowledged_by || '' }
      : null
  );

  const handleAcknowledge = async () => {
    if (!ticket) return;
    setIsAcking(true);
    try {
      const res = await fetch(`/settings/vn-script/view/${ticket.token}/ack`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
        },
      });
      const data = await res.json();
      if (data.ok) {
        setAckData({ at: data.acknowledged_at, by: data.acknowledged_by });
      }
    } catch (e) {
      // ignore
    } finally {
      setIsAcking(false);
    }
  };

  if (error || !ticket) {
    return (
      <div className="min-h-screen bg-slate-100 flex items-center justify-center p-4">
        <Head title="แจ้งเตือนหมดอายุหรือไม่พบข้อมูล" />
        <Card className="max-w-md w-full shadow-lg border-slate-200">
          <CardContent className="pt-6 text-center space-y-4">
            <div className="w-12 h-12 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center mx-auto">
              <Clock className="w-6 h-6" />
            </div>
            <div className="space-y-1">
              <h2 className="text-lg font-bold text-slate-800">
                {error === 'expired' ? 'ตั๋วแจ้งเตือนหมดอายุแล้ว' : 'ไม่พบข้อมูล'}
              </h2>
              <p className="text-xs text-slate-500 leading-relaxed">
                {message || 'ลิงก์นี้หมดอายุการใช้งานแล้ว เพื่อความปลอดภัยตามมาตรฐาน PDPA กรุณาสั่งตรวจสอบใหม่จากหน้าจอ HOSxP'}
              </p>
            </div>
            <div className="pt-2 flex justify-center gap-2">
              {!isGuest && (
                <Link href="/settings/vn-script">
                  <Button variant="outline" size="sm" className="text-xs gap-1.5">
                    <ArrowLeft className="w-3.5 h-3.5" />
                    กลับไปยังหน้า vn_script
                  </Button>
                </Link>
              )}
              <Button
                variant="default"
                size="sm"
                className="text-xs gap-1.5"
                onClick={() => window.close()}
              >
                <X className="w-3.5 h-3.5" />
                ปิดหน้าต่าง
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    );
  }

  const p = ticket.payload || {};

  return (
    <div className="min-h-screen bg-slate-50/70 py-8 px-4 sm:px-6 lg:px-8">
      <Head title={`รายละเอียดการแจ้งเตือน VN: ${ticket.vn}`} />

      <div className="max-w-4xl mx-auto space-y-6">
        {/* Top Bar with Hospital Brand and Actions */}
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <div className="w-8 h-8 rounded-lg bg-blue-600 text-white flex items-center justify-center font-bold text-sm shadow">
              SMH
            </div>
            <div>
              <div className="text-sm font-bold text-slate-900">โรงพยาบาลค่ายสุรสิงหนาท (SMH Alert)</div>
              <div className="text-[11px] text-slate-500">
                {isGuest ? `ผู้ใช้งาน HOSxP: ${guestUser || 'Guest'} (โหมดดูข้อมูลผู้ป่วย)` : 'ระบบแจ้งเตือนเชิงรุก HOSxP Deep Link Integration'}
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2">
            {!isGuest && (
              <Link href="/settings/vn-script">
                <Button variant="outline" size="sm" className="text-xs gap-1.5">
                  <ArrowLeft className="w-3.5 h-3.5" />
                  จัดการ vn_script
                </Button>
              </Link>
            )}
            <Button
              variant="secondary"
              size="sm"
              className="text-xs gap-1.5 border border-slate-200"
              onClick={() => {
                if (window.opener) {
                  window.close();
                } else {
                  window.close();
                }
              }}
            >
              <X className="w-3.5 h-3.5" />
              ปิดหน้าต่างนี้
            </Button>
          </div>
        </div>

        {/* Severity Banner */}
        <div
          className={`rounded-2xl p-6 text-white shadow-lg ${
            ticket.severity === 'danger'
              ? 'bg-gradient-to-r from-rose-600 to-red-700'
              : ticket.severity === 'warning'
              ? 'bg-gradient-to-r from-amber-600 to-orange-700'
              : 'bg-gradient-to-r from-blue-600 to-indigo-700'
          }`}
        >
          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div className="flex items-start gap-3">
              <div className="p-2.5 rounded-xl bg-white/20 backdrop-blur-md shrink-0">
                {ticket.severity === 'danger' ? (
                  <AlertCircle className="w-7 h-7" />
                ) : ticket.severity === 'warning' ? (
                  <AlertTriangle className="w-7 h-7" />
                ) : (
                  <Info className="w-7 h-7" />
                )}
              </div>
              <div className="space-y-1">
                <div className="inline-flex items-center gap-2 rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-semibold">
                  ระดับ: {ticket.severity.toUpperCase()} ALERT
                </div>
                <h1 className="text-xl sm:text-2xl font-bold tracking-tight">{ticket.title}</h1>
                <p className="text-xs sm:text-sm text-white/90 leading-relaxed max-w-2xl">{ticket.message}</p>
              </div>
            </div>

            {/* Acknowledge Button */}
            <div className="shrink-0">
              {ackData ? (
                <div className="bg-white/20 backdrop-blur-md rounded-xl p-3 text-center border border-white/20">
                  <div className="flex items-center justify-center gap-1.5 text-xs font-bold text-white">
                    <CheckCircle2 className="w-4 h-4 text-emerald-300" />
                    รับทราบข้อมูลแล้ว
                  </div>
                  <div className="text-[10px] text-white/80 mt-0.5">{ackData.at}</div>
                </div>
              ) : (
                <Button
                  onClick={handleAcknowledge}
                  disabled={isAcking}
                  className="bg-white text-slate-900 hover:bg-white/90 font-bold text-xs gap-1.5 shadow-md"
                >
                  <Check className="w-4 h-4 text-emerald-600" />
                  {isAcking ? 'กำลังบันทึก...' : 'กดรับทราบข้อมูล (Acknowledge)'}
                </Button>
              )}
            </div>
          </div>
        </div>

        {/* Patient & Visit Summary (PDPA Masked) */}
        {p.cancelled_icd10_list && p.cancelled_icd10_list.length > 0 && (
          <Card className="border-2 border-rose-600 bg-rose-50/70 shadow-md ring-4 ring-rose-500/40 animate-pulse">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-bold text-rose-800 flex items-center gap-2">
                <AlertCircle className="w-5 h-5 text-rose-600" />
                พบรหัสวินิจฉัยที่ถูกยกเลิก ({p.cancelled_icd10_list.map((c) => c.code).join(', ')})
              </CardTitle>
              <CardDescription className="text-xs font-semibold text-rose-700">
                รหัสนี้ไม่มีในระบบเรียกเก็บเงิน NHSO กรุณาตรวจสอบ พิจารณาใช้รหัสอื่น
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-1.5 text-xs">
              {p.cancelled_icd10_list.map((c, idx) => (
                <div key={idx} className="flex items-center justify-between p-2 rounded bg-white border border-rose-200">
                  <span className="font-mono font-bold text-rose-700">{c.code}</span>
                  <span className="text-slate-600">{c.name || '-'}</span>
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <Card className="border-slate-200 shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                <User className="w-3.5 h-3.5 text-blue-600" />
                ข้อมูลผู้ป่วย (PDPA Masked)
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-1.5 text-xs">
              <div className="font-bold text-slate-900 text-sm">{p.patient_name || '-'}</div>
              <div className="text-slate-500 flex items-center justify-between">
                <span>HN:</span> <span className="font-mono font-semibold text-slate-800">{ticket.hn || '-'}</span>
              </div>
              <div className="text-slate-500 flex items-center justify-between">
                <span>VN:</span> <span className="font-mono font-semibold text-slate-800">{ticket.vn}</span>
              </div>
            </CardContent>
          </Card>

          <Card className="border-slate-200 shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                <Calendar className="w-3.5 h-3.5 text-indigo-600" />
                สิทธิการรักษาและวันที่รับบริการ
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-1.5 text-xs">
              <div className="font-bold text-slate-900 truncate">{p.pttype_name || p.pttype || '-'}</div>
              <div className="text-slate-500 flex items-center justify-between">
                <span>วันที่มารับบริการ:</span> <span className="font-mono text-slate-800">{p.vstdate || '-'}</span>
              </div>
              <div className="text-slate-500 flex items-center justify-between">
                <span>ฐานข้อมูล:</span> <span className="font-mono text-slate-800">{ticket.source_host}</span>
              </div>
            </CardContent>
          </Card>

          <Card className="border-slate-200 shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-xs font-semibold text-slate-500 uppercase tracking-wider flex items-center gap-1.5">
                <Activity className="w-3.5 h-3.5 text-rose-600" />
                สัญญาณชีพ (Vital Signs)
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-1.5 text-xs">
              {p.vital_signs ? (
                <>
                  <div className="flex items-center justify-between">
                    <span className="text-slate-500">ความดัน (BP):</span>
                    <span className="font-mono font-bold text-slate-900">
                      {p.vital_signs.bps || '-'}/{p.vital_signs.bpd || '-'} mmHg
                    </span>
                  </div>
                  <div className="flex items-center justify-between">
                    <span className="text-slate-500">ชีพจร (PR):</span>
                    <span className="font-mono text-slate-800">{p.vital_signs.pulse || '-'} bpm</span>
                  </div>
                  <div className="flex items-center justify-between">
                    <span className="text-slate-500">อุณหภูมิ (Temp):</span>
                    <span className="font-mono text-slate-800">{p.vital_signs.temperature || '-'} °C</span>
                  </div>
                </>
              ) : (
                <div className="text-slate-400 py-2">ไม่มีข้อมูลคัดกรองในระบบ</div>
              )}
            </CardContent>
          </Card>
        </div>

        {/* Screening Quality Checklist (youant.net Quality Indicators) */}
        {p.quality_checklist && (
          <Card className="border-slate-200 shadow-sm overflow-hidden">
            <CardHeader className="bg-slate-50 border-b border-slate-100 pb-3">
              <div className="flex items-center justify-between">
                <div>
                  <CardTitle className="text-sm font-bold text-slate-900 flex items-center gap-2">
                    <ShieldCheck className="w-4 h-4 text-indigo-600" />
                    เกณฑ์คุณภาพการบันทึกซักประวัติและสิทธิ (Screening Quality Checklist)
                  </CardTitle>
                  <CardDescription className="text-xs">
                    ตรวจสอบจุดที่ต้องลงข้อมูลให้ครบถ้วนตามเกณฑ์คุณภาพโรงพยาบาล (HA / สปสช.)
                  </CardDescription>
                </div>
                <div className="text-right">
                  <span className="text-xs text-slate-500 font-medium mr-1.5">ความสมบูรณ์:</span>
                  <span className={`text-base font-bold ${
                    (p.quality_score ?? 0) >= 80 ? 'text-emerald-600' : (p.quality_score ?? 0) >= 50 ? 'text-amber-600' : 'text-rose-600'
                  }`}>
                    {p.quality_score ?? 0}%
                  </span>
                </div>
              </div>
            </CardHeader>
            <CardContent className="p-4 space-y-2">
              {p.quality_checklist.map((item, idx) => (
                <div
                  key={idx}
                  className={`p-2.5 rounded-lg border text-xs flex items-start gap-2.5 ${
                    item.passed
                      ? 'bg-emerald-50/50 border-emerald-200 text-emerald-900'
                      : 'bg-amber-50/50 border-amber-200 text-amber-900'
                  }`}
                >
                  <div className="mt-0.5">
                    {item.passed ? (
                      <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                    ) : (
                      <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0" />
                    )}
                  </div>
                  <div className="flex-1 space-y-0.5">
                    <div className="font-bold flex items-center justify-between">
                      <span>{item.name}</span>
                      <Badge
                        variant="outline"
                        className={`text-[10px] py-0 px-1.5 ${
                          item.passed
                            ? 'bg-emerald-100 text-emerald-800 border-emerald-300'
                            : 'bg-amber-100 text-amber-800 border-amber-300'
                        }`}
                      >
                        {item.passed ? 'บันทึกครบถ้วน' : 'ขาดข้อมูล'}
                      </Badge>
                    </div>
                    <p className="text-[11px] opacity-90 leading-relaxed">{item.detail}</p>
                  </div>
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        {/* Clinical Recommendations & Action Items */}
        {ticket.recommendation && (
          <Card className="border-blue-200 bg-blue-50/40 shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-bold text-blue-900 flex items-center gap-2">
                <ShieldAlert className="w-4 h-4 text-blue-600" />
                คำแนะนำและแนวทางปฏิบัติทางคลินิก (Clinical Guidance)
              </CardTitle>
            </CardHeader>
            <CardContent>
              <p className="text-xs sm:text-sm text-blue-900 leading-relaxed font-medium">
                {ticket.recommendation}
              </p>
            </CardContent>
          </Card>
        )}

        {/* X-Ray & Radiology Status Section if present */}
        {p.xray_orders && p.xray_orders.length > 0 && (
          <Card className="border-amber-200 bg-amber-50/30 shadow-sm overflow-hidden">
            <CardHeader className="bg-amber-50/60 border-b border-amber-100 pb-3">
              <CardTitle className="text-sm font-bold text-slate-900 flex items-center gap-2">
                <FileText className="w-4 h-4 text-amber-600" />
                สถานะการตรวจ X-Ray และการลงผลอ่านฟิลม์ ({p.xray_orders.length} รายการ)
              </CardTitle>
              <CardDescription className="text-xs">
                ตรวจสอบรายการที่ห้องรังสียืนยันล้างฟิลม์แล้ว และสถานะการบันทึกผล (ปกติ/ผิดปกติ)
              </CardDescription>
            </CardHeader>
            <CardContent className="p-4 space-y-2">
              {p.xray_orders.map((xr, idx) => (
                <div
                  key={idx}
                  className={`p-3 rounded-lg border text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2 ${
                    xr.film_confirmed && xr.result_status === 'unrecorded'
                      ? 'bg-rose-50 border-rose-300 text-rose-900'
                      : xr.result_status === 'normal'
                      ? 'bg-emerald-50/60 border-emerald-200 text-emerald-900'
                      : xr.result_status === 'abnormal'
                      ? 'bg-amber-50 border-amber-300 text-amber-900'
                      : 'bg-white border-slate-200 text-slate-800'
                  }`}
                >
                  <div className="space-y-1">
                    <div className="font-bold text-sm flex items-center gap-2">
                      <span>{xr.name}</span>
                      {xr.xn && <span className="text-[11px] font-mono text-slate-500">(XN: {xr.xn})</span>}
                    </div>
                    <div className="text-[11px] text-slate-600 flex flex-wrap items-center gap-x-3 gap-y-1">
                      <span>
                        สถานะฟิลม์:{' '}
                        <strong className={xr.film_confirmed ? 'text-blue-700' : 'text-slate-500'}>
                          {xr.film_confirmed ? 'ห้องรังสียืนยันล้างฟิลม์แล้ว' : 'รอดำเนินการ/ล้างฟิลม์'}
                        </strong>
                      </span>
                      {xr.examined_date && (
                        <span>
                          วันที่ตรวจ: {xr.examined_date} {xr.examined_time ? `(${xr.examined_time})` : ''}
                        </span>
                      )}
                      {xr.staff && <span>จนท.รังสี: {xr.staff}</span>}
                    </div>
                  </div>

                  <div className="shrink-0">
                    {xr.result_status === 'unrecorded' ? (
                      <Badge variant="destructive" className="text-xs font-bold gap-1">
                        <AlertTriangle className="w-3.5 h-3.5" />
                        ยังไม่ได้ลงผล (ปกติ/ผิดปกติ)
                      </Badge>
                    ) : xr.result_status === 'normal' ? (
                      <Badge className="bg-emerald-600 hover:bg-emerald-600 text-white text-xs gap-1">
                        <CheckCircle2 className="w-3.5 h-3.5" />
                        ผลตรวจ: ปกติ (Normal)
                      </Badge>
                    ) : (
                      <Badge className="bg-amber-600 hover:bg-amber-600 text-white text-xs gap-1">
                        <AlertCircle className="w-3.5 h-3.5" />
                        ผลตรวจ: ผิดปกติ (Abnormal)
                      </Badge>
                    )}
                  </div>
                </div>
              ))}
            </CardContent>
          </Card>
        )}

        {/* Drug Allergy Section if present */}
        {p.allergies && p.allergies.length > 0 && (
          <Card className="border-rose-200 bg-rose-50/40 shadow-sm">
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-bold text-rose-900 flex items-center gap-2">
                <Pill className="w-4 h-4 text-rose-600" />
                ประวัติการแพ้ยาของผู้ป่วย ({p.allergies.length} รายการ)
              </CardTitle>
            </CardHeader>
            <CardContent>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                {p.allergies.map((a, i) => (
                  <div key={i} className="p-2.5 rounded-lg bg-white border border-rose-200 text-xs">
                    <div className="font-bold text-rose-700">{a.agent}</div>
                    {a.symptom && <div className="text-slate-500 text-[11px] mt-0.5">อาการ: {a.symptom}</div>}
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        )}
      </div>
    </div>
  );
}
