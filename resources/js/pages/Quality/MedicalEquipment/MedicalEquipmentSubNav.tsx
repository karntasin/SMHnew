import React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { 
    LayoutDashboard, 
    Stethoscope, 
    QrCode, 
    Settings, 
    ArrowLeft,
    CheckCircle2,
    Clock,
    AlertTriangle,
    Layers
} from 'lucide-react';
import { cn } from '@/lib/utils';

interface SubNavProps {
    currentTab?: 'dashboard' | 'registry' | 'print-qr' | 'settings';
    summary?: {
        total?: number;
        due_soon?: number;
        overdue?: number;
    };
}

export default function MedicalEquipmentSubNav({ currentTab, summary }: SubNavProps) {
    const { url } = usePage();

    const navItems = [
        {
            key: 'dashboard',
            label: 'Dashboard ภาพรวม',
            href: '/quality/medical-equipment',
            icon: LayoutDashboard,
            active: url === '/quality/medical-equipment',
        },
        {
            key: 'registry',
            label: 'ทะเบียนเครื่องมือแพทย์',
            href: '/quality/medical-equipment/registry',
            icon: Stethoscope,
            active: url.startsWith('/quality/medical-equipment/registry') || url.match(/\/quality\/medical-equipment\/\d+/),
        },
        {
            key: 'print-qr',
            label: 'พิมพ์ป้าย QR Code',
            href: '/quality/medical-equipment/print-qr',
            icon: QrCode,
            active: url.startsWith('/quality/medical-equipment/print-qr'),
        },
        {
            key: 'settings',
            label: 'ตั้งค่าระบบ & เช็คลิสต์',
            href: '/quality/medical-equipment/settings',
            icon: Settings,
            active: url.startsWith('/quality/medical-equipment/settings'),
        },
    ];

    return (
        <div className="bg-white border-b border-gray-200 sticky top-0 z-30 shadow-xs">
            <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between py-3 gap-3">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/quality"
                            className="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-900 bg-gray-100 hover:bg-gray-200 px-2.5 py-1.5 rounded-lg transition-colors"
                        >
                            <ArrowLeft className="w-3.5 h-3.5" />
                            ศูนย์พัฒนาคุณภาพ
                        </Link>
                        <div className="h-4 w-px bg-gray-300 hidden sm:block" />
                        <div>
                            <div className="flex items-center gap-2">
                                <div className="p-1.5 rounded-lg bg-cyan-100 text-cyan-700">
                                    <Stethoscope className="w-5 h-5" />
                                </div>
                                <h1 className="text-lg font-bold text-gray-900 tracking-tight">
                                    ระบบบริหารเครื่องมือทางการแพทย์
                                </h1>
                                <span className="hidden md:inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-cyan-50 text-cyan-700 border border-cyan-200">
                                    เชื่อมโยง ENV สายแพทย์
                                </span>
                            </div>
                        </div>
                    </div>

                    {summary && (
                        <div className="flex items-center gap-2 text-xs">
                            {summary.total !== undefined && (
                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-gray-100 text-gray-700 font-medium">
                                    <Layers className="w-3.5 h-3.5 text-gray-500" />
                                    ทั้งหมด {summary.total} เครื่อง
                                </span>
                            )}
                            {Boolean(summary.overdue) && (
                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-red-100 text-red-700 font-medium animate-pulse">
                                    <AlertTriangle className="w-3.5 h-3.5 text-red-600" />
                                    เกินกำหนด {summary.overdue} เครื่อง
                                </span>
                            )}
                            {Boolean(summary.due_soon) && (
                                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-amber-100 text-amber-800 font-medium">
                                    <Clock className="w-3.5 h-3.5 text-amber-600" />
                                    ครบใน 30 วัน {summary.due_soon} เครื่อง
                                </span>
                            )}
                        </div>
                    )}
                </div>

                {/* Sub Navigation Tabs */}
                <div className="flex space-x-1 sm:space-x-4 overflow-x-auto scrollbar-none border-t border-gray-100 pt-1">
                    {navItems.map((item) => {
                        const Icon = item.icon;
                        const isCurrent = currentTab ? currentTab === item.key : item.active;
                        return (
                            <Link
                                key={item.key}
                                href={item.href}
                                className={cn(
                                    'inline-flex items-center gap-2 px-3.5 py-2.5 text-sm font-medium border-b-2 whitespace-nowrap transition-colors',
                                    isCurrent
                                        ? 'border-cyan-600 text-cyan-700 font-semibold bg-cyan-50/50 rounded-t-lg'
                                        : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
                                )}
                            >
                                <Icon className={cn('w-4 h-4', isCurrent ? 'text-cyan-600' : 'text-gray-400')} />
                                {item.label}
                            </Link>
                        );
                    })}
                </div>
            </div>
        </div>
    );
}
