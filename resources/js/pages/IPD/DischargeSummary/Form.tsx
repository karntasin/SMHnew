import React, { useState, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import {
  Printer,
  Save,
  RotateCcw,
  Search,
  Sparkles,
  ArrowLeft,
  FileCheck2,
  CheckCircle2,
  AlertCircle,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { VoiceTextarea } from '@/components/voice';
import PrintableDischargeA4, { DischargeSummaryFormData } from './components/PrintableDischargeA4';
import HosxpPatientPicker, { AdmissionItem } from '../AdmissionNote/components/HosxpPatientPicker';
import DoctorPicker, { DoctorItem } from '../AdmissionNote/components/DoctorPicker';
import DoctorVoicePermissionBar from '../components/DoctorVoicePermissionBar';
import { hospitalLogoUrl } from '@/lib/hospital';

interface FormProps {
  initialData?: Partial<DischargeSummaryFormData> | null;
  recentAdmissions?: AdmissionItem[];
  doctors?: DoctorItem[];
  summary?: any;
  isEdit?: boolean;
}

const defaultFormData: DischargeSummaryFormData = {
  hospital_name: 'โรงพยาบาลค่ายสุรสิงหนาท',
  hn: '',
  an: '',
  vn: '',
  patient_name: '',
  age: '',
  gender: '',
  affiliation: '',
  ward: '',
  pttype: '',
  admit_date: '',
  admit_time: '',
  dc_date: '',
  dc_time: '',
  dc_status: '',
  dc_type: '',
  cause_of_admission: '',
  final_diag: '',
  investigation: '',
  treatment: '',
  result: '',
  rehabilitation_empowerment: '',
  home_medication: '',
  doctor_name: '',
  doctor_license: '',
};

export default function Form({
  initialData,
  recentAdmissions = [],
  doctors = [],
  summary,
  isEdit = false,
}: FormProps) {
  const [formData, setFormData] = useState<DischargeSummaryFormData>(() =>
    initialData ? { ...defaultFormData, ...initialData } : defaultFormData
  );
  const [initialSnapshot, setInitialSnapshot] = useState<string>(() => JSON.stringify(formData));
  const [saving, setSaving] = useState(false);
  const [hosxpPickerOpen, setHosxpPickerOpen] = useState(false);
  const [saveSuccessMsg, setSaveSuccessMsg] = useState<string | null>(null);

  const isFormModified = JSON.stringify(formData) !== initialSnapshot;

  useEffect(() => {
    const handleBeforeUnload = (e: BeforeUnloadEvent) => {
      if (isFormModified) {
        e.preventDefault();
        e.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', handleBeforeUnload);
    return () => window.removeEventListener('beforeunload', handleBeforeUnload);
  }, [isFormModified]);

  const handleGoBack = () => {
    if (isFormModified) {
      const ok = window.confirm(
        'คุณมีข้อมูลที่กำลังกรอกหรือยังไม่ได้บันทึก ต้องการออกจากหน้านี้หรือไม่?\n(หากกดยืนยัน ข้อมูลที่ยังไม่ได้บันทึกจะสูญหาย)'
      );
      if (!ok) return;
    }
    if (window.history.length > 1) {
      window.history.back();
    } else {
      router.get('/ipd/discharge-summaries');
    }
  };

  const handleNavigate = (url: string, targetName: string) => {
    if (isFormModified) {
      const ok = window.confirm(`คุณมีข้อมูลที่ยังไม่ได้บันทึก ต้องการไปยังหน้า "${targetName}" หรือไม่?`);
      if (!ok) return;
    }
    router.get(url);
  };

  const updateField = <K extends keyof DischargeSummaryFormData>(
    field: K,
    value: DischargeSummaryFormData[K]
  ) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
  };

  const appendTextLine = (field: 'investigation' | 'treatment' | 'result' | 'rehabilitation_empowerment' | 'home_medication', line: string) => {
    setFormData((prev) => ({
      ...prev,
      [field]: prev[field].trim() === '' ? line : `${prev[field]}\n${line}`,
    }));
  };

  const insertLabTemplate = (type: string) => {
    const templates: Record<string, string> = {
      CBC: 'CBC : Hb 13.5 g/dL, Hct 40.5%, WBC 8.2 x10³/µL, Plt 245 x10³/µL',
      Renal: 'BUN / Cr : BUN 14.0 mg/dL, Cr 0.90 mg/dL, eGFR 95 mL/min/1.73m²',
      Lyte: 'Electrolytes : Na 139, K 4.0, Cl 102, CO2 24 mmol/L',
      LFT: 'LFT : TB 0.7, DB 0.2, AST 28, ALT 31, ALP 68, Alb 4.2',
      UA: 'UA : Clear, SpGr 1.015, pH 6.0, Protein neg, Sugar neg, WBC 0-1/HPF',
      CXR: 'CXR : Normal heart size, clear both lungs, no infiltration',
      EKG: 'EKG 12 leads : Normal Sinus Rhythm (NSR), no ST-T change',
    };
    if (templates[type]) {
      appendTextLine('investigation', templates[type]);
    }
  };

  const loadExampleData = () => {
    setFormData({
      hospital_name: 'โรงพยาบาลค่ายสุรสิงหนาท',
      hn: '690004193',
      an: '690000451',
      vn: '',
      patient_name: 'พลทหารสรวิชญ์ หลาวทอง',
      age: '21',
      gender: 'ชาย',
      affiliation: 'ร.12 พัน.2 รอ.',
      ward: 'อายุรกรรมชาย',
      pttype: 'สิทธิข้าราชการ / ทหารกองประจำการ',
      admit_date: '22/11/2569',
      admit_time: '14:20',
      dc_date: '26/11/2569',
      dc_time: '10:30',
      dc_status: 'Improved',
      dc_type: 'With Approval',
      cause_of_admission: 'ไข้สูง อ่อนเพลีย ปวดกล้ามเนื้อ คลื่นไส้ 2 วันก่อนมาโรงพยาบาล หลังฝึกภาคสนาม',
      final_diag: `Principal Dx: [A90] Dengue fever without warning signs
Comorbidity: Mild dehydration with hypokalemia (resolved)`,
      investigation: `CBC : Hb 14.2 g/dL, Hct 43%, WBC 3.4 x10³/µL (L 48%), Plt 118 x10³/µL → F/U Plt 165 x10³/µL
Dengue NS1 Ag : Positive | IgM/IgG : Negative
Electrolytes : Na 137, K 3.3 mmol/L (re-checked K 3.9 mmol/L), BUN 12, Cr 0.88 mg/dL`,
      treatment: `• Admit ward, IV hydration (5%D/N/2 1,000 mL + KCl 20 mEq IV drip)
• Symptomatic & supportive care: Paracetamol 500 mg prn for fever, ORS
• Monitor V/S, I/O, and daily CBC / Platelet count until recovery phase`,
      result: 'Improved — ไข้ลงดี รับประทานอาหารได้ ไม่มีเลือดออกผิดปกติ เกล็ดเลือดเพิ่มขึ้นเป็นปกติ แพทย์อนุญาตให้กลับบ้าน',
      rehabilitation_empowerment: `• แนะนำการดื่มน้ำและเกลือแร่ให้เพียงพอ พักผ่อนอย่างน้อย 1–2 สัปดาห์ หลีกเลี่ยงการฝึกหนักชั่วคราว
• แนะนำการสังเกตอาการผิดปกติที่ต้องรีบกลับมาพบแพทย์ เช่น ไข้ซ้ำ เลือดออกตามไรฟัน/อาเจียนเป็นเลือด ปวดท้องรุนแรง
• นัดตรวจติดตามอาการและ CBC ซ้ำที่ห้องตรวจโรคผู้ป่วยนอกในอีก 1 สัปดาห์`,
      home_medication: `• Paracetamol 500 mg tab — จำนวน 20 เม็ด (รับประทานครั้งละ 1 เม็ด ทุก 4–6 ชั่วโมง เวลาปวดหรือมีไข้)
• ORS ผงเกลือแร่ — จำนวน 5 ซอง (ละลายน้ำดื่มจิบตลอดวัน)
• Vitamin B complex tab — จำนวน 30 เม็ด (รับประทานครั้งละ 1 เม็ด วันละ 3 ครั้ง หลังอาหาร)`,
      doctor_name: 'นายแพทย์ธนายุต จันชุม',
      doctor_license: '77367',
    });
  };

  const handleSaveToDatabase = async () => {
    if (!formData.hn || !formData.patient_name) {
      alert('กรุณาระบุข้อมูลผู้ป่วยและ HN ก่อนบันทึก');
      return;
    }

    setSaving(true);
    setSaveSuccessMsg(null);

    const payload = {
      hn: formData.hn,
      an: formData.an || null,
      vn: formData.vn || null,
      patient_name: formData.patient_name,
      age: formData.age || null,
      gender: formData.gender || null,
      affiliation: formData.affiliation || null,
      ward: formData.ward || null,
      pttype: formData.pttype || null,
      admit_date: formData.admit_date || null,
      admit_time: formData.admit_time || null,
      dc_date: formData.dc_date || null,
      dc_time: formData.dc_time || null,
      dc_status: formData.dc_status || null,
      dc_type: formData.dc_type || null,
      hospital_name: formData.hospital_name || 'โรงพยาบาลค่ายสุรสิงหนาท',
      form_data: formData,
      doctor_name: formData.doctor_name || null,
      doctor_license: formData.doctor_license || null,
      status: 'completed',
    };

    try {
      if (isEdit && summary?.id) {
        await axios.put(`/ipd/discharge-summaries/${summary.id}`, payload);
        setSaveSuccessMsg('อัปเดต Discharge Summary สำเร็จ');
      } else {
        await axios.post('/ipd/discharge-summaries', payload);
        setSaveSuccessMsg('บันทึก Discharge Summary ใหม่สำเร็จ');
      }
      setInitialSnapshot(JSON.stringify(formData));
      setTimeout(() => setSaveSuccessMsg(null), 4000);
    } catch (err: any) {
      alert('เกิดข้อผิดพลาดในการบันทึก: ' + (err.response?.data?.message || err.message));
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <Head title="ระบบจัดทำและพิมพ์แบบบันทึกสรุปการจำหน่าย (Discharge Summary)" />

      <div className="h-screen flex flex-col overflow-hidden bg-slate-900 text-slate-100 font-sans print:h-auto print:overflow-visible print:bg-white print:block">
        {/* Top Navbar */}
        <header className="bg-slate-900 border-b border-slate-800 px-4 py-2 flex items-center justify-between shrink-0 no-print print:hidden">
          <div className="flex items-center space-x-2 sm:space-x-3">
            <Button
              type="button"
              variant="ghost"
              size="sm"
              onClick={handleGoBack}
              className="text-slate-200 hover:text-white hover:bg-slate-800 text-xs px-2.5 font-medium flex items-center gap-1.5"
            >
              <ArrowLeft className="w-4 h-4" />
              <span>ย้อนกลับ</span>
            </Button>

            <div className="h-4 w-px bg-slate-700" />

            <div className="hidden md:flex items-center space-x-1.5 text-xs text-slate-400">
              <button
                type="button"
                onClick={() => handleNavigate('/ipd', 'Doctor IPD')}
                className="hover:text-slate-200 hover:underline cursor-pointer"
              >
                Doctor IPD
              </button>
              <span>/</span>
              <button
                type="button"
                onClick={() => handleNavigate('/ipd/discharge-summaries', 'ประวัติ Discharge Summary')}
                className="hover:text-slate-200 hover:underline cursor-pointer"
              >
                ประวัติ Discharge Summary
              </button>
            </div>

            <div className="h-4 w-px bg-slate-700 hidden md:block" />

            <div className="bg-emerald-600 p-1.5 rounded text-white font-bold text-xs flex items-center space-x-1">
              <FileCheck2 className="w-4 h-4" />
              <span>DISCHARGE SUMMARY</span>
            </div>
            <h1 className="text-xs sm:text-sm font-semibold tracking-wide text-white">
              {isEdit ? 'แก้ไขแบบบันทึกสรุปการจำหน่าย' : 'แบบบันทึกสรุปการจำหน่ายผู้ป่วยใน'}
            </h1>
          </div>

          <div className="flex items-center space-x-2">
            {saveSuccessMsg && (
              <span className="text-xs text-emerald-400 font-medium flex items-center mr-2 animate-pulse">
                <CheckCircle2 className="w-4 h-4 mr-1" />
                {saveSuccessMsg}
              </span>
            )}

            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setHosxpPickerOpen(true)}
              className="bg-teal-600 hover:bg-teal-500 text-white border-teal-500 text-xs font-medium rounded shadow transition"
            >
              <Search className="w-3.5 h-3.5 mr-1.5" />
              ดึงข้อมูลจาก HOSxP
            </Button>

            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={loadExampleData}
              className="bg-slate-700 hover:bg-slate-600 text-slate-200 border-slate-600 text-xs font-medium rounded transition"
            >
              <Sparkles className="w-3.5 h-3.5 mr-1" />
              เคสตัวอย่าง
            </Button>

            <Button
              type="button"
              variant="outline"
              size="sm"
              onClick={() => setFormData(defaultFormData)}
              className="bg-rose-900/40 hover:bg-rose-800 text-rose-200 border-rose-800/60 text-xs font-medium rounded transition"
            >
              <RotateCcw className="w-3.5 h-3.5 mr-1" />
              ล้างฟอร์ม
            </Button>

            <Button
              type="button"
              size="sm"
              disabled={saving}
              onClick={handleSaveToDatabase}
              className="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold rounded shadow transition"
            >
              <Save className="w-3.5 h-3.5 mr-1.5" />
              {saving ? 'กำลังบันทึก...' : isEdit ? 'อัปเดตข้อมูล' : 'บันทึกข้อมูล (Save)'}
            </Button>

            <Button
              type="button"
              size="sm"
              onClick={() => window.print()}
              className="bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold rounded shadow flex items-center space-x-1.5 transition"
            >
              <Printer className="w-3.5 h-3.5" />
              <span>สั่งพิมพ์ / PDF</span>
            </Button>
          </div>
        </header>

        {/* Workspace Split View */}
        <div className="flex-1 flex overflow-hidden print:block print:overflow-visible">
          {/* Left Column: Form Editor */}
          <aside className="w-[560px] lg:w-[620px] xl:w-[680px] shrink-0 bg-slate-100 border-r border-slate-300 overflow-y-auto p-4 space-y-4 no-print print:hidden text-slate-800 text-xs">
            <DoctorVoicePermissionBar compact />

            <div className="bg-emerald-50 border-l-4 border-emerald-600 p-2.5 rounded text-emerald-950 text-xs leading-relaxed flex items-start space-x-2">
              <AlertCircle className="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" />
              <span>
                กรอกข้อมูล Discharge Summary ด้านซ้าย หน้าพรีวิว A4 ด้านขวาจะอัปเดตแบบเรียลไทม์ พร้อมดึง Final Dx, Lab, หัตถการ และ Home Medication จาก HOSxP ได้ทันที
              </span>
            </div>

            {/* 1. ข้อมูลผู้ป่วยและวันจำหน่าย */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <div className="flex items-center space-x-2">
                  <img
                    src={hospitalLogoUrl()}
                    alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท"
                    className="w-6 h-6 object-contain shrink-0 rounded"
                  />
                  <span>1. ข้อมูลผู้ป่วยและวันที่รับไว้ / จำหน่าย</span>
                </div>
                <span className="text-xs text-slate-500 font-normal">Header & Dates</span>
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-1">ชื่อโรงพยาบาล</label>
                <Input
                  value={formData.hospital_name}
                  onChange={(e) => updateField('hospital_name', e.target.value)}
                  className="bg-white text-xs"
                />
              </div>

              <div className="grid grid-cols-12 gap-2.5">
                <div className="col-span-6">
                  <label className="font-medium text-slate-700 block mb-1">ชื่อ-สกุล ผู้ป่วย</label>
                  <Input
                    value={formData.patient_name}
                    onChange={(e) => updateField('patient_name', e.target.value)}
                    placeholder="เช่น พลทหารสรวิชญ์ หลาวทอง"
                    className="bg-white font-medium text-xs"
                  />
                </div>
                <div className="col-span-3">
                  <label className="font-medium text-slate-700 block mb-1">HN</label>
                  <Input
                    value={formData.hn}
                    onChange={(e) => updateField('hn', e.target.value)}
                    className="bg-white text-center font-bold text-xs"
                  />
                </div>
                <div className="col-span-3">
                  <label className="font-medium text-slate-700 block mb-1">AN</label>
                  <Input
                    value={formData.an}
                    onChange={(e) => updateField('an', e.target.value)}
                    className="bg-white text-center text-xs"
                  />
                </div>
              </div>

              <div className="grid grid-cols-12 gap-2.5">
                <div className="col-span-2">
                  <label className="font-medium text-slate-700 block mb-1">อายุ (ปี)</label>
                  <Input
                    value={formData.age}
                    onChange={(e) => updateField('age', e.target.value)}
                    className="bg-white text-center text-xs"
                  />
                </div>
                <div className="col-span-2">
                  <label className="font-medium text-slate-700 block mb-1">เพศ</label>
                  <Input
                    value={formData.gender}
                    onChange={(e) => updateField('gender', e.target.value)}
                    className="bg-white text-center text-xs"
                  />
                </div>
                <div className="col-span-8">
                  <label className="font-medium text-slate-700 block mb-1">สังกัด (ดึงจาก HOSxP / ระบุเพิ่มเติม)</label>
                  <Input
                    value={formData.affiliation}
                    onChange={(e) => updateField('affiliation', e.target.value)}
                    placeholder="เช่น ร.12 พัน.2 รอ."
                    className="bg-white text-xs"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="font-medium text-slate-700 block mb-1">หอผู้ป่วย</label>
                  <Input
                    value={formData.ward}
                    onChange={(e) => updateField('ward', e.target.value)}
                    placeholder="เช่น อายุรกรรมชาย"
                    className="bg-white text-xs"
                  />
                </div>
                <div>
                  <label className="font-medium text-slate-700 block mb-1">สิทธิการรักษา</label>
                  <Input
                    value={formData.pttype}
                    onChange={(e) => updateField('pttype', e.target.value)}
                    placeholder="เช่น สิทธิจ่ายตรง, บัตรทอง"
                    className="bg-white text-xs"
                  />
                </div>
              </div>

              <div className="grid grid-cols-4 gap-2 pt-1 border-t">
                <div>
                  <label className="font-medium text-slate-700 block mb-1">ADMIT DATE</label>
                  <Input
                    value={formData.admit_date}
                    onChange={(e) => updateField('admit_date', e.target.value)}
                    placeholder="22/11/2569"
                    className="bg-white text-xs"
                  />
                </div>
                <div>
                  <label className="font-medium text-slate-700 block mb-1">เวลา Admit</label>
                  <Input
                    value={formData.admit_time}
                    onChange={(e) => updateField('admit_time', e.target.value)}
                    placeholder="14:20"
                    className="bg-white text-xs"
                  />
                </div>
                <div>
                  <label className="font-medium text-slate-700 block mb-1">D/C DATE</label>
                  <Input
                    value={formData.dc_date}
                    onChange={(e) => updateField('dc_date', e.target.value)}
                    placeholder="26/11/2569"
                    className="bg-white text-xs font-semibold border-emerald-300"
                  />
                </div>
                <div>
                  <label className="font-medium text-slate-700 block mb-1">เวลา D/C</label>
                  <Input
                    value={formData.dc_time}
                    onChange={(e) => updateField('dc_time', e.target.value)}
                    placeholder="10:30"
                    className="bg-white text-xs"
                  />
                </div>
              </div>
            </div>

            {/* 2. CAUSE OF ADMISSION & FINALDIAG */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-2.5">
              <div className="font-bold text-slate-900 border-b pb-1 text-sm">
                2. CAUSE OF ADMISSION & FINALDIAG
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-0.5">
                  CAUSE OF ADMISSION (สาเหตุที่รับไว้รักษาในโรงพยาบาล)
                </label>
                <VoiceTextarea
                  rows={2}
                  value={formData.cause_of_admission}
                  onChange={(val) => updateField('cause_of_admission', val)}
                  placeholder="ระบุอาการสำคัญและสาเหตุหลักในการรับ Admit (พิมพ์หรือพูดด้วยเสียง)..."
                  className="bg-white text-xs"
                />
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-0.5">
                  FINALDIAG (การวินิจฉัยโรคขั้นสุดท้าย — Principal Dx / Comorbidity / Complication)
                </label>
                <VoiceTextarea
                  rows={3}
                  value={formData.final_diag}
                  onChange={(val) => updateField('final_diag', val)}
                  placeholder="Principal Dx: ..."
                  className="bg-white text-xs font-medium"
                />
              </div>
            </div>

            {/* 3. INVESTIGATION */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-2.5">
              <div className="font-bold text-slate-900 border-b pb-1 text-sm flex items-center justify-between">
                <span>3. INVESTIGATION (ผลตรวจทางห้องปฏิบัติการ / รังสีวินิจฉัย)</span>
              </div>
              <div className="flex flex-wrap gap-1.5">
                {['CBC', 'Renal', 'Lyte', 'LFT', 'UA', 'CXR', 'EKG'].map((t) => (
                  <button
                    key={t}
                    type="button"
                    onClick={() => insertLabTemplate(t)}
                    className="px-2 py-0.5 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-[11px] font-medium transition"
                  >
                    + {t}
                  </button>
                ))}
              </div>
              <VoiceTextarea
                rows={4}
                value={formData.investigation}
                onChange={(val) => updateField('investigation', val)}
                placeholder="ผลการตรวจ Lab, X-ray, EKG หรือการตรวจพิเศษสำคัญ..."
                className="bg-white font-mono text-xs"
              />
            </div>

            {/* 4. TREATMENT */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-2.5">
              <div className="font-bold text-slate-900 border-b pb-1 text-sm">
                4. TREATMENT (การรักษา / หัตถการที่ได้รับระหว่างอยู่โรงพยาบาล)
              </div>
              <div className="flex flex-wrap gap-1.5">
                {[
                  '• IV hydration & Electrolyte correction',
                  '• Empirical Antibiotic therapy',
                  '• Symptomatic & supportive care',
                  '• Operation / Procedure: ',
                ].map((tpl) => (
                  <button
                    key={tpl}
                    type="button"
                    onClick={() => appendTextLine('treatment', tpl)}
                    className="px-2 py-0.5 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-[11px] font-medium transition"
                  >
                    + {tpl.replace('• ', '')}
                  </button>
                ))}
              </div>
              <VoiceTextarea
                rows={4}
                value={formData.treatment}
                onChange={(val) => updateField('treatment', val)}
                placeholder="สรุปการรักษา ยาสำคัญ และหัตถการระหว่าง Admit..."
                className="bg-white text-xs"
              />
            </div>

            {/* 5. RESULT & REHABILITATION AND EMPOWERMENT */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-2.5">
              <div className="font-bold text-slate-900 border-b pb-1 text-sm">
                5. RESULT & REHABILITATION AND EMPOWERMENT
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-1">
                  RESULT (ผลการรักษาและสภาพผู้ป่วยขณะจำหน่าย)
                </label>
                <div className="flex flex-wrap gap-1.5 mb-1.5">
                  {[
                    'Improved — อาการดีขึ้น แพทย์อนุญาตให้กลับบ้าน',
                    'Complete Recovery — หายปกติ',
                    'Not Improved — อาการไม่ดีขึ้น / ขอกลับ',
                    'Referred — ส่งต่อโรงพยาบาลเครือข่าย',
                  ].map((preset) => (
                    <button
                      key={preset}
                      type="button"
                      onClick={() => updateField('result', preset)}
                      className="px-2 py-0.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 rounded text-[11px] font-medium transition"
                    >
                      {preset.split(' — ')[0]}
                    </button>
                  ))}
                </div>
                <VoiceTextarea
                  rows={2}
                  value={formData.result}
                  onChange={(val) => updateField('result', val)}
                  placeholder="ระบุผลการรักษาเมื่อจำหน่าย..."
                  className="bg-white text-xs"
                />
              </div>

              <div className="grid grid-cols-2 gap-2">
                <div>
                  <label className="font-medium text-slate-700 block mb-0.5">สถานะจำหน่าย (D/C Status)</label>
                  <Input
                    value={formData.dc_status}
                    onChange={(e) => updateField('dc_status', e.target.value)}
                    placeholder="เช่น Improved"
                    className="bg-white text-xs"
                  />
                </div>
                <div>
                  <label className="font-medium text-slate-700 block mb-0.5">ประเภทจำหน่าย (D/C Type)</label>
                  <Input
                    value={formData.dc_type}
                    onChange={(e) => updateField('dc_type', e.target.value)}
                    placeholder="เช่น With Approval"
                    className="bg-white text-xs"
                  />
                </div>
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-1">
                  REHABILITATION AND EMPOWERMENT (การฟื้นฟูสภาพและคำแนะนำก่อนกลับบ้าน)
                </label>
                <div className="flex flex-wrap gap-1.5 mb-1.5">
                  {[
                    '• แนะนำการรับประทานยาต่อเนื่องสม่ำเสมอ ไม่หยุดยาเอง',
                    '• แนะนำการสังเกตอาการผิดปกติที่ต้องรีบมาพบแพทย์ก่อนนัด',
                    '• นัดตรวจติดตามอาการ (F/U) ที่ OPD ตามใบนัด',
                    '• แนะนำการพักฟื้น/กายภาพบำบัด และงดกิจกรรมหนักชั่วคราว',
                  ].map((tpl) => (
                    <button
                      key={tpl}
                      type="button"
                      onClick={() => appendTextLine('rehabilitation_empowerment', tpl)}
                      className="px-2 py-0.5 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-[11px] font-medium transition"
                    >
                      + {tpl.replace('• ', '').slice(0, 28)}...
                    </button>
                  ))}
                </div>
                <VoiceTextarea
                  rows={3}
                  value={formData.rehabilitation_empowerment}
                  onChange={(val) => updateField('rehabilitation_empowerment', val)}
                  placeholder="ระบุคำแนะนำการฟื้นฟูสภาพ การปฏิบัติตัว การสังเกตอาการ และวันนัดติดตาม..."
                  className="bg-white text-xs"
                />
              </div>
            </div>

            {/* 6. HOME MEDICATION & แพทย์ผู้รักษา */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-2.5">
              <div className="font-bold text-slate-900 border-b pb-1 text-sm">
                6. HOME MEDICATION & แพทย์ผู้รักษา
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-0.5">
                  HOME MEDICATION (ยากลับบ้าน — ดึงอัตโนมัติจาก HOSxP หรือพิมพ์เพิ่มเติม)
                </label>
                <VoiceTextarea
                  rows={4}
                  value={formData.home_medication}
                  onChange={(val) => updateField('home_medication', val)}
                  placeholder="• ชื่อยา ขนาด จำนวน และวิธีรับประทาน..."
                  className="bg-white text-xs"
                />
              </div>

              <div className="pt-2 border-t space-y-2">
                <DoctorPicker
                  doctors={doctors}
                  selectedDoctorName={formData.doctor_name}
                  selectedLicense={formData.doctor_license}
                  onSelect={({ name, licenseno }) => {
                    setFormData((prev) => ({
                      ...prev,
                      doctor_name: name,
                      doctor_license: licenseno,
                    }));
                  }}
                />

                <div className="grid grid-cols-2 gap-2 pt-1">
                  <div>
                    <label className="font-medium text-slate-700 block mb-0.5">ชื่อแพทย์ผู้รักษา (แก้ไขได้)</label>
                    <Input
                      value={formData.doctor_name}
                      onChange={(e) => updateField('doctor_name', e.target.value)}
                      placeholder="เช่น นพ.สมศักดิ์ สุขใจ"
                      className="bg-white text-xs font-medium"
                    />
                  </div>
                  <div>
                    <label className="font-medium text-slate-700 block mb-0.5">เลข ว. แพทย์ (แก้ไขได้)</label>
                    <Input
                      value={formData.doctor_license}
                      onChange={(e) => updateField('doctor_license', e.target.value)}
                      placeholder="เช่น 77367"
                      className="bg-white text-xs font-bold"
                    />
                  </div>
                </div>
              </div>
            </div>
          </aside>

          {/* Right Column: Live Printable Preview */}
          <main className="flex-1 bg-slate-700/90 overflow-y-auto p-4 sm:p-6 lg:p-8 flex justify-center print:block print:p-0 print:m-0 print:bg-white print:overflow-visible">
            <PrintableDischargeA4 data={formData} />
          </main>
        </div>
      </div>

      {/* Patient Picker Modal pointing to Discharge Summary prefill API */}
      <HosxpPatientPicker
        open={hosxpPickerOpen}
        onOpenChange={setHosxpPickerOpen}
        recentAdmissions={recentAdmissions}
        prefillEndpointPrefix="/ipd/api/discharge-summaries"
        defaultTab="discharged"
        title="ค้นหาและดึงข้อมูลผู้ป่วยสำหรับ Discharge Summary (HOSxP)"
        subtitle="เลือกผู้ป่วยในกำลัง Admit หรือจำหน่ายแล้ว เพื่อนำ Final Dx, Lab, หัตถการ และ Home Medication มาเติมฟอร์ม"
        onSelectPatient={(prefillData) => {
          setFormData((prev) => ({
            ...prev,
            ...prefillData,
          }));
        }}
      />
    </>
  );
}
