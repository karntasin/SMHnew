import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import LiveCameraModal from './LiveCameraModal';
import { QualityMedicalProfile, EnvAsset, ChecklistTemplate, ChecklistItem, UserOption, formatThaiDate } from './types';
import { 
    CheckCircle2, 
    XCircle, 
    AlertTriangle, 
    Camera, 
    Upload, 
    BatteryCharging, 
    Disc, 
    Compass, 
    ArrowLeft, 
    HelpCircle, 
    Stethoscope,
    MapPin,
    Calendar,
    User,
    Layers,
    X,
    Search,
    ChevronDown,
    Wrench
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface Props {
    profile: QualityMedicalProfile;
    asset: EnvAsset;
    templates: ChecklistTemplate[];
    defaultTemplateId?: number;
    users?: UserOption[];
    currentUserId?: number;
    currentUserName: string;
}

export default function Inspect({
    profile,
    asset,
    templates,
    defaultTemplateId,
    users = [],
    currentUserId,
    currentUserName,
}: Props) {
    const selectedTemplate = templates.find(t => t.id === defaultTemplateId) || templates[0];
    const [currentTemplateId, setCurrentTemplateId] = useState<number>(selectedTemplate?.id || 0);

    const activeTemplate = templates.find(t => t.id === currentTemplateId) || selectedTemplate;

    // User Search State
    const [userSearch, setUserSearch] = useState('');
    const [isUserDropdownOpen, setIsUserDropdownOpen] = useState(false);

    const filteredUsers = users.filter(u => 
        u.name.toLowerCase().includes(userSearch.toLowerCase()) || 
        (u.position && u.position.toLowerCase().includes(userSearch.toLowerCase()))
    );

    // Initialize checklist items state
    const [checklistAnswers, setChecklistAnswers] = useState<Record<string, { status: 'pass' | 'fail' | 'na'; value?: string; note?: string }>>(() => {
        const initial: Record<string, { status: 'pass' | 'fail' | 'na'; value?: string; note?: string }> = {};
        activeTemplate?.items.forEach((item) => {
            initial[item.id] = { status: 'pass', value: '', note: '' };
        });
        return initial;
    });

    const [photoPreview, setPhotoPreview] = useState<string | null>(null);
    const [isLiveCameraOpen, setIsLiveCameraOpen] = useState(false);

    const handleLiveCameraCapture = (file: File, previewUrl: string) => {
        setData('photo', file);
        setPhotoPreview(previewUrl);
        setIsLiveCameraOpen(false);
    };

    const { data, setData, post, processing, errors } = useForm({
        inspection_type: 'pm',
        inspection_date: new Date().toISOString().split('T')[0],
        inspector_id: currentUserId || null as number | null,
        inspector_name: currentUserName || (users[0]?.name || ''),
        template_id: activeTemplate?.id || null,
        overall_result: 'pass',
        checklist_results: [] as any[],
        replaced_part_ids: [] as string[],
        action_battery_replaced: false,
        action_gasket_replaced: false,
        action_calibrated: false,
        findings: '',
        recommendations: '',
        photo: null as File | null,
        photo_notes: '',
        from_scan: false,
    });

    const handleSelectUser = (u: UserOption) => {
        setData('inspector_id', u.id);
        setData('inspector_name', u.name);
        setIsUserDropdownOpen(false);
        setUserSearch('');
    };

    const handleTemplateChange = (templateId: number) => {
        setCurrentTemplateId(templateId);
        setData('template_id', templateId);
        const t = templates.find(item => item.id === templateId);
        if (t) {
            const initial: Record<string, { status: 'pass' | 'fail' | 'na'; value?: string; note?: string }> = {};
            t.items.forEach((item) => {
                initial[item.id] = { status: 'pass', value: '', note: '' };
            });
            setChecklistAnswers(initial);
        }
    };

    const handleItemStatusChange = (itemId: string, status: 'pass' | 'fail' | 'na') => {
        setChecklistAnswers(prev => ({
            ...prev,
            [itemId]: { ...prev[itemId], status },
        }));
    };

    const handleItemValueChange = (itemId: string, value: string) => {
        setChecklistAnswers(prev => ({
            ...prev,
            [itemId]: { ...prev[itemId], value },
        }));
    };

    const handlePhotoChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setData('photo', file);
            const reader = new FileReader();
            reader.onload = () => {
                setPhotoPreview(reader.result as string);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleRemovePhoto = () => {
        setData('photo', null);
        setPhotoPreview(null);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        // Map checklist answers to array format
        const resultsArray = activeTemplate?.items.map(item => ({
            item_id: item.id,
            title: item.title,
            status: checklistAnswers[item.id]?.status || 'pass',
            value: checklistAnswers[item.id]?.value || undefined,
            note: checklistAnswers[item.id]?.note || undefined,
        })) || [];

        data.checklist_results = resultsArray;

        post(`/quality/medical-equipment/${profile.id}/inspect`, {
            forceFormData: true,
        });
    };

    return (
        <AppLayout>
            <Head title={`ตรวจเช็คลิสต์: ${asset.name}`} />
            <MedicalEquipmentSubNav currentTab="registry" />

            <div className="max-w-4xl mx-auto px-4 sm:px-6 py-6 space-y-6">
                {/* Back Button & Header */}
                <div className="flex items-center justify-between">
                    <Link
                        href={`/quality/medical-equipment/${profile.id}`}
                        className="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-2xs transition-colors"
                    >
                        <ArrowLeft className="w-3.5 h-3.5" />
                        กลับหน้ารายละเอียดเครื่อง
                    </Link>
                    <span className="text-xs text-gray-400">
                        Token: {profile.qr_token}
                    </span>
                </div>

                {/* Machine Summary Card */}
                <div className="bg-gradient-to-r from-cyan-900 via-teal-900 to-blue-950 text-white rounded-2xl p-5 shadow-md space-y-2">
                    <div className="flex items-center gap-2">
                        <span className={`px-2.5 py-0.5 rounded-full text-xs font-bold ${
                            profile.risk_level === 'A' ? 'bg-red-500/30 text-red-200 border border-red-400/40' :
                            profile.risk_level === 'B' ? 'bg-amber-500/30 text-amber-200 border border-amber-400/40' :
                            'bg-blue-500/30 text-blue-200 border border-blue-400/40'
                        }`}>
                            ความเสี่ยง Risk {profile.risk_level}
                        </span>
                        {profile.device_category && (
                            <span className="text-xs text-cyan-200/80">
                                · {profile.device_category}
                            </span>
                        )}
                    </div>
                    <h2 className="text-xl font-bold tracking-tight">
                        {asset.name}
                    </h2>
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-cyan-200/80 pt-1">
                        {asset.stock_number && <span>เลขครุภัณฑ์: <strong className="text-white">{asset.stock_number}</strong></span>}
                        {asset.serial_number && <span>S/N: <strong className="text-white">{asset.serial_number}</strong></span>}
                        {asset.issue_location && (
                            <span className="flex items-center gap-1">
                                <MapPin className="w-3 h-3" />
                                {asset.issue_location}
                            </span>
                        )}
                    </div>
                </div>

                {/* Form Card */}
                <form onSubmit={handleSubmit} className="bg-white rounded-2xl border border-gray-200 p-6 shadow-xs space-y-6">
                    {/* 1. General Info */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 pb-4 border-b border-gray-100">
                        <div>
                            <label className="block text-xs font-semibold text-gray-700 mb-1">
                                ประเภทการตรวจเช็ค <span className="text-red-500">*</span>
                            </label>
                            <select
                                value={data.inspection_type}
                                onChange={(e) => setData('inspection_type', e.target.value)}
                                className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                            >
                                <option value="pm">บำรุงรักษาเชิงป้องกัน (PM ตามวงรอบ)</option>
                                <option value="routine">ตรวจเช็คประจำงวด / ประจำสัปดาห์</option>
                                <option value="calibration">สอบเทียบความเที่ยงตรง (Calibration)</option>
                                <option value="battery_gasket">เปลี่ยนชิ้นส่วนสิ้นเปลือง / ถ่าน / ยางรอง</option>
                                <option value="emergency">ตรวจเช็คหลังซ่อม / ฉุกเฉิน</option>
                            </select>
                        </div>

                        <div>
                            <label className="block text-xs font-semibold text-gray-700 mb-1">
                                วันที่ตรวจสอบ <span className="text-red-500">*</span>
                            </label>
                            <Input
                                type="date"
                                value={data.inspection_date}
                                onChange={(e) => setData('inspection_date', e.target.value)}
                                className="text-xs"
                                required
                            />
                        </div>

                        <div className="relative">
                            <label className="block text-xs font-semibold text-gray-700 mb-1 flex items-center justify-between">
                                <span>ลงชื่อผู้ตรวจเช็ค <span className="text-red-500">*</span></span>
                                <span className="text-3xs text-gray-400">เลือกจากระบบ User</span>
                            </label>
                            
                            {users.length > 0 ? (
                                <>
                                    <div 
                                        onClick={() => setIsUserDropdownOpen(!isUserDropdownOpen)}
                                        className="w-full flex items-center justify-between p-2 bg-gray-50 hover:bg-cyan-50/40 rounded-lg border border-gray-300 cursor-pointer text-xs h-9"
                                    >
                                        <div className="truncate">
                                            <span className="font-semibold text-gray-900">{data.inspector_name || 'เลือกผู้ตรวจ'}</span>
                                            {data.inspector_id && (
                                                <span className="text-3xs text-gray-500 ml-1">
                                                    ({users.find(u => u.id === data.inspector_id)?.position || 'บุคลากร'})
                                                </span>
                                            )}
                                        </div>
                                        <ChevronDown className={`w-3.5 h-3.5 text-gray-400 transition-transform ${isUserDropdownOpen ? 'rotate-180' : ''}`} />
                                    </div>

                                    {isUserDropdownOpen && (
                                        <div className="absolute left-0 right-0 top-full mt-1 z-40 bg-white border border-gray-200 rounded-xl shadow-xl p-2 space-y-2">
                                            <div className="relative">
                                                <Search className="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
                                                <input
                                                    type="text"
                                                    placeholder="ค้นหาชื่อหรือตำแหน่ง..."
                                                    value={userSearch}
                                                    onChange={(e) => setUserSearch(e.target.value)}
                                                    className="w-full text-xs pl-8 pr-2 py-1 rounded-lg border border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                                                    autoFocus
                                                />
                                            </div>

                                            <div className="max-h-48 overflow-y-auto divide-y divide-gray-100">
                                                {filteredUsers.length === 0 ? (
                                                    <div className="p-2 text-center text-xs text-gray-400">ไม่พบรายชื่อ</div>
                                                ) : (
                                                    filteredUsers.map((u) => (
                                                        <div
                                                            key={u.id}
                                                            onClick={() => handleSelectUser(u)}
                                                            className={`p-2 hover:bg-cyan-50 cursor-pointer rounded-lg text-left transition-colors ${
                                                                data.inspector_id === u.id ? 'bg-cyan-50 font-bold' : ''
                                                            }`}
                                                        >
                                                            <div className="text-xs text-gray-900">{u.name}</div>
                                                            {u.position && <div className="text-3xs text-gray-500">{u.position}</div>}
                                                        </div>
                                                    ))
                                                )}
                                            </div>
                                        </div>
                                    )}
                                </>
                            ) : (
                                <Input
                                    type="text"
                                    value={data.inspector_name}
                                    onChange={(e) => setData('inspector_name', e.target.value)}
                                    className="text-xs"
                                    required
                                />
                            )}
                            {errors.inspector_name && <p className="text-xs text-red-600">{errors.inspector_name}</p>}
                        </div>
                    </div>

                    {/* 2. Checklist Template Selector */}
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-cyan-50/50 p-4 rounded-xl border border-cyan-100">
                        <div>
                            <h3 className="text-sm font-bold text-cyan-950 flex items-center gap-2">
                                <Layers className="w-4 h-4 text-cyan-600" />
                                รายการเช็คลิสต์ตรวจสอบ (Checklist Items)
                            </h3>
                            <p className="text-xs text-cyan-800">
                                ตรวจสอบการทำงานของเครื่องมือตามหัวข้อมาตรฐานด้านล่าง
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="text-2xs text-gray-500 whitespace-nowrap">เลือกเทมเพลต:</span>
                            <select
                                value={currentTemplateId}
                                onChange={(e) => handleTemplateChange(Number(e.target.value))}
                                className="text-xs rounded-lg border-gray-300 bg-white py-1 px-2.5"
                            >
                                {templates.map(t => (
                                    <option key={t.id} value={t.id}>{t.name}</option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {/* 3. Checklist Items List */}
                    <div className="space-y-3">
                        {activeTemplate?.items.map((item, idx) => {
                            const answer = checklistAnswers[item.id] || { status: 'pass' };
                            return (
                                <div 
                                    key={item.id} 
                                    className={`p-4 rounded-xl border transition-colors ${
                                        answer.status === 'fail' 
                                            ? 'bg-rose-50/50 border-rose-200' 
                                            : 'bg-white border-gray-200 hover:border-gray-300'
                                    }`}
                                >
                                    <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <div className="flex items-center gap-2">
                                                <span className="w-5 h-5 rounded-full bg-cyan-100 text-cyan-800 flex items-center justify-center font-bold text-2xs">
                                                    {idx + 1}
                                                </span>
                                                <h4 className="font-semibold text-gray-900 text-xs">
                                                    {item.title}
                                                </h4>
                                                {item.is_required && (
                                                    <span className="text-3xs text-red-500 font-bold">* บังคับ</span>
                                                )}
                                            </div>
                                            {item.description && (
                                                <p className="text-2xs text-gray-500 pl-7">
                                                    {item.description}
                                                </p>
                                            )}
                                        </div>

                                        {/* Status Button Toggle */}
                                        <div className="flex items-center gap-1.5 self-end sm:self-center shrink-0">
                                            <button
                                                type="button"
                                                onClick={() => handleItemStatusChange(item.id, 'pass')}
                                                className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors flex items-center gap-1 ${
                                                    answer.status === 'pass'
                                                        ? 'bg-emerald-600 text-white shadow-xs'
                                                        : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                                                }`}
                                            >
                                                <CheckCircle2 className="w-3.5 h-3.5" /> ผ่าน
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleItemStatusChange(item.id, 'fail')}
                                                className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors flex items-center gap-1 ${
                                                    answer.status === 'fail'
                                                        ? 'bg-rose-600 text-white shadow-xs'
                                                        : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                                                }`}
                                            >
                                                <XCircle className="w-3.5 h-3.5" /> ไม่ผ่าน
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => handleItemStatusChange(item.id, 'na')}
                                                className={`px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                                                    answer.status === 'na'
                                                        ? 'bg-slate-300 text-slate-900 border border-slate-400 font-bold'
                                                        : 'bg-gray-100 text-gray-500 hover:bg-gray-200'
                                                }`}
                                            >
                                                N/A
                                            </button>
                                        </div>
                                    </div>

                                    {/* Number / Value input if type is number */}
                                    {item.type === 'number' && (
                                        <div className="mt-3 pl-7 flex items-center gap-2">
                                            <span className="text-xs text-gray-600 font-medium">บันทึกค่าวัด:</span>
                                            <Input
                                                type="text"
                                                placeholder={`ระบุค่าวัด (${item.unit || ''})`}
                                                value={answer.value || ''}
                                                onChange={(e) => handleItemValueChange(item.id, e.target.value)}
                                                className="w-40 text-xs h-8"
                                            />
                                            {item.min_value !== undefined && item.max_value !== undefined && (
                                                <span className="text-2xs text-gray-400">
                                                    (เกณฑ์มาตรฐาน: {item.min_value} - {item.max_value} {item.unit})
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    {/* 4. Action Alerts Checkboxes (เปลี่ยนถ่าน / เปลี่ยนยางรอง / สอบเทียบ) */}
                    <div className="bg-amber-50/80 rounded-2xl p-5 border border-amber-200 space-y-3">
                        <div className="flex items-center gap-2">
                            <AlertTriangle className="w-4 h-4 text-amber-700" />
                            <h4 className="text-xs font-bold text-amber-950 uppercase tracking-wider">
                                บันทึกการเปลี่ยนชิ้นส่วน / ปฏิบัติการเฉพาะในรอบนี้ (Action Update)
                            </h4>
                        </div>
                        <p className="text-2xs text-amber-800">
                            หากมีการเปลี่ยนชิ้นส่วนในรอบนี้ ให้ทำเครื่องหมายถูก ระบบจะคำนวณและตั้งวันครบกำหนดรอบถัดไปให้อัตโนมัติ
                        </p>

                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 pt-1">
                            {/* Dynamic Configured Parts */}
                            {(profile.maintenance_parts_with_status || profile.maintenance_parts || []).map((part) => {
                                const isChecked = data.replaced_part_ids.includes(part.id);
                                return (
                                    <label key={part.id} className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors ${
                                        isChecked ? 'bg-amber-100/60 border-amber-400' : 'bg-white border-amber-200 hover:bg-amber-50/40'
                                    }`}>
                                        <input
                                            type="checkbox"
                                            checked={isChecked}
                                            onChange={(e) => {
                                                if (e.target.checked) {
                                                    setData('replaced_part_ids', [...data.replaced_part_ids, part.id]);
                                                } else {
                                                    setData('replaced_part_ids', data.replaced_part_ids.filter(id => id !== part.id));
                                                }
                                            }}
                                            className="mt-0.5 rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                        />
                                        <div className="space-y-0.5 min-w-0 flex-1">
                                            <span className="text-xs font-bold text-gray-900 flex items-center gap-1.5 truncate">
                                                <Wrench className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                                <span className="truncate">เปลี่ยน [{part.name}] แล้ว</span>
                                            </span>
                                            <p className="text-3xs text-gray-500">
                                                ตั้งวันครบกำหนดใหม่ (+{part.cycle_months} เดือน)
                                            </p>
                                        </div>
                                    </label>
                                );
                            })}

                            {/* Calibration Checkbox */}
                            <label className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors ${
                                data.action_calibrated ? 'bg-purple-100/60 border-purple-400' : 'bg-white border-amber-200 hover:bg-amber-50/40'
                            }`}>
                                <input
                                    type="checkbox"
                                    checked={data.action_calibrated}
                                    onChange={(e) => setData('action_calibrated', e.target.checked)}
                                    className="mt-0.5 rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                />
                                <div className="space-y-0.5 min-w-0 flex-1">
                                    <span className="text-xs font-bold text-gray-900 flex items-center gap-1.5 truncate">
                                        <Compass className="w-3.5 h-3.5 text-purple-600 shrink-0" />
                                        ทำการสอบเทียบแล้ว
                                    </span>
                                    <p className="text-3xs text-gray-500">
                                        ตั้งวันครบกำหนดใหม่ (+{profile.calibration_cycle_months || 12} เดือน)
                                    </p>
                                </div>
                            </label>
                        </div>
                    </div>

                    {/* 5. Photo Capture Section (การถ่ายภาพอุปกรณ์หลังตรวจสอบเสร็จ) */}
                    <div className="bg-gray-50 rounded-2xl p-5 border border-gray-200 space-y-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <div className="p-1.5 rounded-lg bg-cyan-100 text-cyan-700">
                                    <Camera className="w-4 h-4" />
                                </div>
                                <div>
                                    <h4 className="text-xs font-bold text-gray-900">
                                        ภาพถ่ายอุปกรณ์หลังตรวจสอบเสร็จ (Photo Evidence)
                                    </h4>
                                    <p className="text-2xs text-gray-500">
                                        ถ่ายภาพอุปกรณ์ ณ จุดใช้งานเพื่อเป็นหลักฐานความพร้อมใช้
                                    </p>
                                </div>
                            </div>
                        </div>

                        {photoPreview ? (
                            <div className="flex flex-col sm:flex-row items-start gap-4 p-3 bg-white rounded-xl border border-gray-200">
                                <div className="relative group rounded-lg overflow-hidden border border-gray-200 w-44 h-32 bg-gray-100 shrink-0">
                                    <img src={photoPreview} alt="พรีวิวภาพถ่าย" className="w-full h-full object-cover" />
                                    <button
                                        type="button"
                                        onClick={handleRemovePhoto}
                                        className="absolute top-1.5 right-1.5 p-1 bg-red-600 text-white rounded-full hover:bg-red-700 transition-colors shadow-md"
                                        title="ลบภาพเพื่อถ่ายใหม่"
                                    >
                                        <X className="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <div className="flex-1 space-y-2 w-full">
                                    <label className="block text-2xs font-semibold text-gray-700">
                                        คำอธิบายหรือหมายเหตุเกี่ยวกับภาพถ่าย:
                                    </label>
                                    <Input
                                        type="text"
                                        placeholder="เช่น ถ่ายภาพเครื่องเปิดใช้งานปกติหลังเปลี่ยนแบตเตอรี่"
                                        value={data.photo_notes}
                                        onChange={(e) => setData('photo_notes', e.target.value)}
                                        className="text-xs"
                                    />
                                    <p className="text-3xs text-gray-400">
                                        สามารถกดปุ่มกากบาทสีแดงบนรูปภาพเพื่อเลือกรูปใหม่หรือถ่ายใหม่ได้
                                    </p>
                                </div>
                            </div>
                        ) : (
                            <div className="flex flex-col sm:flex-row gap-3">
                                {/* Direct Camera Viewfinder */}
                                <button
                                    type="button"
                                    onClick={() => setIsLiveCameraOpen(true)}
                                    className="flex-1 flex flex-col items-center justify-center p-6 border-2 border-dashed border-cyan-400 hover:border-cyan-600 rounded-xl bg-white hover:bg-cyan-50/40 cursor-pointer transition-colors text-center group"
                                >
                                    <Camera className="w-8 h-8 text-cyan-600 mb-2 group-hover:scale-110 transition-transform" />
                                    <span className="text-xs font-bold text-gray-900">
                                        เปิดกล้องถ่ายภาพทันที
                                    </span>
                                    <span className="text-3xs text-gray-500 mt-1">
                                        เปิดกล้องสดพร้อมช่องส่องภาพและปุ่มชัตเตอร์
                                    </span>
                                </button>

                                {/* File Gallery Upload */}
                                <label className="flex-1 flex flex-col items-center justify-center p-6 border-2 border-dashed border-gray-300 hover:border-gray-400 rounded-xl bg-white hover:bg-gray-50 cursor-pointer transition-colors text-center group">
                                    <Upload className="w-8 h-8 text-gray-400 mb-2 group-hover:scale-110 transition-transform" />
                                    <span className="text-xs font-bold text-gray-900">
                                        เลือกรูปภาพจากเครื่อง / คลังภาพ
                                    </span>
                                    <span className="text-3xs text-gray-500 mt-1">
                                        ไฟล์ JPG, PNG ขนาดไม่เกิน 15MB
                                    </span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        onChange={handlePhotoChange}
                                        className="hidden"
                                    />
                                </label>
                            </div>
                        )}
                        {errors.photo && <p className="text-xs text-red-600">{errors.photo}</p>}
                    </div>

                    {/* 6. Overall Result & Notes */}
                    <div className="space-y-4 pt-2">
                        <div>
                            <label className="block text-xs font-bold text-gray-800 mb-2">
                                สรุปผลการตรวจสอบรวม (Overall Result) <span className="text-red-500">*</span>
                            </label>
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                {[
                                    { value: 'pass', label: 'ผ่านการตรวจ (Pass)', color: 'emerald', border: 'border-emerald-500', bg: 'bg-emerald-50 text-emerald-800' },
                                    { value: 'conditional_pass', label: 'ผ่านมีเงื่อนไข', color: 'amber', border: 'border-amber-500', bg: 'bg-amber-50 text-amber-800' },
                                    { value: 'needs_repair', label: 'ชำรุด / ส่งซ่อม', color: 'rose', border: 'border-rose-500', bg: 'bg-rose-50 text-rose-800' },
                                    { value: 'fail', label: 'ไม่ผ่านการตรวจ', color: 'red', border: 'border-red-500', bg: 'bg-red-50 text-red-800' },
                                ].map((item) => (
                                    <button
                                        key={item.value}
                                        type="button"
                                        onClick={() => setData('overall_result', item.value)}
                                        className={`p-3 rounded-xl border text-xs font-bold transition-all text-center ${
                                            data.overall_result === item.value
                                                ? `${item.bg} ${item.border} shadow-xs ring-2 ring-cyan-500/20`
                                                : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50'
                                        }`}
                                    >
                                        {item.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label className="block text-xs font-semibold text-gray-700 mb-1">
                                    ข้อตรวจพบ / สภาพที่พบ (Findings)
                                </label>
                                <textarea
                                    rows={3}
                                    value={data.findings}
                                    onChange={(e) => setData('findings', e.target.value)}
                                    placeholder="เช่น ตรวจสภาพภายนอกปกติ ยางรองมีรอยเปื้อนเล็กน้อยได้ทำความสะอาดแล้ว"
                                    className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-gray-700 mb-1">
                                    ข้อเสนอแนะ / แผนการดำเนินการต่อ (Recommendations)
                                </label>
                                <textarea
                                    rows={3}
                                    value={data.recommendations}
                                    onChange={(e) => setData('recommendations', e.target.value)}
                                    placeholder="เช่น ควรเตรียมเบิกแบตเตอรี่สำรองในรอบ 3 เดือนหน้า"
                                    className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                                />
                            </div>
                        </div>
                    </div>

                    {/* Submit Actions */}
                    <div className="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                        <Link href={`/quality/medical-equipment/${profile.id}`}>
                            <button 
                                type="button" 
                                className="px-4 py-2 text-xs font-semibold bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 rounded-lg transition-colors"
                            >
                                ยกเลิก
                            </button>
                        </Link>
                        <Button 
                            type="submit" 
                            disabled={processing}
                            className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs px-6 shadow-md"
                        >
                            {processing ? 'กำลังบันทึกข้อมูล...' : 'บันทึกผลการตรวจสอบ'}
                        </Button>
                    </div>
                </form>

                {/* Live Camera Viewfinder Modal */}
                <LiveCameraModal
                    isOpen={isLiveCameraOpen}
                    onClose={() => setIsLiveCameraOpen(false)}
                    onCapture={handleLiveCameraCapture}
                />
            </div>
        </AppLayout>
    );
}
