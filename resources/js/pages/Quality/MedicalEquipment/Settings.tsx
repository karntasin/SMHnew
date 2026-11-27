import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import MedicalEquipmentSubNav from './MedicalEquipmentSubNav';
import { ChecklistTemplate, ChecklistItem, MasterPartPreset } from './types';
import { 
    Settings as SettingsIcon, 
    Layers, 
    Plus, 
    Trash2, 
    Edit2, 
    CheckCircle2, 
    AlertTriangle, 
    RefreshCw, 
    Clock, 
    Wrench,
    Package,
    Compass, 
    Save, 
    X,
    FileText
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface Props {
    templates: ChecklistTemplate[];
    settings: Record<string, string>;
    masterParts?: MasterPartPreset[];
    totalProfiles: number;
}

export default function Settings({ templates, settings, masterParts = [], totalProfiles }: Props) {
    // Master Parts State
    const [partsList, setPartsList] = useState<MasterPartPreset[]>(() => {
        if (masterParts && masterParts.length > 0) return masterParts;
        return [
            { id: 'm1', name: 'แบตเตอรี่ / ถ่านสำรอง', default_cycle_months: 12 },
            { id: 'm2', name: 'ปะเก็น / ยางรอง / ซีลกันรั่ว', default_cycle_months: 6 },
            { id: 'm3', name: 'ไส้กรองอากาศ / HEPA Filter', default_cycle_months: 6 },
            { id: 'm4', name: 'เซ็นเซอร์ออกซิเจน (O2 Sensor)', default_cycle_months: 12 },
            { id: 'm5', name: 'ท่อยางซิลิโคน / สายดูดเสมหะ', default_cycle_months: 3 },
            { id: 'm6', name: 'หลอดไฟส่องตรวจ / หลอดผ่าตัด', default_cycle_months: 12 },
            { id: 'm7', name: 'แผ่นแปะขั้วหัวใจ (Defib Pads)', default_cycle_months: 24 },
        ];
    });

    const [newPartName, setNewPartName] = useState('');
    const [newPartCycle, setNewPartCycle] = useState('6');
    const [isAddingPart, setIsAddingPart] = useState(false);

    // Settings Form
    const settingsForm = useForm({
        lead_days_upcoming: settings.lead_days_upcoming || '30',
        lead_days_urgent: settings.lead_days_urgent || '7',
        default_pm_cycle_a: settings.default_pm_cycle_a || '3',
        default_pm_cycle_b: settings.default_pm_cycle_b || '6',
        default_pm_cycle_c: settings.default_pm_cycle_c || '12',
        default_cal_cycle: settings.default_cal_cycle || '12',
        master_maintenance_parts: partsList,
    });

    const [isSyncing, setIsSyncing] = useState(false);

    // Template Modal State
    const [editingTemplate, setEditingTemplate] = useState<ChecklistTemplate | null>(null);
    const [isModalOpen, setIsModalOpen] = useState(false);

    const templateForm = useForm({
        id: undefined as number | undefined,
        name: '',
        category: '',
        risk_level: 'B',
        is_default: false,
        is_active: true,
        items: [] as ChecklistItem[],
    });

    const openCreateTemplate = () => {
        setEditingTemplate(null);
        templateForm.setData({
            id: undefined,
            name: '',
            category: 'ทั่วไป',
            risk_level: 'B',
            is_default: false,
            is_active: true,
            items: [
                { id: 'i1', title: 'ตรวจสภาพภายนอกตัวเครื่อง', type: 'pass_fail', is_required: true },
                { id: 'i2', title: 'ตรวจสายไฟและปลั๊กไฟ', type: 'pass_fail', is_required: true },
                { id: 'i3', title: 'ทดสอบฟังก์ชันการทำงาน', type: 'pass_fail', is_required: true },
            ],
        });
        setIsModalOpen(true);
    };

    const openEditTemplate = (tmpl: ChecklistTemplate) => {
        setEditingTemplate(tmpl);
        templateForm.setData({
            id: tmpl.id,
            name: tmpl.name,
            category: tmpl.category || '',
            risk_level: tmpl.risk_level || 'B',
            is_default: tmpl.is_default,
            is_active: tmpl.is_active,
            items: [...tmpl.items],
        });
        setIsModalOpen(true);
    };

    const handleAddItem = () => {
        const newItem: ChecklistItem = {
            id: `item_${Date.now()}`,
            title: '',
            description: '',
            type: 'pass_fail',
            is_required: true,
        };
        templateForm.setData('items', [...templateForm.data.items, newItem]);
    };

    const handleRemoveItem = (index: number) => {
        const updated = templateForm.data.items.filter((_, i) => i !== index);
        templateForm.setData('items', updated);
    };

    const handleItemChange = (index: number, field: keyof ChecklistItem, val: any) => {
        const updated = [...templateForm.data.items];
        updated[index] = { ...updated[index], [field]: val };
        templateForm.setData('items', updated);
    };

    const handleSaveTemplate = (e: React.FormEvent) => {
        e.preventDefault();
        templateForm.post('/quality/medical-equipment/templates', {
            onSuccess: () => {
                setIsModalOpen(false);
            },
        });
    };

    const handleDeleteTemplate = (id: number) => {
        if (confirm('ต้องการลบเทมเพลตเช็คลิสต์นี้ใช่หรือไม่?')) {
            router.delete(`/quality/medical-equipment/templates/${id}`);
        }
    };

    const handleAddMasterPart = () => {
        if (!newPartName.trim()) return;
        const newPart: MasterPartPreset = {
            id: `m_${Date.now()}`,
            name: newPartName.trim(),
            default_cycle_months: parseInt(newPartCycle, 10) || 6,
        };
        const updated = [...partsList, newPart];
        setPartsList(updated);
        settingsForm.setData('master_maintenance_parts', updated);
        setNewPartName('');
        setNewPartCycle('6');
        setIsAddingPart(false);
    };

    const handleDeleteMasterPart = (id: string) => {
        const updated = partsList.filter(p => p.id !== id);
        setPartsList(updated);
        settingsForm.setData('master_maintenance_parts', updated);
    };

    const handleSaveSettings = (e: React.FormEvent) => {
        e.preventDefault();
        settingsForm.transform((data) => ({
            ...data,
            master_maintenance_parts: partsList,
        })).post('/quality/medical-equipment/settings');
    };

    const handleSyncEnv = () => {
        if (confirm('ต้องการดึงและซิงค์ข้อมูลครุภัณฑ์สายแพทย์ทั้งหมดจาก ENV ใช่หรือไม่?')) {
            setIsSyncing(true);
            router.post('/quality/medical-equipment/sync-env', {}, {
                onFinish: () => setIsSyncing(false),
            });
        }
    };

    return (
        <AppLayout>
            <Head title="ตั้งค่าระบบเครื่องมือแพทย์ - ศูนย์พัฒนาคุณภาพ" />
            <MedicalEquipmentSubNav currentTab="settings" />

            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h2 className="text-xl font-bold text-gray-900 tracking-tight flex items-center gap-2">
                            <SettingsIcon className="w-5 h-5 text-cyan-600" />
                            ตั้งค่าระบบเครื่องมือทางการแพทย์ (System Settings)
                        </h2>
                        <p className="text-xs text-gray-500 mt-0.5">
                            กำหนดค่าวงรอบการบำรุงรักษา เกณฑ์แจ้งเตือน และแบบฟอร์มเช็คลิสต์สำหรับช่างและเจ้าหน้าที่
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button 
                            variant="secondary" 
                            onClick={handleSyncEnv}
                            disabled={isSyncing}
                            className="text-xs bg-gray-100 hover:bg-gray-200 text-gray-800"
                        >
                            <RefreshCw className={`w-3.5 h-3.5 mr-1.5 ${isSyncing ? 'animate-spin' : ''}`} />
                            ซิงค์ข้อมูลกับ ENV ({totalProfiles} เครื่อง)
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {/* 1. General System Parameters (1 col) */}
                    <div className="space-y-6">
                        <form onSubmit={handleSaveSettings} className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-4">
                            <div className="border-b border-gray-100 pb-3">
                                <h3 className="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                                    <Clock className="w-4 h-4 text-cyan-600" />
                                    วงรอบและเกณฑ์การแจ้งเตือน
                                </h3>
                                <p className="text-2xs text-gray-500">
                                    กำหนดวันแจ้งเตือนล่วงหน้า และวงรอบเริ่มต้น
                                </p>
                            </div>

                            <div className="space-y-3 text-xs">
                                <div>
                                    <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                        แจ้งเตือนล่วงหน้า (วัน)
                                    </label>
                                    <Input
                                        type="number"
                                        value={settingsForm.data.lead_days_upcoming}
                                        onChange={(e) => settingsForm.setData('lead_days_upcoming', e.target.value)}
                                        className="text-xs"
                                        required
                                    />
                                    <span className="text-3xs text-gray-400">จะขึ้นเตือน "ครบกำหนดใน 30 วัน"</span>
                                </div>

                                <div className="pt-2 border-t border-gray-100 space-y-2">
                                    <span className="text-2xs font-bold text-gray-700 block">
                                        วงรอบ PM ตามระดับความเสี่ยง (เดือน):
                                    </span>
                                    <div className="grid grid-cols-3 gap-2">
                                        <div>
                                            <span className="text-3xs text-red-600 font-bold block mb-1">Risk A:</span>
                                            <Input
                                                type="number"
                                                value={settingsForm.data.default_pm_cycle_a}
                                                onChange={(e) => settingsForm.setData('default_pm_cycle_a', e.target.value)}
                                                className="text-xs"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <span className="text-3xs text-amber-600 font-bold block mb-1">Risk B:</span>
                                            <Input
                                                type="number"
                                                value={settingsForm.data.default_pm_cycle_b}
                                                onChange={(e) => settingsForm.setData('default_pm_cycle_b', e.target.value)}
                                                className="text-xs"
                                                required
                                            />
                                        </div>
                                        <div>
                                            <span className="text-3xs text-blue-600 font-bold block mb-1">Risk C:</span>
                                            <Input
                                                type="number"
                                                value={settingsForm.data.default_pm_cycle_c}
                                                onChange={(e) => settingsForm.setData('default_pm_cycle_c', e.target.value)}
                                                className="text-xs"
                                                required
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="pt-2 border-t border-gray-100 space-y-2">
                                    <span className="text-2xs font-bold text-gray-700 block">
                                        วงรอบการสอบเทียบมาตรฐาน (Calibration):
                                    </span>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-2xs text-gray-600 flex items-center gap-1">
                                            <Compass className="w-3.5 h-3.5 text-purple-600" />
                                            สอบเทียบความเที่ยงตรง:
                                        </span>
                                        <div className="w-24">
                                            <Input
                                                type="number"
                                                value={settingsForm.data.default_cal_cycle}
                                                onChange={(e) => settingsForm.setData('default_cal_cycle', e.target.value)}
                                                className="text-xs text-right"
                                            />
                                        </div>
                                    </div>
                                    <p className="text-3xs text-gray-400">
                                        * วงรอบการเปลี่ยนชิ้นส่วนสิ้นเปลือง (ถ่าน, ยางรอง, ไส้กรอง, เซ็นเซอร์ ฯลฯ) กำหนดได้อิสระที่การ์ดด้านขวา
                                    </p>
                                </div>
                            </div>

                            <Button 
                                type="submit" 
                                disabled={settingsForm.processing}
                                className="w-full bg-cyan-600 hover:bg-cyan-700 text-white text-xs mt-2"
                            >
                                <Save className="w-3.5 h-3.5 mr-1.5" />
                                บันทึกการตั้งค่าระบบ
                            </Button>
                        </form>
                    </div>

                    {/* 2. Right Side: Master Parts + Checklist Templates Manager (2 cols) */}
                    <div className="lg:col-span-2 space-y-6">
                        {/* Master Parts Catalog Card */}
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-4">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <h3 className="text-base font-bold text-gray-900 flex items-center gap-2">
                                        <Wrench className="w-4 h-4 text-cyan-600" />
                                        รายการชิ้นส่วนหรืออุปกรณ์สิ้นเปลืองมาตรฐาน (Master Maintenance Parts)
                                    </h3>
                                    <p className="text-xs text-gray-500">
                                        กำหนดชื่อชิ้นส่วนและรอบเดือนมาตรฐาน เพื่อให้เลือกใช้ได้ง่ายเมื่อตั้งค่าเครื่องมือแพทย์แต่ละเครื่อง
                                    </p>
                                </div>
                                <Button 
                                    type="button"
                                    onClick={() => setIsAddingPart(true)}
                                    className="bg-cyan-700 hover:bg-cyan-800 text-white text-xs shrink-0"
                                >
                                    <Plus className="w-3.5 h-3.5 mr-1" />
                                    เพิ่มชิ้นส่วนใหม่
                                </Button>
                            </div>

                            {/* Add Part Form Inline */}
                            {isAddingPart && (
                                <div className="p-3 bg-cyan-50/50 rounded-xl border border-cyan-200 flex flex-col sm:flex-row items-center gap-3 animate-in fade-in">
                                    <div className="flex-1 w-full">
                                        <label className="block text-3xs font-bold text-cyan-900 mb-1">ชื่อชิ้นส่วน / อุปกรณ์สิ้นเปลือง:</label>
                                        <Input
                                            type="text"
                                            placeholder="เช่น ไส้กรอง HEPA, เซ็นเซอร์ O2, แบตเตอรี่, ท่อยางซิลิโคน"
                                            value={newPartName}
                                            onChange={(e) => setNewPartName(e.target.value)}
                                            className="text-xs bg-white h-8"
                                            autoFocus
                                        />
                                    </div>
                                    <div className="w-full sm:w-32">
                                        <label className="block text-3xs font-bold text-cyan-900 mb-1">รอบเปลี่ยน (เดือน):</label>
                                        <Input
                                            type="number"
                                            value={newPartCycle}
                                            onChange={(e) => setNewPartCycle(e.target.value)}
                                            className="text-xs bg-white h-8 text-center"
                                            min={1}
                                            max={120}
                                        />
                                    </div>
                                    <div className="flex items-center gap-1.5 self-end shrink-0 pt-2 sm:pt-4">
                                        <Button
                                            type="button"
                                            onClick={handleAddMasterPart}
                                            className="bg-cyan-700 hover:bg-cyan-800 text-white text-xs h-8 px-3"
                                        >
                                            บันทึก
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setIsAddingPart(false)}
                                            className="text-xs h-8 px-2"
                                        >
                                            ยกเลิก
                                        </Button>
                                    </div>
                                </div>
                            )}

                            {/* Parts List Grid */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                {partsList.map((part) => (
                                    <div 
                                        key={part.id} 
                                        className="flex items-center justify-between p-2.5 rounded-xl border border-gray-200 bg-gray-50/60 hover:bg-white hover:border-cyan-300 transition-colors"
                                    >
                                        <div className="space-y-0.5">
                                            <span className="text-xs font-bold text-gray-900 block">
                                                {part.name}
                                            </span>
                                            <span className="text-3xs text-cyan-800 font-semibold bg-cyan-100/70 px-1.5 py-0.2 rounded inline-block">
                                                รอบมาตรฐาน: ทุก {part.default_cycle_months} เดือน
                                            </span>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => handleDeleteMasterPart(part.id)}
                                            className="p-1 text-gray-400 hover:text-red-600 rounded hover:bg-red-50 transition-colors"
                                            title="ลบรายการชิ้นส่วนนี้"
                                        >
                                            <Trash2 className="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Checklist Templates Manager */}
                        <div className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs flex items-center justify-between">
                            <div>
                                <h3 className="text-base font-bold text-gray-900 flex items-center gap-2">
                                    <Layers className="w-4 h-4 text-cyan-600" />
                                    แบบฟอร์มเช็คลิสต์ตรวจเช็ค (Checklist Templates)
                                </h3>
                                <p className="text-xs text-gray-500">
                                    ชุดข้อคำถามที่ช่างจะใช้ตรวจเช็คเครื่องมือแพทย์แต่ละประเภท
                                </p>
                            </div>
                            <Button 
                                onClick={openCreateTemplate}
                                className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs shadow-xs"
                            >
                                <Plus className="w-3.5 h-3.5 mr-1" />
                                เพิ่มแบบฟอร์มใหม่
                            </Button>
                        </div>

                        {/* Templates List */}
                        <div className="space-y-3">
                            {templates.map((tmpl) => (
                                <div 
                                    key={tmpl.id} 
                                    className="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs hover:border-cyan-300 transition-colors space-y-3"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <div className="flex items-center gap-2">
                                                <h4 className="font-bold text-gray-900 text-sm">
                                                    {tmpl.name}
                                                </h4>
                                                {tmpl.is_default && (
                                                    <span className="px-2 py-0.5 rounded-full text-3xs font-extrabold bg-cyan-100 text-cyan-800">
                                                        ค่าเริ่มต้น
                                                    </span>
                                                )}
                                                {tmpl.risk_level && (
                                                    <span className="px-2 py-0.5 rounded text-3xs font-bold bg-gray-100 text-gray-700">
                                                        Risk {tmpl.risk_level}
                                                    </span>
                                                )}
                                            </div>
                                            {tmpl.category && (
                                                <div className="text-2xs text-gray-500">
                                                    หมวดหมู่: <strong className="text-gray-700">{tmpl.category}</strong>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-1.5 shrink-0">
                                            <Button 
                                                variant="outline" 
                                                size="sm" 
                                                onClick={() => openEditTemplate(tmpl)}
                                                className="text-xs h-7 px-2.5"
                                            >
                                                <Edit2 className="w-3 h-3 mr-1" /> แก้ไข
                                            </Button>
                                            {!tmpl.is_default && (
                                                <Button 
                                                    variant="ghost" 
                                                    size="sm" 
                                                    onClick={() => handleDeleteTemplate(tmpl.id)}
                                                    className="text-xs h-7 px-2 text-rose-600 hover:bg-rose-50"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </Button>
                                            )}
                                        </div>
                                    </div>

                                    {/* Items preview */}
                                    <div className="border border-gray-100 rounded-xl bg-gray-50/50 p-3">
                                        <div className="text-3xs font-bold text-gray-400 uppercase tracking-wider mb-2">
                                            รายการเช็คลิสต์ ({tmpl.items.length} หัวข้อ):
                                        </div>
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-xs text-gray-700">
                                            {tmpl.items.map((item, i) => (
                                                <div key={item.id || i} className="flex items-center gap-1.5 text-2xs truncate">
                                                    <span className="w-4 h-4 rounded-full bg-cyan-100 text-cyan-800 text-3xs flex items-center justify-center font-bold shrink-0">
                                                        {i + 1}
                                                    </span>
                                                    <span className="truncate">{item.title}</span>
                                                    <span className="text-3xs text-gray-400 font-mono">
                                                        ({item.type === 'pass_fail' ? 'Pass/Fail' : item.type === 'number' ? `ค่าวัด ${item.unit || ''}` : 'ข้อความ'})
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </div>

            {/* Template Edit / Create Modal */}
            {isModalOpen && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <div className="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 space-y-4 shadow-2xl animate-in fade-in zoom-in-95">
                        <div className="flex items-center justify-between pb-3 border-b border-gray-100">
                            <h3 className="font-bold text-gray-900 text-base flex items-center gap-2">
                                <Layers className="w-5 h-5 text-cyan-600" />
                                {editingTemplate ? 'แก้ไขแบบฟอร์มเช็คลิสต์' : 'สร้างแบบฟอร์มเช็คลิสต์ใหม่'}
                            </h3>
                            <button 
                                onClick={() => setIsModalOpen(false)}
                                className="p-1 rounded-lg text-gray-400 hover:text-gray-600 hover:bg-gray-100"
                            >
                                <X className="w-5 h-5" />
                            </button>
                        </div>

                        <form onSubmit={handleSaveTemplate} className="space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div className="sm:col-span-2">
                                    <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                        ชื่อแบบฟอร์มเช็คลิสต์ <span className="text-red-500">*</span>
                                    </label>
                                    <Input
                                        type="text"
                                        placeholder="เช่น แบบตรวจเช็คเครื่องกระตุกหัวใจและสัญญาณชีพ"
                                        value={templateForm.data.name}
                                        onChange={(e) => templateForm.setData('name', e.target.value)}
                                        className="text-xs"
                                        required
                                    />
                                </div>

                                <div>
                                    <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                        หมวดหมู่อุปกรณ์
                                    </label>
                                    <Input
                                        type="text"
                                        placeholder="เช่น ช่วยชีวิต / ทางเดินหายใจ / ทั่วไป"
                                        value={templateForm.data.category}
                                        onChange={(e) => templateForm.setData('category', e.target.value)}
                                        className="text-xs"
                                    />
                                </div>

                                <div>
                                    <label className="block text-2xs font-semibold text-gray-700 mb-1">
                                        ระดับความเสี่ยงที่แนะนำ
                                    </label>
                                    <select
                                        value={templateForm.data.risk_level}
                                        onChange={(e) => templateForm.setData('risk_level', e.target.value)}
                                        className="w-full text-xs rounded-lg border-gray-300"
                                    >
                                        <option value="A">Risk A - สูง</option>
                                        <option value="B">Risk B - กลาง</option>
                                        <option value="C">Risk C - ต่ำ</option>
                                    </select>
                                </div>
                            </div>

                            <label className="flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer pt-1">
                                <input
                                    type="checkbox"
                                    checked={templateForm.data.is_default}
                                    onChange={(e) => templateForm.setData('is_default', e.target.checked)}
                                    className="rounded border-gray-300 text-cyan-600 focus:ring-cyan-500"
                                />
                                ตั้งเป็นแบบฟอร์มเริ่มต้นของระบบ
                            </label>

                            {/* Dynamic Items Builder */}
                            <div className="space-y-3 pt-2 border-t border-gray-100">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-bold text-gray-900">
                                        รายการหัวข้อตรวจสอบ ({templateForm.data.items.length} ข้อ):
                                    </span>
                                    <Button 
                                        type="button" 
                                        size="sm" 
                                        onClick={handleAddItem}
                                        className="text-2xs h-7 bg-cyan-50 text-cyan-800 hover:bg-cyan-100 border border-cyan-200"
                                    >
                                        <Plus className="w-3 h-3 mr-1" /> เพิ่มหัวข้อ
                                    </Button>
                                </div>

                                <div className="space-y-2.5 max-h-64 overflow-y-auto pr-1">
                                    {templateForm.data.items.map((item, idx) => (
                                        <div key={item.id || idx} className="p-3 bg-gray-50 rounded-xl border border-gray-200 space-y-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="w-5 h-5 rounded-full bg-cyan-600 text-white font-bold text-3xs flex items-center justify-center">
                                                    {idx + 1}
                                                </span>
                                                <Input
                                                    type="text"
                                                    placeholder="ชื่อหัวข้อตรวจสอบ เช่น สภาพสายไฟและปลั๊ก"
                                                    value={item.title}
                                                    onChange={(e) => handleItemChange(idx, 'title', e.target.value)}
                                                    className="text-xs flex-1 h-8 bg-white"
                                                    required
                                                />
                                                <select
                                                    value={item.type}
                                                    onChange={(e) => handleItemChange(idx, 'type', e.target.value)}
                                                    className="text-2xs rounded-lg border-gray-300 h-8 bg-white"
                                                >
                                                    <option value="pass_fail">ผ่าน/ไม่ผ่าน</option>
                                                    <option value="number">ค่าวัดตัวเลข</option>
                                                    <option value="text">ข้อความ</option>
                                                </select>
                                                <button
                                                    type="button"
                                                    onClick={() => handleRemoveItem(idx)}
                                                    className="p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-red-50"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </button>
                                            </div>

                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2 text-2xs pl-7">
                                                <Input
                                                    type="text"
                                                    placeholder="คำอธิบายเพิ่มเติมหรือเกณฑ์การตรวจ"
                                                    value={item.description || ''}
                                                    onChange={(e) => handleItemChange(idx, 'description', e.target.value)}
                                                    className="text-2xs h-7 bg-white"
                                                />
                                                {item.type === 'number' && (
                                                    <Input
                                                        type="text"
                                                        placeholder="หน่วยวัด เช่น mmHg, mA, Joules"
                                                        value={item.unit || ''}
                                                        onChange={(e) => handleItemChange(idx, 'unit', e.target.value)}
                                                        className="text-2xs h-7 bg-white"
                                                    />
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>

                            <div className="flex items-center justify-end gap-2 pt-4 border-t border-gray-100">
                                <Button 
                                    type="button" 
                                    variant="outline" 
                                    onClick={() => setIsModalOpen(false)}
                                    className="text-xs"
                                >
                                    ยกเลิก
                                </Button>
                                <Button 
                                    type="submit" 
                                    disabled={templateForm.processing}
                                    className="bg-cyan-600 hover:bg-cyan-700 text-white text-xs px-5"
                                >
                                    {templateForm.processing ? 'กำลังบันทึก...' : 'บันทึกแบบฟอร์ม'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
