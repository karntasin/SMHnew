import React, { useState } from 'react';
import { router, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Plus,
    Search,
    User,
    Calendar,
    ArrowRight,
    Loader2,
    Layers,
    FileText,
    Activity,
    CheckCircle2,
    AlertCircle,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName, maskCid } from '@/lib/pii';
import { QualityPage, Panel, qualityInput } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import axios from '@/lib/axios';

interface Patient {
    hn: string;
    cid?: string;
    name?: string;
    pname?: string;
    fname?: string;
    lname?: string;
    birthday?: string;
    birthdate_thai?: string;
    age?: number;
    age_text?: string;
    sex?: string;
    bloodgrp?: string;
    drugallergy?: string;
    full_address?: string;
    informaddr?: string;
}

interface Visit {
    vn: string;
    an?: string | null;
    vstdate: string;
    vsttime?: string;
    dchdate?: string | null;
    department?: string;
    ward_name?: string;
    doctor_name?: string;
    pdx?: string;
    is_ipd?: boolean;
}

export default function Mra2Create() {
    const [searchTerm, setSearchTerm] = useState('');
    const [searching, setSearching] = useState(false);
    const [candidates, setCandidates] = useState<Patient[]>([]);
    const [patient, setPatient] = useState<Patient | null>(null);
    const [visits, setVisits] = useState<Visit[]>([]);
    const [selectedVisit, setSelectedVisit] = useState<Visit | null>(null);
    const [auditTarget, setAuditTarget] = useState<'internal' | 'rta' | 'nhso' | 'ha'>('internal');
    const [errorMsg, setErrorMsg] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    const handleSearch = async (e: React.FormEvent) => {
        e.preventDefault();
        const trimmed = searchTerm.trim();
        if (!trimmed) return;

        setSearching(true);
        setErrorMsg(null);
        setCandidates([]);
        setPatient(null);
        setVisits([]);
        setSelectedVisit(null);

        try {
            const res = await axios.get(route('mra2.search-patient'), {
                params: { search: trimmed, limit: 25 },
            });
            if (res.data.patient) {
                setPatient(res.data.patient);
                setVisits(res.data.recent_visits || []);
                setCandidates([]);
                if (res.data.recent_visits && res.data.recent_visits.length > 0) {
                    setSelectedVisit(res.data.recent_visits[0]);
                }
            } else if (res.data.multiple && res.data.patients && res.data.patients.length > 0) {
                setCandidates(res.data.patients);
                setPatient(null);
                setVisits([]);
            } else {
                setErrorMsg('ไม่พบข้อมูลผู้ป่วยสำหรับคำค้นหานี้');
            }
        } catch (err: any) {
            setErrorMsg(err.response?.data?.error || 'เกิดข้อผิดพลาดในการค้นหาผู้ป่วยจาก HOSxP');
        } finally {
            setSearching(false);
        }
    };

    const handleSelectCandidate = async (p: Patient) => {
        setSearching(true);
        setErrorMsg(null);
        setCandidates([]);
        setPatient(p);
        setVisits([]);
        setSelectedVisit(null);

        try {
            const res = await axios.get(route('mra2.search-patient'), {
                params: { hn: p.hn, limit: 25 },
            });
            if (res.data.patient) {
                setPatient(res.data.patient);
                setVisits(res.data.recent_visits || []);
                if (res.data.recent_visits && res.data.recent_visits.length > 0) {
                    setSelectedVisit(res.data.recent_visits[0]);
                }
            }
        } catch (err: any) {
            setErrorMsg(err.response?.data?.error || 'เกิดข้อผิดพลาดในการดึงข้อมูลการรับบริการ');
        } finally {
            setSearching(false);
        }
    };

    const handleStartAudit = () => {
        if (!patient || !selectedVisit) return;
        setSubmitting(true);

        const isIpd = Boolean(selectedVisit.an || selectedVisit.is_ipd);
        router.post(
            route('mra2.store'),
            {
                hn: patient.hn,
                vn: selectedVisit.vn,
                an: selectedVisit.an || null,
                audit_type: isIpd ? 'ipd' : 'opd',
                audit_target: auditTarget,
            },
            {
                onFinish: () => setSubmitting(false),
            }
        );
    };

    const patientDisplayName = patient
        ? patient.name || `${patient.pname || ''}${patient.fname || ''} ${patient.lname || ''}`
        : '';

    return (
        <QualityPage
            tone="emerald"
            icon={Plus}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="เริ่มตรวจเวชระเบียนใหม่ (MRA 2)"
            subtitle="ค้นหาผู้ป่วยจากระบบ HOSxP และเลือกประวัติการรับบริการเพื่อเปิดแฟ้มตรวจประเมิน"
            breadcrumbs={mra2Breadcrumbs({ title: 'เริ่มตรวจใหม่', href: route('mra2.create') })}
            subNav={<Mra2SubNav active="mra2.create" />}
        >
            <div className="max-w-4xl mx-auto space-y-6">
                {/* Search Bar Panel */}
                <Panel title="ค้นหาเวชระเบียนผู้ป่วยจากระบบ HOSxP">
                    <div className="p-5">
                        <form onSubmit={handleSearch} className="flex gap-2">
                            <div className="relative flex-1">
                                <Search className="absolute left-3.5 top-3 h-4 w-4 text-slate-400" />
                                <input
                                    type="text"
                                    placeholder="ค้นหาด้วยเลข HN, เลขบัตรประชาชน (CID) หรือชื่อ-นามสกุล (เช่น กานต์)..."
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    className={cn(qualityInput, 'pl-10 h-10 text-sm')}
                                    autoFocus
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={searching || !searchTerm.trim()}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white h-10 px-6 gap-1.5"
                            >
                                {searching ? <Loader2 className="w-4 h-4 animate-spin" /> : <Search className="w-4 h-4" />}
                                ค้นหา
                            </Button>
                        </form>

                        {/* Or Quick Queue Link */}
                        <div className="mt-3 flex items-center justify-between text-xs text-slate-500 pt-2 border-t">
                            <span>หรือเลือกเคสจากรายการผู้ป่วยที่จำหน่ายล่าสุด</span>
                            <Link
                                href={route('mra2.queue')}
                                className="text-emerald-700 hover:text-emerald-800 font-semibold inline-flex items-center gap-1"
                            >
                                <Layers className="w-3.5 h-3.5" />
                                ไปที่คิวตรวจ HOSxP อัตโนมัติ &rarr;
                            </Link>
                        </div>

                        {errorMsg && (
                            <div className="mt-4 p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-lg flex items-center gap-2">
                                <AlertCircle className="w-4 h-4 flex-shrink-0" />
                                {errorMsg}
                            </div>
                        )}
                    </div>
                </Panel>

                {/* Candidate Patients List (When multiple found) */}
                {candidates.length > 0 && (
                    <Panel
                        title={`ผลการค้นหา (${candidates.length} รายการ)`}
                        description="พบผู้ป่วยที่มีชื่อหรือข้อมูลตรงกับคำค้นหา โปรดคลิกเลือกผู้ป่วยที่ต้องการตรวจประเมิน"
                    >
                        <div className="p-4 space-y-2">
                            {candidates.map((c) => {
                                const cName = c.name || `${c.pname || ''}${c.fname || ''} ${c.lname || ''}`;
                                return (
                                    <div
                                        key={c.hn}
                                        onClick={() => handleSelectCandidate(c)}
                                        className="flex flex-col sm:flex-row sm:items-center justify-between p-3.5 rounded-xl border border-slate-200/80 hover:border-emerald-400 hover:bg-emerald-50/40 transition-all cursor-pointer gap-3 bg-white"
                                    >
                                        <div className="flex items-center gap-3">
                                            <div className="w-10 h-10 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-sm shrink-0">
                                                <User className="w-5 h-5" />
                                            </div>
                                            <div>
                                                <div className="text-sm font-bold text-slate-900">
                                                    {maskPatientName(cName)}
                                                </div>
                                                <div className="text-xs text-slate-500 font-mono flex flex-wrap gap-x-3 gap-y-0.5 mt-0.5">
                                                    <span>HN: <strong className="text-slate-800">{c.hn}</strong></span>
                                                    {c.cid && <span>CID: {maskCid(c.cid)}</span>}
                                                    {c.age_text && <span>อายุ: {c.age_text}</span>}
                                                    {c.sex && <span>เพศ: {c.sex === '1' ? 'ชาย' : c.sex === '2' ? 'หญิง' : c.sex}</span>}
                                                </div>
                                                {c.full_address && (
                                                    <div className="text-[11px] text-slate-400 truncate max-w-md mt-0.5">
                                                        ที่อยู่: {c.full_address}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                        <Button
                                            size="sm"
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                handleSelectCandidate(c);
                                            }}
                                            className="bg-emerald-600 hover:bg-emerald-700 text-white shrink-0 gap-1 text-xs"
                                        >
                                            เลือกเคสนี้
                                            <ArrowRight className="w-3.5 h-3.5" />
                                        </Button>
                                    </div>
                                );
                            })}
                        </div>
                    </Panel>
                )}

                {/* Patient Information Preview */}
                {patient && (
                    <Panel title="ข้อมูลผู้ป่วย">
                        <div className="p-5 space-y-5">
                            <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between p-4 bg-slate-50 rounded-xl border gap-3">
                                <div className="flex items-center gap-3">
                                    <div className="w-12 h-12 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-lg">
                                        <User className="w-6 h-6" />
                                    </div>
                                    <div>
                                        <div className="text-base font-bold text-slate-900">
                                            {maskPatientName(patientDisplayName)}
                                        </div>
                                        <div className="text-xs text-slate-500 font-mono mt-0.5">
                                            HN: <span className="font-bold text-slate-800">{patient.hn}</span>
                                            {patient.cid && (
                                                <span className="ml-3">CID: {maskCid(patient.cid)}</span>
                                            )}
                                            {patient.birthday && (
                                                <span className="ml-3">วันเกิด: {patient.birthday}</span>
                                            )}
                                        </div>
                                    </div>
                                </div>
                                <div className="text-xs text-slate-600 bg-white px-3 py-1.5 rounded-lg border">
                                    หมู่เลือด: <span className="font-bold text-slate-800">{patient.bloodgrp || 'ไม่ระบุ'}</span>
                                    {patient.drugallergy && (
                                        <div className="text-rose-600 font-medium mt-0.5 truncate max-w-xs">
                                            แพ้ยา: {patient.drugallergy}
                                        </div>
                                    )}
                                </div>
                            </div>

                            {/* Select Visit */}
                            <div>
                                <label className="block text-xs font-bold text-slate-700 mb-2">
                                    เลือกครั้งที่รับบริการที่ต้องการตรวจประเมิน (Visit / Admission):
                                </label>
                                {visits.length === 0 ? (
                                    <div className="p-4 bg-slate-50 rounded-lg text-xs text-slate-500 text-center">
                                        ไม่พบประวัติการรับบริการในระบบ
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-1 gap-2 max-h-72 overflow-y-auto pr-1">
                                        {visits.map((v) => {
                                            const isSelected = selectedVisit?.vn === v.vn;
                                            const isIpd = Boolean(v.an || v.is_ipd);
                                            return (
                                                <div
                                                    key={v.vn}
                                                    onClick={() => setSelectedVisit(v)}
                                                    className={cn(
                                                        'p-3 rounded-lg border text-xs cursor-pointer transition-all flex items-center justify-between',
                                                        isSelected
                                                            ? 'border-emerald-600 bg-emerald-50/70 shadow-sm ring-1 ring-emerald-600'
                                                            : 'hover:bg-slate-50 border-slate-200'
                                                    )}
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <span
                                                            className={cn(
                                                                'text-[10px] font-bold px-2 py-0.5 rounded uppercase',
                                                                isIpd
                                                                    ? 'bg-purple-100 text-purple-800'
                                                                    : 'bg-blue-100 text-blue-800'
                                                            )}
                                                        >
                                                            {isIpd ? 'IPD (ผู้ป่วยใน)' : 'OPD (ผู้ป่วยนอก)'}
                                                        </span>
                                                        <div>
                                                            <div className="font-bold text-slate-800 font-mono">
                                                                {isIpd && v.an ? `AN: ${v.an} • ` : ''}VN: {v.vn}
                                                            </div>
                                                            <div className="text-slate-500 text-[11px] mt-0.5">
                                                                วันที่: {v.vstdate}{' '}
                                                                {v.dchdate ? `จำหน่าย: ${v.dchdate}` : ''} •{' '}
                                                                {v.ward_name || v.department || 'ไม่ระบุแผนก'}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div className="text-right">
                                                        <div className="text-slate-600 text-[11px]">
                                                            {v.doctor_name || '-'}
                                                        </div>
                                                        {v.pdx && (
                                                            <div className="font-mono text-emerald-700 font-semibold text-[10px]">
                                                                PDX: {v.pdx}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>

                            {/* Target standard */}
                            <div className="pt-2 border-t flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <span className="text-xs font-medium text-slate-600">เป้าหมายการตรวจ:</span>
                                    <select
                                        value={auditTarget}
                                        onChange={(e: any) => setAuditTarget(e.target.value)}
                                        className="text-xs border rounded-lg px-2.5 py-1.5 bg-white text-slate-700"
                                    >
                                        <option value="internal">ประเมินภายใน รพ. (Internal)</option>
                                        <option value="ha">เกณฑ์มาตรฐาน สรพ. (HA)</option>
                                        <option value="rta">เกณฑ์ รพ.กองทัพบก (RTA)</option>
                                        <option value="nhso">เกณฑ์ สปสช. (NHSO)</option>
                                    </select>
                                </div>

                                <Button
                                    type="button"
                                    disabled={!selectedVisit || submitting}
                                    onClick={handleStartAudit}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white gap-2 px-6"
                                >
                                    {submitting ? (
                                        <Loader2 className="w-4 h-4 animate-spin" />
                                    ) : (
                                        <ArrowRight className="w-4 h-4" />
                                    )}
                                    เริ่มตรวจเวชระเบียนเคสนี้
                                </Button>
                            </div>
                        </div>
                    </Panel>
                )}
            </div>
        </QualityPage>
    );
}
