import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import {
    Plus,
    Search,
    FileText,
    ClipboardCheck,
    MoreHorizontal,
    Eye,
    Edit,
    Trash2,
    BarChart3,
    CheckCircle2,
    Clock,
    RefreshCcw,
    RotateCcw,
    Layers,
    QrCode,
    Sparkles,
    User,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { QualityPage, StatCard, Panel, StatusPill, EmptyState, qualityInput } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import ChartStickerModal from './ChartStickerModal';

interface Audit {
    id: number;
    uuid: string;
    vn: string | null;
    an: string | null;
    hn: string;
    patient_name: string;
    visit_date: string | null;
    doctor_name: string | null;
    department: string | null;
    ward_name: string | null;
    status: 'pending' | 'in_progress' | 'audited' | 'corrected';
    audit_type: 'opd' | 'ipd';
    audit_target?: string | null;
    accuracy_percentage: number;
    total_items: number;
    correct_items: number;
    summary_notes?: string | null;
    auditor: {
        name: string;
    } | null;
    audited_at: string | null;
    deleted_at?: string | null;
    deleted_by?: number | null;
    deleted_by_name?: string | null;
    delete_reason?: string | null;
}

interface Props {
    audits: {
        data: Audit[];
        links: any[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
    filters: {
        search?: string;
        status?: string;
        audit_type?: string;
        date_from?: string;
        date_to?: string;
        score_range?: string;
        trash?: string;
    };
    stats: {
        total: number;
        pending: number;
        in_progress: number;
        audited: number;
        avg_accuracy: number;
        opd_count: number;
        ipd_count: number;
        trashed?: number;
    };
    is_trash_view?: boolean;
}

export default function Mra2Index({ audits, filters, stats, is_trash_view = false }: Props) {
    const page = usePage<any>();
    const currentUser = page.props?.auth?.user;

    const [searchQuery, setSearchQuery] = useState(filters.search || '');
    const [selectedAuditForSticker, setSelectedAuditForSticker] = useState<Audit | null>(null);
    const [auditToDelete, setAuditToDelete] = useState<Audit | null>(null);
    const [deleteReason, setDeleteReason] = useState('');
    const [deleting, setDeleting] = useState(false);

    const [auditToRestore, setAuditToRestore] = useState<Audit | null>(null);
    const [restoring, setRestoring] = useState(false);

    const handleFilterChange = (key: string, value: string) => {
        const query: Record<string, any> = { ...filters, [key]: value };
        if (!value || value === 'all') delete query[key];
        router.get(route('mra2.index'), query, { preserveState: true, replace: true });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        handleFilterChange('search', searchQuery);
    };

    const handleDeleteConfirm = () => {
        if (!auditToDelete) return;
        setDeleting(true);
        router.delete(route('mra2.destroy', auditToDelete.id), {
            data: { reason: deleteReason },
            onSuccess: () => {
                setAuditToDelete(null);
                setDeleteReason('');
                setDeleting(false);
            },
            onError: () => setDeleting(false),
        });
    };

    const handleRestoreConfirm = () => {
        if (!auditToRestore) return;
        setRestoring(true);
        router.post(route('mra2.restore', auditToRestore.id), {}, {
            onSuccess: () => {
                setAuditToRestore(null);
                setRestoring(false);
            },
            onError: () => setRestoring(false),
        });
    };

    return (
        <QualityPage
            tone="emerald"
            icon={ClipboardCheck}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="ระบบตรวจประเมินเวชระเบียน 2 (MRA 2)"
            subtitle="ระบบตรวจสอบความสมบูรณ์เวชระเบียนเกณฑ์ สรพ./สปสช. 2563 พร้อม QR Code สติกเกอร์ติดแฟ้ม"
            breadcrumbs={mra2Breadcrumbs()}
            subNav={<Mra2SubNav active="mra2.index" />}
        >
            {/* Top Stat Cards */}
            <div className="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 mb-6">
                <StatCard
                    title="จำนวนแฟ้มทั้งหมด"
                    value={stats.total}
                    subtitle="เวชระเบียนในระบบ"
                    icon={FileText}
                    tone="emerald"
                />
                <StatCard
                    title="คะแนนเฉลี่ยรวม"
                    value={`${stats.avg_accuracy}%`}
                    subtitle="ความสมบูรณ์เวชระเบียน"
                    icon={Sparkles}
                    tone={stats.avg_accuracy >= 80 ? 'emerald' : 'amber'}
                />
                <StatCard
                    title="ตรวจเสร็จสมบูรณ์"
                    value={stats.audited}
                    subtitle="ผ่านการประเมิน"
                    icon={CheckCircle2}
                    tone="emerald"
                />
                <StatCard
                    title="รอการประเมิน"
                    value={stats.pending + stats.in_progress}
                    subtitle="เคสค้างตรวจ"
                    icon={Clock}
                    tone="slate"
                />
                <StatCard
                    title="ผู้ป่วยนอก (OPD)"
                    value={stats.opd_count}
                    subtitle="7 หมวดการประเมิน"
                    icon={Layers}
                    tone="blue"
                />
                <StatCard
                    title="ผู้ป่วยใน (IPD)"
                    value={stats.ipd_count}
                    subtitle="12 หมวดการประเมิน"
                    icon={Layers}
                    tone="purple"
                />
            </div>

            {/* Main Content Panel */}
            <Panel
                title="รายการตรวจประเมินเวชระเบียน (Medical Record Audits 2563)"
                action={
                    <div className="flex items-center gap-2">
                        <Link href={route('mra2.queue')}>
                            <Button variant="outline" size="sm" className="gap-1.5 border-emerald-300 text-emerald-800 hover:bg-emerald-50">
                                <Layers className="w-4 h-4" />
                                คิวตรวจ HOSxP
                            </Button>
                        </Link>
                        <Link href={route('mra2.create')}>
                            <Button size="sm" className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5">
                                <Plus className="w-4 h-4" />
                                ตรวจใหม่
                            </Button>
                        </Link>
                    </div>
                }
            >
                {/* Search & Filters */}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-3 p-4 bg-slate-50/70 border-b">
                    <form onSubmit={handleSearchSubmit} className="relative lg:col-span-2">
                        <Search className="absolute left-3 top-2.5 h-4 w-4 text-slate-400" />
                        <input
                            type="text"
                            placeholder="ค้นหา HN, VN, AN หรือชื่อผู้ป่วย..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className={cn(qualityInput, 'pl-9 text-xs')}
                        />
                    </form>

                    <Select
                        value={filters.audit_type || 'all'}
                        onValueChange={(val) => handleFilterChange('audit_type', val)}
                    >
                        <SelectTrigger className="h-9 text-xs bg-white">
                            <SelectValue placeholder="ประเภท: ทั้งหมด" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">ทุกประเภท (OPD + IPD)</SelectItem>
                            <SelectItem value="opd">ผู้ป่วยนอก / ฉุกเฉิน (OPD)</SelectItem>
                            <SelectItem value="ipd">ผู้ป่วยใน (IPD)</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status || 'all'}
                        onValueChange={(val) => handleFilterChange('status', val)}
                    >
                        <SelectTrigger className="h-9 text-xs bg-white">
                            <SelectValue placeholder="สถานะ: ทั้งหมด" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">ทุกสถานะ</SelectItem>
                            <SelectItem value="audited">ตรวจเสร็จแล้ว (Audited)</SelectItem>
                            <SelectItem value="in_progress">กำลังตรวจ (In Progress)</SelectItem>
                            <SelectItem value="pending">รอการตรวจ (Pending)</SelectItem>
                            <SelectItem value="trashed">ถังขยะ / รายการที่ลบ ({stats.trashed || 0})</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.score_range || 'all'}
                        onValueChange={(val) => handleFilterChange('score_range', val)}
                    >
                        <SelectTrigger className="h-9 text-xs bg-white">
                            <SelectValue placeholder="ช่วงคะแนน: ทั้งหมด" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">ช่วงคะแนนทั้งหมด</SelectItem>
                            <SelectItem value="excellent">ดีเยี่ยม (≥ 90%)</SelectItem>
                            <SelectItem value="good">ดี (80 - 89.9%)</SelectItem>
                            <SelectItem value="fair">ผ่านเกณฑ์ (70 - 79.9%)</SelectItem>
                            <SelectItem value="need_improvement">ต้องปรับปรุง (&lt; 70%)</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                {/* Table */}
                <div className="overflow-x-auto">
                    {audits.data.length === 0 ? (
                        <EmptyState
                            icon={FileText}
                            title="ไม่พบรายการตรวจเวชระเบียน"
                            description="ยังไม่มีประวัติการประเมิน หรือไม่ตรงกับเงื่อนไขการค้นหา"
                            action={
                                <Link href={route('mra2.create')}>
                                    <Button size="sm" className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5 mt-2">
                                        <Plus className="w-4 h-4" />
                                        เริ่มตรวจเวชระเบียนใหม่
                                    </Button>
                                </Link>
                            }
                        />
                    ) : (
                        <table className="w-full text-left text-xs text-slate-600">
                            <thead className="bg-slate-100/70 text-slate-700 font-semibold uppercase tracking-wider border-b">
                                <tr>
                                    <th className="px-4 py-3">ผู้ป่วย / HN</th>
                                    <th className="px-3 py-3">ประเภท</th>
                                    <th className="px-3 py-3">VN / AN</th>
                                    <th className="px-3 py-3">วันที่รับบริการ</th>
                                    <th className="px-3 py-3">แผนก / หอผู้ป่วย</th>
                                    <th className="px-3 py-3">แพทย์</th>
                                    <th className="px-3 py-3 text-center">สถานะ</th>
                                    <th className="px-3 py-3 text-right">คะแนน</th>
                                    <th className="px-4 py-3 text-right">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {audits.data.map((audit) => {
                                    const score = Number(audit.accuracy_percentage);
                                    return (
                                        <tr key={audit.id} className="hover:bg-slate-50/80 transition-colors">
                                            <td className="px-4 py-3">
                                                <div className="font-bold text-slate-800">
                                                    {maskPatientName(audit.patient_name)}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    HN: {audit.hn}
                                                </div>
                                            </td>
                                            <td className="px-3 py-3">
                                                <span
                                                    className={cn(
                                                        'text-[10px] font-bold px-2 py-0.5 rounded-full uppercase',
                                                        audit.audit_type === 'ipd'
                                                            ? 'bg-purple-100 text-purple-800'
                                                            : 'bg-blue-100 text-blue-800'
                                                    )}
                                                >
                                                    {audit.audit_type}
                                                </span>
                                            </td>
                                            <td className="px-3 py-3 font-mono text-[11px] text-slate-700">
                                                {audit.an ? `AN: ${audit.an}` : audit.vn ? `VN: ${audit.vn}` : '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600">
                                                {audit.visit_date || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[140px]">
                                                {audit.ward_name || audit.department || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[130px]">
                                                {audit.doctor_name || '-'}
                                            </td>
                                            <td className="px-3 py-3 text-center">
                                                <StatusPill
                                                    status={
                                                        audit.status === 'audited'
                                                            ? 'success'
                                                            : audit.status === 'in_progress'
                                                            ? 'warning'
                                                            : 'slate'
                                                    }
                                                    label={
                                                        audit.status === 'audited'
                                                            ? 'ตรวจแล้ว'
                                                            : audit.status === 'in_progress'
                                                            ? 'กำลังตรวจ'
                                                            : 'รอตรวจ'
                                                    }
                                                />
                                            </td>
                                            <td className="px-3 py-3 text-right">
                                                {audit.status === 'pending' ? (
                                                    <span className="text-slate-400">-</span>
                                                ) : (
                                                    <span
                                                        className={cn(
                                                            'font-bold text-xs px-2 py-0.5 rounded',
                                                            score >= 90
                                                                ? 'bg-emerald-100 text-emerald-800'
                                                                : score >= 80
                                                                ? 'bg-blue-100 text-blue-800'
                                                                : score >= 70
                                                                ? 'bg-amber-100 text-amber-800'
                                                                : 'bg-rose-100 text-rose-800'
                                                        )}
                                                    >
                                                        {score.toFixed(1)}%
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    {filters.status === 'trashed' ? (
                                                        <>
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 px-2 text-xs text-emerald-700 border-emerald-300 hover:bg-emerald-50 gap-1 font-semibold"
                                                                title="กู้คืนรายการนี้"
                                                                onClick={() => setAuditToRestore(audit)}
                                                            >
                                                                <RotateCcw className="h-3.5 w-3.5" />
                                                                กู้คืน
                                                            </Button>

                                                            <Link href={route('mra2.show', audit.id)}>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 p-0 text-slate-600 hover:text-slate-900"
                                                                    title="ดูรายละเอียด"
                                                                >
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </Link>
                                                        </>
                                                    ) : (
                                                        <>
                                                            {/* Print Sticker Button */}
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-slate-600 hover:text-emerald-700"
                                                                title="พิมพ์สติกเกอร์ QR Code"
                                                                onClick={() => setSelectedAuditForSticker(audit)}
                                                            >
                                                                <QrCode className="h-4 w-4" />
                                                            </Button>

                                                            <Link href={route('mra2.show', audit.id)}>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 p-0 text-slate-600 hover:text-slate-900"
                                                                    title="ดูรายละเอียด"
                                                                >
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </Link>

                                                            <Link href={route('mra2.audit', audit.id)}>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 p-0 text-slate-600 hover:text-blue-700"
                                                                    title="ตรวจประเมิน"
                                                                >
                                                                    <Edit className="h-4 w-4" />
                                                                </Button>
                                                            </Link>

                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-rose-500 hover:text-rose-700 hover:bg-rose-50"
                                                                title="ลบรายการ"
                                                                onClick={() => setAuditToDelete(audit)}
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </div>

                {/* Pagination */}
                {audits.links && audits.links.length > 3 && (
                    <div className="flex items-center justify-between p-4 border-t text-xs text-slate-500">
                        <div>
                            แสดง {audits.data.length} รายการ จากทั้งหมด {audits.total} รายการ
                        </div>
                        <div className="flex gap-1">
                            {audits.links.map((link, idx) => (
                                <Link
                                    key={idx}
                                    href={link.url || '#'}
                                    preserveState
                                    className={cn(
                                        'px-2.5 py-1 rounded border text-xs',
                                        link.active
                                            ? 'bg-emerald-600 text-white border-emerald-600 font-bold'
                                            : link.url
                                            ? 'bg-white hover:bg-slate-50 text-slate-700'
                                            : 'text-slate-300 border-slate-200 cursor-not-allowed'
                                    )}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </Panel>

            {/* Sticker Modal */}
            {selectedAuditForSticker && (
                <ChartStickerModal
                    open={Boolean(selectedAuditForSticker)}
                    onOpenChange={(open) => {
                        if (!open) setSelectedAuditForSticker(null);
                    }}
                    audit={selectedAuditForSticker}
                />
            )}

            {/* Delete Confirmation (Soft Delete พร้อมบันทึกชื่อผู้ลบ) */}
            <Dialog open={Boolean(auditToDelete)} onOpenChange={(open) => !open && setAuditToDelete(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-600 text-base">
                            <Trash2 className="w-5 h-5" />
                            ยืนยันการลบรายการตรวจประเมิน
                        </DialogTitle>
                        <DialogDescription className="text-xs text-slate-500">
                            รายการจะถูกย้ายไปยังถังขยะ สามารถกู้คืนได้ภายหลัง
                        </DialogDescription>
                    </DialogHeader>

                    {auditToDelete && (
                        <div className="space-y-3 py-2 text-xs">
                            <div className="bg-slate-50 p-3 rounded-lg border border-slate-200 space-y-1">
                                <div className="font-bold text-slate-800">
                                    {maskPatientName(auditToDelete.patient_name)}
                                </div>
                                <div className="text-slate-500 font-mono">
                                    HN: {auditToDelete.hn} {auditToDelete.an ? `• AN: ${auditToDelete.an}` : auditToDelete.vn ? `• VN: ${auditToDelete.vn}` : ''}
                                </div>
                            </div>

                            <div className="bg-amber-50 border border-amber-200 text-amber-800 p-2.5 rounded-lg flex items-start gap-2">
                                <User className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <div>
                                    <span className="font-bold">ระบบจะบันทึกชื่อผู้ลบเป็น:</span>{' '}
                                    <span className="underline font-semibold">{currentUser?.name || 'ผู้ดูแลระบบ'}</span>
                                </div>
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">
                                    เหตุผลในการลบ (ถ้ามี):
                                </label>
                                <textarea
                                    value={deleteReason}
                                    onChange={(e) => setDeleteReason(e.target.value)}
                                    placeholder="เช่น ตรวจซ้ำซ้อน, บันทึกผิดเคส..."
                                    rows={2}
                                    className={cn(qualityInput, 'w-full text-xs p-2')}
                                />
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={deleting}
                            onClick={() => setAuditToDelete(null)}
                            className="text-xs"
                        >
                            ยกเลิก
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            disabled={deleting}
                            onClick={handleDeleteConfirm}
                            className="bg-rose-600 hover:bg-rose-700 text-white text-xs gap-1.5"
                        >
                            <Trash2 className="w-4 h-4" />
                            {deleting ? 'กำลังลบ...' : 'ยืนยันลบรายการ'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Restore Confirmation Modal */}
            <Dialog open={Boolean(auditToRestore)} onOpenChange={(open) => !open && setAuditToRestore(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-emerald-700 text-base">
                            <RotateCcw className="w-5 h-5" />
                            กู้คืนรายการตรวจประเมินเวชระเบียน
                        </DialogTitle>
                        <DialogDescription className="text-xs text-slate-500">
                            นำรายการตรวจนี้กลับเข้าสู่รายการตรวจปกติ
                        </DialogDescription>
                    </DialogHeader>

                    {auditToRestore && (
                        <div className="bg-emerald-50 p-3 rounded-lg border border-emerald-200 text-xs space-y-1">
                            <div className="font-bold text-slate-800">
                                {maskPatientName(auditToRestore.patient_name)}
                            </div>
                            <div className="text-slate-500 font-mono">
                                HN: {auditToRestore.hn} {auditToRestore.an ? `• AN: ${auditToRestore.an}` : auditToRestore.vn ? `• VN: ${auditToRestore.vn}` : ''}
                            </div>
                            <div className="text-slate-600">
                                ผู้ลบเดิม: <span className="font-semibold text-rose-700">{auditToRestore.deleted_by_name || 'ไม่ระบุ'}</span>
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={restoring}
                            onClick={() => setAuditToRestore(null)}
                            className="text-xs"
                        >
                            ยกเลิก
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            disabled={restoring}
                            onClick={handleRestoreConfirm}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                        >
                            <RotateCcw className="w-4 h-4" />
                            {restoring ? 'กำลังกู้คืน...' : 'ยืนยันกู้คืน'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </QualityPage>
    );
}
