import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import {
    BookOpen,
    CheckCircle2,
    Layers,
    FileText,
    Sparkles,
    AlertCircle,
    Info,
    Edit2,
    Plus,
    Trash2,
    RotateCcw,
    Check,
    Search,
    SlidersHorizontal,
    Settings,
    ShieldAlert,
    HelpCircle,
    Save,
    X,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { cn } from '@/lib/utils';
import { QualityPage, Panel, qualityInput } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import axios from '@/lib/axios';
import { toast } from 'sonner';

interface Criteria {
    id: number;
    mra2_category_id: number;
    code: string;
    name: string;
    name_en?: string | null;
    description?: string | null;
    audit_guide?: string | null;
    max_score: number;
    sort_order: number;
    is_required: boolean;
    is_bonus: boolean;
    is_deduction: boolean;
    is_active: boolean;
}

interface Category {
    id: number;
    code: string;
    audit_type: string;
    section_key: string;
    name: string;
    hint?: string | null;
    weight: number | string;
    sort_order: number;
    is_conditional: boolean;
    is_required_section: boolean;
    is_active: boolean;
    criteria: Criteria[];
}

interface Props {
    opdCategories: Category[];
    ipdCategories: Category[];
}

export default function Mra2Guide({ opdCategories, ipdCategories }: Props) {
    const [activeTab, setActiveTab] = useState<'opd' | 'ipd'>('opd');
    const [searchQuery, setSearchQuery] = useState('');

    // Modal state for editing criteria
    const [editingCriteria, setEditingCriteria] = useState<Criteria | null>(null);
    const [criteriaForm, setCriteriaForm] = useState({
        name: '',
        audit_guide: '',
        max_score: 1,
        is_required: true,
        is_bonus: false,
        is_deduction: false,
        is_active: true,
    });
    const [savingCriteria, setSavingCriteria] = useState(false);

    // Modal state for adding new criteria
    const [addingToCategory, setAddingToCategory] = useState<Category | null>(null);
    const [newCriteriaForm, setNewCriteriaForm] = useState({
        name: '',
        code: '',
        audit_guide: '',
        max_score: 1,
        is_required: true,
        is_bonus: false,
        is_deduction: false,
        is_active: true,
    });
    const [savingNewCriteria, setSavingNewCriteria] = useState(false);

    // Modal state for editing category
    const [editingCategory, setEditingCategory] = useState<Category | null>(null);
    const [categoryForm, setCategoryForm] = useState({
        name: '',
        hint: '',
        weight: '1.00',
        is_active: true,
    });
    const [savingCategory, setSavingCategory] = useState(false);

    // Modal state for deleting criteria
    const [deletingCriteria, setDeletingCriteria] = useState<Criteria | null>(null);
    const [deletingLoading, setDeletingLoading] = useState(false);

    // Reset criteria modal state
    const [showResetConfirm, setShowResetConfirm] = useState(false);
    const [resetting, setResetting] = useState(false);

    // Helper: open edit criteria modal
    const handleOpenEditCriteria = (crit: Criteria) => {
        setEditingCriteria(crit);
        setCriteriaForm({
            name: crit.name,
            audit_guide: crit.audit_guide || '',
            max_score: crit.max_score || 1,
            is_required: crit.is_required,
            is_bonus: crit.is_bonus,
            is_deduction: crit.is_deduction,
            is_active: crit.is_active,
        });
    };

    // Submit edit criteria
    const handleSaveCriteria = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingCriteria) return;

        setSavingCriteria(true);
        try {
            const res = await axios.put(route('mra2.criteria.update', editingCriteria.id), criteriaForm);
            toast.success(res.data.message || 'บันทึกการแก้ไขเกณฑ์สำเร็จ');
            setEditingCriteria(null);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error(err.response?.data?.message || 'เกิดข้อผิดพลาดในการบันทึกเกณฑ์');
        } finally {
            setSavingCriteria(false);
        }
    };

    // Helper: open add new criteria modal
    const handleOpenAddCriteria = (cat: Category) => {
        setAddingToCategory(cat);
        setNewCriteriaForm({
            name: '',
            code: '',
            audit_guide: '',
            max_score: 1,
            is_required: true,
            is_bonus: false,
            is_deduction: false,
            is_active: true,
        });
    };

    // Submit add new criteria
    const handleSaveNewCriteria = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!addingToCategory) return;

        setSavingNewCriteria(true);
        try {
            const res = await axios.post(route('mra2.criteria.store', addingToCategory.id), newCriteriaForm);
            toast.success(res.data.message || 'เพิ่มเกณฑ์ใหม่สำเร็จ');
            setAddingToCategory(null);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error(err.response?.data?.message || 'เกิดข้อผิดพลาดในการเพิ่มเกณฑ์');
        } finally {
            setSavingNewCriteria(false);
        }
    };

    // Helper: open edit category modal
    const handleOpenEditCategory = (cat: Category) => {
        setEditingCategory(cat);
        setCategoryForm({
            name: cat.name,
            hint: cat.hint || '',
            weight: String(cat.weight || '1.00'),
            is_active: cat.is_active,
        });
    };

    // Submit edit category
    const handleSaveCategory = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingCategory) return;

        setSavingCategory(true);
        try {
            const res = await axios.put(route('mra2.categories.update', editingCategory.id), categoryForm);
            toast.success(res.data.message || 'บันทึกข้อมูลหมวดสำเร็จ');
            setEditingCategory(null);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error(err.response?.data?.message || 'เกิดข้อผิดพลาดในการบันทึกหมวด');
        } finally {
            setSavingCategory(false);
        }
    };

    // Quick Toggle criteria active/inactive
    const handleToggleActive = async (crit: Criteria) => {
        try {
            await axios.put(route('mra2.criteria.update', crit.id), {
                name: crit.name,
                audit_guide: crit.audit_guide,
                max_score: crit.max_score,
                is_required: crit.is_required,
                is_bonus: crit.is_bonus,
                is_deduction: crit.is_deduction,
                is_active: !crit.is_active,
            });
            toast.success(`${crit.is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน'} เกณฑ์ "${crit.name}" แล้ว`);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error('ไม่สามารถเปลี่ยนสถานะเกณฑ์ได้');
        }
    };

    // Confirm Delete Criteria
    const handleConfirmDeleteCriteria = async () => {
        if (!deletingCriteria) return;

        setDeletingLoading(true);
        try {
            const res = await axios.delete(route('mra2.criteria.destroy', deletingCriteria.id));
            toast.success(res.data.message || 'ลบเกณฑ์สำเร็จ');
            setDeletingCriteria(null);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error(err.response?.data?.message || 'เกิดข้อผิดพลาดในการลบเกณฑ์');
        } finally {
            setDeletingLoading(false);
        }
    };

    // Confirm Reset to Standards
    const handleConfirmReset = async () => {
        setResetting(true);
        try {
            const res = await axios.post(route('mra2.criteria.reset'));
            toast.success(res.data.message || 'คืนค่าเกณฑ์มาตรฐานสำเร็จ');
            setShowResetConfirm(false);
            router.reload({ preserveScroll: true });
        } catch (err: any) {
            toast.error(err.response?.data?.error || 'เกิดข้อผิดพลาดในการคืนค่าเกณฑ์');
        } finally {
            setResetting(false);
        }
    };

    // Filter categories & criteria based on search query
    const currentCategories = activeTab === 'opd' ? opdCategories : ipdCategories;
    const filteredCategories = currentCategories
        .map((cat) => {
            if (!searchQuery.trim()) return cat;
            const q = searchQuery.toLowerCase();
            const matchedCategory =
                cat.name.toLowerCase().includes(q) ||
                (cat.hint && cat.hint.toLowerCase().includes(q)) ||
                cat.code.toLowerCase().includes(q);

            const filteredCriteria = cat.criteria.filter(
                (crit) =>
                    crit.name.toLowerCase().includes(q) ||
                    crit.code.toLowerCase().includes(q) ||
                    (crit.audit_guide && crit.audit_guide.toLowerCase().includes(q))
            );

            if (matchedCategory || filteredCriteria.length > 0) {
                return {
                    ...cat,
                    criteria: matchedCategory ? cat.criteria : filteredCriteria,
                };
            }
            return null;
        })
        .filter(Boolean) as Category[];

    // Calculate total scores
    const totalActiveCriteria = currentCategories.reduce(
        (sum, cat) => sum + cat.criteria.filter((c) => c.is_active).length,
        0
    );
    const totalMaxScore = currentCategories.reduce(
        (sum, cat) =>
            sum +
            cat.criteria
                .filter((c) => c.is_active && !c.is_deduction && !c.is_bonus)
                .reduce((cSum, c) => cSum + Number(c.max_score), 0),
        0
    );

    return (
        <QualityPage
            tone="emerald"
            icon={BookOpen}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="คู่มือ & ตั้งค่าเกณฑ์การตรวจประเมินเวชระเบียน 2563"
            subtitle="ตั้งค่าหัวข้อการตรวจ กำหนดคะแนนเต็ม เกณฑ์บังคับ เกณฑ์โบนัส และคำแนะนำการตรวจประเมิน (OPD / IPD)"
            breadcrumbs={mra2Breadcrumbs({ title: 'คู่มือและตั้งค่าเกณฑ์', href: route('mra2.guide') })}
            subNav={<Mra2SubNav active="mra2.guide" />}
            actions={
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setShowResetConfirm(true)}
                    className="border-slate-300 text-slate-700 hover:bg-slate-100 gap-1.5 text-xs shadow-sm"
                >
                    <RotateCcw className="w-3.5 h-3.5 text-slate-500" />
                    คืนค่าเริ่มต้นมาตรฐาน 2563
                </Button>
            }
        >
            {/* Guide & Settings Banner */}
            <div className="bg-gradient-to-r from-emerald-800 via-teal-800 to-cyan-900 text-white rounded-2xl p-6 shadow-md mb-6 relative overflow-hidden">
                <div className="relative z-10">
                    <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div className="flex items-start gap-4">
                            <div className="w-12 h-12 rounded-xl bg-white/10 flex items-center justify-center flex-shrink-0 backdrop-blur-sm">
                                <SlidersHorizontal className="w-6 h-6 text-emerald-200" />
                            </div>
                            <div className="space-y-1">
                                <div className="flex items-center gap-2">
                                    <h2 className="text-lg font-bold">
                                        จัดการและตั้งค่าเกณฑ์เวชระเบียน (MRA 2 Criteria Settings)
                                    </h2>
                                    <span className="bg-white/20 text-white text-[11px] font-semibold px-2 py-0.5 rounded-full">
                                        ปรับแต่งได้อิสระ
                                    </span>
                                </div>
                                <p className="text-xs text-emerald-100 leading-relaxed max-w-3xl">
                                    คุณสามารถคลิกปุ่ม <strong>แก้ไข</strong> ในแต่ละข้อเพื่อเปลี่ยนข้อความเกณฑ์, กำหนดคะแนนเต็ม,
                                    เปิด/ปิดการใช้งาน, กำหนดเป็นเกณฑ์โบนัส หรือเกณฑ์หักคะแนน โดยการเปลี่ยนแปลงจะมีผลกับการเปิดแฟ้มตรวจใหม่ทันที
                                </p>
                            </div>
                        </div>

                        {/* Quick Stats Pill */}
                        <div className="flex flex-row md:flex-col gap-2 shrink-0 bg-white/10 backdrop-blur-md rounded-xl p-3 border border-white/15 text-xs">
                            <div className="flex items-center justify-between gap-4">
                                <span className="text-emerald-200">หมวดการตรวจ:</span>
                                <span className="font-bold text-white">{currentCategories.length} หมวด</span>
                            </div>
                            <div className="flex items-center justify-between gap-4">
                                <span className="text-emerald-200">เกณฑ์ที่เปิดใช้:</span>
                                <span className="font-bold text-white">{totalActiveCriteria} ข้อ</span>
                            </div>
                            <div className="flex items-center justify-between gap-4">
                                <span className="text-emerald-200">คะแนนเต็มรวม:</span>
                                <span className="font-bold text-emerald-300">{totalMaxScore} คะแนน</span>
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4 pt-4 border-t border-white/15 text-xs">
                        <div className="flex items-center gap-2 text-emerald-100">
                            <CheckCircle2 className="w-4 h-4 text-emerald-300" />
                            <span>เกณฑ์มาตรฐาน: กำหนดคะแนนเต็มและแนวทางบันทึก</span>
                        </div>
                        <div className="flex items-center gap-2 text-purple-100">
                            <Sparkles className="w-4 h-4 text-purple-300" />
                            <span>เกณฑ์โบนัส (Bonus): ให้คะแนนเพิ่มพิเศษ (เช่น 5W2H)</span>
                        </div>
                        <div className="flex items-center gap-2 text-rose-100">
                            <AlertCircle className="w-4 h-4 text-rose-300" />
                            <span>เกณฑ์ตัดคะแนน (Deduction): หักคะแนนกรณีไม่ปฏิบัติตาม</span>
                        </div>
                    </div>
                </div>
            </div>

            {/* Filter and Tab Bar */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                {/* Tabs for OPD / IPD */}
                <Tabs value={activeTab} onValueChange={(val: any) => setActiveTab(val)}>
                    <TabsList className="bg-slate-200/80 p-1">
                        <TabsTrigger value="opd" className="text-xs gap-1.5 data-[state=active]:bg-white data-[state=active]:shadow-sm">
                            <Layers className="w-3.5 h-3.5 text-blue-600" />
                            ผู้ป่วยนอก / ฉุกเฉิน (OPD/ER {opdCategories.length} หมวด)
                        </TabsTrigger>
                        <TabsTrigger value="ipd" className="text-xs gap-1.5 data-[state=active]:bg-white data-[state=active]:shadow-sm">
                            <Layers className="w-3.5 h-3.5 text-purple-600" />
                            ผู้ป่วยใน (IPD {ipdCategories.length} หมวด)
                        </TabsTrigger>
                    </TabsList>
                </Tabs>

                {/* Search Bar */}
                <div className="relative w-full sm:w-72">
                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                    <input
                        type="text"
                        placeholder="ค้นหาชื่อเกณฑ์ หรือคำแนะนำ..."
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        className={cn(qualityInput, 'pl-9 h-9 text-xs w-full')}
                    />
                    {searchQuery && (
                        <button
                            type="button"
                            onClick={() => setSearchQuery('')}
                            className="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600 text-xs"
                        >
                            <X className="w-3.5 h-3.5" />
                        </button>
                    )}
                </div>
            </div>

            {/* Content: Categories and Criteria List */}
            <div className="space-y-6">
                {filteredCategories.length === 0 ? (
                    <div className="p-12 text-center bg-white rounded-2xl border border-dashed text-slate-400 text-sm">
                        ไม่พบเกณฑ์การตรวจที่ตรงกับคำค้นหา "{searchQuery}"
                    </div>
                ) : (
                    filteredCategories.map((cat) => (
                        <Panel
                            key={cat.id}
                            title={`${cat.name} (${cat.criteria.filter((c) => c.is_active).length}/${cat.criteria.length} ข้อ)`}
                            action={
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => handleOpenEditCategory(cat)}
                                        className="h-7 text-xs px-2.5 gap-1 border-slate-200 text-slate-600 hover:bg-slate-50"
                                        title="แก้ไขชื่อและคำแนะนำหมวดนี้"
                                    >
                                        <Edit2 className="w-3 h-3" />
                                        แก้ไขหมวด
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() => handleOpenAddCriteria(cat)}
                                        className="h-7 text-xs px-2.5 gap-1 bg-emerald-600 hover:bg-emerald-700 text-white"
                                        title="เพิ่มเกณฑ์ข้อใหม่ในหมวดนี้"
                                    >
                                        <Plus className="w-3 h-3" />
                                        เพิ่มเกณฑ์ใหม่
                                    </Button>
                                </div>
                            }
                        >
                            <div className="space-y-3">
                                {cat.hint && (
                                    <div className="p-3 bg-blue-50/70 text-blue-900 border border-blue-100 rounded-xl text-xs flex items-start gap-2.5">
                                        <Info className="w-4 h-4 text-blue-600 flex-shrink-0 mt-0.5" />
                                        <div>
                                            <span className="font-bold">คำแนะนำการตรวจประจำหมวด: </span>
                                            <span>{cat.hint}</span>
                                        </div>
                                    </div>
                                )}

                                <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden bg-white">
                                    {cat.criteria.map((crit, cIdx) => (
                                        <div
                                            key={crit.id}
                                            className={cn(
                                                'p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs transition-colors',
                                                !crit.is_active
                                                    ? 'bg-slate-50/80 opacity-60'
                                                    : 'hover:bg-slate-50/50'
                                            )}
                                        >
                                            <div className="flex items-start gap-3 flex-1 min-w-0">
                                                <span className="w-6 h-6 rounded-lg bg-slate-100 text-slate-700 font-bold flex items-center justify-center text-[11px] flex-shrink-0 mt-0.5 border">
                                                    {cIdx + 1}
                                                </span>
                                                <div className="space-y-1 min-w-0 flex-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-bold text-slate-900 text-sm">
                                                            {crit.name}
                                                        </span>

                                                        {/* Badges */}
                                                        <span className="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold px-2 py-0.5 rounded-full">
                                                            {crit.max_score} คะแนน
                                                        </span>

                                                        {crit.is_bonus && (
                                                            <span className="bg-purple-100 text-purple-800 text-[10px] font-bold px-2 py-0.5 rounded-full">
                                                                โบนัส (+{crit.max_score})
                                                            </span>
                                                        )}

                                                        {crit.is_deduction && (
                                                            <span className="bg-rose-100 text-rose-800 text-[10px] font-bold px-2 py-0.5 rounded-full">
                                                                หักคะแนน (-{crit.max_score})
                                                            </span>
                                                        )}

                                                        {!crit.is_required && !crit.is_bonus && !crit.is_deduction && (
                                                            <span className="bg-slate-100 text-slate-600 text-[10px] font-medium px-2 py-0.5 rounded-full">
                                                                เกณฑ์ตามเงื่อนไข
                                                            </span>
                                                        )}

                                                        {!crit.is_active && (
                                                            <span className="bg-rose-50 text-rose-600 border border-rose-200 text-[10px] font-medium px-2 py-0.5 rounded-full">
                                                                ปิดการใช้งาน
                                                            </span>
                                                        )}
                                                    </div>

                                                    {crit.audit_guide && (
                                                        <p className="text-slate-500 text-xs leading-relaxed">
                                                            <strong className="text-slate-600">แนวทางตรวจ: </strong>
                                                            {crit.audit_guide}
                                                        </p>
                                                    )}

                                                    <div className="text-[10px] text-slate-400 font-mono">
                                                        รหัสเกณฑ์: {crit.code}
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Action buttons */}
                                            <div className="flex items-center gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                                {/* Toggle Active */}
                                                <div className="flex items-center gap-1.5 mr-2">
                                                    <span className="text-[11px] text-slate-500">
                                                        {crit.is_active ? 'เปิด' : 'ปิด'}
                                                    </span>
                                                    <Switch
                                                        checked={crit.is_active}
                                                        onCheckedChange={() => handleToggleActive(crit)}
                                                    />
                                                </div>

                                                {/* Edit Button */}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => handleOpenEditCriteria(crit)}
                                                    className="h-7 text-xs px-2.5 gap-1 border-slate-200 text-slate-700 hover:bg-slate-100"
                                                >
                                                    <Edit2 className="w-3 h-3 text-slate-500" />
                                                    แก้ไข
                                                </Button>

                                                {/* Delete Button */}
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => setDeletingCriteria(crit)}
                                                    className="h-7 text-xs px-2 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                    title="ลบหรือปิดใช้งานเกณฑ์นี้"
                                                >
                                                    <Trash2 className="w-3.5 h-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </Panel>
                    ))
                )}
            </div>

            {/* Modal: Edit Criteria */}
            <Dialog open={!!editingCriteria} onOpenChange={(o) => !o && setEditingCriteria(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Edit2 className="w-4 h-4 text-emerald-600" />
                            แก้ไขข้อเกณฑ์การตรวจประเมิน
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            ปรับเปลี่ยนชื่อข้อเกณฑ์ คะแนนเต็ม และเงื่อนไขการให้คะแนน
                        </DialogDescription>
                    </DialogHeader>

                    {editingCriteria && (
                        <form onSubmit={handleSaveCriteria} className="space-y-4 py-2">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    ชื่อข้อเกณฑ์ (หัวข้อที่ต้องตรวจ) <span className="text-rose-500">*</span>
                                </label>
                                <Input
                                    type="text"
                                    value={criteriaForm.name}
                                    onChange={(e) =>
                                        setCriteriaForm({ ...criteriaForm, name: e.target.value })
                                    }
                                    required
                                    className="text-xs"
                                    placeholder="เช่น มีบันทึกประวัติการแพ้ยา..."
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    คำแนะนำและแนวทางการตรวจประเมิน (Audit Guideline)
                                </label>
                                <Textarea
                                    value={criteriaForm.audit_guide}
                                    onChange={(e) =>
                                        setCriteriaForm({ ...criteriaForm, audit_guide: e.target.value })
                                    }
                                    rows={3}
                                    className="text-xs"
                                    placeholder="อธิบายแนวทางการให้คะแนน เอกสารที่ต้องเปิดดู..."
                                />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                                        คะแนนเต็มของข้อนี้ (Max Score) <span className="text-rose-500">*</span>
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="50"
                                        step="1"
                                        value={criteriaForm.max_score}
                                        onChange={(e) =>
                                            setCriteriaForm({
                                                ...criteriaForm,
                                                max_score: Number(e.target.value) || 0,
                                            })
                                        }
                                        required
                                        className="text-xs"
                                    />
                                    <p className="text-[10px] text-slate-400 mt-1">
                                        ปกติเกณฑ์มาตรฐานจะให้ข้อละ 1 คะแนน
                                    </p>
                                </div>

                                <div className="space-y-3 pt-2">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs text-slate-700 font-medium">
                                            เปิดใช้งานเกณฑ์นี้ (Active)
                                        </label>
                                        <Switch
                                            checked={criteriaForm.is_active}
                                            onCheckedChange={(val) =>
                                                setCriteriaForm({ ...criteriaForm, is_active: val })
                                            }
                                        />
                                    </div>

                                    <div className="flex items-center justify-between">
                                        <label className="text-xs text-slate-700 font-medium">
                                            เป็นเกณฑ์จำเป็นต้องมี (Required)
                                        </label>
                                        <Switch
                                            checked={criteriaForm.is_required}
                                            onCheckedChange={(val) =>
                                                setCriteriaForm({ ...criteriaForm, is_required: val })
                                            }
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="p-3 bg-slate-50 border rounded-xl space-y-2">
                                <div className="text-xs font-semibold text-slate-700 mb-1">
                                    คุณลักษณะพิเศษของเกณฑ์:
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="flex items-center gap-2 cursor-pointer text-xs text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={criteriaForm.is_bonus}
                                            onChange={(e) =>
                                                setCriteriaForm({
                                                    ...criteriaForm,
                                                    is_bonus: e.target.checked,
                                                    is_deduction: e.target.checked ? false : criteriaForm.is_deduction,
                                                })
                                            }
                                            className="rounded border-slate-300 text-purple-600 focus:ring-purple-500"
                                        />
                                        <span>เป็นเกณฑ์โบนัส (Bonus Item)</span>
                                    </label>

                                    <label className="flex items-center gap-2 cursor-pointer text-xs text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={criteriaForm.is_deduction}
                                            onChange={(e) =>
                                                setCriteriaForm({
                                                    ...criteriaForm,
                                                    is_deduction: e.target.checked,
                                                    is_bonus: e.target.checked ? false : criteriaForm.is_bonus,
                                                })
                                            }
                                            className="rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                        />
                                        <span>เป็นเกณฑ์หักคะแนน (Deduction Item)</span>
                                    </label>
                                </div>
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0 pt-2 border-t">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditingCriteria(null)}
                                    className="text-xs"
                                >
                                    ยกเลิก
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={savingCriteria}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                                >
                                    <Save className="w-3.5 h-3.5" />
                                    {savingCriteria ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal: Add New Criteria */}
            <Dialog open={!!addingToCategory} onOpenChange={(o) => !o && setAddingToCategory(null)}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Plus className="w-4 h-4 text-emerald-600" />
                            เพิ่มข้อเกณฑ์ใหม่ในหมวด: {addingToCategory?.name}
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            เพิ่มเกณฑ์การตรวจเฉพาะของหน่วยงานสำหรับหมวดนี้
                        </DialogDescription>
                    </DialogHeader>

                    {addingToCategory && (
                        <form onSubmit={handleSaveNewCriteria} className="space-y-4 py-2">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    ชื่อข้อเกณฑ์การตรวจ <span className="text-rose-500">*</span>
                                </label>
                                <Input
                                    type="text"
                                    value={newCriteriaForm.name}
                                    onChange={(e) =>
                                        setNewCriteriaForm({ ...newCriteriaForm, name: e.target.value })
                                    }
                                    required
                                    className="text-xs"
                                    placeholder="ระบุข้อความเกณฑ์การประเมิน..."
                                    autoFocus
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    คำแนะนำและแนวทางการตรวจประเมิน
                                </label>
                                <Textarea
                                    value={newCriteriaForm.audit_guide}
                                    onChange={(e) =>
                                        setNewCriteriaForm({ ...newCriteriaForm, audit_guide: e.target.value })
                                    }
                                    rows={3}
                                    className="text-xs"
                                    placeholder="อธิบายแนวทางการให้คะแนน..."
                                />
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="block text-xs font-semibold text-slate-700 mb-1">
                                        คะแนนเต็ม <span className="text-rose-500">*</span>
                                    </label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="50"
                                        step="1"
                                        value={newCriteriaForm.max_score}
                                        onChange={(e) =>
                                            setNewCriteriaForm({
                                                ...newCriteriaForm,
                                                max_score: Number(e.target.value) || 0,
                                            })
                                        }
                                        required
                                        className="text-xs"
                                    />
                                </div>

                                <div className="space-y-3 pt-2">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs text-slate-700 font-medium">
                                            เปิดใช้งานเกณฑ์นี้ทันที
                                        </label>
                                        <Switch
                                            checked={newCriteriaForm.is_active}
                                            onCheckedChange={(val) =>
                                                setNewCriteriaForm({ ...newCriteriaForm, is_active: val })
                                            }
                                        />
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs text-slate-700 font-medium">
                                            เป็นเกณฑ์จำเป็นต้องมี
                                        </label>
                                        <Switch
                                            checked={newCriteriaForm.is_required}
                                            onCheckedChange={(val) =>
                                                setNewCriteriaForm({ ...newCriteriaForm, is_required: val })
                                            }
                                        />
                                    </div>
                                </div>
                            </div>

                            <div className="p-3 bg-slate-50 border rounded-xl space-y-2">
                                <div className="text-xs font-semibold text-slate-700 mb-1">
                                    ประเภทเกณฑ์:
                                </div>
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label className="flex items-center gap-2 cursor-pointer text-xs text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={newCriteriaForm.is_bonus}
                                            onChange={(e) =>
                                                setNewCriteriaForm({
                                                    ...newCriteriaForm,
                                                    is_bonus: e.target.checked,
                                                    is_deduction: e.target.checked ? false : newCriteriaForm.is_deduction,
                                                })
                                            }
                                            className="rounded border-slate-300 text-purple-600 focus:ring-purple-500"
                                        />
                                        <span>เป็นเกณฑ์โบนัส (Bonus)</span>
                                    </label>

                                    <label className="flex items-center gap-2 cursor-pointer text-xs text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={newCriteriaForm.is_deduction}
                                            onChange={(e) =>
                                                setNewCriteriaForm({
                                                    ...newCriteriaForm,
                                                    is_deduction: e.target.checked,
                                                    is_bonus: e.target.checked ? false : newCriteriaForm.is_bonus,
                                                })
                                            }
                                            className="rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                        />
                                        <span>เป็นเกณฑ์หักคะแนน (Deduction)</span>
                                    </label>
                                </div>
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0 pt-2 border-t">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setAddingToCategory(null)}
                                    className="text-xs"
                                >
                                    ยกเลิก
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={savingNewCriteria}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                                >
                                    <Plus className="w-3.5 h-3.5" />
                                    {savingNewCriteria ? 'กำลังบันทึก...' : 'เพิ่มเกณฑ์'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal: Edit Category */}
            <Dialog open={!!editingCategory} onOpenChange={(o) => !o && setEditingCategory(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Edit2 className="w-4 h-4 text-emerald-600" />
                            แก้ไขหมวดการตรวจประเมิน
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            แก้ไขชื่อหมวดและคำแนะนำประจำหมวด
                        </DialogDescription>
                    </DialogHeader>

                    {editingCategory && (
                        <form onSubmit={handleSaveCategory} className="space-y-4 py-2">
                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    ชื่อหมวด <span className="text-rose-500">*</span>
                                </label>
                                <Input
                                    type="text"
                                    value={categoryForm.name}
                                    onChange={(e) =>
                                        setCategoryForm({ ...categoryForm, name: e.target.value })
                                    }
                                    required
                                    className="text-xs"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-semibold text-slate-700 mb-1">
                                    คำแนะนำประจำหมวด (Hint)
                                </label>
                                <Textarea
                                    value={categoryForm.hint}
                                    onChange={(e) =>
                                        setCategoryForm({ ...categoryForm, hint: e.target.value })
                                    }
                                    rows={3}
                                    className="text-xs"
                                    placeholder="คำแนะนำสรุปสำหรับหมวดนี้..."
                                />
                            </div>

                            <div className="flex items-center justify-between pt-2 border-t">
                                <label className="text-xs text-slate-700 font-medium">
                                    เปิดใช้งานหมวดนี้ (Active)
                                </label>
                                <Switch
                                    checked={categoryForm.is_active}
                                    onCheckedChange={(val) =>
                                        setCategoryForm({ ...categoryForm, is_active: val })
                                    }
                                />
                            </div>

                            <DialogFooter className="gap-2 sm:gap-0 pt-2 border-t">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditingCategory(null)}
                                    className="text-xs"
                                >
                                    ยกเลิก
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={savingCategory}
                                    className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                                >
                                    <Save className="w-3.5 h-3.5" />
                                    {savingCategory ? 'กำลังบันทึก...' : 'บันทึกข้อมูลหมวด'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Modal: Delete Criteria Confirmation */}
            <Dialog open={!!deletingCriteria} onOpenChange={(o) => !o && setDeletingCriteria(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base text-rose-600">
                            <Trash2 className="w-5 h-5" />
                            ยืนยันการลบ / ปิดใช้งานเกณฑ์
                        </DialogTitle>
                        <DialogDescription className="text-xs">
                            คุณแน่ใจหรือไม่ว่าต้องการลบเกณฑ์นี้:
                        </DialogDescription>
                    </DialogHeader>

                    {deletingCriteria && (
                        <div className="p-3 bg-slate-50 border rounded-xl my-2 text-xs">
                            <div className="font-bold text-slate-900">{deletingCriteria.name}</div>
                            <div className="text-[11px] text-slate-500 font-mono mt-1">
                                รหัส: {deletingCriteria.code}
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-0 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setDeletingCriteria(null)}
                            className="text-xs"
                        >
                            ยกเลิก
                        </Button>
                        <Button
                            type="button"
                            disabled={deletingLoading}
                            onClick={handleConfirmDeleteCriteria}
                            className="bg-rose-600 hover:bg-rose-700 text-white text-xs gap-1.5"
                        >
                            {deletingLoading ? 'กำลังดำเนินการ...' : 'ยืนยันการลบ'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Modal: Reset to Standard Guidelines Confirmation */}
            <Dialog open={showResetConfirm} onOpenChange={setShowResetConfirm}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base text-amber-700">
                            <RotateCcw className="w-5 h-5 text-amber-600" />
                            คืนค่าเริ่มต้นเกณฑ์มาตรฐาน 2563
                        </DialogTitle>
                        <DialogDescription className="text-xs leading-relaxed">
                            ระบบจะทำการอัปเดตเกณฑ์การตรวจทั้งหมดกลับเป็นค่ามาตรฐานเริ่มต้นตามคู่มือปี 2563
                            (OPD 7 หมวด / IPD 12 หมวด)
                        </DialogDescription>
                    </DialogHeader>

                    <div className="p-3 bg-amber-50 border border-amber-200 rounded-xl my-2 text-xs text-amber-800">
                        <span className="font-bold">หมายเหตุ: </span>
                        เกณฑ์ที่เคยแก้ไขจะถูกปรับกลับเป็นค่าเริ่มต้นตามไฟล์มาตรฐานของโรงพยาบาลค่ายสุรสิงหนาท / สรพ.
                    </div>

                    <DialogFooter className="gap-2 sm:gap-0 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setShowResetConfirm(false)}
                            className="text-xs"
                        >
                            ยกเลิก
                        </Button>
                        <Button
                            type="button"
                            disabled={resetting}
                            onClick={handleConfirmReset}
                            className="bg-amber-600 hover:bg-amber-700 text-white text-xs gap-1.5"
                        >
                            {resetting ? 'กำลังคืนค่า...' : 'ยืนยันการคืนค่าเริ่มต้น'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </QualityPage>
    );
}
