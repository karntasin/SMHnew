import React, { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { BreadcrumbItem } from '@/types';
import {
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  Database,
  FileDown,
  FileSpreadsheet,
  RefreshCw,
  Search,
  XCircle,
} from 'lucide-react';
import { useDebounce } from 'use-debounce';

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'ตั้งค่าระบบ', href: '/settings-hub' },
  { title: 'ยกเลิกรหัสวินิจฉัย', href: '/settings/cancel-icd10' },
];

interface CancelIcd10Row {
  id: number;
  code: string;
  normalized_code: string;
  name: string | null;
  tname: string | null;
  spclty: string | null;
  code3: string | null;
  code4: string | null;
  code5: string | null;
  sex: number | null;
  ipd_valid: string | null;
  icd10compat: string | null;
  icd10tmcompat: string | null;
  active_status: string | null;
  codeset: string | null;
  synced_at: string | null;
}

interface PaginationLink {
  url: string | null;
  label: string;
  active: boolean;
}

interface PaginatedRecords {
  data: CancelIcd10Row[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
  links: PaginationLink[];
}

interface Props {
  records: PaginatedRecords;
  filters: {
    search?: string;
    active_status?: string;
    icd10tmcompat?: string;
  };
  stats: {
    total_count: number;
    active_y_count: number;
    active_n_count: number;
    tm_compat_count: number;
    nhso_total: number;
    last_synced_at: string | null;
  };
}

export default function CancelIcd10Index({ records, filters, stats }: Props) {
  const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
  const [search, setSearch] = useState(filters.search || '');
  const [activeStatus, setActiveStatus] = useState(filters.active_status || '');
  const [icd10tmcompat, setIcd10tmcompat] = useState(filters.icd10tmcompat || '');
  const [syncing, setSyncing] = useState(false);
  const [debouncedSearch] = useDebounce(search, 350);

  useEffect(() => {
    const currentSearch = filters.search || '';
    const currentActive = filters.active_status || '';
    const currentTm = filters.icd10tmcompat || '';
    if (debouncedSearch !== currentSearch || activeStatus !== currentActive || icd10tmcompat !== currentTm) {
      router.get(
        route('settings.cancel-icd10.index'),
        {
          search: debouncedSearch || undefined,
          active_status: activeStatus || undefined,
          icd10tmcompat: icd10tmcompat || undefined,
        },
        {
          preserveState: true,
          replace: true,
        }
      );
    }
  }, [debouncedSearch, activeStatus, icd10tmcompat]);

  const exportQuery = {
    ...(search ? { search } : {}),
    ...(activeStatus ? { active_status: activeStatus } : {}),
    ...(icd10tmcompat ? { icd10tmcompat } : {}),
  };

  const excelHref = route('settings.cancel-icd10.export-excel', exportQuery);
  const pdfHref = route('settings.cancel-icd10.export-pdf', exportQuery);

  const handleSync = () => {
    setSyncing(true);
    router.post(
      route('settings.cancel-icd10.sync'),
      {},
      {
        preserveScroll: true,
        onFinish: () => setSyncing(false),
      }
    );
  };

  const handleResetFilters = () => {
    setSearch('');
    setActiveStatus('');
    setIcd10tmcompat('');
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="ยกเลิกรหัสวินิจฉัย" />

      <div className="container mx-auto max-w-7xl px-4 py-6">
        <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <Link href="/settings-hub">
              <Button variant="ghost" size="icon" aria-label="กลับหน้าตั้งค่าระบบ">
                <ArrowLeft className="h-5 w-5" />
              </Button>
            </Link>
            <div>
              <h1 className="flex items-center gap-2 text-2xl font-bold tracking-tight">
                <AlertTriangle className="h-6 w-6 text-amber-600" />
                ยกเลิกรหัสวินิจฉัย
              </h1>
              <p className="text-sm text-muted-foreground">
                รายงานรหัสวินิจฉัยโรคในตาราง <code className="font-mono">icd101</code> (HOSxP) ที่ไม่ตรงกับตารางอ้างอิง{' '}
                <code className="font-mono">nhso_eclaim_icd101s</code> (สปสช.)
              </p>
            </div>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <Button variant="outline" onClick={handleSync} disabled={syncing}>
              <RefreshCw className={`mr-2 h-4 w-4 ${syncing ? 'animate-spin' : ''}`} />
              {syncing ? 'กำลังซิงค์...' : 'ซิงค์เทียบ HOSxP ล่าสุด'}
            </Button>
            <a href={excelHref}>
              <Button variant="outline" className="border-emerald-300 text-emerald-700 hover:bg-emerald-50">
                <FileSpreadsheet className="mr-2 h-4 w-4" />
                ส่งออก Excel
              </Button>
            </a>
            <a href={pdfHref} target="_blank" rel="noreferrer">
              <Button className="bg-rose-600 text-white hover:bg-rose-700">
                <FileDown className="mr-2 h-4 w-4" />
                ส่งออก PDF
              </Button>
            </a>
          </div>
        </div>

        {props.flash?.success && (
          <div className="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {props.flash.success}
          </div>
        )}

        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card>
            <CardHeader className="pb-2">
              <CardDescription>รหัสที่ไม่ตรงกับ สปสช. (cancel_icd10)</CardDescription>
              <CardTitle className="text-2xl font-bold text-amber-700">
                {stats.total_count.toLocaleString()}
              </CardTitle>
            </CardHeader>
            <CardContent className="pt-0 text-xs text-muted-foreground">
              รหัสอ้างอิงใน สปสช.: {stats.nhso_total.toLocaleString()} รายการ
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardDescription>ยังเปิดใช้งานใน HOSxP (active = Y)</CardDescription>
              <CardTitle className="flex items-center gap-2 text-2xl font-bold text-emerald-700">
                <CheckCircle2 className="h-5 w-5" />
                {stats.active_y_count.toLocaleString()}
              </CardTitle>
            </CardHeader>
            <CardContent className="pt-0 text-xs text-muted-foreground">
              ควรตรวจสอบและพิจารณายกเลิกการใช้งานใน HOSxP
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardDescription>ปิดใช้งานแล้ว (active = N)</CardDescription>
              <CardTitle className="flex items-center gap-2 text-2xl font-bold text-slate-600">
                <XCircle className="h-5 w-5" />
                {stats.active_n_count.toLocaleString()}
              </CardTitle>
            </CardHeader>
            <CardContent className="pt-0 text-xs text-muted-foreground">
              ICD10-TM Compat (Y): {stats.tm_compat_count.toLocaleString()} รายการ
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="pb-2">
              <CardDescription>ซิงค์ข้อมูลล่าสุด</CardDescription>
              <CardTitle className="flex items-center gap-2 text-base font-semibold">
                <Database className="h-4 w-4 text-blue-600" />
                {stats.last_synced_at || '-'}
              </CardTitle>
            </CardHeader>
            <CardContent className="pt-0 text-xs text-muted-foreground">
              ข้อมูลตามเงื่อนไขที่กรอง: {records.total.toLocaleString()} รายการ
            </CardContent>
          </Card>
        </div>

        <Card className="mb-6">
          <CardContent className="pt-6">
            <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
              <div className="relative w-full md:w-96">
                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  placeholder="ค้นหารหัสโรค, ชื่อโรค (EN/TH), กลุ่มโรค (code3)..."
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  className="pl-10"
                />
              </div>

              <div className="flex flex-wrap items-center gap-2">
                <select
                  value={activeStatus}
                  onChange={(e) => setActiveStatus(e.target.value)}
                  className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                  aria-label="กรองตามสถานะ Active"
                >
                  <option value="">Active: ทั้งหมด</option>
                  <option value="Y">Active = Y (ใช้งาน)</option>
                  <option value="N">Active = N (ไม่ใช้งาน)</option>
                </select>

                <select
                  value={icd10tmcompat}
                  onChange={(e) => setIcd10tmcompat(e.target.value)}
                  className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                  aria-label="กรองตาม ICD10-TM Compat"
                >
                  <option value="">ICD10-TM: ทั้งหมด</option>
                  <option value="Y">ICD10-TM = Y</option>
                  <option value="N">ICD10-TM ≠ Y</option>
                </select>

                {(search || activeStatus || icd10tmcompat) && (
                  <Button variant="ghost" size="sm" onClick={handleResetFilters}>
                    ล้างตัวกรอง
                  </Button>
                )}
              </div>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>รายการรหัสวินิจฉัยที่พบใน HOSxP แต่ไม่ตรงกับ สปสช.</CardTitle>
            <CardDescription>
              แสดง {records.from || 0} - {records.to || 0} จากทั้งหมด {records.total.toLocaleString()} รายการ
            </CardDescription>
          </CardHeader>
          <CardContent>
            <div className="overflow-x-auto rounded-md border">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead className="w-[60px] text-center">#</TableHead>
                    <TableHead className="w-[110px]">รหัสโรค</TableHead>
                    <TableHead>ชื่อโรค (ภาษาอังกฤษ)</TableHead>
                    <TableHead>ชื่อโรค (ภาษาไทย)</TableHead>
                    <TableHead className="w-[80px] text-center">Code3</TableHead>
                    <TableHead className="w-[70px] text-center">เพศ</TableHead>
                    <TableHead className="w-[90px] text-center">ICD10</TableHead>
                    <TableHead className="w-[100px] text-center">ICD10-TM</TableHead>
                    <TableHead className="w-[90px] text-center">Active</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {records.data.length === 0 ? (
                    <TableRow>
                      <TableCell colSpan={9} className="py-10 text-center text-muted-foreground">
                        ไม่พบข้อมูลตามเงื่อนไขที่ค้นหา
                      </TableCell>
                    </TableRow>
                  ) : (
                    records.data.map((row, idx) => (
                      <TableRow key={row.id}>
                        <TableCell className="text-center text-xs text-muted-foreground">
                          {(records.from || 1) + idx}
                        </TableCell>
                        <TableCell className="font-mono font-semibold text-blue-700">
                          {row.normalized_code || row.code.trim()}
                        </TableCell>
                        <TableCell className="max-w-xs text-sm">{row.name || '-'}</TableCell>
                        <TableCell className="max-w-xs text-sm">{row.tname || '-'}</TableCell>
                        <TableCell className="text-center font-mono text-xs">{row.code3 || '-'}</TableCell>
                        <TableCell className="text-center text-xs">{row.sex ?? '-'}</TableCell>
                        <TableCell className="text-center text-xs">{row.icd10compat || '-'}</TableCell>
                        <TableCell className="text-center text-xs">{row.icd10tmcompat || '-'}</TableCell>
                        <TableCell className="text-center">
                          {row.active_status === 'Y' ? (
                            <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">Y</Badge>
                          ) : row.active_status === 'N' ? (
                            <Badge variant="secondary">N</Badge>
                          ) : (
                            <span className="text-xs text-muted-foreground">-</span>
                          )}
                        </TableCell>
                      </TableRow>
                    ))
                  )}
                </TableBody>
              </Table>
            </div>

            {records.last_page > 1 && (
              <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                <div className="text-xs text-muted-foreground">
                  หน้า {records.current_page} จาก {records.last_page}
                </div>
                <div className="flex flex-wrap gap-1">
                  {records.links.map((link, idx) => (
                    <Button
                      key={idx}
                      variant={link.active ? 'default' : 'outline'}
                      size="sm"
                      disabled={!link.url}
                      onClick={() => link.url && router.get(link.url, {}, { preserveState: true })}
                    >
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    </Button>
                  ))}
                </div>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </AppLayout>
  );
}
