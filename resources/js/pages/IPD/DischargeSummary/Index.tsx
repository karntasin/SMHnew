import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import DoctorIpdSubNav from '../components/DoctorIpdSubNav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  FileCheck2,
  Plus,
  Search,
  Printer,
  Edit,
  Trash2,
  Stethoscope,
  ArrowLeft,
} from 'lucide-react';

interface DischargeSummaryItem {
  id: number;
  an: string | null;
  hn: string;
  patient_name: string;
  age: string | null;
  gender: string | null;
  affiliation: string | null;
  ward: string | null;
  admit_date: string | null;
  dc_date: string | null;
  doctor_name: string | null;
  status: string;
  created_at: string;
  creator?: { id: number; name: string };
}

interface HosxpDischargeCandidate {
  an: string;
  hn: string;
  patient_name: string;
  gender?: string;
  age?: string;
  ward?: string;
  admit_date?: string;
  dc_date?: string;
  summary_id?: number | null;
}

interface IndexProps {
  summaries: {
    data: DischargeSummaryItem[];
    current_page: number;
    last_page: number;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
  };
  hosxpDischarges?: HosxpDischargeCandidate[];
  filters: {
    search?: string;
  };
}

export default function Index({ summaries, hosxpDischarges = [], filters }: IndexProps) {
  const [searchTerm, setSearchTerm] = useState(filters.search || '');

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/ipd/discharge-summaries', { search: searchTerm }, { preserveState: true });
  };

  const handleDelete = (id: number, name: string) => {
    if (confirm(`คุณต้องการลบแบบบันทึก Discharge Summary ของ "${name}" ใช่หรือไม่?`)) {
      router.delete(`/ipd/discharge-summaries/${id}`);
    }
  };

  return (
    <AppLayout
      title="ประวัติแบบบันทึกจำหน่ายผู้ป่วย (Discharge Summary History)"
      breadcrumbs={[
        { title: 'Doctor IPD', href: '/ipd' },
        { title: 'ประวัติ Discharge Summary', href: '/ipd/discharge-summaries' },
      ]}
    >
      <Head title="ประวัติ Discharge Summary (ผู้ป่วยใน)" />

      <div className="p-4 sm:p-6 space-y-5 max-w-7xl mx-auto">
        <DoctorIpdSubNav activeSection="discharge_summary" />
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
              <FileCheck2 className="w-6 h-6 text-emerald-600" />
              <span>ประวัติแบบบันทึกสรุปการจำหน่าย (Discharge Summaries)</span>
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              รายการแบบบันทึกสรุปการจำหน่ายผู้ป่วยใน สามารถแก้ไข สั่งพิมพ์ซ้ำ หรือส่งออกเป็น PDF ได้
            </p>
          </div>

          <div className="flex items-center space-x-2">
            <Button asChild variant="outline" className="border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold rounded-lg shadow-xs">
              <Link href="/ipd">
                <ArrowLeft className="w-4 h-4 mr-1.5" />
                ย้อนกลับหน้า Doctor
              </Link>
            </Button>
            <Button asChild className="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow">
              <Link href="/ipd/discharge-summaries/create">
                <Plus className="w-4 h-4 mr-1.5" />
                สร้าง Discharge Summary ใหม่
              </Link>
            </Button>
          </div>
        </div>

        {/* Search */}
        <div className="bg-white p-3.5 rounded-xl border border-slate-200 shadow-sm flex items-center justify-between gap-3">
          <form onSubmit={handleSearch} className="flex gap-2 w-full max-w-md">
            <div className="relative flex-1">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
              <Input
                type="text"
                placeholder="ค้นหาด้วย HN, AN, ชื่อผู้ป่วย, สังกัด หรือชื่อแพทย์..."
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                className="pl-9 h-9 text-xs"
              />
            </div>
            <Button type="submit" variant="secondary" className="h-9 text-xs">
              ค้นหา
            </Button>
          </form>

          <span className="text-xs text-slate-500 shrink-0">
            ทั้งหมด <strong>{summaries.total}</strong> รายการ
          </span>
        </div>

        {/* Table */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-xs text-left">
              <thead className="bg-slate-50 text-slate-700 uppercase font-semibold border-b border-slate-200">
                <tr>
                  <th className="px-4 py-3">ข้อมูลผู้ป่วย / สังกัด</th>
                  <th className="px-4 py-3">HN / AN</th>
                  <th className="px-4 py-3">Admit → D/C</th>
                  <th className="px-4 py-3">หอผู้ป่วย</th>
                  <th className="px-4 py-3">แพทย์ผู้รักษา</th>
                  <th className="px-4 py-3">ผู้บันทึก</th>
                  <th className="px-4 py-3 text-right">การจัดการ</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {summaries.data.length > 0 ? (
                  summaries.data.map((item) => (
                    <tr key={item.id} className="hover:bg-slate-50/70 transition">
                      <td className="px-4 py-3">
                        <div className="font-bold text-slate-900 text-sm">{item.patient_name}</div>
                        <div className="text-slate-500 text-[11px]">
                          {item.gender || '-'} / {item.age ? `${item.age} ปี` : '-'}
                          {item.affiliation ? ` • สังกัด: ${item.affiliation}` : ''}
                        </div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-semibold text-slate-800">HN: {item.hn}</div>
                        <div className="text-slate-500 text-[11px]">AN: {item.an || '-'}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="text-slate-600">Admit: {item.admit_date || '-'}</div>
                        <div className="font-semibold text-emerald-700">D/C: {item.dc_date || '-'}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-medium text-slate-800">{item.ward || '-'}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-medium text-slate-800 flex items-center">
                          <Stethoscope className="w-3.5 h-3.5 mr-1 text-slate-400" />
                          <span>{item.doctor_name || '-'}</span>
                        </div>
                      </td>
                      <td className="px-4 py-3 text-slate-500">
                        <div>{item.creator?.name || 'ระบบ'}</div>
                        <div className="text-[10px] text-slate-400">
                          {new Date(item.created_at).toLocaleDateString('th-TH')}
                        </div>
                      </td>
                      <td className="px-4 py-3 text-right whitespace-nowrap">
                        <div className="flex items-center justify-end space-x-1">
                          <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="h-8 w-8 p-0 text-slate-600 hover:text-emerald-600 hover:bg-emerald-50"
                            title="สั่งพิมพ์ / PDF"
                          >
                            <Link href={`/ipd/discharge-summaries/${item.id}/print`}>
                              <Printer className="w-4 h-4" />
                            </Link>
                          </Button>
                          <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="h-8 w-8 p-0 text-slate-600 hover:text-amber-600 hover:bg-amber-50"
                            title="แก้ไข"
                          >
                            <Link href={`/ipd/discharge-summaries/${item.id}/edit`}>
                              <Edit className="w-4 h-4" />
                            </Link>
                          </Button>
                          <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => handleDelete(item.id, item.patient_name)}
                            className="h-8 w-8 p-0 text-slate-600 hover:text-rose-600 hover:bg-rose-50"
                            title="ลบ"
                          >
                            <Trash2 className="w-4 h-4" />
                          </Button>
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan={7} className="px-4 py-12 text-center text-slate-400 text-xs">
                      ยังไม่มีรายการแบบบันทึก Discharge Summary ในระบบ
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>

          {summaries.last_page > 1 && (
            <div className="p-3 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500">
              <div>
                หน้า {summaries.current_page} จาก {summaries.last_page}
              </div>
              <div className="flex space-x-1">
                {summaries.links.map((link, idx) => (
                  <Button
                    key={idx}
                    asChild={!!link.url}
                    variant={link.active ? 'default' : 'outline'}
                    size="sm"
                    disabled={!link.url}
                    className="h-7 px-2 text-xs"
                  >
                    {link.url ? (
                      <Link href={link.url} dangerouslySetInnerHTML={{ __html: link.label }} />
                    ) : (
                      <span dangerouslySetInnerHTML={{ __html: link.label }} />
                    )}
                  </Button>
                ))}
              </div>
            </div>
          )}
        </div>

        {/* HOSxP Discharged Patients Ready to Create / Open Discharge Summary */}
        <div className="bg-white rounded-xl border border-slate-200 shadow-sm p-4 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
            <div>
              <h2 className="text-sm font-bold text-slate-900">
                รายชื่อผู้ป่วยจำหน่ายจาก HOSxP (พร้อมสร้าง / เปิด Discharge Summary)
              </h2>
              <p className="text-[11px] text-slate-500">
                ดึงรายชื่อผู้ป่วยที่จำหน่ายล่าสุดจากระบบ HOSxP เพื่อกดสร้างแบบบันทึก Discharge Summary ได้ทันที
              </p>
            </div>
            <span className="rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">
              {hosxpDischarges.length} รายการล่าสุด
            </span>
          </div>

          {hosxpDischarges.length === 0 ? (
            <p className="py-6 text-center text-xs text-slate-400">
              ไม่พบรายการผู้ป่วยจำหน่ายจาก HOSxP ตามคำค้นหา
            </p>
          ) : (
            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
              {hosxpDischarges.map((pt) => (
                <div
                  key={pt.an}
                  className="flex flex-col justify-between rounded-lg border border-slate-200 bg-slate-50/70 p-3"
                >
                  <div>
                    <div className="flex items-start justify-between gap-2">
                      <span className="truncate text-xs font-bold text-slate-900">
                        {pt.patient_name}
                      </span>
                      {pt.summary_id ? (
                        <span className="shrink-0 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                          บันทึกแล้ว
                        </span>
                      ) : (
                        <span className="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-800">
                          รอสร้างฟอร์ม
                        </span>
                      )}
                    </div>
                    <div className="mt-1 flex items-center gap-2 font-mono text-[11px] text-slate-600">
                      <span className="font-semibold text-indigo-700">AN: {pt.an}</span>
                      <span>• HN: {pt.hn}</span>
                    </div>
                    <div className="mt-1 text-[11px] text-slate-500">
                      {pt.ward || '-'} • D/C: {pt.dc_date || '-'}
                    </div>
                  </div>

                  <div className="mt-2.5 flex items-center gap-1.5 border-t border-slate-200 pt-2">
                    {pt.summary_id ? (
                      <Button asChild size="sm" variant="outline" className="h-7 flex-1 text-[11px]">
                        <Link href={`/ipd/discharge-summaries/${pt.summary_id}/edit`}>
                          แก้ไข Discharge Summary
                        </Link>
                      </Button>
                    ) : (
                      <Button asChild size="sm" className="h-7 flex-1 bg-emerald-600 hover:bg-emerald-700 text-white text-[11px]">
                        <Link href={`/ipd/discharge-summaries/create?an=${encodeURIComponent(pt.an)}&hn=${encodeURIComponent(pt.hn)}`}>
                          <Plus className="w-3 h-3 mr-1" /> สร้าง Discharge Summary
                        </Link>
                      </Button>
                    )}
                    <Button asChild size="sm" variant="outline" className="h-7 px-2.5 text-[11px] border-indigo-200 text-indigo-700">
                      <Link href={`/ipd/charts/${encodeURIComponent(pt.an)}`}>
                        เปิดแฟ้ม
                      </Link>
                    </Button>
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      </div>
    </AppLayout>
  );
}
