import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import DoctorIpdSubNav from '../components/DoctorIpdSubNav';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  FileText,
  Plus,
  Search,
  Printer,
  Edit,
  Trash2,
  Bed,
  Stethoscope,
  Clock,
  ArrowRight,
  ArrowLeft,
  AlertCircle,
  CheckCircle2,
  Archive,
  Layers,
} from 'lucide-react';

interface NoteItem {
  id: number;
  an: string | null;
  resolved_an?: string | null;
  hn: string;
  patient_name: string;
  age: string | null;
  gender: string | null;
  ward: string | null;
  pttype: string | null;
  admit_date: string | null;
  doctor_name: string | null;
  is_discharged?: boolean;
  hosxp_dchdate?: string | null;
  status: string;
  created_at: string;
  creator?: { id: number; name: string };
}

interface PendingPatient {
  an: string;
  hn: string;
  vn?: string;
  patient_name: string;
  gender?: string;
  age?: string;
  ward?: string;
  pttype?: string;
  admit_date?: string;
  admit_time?: string;
  status?: string;
}

interface PaginatedNotes {
  data: NoteItem[];
  current_page: number;
  last_page: number;
  total: number;
  links: { url: string | null; label: string; active: boolean }[];
}

type TabKey = 'overview' | 'pending' | 'active' | 'discharged' | 'all';

interface IndexProps {
  pendingPatients: PendingPatient[];
  activeNotes: NoteItem[];
  dischargedNotes: PaginatedNotes;
  notes: PaginatedNotes;
  counts: {
    pending: number;
    active: number;
    discharged: number;
    all: number;
  };
  filters: {
    search?: string;
    tab?: TabKey;
  };
}

function appendTabParam(url: string, tab: TabKey): string {
  try {
    const parsed = new URL(url, window.location.origin);
    parsed.searchParams.set('tab', tab);
    return parsed.pathname + parsed.search;
  } catch {
    return url;
  }
}

interface NotesTableProps {
  items: NoteItem[];
  emptyMessage: string;
  showDischargeDate?: boolean;
  onDelete: (id: number, name: string) => void;
  pagination?: PaginatedNotes;
  activeTab: TabKey;
}

function NotesTable({
  items,
  emptyMessage,
  showDischargeDate = false,
  onDelete,
  pagination,
  activeTab,
}: NotesTableProps) {
  return (
    <>
      <div className="overflow-x-auto">
        <table className="w-full text-xs text-left">
          <thead className="bg-slate-50 text-slate-700 uppercase font-semibold border-b border-slate-200">
            <tr>
              <th className="px-4 py-3">ข้อมูลผู้ป่วย</th>
              <th className="px-4 py-3">HN / AN</th>
              <th className="px-4 py-3">{showDischargeDate ? 'Admit / จำหน่าย' : 'วันที่ Admit'}</th>
              <th className="px-4 py-3">หอผู้ป่วย / สิทธิ</th>
              <th className="px-4 py-3">แพทย์ผู้ตรวจ</th>
              <th className="px-4 py-3">ผู้บันทึก</th>
              <th className="px-4 py-3 text-right">การจัดการ</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-slate-100">
            {items.length > 0 ? (
              items.map((note) => {
                const effectiveAn = note.an || note.resolved_an;
                const chartId = effectiveAn || note.hn;
                return (
                  <tr key={note.id} className="hover:bg-slate-50/70 transition">
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap items-center gap-1.5">
                        <span className="font-bold text-slate-900 text-sm">{note.patient_name}</span>
                        {note.is_discharged ? (
                          <span className="rounded-full border border-slate-300 bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                            จำหน่ายแล้ว
                          </span>
                        ) : (
                          <span className="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[10px] font-semibold text-emerald-700">
                            กำลัง Admit
                          </span>
                        )}
                      </div>
                      <div className="text-slate-500 text-[11px]">
                        {note.gender || '-'} / {note.age ? `${note.age} ปี` : '-'}
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-slate-800">HN: {note.hn}</div>
                      <div className="font-mono text-[11px] font-semibold text-indigo-700">
                        AN: {effectiveAn || '-'}
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-800">{note.admit_date || '-'}</div>
                      {note.is_discharged && note.hosxp_dchdate && (
                        <div className="text-[11px] text-slate-500">D/C: {note.hosxp_dchdate}</div>
                      )}
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-800">{note.ward || '-'}</div>
                      <div className="text-slate-500 text-[11px] truncate max-w-[160px]">
                        {note.pttype || '-'}
                      </div>
                    </td>
                    <td className="px-4 py-3">
                      <div className="font-medium text-slate-800 flex items-center">
                        <Stethoscope className="w-3.5 h-3.5 mr-1 text-slate-400 shrink-0" />
                        <span>{note.doctor_name || '-'}</span>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-slate-500">
                      <div>{note.creator?.name || 'ระบบ'}</div>
                      <div className="text-[10px] text-slate-400">
                        {new Date(note.created_at).toLocaleDateString('th-TH')}
                      </div>
                    </td>
                    <td className="px-4 py-3 text-right whitespace-nowrap">
                      <div className="flex items-center justify-end space-x-1">
                        <Button
                          asChild
                          variant="outline"
                          size="sm"
                          className="h-7 px-2 text-[11px] border-indigo-200 text-indigo-700 hover:bg-indigo-50"
                          title="เปิดแฟ้มประวัติ IPD Chart"
                        >
                          <Link href={`/ipd/charts/${encodeURIComponent(chartId)}`}>
                            เปิดแฟ้ม <ArrowRight className="w-3 h-3 ml-1" />
                          </Link>
                        </Button>
                        <Button
                          asChild
                          variant="ghost"
                          size="sm"
                          className="h-8 w-8 p-0 text-slate-600 hover:text-blue-600 hover:bg-blue-50"
                          title="สั่งพิมพ์ / PDF"
                        >
                          <Link href={`/ipd/admission-notes/${note.id}/print`}>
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
                          <Link href={`/ipd/admission-notes/${note.id}/edit`}>
                            <Edit className="w-4 h-4" />
                          </Link>
                        </Button>
                        <Button
                          type="button"
                          variant="ghost"
                          size="sm"
                          onClick={() => onDelete(note.id, note.patient_name)}
                          className="h-8 w-8 p-0 text-slate-600 hover:text-rose-600 hover:bg-rose-50"
                          title="ลบ"
                        >
                          <Trash2 className="w-4 h-4" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                );
              })
            ) : (
              <tr>
                <td colSpan={7} className="px-4 py-10 text-center text-slate-400 text-xs">
                  {emptyMessage}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      {pagination && pagination.last_page > 1 && (
        <div className="p-3 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500">
          <div>
            หน้า {pagination.current_page} จาก {pagination.last_page} ({pagination.total} รายการ)
          </div>
          <div className="flex flex-wrap gap-1">
            {pagination.links.map((link, idx) => (
              <Button
                key={idx}
                asChild={!!link.url}
                variant={link.active ? 'default' : 'outline'}
                size="sm"
                disabled={!link.url}
                className="h-7 px-2 text-xs"
              >
                {link.url ? (
                  <Link
                    href={appendTabParam(link.url, activeTab)}
                    preserveScroll
                    dangerouslySetInnerHTML={{ __html: link.label }}
                  />
                ) : (
                  <span dangerouslySetInnerHTML={{ __html: link.label }} />
                )}
              </Button>
            ))}
          </div>
        </div>
      )}
    </>
  );
}

export default function Index({
  pendingPatients = [],
  activeNotes = [],
  dischargedNotes,
  notes,
  counts,
  filters,
}: IndexProps) {
  const [searchTerm, setSearchTerm] = useState(filters.search || '');
  const [activeTab, setActiveTab] = useState<TabKey>(filters.tab || 'overview');

  const handleTabChange = (nextTab: TabKey) => {
    setActiveTab(nextTab);
    try {
      const url = new URL(window.location.href);
      url.searchParams.set('tab', nextTab);
      window.history.replaceState({}, '', url.toString());
    } catch {
      // ignore
    }
  };

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    router.get(
      '/ipd/admission-notes',
      { search: searchTerm, tab: activeTab },
      { preserveState: true }
    );
  };

  const handleClearSearch = () => {
    setSearchTerm('');
    router.get('/ipd/admission-notes', { tab: activeTab }, { preserveState: true });
  };

  const handleDelete = (id: number, name: string) => {
    if (confirm(`คุณต้องการลบแบบบันทึกของ "${name}" ใช่หรือไม่?`)) {
      router.delete(`/ipd/admission-notes/${id}`);
    }
  };

  const tabItems: {
    key: TabKey;
    label: string;
    count: number;
    icon: React.ReactNode;
    activeClass: string;
    badgeClass: string;
  }[] = [
    {
      key: 'overview',
      label: 'ภาพรวมแยกกลุ่ม',
      count: counts.pending + counts.all,
      icon: <Layers className="w-3.5 h-3.5" />,
      activeClass: 'bg-slate-900 text-white border-slate-900',
      badgeClass: 'bg-white/20 text-white',
    },
    {
      key: 'pending',
      label: 'กำลัง Admit • ยังไม่มี Note',
      count: counts.pending,
      icon: <AlertCircle className="w-3.5 h-3.5" />,
      activeClass: 'bg-amber-600 text-white border-amber-600',
      badgeClass: 'bg-amber-100 text-amber-800',
    },
    {
      key: 'active',
      label: 'กำลัง Admit • มี Note แล้ว',
      count: counts.active,
      icon: <CheckCircle2 className="w-3.5 h-3.5" />,
      activeClass: 'bg-emerald-600 text-white border-emerald-600',
      badgeClass: 'bg-emerald-100 text-emerald-800',
    },
    {
      key: 'discharged',
      label: 'จำหน่ายแล้ว',
      count: counts.discharged,
      icon: <Archive className="w-3.5 h-3.5" />,
      activeClass: 'bg-slate-700 text-white border-slate-700',
      badgeClass: 'bg-slate-200 text-slate-700',
    },
    {
      key: 'all',
      label: 'ทั้งหมด (รวม)',
      count: counts.all,
      icon: <FileText className="w-3.5 h-3.5" />,
      activeClass: 'bg-blue-600 text-white border-blue-600',
      badgeClass: 'bg-blue-100 text-blue-800',
    },
  ];

  const showPending = activeTab === 'overview' || activeTab === 'pending';
  const showActive = activeTab === 'overview' || activeTab === 'active';
  const showDischarged = activeTab === 'overview' || activeTab === 'discharged';
  const showAll = activeTab === 'all';

  return (
    <AppLayout
      title="ประวัติแบบบันทึกรับผู้ป่วย (Admission Note History)"
      breadcrumbs={[
        { title: 'Doctor IPD', href: '/ipd' },
        { title: 'ประวัติแบบบันทึก', href: '/ipd/admission-notes' },
      ]}
    >
      <Head title="ประวัติแบบบันทึกการรับผู้ป่วยใน (Admission Notes)" />

      <div className="p-4 sm:p-6 space-y-5 max-w-7xl mx-auto">
        <DoctorIpdSubNav activeSection="admission_note" />

        {/* Header Title & Actions */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight flex items-center gap-2">
              <FileText className="w-6 h-6 text-blue-600" />
              <span>แบบบันทึกการรับผู้ป่วยใน (Admission Notes)</span>
            </h1>
            <p className="text-xs sm:text-sm text-slate-500 mt-1">
              แยกรายชื่อผู้ป่วยที่กำลัง Admit ยังไม่มี Admission Note, กำลัง Admit ที่มีบันทึกแล้ว และผู้ป่วยที่จำหน่ายแล้วอย่างชัดเจน
            </p>
          </div>

          <div className="flex items-center space-x-2">
            <Button
              asChild
              variant="outline"
              className="border-slate-300 text-slate-700 hover:bg-slate-100 text-xs font-semibold rounded-lg shadow-xs"
            >
              <Link href="/ipd">
                <ArrowLeft className="w-4 h-4 mr-1.5" />
                ย้อนกลับหน้า Doctor
              </Link>
            </Button>
            <Button
              asChild
              className="bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg shadow"
            >
              <Link href="/ipd/admission-notes/create">
                <Plus className="w-4 h-4 mr-1.5" />
                สร้างแบบบันทึกใหม่
              </Link>
            </Button>
          </div>
        </div>

        {/* Filter bar & Tabs */}
        <div className="bg-white p-3.5 rounded-xl border border-slate-200 shadow-sm space-y-3">
          <div className="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
            <form onSubmit={handleSearch} className="flex gap-2 w-full max-w-md">
              <div className="relative flex-1">
                <Search className="w-4 h-4 text-slate-400 absolute left-3 top-2.5" />
                <Input
                  type="text"
                  placeholder="ค้นหาด้วย HN, AN, ชื่อผู้ป่วย หรือชื่อแพทย์..."
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="pl-9 h-9 text-xs"
                />
              </div>
              <Button type="submit" variant="secondary" className="h-9 text-xs">
                ค้นหา
              </Button>
              {filters.search && (
                <Button
                  type="button"
                  variant="ghost"
                  onClick={handleClearSearch}
                  className="h-9 text-xs text-slate-500"
                >
                  ล้าง
                </Button>
              )}
            </form>

            <div className="flex flex-wrap items-center gap-3 text-xs text-slate-600">
              <span>
                รอสร้าง Note: <strong className="text-amber-700">{counts.pending}</strong>
              </span>
              <span className="text-slate-300">|</span>
              <span>
                กำลัง Admit (มี Note): <strong className="text-emerald-700">{counts.active}</strong>
              </span>
              <span className="text-slate-300">|</span>
              <span>
                จำหน่ายแล้ว: <strong className="text-slate-800">{counts.discharged}</strong>
              </span>
            </div>
          </div>

          {/* Group Filter Tabs */}
          <div className="flex flex-wrap gap-1.5 pt-1 border-t border-slate-100">
            {tabItems.map((tab) => {
              const isSelected = activeTab === tab.key;
              return (
                <button
                  key={tab.key}
                  type="button"
                  onClick={() => handleTabChange(tab.key)}
                  className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition cursor-pointer ${
                    isSelected
                      ? tab.activeClass
                      : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                  }`}
                >
                  {tab.icon}
                  <span>{tab.label}</span>
                  {tab.key !== 'overview' && (
                    <span
                      className={`px-1.5 py-0.5 rounded-full text-[10px] font-bold ${
                        isSelected ? 'bg-white/25 text-white' : tab.badgeClass
                      }`}
                    >
                      {tab.count}
                    </span>
                  )}
                </button>
              );
            })}
          </div>
        </div>

        {/* Section 1: Currently Admitted Patients WITHOUT Admission Note */}
        {showPending && (
          <div className="bg-white rounded-xl border border-amber-200 shadow-sm overflow-hidden">
            <div className="px-4 py-3 bg-amber-50/80 border-b border-amber-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div className="flex items-center gap-2">
                <AlertCircle className="w-4 h-4 text-amber-600 shrink-0" />
                <div>
                  <h2 className="text-sm font-bold text-amber-950">
                    ผู้ป่วยที่กำลัง Admit แต่ยังไม่มี Admission Note ({pendingPatients.length} ราย)
                  </h2>
                  <p className="text-[11px] text-amber-800">
                    รายชื่อผู้ป่วยในจาก HOSxP ที่ยังไม่พบการบันทึก Admission Note ในระบบ สามารถกดสร้างและดึงข้อมูลอัตโนมัติได้ทันที
                  </p>
                </div>
              </div>
              <span className="inline-flex items-center rounded-full bg-amber-100 border border-amber-300 px-2.5 py-0.5 text-[11px] font-bold text-amber-900 self-start sm:self-auto">
                รอสร้าง Note: {pendingPatients.length}
              </span>
            </div>

            <div className="overflow-x-auto">
              <table className="w-full text-xs text-left">
                <thead className="bg-amber-50/40 text-slate-700 uppercase font-semibold border-b border-amber-100">
                  <tr>
                    <th className="px-4 py-2.5">ข้อมูลผู้ป่วย</th>
                    <th className="px-4 py-2.5">HN / AN</th>
                    <th className="px-4 py-2.5">วัน-เวลา Admit</th>
                    <th className="px-4 py-2.5">หอผู้ป่วย / สิทธิ</th>
                    <th className="px-4 py-2.5 text-right">ดำเนินการ</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-amber-100/70">
                  {pendingPatients.length > 0 ? (
                    pendingPatients.map((p) => (
                      <tr key={p.an || p.hn} className="hover:bg-amber-50/40 transition">
                        <td className="px-4 py-3">
                          <div className="flex flex-wrap items-center gap-1.5">
                            <span className="font-bold text-slate-900 text-sm">{p.patient_name}</span>
                            <span className="rounded-full border border-amber-300 bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-900">
                              ยังไม่บันทึก Note
                            </span>
                          </div>
                          <div className="text-slate-500 text-[11px]">
                            {p.gender || '-'} / {p.age ? `${p.age} ปี` : '-'}
                          </div>
                        </td>
                        <td className="px-4 py-3">
                          <div className="font-semibold text-slate-800">HN: {p.hn}</div>
                          <div className="font-mono text-[11px] font-semibold text-indigo-700">
                            AN: {p.an || '-'}
                          </div>
                        </td>
                        <td className="px-4 py-3">
                          <div className="font-medium text-slate-800 flex items-center gap-1">
                            <Clock className="w-3.5 h-3.5 text-amber-600" />
                            <span>{p.admit_date || '-'}</span>
                          </div>
                          {p.admit_time && (
                            <div className="text-[11px] text-slate-500">เวลา {p.admit_time} น.</div>
                          )}
                        </td>
                        <td className="px-4 py-3">
                          <div className="font-medium text-slate-800 flex items-center gap-1">
                            <Bed className="w-3.5 h-3.5 text-slate-400" />
                            <span>{p.ward || '-'}</span>
                          </div>
                          <div className="text-slate-500 text-[11px] truncate max-w-[180px]">
                            {p.pttype || '-'}
                          </div>
                        </td>
                        <td className="px-4 py-3 text-right whitespace-nowrap">
                          <div className="flex items-center justify-end gap-1.5">
                            <Button
                              asChild
                              size="sm"
                              className="h-7 px-2.5 text-[11px] bg-amber-600 hover:bg-amber-700 text-white font-semibold"
                            >
                              <Link
                                href={`/ipd/admission-notes/create?an=${encodeURIComponent(p.an || '')}&hn=${encodeURIComponent(p.hn)}`}
                              >
                                <Plus className="w-3.5 h-3.5 mr-1" />
                                สร้าง Admission Note
                              </Link>
                            </Button>
                            <Button
                              asChild
                              variant="outline"
                              size="sm"
                              className="h-7 px-2 text-[11px] border-indigo-200 text-indigo-700 hover:bg-indigo-50"
                            >
                              <Link href={`/ipd/charts/${encodeURIComponent(p.an || p.hn)}`}>
                                เปิดแฟ้ม <ArrowRight className="w-3 h-3 ml-1" />
                              </Link>
                            </Button>
                          </div>
                        </td>
                      </tr>
                    ))
                  ) : (
                    <tr>
                      <td colSpan={5} className="px-4 py-8 text-center text-slate-500 text-xs">
                        ผู้ป่วยที่กำลัง Admit ทั้งหมดมี Admission Note ครบแล้ว (หรือไม่พบรายการที่ตรงกับคำค้นหา)
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>
          </div>
        )}

        {/* Section 2: Currently Admitted Patients WITH Admission Note */}
        {showActive && (
          <div className="bg-white rounded-xl border border-emerald-200 shadow-sm overflow-hidden">
            <div className="px-4 py-3 bg-emerald-50/70 border-b border-emerald-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div className="flex items-center gap-2">
                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                <div>
                  <h2 className="text-sm font-bold text-emerald-950">
                    ผู้ป่วยกำลัง Admit • บันทึก Admission Note แล้ว ({activeNotes.length} รายการ)
                  </h2>
                  <p className="text-[11px] text-emerald-800">
                    ผู้ป่วยที่ยังนอนพักรักษาตัวอยู่ในโรงพยาบาลและมีแบบบันทึกเรียบร้อยแล้ว
                  </p>
                </div>
              </div>
              <span className="inline-flex items-center rounded-full bg-emerald-100 border border-emerald-300 px-2.5 py-0.5 text-[11px] font-bold text-emerald-800 self-start sm:self-auto">
                กำลัง Admit: {activeNotes.length}
              </span>
            </div>

            <NotesTable
              items={activeNotes}
              emptyMessage="ยังไม่มีรายการ Admission Note สำหรับผู้ป่วยที่กำลัง Admit"
              onDelete={handleDelete}
              activeTab={activeTab}
            />
          </div>
        )}

        {/* Section 3: Discharged Patients (Historical Admission Notes) */}
        {showDischarged && (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
              <div className="flex items-center gap-2">
                <Archive className="w-4 h-4 text-slate-600 shrink-0" />
                <div>
                  <h2 className="text-sm font-bold text-slate-900">
                    ผู้ป่วยที่จำหน่ายแล้ว / ประวัติย้อนหลัง ({dischargedNotes.total} รายการ)
                  </h2>
                  <p className="text-[11px] text-slate-500">
                    บันทึกของผู้ป่วยที่จำหน่ายออกจากหอผู้ป่วยแล้ว ยังคงเปิดแฟ้ม พิมพ์ซ้ำ หรือแก้ไขย้อนหลังได้
                  </p>
                </div>
              </div>
              <span className="inline-flex items-center rounded-full bg-slate-200 px-2.5 py-0.5 text-[11px] font-bold text-slate-700 self-start sm:self-auto">
                จำหน่ายแล้ว: {dischargedNotes.total}
              </span>
            </div>

            <NotesTable
              items={dischargedNotes.data}
              emptyMessage="ยังไม่มีประวัติแบบบันทึกของผู้ป่วยที่จำหน่ายแล้ว"
              showDischargeDate
              onDelete={handleDelete}
              pagination={dischargedNotes}
              activeTab={activeTab}
            />
          </div>
        )}

        {/* Section 4: Combined View (All Notes) */}
        {showAll && (
          <div className="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div className="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
              <div className="flex items-center gap-2">
                <FileText className="w-4 h-4 text-blue-600" />
                <h2 className="text-sm font-bold text-slate-900">
                  แบบบันทึก Admission Notes ทั้งหมด ({notes.total} รายการ)
                </h2>
              </div>
            </div>

            <NotesTable
              items={notes.data}
              emptyMessage="ยังไม่มีรายการแบบบันทึกการรับผู้ป่วยในระบบ"
              showDischargeDate
              onDelete={handleDelete}
              pagination={notes}
              activeTab={activeTab}
            />
          </div>
        )}
      </div>
    </AppLayout>
  );
}
