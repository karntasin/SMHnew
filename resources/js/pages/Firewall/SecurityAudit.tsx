import React, { FormEvent, useEffect, useMemo, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    BookOpen,
    Check,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Code2,
    Copy,
    Download,
    FileCode2,
    History,
    Play,
    Radar,
    RefreshCw,
    Send,
    ShieldAlert,
    ShieldCheck,
    Terminal,
    Upload,
} from 'lucide-react';
import { Panel, QualityPage, StatCard, StatusPill } from '@/components/quality/quality-ui';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import FirewallSubNav, { firewallBreadcrumbs } from './FirewallSubNav';

interface TraceStep {
    kind: string;
    file: string;
    line?: number;
    scope?: string;
    description: string;
}

interface EvidenceItem {
    file: string;
    line?: number;
    description: string;
}

interface FortiGateRule {
    title: string;
    purpose: string;
    cli: string;
    risk_note?: string;
}

interface WebAppRemediation {
    summary_th?: string;
    target_files?: string[];
    steps_th?: string[];
    code_snippet?: string | null;
    impact_level?: 'none' | 'low_conditional' | 'high_breaking' | string;
    impact_label_th?: string;
    impact_summary_th?: string;
    affected_modules?: string[];
    safe_alternative_th?: string;
    requires_build_or_cache?: boolean;
    cvss_score?: number | null;
    cve_ids?: string[];
    ncsa_category?: string;
}

interface BehavioralRadarItem {
    ip: string;
    score: number;
    signals: Record<string, number>;
    last_path?: string | null;
    last_reason?: string | null;
    last_seen_at?: string | null;
    quarantined?: boolean;
}

interface SoftwareInventory {
    php_version: string;
    laravel_version?: string | null;
    dompdf_version?: string | null;
    inertia_version?: string | null;
    react_version?: string | null;
    vite_version?: string | null;
    axios_version?: string | null;
    alpine_version?: string | null;
    fortigate?: {
        hostname?: string | null;
        model?: string | null;
        version?: string | null;
        checked_at?: string | null;
    } | null;
}

interface IocCandidate {
    type: string;
    value: string;
    threat_type: string;
}

interface AuditFinding {
    id: number;
    fingerprint: string;
    source: string;
    verdict: string;
    severity: string | null;
    attack_class: string | null;
    title: string;
    description: string;
    root_cause: string | null;
    trust_boundary: string | null;
    affected_surface: string | null;
    trace: TraceStep[];
    evidence: EvidenceItem[];
    fortigate_rules: FortiGateRule[];
    webapp_remediation: WebAppRemediation;
    ioc_candidates: IocCandidate[];
    remediation_status: string;
    resolved_at: string | null;
    resolution_note: string | null;
}

interface AuditRun {
    id: number;
    mode: string;
    profile: string;
    status: string;
    triggered_channel: string;
    source_ref: string | null;
    summary: Record<string, number>;
    triggered_by?: string;
    started_at?: string | null;
    finished_at: string | null;
}

interface LocalSkillOutput {
    relative_path: string;
    repo: string;
    run_name: string;
    size_bytes: number;
    updated_at: string;
}

interface CatalogData {
    skill: {
        name: string;
        repository_url: string;
        installed: boolean;
        skill_dir: string;
        philosophy_th: string;
        rules_th: string[];
    };
    phases: Array<{ step: string; key: string; title: string; summary: string; artifact: string }>;
    severities: Array<{ key: string; label: string; color: string; meaning: string; action: string }>;
    attack_classes: Array<{
        key: string;
        title: string;
        title_th: string;
        summary_th: string;
        hospital_focus: string;
        fortigate_angle: string;
    }>;
    prompts: Array<{ key: string; title: string; description: string; prompt: string }>;
    channels: Array<{ key: string; title: string; desc: string }>;
}

interface Props {
    activeRun: AuditRun | null;
    findings: AuditFinding[];
    runs: AuditRun[];
    localSkillOutputs: LocalSkillOutput[];
    catalog: CatalogData;
    webhookConfigured: boolean;
    behavioralRadar?: BehavioralRadarItem[];
    dynamicFeedIps?: string[];
    softwareInventory?: SoftwareInventory;
    externalFeedTokenConfigured?: boolean;
}

type PageTab = 'findings' | 'ai_radar' | 'catalog' | 'runs';

const SEVERITY_BADGE: Record<string, { label: string; cls: string }> = {
    critical: { label: 'วิกฤต (Critical)', cls: 'border-rose-300 bg-rose-50 text-rose-800' },
    high: { label: 'สูง (High)', cls: 'border-orange-300 bg-orange-50 text-orange-800' },
    medium: { label: 'ปานกลาง (Medium)', cls: 'border-amber-300 bg-amber-50 text-amber-800' },
    low: { label: 'ต่ำ (Low)', cls: 'border-sky-300 bg-sky-50 text-sky-800' },
    informational: { label: 'ข้อมูล (Info)', cls: 'border-slate-200 bg-slate-50 text-slate-600' },
};

const VERDICT_BADGE: Record<string, { label: string; cls: string }> = {
    confirmed: { label: 'ยืนยันแล้ว', cls: 'border-emerald-200 bg-emerald-50 text-emerald-700' },
    needs_validation: { label: 'รอตรวจสอบเพิ่ม', cls: 'border-violet-200 bg-violet-50 text-violet-700' },
    rejected: { label: 'หักล้างแล้ว (Rejected)', cls: 'border-slate-200 bg-slate-50 text-slate-500' },
};

const SOURCE_LABEL: Record<string, string> = {
    self_scan: 'Web App Scan',
    fortigate_log: 'FortiGate Log',
    cloudflare_skill: 'Cloudflare Skill',
    cve_audit: 'Software & FortiOS CVE',
};

const STATUS_OPTIONS = [
    { value: 'open', label: 'ยังไม่แก้' },
    { value: 'in_progress', label: 'กำลังแก้ไข' },
    { value: 'mitigated', label: 'แก้ไขแล้ว' },
    { value: 'accepted', label: 'ยอมรับความเสี่ยง' },
];

const IMPACT_BADGE: Record<string, { label: string; cls: string; boxCls: string }> = {
    none: {
        label: 'ไม่กระทบ Web App',
        cls: 'border-emerald-300 bg-emerald-50 text-emerald-800',
        boxCls: 'border-emerald-200 bg-emerald-50/70 text-emerald-950',
    },
    low_conditional: {
        label: 'กระทบแบบมีเงื่อนไข',
        cls: 'border-amber-300 bg-amber-50 text-amber-800',
        boxCls: 'border-amber-200 bg-amber-50/70 text-amber-950',
    },
    high_breaking: {
        label: 'เสี่ยงกระทบฟีเจอร์เดิม',
        cls: 'border-rose-300 bg-rose-50 text-rose-800',
        boxCls: 'border-rose-200 bg-rose-50/70 text-rose-950',
    },
};

export default function SecurityAudit({
    activeRun,
    findings,
    runs,
    localSkillOutputs,
    catalog,
    webhookConfigured,
    behavioralRadar = [],
    dynamicFeedIps = [],
    softwareInventory,
    externalFeedTokenConfigured = false,
}: Props) {
    const { flash } = usePage().props as { flash?: { success?: string | null; error?: string | null } };
    const [tab, setTab] = useState<PageTab>('findings');
    const [sevFilter, setSevFilter] = useState<string>('all');
    const [sourceFilter, setSourceFilter] = useState<string>('all');
    const [statusFilter, setStatusFilter] = useState<string>('all');
    const [impactFilter, setImpactFilter] = useState<string>('all');
    const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>(() => {
        const init: Record<number, boolean> = {};
        findings.slice(0, 2).forEach((f) => {
            init[f.id] = true;
        });
        return init;
    });
    const [ruleTabs, setRuleTabs] = useState<Record<number, 'fortigate' | 'webapp'>>({});
    const [copiedKey, setCopiedKey] = useState<string | null>(null);
    const [scanning, setScanning] = useState(false);
    const [scanningMode, setScanningMode] = useState<'scan' | 'notify' | null>(null);
    const [notifying, setNotifying] = useState(false);
    const [importOpen, setImportOpen] = useState(false);

    useEffect(() => {
        const init: Record<number, boolean> = {};
        findings.slice(0, 2).forEach((f) => {
            init[f.id] = true;
        });
        setExpandedIds(init);
    }, [activeRun?.id]);

    const importForm = useForm<{
        json_text: string;
        json_file: File | null;
        local_path: string;
    }>({
        json_text: '',
        json_file: null,
        local_path: '',
    });

    const copyText = async (key: string, text: string) => {
        try {
            await navigator.clipboard.writeText(text);
            setCopiedKey(key);
            setTimeout(() => setCopiedKey((prev) => (prev === key ? null : prev)), 2000);
        } catch {
            // clipboard fallback ignored
        }
    };

    const filteredFindings = useMemo(() => {
        return findings.filter((f) => {
            if (sevFilter !== 'all') {
                if (sevFilter === 'needs_validation' && f.verdict !== 'needs_validation') return false;
                if (sevFilter !== 'needs_validation' && f.severity !== sevFilter) return false;
            }
            if (sourceFilter !== 'all' && f.source !== sourceFilter) return false;
            if (statusFilter !== 'all' && f.remediation_status !== statusFilter) return false;
            if (impactFilter !== 'all' && (f.webapp_remediation?.impact_level ?? 'low_conditional') !== impactFilter) return false;
            return true;
        });
    }, [findings, sevFilter, sourceFilter, statusFilter, impactFilter]);

    const stats = useMemo(() => {
        const critHigh = findings.filter((f) => f.severity === 'critical' || f.severity === 'high').length;
        const medLow = findings.filter((f) => f.severity === 'medium' || f.severity === 'low').length;
        const needsVal = findings.filter((f) => f.verdict === 'needs_validation').length;
        const resolved = findings.filter((f) => f.remediation_status === 'mitigated' || f.remediation_status === 'accepted').length;
        return { critHigh, medLow, needsVal, resolved };
    }, [findings]);

    const handleRunScan = (notifyAfter = false) => {
        setScanning(true);
        setScanningMode(notifyAfter ? 'notify' : 'scan');
        router.post(
            route('firewall.security-audit.run'),
            notifyAfter ? { notify: true } : {},
            {
                preserveScroll: true,
                onSuccess: () => setTab('findings'),
                onFinish: () => {
                    setScanning(false);
                    setScanningMode(null);
                },
            },
        );
    };

    const handleNotifyChat = () => {
        if (!activeRun) return;
        setNotifying(true);
        router.post(
            route('firewall.security-audit.notify'),
            { run_id: activeRun.id },
            {
                preserveScroll: true,
                onFinish: () => setNotifying(false),
            },
        );
    };

    const submitImport = (e: FormEvent) => {
        e.preventDefault();
        importForm.post(route('firewall.security-audit.import'), {
            forceFormData: true,
            onSuccess: () => {
                setImportOpen(false);
                importForm.reset();
            },
        });
    };

    const importLocalSkill = (relativePath: string) => {
        router.post(
            route('firewall.security-audit.import'),
            { local_path: relativePath },
            {
                onSuccess: () => setImportOpen(false),
            },
        );
    };

    const toggleExpand = (id: number) => {
        setExpandedIds((prev) => ({ ...prev, [id]: !prev[id] }));
    };

    const updateStatus = (findingId: number, status: string) => {
        router.patch(
            route('firewall.security-audit.findings.status', { id: findingId }),
            { status },
            { preserveScroll: true },
        );
    };

    const blockIoc = (findingId: number, ioc: IocCandidate) => {
        router.post(
            route('firewall.security-audit.findings.block-ioc', { id: findingId }),
            { type: ioc.type, value: ioc.value, threat_type: ioc.threat_type },
            { preserveScroll: true },
        );
    };

    return (
        <QualityPage
            title="ตรวจสอบความปลอดภัย (Security Audit)"
            subtitle="ผสาน Cloudflare Security Audit Skill เข้ากับ FortiGate — อธิบายภาษาไทย พร้อมสร้างกฎ Firewall และแนวทางแก้โค้ดเว็บแอป"
            tone="slate"
            icon={ShieldCheck}
            breadcrumbs={firewallBreadcrumbs({ title: 'ตรวจสอบความปลอดภัย', href: route('firewall.security-audit') })}
            badge={activeRun ? `รอบ #${activeRun.id}` : 'พร้อมใช้งาน'}
            subNav={<FirewallSubNav active="firewall.security-audit" />}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        size="sm"
                        onClick={() => handleRunScan(false)}
                        disabled={scanning}
                        className="bg-emerald-600 text-white shadow-sm hover:bg-emerald-700"
                    >
                        {scanning && scanningMode === 'scan' ? (
                            <RefreshCw className="mr-1.5 h-4 w-4 animate-spin" />
                        ) : (
                            <ShieldCheck className="mr-1.5 h-4 w-4" />
                        )}
                        {scanning && scanningMode === 'scan' ? 'กำลังตรวจสอบ…' : 'กดตรวจสอบความปลอดภัย'}
                    </Button>
                    <Button variant="outline" size="sm" onClick={() => setImportOpen(true)}>
                        <Upload className="mr-1.5 h-4 w-4" />
                        นำเข้า findings.json
                    </Button>
                    {activeRun && (
                        <>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={route('firewall.security-audit.export', { run_id: activeRun.id, format: 'pdf', impact: 'all' })}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Download className="mr-1.5 h-4 w-4" />
                                    รายงาน PDF (ฉบับเต็ม)
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={route('firewall.security-audit.export', { run_id: activeRun.id, format: 'pdf', impact: 'safe' })}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Download className="mr-1.5 h-4 w-4" />
                                    PDF เฉพาะไม่กระทบเว็บ
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a href={route('firewall.security-audit.export', { run_id: activeRun.id, format: 'csv' })}>
                                    <Download className="mr-1.5 h-4 w-4" />
                                    รายงาน CSV (สกมช.)
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a href={route('firewall.security-audit.export', { run_id: activeRun.id, format: 'cli' })}>
                                    <Download className="mr-1.5 h-4 w-4" />
                                    กฎ FortiGate (.txt)
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <a href={route('firewall.security-audit.export', { run_id: activeRun.id, format: 'md' })}>
                                    <Download className="mr-1.5 h-4 w-4" />
                                    รายงาน (.md)
                                </a>
                            </Button>
                            <Button variant="outline" size="sm" onClick={handleNotifyChat} disabled={notifying}>
                                <Send className="mr-1.5 h-4 w-4" />
                                {notifying ? 'กำลังส่ง…' : 'ส่งเข้า S-Chat'}
                            </Button>
                        </>
                    )}
                </div>
            }
        >
            <Head title="ตรวจสอบความปลอดภัย — FortiGate" />

            {(flash?.success || flash?.error) && (
                <div
                    className={cn(
                        'flex items-center gap-2 rounded-2xl border px-4 py-3 text-sm font-medium shadow-sm',
                        flash?.error
                            ? 'border-rose-200 bg-rose-50 text-rose-800'
                            : 'border-emerald-200 bg-emerald-50 text-emerald-800',
                    )}
                >
                    {flash?.error ? <AlertTriangle className="h-4 w-4 shrink-0" /> : <CheckCircle2 className="h-4 w-4 shrink-0" />}
                    <span>{flash?.error ?? flash?.success}</span>
                </div>
            )}

            {/* Quick Audit Action Bar */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200/80 bg-white px-5 py-3.5 shadow-sm">
                <div className="flex items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                        <ShieldCheck className="h-5 w-5" />
                    </div>
                    <div>
                        <div className="text-sm font-semibold text-slate-900">
                            {activeRun
                                ? `รอบตรวจล่าสุด #${activeRun.id} · พบ ${findings.length} รายการ`
                                : 'ยังไม่มีผลการตรวจสอบความปลอดภัย'}
                        </div>
                        <div className="text-xs text-slate-500">
                            {activeRun
                                ? `ตรวจเมื่อ ${activeRun.finished_at ?? '—'} · ตรวจสอบตั้งค่า Web App, CVE (PHP/Laravel/FortiOS) และ Log FortiGate`
                                : 'กดปุ่มด้านขวาเพื่อสแกนจุดเสี่ยง Web App, เวอร์ชันซอฟต์แวร์/FortiOS และ Log FortiGate ทันที'}
                        </div>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        size="sm"
                        onClick={() => handleRunScan(false)}
                        disabled={scanning}
                        className="bg-emerald-600 text-white shadow-sm hover:bg-emerald-700"
                    >
                        {scanning && scanningMode === 'scan' ? (
                            <RefreshCw className="mr-1.5 h-4 w-4 animate-spin" />
                        ) : (
                            <Play className="mr-1.5 h-4 w-4" />
                        )}
                        {scanning && scanningMode === 'scan' ? 'กำลังสแกนตรวจสอบ…' : 'กดตรวจสอบความปลอดภัย'}
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => handleRunScan(true)}
                        disabled={scanning}
                        className="border-emerald-200 text-emerald-800 hover:bg-emerald-50"
                    >
                        {scanning && scanningMode === 'notify' ? (
                            <RefreshCw className="mr-1.5 h-4 w-4 animate-spin" />
                        ) : (
                            <Send className="mr-1.5 h-4 w-4" />
                        )}
                        {scanning && scanningMode === 'notify' ? 'กำลังตรวจ & ส่งแจ้งเตือน…' : 'ตรวจสอบ + ส่งเข้า S-Chat'}
                    </Button>
                </div>
            </div>

            {/* Sub-tabs inside page */}
            <div className="flex flex-wrap gap-2">
                <button
                    type="button"
                    onClick={() => setTab('findings')}
                    className={cn(
                        'inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-medium transition',
                        tab === 'findings'
                            ? 'border-slate-800 bg-slate-800 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300',
                    )}
                >
                    <ShieldAlert className="h-3.5 w-3.5" />
                    ผลการตรวจและตัวสร้างกฎ ({findings.length})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('ai_radar')}
                    className={cn(
                        'inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-medium transition',
                        tab === 'ai_radar'
                            ? 'border-slate-800 bg-slate-800 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300',
                    )}
                >
                    <Radar className="h-3.5 w-3.5" />
                    เรดาร์กัน AI เจาะระบบ &amp; CVE ({behavioralRadar.length})
                </button>
                <button
                    type="button"
                    onClick={() => setTab('catalog')}
                    className={cn(
                        'inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-medium transition',
                        tab === 'catalog'
                            ? 'border-slate-800 bg-slate-800 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300',
                    )}
                >
                    <BookOpen className="h-3.5 w-3.5" />
                    คลังความรู้ Cloudflare Audit &amp; ช่องทางใช้งาน
                </button>
                <button
                    type="button"
                    onClick={() => setTab('runs')}
                    className={cn(
                        'inline-flex items-center gap-2 rounded-full border px-4 py-1.5 text-xs font-medium transition',
                        tab === 'runs'
                            ? 'border-slate-800 bg-slate-800 text-white'
                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300',
                    )}
                >
                    <History className="h-3.5 w-3.5" />
                    ประวัติการตรวจ ({runs.length})
                </button>
            </div>

            {tab === 'findings' && (
                <>
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard tone="rose" icon={ShieldAlert} label="วิกฤต / สูง" value={String(stats.critHigh)} sub="Critical &amp; High" />
                        <StatCard tone="amber" icon={AlertTriangle} label="ปานกลาง / ต่ำ" value={String(stats.medLow)} sub="Medium &amp; Low" />
                        <StatCard tone="violet" icon={Radar} label="รอตรวจสอบเพิ่ม" value={String(stats.needsVal)} sub="Needs Validation" />
                        <StatCard tone="emerald" icon={CheckCircle2} label="ดำเนินการแล้ว" value={String(stats.resolved)} sub="แก้ไข / ยอมรับความเสี่ยง" />
                    </div>

                    {!activeRun ? (
                        <Panel title="เริ่มต้นตรวจสอบความปลอดภัย">
                            <div className="space-y-4 px-5 pb-5">
                                <p className="text-sm text-slate-600">
                                    ยังไม่มีประวัติการตรวจในระบบ กดปุ่ม <strong>“กดตรวจสอบความปลอดภัย”</strong> เพื่อตรวจการตั้งค่า Web App,
                                    CVE ของซอฟต์แวร์/FortiOS และเชื่อมโยงภัยคุกคามจาก FortiGate ทันที หรือกด{' '}
                                    <strong>“นำเข้า findings.json”</strong> จาก <code>cloudflare/security-audit-skill</code>
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        onClick={() => handleRunScan(false)}
                                        disabled={scanning}
                                        className="bg-emerald-600 text-white hover:bg-emerald-700"
                                    >
                                        {scanning ? (
                                            <RefreshCw className="mr-1.5 h-4 w-4 animate-spin" />
                                        ) : (
                                            <Play className="mr-1.5 h-4 w-4" />
                                        )}
                                        {scanning ? 'กำลังตรวจสอบ…' : 'กดตรวจสอบความปลอดภัยรอบแรก'}
                                    </Button>
                                    <Button variant="outline" onClick={() => setTab('catalog')}>
                                        <BookOpen className="mr-1.5 h-4 w-4" />
                                        ดูวิธีใช้งาน &amp; Prompt ภาษาไทย
                                    </Button>
                                </div>
                            </div>
                        </Panel>
                    ) : (
                        <>
                            {/* Filter bar */}
                            <Panel
                                title={`รายการจุดเสี่ยง — รอบ #${activeRun.id} (${activeRun.mode} · ช่องทาง ${activeRun.triggered_channel})`}
                                action={
                                    <div className="flex items-center gap-2">
                                        <span className="text-xs text-slate-500">
                                            ตรวจเมื่อ {activeRun.finished_at ?? '—'}
                                        </span>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => handleRunScan(false)}
                                            disabled={scanning}
                                            className="h-7 border-emerald-200 bg-emerald-50 text-xs text-emerald-800 hover:bg-emerald-100"
                                        >
                                            <RefreshCw className={cn('mr-1 h-3.5 w-3.5', scanning && 'animate-spin')} />
                                            {scanning ? 'กำลังตรวจ…' : 'ตรวจสอบใหม่'}
                                        </Button>
                                    </div>
                                }
                            >
                                <div className="flex flex-wrap items-center gap-3 px-5 pb-4">
                                    <select
                                        className="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
                                        value={sevFilter}
                                        onChange={(e) => setSevFilter(e.target.value)}
                                    >
                                        <option value="all">ความรุนแรง: ทั้งหมด</option>
                                        <option value="critical">วิกฤต (Critical)</option>
                                        <option value="high">สูง (High)</option>
                                        <option value="medium">ปานกลาง (Medium)</option>
                                        <option value="low">ต่ำ (Low)</option>
                                        <option value="needs_validation">รอตรวจสอบเพิ่ม</option>
                                    </select>

                                    <select
                                        className="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
                                        value={sourceFilter}
                                        onChange={(e) => setSourceFilter(e.target.value)}
                                    >
                                        <option value="all">แหล่งที่มา: ทั้งหมด</option>
                                        <option value="self_scan">Web App Scan</option>
                                        <option value="cve_audit">Software &amp; FortiOS CVE</option>
                                        <option value="fortigate_log">FortiGate Log</option>
                                        <option value="cloudflare_skill">Cloudflare Skill</option>
                                    </select>

                                    <select
                                        className="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
                                        value={statusFilter}
                                        onChange={(e) => setStatusFilter(e.target.value)}
                                    >
                                        <option value="all">สถานะการแก้ไข: ทั้งหมด</option>
                                        {STATUS_OPTIONS.map((o) => (
                                            <option key={o.value} value={o.value}>
                                                {o.label}
                                            </option>
                                        ))}
                                    </select>

                                    <select
                                        className="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-700"
                                        value={impactFilter}
                                        onChange={(e) => setImpactFilter(e.target.value)}
                                    >
                                        <option value="all">ผลกระทบ Web App: ทั้งหมด</option>
                                        <option value="none">ไม่กระทบ Web App (ทำได้ทันที)</option>
                                        <option value="low_conditional">กระทบแบบมีเงื่อนไข</option>
                                        <option value="high_breaking">เสี่ยงกระทบฟีเจอร์เดิม</option>
                                    </select>

                                    <span className="ml-auto text-xs text-slate-500">
                                        แสดง {filteredFindings.length} / {findings.length} รายการ
                                    </span>
                                </div>
                            </Panel>

                            {filteredFindings.length === 0 ? (
                                <Panel title="ไม่พบรายการตามตัวกรองที่เลือก">
                                    <p className="px-5 pb-5 text-sm text-slate-500">ลองเปลี่ยนตัวกรองด้านบน หรือรันสแกนรอบใหม่</p>
                                </Panel>
                            ) : (
                                <div className="space-y-4">
                                    {filteredFindings.map((f) => {
                                        const isExpanded = !!expandedIds[f.id];
                                        const sevBadge = f.severity ? SEVERITY_BADGE[f.severity] : null;
                                        const verdictBadge = VERDICT_BADGE[f.verdict] ?? VERDICT_BADGE.confirmed;
                                        const impactLevel = f.webapp_remediation?.impact_level ?? 'low_conditional';
                                        const impactBadge = IMPACT_BADGE[impactLevel] ?? IMPACT_BADGE.low_conditional;
                                        const activeRuleTab = ruleTabs[f.id] ?? (f.source === 'fortigate_log' ? 'fortigate' : 'webapp');

                                        return (
                                            <div
                                                key={f.id}
                                                className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm"
                                            >
                                                {/* Header */}
                                                <div className="flex flex-wrap items-start justify-between gap-3 px-5 py-4">
                                                    <div className="min-w-0 flex-1 space-y-1.5">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            {sevBadge && <StatusPill label={sevBadge.label} className={sevBadge.cls} />}
                                                            {f.webapp_remediation?.cvss_score != null && (
                                                                <StatusPill
                                                                    label={`CVSS ${Number(f.webapp_remediation.cvss_score).toFixed(1)}`}
                                                                    className="border-slate-300 bg-slate-100 text-slate-800"
                                                                />
                                                            )}
                                                            <StatusPill
                                                                label={f.webapp_remediation?.impact_label_th ?? impactBadge.label}
                                                                className={impactBadge.cls}
                                                            />
                                                            <StatusPill label={verdictBadge.label} className={verdictBadge.cls} />
                                                            <StatusPill
                                                                label={SOURCE_LABEL[f.source] ?? f.source}
                                                                className="border-slate-200 bg-slate-50 text-slate-600"
                                                            />
                                                            {f.webapp_remediation?.ncsa_category && (
                                                                <span className="rounded bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">
                                                                    {f.webapp_remediation.ncsa_category}
                                                                </span>
                                                            )}
                                                            {f.attack_class && (
                                                                <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px] text-slate-600">
                                                                    {f.attack_class}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <h3 className="text-base font-semibold text-slate-900">{f.title}</h3>
                                                        <p className="text-sm leading-relaxed text-slate-600">{f.description}</p>
                                                        {f.affected_surface && (
                                                            <div className="font-mono text-xs text-slate-500">
                                                                จุดที่เกี่ยวข้อง: {f.affected_surface}
                                                            </div>
                                                        )}
                                                    </div>

                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <select
                                                            className="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-medium text-slate-700"
                                                            value={f.remediation_status}
                                                            onChange={(e) => updateStatus(f.id, e.target.value)}
                                                        >
                                                            {STATUS_OPTIONS.map((o) => (
                                                                <option key={o.value} value={o.value}>
                                                                    {o.label}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        <Button variant="outline" size="sm" onClick={() => toggleExpand(f.id)}>
                                                            {isExpanded ? (
                                                                <>
                                                                    <ChevronUp className="mr-1 h-4 w-4" />
                                                                    ซ่อนกฎ &amp; วิธีแก้
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <ChevronDown className="mr-1 h-4 w-4" />
                                                                    ดูกฎ &amp; วิธีแก้
                                                                </>
                                                            )}
                                                        </Button>
                                                    </div>
                                                </div>

                                                {/* Expanded details & Rule Generator */}
                                                {isExpanded && (
                                                    <div className="border-t border-slate-100 bg-slate-50/60 px-5 py-4 space-y-4">
                                                        <div className="grid gap-4 lg:grid-cols-2">
                                                            <div className="space-y-2 rounded-xl border border-slate-200/80 bg-white p-4">
                                                                <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                                    สาเหตุและขอบเขตความน่าเชื่อถือ (Trust Boundary)
                                                                </div>
                                                                {f.trust_boundary && (
                                                                    <div className="rounded-lg bg-slate-50 px-3 py-2 text-xs font-medium text-slate-700">
                                                                        {f.trust_boundary}
                                                                    </div>
                                                                )}
                                                                {f.root_cause && (
                                                                    <p className="whitespace-pre-line text-xs leading-relaxed text-slate-600">
                                                                        {f.root_cause}
                                                                    </p>
                                                                )}
                                                            </div>

                                                            <div className="space-y-2 rounded-xl border border-slate-200/80 bg-white p-4">
                                                                <div className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                                    เส้นทางข้อมูลและหลักฐาน (Trace &amp; Evidence)
                                                                </div>
                                                                {f.trace.length > 0 ? (
                                                                    <div className="space-y-1.5">
                                                                        {f.trace.map((step, i) => (
                                                                            <div key={i} className="rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs">
                                                                                <span className="mr-1.5 rounded bg-slate-200 px-1.5 py-0.5 font-mono text-[10px] uppercase text-slate-700">
                                                                                    {step.kind}
                                                                                </span>
                                                                                <span className="font-mono text-slate-800">
                                                                                    {step.file}
                                                                                    {step.line ? `:${step.line}` : ''}
                                                                                </span>
                                                                                <div className="mt-0.5 text-slate-600">{step.description}</div>
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                ) : (
                                                                    <p className="text-xs text-slate-500">ไม่มี Trace เพิ่มเติม</p>
                                                                )}
                                                            </div>
                                                        </div>

                                                        {/* Rule & Remediation Generator Box */}
                                                        <div className="rounded-xl border border-slate-200 bg-white">
                                                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-2.5">
                                                                <div className="flex gap-2">
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setRuleTabs((p) => ({ ...p, [f.id]: 'webapp' }))}
                                                                        className={cn(
                                                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition',
                                                                            activeRuleTab === 'webapp'
                                                                                ? 'bg-slate-800 text-white'
                                                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                                                                        )}
                                                                    >
                                                                        <FileCode2 className="h-3.5 w-3.5" />
                                                                        แนวทางแก้ไข Web App
                                                                    </button>
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => setRuleTabs((p) => ({ ...p, [f.id]: 'fortigate' }))}
                                                                        className={cn(
                                                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition',
                                                                            activeRuleTab === 'fortigate'
                                                                                ? 'bg-slate-800 text-white'
                                                                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                                                                        )}
                                                                    >
                                                                        <Terminal className="h-3.5 w-3.5" />
                                                                        กฎ FortiGate CLI ({f.fortigate_rules.length})
                                                                    </button>
                                                                </div>

                                                                {f.ioc_candidates.length > 0 && (
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        {f.ioc_candidates.map((ioc, idx) => (
                                                                            <Button
                                                                                key={idx}
                                                                                size="sm"
                                                                                variant="outline"
                                                                                className="h-7 border-rose-200 bg-rose-50 text-xs text-rose-700 hover:bg-rose-100"
                                                                                onClick={() => blockIoc(f.id, ioc)}
                                                                            >
                                                                                + Blacklist {ioc.value}
                                                                            </Button>
                                                                        ))}
                                                                    </div>
                                                                )}
                                                            </div>

                                                            <div className="p-4">
                                                                {activeRuleTab === 'webapp' ? (
                                                                    <div className="space-y-3">
                                                                        {f.webapp_remediation.impact_summary_th && (
                                                                            <div className={cn('rounded-xl border px-3.5 py-2.5 text-xs space-y-1', impactBadge.boxCls)}>
                                                                                <div className="font-semibold">
                                                                                    การวิเคราะห์ผลกระทบต่อ Web App: {f.webapp_remediation.impact_label_th ?? impactBadge.label}
                                                                                </div>
                                                                                <p className="leading-relaxed">{f.webapp_remediation.impact_summary_th}</p>
                                                                                {(f.webapp_remediation.affected_modules ?? []).length > 0 && (
                                                                                    <div>
                                                                                        <strong>ส่วนงาน/โมดูลที่เกี่ยวข้อง:</strong>{' '}
                                                                                        {f.webapp_remediation.affected_modules?.join(', ')}
                                                                                    </div>
                                                                                )}
                                                                                {f.webapp_remediation.safe_alternative_th && (
                                                                                    <div>
                                                                                        <strong>ทางเลือกแบบปลอดภัย / ไม่กระทบระบบ:</strong>{' '}
                                                                                        {f.webapp_remediation.safe_alternative_th}
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        )}
                                                                        <p className="text-sm font-medium text-slate-800">
                                                                            {f.webapp_remediation.summary_th ?? 'ทบทวนและแก้ไขจุดตรวจสอบความปลอดภัย'}
                                                                        </p>
                                                                        {(f.webapp_remediation.target_files ?? []).length > 0 && (
                                                                            <div className="flex flex-wrap gap-1.5">
                                                                                {f.webapp_remediation.target_files?.map((file) => (
                                                                                    <span
                                                                                        key={file}
                                                                                        className="rounded bg-slate-100 px-2 py-0.5 font-mono text-xs text-slate-700"
                                                                                    >
                                                                                        {file}
                                                                                    </span>
                                                                                ))}
                                                                            </div>
                                                                        )}
                                                                        {(f.webapp_remediation.steps_th ?? []).length > 0 && (
                                                                            <ul className="list-disc space-y-1 pl-5 text-xs text-slate-600">
                                                                                {f.webapp_remediation.steps_th?.map((s, idx) => (
                                                                                    <li key={idx}>{s}</li>
                                                                                ))}
                                                                            </ul>
                                                                        )}
                                                                        {f.webapp_remediation.code_snippet && (
                                                                            <div className="relative">
                                                                                <Button
                                                                                    size="sm"
                                                                                    variant="secondary"
                                                                                    className="absolute right-2 top-2 h-7 text-xs"
                                                                                    onClick={() =>
                                                                                        copyText(`code-${f.id}`, f.webapp_remediation.code_snippet || '')
                                                                                    }
                                                                                >
                                                                                    {copiedKey === `code-${f.id}` ? (
                                                                                        <Check className="mr-1 h-3 w-3" />
                                                                                    ) : (
                                                                                        <Copy className="mr-1 h-3 w-3" />
                                                                                    )}
                                                                                    {copiedKey === `code-${f.id}` ? 'คัดลอกแล้ว' : 'คัดลอกโค้ด'}
                                                                                </Button>
                                                                                <pre className="overflow-x-auto rounded-xl bg-slate-950 p-3 pr-28 text-xs leading-relaxed text-slate-100">
                                                                                    {f.webapp_remediation.code_snippet}
                                                                                </pre>
                                                                            </div>
                                                                        )}
                                                                    </div>
                                                                ) : (
                                                                    <div className="space-y-4">
                                                                        {f.fortigate_rules.map((rule, idx) => (
                                                                            <div key={idx} className="space-y-2 rounded-xl border border-slate-100 bg-slate-50/80 p-3">
                                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                                    <div>
                                                                                        <div className="text-sm font-semibold text-slate-800">{rule.title}</div>
                                                                                        <div className="text-xs text-slate-600">{rule.purpose}</div>
                                                                                    </div>
                                                                                    <Button
                                                                                        size="sm"
                                                                                        variant="outline"
                                                                                        onClick={() => copyText(`cli-${f.id}-${idx}`, rule.cli)}
                                                                                    >
                                                                                        {copiedKey === `cli-${f.id}-${idx}` ? (
                                                                                            <Check className="mr-1 h-3.5 w-3.5" />
                                                                                        ) : (
                                                                                            <Copy className="mr-1 h-3.5 w-3.5" />
                                                                                        )}
                                                                                        {copiedKey === `cli-${f.id}-${idx}` ? 'คัดลอกแล้ว' : 'คัดลอก FortiOS CLI'}
                                                                                    </Button>
                                                                                </div>
                                                                                <pre className="overflow-x-auto rounded-xl bg-slate-950 p-3 text-xs leading-relaxed text-emerald-300">
                                                                                    {rule.cli}
                                                                                </pre>
                                                                                {rule.risk_note && (
                                                                                    <p className="text-[11px] text-amber-700">
                                                                                        ข้อควรระวัง: {rule.risk_note}
                                                                                    </p>
                                                                                )}
                                                                            </div>
                                                                        ))}
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </>
                    )}
                </>
            )}

            {tab === 'catalog' && (
                <div className="space-y-6">
                    {/* Skill Status */}
                    <Panel
                        title={`สถานะการติดตั้ง ${catalog.skill.name}`}
                        action={
                            <StatusPill
                                label={catalog.skill.installed ? 'ติดตั้ง Skill บนเครื่องแล้ว' : 'โหมดคลังความรู้ในตัว'}
                                className={
                                    catalog.skill.installed
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-amber-200 bg-amber-50 text-amber-700'
                                }
                            />
                        }
                    >
                        <div className="space-y-3 px-5 pb-5">
                            <p className="text-sm text-slate-700">{catalog.skill.philosophy_th}</p>
                            <div className="rounded-xl border border-slate-100 bg-slate-50 px-3 py-2 font-mono text-xs text-slate-600">
                                ตำแหน่ง Skill: {catalog.skill.skill_dir} · ที่มา: {catalog.skill.repository_url}
                            </div>
                            <ul className="list-disc space-y-1 pl-5 text-xs text-slate-600">
                                {catalog.skill.rules_th.map((r, i) => (
                                    <li key={i}>{r}</li>
                                ))}
                            </ul>
                        </div>
                    </Panel>

                    {/* 5 Channels */}
                    <Panel title="ช่องทางการใช้งานและเรียกทำงาน Audit (5 ช่องทาง)">
                        <div className="grid gap-3 px-5 pb-5 md:grid-cols-2 lg:grid-cols-3">
                            {catalog.channels.map((ch) => (
                                <div key={ch.key} className="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4">
                                    <div className="text-sm font-semibold text-slate-900">{ch.title}</div>
                                    <p className="mt-1 text-xs leading-relaxed text-slate-600">{ch.desc}</p>
                                </div>
                            ))}
                        </div>
                        <div className="mx-5 mb-5 rounded-xl border border-slate-200 bg-slate-950 p-3 text-xs text-slate-200">
                            <div className="mb-1 flex items-center justify-between">
                                <span className="font-semibold text-slate-300">
                                    ตัวอย่างคำสั่ง Webhook API ({webhookConfigured ? 'ตั้งค่า Token ใน .env แล้ว' : 'ยังไม่ได้ตั้ง FIREWALL_AUDIT_INGEST_TOKEN ใน .env'})
                                </span>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    className="h-7 text-xs"
                                    onClick={() =>
                                        copyText(
                                            'curl-webhook',
                                            `curl -X POST "${window.location.origin}/api/firewall/security-audit/ingest" -H "Authorization: Bearer <FIREWALL_AUDIT_INGEST_TOKEN>" -H "Content-Type: application/json" --data-binary @findings.json`,
                                        )
                                    }
                                >
                                    {copiedKey === 'curl-webhook' ? <Check className="mr-1 h-3 w-3" /> : <Copy className="mr-1 h-3 w-3" />}
                                    คัดลอก
                                </Button>
                            </div>
                            <pre className="overflow-x-auto text-[11px] text-sky-300">
                                {`curl -X POST "${typeof window !== 'undefined' ? window.location.origin : ''}/api/firewall/security-audit/ingest" \\
  -H "Authorization: Bearer <FIREWALL_AUDIT_INGEST_TOKEN>" \\
  -H "Content-Type: application/json" \\
  --data-binary @findings.json`}
                            </pre>
                        </div>
                    </Panel>

                    {/* Prompts */}
                    <Panel title="Prompt สำเร็จรูปสำหรับสั่ง AI Agent รัน Cloudflare Security Audit">
                        <div className="grid gap-4 px-5 pb-5 lg:grid-cols-2">
                            {catalog.prompts.map((p) => (
                                <div key={p.key} className="flex flex-col justify-between rounded-xl border border-slate-200 p-4">
                                    <div>
                                        <div className="text-sm font-semibold text-slate-900">{p.title}</div>
                                        <p className="mt-1 text-xs text-slate-600">{p.description}</p>
                                        <pre className="mt-3 whitespace-pre-wrap rounded-lg bg-slate-100 p-2.5 text-xs text-slate-800">
                                            {p.prompt}
                                        </pre>
                                    </div>
                                    <div className="mt-3 flex justify-end">
                                        <Button size="sm" variant="outline" onClick={() => copyText(`prompt-${p.key}`, p.prompt)}>
                                            {copiedKey === `prompt-${p.key}` ? (
                                                <Check className="mr-1.5 h-3.5 w-3.5" />
                                            ) : (
                                                <Copy className="mr-1.5 h-3.5 w-3.5" />
                                            )}
                                            {copiedKey === `prompt-${p.key}` ? 'คัดลอก Prompt แล้ว' : 'คัดลอก Prompt'}
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </Panel>

                    {/* 6 Phases */}
                    <Panel title="ขั้นตอนการทำงาน 6 Phase (แยกหน้าที่ผู้ล่า & ผู้ตรวจสอบ)">
                        <div className="grid gap-3 px-5 pb-5 md:grid-cols-2 lg:grid-cols-3">
                            {catalog.phases.map((ph) => (
                                <div key={ph.key} className="rounded-xl border border-slate-200 bg-white p-4">
                                    <div className="flex items-center gap-2">
                                        <span className="flex h-6 w-6 items-center justify-center rounded-full bg-slate-800 text-xs font-bold text-white">
                                            {ph.step}
                                        </span>
                                        <span className="text-sm font-semibold text-slate-900">{ph.title}</span>
                                    </div>
                                    <p className="mt-2 text-xs leading-relaxed text-slate-600">{ph.summary}</p>
                                    <div className="mt-2 font-mono text-[11px] text-slate-400">Output: {ph.artifact}</div>
                                </div>
                            ))}
                        </div>
                    </Panel>

                    {/* Severity Table */}
                    <Panel title="เกณฑ์ระดับความรุนแรง (Severity Calibration)">
                        <div className="overflow-x-auto px-2 pb-4">
                            <table className="min-w-full text-left text-xs">
                                <thead className="border-b border-slate-200 text-slate-500">
                                    <tr>
                                        <th className="px-3 py-2">ระดับ</th>
                                        <th className="px-3 py-2">ความหมายและเงื่อนไข</th>
                                        <th className="px-3 py-2">แนวทางปฏิบัติแนะนำ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {catalog.severities.map((s) => (
                                        <tr key={s.key} className="border-b border-slate-100 align-top">
                                            <td className="whitespace-nowrap px-3 py-2.5 font-semibold text-slate-800">{s.label}</td>
                                            <td className="px-3 py-2.5 text-slate-600">{s.meaning}</td>
                                            <td className="px-3 py-2.5 text-slate-700">{s.action}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Panel>

                    {/* Attack Classes */}
                    <Panel title="หมวดการโจมตีและจุดตรวจสอบสำคัญ (Attack Classes)">
                        <div className="grid gap-3 px-5 pb-5 md:grid-cols-2">
                            {catalog.attack_classes.map((ac) => (
                                <div key={ac.key} className="rounded-xl border border-slate-200/80 p-4 space-y-2">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="text-sm font-semibold text-slate-900">{ac.title_th}</div>
                                        <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] text-slate-600">{ac.title}</span>
                                    </div>
                                    <p className="text-xs leading-relaxed text-slate-600">{ac.summary_th}</p>
                                    <div className="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                        <strong>จุดตรวจในเว็บแอป:</strong> {ac.hospital_focus}
                                    </div>
                                    <div className="rounded-lg bg-emerald-50/70 px-3 py-2 text-xs text-emerald-900">
                                        <strong>การป้องกันบน FortiGate:</strong> {ac.fortigate_angle}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </Panel>
                </div>
            )}

            {tab === 'ai_radar' && (
                <div className="space-y-6">
                    {/* Behavioral AI-Attack Radar */}
                    <Panel
                        title="เรดาร์ตรวจจับพฤติกรรมการเจาะระบบด้วย AI (Behavioral Risk Scoring)"
                        action={
                            <span className="text-xs text-slate-500">
                                กักกันอัตโนมัติเข้า Dynamic Threat Feed เมื่อ Risk Score ≥ 80
                            </span>
                        }
                    >
                        <div className="space-y-4 px-5 pb-5">
                            <p className="text-xs leading-relaxed text-slate-600">
                                ระบบจะให้คะแนนพฤติกรรมผิดปกติแบบสะสมต่อ IP (เช่น ยิง 404 ไล่สุ่ม path, ส่ง payload เข้ารหัสหลายชั้นใน JSON,
                                ยิง 422 ซ้ำ, หรือเหยียบกับดัก Honeypot) โดยยกเว้น IP ภายในที่ Whitelist เพื่อไม่ให้กระทบผู้ใช้งานโรงพยาบาล
                            </p>

                            {behavioralRadar.length === 0 ? (
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-500">
                                    ยังไม่พบ IP ที่มีพฤติกรรมเสี่ยงสแกนหรือเจาะระบบในช่วงเวลานี้
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="min-w-full text-left text-xs">
                                        <thead className="border-b border-slate-200 text-slate-500">
                                            <tr>
                                                <th className="px-3 py-2">IP ต้นทาง</th>
                                                <th className="px-3 py-2">Risk Score</th>
                                                <th className="px-3 py-2">สัญญาณพฤติกรรม</th>
                                                <th className="px-3 py-2">เส้นทางล่าสุด</th>
                                                <th className="px-3 py-2">เวลาล่าสุด</th>
                                                <th className="px-3 py-2 text-right">จัดการ</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {behavioralRadar.map((item) => (
                                                <tr key={item.ip} className="border-b border-slate-100">
                                                    <td className="px-3 py-2.5 font-mono font-semibold text-slate-900">
                                                        {item.ip}
                                                        {item.quarantined && (
                                                            <span className="ml-2 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] text-rose-700">
                                                                Quarantined
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5 font-semibold text-rose-700">{item.score}/100</td>
                                                    <td className="px-3 py-2.5">
                                                        {Object.entries(item.signals ?? {})
                                                            .map(([k, v]) => `${k}:${v}`)
                                                            .join(' · ')}
                                                    </td>
                                                    <td className="max-w-xs truncate px-3 py-2.5 font-mono text-slate-600">
                                                        {item.last_path ?? '—'}
                                                    </td>
                                                    <td className="whitespace-nowrap px-3 py-2.5 text-slate-500">{item.last_seen_at ?? '—'}</td>
                                                    <td className="px-3 py-2.5 text-right space-x-1.5">
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="h-7 border-rose-200 bg-rose-50 text-xs text-rose-700 hover:bg-rose-100"
                                                            onClick={() =>
                                                                router.post(
                                                                    route('firewall.security-audit.block-ip'),
                                                                    { ip: item.ip },
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            + Blacklist ถาวร
                                                        </Button>
                                                        <Button
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-7 text-xs"
                                                            onClick={() =>
                                                                router.post(
                                                                    route('firewall.security-audit.clear-ip'),
                                                                    { ip: item.ip },
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            ล้างคะแนน
                                                        </Button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    </Panel>

                    {/* Dynamic FortiGate External Threat Feed + Canary Traps */}
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel title={`Dynamic FortiGate External Threat Feed (${dynamicFeedIps.length} IP)`}>
                            <div className="space-y-3 px-5 pb-5 text-xs">
                                <p className="text-slate-600">
                                    เชื่อมต่อเครื่อง FortiGate F100 ให้ดึงรายการ IP อันตรายจากเว็บแอปอัตโนมัติผ่าน External Connector โดยไม่ต้องเปิดสิทธิ์ Write API:
                                </p>
                                <div className="rounded-lg bg-slate-100 px-3 py-2 font-mono text-[11px] text-slate-800 break-all">
                                    {typeof window !== 'undefined' ? window.location.origin : ''}/api/firewall/threat-intel/external-feed.txt
                                    {externalFeedTokenConfigured ? '?token=<THREAT_INTEL_EXTERNAL_FEED_TOKEN>' : ' (เฉพาะ LAN/FortiGate)'}
                                </div>
                                <div className="relative">
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        className="absolute right-2 top-2 h-7 text-xs"
                                        onClick={() =>
                                            copyText(
                                                'fortigate-ext-feed',
                                                `config system external-resource\n    edit "SMH_AI_Threat_Feed"\n        set type address\n        set resource "${typeof window !== 'undefined' ? window.location.origin : ''}/api/firewall/threat-intel/external-feed.txt"\n        set refresh-rate 5\n    next\nend`,
                                            )
                                        }
                                    >
                                        {copiedKey === 'fortigate-ext-feed' ? <Check className="mr-1 h-3 w-3" /> : <Copy className="mr-1 h-3 w-3" />}
                                        {copiedKey === 'fortigate-ext-feed' ? 'คัดลอกแล้ว' : 'คัดลอก CLI'}
                                    </Button>
                                    <pre className="overflow-x-auto rounded-xl bg-slate-950 p-3 pr-24 text-[11px] text-emerald-300">
{`config system external-resource
    edit "SMH_AI_Threat_Feed"
        set type address
        set resource "${typeof window !== 'undefined' ? window.location.origin : ''}/api/firewall/threat-intel/external-feed.txt"
        set refresh-rate 5
    next
end`}
                                    </pre>
                                </div>
                            </div>
                        </Panel>

                        <Panel title="กับดักล่อ AI / Scanner (Deception Canary Traps — 0% False Positive)">
                            <div className="space-y-3 px-5 pb-5 text-xs">
                                <p className="text-slate-600">
                                    เส้นทางลวงเหล่านี้ไม่มีอยู่จริงในเมนูเว็บแอป ผู้ใช้โรงพยาบาลไม่มีทางเข้าถึง หาก AI Agent หรือ Scanner เรียกเข้ามาจะบวก Risk Score +60 ทันทีและคืนค่า 404 ปกติ:
                                </p>
                                <div className="flex flex-wrap gap-1.5">
                                    {['/backup.sql', '/db_backup.sql', '/swagger.json', '/v2/api-docs', '/api/v1/debug/users', '/actuator/env', '/phpinfo.php', '/admin-backup.zip'].map(
                                        (path) => (
                                            <span key={path} className="rounded bg-slate-100 px-2 py-1 font-mono text-[11px] text-slate-700">
                                                {path}
                                            </span>
                                        ),
                                    )}
                                </div>
                            </div>
                        </Panel>
                    </div>

                    {/* Software & FortiOS Inventory (CybersRMUTL style) */}
                    {softwareInventory && (
                        <Panel
                            title="คลังเวอร์ชันซอฟต์แวร์ &amp; FortiOS (เทียบมาตรฐาน CybersRMUTL / CVSS)"
                            action={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => handleRunScan(false)}
                                    disabled={scanning}
                                    className="h-7 border-emerald-200 bg-emerald-50 text-xs text-emerald-800 hover:bg-emerald-100"
                                >
                                    <RefreshCw className={cn('mr-1 h-3.5 w-3.5', scanning && 'animate-spin')} />
                                    {scanning ? 'กำลังตรวจ…' : 'ตรวจสอบ CVE & ระบบใหม่'}
                                </Button>
                            }
                        >
                            <div className="grid gap-3 px-5 pb-5 text-xs sm:grid-cols-2 lg:grid-cols-4">
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div className="text-slate-500">PHP Runtime</div>
                                    <div className="mt-1 font-mono text-sm font-semibold text-slate-900">{softwareInventory.php_version}</div>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div className="text-slate-500">Laravel / DomPDF</div>
                                    <div className="mt-1 font-mono text-sm font-semibold text-slate-900">
                                        {softwareInventory.laravel_version ?? '—'} · {softwareInventory.dompdf_version ?? '—'}
                                    </div>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div className="text-slate-500">React / Vite / Alpine</div>
                                    <div className="mt-1 font-mono text-sm font-semibold text-slate-900">
                                        {softwareInventory.react_version ?? '—'} · {softwareInventory.vite_version ?? '—'} ·{' '}
                                        {softwareInventory.alpine_version ?? '—'}
                                    </div>
                                </div>
                                <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <div className="text-slate-500">FortiGate FortiOS</div>
                                    <div className="mt-1 font-mono text-sm font-semibold text-slate-900">
                                        {softwareInventory.fortigate?.version
                                            ? `${softwareInventory.fortigate.model ?? 'F100'} ${softwareInventory.fortigate.version}`
                                            : 'รอข้อมูล Poll'}
                                    </div>
                                </div>
                            </div>
                        </Panel>
                    )}
                </div>
            )}

            {tab === 'runs' && (
                <Panel
                    title="ประวัติการตรวจสอบความปลอดภัย"
                    action={
                        <Button
                            size="sm"
                            onClick={() => handleRunScan(false)}
                            disabled={scanning}
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            <RefreshCw className={cn('mr-1.5 h-3.5 w-3.5', scanning && 'animate-spin')} />
                            {scanning ? 'กำลังตรวจ…' : 'กดตรวจสอบรอบใหม่'}
                        </Button>
                    }
                >
                    <div className="overflow-x-auto px-2 pb-4">
                        <table className="min-w-full text-left text-sm">
                            <thead className="border-b border-slate-200 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-3 py-2">รอบ</th>
                                    <th className="px-3 py-2">โหมด / ช่องทาง</th>
                                    <th className="px-3 py-2">แหล่งที่มา / อ้างอิง</th>
                                    <th className="px-3 py-2">สรุปผล</th>
                                    <th className="px-3 py-2">ผู้สั่งตรวจ</th>
                                    <th className="px-3 py-2">เวลาเสร็จสิ้น</th>
                                    <th className="px-3 py-2 text-right">ดูผล</th>
                                </tr>
                            </thead>
                            <tbody>
                                {runs.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="px-3 py-8 text-center text-slate-500">
                                            ยังไม่มีประวัติการตรวจ
                                        </td>
                                    </tr>
                                )}
                                {runs.map((r) => (
                                    <tr key={r.id} className="border-b border-slate-100">
                                        <td className="px-3 py-2.5 font-mono text-xs font-semibold">#{r.id}</td>
                                        <td className="px-3 py-2.5 text-xs">
                                            <span className="font-medium text-slate-800">{r.mode}</span> · {r.triggered_channel}
                                        </td>
                                        <td className="max-w-xs truncate px-3 py-2.5 font-mono text-xs text-slate-500">{r.source_ref ?? '—'}</td>
                                        <td className="px-3 py-2.5 text-xs text-slate-700">
                                            ทั้งหมด {r.summary.total ?? 0} · Crit {r.summary.critical ?? 0} · High {r.summary.high ?? 0} · Med{' '}
                                            {r.summary.medium ?? 0}
                                        </td>
                                        <td className="px-3 py-2.5 text-xs text-slate-600">{r.triggered_by ?? '—'}</td>
                                        <td className="whitespace-nowrap px-3 py-2.5 text-xs text-slate-500">{r.finished_at ?? '—'}</td>
                                        <td className="px-3 py-2.5 text-right">
                                            <Button
                                                size="sm"
                                                variant={activeRun?.id === r.id ? 'default' : 'outline'}
                                                onClick={() => {
                                                    router.get(route('firewall.security-audit'), { run_id: r.id });
                                                    setTab('findings');
                                                }}
                                            >
                                                {activeRun?.id === r.id ? 'กำลังดูอยู่' : 'เปิดดู'}
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Panel>
            )}

            {/* Import Modal */}
            <Dialog open={importOpen} onOpenChange={setImportOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>นำเข้า findings.json จาก Cloudflare Security Audit Skill</DialogTitle>
                    </DialogHeader>

                    <div className="space-y-4">
                        {localSkillOutputs.length > 0 && (
                            <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                                <div className="flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                                    <Code2 className="h-4 w-4" />
                                    พบไฟล์ผลลัพธ์ของ Skill บนเครื่องนี้ (ดึงเข้าเว็บได้ทันที):
                                </div>
                                <div className="max-h-36 space-y-1.5 overflow-y-auto">
                                    {localSkillOutputs.map((item) => (
                                        <div
                                            key={item.relative_path}
                                            className="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs"
                                        >
                                            <div>
                                                <div className="font-mono font-medium text-slate-800">{item.relative_path}</div>
                                                <div className="text-[11px] text-slate-500">
                                                    อัปเดต {item.updated_at} · {(item.size_bytes / 1024).toFixed(1)} KB
                                                </div>
                                            </div>
                                            <Button size="sm" variant="outline" onClick={() => importLocalSkill(item.relative_path)}>
                                                นำเข้าไฟล์นี้
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        <form onSubmit={submitImport} className="space-y-3">
                            <div>
                                <label className="mb-1 block text-xs font-medium text-slate-700">อัปโหลดไฟล์ findings.json</label>
                                <input
                                    type="file"
                                    accept=".json,application/json"
                                    className="block w-full rounded-lg border border-slate-200 p-2 text-xs"
                                    onChange={(e) => importForm.setData('json_file', e.target.files?.[0] ?? null)}
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-xs font-medium text-slate-700">หรือวางข้อความ JSON จาก findings.json</label>
                                <textarea
                                    rows={7}
                                    className="w-full rounded-lg border border-slate-200 p-2.5 font-mono text-xs"
                                    placeholder='[{"verdict":"confirmed","fingerprint":"...","title":"...","description":"..."}]'
                                    value={importForm.data.json_text}
                                    onChange={(e) => importForm.setData('json_text', e.target.value)}
                                />
                            </div>
                            <div className="flex justify-end gap-2">
                                <Button type="button" variant="outline" onClick={() => setImportOpen(false)}>
                                    ยกเลิก
                                </Button>
                                <Button type="submit" disabled={importForm.processing}>
                                    {importForm.processing ? 'กำลังนำเข้า…' : 'นำเข้าและสร้างกฎ'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </DialogContent>
            </Dialog>
        </QualityPage>
    );
}
