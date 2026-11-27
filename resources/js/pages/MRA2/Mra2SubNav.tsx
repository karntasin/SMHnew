import React from 'react';
import { QualitySubNav, QualityTab } from '@/components/quality/quality-ui';
import { LayoutDashboard, ClipboardList, Plus, BarChart3, BookOpen, Layers } from 'lucide-react';

const tabs: QualityTab[] = [
    { key: 'mra2.dashboard', label: 'ภาพรวม MRA 2', hint: 'แดชบอร์ดคุณภาพ', icon: LayoutDashboard },
    { key: 'mra2.index', label: 'รายการตรวจ', hint: 'ประวัติการประเมิน', icon: ClipboardList },
    { key: 'mra2.queue', label: 'คิวตรวจ HOSxP', hint: 'ดึงเคสจำหน่าย/OPD', icon: Layers },
    { key: 'mra2.create', label: 'ตรวจใหม่', hint: 'ค้นหาผู้ป่วยด่วน', icon: Plus },
    { key: 'mra2.reports', label: 'รายงาน', hint: 'วิเคราะห์ข้อบกพร่อง', icon: BarChart3 },
    { key: 'mra2.guide', label: 'คู่มือ & ตั้งค่าเกณฑ์', hint: 'ปรับเกณฑ์และคะแนน', icon: BookOpen },
];

export default function Mra2SubNav({ active }: { active: string }) {
    return (
        <QualitySubNav
            tone="emerald"
            workspaceLabel="MRA 2 (Medical Record Audit 2563)"
            workspaceBadge="มาตรฐาน 2563 + QR Code"
            tabs={tabs}
            active={active}
            columnsClass="sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
        />
    );
}

export const mra2Breadcrumbs = (extra?: { title: string; href: string }) => [
    { title: 'ศูนย์พัฒนาคุณภาพ', href: '/quality' },
    { title: 'MRA 2', href: route('mra2.index') },
    ...(extra ? [extra] : []),
];
