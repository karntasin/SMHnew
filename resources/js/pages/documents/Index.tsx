import React, { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Plus, Search, Eye, Send, FileText, Download } from 'lucide-react';
import { cn } from '@/lib/utils';
import DocumentShell from './DocumentShell';
import { DOCUMENT_STATUS_BADGE, DOCUMENT_STATUS_LABELS, documentBreadcrumbs } from './DocumentSubNav';
import ForwardDocumentDialog from './ForwardDocumentDialog';
import OfficialMemoDialog from './components/OfficialMemoDialog';

interface Document {
    id: number;
    document_number: string;
    title: string;
    description: string | null;
    summary_for_director: string | null;
    status: string;
    urgency?: string;
    created_at: string;
    document_date: string;
    due_date?: string | null;
    origin_type: string;
    type: string;
    sender_name?: string | null;
    department?: { name: string } | null;
    creator?: { name: string; prefix?: string | null; position?: string };
    director_comment?: string | null;
    director_signature_path?: string | null;
    stamp_path?: string | null;
    director_signed_at?: string | null;
    actions?: {
        action_type: string;
        created_at?: string;
        sender?: { name: string; prefix?: string | null; position?: string } | null;
        receiver_user?: { name: string; prefix?: string | null; position?: string } | null;
    }[];
    tracking_progress?: {
        total: number;
        acknowledged: number;
        completed: number;
        percent: number;
    };
}

interface Props {
    documents: {
        data: Document[];
        links: any[];
        current_page?: number;
        last_page?: number;
    };
    filters: {
        status: string;
        search: string;
    };
    statusCounts: Record<string, number>;
    inboxCount?: number;
    departments?: { id: number; name: string }[];
    users?: { id: number; name: string; department_id?: number | null }[];
}

const FILTERS = [
    { key: 'all', label: 'ทั้งหมด' },
    { key: 'registered', label: 'รับเข้าแล้ว' },
    { key: 'pending_director', label: 'รอ ผอ.' },
    { key: 'approved', label: 'อนุมัติแล้ว' },
    { key: 'in_progress', label: 'กำลังติดตาม' },
    { key: 'completed', label: 'เสร็จสิ้น' },
    { key: 'archived', label: 'เข้าคลัง' },
];

export default function Index({ documents, filters, statusCounts = {}, departments = [], users = [] }: Props) {
    const { auth } = usePage<any>().props;
    const userRoles: string[] = (auth?.user?.roles || []).map((r: any) =>
        (typeof r === 'string' ? r : r.name || '').toLowerCase()
    );
    const canForward = userRoles.includes('header') || userRoles.includes('admin') || userRoles.includes('superuser');
    const isBoss = userRoles.includes('boss');

    const [search, setSearch] = useState(filters?.search || '');
    const [forwardDoc, setForwardDoc] = useState<Document | null>(null);
    const [isForwardOpen, setIsForwardOpen] = useState(false);
    const [memoDoc, setMemoDoc] = useState<Document | null>(null);
    const [isMemoOpen, setIsMemoOpen] = useState(false);
    const currentStatus = filters?.status || 'all';

    const apply = (status = currentStatus, page?: number) => {
        router.get(
            route('documents.index'),
            {
                status: status !== 'all' ? status : undefined,
                search: search || undefined,
                page,
            },
            { preserveState: true },
        );
    };

    return (
        <DocumentShell
            active="documents.index"
            title="รายการหนังสือ"
            breadcrumbs={documentBreadcrumbs([{ title: 'รายการหนังสือ', href: route('documents.index') }])}
        >
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold text-slate-900">รายการหนังสือ</h1>
                    <p className="mt-1 text-sm text-slate-500">ค้นหา กรองสถานะ และเปิดดูรายละเอียดการดำเนินงาน</p>
                </div>
                {!isBoss && (
                    <Button asChild className="rounded-xl bg-indigo-600 hover:bg-indigo-700">
                        <Link href={route('documents.create')}>
                            <Plus className="mr-2 h-4 w-4" />
                            รับหนังสือเข้า
                        </Link>
                    </Button>
                )}
            </div>

            <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                {FILTERS.map((f) => {
                    const count = statusCounts[f.key] ?? 0;
                    const active = currentStatus === f.key;
                    return (
                        <button
                            key={f.key}
                            type="button"
                            onClick={() => apply(f.key)}
                            className={cn(
                                'rounded-2xl border p-3 text-left transition',
                                active
                                    ? 'border-indigo-400 bg-indigo-50 shadow-sm ring-2 ring-indigo-200'
                                    : 'border-slate-200 bg-white hover:border-indigo-200',
                            )}
                        >
                            <div className="text-xs text-slate-500">{f.label}</div>
                            <div className="mt-1 text-xl font-semibold tabular-nums text-slate-900">{count}</div>
                        </button>
                    );
                })}
            </div>

            <div className="rounded-3xl border border-indigo-100/80 bg-white/90 p-4 shadow-xl shadow-indigo-900/5 backdrop-blur">
                <div className="mb-4 flex flex-wrap gap-3">
                    <div className="relative min-w-[220px] flex-1">
                        <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            className="rounded-xl border-slate-200 pl-10"
                            placeholder="ค้นหาเลขที่ / เรื่อง / ผู้ส่ง..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => e.key === 'Enter' && apply()}
                        />
                    </div>
                    <Button onClick={() => apply()} className="rounded-xl bg-indigo-600 hover:bg-indigo-700">
                        ค้นหา
                    </Button>
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>เลขที่</TableHead>
                            <TableHead>เรื่อง</TableHead>
                            <TableHead>ความเร่งด่วน</TableHead>
                            <TableHead>สถานะ</TableHead>
                            <TableHead>ความคืบหน้าแจกจ่าย</TableHead>
                            <TableHead>ลงวันที่</TableHead>
                            <TableHead>กำหนดส่ง</TableHead>
                            <TableHead className="text-right">จัดการ</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {documents.data.length === 0 ? (
                            <TableRow>
                                <TableCell colSpan={8} className="py-10 text-center text-slate-400">
                                    ไม่พบหนังสือตามเงื่อนไข
                                </TableCell>
                            </TableRow>
                        ) : (
                            documents.data.map((doc) => {
                                const prog = doc.tracking_progress;
                                return (
                                    <TableRow key={doc.id} className="hover:bg-indigo-50/40">
                                        <TableCell className="font-mono text-xs text-indigo-700 font-semibold">{doc.document_number || '-'}</TableCell>
                                        <TableCell className="max-w-[280px]">
                                            <div className="truncate font-medium">{doc.title}</div>
                                            <div className="text-[11px] text-slate-400">
                                                {doc.type === 'circular' ? 'หนังสือเวียน' : 'หนังสือทั่วไป'} · สร้างโดย {doc.creator?.name || '-'}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {doc.urgency && doc.urgency !== 'normal' ? (
                                                <Badge className="bg-rose-100 text-rose-800 border-rose-300 text-xs">
                                                    {doc.urgency === 'urgent' ? 'ด่วน' : doc.urgency === 'very_urgent' ? 'ด่วนมาก' : 'ด่วนที่สุด'}
                                                </Badge>
                                            ) : (
                                                <span className="text-xs text-slate-400">ปกติ</span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline" className={cn(DOCUMENT_STATUS_BADGE[doc.status])}>
                                                {DOCUMENT_STATUS_LABELS[doc.status] || doc.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {prog && prog.total > 0 ? (
                                                <div className="space-y-1 min-w-[120px]">
                                                    <div className="flex justify-between text-[11px] text-slate-600">
                                                        <span>รับ {prog.acknowledged}/{prog.total}</span>
                                                        <span className="font-bold text-emerald-700">{prog.percent}%</span>
                                                    </div>
                                                    <div className="w-full bg-slate-100 rounded-full h-1.5 overflow-hidden">
                                                        <div 
                                                            className="bg-emerald-500 h-1.5 rounded-full" 
                                                            style={{ width: `${prog.percent}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            ) : (
                                                <span className="text-xs text-slate-400">-</span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-slate-500 text-xs">
                                            {doc.document_date ? new Date(doc.document_date).toLocaleDateString('th-TH') : '-'}
                                        </TableCell>
                                        <TableCell>
                                            {doc.due_date ? (
                                                <span className={new Date(doc.due_date) < new Date() ? 'text-red-600 font-bold text-xs' : 'text-slate-500 text-xs'}>
                                                    {new Date(doc.due_date).toLocaleDateString('th-TH')}
                                                </span>
                                            ) : '-'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                {(['approved', 'in_progress', 'completed', 'rejected'].includes(doc.status) || !!doc.director_signed_at) && (
                                                    <>
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="rounded-xl border-violet-200 text-violet-700 hover:bg-violet-50 hover:text-violet-800"
                                                            onClick={() => {
                                                                setMemoDoc(doc);
                                                                setIsMemoOpen(true);
                                                            }}
                                                            title="ดูแบบฟอร์มบันทึกข้อความ"
                                                        >
                                                            <FileText className="mr-1 h-3.5 w-3.5" /> บันทึกข้อความ
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="rounded-xl border-emerald-200 text-emerald-700 hover:bg-emerald-50 hover:text-emerald-800"
                                                            title="ดาวน์โหลดบันทึกข้อความ (PDF)"
                                                        >
                                                            <a href={`${route('documents.memoPdf', doc.id)}?download=1`} target="_blank" rel="noopener noreferrer">
                                                                <Download className="mr-1 h-3.5 w-3.5" /> PDF
                                                            </a>
                                                        </Button>
                                                    </>
                                                )}
                                                {canForward && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="rounded-xl border-indigo-200 text-indigo-700 hover:bg-indigo-50 hover:text-indigo-800"
                                                        onClick={() => {
                                                            setForwardDoc(doc);
                                                            setIsForwardOpen(true);
                                                        }}
                                                    >
                                                        <Send className="mr-1 h-3.5 w-3.5" /> ส่งต่อ
                                                    </Button>
                                                )}
                                                <Button asChild size="sm" variant="outline" className="rounded-xl">
                                                    <Link href={route('documents.show', doc.id)}>
                                                        <Eye className="mr-1 h-3.5 w-3.5" /> เปิด
                                                    </Link>
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                );
                            })
                        )}
                    </TableBody>
                </Table>

                {(documents.last_page ?? 1) > 1 && (
                    <div className="mt-4 flex justify-end gap-2">
                        {documents.links?.map((link: any, i: number) => (
                            <Button
                                key={i}
                                size="sm"
                                variant={link.active ? 'default' : 'outline'}
                                className="rounded-lg"
                                disabled={!link.url}
                                onClick={() => link.url && router.get(link.url, {}, { preserveState: true })}
                                dangerouslySetInnerHTML={{ __html: link.label }}
                            />
                        ))}
                    </div>
                )}
            </div>

            <ForwardDocumentDialog
                open={isForwardOpen}
                onOpenChange={setIsForwardOpen}
                document={forwardDoc}
                departments={departments}
                users={users}
                onSuccess={() => {
                    // refresh current list
                    apply();
                }}
            />

            {memoDoc && (
                <OfficialMemoDialog
                    open={isMemoOpen}
                    onOpenChange={setIsMemoOpen}
                    document={memoDoc}
                    senderInfo={{
                        prefix: memoDoc.actions?.find((a) => a.action_type === 'submit_boss')?.sender?.prefix || memoDoc.creator?.prefix || null,
                        name: memoDoc.actions?.find((a) => a.action_type === 'submit_boss')?.sender?.name || memoDoc.creator?.name || memoDoc.sender_name || 'เจ้าหน้าที่',
                        position: memoDoc.actions?.find((a) => a.action_type === 'submit_boss')?.sender?.position || memoDoc.creator?.position || 'เจ้าหน้าที่',
                        submitted_at: memoDoc.actions?.find((a) => a.action_type === 'submit_boss')?.created_at || memoDoc.document_date,
                    }}
                />
            )}
        </DocumentShell>
    );
}
