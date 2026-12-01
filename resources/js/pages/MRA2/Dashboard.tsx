import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import {
    BarChart3,
    CheckCircle2,
    Clock,
    AlertCircle,
    TrendingUp,
    FileText,
    Layers,
    Plus,
    QrCode,
    Sparkles,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { maskPatientName } from '@/lib/pii';
import { QualityPage, StatCard, Panel, StatusPill } from '@/components/quality/quality-ui';
import Mra2SubNav, { mra2Breadcrumbs } from './Mra2SubNav';
import ChartStickerModal from './ChartStickerModal';
import { Button } from '@/components/ui/button';

interface TopFailure {
    item_code: string;
    item_description: string;
    fail_count: number;
}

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
    accuracy_percentage: number;
    auditor?: { name: string } | null;
}

interface Props {
    stats: {
        total: number;
        completed: number;
        avg_score: number;
        grades: {
            excellent: number;
            good: number;
            fair: number;
            need_improvement: number;
        };
        type_stats: {
            opd_total: number;
            opd_avg: number;
            ipd_total: number;
            ipd_avg: number;
        };
    };
    topFailures: TopFailure[];
    recentAudits: Audit[];
}

export default function Mra2Dashboard({ stats, topFailures, recentAudits }: Props) {
    const [selectedAudit, setSelectedAudit] = useState<Audit | null>(null);

    const totalGraded =
        stats.grades.excellent + stats.grades.good + stats.grades.fair + stats.grades.need_improvement;

    return (
        <QualityPage
            tone="emerald"
            icon={BarChart3}
            badge="ศูนย์คุณภาพ · MRA 2"
            title="แดชบอร์ดคุณภาพเวชระเบียน 2 (MRA 2 Dashboard)"
            subtitle="สรุปผลการประเมินความสมบูรณ์เวชระเบียนตามเกณฑ์มาตรฐาน 2563 และการกระจายเกรดคุณภาพ"
            breadcrumbs={mra2Breadcrumbs({ title: 'แดชบอร์ด', href: route('mra2.dashboard') })}
            subNav={<Mra2SubNav active="mra2.dashboard" />}
        >
            {/* Top Key Metrics */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <StatCard
                    title="ตรวจประเมินแล้ว"
                    value={stats.completed}
                    subtitle={`จากทั้งหมด ${stats.total} แฟ้ม`}
                    icon={CheckCircle2}
                    tone="emerald"
                />
                <StatCard
                    title="คะแนนเฉลี่ยรวม"
                    value={`${stats.avg_score}%`}
                    subtitle="ความสมบูรณ์เวชระเบียน"
                    icon={Sparkles}
                    tone={stats.avg_score >= 80 ? 'emerald' : 'amber'}
                />
                <StatCard
                    title="ผู้ป่วยนอก (OPD)"
                    value={stats.type_stats.opd_total}
                    subtitle={`คะแนนเฉลี่ย ${stats.type_stats.opd_avg}%`}
                    icon={Layers}
                    tone="blue"
                />
                <StatCard
                    title="ผู้ป่วยใน (IPD)"
                    value={stats.type_stats.ipd_total}
                    subtitle={`คะแนนเฉลี่ย ${stats.type_stats.ipd_avg}%`}
                    icon={Layers}
                    tone="violet"
                />
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                {/* Grade Distribution */}
                <Panel title="การกระจายระดับคุณภาพ (Quality Grade Distribution)">
                    <div className="p-5 space-y-4">
                        <div>
                            <div className="flex justify-between text-xs mb-1">
                                <span className="font-bold text-emerald-800">
                                    เกรด A • ดีเยี่ยม (≥ 90%)
                                </span>
                                <span className="font-semibold text-slate-700">
                                    {stats.grades.excellent} แฟ้ม (
                                    {totalGraded > 0
                                        ? Math.round((stats.grades.excellent / totalGraded) * 100)
                                        : 0}
                                    %)
                                </span>
                            </div>
                            <div className="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden">
                                <div
                                    className="bg-emerald-500 h-full rounded-full"
                                    style={{
                                        width: `${
                                            totalGraded > 0
                                                ? (stats.grades.excellent / totalGraded) * 100
                                                : 0
                                        }%`,
                                    }}
                                />
                            </div>
                        </div>

                        <div>
                            <div className="flex justify-between text-xs mb-1">
                                <span className="font-bold text-blue-800">เกรด B • ดี (80 - 89.9%)</span>
                                <span className="font-semibold text-slate-700">
                                    {stats.grades.good} แฟ้ม (
                                    {totalGraded > 0
                                        ? Math.round((stats.grades.good / totalGraded) * 100)
                                        : 0}
                                    %)
                                </span>
                            </div>
                            <div className="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden">
                                <div
                                    className="bg-blue-500 h-full rounded-full"
                                    style={{
                                        width: `${
                                            totalGraded > 0
                                                ? (stats.grades.good / totalGraded) * 100
                                                : 0
                                        }%`,
                                    }}
                                />
                            </div>
                        </div>

                        <div>
                            <div className="flex justify-between text-xs mb-1">
                                <span className="font-bold text-amber-800">
                                    เกรด C • ผ่านเกณฑ์ (70 - 79.9%)
                                </span>
                                <span className="font-semibold text-slate-700">
                                    {stats.grades.fair} แฟ้ม (
                                    {totalGraded > 0
                                        ? Math.round((stats.grades.fair / totalGraded) * 100)
                                        : 0}
                                    %)
                                </span>
                            </div>
                            <div className="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden">
                                <div
                                    className="bg-amber-500 h-full rounded-full"
                                    style={{
                                        width: `${
                                            totalGraded > 0
                                                ? (stats.grades.fair / totalGraded) * 100
                                                : 0
                                        }%`,
                                    }}
                                />
                            </div>
                        </div>

                        <div>
                            <div className="flex justify-between text-xs mb-1">
                                <span className="font-bold text-rose-800">
                                    เกรด D • ต้องปรับปรุง (&lt; 70%)
                                </span>
                                <span className="font-semibold text-slate-700">
                                    {stats.grades.need_improvement} แฟ้ม (
                                    {totalGraded > 0
                                        ? Math.round((stats.grades.need_improvement / totalGraded) * 100)
                                        : 0}
                                    %)
                                </span>
                            </div>
                            <div className="w-full bg-slate-100 h-2.5 rounded-full overflow-hidden">
                                <div
                                    className="bg-rose-500 h-full rounded-full"
                                    style={{
                                        width: `${
                                            totalGraded > 0
                                                ? (stats.grades.need_improvement / totalGraded) * 100
                                                : 0
                                        }%`,
                                    }}
                                />
                            </div>
                        </div>
                    </div>
                </Panel>

                {/* Top Failure Criteria */}
                <Panel
                    title="ข้อบกพร่องยอดนิยมที่พบบ่อย (Top Deficiencies)"
                    className="lg:col-span-2"
                >
                    <div className="p-4 space-y-2">
                        {topFailures.length === 0 ? (
                            <div className="text-center py-8 text-xs text-slate-400">
                                ยังไม่มีข้อมูลข้อบกพร่อง
                            </div>
                        ) : (
                            topFailures.map((item, idx) => (
                                <div
                                    key={idx}
                                    className="p-3 bg-slate-50 border rounded-xl flex items-center justify-between text-xs"
                                >
                                    <div className="flex items-center gap-2.5 pr-3">
                                        <span className="w-5 h-5 rounded-full bg-rose-100 text-rose-800 flex items-center justify-center font-bold text-[11px] flex-shrink-0">
                                            {idx + 1}
                                        </span>
                                        <span className="font-medium text-slate-800 line-clamp-1">
                                            {item.item_description}
                                        </span>
                                    </div>
                                    <span className="bg-rose-100 text-rose-800 font-bold px-2 py-0.5 rounded text-[11px] flex-shrink-0">
                                        {item.fail_count} ครั้ง
                                    </span>
                                </div>
                            ))
                        )}
                    </div>
                </Panel>
            </div>

            {/* Recent Audits Table */}
            <Panel
                title="รายการตรวจล่าสุด (Recent Audits)"
                action={
                    <Link href={route('mra2.index')}>
                        <Button variant="outline" size="sm" className="text-xs">
                            ดูทั้งหมด &rarr;
                        </Button>
                    </Link>
                }
            >
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-xs text-slate-600">
                        <thead className="bg-slate-100/70 text-slate-700 font-semibold uppercase tracking-wider border-b">
                            <tr>
                                <th className="px-4 py-3">ผู้ป่วย / HN</th>
                                <th className="px-3 py-3">ประเภท</th>
                                <th className="px-3 py-3">วันที่</th>
                                <th className="px-3 py-3">แผนก / หอผู้ป่วย</th>
                                <th className="px-3 py-3">ผู้ตรวจ</th>
                                <th className="px-3 py-3 text-right">คะแนน</th>
                                <th className="px-4 py-3 text-right">สติกเกอร์</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {recentAudits.map((a) => (
                                <tr key={a.id} className="hover:bg-slate-50">
                                    <td className="px-4 py-3">
                                        <div className="font-bold text-slate-800">
                                            {maskPatientName(a.patient_name)}
                                        </div>
                                        <div className="text-[11px] font-mono text-slate-400">
                                            HN: {a.hn}
                                        </div>
                                    </td>
                                    <td className="px-3 py-3">
                                        <span className="text-[10px] font-bold px-1.5 py-0.5 rounded uppercase bg-slate-100 text-slate-700">
                                            {a.audit_type}
                                        </span>
                                    </td>
                                    <td className="px-3 py-3 text-slate-500">{a.visit_date || '-'}</td>
                                    <td className="px-3 py-3 text-slate-600 truncate max-w-[140px]">
                                        {a.ward_name || a.department || '-'}
                                    </td>
                                    <td className="px-3 py-3 text-slate-600">{a.auditor?.name || '-'}</td>
                                    <td className="px-3 py-3 text-right font-bold text-slate-900">
                                        {Number(a.accuracy_percentage).toFixed(1)}%
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            className="h-7 w-7 p-0 text-slate-600 hover:text-emerald-700"
                                            title="พิมพ์สติกเกอร์ QR Code"
                                            onClick={() => setSelectedAudit(a)}
                                        >
                                            <QrCode className="h-4 w-4" />
                                        </Button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Panel>

            {selectedAudit && (
                <ChartStickerModal
                    open={Boolean(selectedAudit)}
                    onOpenChange={(open) => !open && setSelectedAudit(null)}
                    audit={selectedAudit}
                />
            )}
        </QualityPage>
    );
}
