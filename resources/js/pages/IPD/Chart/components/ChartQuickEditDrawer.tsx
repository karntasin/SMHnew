import React, { useEffect, useState } from 'react';
import { ExternalLink, Loader2, Save, X } from 'lucide-react';
import { VoiceTextarea, VoiceTextInput } from '@/components/voice';
import DoctorPicker, { DoctorItem } from '@/pages/IPD/AdmissionNote/components/DoctorPicker';
import DoctorVoicePermissionBar from '@/pages/IPD/components/DoctorVoicePermissionBar';
import {
    ChartAdmissionNoteRecord,
    ChartDischargeSummaryRecord,
    ChartInpatientSummaryRecord,
    ChartRevisionItem,
    getCsrfHeaders,
} from './ipdChartHelpers';

export type QuickEditTarget =
    | { type: 'admission_note'; record: ChartAdmissionNoteRecord }
    | { type: 'inpatient_summary'; record: ChartInpatientSummaryRecord }
    | { type: 'discharge_summary'; record: ChartDischargeSummaryRecord };

interface ChartQuickEditDrawerProps {
    open: boolean;
    target: QuickEditTarget | null;
    doctors: DoctorItem[];
    onClose: () => void;
    onSaved: (payload: {
        form_type: 'admission_note' | 'inpatient_summary' | 'discharge_summary';
        record: ChartAdmissionNoteRecord | ChartInpatientSummaryRecord | ChartDischargeSummaryRecord;
        revision?: ChartRevisionItem | null;
    }) => void;
}

export default function ChartQuickEditDrawer({
    open,
    target,
    doctors,
    onClose,
    onSaved,
}: ChartQuickEditDrawerProps) {
    const [formData, setFormData] = useState<Record<string, any>>({});
    const [changeSummary, setChangeSummary] = useState('');
    const [saving, setSaving] = useState(false);
    const [errorMsg, setErrorMsg] = useState<string | null>(null);

    useEffect(() => {
        if (!open || !target) return;
        setFormData({ ...(target.record.form_data || {}) });
        setChangeSummary('');
        setErrorMsg(null);
    }, [open, target]);

    if (!open || !target) return null;

    const isAdmission = target.type === 'admission_note';
    const isInpatient = target.type === 'inpatient_summary';
    const fullEditUrl = isAdmission
        ? `/ipd/admission-notes/${target.record.id}/edit`
        : isInpatient
        ? `/ipd/inpatient-summaries/${target.record.id}/edit`
        : `/ipd/discharge-summaries/${target.record.id}/edit`;

    const setField = (key: string, value: any) => {
        setFormData((prev) => ({ ...prev, [key]: value }));
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        setErrorMsg(null);

        try {
            const endpoint = isAdmission
                ? `/ipd/admission-notes/${target.record.id}`
                : isInpatient
                ? `/ipd/inpatient-summaries/${target.record.id}`
                : `/ipd/discharge-summaries/${target.record.id}`;

            const payload = isAdmission
                ? {
                      hn: formData.hn || target.record.hn,
                      an: formData.an || target.record.an,
                      patient_name: formData.patient_name || target.record.patient_name,
                      admit_date: formData.admit_date || target.record.admit_date,
                      doctor_name: formData.doctor_name || '',
                      doctor_license: formData.doctor_license || '',
                      provisional_diagnosis: formData.provisional_diagnosis || '',
                      chief_complaint: formData.chief_complaint || '',
                      form_data: formData,
                      change_summary: changeSummary.trim() || undefined,
                  }
                : isInpatient
                ? {
                      hn: formData.hn || target.record.hn,
                      an: formData.an || target.record.an,
                      patient_name: formData.patient_name || target.record.patient_name,
                      admit_date: formData.admit_date || target.record.admit_date,
                      dc_date: formData.dc_date || (target.record as ChartInpatientSummaryRecord).dc_date,
                      ward: formData.ward_name || target.record.ward,
                      department: formData.department || '',
                      doctor_name: formData.attending_physician || formData.doctor_name || '',
                      doctor_license: formData.doctor_license || '',
                      principal_diagnosis: formData.principal_diagnosis || '',
                      form_data: formData,
                      change_summary: changeSummary.trim() || undefined,
                  }
                : {
                      hn: formData.hn || target.record.hn,
                      an: formData.an || target.record.an,
                      patient_name: formData.patient_name || target.record.patient_name,
                      admit_date: formData.admit_date || target.record.admit_date,
                      dc_date: formData.dc_date || (target.record as ChartDischargeSummaryRecord).dc_date,
                      doctor_name: formData.doctor_name || '',
                      doctor_license: formData.doctor_license || '',
                      final_diag: formData.final_diag || '',
                      cause_of_admission: formData.cause_of_admission || '',
                      form_data: formData,
                      change_summary: changeSummary.trim() || undefined,
                  };

            const res = await fetch(endpoint, {
                method: 'PUT',
                headers: getCsrfHeaders(),
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'ไม่สามารถบันทึกการแก้ไขได้');
            }

            const updatedRecord = isAdmission ? json.note : json.summary;
            onSaved({
                form_type: target.type,
                record: updatedRecord,
                revision: json.revision || null,
            });
            onClose();
        } catch (err: any) {
            setErrorMsg(err?.message || 'เกิดข้อผิดพลาดระหว่างบันทึกข้อมูล');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="fixed inset-0 z-50 flex justify-end bg-slate-950/55 backdrop-blur-xs print:hidden">
            <div className="flex h-full w-full max-w-2xl flex-col bg-white shadow-2xl">
                {/* Drawer Header */}
                <div className="flex items-center justify-between border-b border-slate-200 bg-slate-900 px-5 py-4 text-white">
                    <div>
                        <div className="flex items-center gap-2">
                            <span
                                className={`rounded px-2 py-0.5 text-[11px] font-bold ${
                                    isAdmission
                                        ? 'bg-emerald-500 text-white'
                                        : isInpatient
                                        ? 'bg-blue-500 text-white'
                                        : 'bg-teal-500 text-white'
                                }`}
                            >
                                {isAdmission
                                    ? 'Admission Note'
                                    : isInpatient
                                    ? 'Admit Summary'
                                    : 'Discharge Summary'}
                            </span>
                            <span className="font-mono text-xs text-slate-300">
                                AN: {target.record.an || '-'}
                            </span>
                        </div>
                        <h3 className="mt-1 text-base font-bold">
                            แก้ไขข้อมูลจากแฟ้มประวัติ: {target.record.patient_name}
                        </h3>
                    </div>
                    <div className="flex items-center gap-2">
                        <a
                            href={fullEditUrl}
                            className="inline-flex items-center gap-1 rounded-lg border border-slate-700 bg-slate-800 px-2.5 py-1.5 text-xs font-medium text-slate-200 hover:bg-slate-700"
                        >
                            <span>เปิดหน้าแก้ไขเต็ม</span>
                            <ExternalLink className="h-3.5 w-3.5" />
                        </a>
                        <button
                            type="button"
                            onClick={onClose}
                            className="rounded-lg p-1.5 text-slate-300 hover:bg-slate-800 hover:text-white"
                        >
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                </div>

                {/* Form Content */}
                <form onSubmit={handleSubmit} className="flex flex-1 flex-col overflow-hidden">
                    <div className="flex-1 space-y-4 overflow-y-auto p-5">
                        <DoctorVoicePermissionBar compact />

                        {errorMsg && (
                            <div className="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                                {errorMsg}
                            </div>
                        )}

                        {/* Doctor Picker */}
                        <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
                            <DoctorPicker
                                doctors={doctors}
                                selectedDoctorName={formData.doctor_name || ''}
                                selectedLicense={formData.doctor_license || ''}
                                onSelect={(d) => {
                                    setFormData((prev) => ({
                                        ...prev,
                                        doctor_name: d.name,
                                        doctor_license: d.licenseno,
                                    }));
                                }}
                            />
                        </div>

                        {isAdmission ? (
                            <>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        อาการสำคัญ (Chief Complaint)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.chief_complaint || ''}
                                        onChange={(val) => setField('chief_complaint', val)}
                                        rows={2}
                                        placeholder="ระบุหรือพูดอาการสำคัญ..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        ประวัติปัจจุบัน (Present Illness)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.present_illness || ''}
                                        onChange={(val) => setField('present_illness', val)}
                                        rows={4}
                                        placeholder="ระบุหรือพูดประวัติปัจจุบัน..."
                                    />
                                </div>
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label className="mb-1 block text-xs font-semibold text-slate-700">
                                            รายการปัญหา (Problem List)
                                        </label>
                                        <VoiceTextarea
                                            value={formData.problem_list || ''}
                                            onChange={(val) => setField('problem_list', val)}
                                            rows={3}
                                            placeholder="Problem List..."
                                        />
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-xs font-semibold text-slate-700">
                                            การวินิจฉัยเบื้องต้น (Provisional Diagnosis)
                                        </label>
                                        <VoiceTextarea
                                            value={formData.provisional_diagnosis || ''}
                                            onChange={(val) => setField('provisional_diagnosis', val)}
                                            rows={3}
                                            placeholder="Provisional Diagnosis..."
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        ผลตรวจทางห้องปฏิบัติการ (Labs / Investigations)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.labs_text || ''}
                                        onChange={(val) => setField('labs_text', val)}
                                        rows={3}
                                        placeholder="Labs / Imaging..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        แผนการรักษา (Plan of Management)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.plan_of_management || ''}
                                        onChange={(val) => setField('plan_of_management', val)}
                                        rows={4}
                                        placeholder="แผนการดูแลและรักษา..."
                                    />
                                </div>
                            </>
                        ) : (
                            <>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Cause of Admission (สาเหตุที่รับไว้รักษา)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.cause_of_admission || ''}
                                        onChange={(val) => setField('cause_of_admission', val)}
                                        rows={2}
                                        placeholder="Cause of Admission..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Final Diagnosis (การวินิจฉัยสุดท้าย)
                                    </label>
                                    <VoiceTextarea
                                        value={formData.final_diag || ''}
                                        onChange={(val) => setField('final_diag', val)}
                                        rows={3}
                                        placeholder="Final Diagnosis..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Investigation / Lab & Imaging
                                    </label>
                                    <VoiceTextarea
                                        value={formData.investigation || ''}
                                        onChange={(val) => setField('investigation', val)}
                                        rows={3}
                                        placeholder="ผลตรวจทางห้องปฏิบัติการ..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Treatment / Course in Hospital
                                    </label>
                                    <VoiceTextarea
                                        value={formData.treatment || ''}
                                        onChange={(val) => setField('treatment', val)}
                                        rows={4}
                                        placeholder="สรุปการรักษาและหัตถการ..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Result / Outcome
                                    </label>
                                    <VoiceTextarea
                                        value={formData.result || ''}
                                        onChange={(val) => setField('result', val)}
                                        rows={2}
                                        placeholder="ผลการรักษา..."
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-semibold text-slate-700">
                                        Home Medication / Follow-up Plan
                                    </label>
                                    <VoiceTextarea
                                        value={formData.home_medication || ''}
                                        onChange={(val) => setField('home_medication', val)}
                                        rows={3}
                                        placeholder="ยากลับบ้านและคำแนะนำการนัด..."
                                    />
                                </div>
                            </>
                        )}

                        <div className="rounded-xl border border-amber-200 bg-amber-50/60 p-3">
                            <label className="mb-1 block text-xs font-semibold text-amber-900">
                                หมายเหตุการแก้ไขรอบนี้ (บันทึกเข้า Revision History)
                            </label>
                            <VoiceTextInput
                                value={changeSummary}
                                onChange={setChangeSummary}
                                placeholder="เช่น เพิ่มเติมผลการวินิจฉัยและปรับแผนการรักษา (ถ้าไม่กรอก ระบบจะสรุปหัวข้อที่แก้ให้อัตโนมัติ)"
                            />
                        </div>
                    </div>

                    {/* Footer Actions */}
                    <div className="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <span className="text-[11px] text-slate-500">
                            ทุกการบันทึกจะสร้างเวอร์ชันใหม่ในประวัติการแก้ไขอัตโนมัติ
                        </span>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            >
                                ยกเลิก
                            </button>
                            <button
                                type="submit"
                                disabled={saving}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50"
                            >
                                {saving ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <Save className="h-4 w-4" />
                                )}
                                <span>บันทึกและอัปเดตแฟ้มประวัติ</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
}
