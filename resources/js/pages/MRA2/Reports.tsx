import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    FileSpreadsheet,
    FileText,
    Layers,
    QrCode,
    Eye,
    Edit,
    Pencil,
    Trash2,
    RotateCcw,
    AlertTriangle,
    Save,
    X,
    CheckCircle2,
    Archive,
    Search,
    User,
    Clock,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
    DialogFooter,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { QualityPage, Panel, EmptyState, qualityInput } from '@/components/quality/quality-ui';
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
    department: string | null;
    ward_name: string | null;
    doctor_name: string | null;
    status: 'pending' | 'in_progress' | 'audited' | 'corrected';
    audit_type: 'opd' | 'ipd';
    audit_target?: string | null;
    accuracy_percentage: number;
    total_score: number;
    total_max_score: number;
    auditor?: { name: string } | null;
    audited_at?: string | null;
    deleted_at?: string | null;
    deleted_by?: number | null;
    deleted_by_name?: string | null;
    delete_reason?: string | null;
    deleter?: { name: string } | null;
    summary_notes?: string | null;
}

interface Props {
    audits: Audit[];
    trashed_count?: number;
    active_count?: number;
    is_trash_view?: boolean;
    filters?: {
        audit_type?: string;
        date_from?: string;
        date_to?: string;
        search?: string;
        trash?: string;
        status?: string;
    };
}

export default function Mra2Reports({
    audits,
    trashed_count = 0,
    active_count = 0,
    is_trash_view = false,
    filters = {},
}: Props) {
    const page = usePage<any>();
    const currentUser = page.props?.auth?.user;

    const [selectedAuditForSticker, setSelectedAuditForSticker] = useState<Audit | null>(null);
    const [typeFilter, setTypeFilter] = useState<'all' | 'opd' | 'ipd'>('all');
    const [search, setSearch] = useState(filters.search || '');

    // Action modals state
    const [auditToDelete, setAuditToDelete] = useState<Audit | null>(null);
    const [deleteReason, setDeleteReason] = useState('');
    const [deleting, setDeleting] = useState(false);

    const [auditToRestore, setAuditToRestore] = useState<Audit | null>(null);
    const [restoring, setRestoring] = useState(false);

    const [auditToForceDelete, setAuditToForceDelete] = useState<Audit | null>(null);
    const [forceDeleting, setForceDeleting] = useState(false);

    // Quick Edit modal state
    const [auditToEdit, setAuditToEdit] = useState<Audit | null>(null);
    const [editForm, setEditForm] = useState({
        patient_name: '',
        doctor_name: '',
        department: '',
        ward_name: '',
        visit_date: '',
        status: 'pending',
        summary_notes: '',
    });
    const [savingEdit, setSavingEdit] = useState(false);

    // Switch between Active view and Trash view
    const handleSwitchView = (trash: boolean) => {
        router.get(
            route('mra2.reports'),
            {
                ...filters,
                trash: trash ? '1' : undefined,
                status: trash ? 'trashed' : undefined,
                search: search || undefined,
            },
            { preserveState: true }
        );
    };

    // Client-side search & type filter
    const filtered = audits.filter((a) => {
        if (typeFilter !== 'all' && a.audit_type !== typeFilter) return false;
        if (search) {
            const s = search.toLowerCase();
            return (
                a.hn.includes(s) ||
                (a.vn && a.vn.toLowerCase().includes(s)) ||
                (a.an && a.an.toLowerCase().includes(s)) ||
                (a.patient_name && a.patient_name.toLowerCase().includes(s)) ||
                (a.doctor_name && a.doctor_name.toLowerCase().includes(s)) ||
                (a.ward_name && a.ward_name.toLowerCase().includes(s)) ||
                (a.deleted_by_name && a.deleted_by_name.toLowerCase().includes(s))
            );
        }
        return true;
    });

    // Handle Soft Delete
    const handleDeleteSubmit = () => {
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

    // Handle Restore
    const handleRestoreSubmit = () => {
        if (!auditToRestore) return;
        setRestoring(true);
        router.post(
            route('mra2.restore', auditToRestore.id),
            {},
            {
                onSuccess: () => {
                    setAuditToRestore(null);
                    setRestoring(false);
                },
                onError: () => setRestoring(false),
            }
        );
    };

    // Handle Force Delete
    const handleForceDeleteSubmit = () => {
        if (!auditToForceDelete) return;
        setForceDeleting(true);
        router.delete(route('mra2.force-delete', auditToForceDelete.id), {
            onSuccess: () => {
                setAuditToForceDelete(null);
                setForceDeleting(false);
            },
            onError: () => setForceDeleting(false),
        });
    };

    // Open Quick Edit Modal
    const handleOpenEdit = (a: Audit) => {
        setAuditToEdit(a);
        setEditForm({
            patient_name: a.patient_name || '',
            doctor_name: a.doctor_name || '',
            department: a.department || '',
            ward_name: a.ward_name || '',
            visit_date: a.visit_date || '',
            status: a.status || 'pending',
            summary_notes: a.summary_notes || '',
        });
    };

    // Save Quick Edit
    const handleSaveEditSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!auditToEdit) return;
        setSavingEdit(true);
        router.put(route('mra2.update', auditToEdit.id), editForm, {
            onSuccess: () => {
                setAuditToEdit(null);
                setSavingEdit(false);
            },
            onError: () => setSavingEdit(false),
        });
    };

    // Export CSV Client-Side
    const handleExportCSV = () => {
        if (filtered.length === 0) return;

        const headers = [
            'ID',
            'UUID',
            'HN',
            'VN/AN',
            'ประเภท',
            'ชื่อผู้ป่วย',
            'วันที่รับบริการ',
            'แผนก/วอร์ด',
            'แพทย์ผู้ดูแล',
            'คะแนน (%)',
            'สถานะ',
            is_trash_view ? 'ผู้ลบ' : 'ผู้ตรวจ',
            is_trash_view ? 'วันที่ลบ' : 'วันที่ตรวจ',
            ...(is_trash_view ? ['เหตุผลการลบ'] : []),
        ];

        const rows = filtered.map((a) => [
            a.id,
            a.uuid,
            a.hn,
            a.an || a.vn || '-',
            a.audit_type.toUpperCase(),
            maskPatientName(a.patient_name),
            a.visit_date || '-',
            a.ward_name || a.department || '-',
            a.doctor_name || '-',
            Number(a.accuracy_percentage).toFixed(1),
            a.status,
            is_trash_view
                ? a.deleted_by_name || a.deleter?.name || '-'
                : a.auditor?.name || '-',
            is_trash_view
                ? a.deleted_at || '-'
                : a.audited_at || '-',
            ...(is_trash_view ? [a.delete_reason || '-'] : []),
        ]);

        const csvContent =
            '\uFEFF' +
            [headers.join(','), ...rows.map((r) => r.map((c) => `"${c}"`).join(','))].join('\n');

        const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute(
            'download',
            `MRA2_Reports_${is_trash_view ? 'Trash_' : ''}${new Date().toISOString().slice(0, 10)}.csv`
        );
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    };

    return (
        <QualityPage
            tone="emerald"
            icon={FileSpreadsheet}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="รายงานผลการตรวจประเมินเวชระเบียน 2 (MRA 2 Reports)"
            subtitle="สรุปผลรายงานเวชระเบียน การจัดการข้อมูล แก้ไข ลบ และกู้คืนรายการตรวจ พร้อมส่งออก CSV"
            breadcrumbs={mra2Breadcrumbs({ title: 'รายงาน', href: route('mra2.reports') })}
            subNav={<Mra2SubNav active="mra2.reports" />}
        >
            <Panel
                title={
                    <div className="flex items-center gap-2">
                        <span>{is_trash_view ? 'ถังขยะ / รายการตรวจที่ถูกลบ (Trash Bin)' : 'สรุปผลรายงานเวชระเบียน (Active Audits)'}</span>
                        {is_trash_view && (
                            <span className="bg-rose-100 text-rose-800 text-[11px] font-bold px-2 py-0.5 rounded-full">
                                {filtered.length} รายการในถังขยะ
                            </span>
                        )}
                    </div>
                }
                action={
                    <div className="flex items-center gap-2">
                        {/* Tab Switch: Normal vs Trashed */}
                        <div className="flex rounded-lg border bg-slate-100 p-0.5 text-xs">
                            <button
                                type="button"
                                onClick={() => handleSwitchView(false)}
                                className={cn(
                                    'px-3 py-1 rounded-md font-medium transition-all flex items-center gap-1.5',
                                    !is_trash_view
                                        ? 'bg-white text-emerald-800 font-bold shadow-sm'
                                        : 'text-slate-600 hover:text-slate-900'
                                )}
                            >
                                <FileText className="w-3.5 h-3.5" />
                                รายการปกติ ({active_count})
                            </button>
                            <button
                                type="button"
                                onClick={() => handleSwitchView(true)}
                                className={cn(
                                    'px-3 py-1 rounded-md font-medium transition-all flex items-center gap-1.5',
                                    is_trash_view
                                        ? 'bg-rose-600 text-white font-bold shadow-sm'
                                        : 'text-rose-700 hover:bg-rose-50'
                                )}
                            >
                                <Trash2 className="w-3.5 h-3.5" />
                                ถังขยะ ({trashed_count})
                            </button>
                        </div>

                        <Button
                            size="sm"
                            onClick={handleExportCSV}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5 text-xs h-8"
                        >
                            <FileSpreadsheet className="w-4 h-4" />
                            ส่งออกเป็น CSV
                        </Button>
                    </div>
                }
            >
                {/* Search & Filters */}
                <div className="p-4 bg-slate-50/70 border-b flex flex-wrap items-center justify-between gap-3 text-xs">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative">
                            <Search className="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                placeholder={is_trash_view ? 'ค้นหา HN, ชื่อ, หรือผู้ลบ...' : 'ค้นหา HN, AN, VN หรือชื่อ...'}
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className={cn(qualityInput, 'h-8 w-64 text-xs pl-8')}
                            />
                        </div>

                        <div className="flex rounded-lg border bg-white p-0.5">
                            <button
                                type="button"
                                onClick={() => setTypeFilter('all')}
                                className={cn(
                                    'px-2.5 py-1 rounded-md text-xs font-medium transition-all',
                                    typeFilter === 'all'
                                        ? 'bg-emerald-600 text-white font-bold'
                                        : 'text-slate-600 hover:bg-slate-50'
                                )}
                            >
                                ทั้งหมด ({audits.length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setTypeFilter('opd')}
                                className={cn(
                                    'px-2.5 py-1 rounded-md text-xs font-medium transition-all',
                                    typeFilter === 'opd'
                                        ? 'bg-blue-600 text-white font-bold'
                                        : 'text-slate-600 hover:bg-slate-50'
                                )}
                            >
                                OPD ({audits.filter((a) => a.audit_type === 'opd').length})
                            </button>
                            <button
                                type="button"
                                onClick={() => setTypeFilter('ipd')}
                                className={cn(
                                    'px-2.5 py-1 rounded-md text-xs font-medium transition-all',
                                    typeFilter === 'ipd'
                                        ? 'bg-purple-600 text-white font-bold'
                                        : 'text-slate-600 hover:bg-slate-50'
                                )}
                            >
                                IPD ({audits.filter((a) => a.audit_type === 'ipd').length})
                            </button>
                        </div>
                    </div>

                    <div className="text-slate-500 font-mono text-xs">
                        แสดง {filtered.length} จาก {audits.length} รายการ
                    </div>
                </div>

                {/* Table */}
                <div className="overflow-x-auto">
                    {filtered.length === 0 ? (
                        <EmptyState
                            icon={is_trash_view ? Trash2 : BarChart3}
                            title={is_trash_view ? 'ไม่มีรายการในถังขยะ' : 'ไม่พบข้อมูลรายงาน'}
                            description={
                                is_trash_view
                                    ? 'ยังไม่มีรายการตรวจเวชระเบียนที่ถูกลบในขณะนี้'
                                    : 'ยังไม่มีประวัติการประเมิน หรือไม่ตรงกับเงื่อนไขการค้นหา'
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
                                    <th className="px-3 py-3">แผนก / วอร์ด</th>
                                    <th className="px-3 py-3">แพทย์</th>
                                    {is_trash_view ? (
                                        <th className="px-3 py-3 text-rose-700">ผู้ลบ & วันที่ลบ</th>
                                    ) : (
                                        <th className="px-3 py-3">ผู้ตรวจ</th>
                                    )}
                                    <th className="px-3 py-3 text-right">คะแนน</th>
                                    <th className="px-4 py-3 text-right">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {filtered.map((a) => {
                                    const score = Number(a.accuracy_percentage);
                                    return (
                                        <tr key={a.id} className={cn('hover:bg-slate-50', is_trash_view && 'bg-rose-50/20')}>
                                            {/* Patient & HN */}
                                            <td className="px-4 py-3">
                                                <div className="font-bold text-slate-800">
                                                    {maskPatientName(a.patient_name)}
                                                </div>
                                                <div className="text-[11px] font-mono text-slate-500">
                                                    HN: {a.hn}
                                                </div>
                                            </td>

                                            {/* Type */}
                                            <td className="px-3 py-3">
                                                <span
                                                    className={cn(
                                                        'text-[10px] font-bold px-1.5 py-0.5 rounded uppercase',
                                                        a.audit_type === 'ipd'
                                                            ? 'bg-purple-100 text-purple-800'
                                                            : 'bg-blue-100 text-blue-800'
                                                    )}
                                                >
                                                    {a.audit_type}
                                                </span>
                                            </td>

                                            {/* VN / AN */}
                                            <td className="px-3 py-3 font-mono text-[11px]">
                                                {a.an ? `AN: ${a.an}` : a.vn ? `VN: ${a.vn}` : '-'}
                                            </td>

                                            {/* Visit Date */}
                                            <td className="px-3 py-3 text-slate-600">
                                                {a.visit_date || '-'}
                                            </td>

                                            {/* Department / Ward */}
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[130px]" title={a.ward_name || a.department || ''}>
                                                {a.ward_name || a.department || '-'}
                                            </td>

                                            {/* Doctor */}
                                            <td className="px-3 py-3 text-slate-600 truncate max-w-[120px]" title={a.doctor_name || ''}>
                                                {a.doctor_name || '-'}
                                            </td>

                                            {/* Trashed Info vs Auditor Info */}
                                            {is_trash_view ? (
                                                <td className="px-3 py-3">
                                                    <div className="font-semibold text-rose-700 flex items-center gap-1">
                                                        <User className="w-3 h-3 text-rose-500" />
                                                        {a.deleted_by_name || a.deleter?.name || 'ไม่ระบุผู้ลบ'}
                                                    </div>
                                                    <div className="text-[10px] text-slate-500 font-mono mt-0.5 flex items-center gap-1">
                                                        <Clock className="w-2.5 h-2.5 text-slate-400" />
                                                        {a.deleted_at ? new Date(a.deleted_at).toLocaleString('th-TH') : '-'}
                                                    </div>
                                                    {a.delete_reason && (
                                                        <div className="text-[10px] text-slate-600 italic mt-0.5 bg-rose-100/60 px-1 py-0.5 rounded">
                                                            เหตุผล: {a.delete_reason}
                                                        </div>
                                                    )}
                                                </td>
                                            ) : (
                                                <td className="px-3 py-3 text-slate-600">
                                                    {a.auditor?.name || '-'}
                                                </td>
                                            )}

                                            {/* Score */}
                                            <td className="px-3 py-3 text-right">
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
                                            </td>

                                            {/* Action Buttons */}
                                            <td className="px-4 py-3 text-right">
                                                <div className="flex items-center justify-end gap-1">
                                                    {is_trash_view ? (
                                                        <>
                                                            {/* Restore Button */}
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 px-2 text-xs text-emerald-700 border-emerald-300 hover:bg-emerald-50 gap-1 font-semibold"
                                                                title="กู้คืนรายการนี้"
                                                                onClick={() => setAuditToRestore(a)}
                                                            >
                                                                <RotateCcw className="h-3.5 w-3.5" />
                                                                กู้คืน
                                                            </Button>

                                                            {/* Permanent Delete Button */}
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-rose-500 hover:text-rose-700 hover:bg-rose-50"
                                                                title="ลบถาวร"
                                                                onClick={() => setAuditToForceDelete(a)}
                                                            >
                                                                <Trash2 className="h-3.5 w-3.5" />
                                                            </Button>
                                                        </>
                                                    ) : (
                                                        <>
                                                            {/* Print Sticker */}
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-slate-600 hover:text-emerald-700"
                                                                title="พิมพ์สติกเกอร์ QR Code"
                                                                onClick={() => setSelectedAuditForSticker(a)}
                                                            >
                                                                <QrCode className="h-4 w-4" />
                                                            </Button>

                                                            {/* View Details */}
                                                            <Link href={route('mra2.show', a.id)}>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 p-0 text-slate-600 hover:text-slate-900"
                                                                    title="ดูรายละเอียดผลตรวจ"
                                                                >
                                                                    <Eye className="h-4 w-4" />
                                                                </Button>
                                                            </Link>

                                                            {/* Re-audit / Criteria Edit */}
                                                            <Link href={route('mra2.audit', a.id)}>
                                                                <Button
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 w-7 p-0 text-blue-600 hover:text-blue-800 hover:bg-blue-50"
                                                                    title="เปิดฟอร์มตรวจประเมิน / แก้ไขเกณฑ์"
                                                                >
                                                                    <Edit className="h-4 w-4" />
                                                                </Button>
                                                            </Link>

                                                            {/* Quick Edit Header */}
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-amber-600 hover:text-amber-800 hover:bg-amber-50"
                                                                title="แก้ไขข้อมูลทั่วไป"
                                                                onClick={() => handleOpenEdit(a)}
                                                            >
                                                                <Pencil className="h-4 w-4" />
                                                            </Button>

                                                            {/* Soft Delete */}
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                className="h-7 w-7 p-0 text-rose-500 hover:text-rose-700 hover:bg-rose-50"
                                                                title="ลบรายการตรวจ"
                                                                onClick={() => setAuditToDelete(a)}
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
            </Panel>

            {/* Sticker Modal */}
            {selectedAuditForSticker && (
                <ChartStickerModal
                    open={Boolean(selectedAuditForSticker)}
                    onOpenChange={(open) => !open && setSelectedAuditForSticker(null)}
                    audit={selectedAuditForSticker}
                />
            )}

            {/* Soft Delete Confirmation Modal (พร้อมบันทึกชื่อผู้ลบ) */}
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
                                <div className="text-slate-500">
                                    ประเภท: {auditToDelete.audit_type.toUpperCase()} • คะแนน: {Number(auditToDelete.accuracy_percentage).toFixed(1)}%
                                </div>
                            </div>

                            {/* Recorded Deleter Notice */}
                            <div className="bg-amber-50 border border-amber-200 text-amber-800 p-2.5 rounded-lg flex items-start gap-2">
                                <User className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                                <div>
                                    <span className="font-bold">ระบบจะบันทึกชื่อผู้ลบเป็น:</span>{' '}
                                    <span className="underline font-semibold">{currentUser?.name || 'ผู้ดูแลระบบ'}</span>
                                    <div className="text-[11px] text-amber-700 mt-0.5">
                                        ประวัติการลบและชื่อผู้ลบจะถูกจัดเก็บไว้เพื่อการตรวจสอบย้อนหลัง
                                    </div>
                                </div>
                            </div>

                            {/* Reason Input */}
                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">
                                    เหตุผลในการลบ (ถ้ามี):
                                </label>
                                <textarea
                                    value={deleteReason}
                                    onChange={(e) => setDeleteReason(e.target.value)}
                                    placeholder="เช่น ตรวจซ้ำซ้อน, เลือก Visit ผิดเคส, บันทึกผิดพลาด..."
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
                            onClick={handleDeleteSubmit}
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
                            onClick={handleRestoreSubmit}
                            className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                        >
                            <RotateCcw className="w-4 h-4" />
                            {restoring ? 'กำลังกู้คืน...' : 'ยืนยันกู้คืน'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Force Delete Confirmation Modal */}
            <Dialog open={Boolean(auditToForceDelete)} onOpenChange={(open) => !open && setAuditToForceDelete(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-700 text-base">
                            <AlertTriangle className="w-5 h-5 text-rose-600" />
                            ลบรายการตรวจเวชระเบียนถาวร
                        </DialogTitle>
                        <DialogDescription className="text-xs text-rose-600 font-medium">
                            การลบถาวรจะไม่สามารถกู้คืนข้อมูลและรายละเอียดคะแนนทั้งหมดได้อีก
                        </DialogDescription>
                    </DialogHeader>

                    {auditToForceDelete && (
                        <div className="bg-rose-50 p-3 rounded-lg border border-rose-200 text-xs space-y-1">
                            <div className="font-bold text-slate-800">
                                {maskPatientName(auditToForceDelete.patient_name)}
                            </div>
                            <div className="text-slate-500 font-mono">
                                HN: {auditToForceDelete.hn} {auditToForceDelete.an ? `• AN: ${auditToForceDelete.an}` : auditToForceDelete.vn ? `• VN: ${auditToForceDelete.vn}` : ''}
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={forceDeleting}
                            onClick={() => setAuditToForceDelete(null)}
                            className="text-xs"
                        >
                            ยกเลิก
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            disabled={forceDeleting}
                            onClick={handleForceDeleteSubmit}
                            className="bg-rose-700 hover:bg-rose-800 text-white text-xs gap-1.5"
                        >
                            <Trash2 className="w-4 h-4" />
                            {forceDeleting ? 'กำลังลบ...' : 'ยืนยันลบถาวร'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Quick Edit Modal */}
            <Dialog open={Boolean(auditToEdit)} onOpenChange={(open) => !open && setAuditToEdit(null)}>
                <DialogContent className="max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-slate-800 text-base">
                            <Pencil className="w-4 h-4 text-emerald-600" />
                            แก้ไขข้อมูลทั่วไปของแฟ้มเวชระเบียน
                        </DialogTitle>
                        <DialogDescription className="text-xs text-slate-500">
                            HN: {auditToEdit?.hn} {auditToEdit?.an ? `• AN: ${auditToEdit?.an}` : auditToEdit?.vn ? `• VN: ${auditToEdit?.vn}` : ''}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSaveEditSubmit} className="space-y-3 py-2 text-xs">
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">ชื่อผู้ป่วย</label>
                                <input
                                    type="text"
                                    value={editForm.patient_name}
                                    onChange={(e) => setEditForm({ ...editForm, patient_name: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8')}
                                />
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">แพทย์ผู้ดูแล</label>
                                <input
                                    type="text"
                                    value={editForm.doctor_name}
                                    onChange={(e) => setEditForm({ ...editForm, doctor_name: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8')}
                                />
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">แผนก / แผนกตรวจ</label>
                                <input
                                    type="text"
                                    value={editForm.department}
                                    onChange={(e) => setEditForm({ ...editForm, department: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8')}
                                />
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">หอผู้ป่วย / วอร์ด</label>
                                <input
                                    type="text"
                                    value={editForm.ward_name}
                                    onChange={(e) => setEditForm({ ...editForm, ward_name: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8')}
                                />
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">วันที่รับบริการ</label>
                                <input
                                    type="date"
                                    value={editForm.visit_date}
                                    onChange={(e) => setEditForm({ ...editForm, visit_date: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8')}
                                />
                            </div>

                            <div>
                                <label className="block font-semibold text-slate-700 mb-1">สถานะการตรวจ</label>
                                <select
                                    value={editForm.status}
                                    onChange={(e) => setEditForm({ ...editForm, status: e.target.value })}
                                    className={cn(qualityInput, 'w-full text-xs h-8 bg-white')}
                                >
                                    <option value="pending">รอการตรวจ (Pending)</option>
                                    <option value="in_progress">กำลังตรวจ (In Progress)</option>
                                    <option value="audited">ตรวจเสร็จสมบูรณ์ (Audited)</option>
                                    <option value="corrected">แก้ไขผลแล้ว (Corrected)</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label className="block font-semibold text-slate-700 mb-1">บันทึกสรุป / สรุปข้อเสนอแนะ</label>
                            <textarea
                                value={editForm.summary_notes}
                                onChange={(e) => setEditForm({ ...editForm, summary_notes: e.target.value })}
                                rows={3}
                                placeholder="บันทึกข้อสังเกต หรือข้อเสนอแนะสำหรับแฟ้มนี้..."
                                className={cn(qualityInput, 'w-full text-xs p-2')}
                            />
                        </div>

                        <DialogFooter className="gap-2 pt-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={savingEdit}
                                onClick={() => setAuditToEdit(null)}
                                className="text-xs"
                            >
                                ยกเลิก
                            </Button>
                            <Button
                                type="submit"
                                size="sm"
                                disabled={savingEdit}
                                className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs gap-1.5"
                            >
                                <Save className="w-4 h-4" />
                                {savingEdit ? 'กำลังบันทึก...' : 'บันทึกการแก้ไข'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </QualityPage>
    );
}
