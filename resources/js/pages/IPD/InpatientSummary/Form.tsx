import React, { useState, useEffect, useRef } from 'react';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import {
  Printer,
  Save,
  RotateCcw,
  Search,
  Sparkles,
  ArrowLeft,
  FileSpreadsheet,
  CheckCircle2,
  AlertCircle,
  Plus,
  Trash2,
  Bed,
  Stethoscope,
  Clock,
  User,
  Heart,
  Baby,
  ZoomIn,
  ZoomOut,
  Maximize2,
  MoveHorizontal,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { VoiceTextarea, VoiceTextInput } from '@/components/voice';
import PrintableInpatientSummaryA4, {
  InpatientSummaryFormData,
  OperationItem,
} from './components/PrintableInpatientSummaryA4';
import HosxpPatientPicker, { AdmissionItem } from '../AdmissionNote/components/HosxpPatientPicker';
import DoctorPicker, { DoctorItem } from '../AdmissionNote/components/DoctorPicker';
import DoctorVoicePermissionBar from '../components/DoctorVoicePermissionBar';
import { hospitalLogoUrl } from '@/lib/hospital';

interface FormProps {
  initialData?: Partial<InpatientSummaryFormData> | null;
  recentAdmissions?: AdmissionItem[];
  doctors?: DoctorItem[];
  summary?: any;
  isEdit?: boolean;
}

const defaultFormData: InpatientSummaryFormData = {
  hospital_name: 'โรงพยาบาลค่ายสุรสิงหนาท',
  an: '',
  id_no: '',
  hn: '',
  vn: '',

  patient_name: '',
  patient_address: '',
  hometell: '',

  person_name: '',
  person_relation: '',
  person_address: '',
  person_tel: '',

  sex: 'ชาย',
  marry_status: 'โสด',
  occupation: 'ไม่ระบุ',
  ethnic_group: 'ไทย',
  nationality: 'ไทย',
  religion: 'พุทธ',

  dob: '',
  age_years: '',
  age_months: '',
  age_days: '',

  gravidity: '0',
  parity: '0',
  living_children: '0',
  condition_of_child: '',
  birthweight: '',

  ward_code: '',
  ward_name: '',
  department: '',
  admit_date: '',
  admit_time: '',
  dc_date: '',
  dc_time: '',
  length_of_stay: 1,
  pttype: '',

  principal_diagnosis: '',
  principal_icd: '',
  comorbidity: '',
  comorbidity_icd: '',
  complication: '',
  complication_icd: '',
  other_diagnosis: '',
  other_icd: '',
  external_cause: '',
  external_cause_icd: '',
  coder_name: '',

  operations: [],

  tracheostomy: false,
  respiratory_support: false,
  other_non_or: '',

  dc_status: '2',
  dc_type: '1',
  refer_hospital: '',

  attending_physician: '',
  doctor_license: '',
  approved_by: '',
};

export default function Form({
  initialData,
  recentAdmissions = [],
  doctors = [],
  summary,
  isEdit = false,
}: FormProps) {
  const [formData, setFormData] = useState<InpatientSummaryFormData>(() => {
    if (initialData) {
      return { ...defaultFormData, ...initialData };
    }
    return defaultFormData;
  });

  const [initialSnapshot, setInitialSnapshot] = useState<string>(() => JSON.stringify(formData));
  const [saving, setSaving] = useState(false);
  const [hosxpPickerOpen, setHosxpPickerOpen] = useState(false);
  const [saveSuccessMsg, setSaveSuccessMsg] = useState<string | null>(null);

  // Preview viewer controls state (Standard Doctor IPD Viewer)
  const previewContainerRef = useRef<HTMLDivElement>(null);
  const [previewFitMode, setPreviewFitMode] = useState<'page' | 'width' | 'custom'>('page');
  const [customZoom, setCustomZoom] = useState<number>(1);
  const [containerDims, setContainerDims] = useState<{ width: number; height: number }>({
    width: 700,
    height: 850,
  });

  useEffect(() => {
    const el = previewContainerRef.current;
    if (!el) return;

    const updateDims = () => {
      setContainerDims({
        width: el.clientWidth,
        height: el.clientHeight,
      });
    };

    updateDims();
    const observer = new ResizeObserver(updateDims);
    observer.observe(el);
    return () => observer.disconnect();
  }, []);

  // A4 dimensions in px at 96dpi: 210mm ≈ 794px, 297mm ≈ 1123px
  const A4_WIDTH_PX = 794;
  const A4_HEIGHT_PX = 1123;

  const computedScale = (() => {
    const availW = Math.max(containerDims.width - 40, 320);
    const availH = Math.max(containerDims.height - 90, 400);
    if (previewFitMode === 'page') {
      return Math.min(availW / A4_WIDTH_PX, availH / A4_HEIGHT_PX, 1.15);
    }
    if (previewFitMode === 'width') {
      return Math.min(availW / A4_WIDTH_PX, 1.35);
    }
    return customZoom;
  })();

  const handleZoomIn = () => {
    setPreviewFitMode('custom');
    setCustomZoom((prev) => Math.min(Number(((previewFitMode === 'custom' ? prev : computedScale) + 0.1).toFixed(2)), 1.5));
  };

  const handleZoomOut = () => {
    setPreviewFitMode('custom');
    setCustomZoom((prev) => Math.max(Number(((previewFitMode === 'custom' ? prev : computedScale) - 0.1).toFixed(2)), 0.4));
  };

  const handleResetZoom = () => {
    setPreviewFitMode('custom');
    setCustomZoom(1);
  };

  useEffect(() => {
    if (initialData) {
      setFormData((prev) => ({ ...prev, ...initialData }));
      setInitialSnapshot(JSON.stringify({ ...defaultFormData, ...initialData }));
    }
  }, [initialData]);

  const isFormDirty = () => JSON.stringify(formData) !== initialSnapshot;

  const handleGoBack = () => {
    if (isFormDirty()) {
      if (!confirm('คุณมีข้อมูลที่ยังไม่ได้บันทึก ต้องการออกจากหน้านี้หรือไม่?')) {
        return;
      }
    }
    if (window.history.length > 1) {
      window.history.back();
    } else {
      router.visit('/ipd/inpatient-summaries');
    }
  };

  const updateField = (field: keyof InpatientSummaryFormData, value: any) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
  };

  const addOperationRow = () => {
    setFormData((prev) => ({
      ...prev,
      operations: [
        ...(prev.operations || []),
        {
          procedure: '',
          date: prev.admit_date || '',
          time_in: '',
          time_out: '',
        },
      ],
    }));
  };

  const updateOperationRow = (index: number, field: keyof OperationItem, value: string) => {
    setFormData((prev) => {
      const ops = [...(prev.operations || [])];
      if (ops[index]) {
        ops[index] = { ...ops[index], [field]: value };
      }
      return { ...prev, operations: ops };
    });
  };

  const removeOperationRow = (index: number) => {
    setFormData((prev) => ({
      ...prev,
      operations: (prev.operations || []).filter((_, idx) => idx !== index),
    }));
  };

  const loadExampleData = () => {
    setFormData({
      hospital_name: 'โรงพยาบาลค่ายสุรสิงหนาท',
      an: '690000062',
      id_no: '1319901045865',
      hn: '690004193',
      vn: '690000062',

      patient_name: 'พลทหารสรวิชญ์ หลาวทอง',
      patient_address: '133 หมู่ 11 ต.ชุมเห็ด อ.เมืองบุรีรัมย์ จ.บุรีรัมย์',
      hometell: '0622564632',

      person_name: 'นางวรพรรณ ปูยะติ',
      person_relation: 'มารดา',
      person_address: '133 หมู่ 11 ต.ชุมเห็ด อ.เมืองบุรีรัมย์ จ.บุรีรัมย์',
      person_tel: '0956245994',

      sex: 'ชาย',
      marry_status: 'โสด',
      occupation: 'ทหารบก',
      ethnic_group: 'ไทย',
      nationality: 'ไทย',
      religion: 'พุทธ',

      dob: '01/09/2548',
      age_years: '21',
      age_months: '2',
      age_days: '26',

      gravidity: '0',
      parity: '0',
      living_children: '0',
      condition_of_child: '',
      birthweight: '',

      ward_code: '03',
      ward_name: 'ผู้ป่วยสามัญชาย',
      department: 'ศัลยกรรม',
      admit_date: '24/11/2569',
      admit_time: '17:00',
      dc_date: '',
      dc_time: '',
      length_of_stay: 3,
      pttype: 'พลทหารและทหารกองประจำการ',

      principal_diagnosis: 'Open wound of right lower leg, complicated by infection',
      principal_icd: 'S81.8',
      comorbidity: '',
      comorbidity_icd: '',
      complication: '',
      complication_icd: '',
      other_diagnosis: '',
      other_icd: '',
      external_cause: 'Wound dressing and monitoring',
      external_cause_icd: 'W49.9',
      coder_name: '',

      operations: [
        {
          procedure: 'Debridement and dressing of infected wound of lower leg',
          date: '24/11/2569',
          time_in: '18:07',
          time_out: '18:12',
        },
      ],

      tracheostomy: false,
      respiratory_support: false,
      other_non_or: 'Wound care at bedside daily',

      dc_status: '2',
      dc_type: '1',
      refer_hospital: '',

      attending_physician: 'ร.ท.หญิงชญาณิศ เจียสกุล',
      doctor_license: '77348',
      approved_by: '',
    });
  };

  const handlePatientSelect = async (patient: AdmissionItem) => {
    setHosxpPickerOpen(false);
    const identifier = patient.an || patient.vn || patient.hn;
    if (!identifier) return;

    try {
      const res = await axios.get('/api/ipd/inpatient-summaries/prefill', {
        params: { an_or_hn: identifier },
      });
      if (res.data && res.data.success && res.data.prefill) {
        setFormData((prev) => ({
          ...prev,
          ...res.data.prefill,
        }));
      }
    } catch {
      setFormData((prev) => ({
        ...prev,
        hn: patient.hn,
        an: patient.an || '',
        vn: patient.vn || '',
        patient_name: patient.patient_name,
        ward_name: patient.ward || '',
        admit_date: patient.admit_date || '',
        admit_time: patient.admit_time || '',
      }));
    }
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!formData.hn || !formData.patient_name) {
      alert('กรุณาระบุ HN และชื่อผู้ป่วย');
      return;
    }

    setSaving(true);
    setSaveSuccessMsg(null);

    const payload = {
      hn: formData.hn,
      an: formData.an || null,
      vn: formData.vn || null,
      patient_name: formData.patient_name,
      age: String(formData.age_years || 0),
      gender: formData.sex || null,
      ward: formData.ward_name || null,
      department: formData.department || null,
      pttype: formData.pttype || null,
      admit_date: formData.admit_date || null,
      admit_time: formData.admit_time || null,
      dc_date: formData.dc_date || null,
      dc_time: formData.dc_time || null,
      length_of_stay: Number(formData.length_of_stay) || 1,
      dc_status: formData.dc_status || null,
      dc_type: formData.dc_type || null,
      hospital_name: formData.hospital_name || 'โรงพยาบาลค่ายสุรสิงหนาท',
      form_data: formData,
      doctor_name: formData.attending_physician || null,
      doctor_license: formData.doctor_license || null,
      approved_by: formData.approved_by || null,
      coder_name: formData.coder_name || null,
      status: 'completed',
    };

    if (isEdit && summary?.id) {
      router.put(`/ipd/inpatient-summaries/${summary.id}`, payload, {
        onSuccess: () => {
          setSaving(false);
          setInitialSnapshot(JSON.stringify(formData));
          setSaveSuccessMsg('บันทึกการแก้ไขเรียบร้อยแล้ว');
          setTimeout(() => setSaveSuccessMsg(null), 3500);
        },
        onError: (err) => {
          setSaving(false);
          alert('เกิดข้อผิดพลาดในการบันทึก: ' + JSON.stringify(err));
        },
      });
    } else {
      router.post('/ipd/inpatient-summaries', payload, {
        onSuccess: () => {
          setSaving(false);
          setInitialSnapshot(JSON.stringify(formData));
        },
        onError: (err) => {
          setSaving(false);
          alert('เกิดข้อผิดพลาดในการบันทึก: ' + JSON.stringify(err));
        },
      });
    }
  };

  return (
    <>
      <Head title={`${isEdit ? 'แก้ไข' : 'สร้าง'} Admit Summary - ${formData.patient_name || 'ผู้ป่วยใหม่'}`} />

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
              title="ย้อนกลับไปหน้าก่อนหน้า"
            >
              <ArrowLeft className="w-4 h-4" />
              <span>ย้อนกลับ</span>
            </Button>

            <div className="h-4 w-px bg-slate-700" />

            <div className="hidden md:flex items-center space-x-1.5 text-xs text-slate-400">
              <button
                type="button"
                onClick={() => router.visit('/ipd')}
                className="hover:text-slate-200 hover:underline cursor-pointer"
              >
                Doctor IPD
              </button>
              <span>/</span>
              <button
                type="button"
                onClick={() => router.visit('/ipd/inpatient-summaries')}
                className="hover:text-slate-200 hover:underline cursor-pointer"
              >
                Admit Summary
              </button>
            </div>

            <div className="h-4 w-px bg-slate-700 hidden md:block" />

            <div className="bg-blue-600 p-1.5 rounded text-white font-bold text-xs flex items-center space-x-1">
              <FileSpreadsheet className="w-4 h-4" />
              <span>ADMIT SUMMARY</span>
            </div>
            <h1 className="text-xs sm:text-sm font-semibold tracking-wide text-white">
              {isEdit ? 'แก้ไขแบบบันทึก Admit Summary' : 'แบบบันทึกสรุปข้อมูลผู้ป่วยใน (Admit Summary)'}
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
              className="bg-sky-600 hover:bg-sky-500 text-white border-sky-500 text-xs font-medium rounded shadow transition"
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
              onClick={handleSubmit}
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

            <div className="bg-blue-50 border-l-4 border-blue-600 p-2.5 rounded text-blue-900 text-xs leading-relaxed flex items-start space-x-2">
              <AlertCircle className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
              <span>
                กรอกข้อมูลในฟอร์มด้านล่าง หน้าพรีวิวด้านขวาจะอัปเดตแบบเรียลไทม์ และจัดหน้าพิมพ์ A4 มาตรฐานกระทรวงสาธารณสุขครบถ้วน
              </span>
            </div>

            {/* 1. ข้อมูลผู้ป่วยแรกรับ และผู้ติดต่อ (Boxes 1-6) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <div className="flex items-center space-x-2">
                  <img
                    src={hospitalLogoUrl()}
                    alt="โลโก้โรงพยาบาลค่ายสุรสิงหนาท"
                    className="w-6 h-6 object-contain shrink-0 rounded"
                  />
                  <span>1. ข้อมูลผู้ป่วยและผู้ติดต่อ (Boxes 1 - 6)</span>
                </div>
                <span className="text-xs text-blue-600 font-semibold">Patient Profile</span>
              </div>

              <div>
                <label className="font-medium text-slate-700 block mb-1">ชื่อโรงพยาบาล</label>
                <Input
                  value={formData.hospital_name}
                  onChange={(e) => updateField('hospital_name', e.target.value)}
                  className="bg-white text-xs font-semibold"
                />
              </div>

              <div className="grid grid-cols-3 gap-2.5">
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">1. Admission No (AN)</label>
                  <Input
                    type="text"
                    value={formData.an}
                    onChange={(e) => updateField('an', e.target.value)}
                    placeholder="เช่น 690000062"
                    className="h-8 text-xs font-mono font-bold text-blue-700 bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">2. ID No (เลขบัตรประชาชน)</label>
                  <Input
                    type="text"
                    value={formData.id_no}
                    onChange={(e) => updateField('id_no', e.target.value)}
                    placeholder="13 หลัก"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">3. Hospital No (HN) *</label>
                  <Input
                    type="text"
                    required
                    value={formData.hn}
                    onChange={(e) => updateField('hn', e.target.value)}
                    placeholder="เช่น 690004193"
                    className="h-8 text-xs font-mono font-bold bg-white"
                  />
                </div>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">4. ชื่อ-สกุลผู้ป่วย *</label>
                  <VoiceTextInput
                    value={formData.patient_name}
                    onChange={(val) => updateField('patient_name', val)}
                    placeholder="ชื่อ นามสกุล"
                    className="h-8 text-xs font-bold bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">เบอร์โทรศัพท์ผู้ป่วย (Hometell)</label>
                  <Input
                    type="text"
                    value={formData.hometell}
                    onChange={(e) => updateField('hometell', e.target.value)}
                    placeholder="เช่น 0622564632"
                    className="h-8 text-xs bg-white"
                  />
                </div>
              </div>

              <div>
                <label className="font-semibold text-slate-700 block mb-1">5. ที่อยู่ผู้ป่วย (Patient Address)</label>
                <VoiceTextInput
                  value={formData.patient_address}
                  onChange={(val) => updateField('patient_address', val)}
                  placeholder="บ้านเลขที่ หมู่ ตำบล อำเภอ จังหวัด"
                  className="h-8 text-xs bg-white"
                />
              </div>

              {/* Informant (Box 6) */}
              <div className="pt-2 border-t border-slate-100 space-y-2">
                <span className="font-semibold text-slate-800 text-xs block text-blue-900">
                  6. บุคคลที่สามารถติดต่อได้ (Person to be notified)
                </span>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                  <div className="sm:col-span-2">
                    <label className="text-[11px] text-slate-600 block mb-0.5">ชื่อ-สกุล ผู้ติดต่อ</label>
                    <VoiceTextInput
                      value={formData.person_name}
                      onChange={(val) => updateField('person_name', val)}
                      placeholder="ชื่อผู้ติดต่อฉุกเฉิน"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">ความสัมพันธ์</label>
                    <Input
                      type="text"
                      value={formData.person_relation}
                      onChange={(e) => updateField('person_relation', e.target.value)}
                      placeholder="เช่น บิดา, มารดา, ภรรยา"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                </div>
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                  <div className="sm:col-span-2">
                    <label className="text-[11px] text-slate-600 block mb-0.5">ที่อยู่ผู้ติดต่อ</label>
                    <Input
                      type="text"
                      value={formData.person_address}
                      onChange={(e) => updateField('person_address', e.target.value)}
                      placeholder="ที่อยู่ผู้ติดต่อ"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">เบอร์โทรศัพท์</label>
                    <Input
                      type="text"
                      value={formData.person_tel}
                      onChange={(e) => updateField('person_tel', e.target.value)}
                      placeholder="เบอร์โทรผู้ติดต่อ"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                </div>
              </div>
            </div>

            {/* 2. ข้อมูลส่วนบุคคล & สูติกรรม (Boxes 7-17) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <span>2. ข้อมูลส่วนบุคคล & ประวัติสูติกรรม (Boxes 7 - 17)</span>
                <span className="text-xs text-slate-500 font-normal">Demographics</span>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">8. เพศ</label>
                  <div className="flex gap-1">
                    {['ชาย', 'หญิง'].map((s) => (
                      <button
                        key={s}
                        type="button"
                        onClick={() => updateField('sex', s)}
                        className={`flex-1 py-1 px-2 rounded text-xs font-semibold border ${
                          formData.sex === s
                            ? 'bg-blue-600 text-white border-blue-600'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                        }`}
                      >
                        {s}
                      </button>
                    ))}
                  </div>
                </div>

                <div>
                  <label className="font-semibold text-slate-700 block mb-1">9. สถานภาพ</label>
                  <select
                    value={formData.marry_status}
                    onChange={(e) => updateField('marry_status', e.target.value)}
                    className="h-8 w-full text-xs rounded border border-slate-300 bg-white px-2"
                  >
                    <option value="โสด">โสด</option>
                    <option value="สมรส">สมรส</option>
                    <option value="หม้าย">หม้าย</option>
                    <option value="หย่า">หย่า</option>
                    <option value="แยกกันอยู่">แยกกันอยู่</option>
                    <option value="สมณะ">สมณะ</option>
                  </select>
                </div>

                <div>
                  <label className="font-semibold text-slate-700 block mb-1">10. อาชีพ</label>
                  <Input
                    type="text"
                    value={formData.occupation}
                    onChange={(e) => updateField('occupation', e.target.value)}
                    placeholder="เช่น ทหารบก, ค้าขาย"
                    className="h-8 text-xs bg-white"
                  />
                </div>

                <div>
                  <label className="font-semibold text-slate-700 block mb-1">ศาสนา</label>
                  <Input
                    type="text"
                    value={formData.religion}
                    onChange={(e) => updateField('religion', e.target.value)}
                    placeholder="เช่น พุทธ, อิสลาม"
                    className="h-8 text-xs bg-white"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">11. วันเกิด (DOB)</label>
                  <Input
                    type="text"
                    value={formData.dob}
                    onChange={(e) => updateField('dob', e.target.value)}
                    placeholder="วว/ดด/ปปปป"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">12. อายุ (ปี)</label>
                  <Input
                    type="text"
                    value={formData.age_years}
                    onChange={(e) => updateField('age_years', e.target.value)}
                    placeholder="ปี"
                    className="h-8 text-xs font-bold bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">อายุ (เดือน)</label>
                  <Input
                    type="text"
                    value={formData.age_months}
                    onChange={(e) => updateField('age_months', e.target.value)}
                    placeholder="เดือน"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">อายุ (วัน)</label>
                  <Input
                    type="text"
                    value={formData.age_days}
                    onChange={(e) => updateField('age_days', e.target.value)}
                    placeholder="วัน"
                    className="h-8 text-xs bg-white"
                  />
                </div>
              </div>

              {/* Obstetric & Newborn Section */}
              <div className="pt-2 border-t border-slate-100 space-y-2">
                <span className="font-semibold text-slate-800 text-xs flex items-center gap-1.5 text-blue-900">
                  <Baby className="w-3.5 h-3.5 text-pink-600" />
                  <span>13 - 17. ประวัติสูติกรรมและเด็กแรกเกิด (Obstetric / Newborn)</span>
                </span>
                <div className="grid grid-cols-2 sm:grid-cols-5 gap-2">
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">13. Gravida (ครรภ์ที่)</label>
                    <Input
                      type="text"
                      value={formData.gravidity}
                      onChange={(e) => updateField('gravidity', e.target.value)}
                      placeholder="0"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">14. Parity (คลอด)</label>
                    <Input
                      type="text"
                      value={formData.parity}
                      onChange={(e) => updateField('parity', e.target.value)}
                      placeholder="0"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">15. Living (มีชีวิต)</label>
                    <Input
                      type="text"
                      value={formData.living_children}
                      onChange={(e) => updateField('living_children', e.target.value)}
                      placeholder="0"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">16. สภาพเด็ก</label>
                    <Input
                      type="text"
                      value={formData.condition_of_child}
                      onChange={(e) => updateField('condition_of_child', e.target.value)}
                      placeholder="เช่น มีชีวิต"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">17. นน.แรกเกิด (g)</label>
                    <Input
                      type="text"
                      value={formData.birthweight}
                      onChange={(e) => updateField('birthweight', e.target.value)}
                      placeholder="กรัม"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                </div>
              </div>
            </div>

            {/* 3. การรับเข้าและหอผู้ป่วย (Boxes 18-21) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <span>3. ข้อมูลการรับเข้าและหอผู้ป่วย (Boxes 18 - 21)</span>
                <span className="text-xs text-slate-500 font-normal">Admission Info</span>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">18. หอผู้ป่วย (Ward)</label>
                  <Input
                    type="text"
                    value={formData.ward_name}
                    onChange={(e) => updateField('ward_name', e.target.value)}
                    placeholder="เช่น 03 ผู้ป่วยสามัญชาย"
                    className="h-8 text-xs font-semibold bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">19. แผนก (Department)</label>
                  <Input
                    type="text"
                    value={formData.department}
                    onChange={(e) => updateField('department', e.target.value)}
                    placeholder="เช่น ศัลยกรรม, อายุรกรรม"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">สิทธิการรักษา (Pttype)</label>
                  <Input
                    type="text"
                    value={formData.pttype}
                    onChange={(e) => updateField('pttype', e.target.value)}
                    placeholder="เช่น จ่ายตรง กรมบัญชีกลาง"
                    className="h-8 text-xs bg-white"
                  />
                </div>
              </div>

              <div className="grid grid-cols-2 sm:grid-cols-5 gap-2">
                <div className="sm:col-span-2">
                  <label className="font-semibold text-slate-700 block mb-1">20. วันที่ Admit (วว/ดด/ปปปป)</label>
                  <Input
                    type="text"
                    value={formData.admit_date}
                    onChange={(e) => updateField('admit_date', e.target.value)}
                    placeholder="เช่น 24/11/2569"
                    className="h-8 text-xs font-mono font-semibold bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">เวลา Admit</label>
                  <Input
                    type="text"
                    value={formData.admit_time}
                    onChange={(e) => updateField('admit_time', e.target.value)}
                    placeholder="เช่น 17:00"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">วันที่ D/C</label>
                  <Input
                    type="text"
                    value={formData.dc_date}
                    onChange={(e) => updateField('dc_date', e.target.value)}
                    placeholder="วว/ดด/ปปปป"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
                <div>
                  <label className="font-semibold text-slate-700 block mb-1">21. วันนอน (LOS)</label>
                  <Input
                    type="number"
                    value={formData.length_of_stay || ''}
                    onChange={(e) => updateField('length_of_stay', e.target.value)}
                    placeholder="วัน"
                    className="h-8 text-xs font-bold text-blue-700 bg-white"
                  />
                </div>
              </div>
            </div>

            {/* 4. การวินิจฉัยโรค (Box 22) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <span>4. การวินิจฉัยโรค 5 ประเภท & Coder (Box 22)</span>
                <span className="text-xs text-blue-600 font-semibold">Diagnosis (ICD-10)</span>
              </div>

              {/* (1) Principal Diagnosis */}
              <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div className="sm:col-span-8">
                  <label className="font-semibold text-slate-800 block mb-1 flex items-center gap-1.5">
                    <span className="w-2 h-2 rounded-full bg-emerald-600"></span>
                    <span>(1) PRINCIPAL DIAGNOSIS (โรคหลัก) *</span>
                  </label>
                  <VoiceTextInput
                    value={formData.principal_diagnosis}
                    onChange={(val) => updateField('principal_diagnosis', val)}
                    placeholder="ชื่อโรคหลักที่รับรักษา"
                    className="h-8 text-xs font-bold bg-white"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="font-semibold text-slate-800 block mb-1">ICD-10 (Main)</label>
                  <Input
                    type="text"
                    value={formData.principal_icd}
                    onChange={(e) => updateField('principal_icd', e.target.value)}
                    placeholder="เช่น S81.8"
                    className="h-8 text-xs font-mono font-bold text-emerald-800 bg-white"
                  />
                </div>
              </div>

              {/* (2) Comorbidity */}
              <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div className="sm:col-span-8">
                  <label className="font-semibold text-slate-700 block mb-1">(2) COMORBIDITY (โรคร่วม)</label>
                  <VoiceTextInput
                    value={formData.comorbidity}
                    onChange={(val) => updateField('comorbidity', val)}
                    placeholder="เช่น Essential hypertension, DM type 2"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="font-semibold text-slate-700 block mb-1">ICD-10 (Comorbidity)</label>
                  <Input
                    type="text"
                    value={formData.comorbidity_icd}
                    onChange={(e) => updateField('comorbidity_icd', e.target.value)}
                    placeholder="เช่น I10"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
              </div>

              {/* (3) Complication */}
              <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div className="sm:col-span-8">
                  <label className="font-semibold text-slate-700 block mb-1">(3) COMPLICATION (โรคแทรกซ้อน)</label>
                  <VoiceTextInput
                    value={formData.complication}
                    onChange={(val) => updateField('complication', val)}
                    placeholder="โรคแทรกที่เกิดขึ้นระหว่างรักษา"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="font-semibold text-slate-700 block mb-1">ICD-10 (Complication)</label>
                  <Input
                    type="text"
                    value={formData.complication_icd}
                    onChange={(e) => updateField('complication_icd', e.target.value)}
                    placeholder="ICD-10"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
              </div>

              {/* (4) Other Diagnosis */}
              <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div className="sm:col-span-8">
                  <label className="font-semibold text-slate-700 block mb-1">(4) OTHER DIAGNOSIS (โรคอื่น ๆ)</label>
                  <VoiceTextInput
                    value={formData.other_diagnosis}
                    onChange={(val) => updateField('other_diagnosis', val)}
                    placeholder="การวินิจฉัยอื่น ๆ"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="font-semibold text-slate-700 block mb-1">ICD-10 (Other)</label>
                  <Input
                    type="text"
                    value={formData.other_icd}
                    onChange={(e) => updateField('other_icd', e.target.value)}
                    placeholder="ICD-10"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
              </div>

              {/* (5) External Cause */}
              <div className="grid grid-cols-1 sm:grid-cols-12 gap-2">
                <div className="sm:col-span-8">
                  <label className="font-semibold text-slate-700 block mb-1">(5) EXTERNAL CAUSE OF INJURY (สาเหตุภายนอก)</label>
                  <VoiceTextInput
                    value={formData.external_cause}
                    onChange={(val) => updateField('external_cause', val)}
                    placeholder="สาเหตุการบาดเจ็บ/พิษภายนอก"
                    className="h-8 text-xs bg-white"
                  />
                </div>
                <div className="sm:col-span-4">
                  <label className="font-semibold text-slate-700 block mb-1">ICD-10 (External Cause)</label>
                  <Input
                    type="text"
                    value={formData.external_cause_icd}
                    onChange={(e) => updateField('external_cause_icd', e.target.value)}
                    placeholder="เช่น W49.9"
                    className="h-8 text-xs font-mono bg-white"
                  />
                </div>
              </div>

              <div className="pt-2 border-t border-slate-100">
                <label className="font-semibold text-slate-700 block mb-1">ผู้ให้รหัสโรค (Diagnosis ICD Coding by Coder)</label>
                <Input
                  type="text"
                  value={formData.coder_name}
                  onChange={(e) => updateField('coder_name', e.target.value)}
                  placeholder="ชื่อผู้ให้รหัสโรค"
                  className="h-8 text-xs bg-white max-w-sm"
                />
              </div>
            </div>

            {/* 5. หัตถการห้องผ่าตัด & นอกห้องผ่าตัด (Boxes 23-24) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <div className="flex items-center gap-1.5">
                  <span className="w-2 h-2 rounded-full bg-violet-600"></span>
                  <span>5. หัตถการห้องผ่าตัด & นอกห้องผ่าตัด (Boxes 23 - 24)</span>
                </div>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={addOperationRow}
                  className="h-6 text-[11px] border-violet-200 text-violet-700 hover:bg-violet-50 font-semibold"
                >
                  <Plus className="w-3.5 h-3.5 mr-1" />
                  เพิ่มหัตถการ OR
                </Button>
              </div>

              {/* Box 23: OR Operations (Procedure name only, NO code) */}
              <div className="space-y-2">
                <div className="flex items-center justify-between">
                  <label className="font-bold text-slate-800 text-xs block">
                    23. OPERATING ROOM PROCEDURE (แสดงชื่อหัตถการ ไม่แสดงรหัส)
                  </label>
                  <span className="text-[11px] text-slate-500">
                    {(formData.operations || []).length} รายการ
                  </span>
                </div>

                {(formData.operations || []).length > 0 ? (
                  <div className="space-y-2">
                    {formData.operations.map((op, idx) => (
                      <div
                        key={idx}
                        className="p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 space-y-2 text-xs"
                      >
                        <div className="flex items-center justify-between">
                          <span className="font-bold text-violet-900 text-xs">
                            หัตถการ OR #{idx + 1}
                          </span>
                          <button
                            type="button"
                            onClick={() => removeOperationRow(idx)}
                            className="text-rose-600 hover:text-rose-800 text-[11px] flex items-center gap-0.5 font-semibold"
                          >
                            <Trash2 className="w-3 h-3" /> ลบรายการ
                          </button>
                        </div>

                        <div>
                          <label className="font-semibold text-slate-700 block mb-0.5">
                            ชื่อหัตถการ / การผ่าตัด (Procedure Name)
                          </label>
                          <VoiceTextInput
                            value={op.procedure}
                            onChange={(val) => updateOperationRow(idx, 'procedure', val)}
                            placeholder="ระบุชื่อหัตถการหรือการผ่าตัด เช่น Debridement and dressing of infected wound..."
                            className="h-8 text-xs font-medium bg-white"
                          />
                        </div>

                        <div className="grid grid-cols-3 gap-2">
                          <div>
                            <label className="text-[11px] text-slate-600 block mb-0.5">วันที่ทำ (Date)</label>
                            <Input
                              type="text"
                              value={op.date || ''}
                              onChange={(e) => updateOperationRow(idx, 'date', e.target.value)}
                              placeholder="วว/ดด/ปปปป"
                              className="h-8 text-xs font-mono bg-white"
                            />
                          </div>
                          <div>
                            <label className="text-[11px] text-slate-600 block mb-0.5">เวลาเริ่ม (Time In)</label>
                            <Input
                              type="text"
                              value={op.time_in || ''}
                              onChange={(e) => updateOperationRow(idx, 'time_in', e.target.value)}
                              placeholder="เช่น 09:00"
                              className="h-8 text-xs font-mono bg-white"
                            />
                          </div>
                          <div>
                            <label className="text-[11px] text-slate-600 block mb-0.5">เวลาเสร็จ (Time Out)</label>
                            <Input
                              type="text"
                              value={op.time_out || ''}
                              onChange={(e) => updateOperationRow(idx, 'time_out', e.target.value)}
                              placeholder="เช่น 10:30"
                              className="h-8 text-xs font-mono bg-white"
                            />
                          </div>
                        </div>
                      </div>
                    ))}
                  </div>
                ) : (
                  <div className="text-center py-4 bg-slate-50 border border-dashed border-slate-300 rounded-lg text-slate-500 text-xs">
                    ไม่มีรายการหัตถการห้องผ่าตัด (สามารถกด "เพิ่มหัตถการ OR" หรือดึงจาก HOSxP)
                  </div>
                )}
              </div>

              {/* Box 24: Non-OR Procedure */}
              <div className="pt-2 border-t border-slate-100 space-y-2">
                <label className="font-bold text-slate-800 text-xs block">
                  24. NON OPERATING ROOM PROCEDURE
                </label>
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                  <label className="flex items-center gap-2 p-2 rounded border border-slate-200 bg-white cursor-pointer hover:bg-slate-50">
                    <input
                      type="checkbox"
                      checked={!!formData.tracheostomy}
                      onChange={(e) => updateField('tracheostomy', e.target.checked)}
                      className="rounded border-slate-300 text-blue-600 h-4 w-4"
                    />
                    <span className="font-semibold text-slate-800">1. TRACHEOSTOMY (เจาะคอ)</span>
                  </label>
                  <label className="flex items-center gap-2 p-2 rounded border border-slate-200 bg-white cursor-pointer hover:bg-slate-50">
                    <input
                      type="checkbox"
                      checked={!!formData.respiratory_support}
                      onChange={(e) => updateField('respiratory_support', e.target.checked)}
                      className="rounded border-slate-300 text-blue-600 h-4 w-4"
                    />
                    <span className="font-semibold text-slate-800">2. RESPIRATORY SUPPORT (ช่วยหายใจ)</span>
                  </label>
                </div>
                <div>
                  <label className="text-[11px] text-slate-600 block mb-0.5">3. หัตถการนอกห้องผ่าตัดอื่น ๆ (Other Non-OR)</label>
                  <VoiceTextInput
                    value={formData.other_non_or}
                    onChange={(val) => updateField('other_non_or', val)}
                    placeholder="เช่น Wound dressing at bedside, CPR..."
                    className="h-8 text-xs bg-white"
                  />
                </div>
              </div>
            </div>

            {/* 6. ข้อมูลการจำหน่าย & ลายเซ็น (Boxes 25-26 & Signatures) */}
            <div className="bg-white p-3.5 rounded-lg shadow-sm border border-slate-200 space-y-3">
              <div className="font-bold text-slate-900 border-b pb-1.5 text-sm flex items-center justify-between">
                <span>6. ข้อมูลการจำหน่าย & แพทย์ผู้ดูแล (Boxes 25 - 26)</span>
                <span className="text-xs text-blue-600 font-semibold">Discharge & Signature</span>
              </div>

              {/* Box 25: Discharge Status */}
              <div>
                <label className="font-semibold text-slate-800 block mb-1">
                  25. DISCHARGE STATUS (สถานภาพการจำหน่าย)
                </label>
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
                  {[
                    { code: '1', label: '1. COMPLETE RECOVERY (หาย)' },
                    { code: '2', label: '2. IMPROVED (ดีขึ้น)' },
                    { code: '3', label: '3. NOT IMPROVED (ไม่ดีขึ้น)' },
                    { code: '4', label: '4. NORMAL DELIVERY (คลอดปกติ)' },
                    { code: '5', label: '5. UNDELIVERY (ยังไม่คลอด)' },
                    { code: '6', label: '6. NORMAL CHILD WITH MOTHER' },
                    { code: '7', label: '7. CHILD DISCHARGE SEPARATELY' },
                    { code: '8', label: '8. STILLBIRTH (ตายคลอด)' },
                    { code: '9', label: '9. DEAD (เสียชีวิต)' },
                  ].map((item) => (
                    <button
                      key={item.code}
                      type="button"
                      onClick={() => updateField('dc_status', item.code)}
                      className={`py-1.5 px-2 rounded text-[11px] text-left font-medium border truncate ${
                        String(formData.dc_status) === item.code
                          ? 'bg-blue-600 text-white border-blue-600 font-bold'
                          : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                      }`}
                      title={item.label}
                    >
                      {item.label}
                    </button>
                  ))}
                </div>
              </div>

              {/* Box 26: Discharge Type */}
              <div className="pt-2 border-t border-slate-100">
                <label className="font-semibold text-slate-800 block mb-1">
                  26. DISCHARGE TYPE (ประเภทการจำหน่าย)
                </label>
                <div className="grid grid-cols-2 sm:grid-cols-3 gap-1.5">
                  {[
                    { code: '1', label: '1. WITH APPROVAL (แพทย์อนุญาต)' },
                    { code: '2', label: '2. AGAINST ADVICE (ขอกลับ)' },
                    { code: '3', label: '3. ESCAPE (หนีกลับ)' },
                    { code: '4', label: '4. BY TRANSFER (ส่งต่อ)' },
                    { code: '5', label: '5. OTHER (อื่น ๆ)' },
                    { code: '8', label: '8. DEAD, AUTOPSY (ตายชันสูตร)' },
                    { code: '9', label: '9. DEAD, NO AUTOPSY (ตายไม่ชันสูตร)' },
                  ].map((item) => (
                    <button
                      key={item.code}
                      type="button"
                      onClick={() => updateField('dc_type', item.code)}
                      className={`py-1.5 px-2 rounded text-[11px] text-left font-medium border truncate ${
                        String(formData.dc_type) === item.code
                          ? 'bg-blue-600 text-white border-blue-600 font-bold'
                          : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50'
                      }`}
                      title={item.label}
                    >
                      {item.label}
                    </button>
                  ))}
                </div>

                {String(formData.dc_type) === '4' && (
                  <div className="mt-2">
                    <label className="text-[11px] text-slate-700 block mb-0.5">ชื่อสถานพยาบาลที่ส่งต่อ</label>
                    <Input
                      type="text"
                      value={formData.refer_hospital}
                      onChange={(e) => updateField('refer_hospital', e.target.value)}
                      placeholder="ระบุชื่อโรงพยาบาลที่ส่งต่อไปรักษา"
                      className="h-8 text-xs bg-white"
                    />
                  </div>
                )}
              </div>

              {/* Signatures */}
              <div className="pt-2 border-t border-slate-100 space-y-2">
                <span className="font-semibold text-slate-800 text-xs block text-blue-900">
                  แพทย์ผู้ดูแลและผู้ตรวจ (Attending Physician & Approved By)
                </span>

                <DoctorPicker
                  doctors={doctors}
                  selectedDoctorName={formData.attending_physician}
                  selectedLicense={formData.doctor_license}
                  onSelect={({ name, licenseno }) => {
                    setFormData((prev) => ({
                      ...prev,
                      attending_physician: name,
                      doctor_license: licenseno,
                    }));
                  }}
                />

                <div className="grid grid-cols-2 gap-2">
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">ชื่อแพทย์ผู้ดูแล (Attending Physician)</label>
                    <Input
                      type="text"
                      value={formData.attending_physician}
                      onChange={(e) => updateField('attending_physician', e.target.value)}
                      placeholder="ชื่อแพทย์"
                      className="h-8 text-xs font-semibold bg-white"
                    />
                  </div>
                  <div>
                    <label className="text-[11px] text-slate-600 block mb-0.5">เลข ว. แพทย์ (License)</label>
                    <Input
                      type="text"
                      value={formData.doctor_license}
                      onChange={(e) => updateField('doctor_license', e.target.value)}
                      placeholder="เช่น 77348 หรือ ว.77348"
                      className="h-8 text-xs font-mono font-bold bg-white"
                    />
                  </div>
                </div>

                <div>
                  <label className="text-[11px] text-slate-600 block mb-0.5">ผู้ตรวจอนุมัติ (Approved By)</label>
                  <Input
                    type="text"
                    value={formData.approved_by}
                    onChange={(e) => updateField('approved_by', e.target.value)}
                    placeholder="ชื่อแพทย์/หัวหน้าแผนกผู้อนุมัติ"
                    className="h-8 text-xs bg-white max-w-sm"
                  />
                </div>
              </div>
            </div>

            {/* Bottom Save Bar inside Sidebar */}
            <div className="pt-2 flex items-center justify-between gap-2 border-t border-slate-300">
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={handleGoBack}
                className="text-xs border-slate-300"
              >
                ยกเลิก
              </Button>
              <Button
                type="button"
                size="sm"
                disabled={saving}
                onClick={handleSubmit}
                className="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold px-4 shadow"
              >
                <Save className="w-3.5 h-3.5 mr-1" />
                {saving ? 'กำลังบันทึก...' : 'บันทึกข้อมูล Admit Summary'}
              </Button>
            </div>
          </aside>

          {/* Right Column: Live Printable Preview with Standard Viewer Controls */}
          <main
            ref={previewContainerRef}
            className="flex-1 bg-slate-700/95 flex flex-col overflow-hidden print:block print:p-0 print:m-0 print:bg-white print:overflow-visible"
          >
            {/* Preview Viewer Control Toolbar (Screen Only) */}
            <div className="print:hidden shrink-0 bg-slate-900/95 border-b border-slate-700 px-4 py-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-200 z-10 shadow-md">
              <div className="flex items-center gap-1.5">
                <span className="text-slate-400 font-medium hidden sm:inline mr-1">มุมมอง A4:</span>
                <button
                  type="button"
                  onClick={() => setPreviewFitMode('page')}
                  className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded font-medium transition ${
                    previewFitMode === 'page'
                      ? 'bg-blue-600 text-white shadow-sm'
                      : 'bg-slate-800 text-slate-300 hover:bg-slate-700 hover:text-white border border-slate-700'
                  }`}
                  title="ย่อ/ขยายให้เห็นเอกสาร A4 เต็มใบในหน้าจอ"
                >
                  <Maximize2 className="w-3.5 h-3.5" />
                  <span>พอดีหน้า (เต็มใบ)</span>
                </button>
                <button
                  type="button"
                  onClick={() => setPreviewFitMode('width')}
                  className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded font-medium transition ${
                    previewFitMode === 'width'
                      ? 'bg-blue-600 text-white shadow-sm'
                      : 'bg-slate-800 text-slate-300 hover:bg-slate-700 hover:text-white border border-slate-700'
                  }`}
                  title="ขยายเต็มความกว้างเพื่ออ่านชัดเจน"
                >
                  <MoveHorizontal className="w-3.5 h-3.5" />
                  <span>พอดีกว้าง</span>
                </button>
              </div>

              <div className="flex items-center gap-1.5">
                <div className="inline-flex items-center bg-slate-800 rounded border border-slate-700 p-0.5">
                  <button
                    type="button"
                    onClick={handleZoomOut}
                    className="p-1 rounded hover:bg-slate-700 text-slate-300 hover:text-white transition"
                    title="ซูมออก (-10%)"
                  >
                    <ZoomOut className="w-3.5 h-3.5" />
                  </button>
                  <button
                    type="button"
                    onClick={handleResetZoom}
                    className="px-2 py-0.5 font-mono text-[11px] font-semibold text-slate-200 hover:text-white min-w-[48px] text-center"
                    title="คลิกเพื่อกลับไปที่ 100%"
                  >
                    {Math.round(computedScale * 100)}%
                  </button>
                  <button
                    type="button"
                    onClick={handleZoomIn}
                    className="p-1 rounded hover:bg-slate-700 text-slate-300 hover:text-white transition"
                    title="ซูมเข้า (+10%)"
                  >
                    <ZoomIn className="w-3.5 h-3.5" />
                  </button>
                </div>

                <span className="hidden md:inline-flex items-center gap-1 text-[11px] text-emerald-400 bg-emerald-950/50 border border-emerald-800/60 px-2 py-0.5 rounded">
                  A4 (210×297mm)
                </span>
              </div>
            </div>

            {/* Scrollable & Scaled Preview Stage */}
            <div className="flex-1 overflow-auto p-4 sm:p-5 flex justify-center items-start print:block print:p-0 print:m-0 print:overflow-visible">
              <div
                style={{
                  width: `${Math.round(A4_WIDTH_PX * computedScale)}px`,
                  height: `${Math.round(A4_HEIGHT_PX * computedScale)}px`,
                }}
                className="relative shrink-0 transition-all duration-150 print:!w-auto print:!h-auto"
              >
                <div
                  style={{
                    transform: `scale(${computedScale})`,
                    transformOrigin: 'top left',
                    width: `${A4_WIDTH_PX}px`,
                  }}
                  className="print:!transform-none print:!w-auto"
                >
                  <PrintableInpatientSummaryA4 data={formData} />
                </div>
              </div>
            </div>
          </main>
        </div>
      </div>

      {/* Modals */}
      <HosxpPatientPicker
        open={hosxpPickerOpen}
        onOpenChange={setHosxpPickerOpen}
        recentAdmissions={recentAdmissions}
        onSelectPatient={handlePatientSelect}
      />
    </>
  );
}
