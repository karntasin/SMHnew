import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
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
    Wrench,
    ArrowLeft, 
    Stethoscope,
    MapPin,
    Calendar,
    User,
    Layers,
    X,
    Search,
    ChevronDown
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import LiveCameraModal from './LiveCameraModal';

interface Props {
    profile: QualityMedicalProfile;
    asset: EnvAsset;
    templates: ChecklistTemplate[];
    defaultTemplateId?: number;
    users: UserOption[];
    currentUserId?: number;
    currentUserName?: string;
}

export default function ScanInspect({
    profile,
    asset,
    templates,
    defaultTemplateId,
    users,
    currentUserId,
    currentUserName = '',
}: Props) {
    const selectedTemplate = templates.find(t => t.id === defaultTemplateId) || templates[0];
    const [currentTemplateId, setCurrentTemplateId] = useState<number>(selectedTemplate?.id || 0);
    const activeTemplate = templates.find(t => t.id === currentTemplateId) || selectedTemplate;

    // User Search State
    const [userSearch, setUserSearch] = useState('');
    const [isUserDropdownOpen, setIsUserDropdownOpen] = useState(false);

    // Filter users by search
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
    });

    const handleSelectUser = (user: UserOption) => {
        setData('inspector_id', user.id);
        setData('inspector_name', user.name);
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

        const resultsArray = activeTemplate?.items.map(item => ({
            item_id: item.id,
            title: item.title,
            status: checklistAnswers[item.id]?.status || 'pass',
            value: checklistAnswers[item.id]?.value || undefined,
            note: checklistAnswers[item.id]?.note || undefined,
        })) || [];

        data.checklist_results = resultsArray;

        post(`/quality/medical-equipment/scan/${profile.qr_token}/inspect`, {
            forceFormData: true,
        });
    };

    return (
        <div className="min-h-screen bg-gray-50 text-gray-900 pb-16">
            <Head title={`ฟอร์มตรวจเช็คลิสต์: ${asset.name}`} />

            {/* Mobile Header */}
            <div className="bg-cyan-900 text-white px-4 py-3 sticky top-0 z-30 shadow-md">
                <div className="max-w-md mx-auto flex items-center justify-between">
                    <Link 
                        href={`/quality/medical-equipment/scan/${profile.qr_token}`}
                        className="inline-flex items-center gap-1.5 text-xs text-cyan-200 hover:text-white"
                    >
                        <ArrowLeft className="w-4 h-4" />
                        กลับหน้าข้อมูล
                    </Link>
                    <span className="text-xs font-bold truncate max-w-[180px]">
                        {asset.name}
                    </span>
                    <span className="text-3xs text-cyan-300 font-mono">
                        {profile.qr_token}
                    </span>
                </div>
            </div>

            <div className="max-w-md mx-auto px-4 pt-4 space-y-4">
                {/* Equipment Summary Banner */}
                <div className="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs space-y-2">
                    <div className="flex items-center justify-between">
                        <span className={`px-2.5 py-0.5 rounded-full text-3xs font-bold ${
                            profile.risk_level === 'A' ? 'bg-red-100 text-red-800' :
                            profile.risk_level === 'B' ? 'bg-amber-100 text-amber-800' :
                            'bg-blue-100 text-blue-800'
                        }`}>
                            Risk {profile.risk_level}
                        </span>
                        {profile.device_category && (
                            <span className="text-3xs font-medium text-cyan-700 bg-cyan-50 px-2 py-0.5 rounded">
                                {profile.device_category}
                            </span>
                        )}
                    </div>
                    <h2 className="text-sm font-bold text-gray-900 leading-snug">
                        {asset.name}
                    </h2>
                    <div className="flex flex-wrap gap-x-3 gap-y-1 text-2xs text-gray-500 pt-0.5">
                        {asset.stock_number && <span>เลขครุภัณฑ์: <strong className="text-gray-800">{asset.stock_number}</strong></span>}
                        {asset.issue_location && <span>แผนก: <strong className="text-cyan-800">{asset.issue_location}</strong></span>}
                    </div>
                </div>

                {/* Form Card */}
                <form onSubmit={handleSubmit} className="bg-white rounded-2xl border border-gray-200 p-4 shadow-xs space-y-5">
                    {/* 1. Inspector Selection from System Users (ลงชื่อผู้ตรวจจากระบบ User) */}
                    <div className="space-y-1.5 relative">
                        <label className="block text-xs font-bold text-gray-900 flex items-center justify-between">
                            <span className="flex items-center gap-1.5">
                                <User className="w-4 h-4 text-cyan-600" />
                                ลงชื่อผู้ตรวจเช็ค (เจ้าหน้าที่ / ช่าง) <span className="text-red-500">*</span>
                            </span>
                            <span className="text-3xs text-gray-400 font-normal">เลือกจากระบบ User</span>
                        </label>

                        {/* Selected User Display / Trigger Button */}
                        <div 
                            onClick={() => setIsUserDropdownOpen(!isUserDropdownOpen)}
                            className="w-full flex items-center justify-between p-2.5 bg-gray-50 hover:bg-cyan-50/40 rounded-xl border border-gray-300 cursor-pointer transition-colors"
                        >
                            <div className="truncate">
                                <div className="text-xs font-bold text-gray-900 truncate">
                                    {data.inspector_name || 'กรุณาเลือกผู้ตรวจเช็ค'}
                                </div>
                                {data.inspector_id && (
                                    <div className="text-3xs text-cyan-700 font-medium truncate">
                                        {users.find(u => u.id === data.inspector_id)?.position || 'บุคลากรโรงพยาบาล'}
                                    </div>
                                )}
                            </div>
                            <ChevronDown className={`w-4 h-4 text-gray-400 transition-transform ${isUserDropdownOpen ? 'rotate-180' : ''}`} />
                        </div>

                        {/* Dropdown Menu */}
                        {isUserDropdownOpen && (
                            <div className="absolute left-0 right-0 top-full mt-1.5 z-40 bg-white border border-gray-200 rounded-xl shadow-xl p-2 space-y-2">
                                <div className="relative">
                                    <Search className="w-3.5 h-3.5 text-gray-400 absolute left-2.5 top-1/2 -translate-y-1/2" />
                                    <input
                                        type="text"
                                        placeholder="พิมพ์ชื่อหรือตำแหน่งเพื่อค้นหา..."
                                        value={userSearch}
                                        onChange={(e) => setUserSearch(e.target.value)}
                                        className="w-full text-xs pl-8 pr-2 py-1.5 rounded-lg border border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                                        autoFocus
                                    />
                                </div>

                                <div className="max-h-52 overflow-y-auto divide-y divide-gray-100">
                                    {filteredUsers.length === 0 ? (
                                        <div className="p-3 text-center text-xs text-gray-400">
                                            ไม่พบรายชื่อผู้ใช้
                                        </div>
                                    ) : (
                                        filteredUsers.map((u) => (
                                            <div
                                                key={u.id}
                                                onClick={() => handleSelectUser(u)}
                                                className={`p-2 hover:bg-cyan-50/80 cursor-pointer rounded-lg text-left transition-colors ${
                                                    data.inspector_id === u.id ? 'bg-cyan-50 text-cyan-900 font-bold' : ''
                                                }`}
                                            >
                                                <div className="text-xs font-semibold text-gray-900">{u.name}</div>
                                                {u.position && (
                                                    <div className="text-3xs text-gray-500">{u.position}</div>
                                                )}
                                            </div>
                                        ))
                                    )}
                                </div>
                            </div>
                        )}
                        {errors.inspector_name && <p className="text-xs text-red-600">{errors.inspector_name}</p>}
                    </div>

                    {/* 2. Inspection Date & Type */}
                    <div className="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                วันที่ตรวจสอบ <span className="text-red-500">*</span>
                            </label>
                            <Input
                                type="date"
                                value={data.inspection_date}
                                onChange={(e) => setData('inspection_date', e.target.value)}
                                className="text-xs h-9"
                                required
                            />
                        </div>

                        <div>
                            <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                ประเภทการตรวจ <span className="text-red-500">*</span>
                            </label>
                            <select
                                value={data.inspection_type}
                                onChange={(e) => setData('inspection_type', e.target.value)}
                                className="w-full text-xs rounded-lg border-gray-300 h-9 bg-white"
                            >
                                <option value="pm">PM ตามวงรอบ</option>
                                <option value="routine">ตรวจประจำงวด</option>
                                <option value="calibration">สอบเทียบ (Cal)</option>
                                <option value="battery_gasket">เปลี่ยนถ่าน/ยางรอง</option>
                                <option value="emergency">ตรวจหลังซ่อม</option>
                            </select>
                        </div>
                    </div>

                    {/* 3. Checklist Items List */}
                    <div className="space-y-3 pt-2 border-t border-gray-100">
                        <div className="flex items-center justify-between">
                            <h3 className="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                                <Layers className="w-4 h-4 text-cyan-600" />
                                รายการเช็คลิสต์ตรวจสอบ ({activeTemplate?.items.length || 0} ข้อ)
                            </h3>
                            {templates.length > 1 && (
                                <select
                                    value={currentTemplateId}
                                    onChange={(e) => handleTemplateChange(Number(e.target.value))}
                                    className="text-3xs rounded-md border-gray-300 bg-white py-1"
                                >
                                    {templates.map(t => (
                                        <option key={t.id} value={t.id}>{t.name}</option>
                                    ))}
                                </select>
                            )}
                        </div>

                        <div className="space-y-2.5">
                            {activeTemplate?.items.map((item, idx) => {
                                const answer = checklistAnswers[item.id] || { status: 'pass' };
                                return (
                                    <div 
                                        key={item.id} 
                                        className={`p-3 rounded-xl border transition-colors ${
                                            answer.status === 'fail' 
                                                ? 'bg-rose-50/50 border-rose-200' 
                                                : 'bg-white border-gray-200'
                                        }`}
                                    >
                                        <div className="space-y-1 mb-2">
                                            <div className="flex items-start gap-1.5">
                                                <span className="w-4 h-4 rounded-full bg-cyan-100 text-cyan-800 flex items-center justify-center font-bold text-3xs shrink-0 mt-0.5">
                                                    {idx + 1}
                                                </span>
                                                <div className="text-xs font-semibold text-gray-900 leading-tight">
                                                    {item.title}
                                                </div>
                                            </div>
                                            {item.description && (
                                                <p className="text-3xs text-gray-500 pl-5 leading-normal">
                                                    {item.description}
                                                </p>
                                            )}
                                        </div>

                                        {/* Status Button Toggle */}
                                        <div className="grid grid-cols-3 gap-1.5 pt-1">
                                            <button
                                                type="button"
                                                onClick={() => handleItemStatusChange(item.id, 'pass')}
                                                className={`py-1.5 px-2 rounded-lg text-xs font-bold transition-colors flex items-center justify-center gap-1 ${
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
                                                className={`py-1.5 px-2 rounded-lg text-xs font-bold transition-colors flex items-center justify-center gap-1 ${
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
                                                className={`py-1.5 px-2 rounded-lg text-xs font-semibold transition-colors ${
                                                    answer.status === 'na'
                                                        ? 'bg-slate-300 text-slate-900 border border-slate-400 font-bold shadow-xs'
                                                        : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                                                }`}
                                            >
                                                N/A
                                            </button>
                                        </div>

                                        {/* Measurement value if number */}
                                        {item.type === 'number' && (
                                            <div className="mt-2 flex items-center gap-2">
                                                <span className="text-2xs text-gray-600">ค่าวัด ({item.unit || ''}):</span>
                                                <Input
                                                    type="text"
                                                    placeholder={`ระบุค่าวัด`}
                                                    value={answer.value || ''}
                                                    onChange={(e) => handleItemValueChange(item.id, e.target.value)}
                                                    className="w-32 text-xs h-7"
                                                />
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* 4. Action Alerts Checkboxes (เปลี่ยนชิ้นส่วน / สอบเทียบ) */}
                    <div className="bg-amber-50/70 rounded-xl p-3 border border-amber-200 space-y-2">
                        <div className="text-xs font-bold text-amber-950 flex items-center gap-1.5">
                            <AlertTriangle className="w-3.5 h-3.5 text-amber-700" />
                            บันทึกการเปลี่ยนชิ้นส่วนในรอบนี้
                        </div>

                        <div className="space-y-1.5">
                            {(profile.maintenance_parts_with_status || profile.maintenance_parts || []).map((part) => {
                                const isChecked = data.replaced_part_ids.includes(part.id);
                                return (
                                    <label key={part.id} className={`flex items-center gap-2 p-2 rounded-lg border cursor-pointer transition-colors ${
                                        isChecked ? 'bg-amber-100/70 border-amber-400' : 'bg-white border-amber-200 hover:bg-amber-50/40'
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
                                            className="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                        />
                                        <div className="text-xs font-semibold text-gray-900 flex items-center gap-1.5">
                                            <Wrench className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                                            <span>เปลี่ยน {part.name} แล้ว (+{part.cycle_months} ด.)</span>
                                        </div>
                                    </label>
                                );
                            })}

                            <label className={`flex items-center gap-2 p-2 rounded-lg border cursor-pointer transition-colors ${
                                data.action_calibrated ? 'bg-purple-100/70 border-purple-400' : 'bg-white border-amber-200 hover:bg-amber-50/40'
                            }`}>
                                <input
                                    type="checkbox"
                                    checked={data.action_calibrated}
                                    onChange={(e) => setData('action_calibrated', e.target.checked)}
                                    className="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                />
                                <div className="text-xs font-semibold text-gray-900 flex items-center gap-1.5">
                                    <Compass className="w-3.5 h-3.5 text-purple-600 shrink-0" />
                                    ทำการสอบเทียบแล้ว (+{profile.calibration_cycle_months || 12} ด.)
                                </div>
                            </label>
                        </div>
                    </div>

                    {/* 5. Photo Capture Section (ถ่ายภาพอุปกรณ์หลังตรวจเสร็จ) */}
                    <div className="bg-gray-50 rounded-xl p-3 border border-gray-200 space-y-2">
                        <div className="text-xs font-bold text-gray-900 flex items-center gap-1.5">
                            <Camera className="w-4 h-4 text-cyan-600" />
                            ภาพถ่ายอุปกรณ์หลังตรวจเสร็จ (Photo Evidence)
                        </div>

                        {photoPreview ? (
                            <div className="space-y-2">
                                <div className="relative group rounded-xl overflow-hidden border border-gray-200 w-full h-44 bg-gray-100">
                                    <img src={photoPreview} alt="พรีวิวภาพถ่าย" className="w-full h-full object-cover" />
                                    <button
                                        type="button"
                                        onClick={handleRemovePhoto}
                                        className="absolute top-2 right-2 p-1.5 bg-red-600 text-white rounded-full hover:bg-red-700 shadow-md"
                                        title="ลบภาพเพื่อถ่ายใหม่"
                                    >
                                        <X className="w-4 h-4" />
                                    </button>
                                </div>
                                <Input
                                    type="text"
                                    placeholder="คำอธิบายภาพ เช่น สภาพหลังตรวจพร้อมใช้"
                                    value={data.photo_notes}
                                    onChange={(e) => setData('photo_notes', e.target.value)}
                                    className="text-xs"
                                />
                            </div>
                        ) : (
                            <div className="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    onClick={() => setIsLiveCameraOpen(true)}
                                    className="flex flex-col items-center justify-center p-4 border-2 border-dashed border-cyan-400 hover:border-cyan-600 rounded-xl bg-white hover:bg-cyan-50/50 cursor-pointer transition-colors text-center"
                                >
                                    <Camera className="w-6 h-6 text-cyan-600 mb-1" />
                                    <span className="text-xs font-bold text-gray-900">เปิดกล้องถ่าย</span>
                                    <span className="text-3xs text-gray-500 mt-0.5">เปิดกล้องสดถ่ายทันที</span>
                                </button>

                                <label className="flex flex-col items-center justify-center p-4 border-2 border-dashed border-gray-300 hover:border-gray-400 rounded-xl bg-white hover:bg-gray-50 cursor-pointer transition-colors text-center">
                                    <Upload className="w-6 h-6 text-gray-400 mb-1" />
                                    <span className="text-xs font-bold text-gray-700">เลือกรูปภาพ</span>
                                    <span className="text-3xs text-gray-500 mt-0.5">จากคลังภาพในเครื่อง</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        onChange={handlePhotoChange}
                                        className="hidden"
                                    />
                                </label>
                            </div>
                        )}
                    </div>

                    {/* 6. Overall Result */}
                    <div className="space-y-2 pt-1">
                        <label className="block text-xs font-bold text-gray-900">
                            สรุปผลการตรวจสอบรวม <span className="text-red-500">*</span>
                        </label>
                        <div className="grid grid-cols-2 gap-2">
                            {[
                                { value: 'pass', label: 'ผ่าน (Pass)', bg: 'bg-emerald-600 text-white' },
                                { value: 'conditional_pass', label: 'ผ่านมีเงื่อนไข', bg: 'bg-amber-600 text-white' },
                                { value: 'needs_repair', label: 'ชำรุด / ส่งซ่อม', bg: 'bg-rose-600 text-white' },
                                { value: 'fail', label: 'ไม่ผ่านการตรวจ', bg: 'bg-red-700 text-white' },
                            ].map((res) => (
                                <button
                                    key={res.value}
                                    type="button"
                                    onClick={() => setData('overall_result', res.value)}
                                    className={`py-2 px-3 rounded-xl text-xs font-bold transition-all ${
                                        data.overall_result === res.value
                                            ? `${res.bg} shadow-md ring-2 ring-cyan-500/30`
                                            : 'bg-gray-100 text-gray-600 hover:bg-gray-200'
                                    }`}
                                >
                                    {res.label}
                                </button>
                            ))}
                        </div>
                    </div>

                    {/* Findings textarea */}
                    <div className="space-y-1">
                        <label className="block text-2xs font-semibold text-gray-700">
                            ข้อตรวจพบ / หมายเหตุ (Findings)
                        </label>
                        <textarea
                            rows={2}
                            value={data.findings}
                            onChange={(e) => setData('findings', e.target.value)}
                            placeholder="ระบุข้อตรวจพบ สภาพตัวเครื่อง หรือสิ่งที่สังเกตได้..."
                            className="w-full text-xs rounded-lg border-gray-300 focus:border-cyan-500 focus:ring-cyan-500"
                        />
                    </div>

                    {/* Submit Actions */}
                    <div className="pt-2 flex gap-2">
                        <Link 
                            href={`/quality/medical-equipment/scan/${profile.qr_token}`}
                            className="flex-1"
                        >
                            <button 
                                type="button" 
                                className="w-full text-xs h-12 rounded-xl bg-white text-gray-800 border border-gray-300 hover:bg-gray-100 font-bold shadow-xs transition-colors flex items-center justify-center"
                            >
                                ยกเลิก
                            </button>
                        </Link>
                        <Button 
                            type="submit" 
                            disabled={processing}
                            className="flex-1 w-full h-12 bg-cyan-600 hover:bg-cyan-700 text-white rounded-xl font-bold text-sm shadow-md"
                        >
                            {processing ? 'กำลังบันทึก...' : 'บันทึกผลการตรวจสอบ'}
                        </Button>
                    </div>
                </form>
            </div>

            {/* Live Camera Viewfinder Modal */}
            <LiveCameraModal
                isOpen={isLiveCameraOpen}
                onClose={() => setIsLiveCameraOpen(false)}
                onCapture={handleLiveCameraCapture}
            />
        </div>
    );
}
