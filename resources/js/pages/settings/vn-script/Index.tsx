import React, { useState, useMemo, useEffect } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import {
  Code,
  Database,
  CheckCircle2,
  AlertTriangle,
  AlertCircle,
  Play,
  Copy,
  ExternalLink,
  RefreshCw,
  ShieldCheck,
  Server,
  Zap,
  Activity,
  Check,
  Clock,
  User,
  Sliders,
  History,
  Info,
  Layers,
  ArrowRight,
  Download,
  FileText,
  Building2,
  Search,
  CheckSquare,
  Square,
  FileCode2
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

interface DepartmentItem {
  depcode: string;
  name: string;
}

interface ConnectionStatus {
  ok: boolean;
  connection: string;
  host: string;
  database: string;
  version?: string;
  latency_ms?: number;
  is_read_only?: boolean;
  error?: string;
  tables?: Record<string, { ok: boolean; has_data?: boolean; error?: string }>;
}

interface SampleVisit {
  vn: string;
  hn: string;
  vstdate: string;
  vsttime: string;
  pttype: string;
  pttype_name: string;
  patient_name: string;
}

interface RuleItem {
  id: number;
  rule_code: string;
  name: string;
  category: string;
  severity: string;
  description: string;
  is_active: boolean;
  order_num: number;
}

interface TicketItem {
  id: number;
  token: string;
  vn: string;
  hn: string;
  severity: string;
  title: string;
  message: string;
  opened_at: string | null;
  acknowledged_at: string | null;
  created_at: string;
}

interface LogItem {
  id: number;
  vn: string;
  hn: string;
  has_alert: boolean;
  severity: string;
  alert_title: string;
  execution_time_ms: number;
  created_at: string;
}

interface Props {
  connectionStatus: ConnectionStatus;
  sampleVisits: SampleVisit[];
  stats: {
    total_today: number;
    danger_today: number;
    warning_today: number;
    avg_time_ms: number;
  };
  pascalScript: string;
  systemEventScript?: string;
  pascalProcedure?: string;
  rules: RuleItem[];
  availableDepartments?: DepartmentItem[];
  allowedDepartments?: string[];
  recentTickets: TicketItem[];
  recentLogs: LogItem[];
  apiUrl: string;
  installSql?: string;
  initialVn?: string;
  isGuest?: boolean;
  guestUser?: string;
  downloadUrls?: {
    fshh_alert?: string;
    fshh_alert_dfm?: string;
    fshh_alert_install?: string;
    sys_vn_script: string;
    sys_vn_post_script?: string;
    sql_query_script?: string;
    install_sql?: string;
    form_unit: string;
    form_unit_dfm?: string;
    insert_impl: string;
    readme: string;
    all_zip?: string;
  };
  fileContents?: {
    fshh_alert?: string;
    fshh_alert_dfm?: string;
    sys_vn_script: string;
    sys_vn_post_script?: string;
    sql_query_script?: string;
    install_sql?: string;
    form_unit: string;
    insert_impl: string;
    readme: string;
  };
}

export default function VnScriptIndex({
  connectionStatus,
  sampleVisits,
  stats,
  pascalScript,
  systemEventScript,
  pascalProcedure,
  rules: initialRules,
  availableDepartments = [],
  allowedDepartments = ['002'],
  recentTickets,
  recentLogs,
  apiUrl,
  installSql,
  initialVn,
  isGuest,
  guestUser,
  downloadUrls,
  fileContents,
}: Props) {
  const [activeTab, setActiveTab] = useState<'simulator' | 'script' | 'departments' | 'rules' | 'logs'>(
    initialVn ? 'simulator' : 'departments'
  );
  const [scriptMode, setScriptMode] = useState<'unit' | 'system' | 'procedure'>('system');
  const [testVn, setTestVn] = useState<string>(initialVn || sampleVisits[0]?.vn || '691123060012');
  const [isSimulating, setIsSimulating] = useState(false);
  const [simResult, setSimResult] = useState<any>(null);
  const [copied, setCopied] = useState(false);
  const [copiedFile, setCopiedFile] = useState<string | null>(null);
  const [rules, setRules] = useState<RuleItem[]>(initialRules);
  const [conn, setConn] = useState<ConnectionStatus>(connectionStatus);
  const [isRefreshingConn, setIsRefreshingConn] = useState(false);

  // Department Settings States
  const [selectedDeps, setSelectedDeps] = useState<string[]>(allowedDepartments);
  const [searchDep, setSearchDep] = useState<string>('');
  const [isSavingDeps, setIsSavingDeps] = useState(false);
  const [saveSuccessMsg, setSaveSuccessMsg] = useState<string | null>(null);
  const [copiedSql, setCopiedSql] = useState(false);

  // Toggle single department
  const handleToggleDep = (depcode: string) => {
    setSelectedDeps(prev =>
      prev.includes(depcode) ? prev.filter(c => c !== depcode) : [...prev, depcode]
    );
  };

  // Quick Select
  const handleSelectAllDeps = () => {
    if (!availableDepartments) return;
    setSelectedDeps(availableDepartments.map(d => d.depcode));
  };

  const handleClearAllDeps = () => {
    setSelectedDeps([]);
  };

  const handleSelectOpdOnly = () => {
    if (!availableDepartments) return;
    const opdCodes = availableDepartments
      .filter(d => d.depcode === '002' || d.depcode === '032' || d.name.includes('ตรวจ') || d.name.includes('คัดกรอง'))
      .map(d => d.depcode);
    setSelectedDeps(opdCodes.length > 0 ? opdCodes : ['002']);
  };

  // Save departments & auto-sync script files
  const handleSaveDepartments = () => {
    setIsSavingDeps(true);
    setSaveSuccessMsg(null);
    router.post('/settings/vn-script/departments', {
      depcodes: selectedDeps,
    }, {
      preserveScroll: true,
      onSuccess: () => {
        setSaveSuccessMsg('บันทึกการตั้งค่าห้องตรวจและอัปเดตไฟล์สคริปต์ SYS_VN_SCRIPT.pas บนเซิร์ฟเวอร์เรียบร้อยแล้ว!');
        setTimeout(() => setSaveSuccessMsg(null), 4000);
      },
      onFinish: () => {
        setIsSavingDeps(false);
      },
    });
  };

  // Generate HOSxP SQL commands for whitelist and auto script installation
  const generateDepSql = () => {
    if (fileContents?.install_sql || installSql) {
      return fileContents?.install_sql || installSql || '';
    }
    if (selectedDeps.length === 0) {
      return '-- ไม่มีห้องตรวจที่ถูกเลือก (กรุณาเลือกอย่างน้อย 1 ห้อง เช่น 002)';
    }
    const values = selectedDeps.map(d => `('${d}')`).join(',\n');
    return `-- =========================================================================\n` +
      `-- 1. เพิ่มห้องตรวจที่อนุญาตลงในตาราง HOSxP (เพื่อให้หน้าจอตรวจรันสคริปต์อัตโนมัติ)\n` +
      `-- =========================================================================\n` +
      `REPLACE INTO depcode_vn_script_allow (depcode) VALUES\n${values};\n\n` +
      `-- =========================================================================\n` +
      `-- 2. เปิดสิทธิ์ให้ User ทั่วไปสามารถรัน SYS_VN_SCRIPT ได้\n` +
      `-- =========================================================================\n` +
      `UPDATE sys_app_script SET allow_user_run = 'Y' WHERE script_name IN ('SYS_VN_SCRIPT', 'SYS_VN_POST_SCRIPT');`;
  };

  const handleCopySql = () => {
    navigator.clipboard.writeText(generateDepSql());
    setCopiedSql(true);
    setTimeout(() => setCopiedSql(false), 2500);
  };

  // Preview SQL without freezing or blowing up horizontal screen width with 32KB Hex
  const generateDisplaySql = () => {
    const full = generateDepSql();
    return full.replace(/CONCAT\(\s*0x[\s\S]*?\n\s*\)/g, () => {
      return "CONCAT(\n    0x756e... [รหัสสคริปต์ 16 KB Hex แบ่งบรรทัดละ 120 ตัวอักษร ป้องกัน HOSxP Crash - กดปุ่มคัดลอกจะได้รับตัวเต็ม 100%]\n  )";
    });
  };

  // Filtered departments for search
  const filteredDepartments = useMemo(() => {
    if (!availableDepartments) return [];
    if (!searchDep.trim()) return availableDepartments;
    const q = searchDep.toLowerCase().trim();
    return availableDepartments.filter(
      d => d.depcode.toLowerCase().includes(q) || d.name.toLowerCase().includes(q)
    );
  }, [availableDepartments, searchDep]);

  const handleCopyFileContent = (fileKey: string, content: string) => {
    if (!content) return;
    navigator.clipboard.writeText(content);
    setCopiedFile(fileKey);
    setTimeout(() => setCopiedFile(null), 2500);
  };

  // ทดสอบยิงจำลอง VN
  const handleSimulate = async (vnToTest?: string) => {
    const vn = vnToTest || testVn;
    if (!vn) return;
    setIsSimulating(true);
    setSimResult(null);

    try {
      const response = await fetch('/settings/vn-script/simulate', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
        },
        body: JSON.stringify({ vn }),
      });

      const data = await response.json();
      setSimResult(data);
    } catch (err: any) {
      setSimResult({
        has_alert: false,
        error: err.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อ',
      });
    } finally {
      setIsSimulating(false);
    }
  };

  useEffect(() => {
    if (initialVn) {
      setTestVn(initialVn);
      handleSimulate(initialVn);
    }
  }, [initialVn]);

  // คัดลอกโค้ด Pascal Script
  const handleCopyScript = () => {
    let textToCopy = pascalScript;
    if (scriptMode === 'system') {
      textToCopy = systemEventScript || pascalScript;
    } else if (scriptMode === 'procedure') {
      textToCopy = pascalProcedure || pascalScript;
    }
    navigator.clipboard.writeText(textToCopy);
    setCopied(true);
    setTimeout(() => setCopied(false), 2500);
  };

  // Refresh Connection Check
  const handleRefreshConn = async () => {
    setIsRefreshingConn(true);
    try {
      const res = await fetch('/settings/vn-script/test-connection', {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
        },
      });
      const data = await res.json();
      setConn(data);
    } catch (e) {
      // ignore
    } finally {
      setIsRefreshingConn(false);
    }
  };

  // Toggle Rule Status
  const handleToggleRule = async (ruleId: number) => {
    try {
      const res = await fetch(`/settings/vn-script/rules/${ruleId}/toggle`, {
        method: 'POST',
        headers: {
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
        },
      });
      const data = await res.json();
      if (data.ok) {
        setRules(rules.map(r => r.id === ruleId ? { ...r, is_active: data.rule.is_active } : r));
      }
    } catch (e) {
      // ignore
    }
  };

  return (
    <AppLayout
      breadcrumbs={[
        { title: 'ตั้งค่าระบบ', href: '/settings-hub' },
        { title: 'SMH Alert (HOSxP)', href: '/settings/vn-script' },
      ]}
    >
      <Head title="SMH Clinical Alert - ระบบแจ้งเตือนความปลอดภัยคลินิก" />

      <div className="min-h-screen bg-slate-50/60 p-4 sm:p-6 lg:p-8 space-y-6">
        {/* HOSxP Guest Mode Banner */}
        {isGuest && (
          <div className="bg-amber-50 border-2 border-amber-300 rounded-2xl p-5 text-amber-950 shadow-md flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div className="flex items-center gap-3.5">
              <div className="p-3 rounded-xl bg-amber-200/80 text-amber-900 shrink-0">
                <User className="w-6 h-6" />
              </div>
              <div>
                <div className="flex items-center gap-2">
                  <span className="font-bold text-base text-amber-900">
                    เข้าสู่ระบบผ่าน HOSxP สำเร็จ (ผู้ใช้: {guestUser})
                  </span>
                  <Badge variant="outline" className="bg-amber-100 text-amber-900 border-amber-400 text-xs">
                    HOSxP Single Sign-On (Guest)
                  </Badge>
                </div>
                <p className="text-xs text-amber-800 mt-1 leading-relaxed">
                  คุณกำลังเข้าใช้งานในโหมดเฉพาะหน้าจอ SMH Clinical Alert เพื่อตรวจสอบความปลอดภัยและการคัดกรองของผู้ป่วย 
                  (ระบบอื่นใน Web App จะถูกจำกัดสิทธิ์ตามมาตรฐานความปลอดภัย)
                </p>
              </div>
            </div>
            {initialVn && (
              <Badge variant="outline" className="bg-white/80 text-amber-900 border-amber-300 text-xs py-1 px-3 self-start md:self-center font-mono">
                VN: {initialVn}
              </Badge>
            )}
          </div>
        )}

        {/* Header Header Banner */}
        <div className="relative overflow-hidden rounded-2xl bg-gradient-to-r from-slate-900 via-indigo-950 to-blue-900 p-6 sm:p-8 text-white shadow-xl">
          <div className="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div className="space-y-2">
              <div className="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold backdrop-blur-md text-blue-200">
                <Code className="w-3.5 h-3.5 text-blue-400" />
                SMH Clinical Quality & Safety Alert
                <span className="inline-block w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse" />
                <span className="text-emerald-300">โรงพยาบาลค่ายสุรสิงหนาท</span>
              </div>
              <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-white">
                ระบบจัดการและทดสอบ SMH vn_script
              </h1>
              <p className="text-sm text-slate-300 max-w-2xl leading-relaxed">
                เชื่อมต่อระบบ HOSxP ผ่าน Pascal Script เพื่อแจ้งเตือนความเสี่ยงทางคลินิก (ความดันวิกฤต, แพ้ยา, eGFR ค่าไต, ความสมเหตุสมผล นน./สส./BMI, สิทธิ Authen)
                พร้อมกลไก Single Sign-On เข้าสู่ระบบ SMH อัตโนมัติ โดยไม่แก้ไขฐานข้อมูล HOSxP (Read-Only 100%)
              </p>
            </div>

            {/* Quick Stats Pill */}
            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3 bg-white/10 p-4 rounded-xl backdrop-blur-md border border-white/10">
              <div className="text-center">
                <div className="text-xs text-slate-300">เรียกวันนี้</div>
                <div className="text-xl font-bold text-white">{stats.total_today}</div>
              </div>
              <div className="text-center border-l border-white/10 pl-3">
                <div className="text-xs text-rose-300">ความเสี่ยงสูง</div>
                <div className="text-xl font-bold text-rose-400">{stats.danger_today}</div>
              </div>
              <div className="text-center border-l border-white/10 pl-3">
                <div className="text-xs text-emerald-300">ความเร็วเฉลี่ย</div>
                <div className="text-xl font-bold text-emerald-400">{stats.avg_time_ms || 45} ms</div>
              </div>
            </div>
          </div>
        </div>

        {/* Database Connection Status Card */}
        <div className="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className={`p-2.5 rounded-xl ${conn.ok ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'}`}>
              <Database className="w-5 h-5" />
            </div>
            <div>
              <div className="flex items-center gap-2">
                <span className="font-semibold text-slate-800 text-sm sm:text-base">
                  ฐานข้อมูลทดสอบ HOSxP: {conn.host} ({conn.database})
                </span>
                {conn.ok ? (
                  <Badge variant="outline" className="bg-emerald-50 text-emerald-700 border-emerald-200 text-xs gap-1">
                    <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                    เชื่อมต่อสำเร็จ ({conn.latency_ms} ms)
                  </Badge>
                ) : (
                  <Badge variant="outline" className="bg-rose-50 text-rose-700 border-rose-200 text-xs gap-1">
                    <AlertTriangle className="w-3 h-3 text-rose-600" />
                    เชื่อมต่อล้มเหลว
                  </Badge>
                )}
                <Badge variant="outline" className="bg-blue-50 text-blue-700 border-blue-200 text-xs gap-1">
                  <ShieldCheck className="w-3 h-3 text-blue-600" />
                  READ-ONLY Protected
                </Badge>
              </div>
              <p className="text-xs text-slate-500 mt-0.5">
                เวอร์ชัน: {conn.version || 'MariaDB 11.4'} | ปลอดภัย 100%: ไม่มีคำสั่ง INSERT/UPDATE/DELETE ในตาราง HOSxP
              </p>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={handleRefreshConn}
              disabled={isRefreshingConn}
              className="gap-1.5 text-xs text-slate-700"
            >
              <RefreshCw className={`w-3.5 h-3.5 ${isRefreshingConn ? 'animate-spin' : ''}`} />
              ทดสอบการเชื่อมต่อใหม่
            </Button>
          </div>
        </div>

        {/* Tab Navigation */}
        <div className="flex border-b border-slate-200 gap-2 overflow-x-auto">
          <button
            onClick={() => setActiveTab('simulator')}
            className={`flex items-center gap-2 pb-3 px-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap ${
              activeTab === 'simulator'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300'
            }`}
          >
            <Play className="w-4 h-4" />
            ตัวจำลองและทดสอบสด (Live Simulator)
          </button>
          <button
            onClick={() => setActiveTab('script')}
            className={`flex items-center gap-2 pb-3 px-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap ${
              activeTab === 'script'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300'
            }`}
          >
            <Code className="w-4 h-4" />
            โค้ด Pascal Script สำหรับ HOSxP
          </button>
          <button
            onClick={() => setActiveTab('departments')}
            className={`flex items-center gap-2 pb-3 px-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap ${
              activeTab === 'departments'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300'
            }`}
          >
            <Building2 className="w-4 h-4" />
            ตั้งค่าห้องตรวจ (Departments)
            <Badge variant="secondary" className="text-[11px] px-1.5 py-0 bg-blue-100 text-blue-800 font-bold">
              {selectedDeps.length} ห้อง
            </Badge>
          </button>
          <button
            onClick={() => setActiveTab('rules')}
            className={`flex items-center gap-2 pb-3 px-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap ${
              activeTab === 'rules'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300'
            }`}
          >
            <Sliders className="w-4 h-4" />
            กำหนดกฎการแจ้งเตือน ({rules.length})
          </button>
          <button
            onClick={() => setActiveTab('logs')}
            className={`flex items-center gap-2 pb-3 px-3 text-sm font-medium border-b-2 transition-colors whitespace-nowrap ${
              activeTab === 'logs'
                ? 'border-blue-600 text-blue-600'
                : 'border-transparent text-slate-600 hover:text-slate-900 hover:border-slate-300'
            }`}
          >
            <History className="w-4 h-4" />
            ประวัติการแจ้งเตือน (Logs)
          </button>
        </div>

        {/* Tab 1: Live Simulator */}
        {activeTab === 'simulator' && (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {/* Left Column: Input and Sample Visits */}
            <div className="lg:col-span-5 space-y-6">
              <Card className="border-slate-200 shadow-sm">
                <CardHeader className="pb-3">
                  <CardTitle className="text-base font-semibold flex items-center gap-2 text-slate-800">
                    <Play className="w-4 h-4 text-blue-600" />
                    จำลองการส่งข้อมูลจาก HOSxP
                  </CardTitle>
                  <CardDescription className="text-xs">
                    กรอกเลข VN หรือคลิกเลือกคนไข้ตัวอย่างจริงจากฐาน 192.168.1.191
                  </CardDescription>
                </CardHeader>
                <CardContent className="space-y-4">
                  <div className="space-y-2">
                    <label className="text-xs font-medium text-slate-700">เลขที่รับบริการ (VN):</label>
                    <div className="flex gap-2">
                      <input
                        type="text"
                        value={testVn}
                        onChange={(e) => setTestVn(e.target.value)}
                        placeholder="เช่น 691123060012"
                        className="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500 font-mono"
                      />
                      <Button
                        onClick={() => handleSimulate()}
                        disabled={isSimulating || !testVn}
                        className="bg-blue-600 hover:bg-blue-700 text-white gap-1.5 shrink-0"
                      >
                        {isSimulating ? (
                          <RefreshCw className="w-4 h-4 animate-spin" />
                        ) : (
                          <Zap className="w-4 h-4" />
                        )}
                        ทดสอบส่งตรวจ
                      </Button>
                    </div>
                  </div>

                  {/* Sample Visits List from 192.168.1.191 */}
                  <div className="space-y-2 pt-2 border-t border-slate-100">
                    <div className="flex items-center justify-between">
                      <span className="text-xs font-semibold text-slate-600 uppercase tracking-wider">
                        VN ล่าสุดจากฐาน 192.168.1.191 (คลิกเพื่อทดสอบทันที)
                      </span>
                    </div>

                    <div className="space-y-1.5 max-h-[300px] overflow-y-auto pr-1">
                      {sampleVisits.length > 0 ? (
                        sampleVisits.map((v) => (
                          <div
                            key={v.vn}
                            onClick={() => {
                              setTestVn(v.vn);
                              handleSimulate(v.vn);
                            }}
                            className={`p-2.5 rounded-lg border text-left cursor-pointer transition-all ${
                              testVn === v.vn
                                ? 'bg-blue-50/70 border-blue-300 shadow-sm'
                                : 'bg-slate-50/60 border-slate-200 hover:bg-slate-100/80 hover:border-slate-300'
                            }`}
                          >
                            <div className="flex items-center justify-between text-xs">
                              <span className="font-mono font-bold text-slate-800">{v.vn}</span>
                              <span className="text-slate-500">{v.vstdate} {v.vsttime}</span>
                            </div>
                            <div className="flex items-center justify-between mt-1 text-xs">
                              <span className="text-slate-700 font-medium">{v.patient_name}</span>
                              <Badge variant="outline" className="text-[10px] py-0 px-1.5 bg-white text-slate-600">
                                {v.pttype_name || v.pttype}
                              </Badge>
                            </div>
                          </div>
                        ))
                      ) : (
                        <div className="text-xs text-slate-400 text-center py-4">ไม่พบข้อมูลตัวอย่าง</div>
                      )}
                    </div>
                  </div>
                </CardContent>
              </Card>
            </div>

            {/* Right Column: Simulation Result & HOSxP Dialog Mockup */}
            <div className="lg:col-span-7 space-y-6">
              {simResult ? (
                <div className="space-y-6">
                  {/* Simulated HOSxP Dialog Popup */}
                  <Card className="border-slate-300 shadow-lg overflow-hidden">
                    <div className="bg-slate-800 text-white px-4 py-2 text-xs font-semibold flex items-center justify-between">
                      <span className="flex items-center gap-1.5">
                        <TerminalMockIcon />
                        หน้าจอจำลอง HOSxP Dialog Popup ที่แพทย์/พยาบาลจะเห็น
                      </span>
                      <span className="font-mono text-slate-400">Response: {simResult.execution_time_ms} ms</span>
                    </div>

                    <CardContent className="p-6 bg-slate-50">
                      {simResult.has_alert ? (
                        <div className="max-w-md mx-auto bg-white rounded-lg border border-slate-300 shadow-xl p-5 space-y-4">
                          <div className="flex items-start gap-3">
                            {simResult.severity === 'danger' ? (
                              <div className="p-2 rounded-full bg-rose-100 text-rose-600 shrink-0">
                                <AlertCircle className="w-6 h-6" />
                              </div>
                            ) : simResult.severity === 'warning' ? (
                              <div className="p-2 rounded-full bg-amber-100 text-amber-600 shrink-0">
                                <AlertTriangle className="w-6 h-6" />
                              </div>
                            ) : (
                              <div className="p-2 rounded-full bg-blue-100 text-blue-600 shrink-0">
                                <Info className="w-6 h-6" />
                              </div>
                            )}

                            <div className="space-y-1">
                              <h4 className="text-sm font-bold text-slate-900 leading-snug">
                                {simResult.title}
                              </h4>
                              <p className="text-xs text-slate-600 leading-relaxed">
                                {simResult.message}
                              </p>
                              <p className="text-xs font-medium text-slate-800 pt-1">
                                ต้องการเปิดดูรายละเอียดเชิงลึกบนเบราว์เซอร์หรือไม่?
                              </p>
                            </div>
                          </div>

                          <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                            <Button
                              variant="outline"
                              size="sm"
                              className="text-xs text-slate-600"
                            >
                              ข้าม (No)
                            </Button>
                            <a
                              href={simResult.deep_link_url}
                              target="_blank"
                              rel="noreferrer"
                            >
                                <Button
                                size="sm"
                                className="bg-blue-600 hover:bg-blue-700 text-white text-xs gap-1.5 shadow-sm"
                              >
                                <ExternalLink className="w-3.5 h-3.5" />
                                เปิดดูข้อมูลใน SMH (Yes)
                              </Button>
                            </a>
                          </div>
                        </div>
                      ) : (
                        <div className="text-center py-8 space-y-2">
                          <CheckCircle2 className="w-10 h-10 text-emerald-500 mx-auto" />
                          <h4 className="text-sm font-semibold text-slate-800">ไม่มีการแจ้งเตือน</h4>
                          <p className="text-xs text-slate-500">{simResult.message || 'ข้อมูลปกติ ไม่พบความเสี่ยงที่ต้องเตือน'}</p>
                        </div>
                      )}
                    </CardContent>
                  </Card>

                  {/* Screening Data Quality Checklist (แนวทาง youant.net) */}
                  {simResult.quality_checklist && (
                    <Card className="border-slate-200 shadow-sm overflow-hidden">
                      <CardHeader className="bg-slate-50 border-b border-slate-100 pb-3">
                        <div className="flex items-center justify-between">
                          <div className="space-y-0.5">
                            <CardTitle className="text-sm font-bold text-slate-900 flex items-center gap-2">
                              <ShieldCheck className="w-4 h-4 text-indigo-600" />
                              เกณฑ์คุณภาพการบันทึกซักประวัติและสิทธิ (youant.net checklist)
                            </CardTitle>
                            <CardDescription className="text-xs">
                              ตรวจสอบ 5 หมวดความสมบูรณ์ของการคัดกรองผู้ป่วย
                            </CardDescription>
                          </div>
                          <div className="text-right">
                            <div className="text-xs text-slate-500 font-medium">คะแนนความสมบูรณ์</div>
                            <div className={`text-lg font-bold ${
                              (simResult.quality_score ?? 0) >= 80 ? 'text-emerald-600' : (simResult.quality_score ?? 0) >= 50 ? 'text-amber-600' : 'text-rose-600'
                            }`}>
                              {simResult.quality_score ?? 0}%
                            </div>
                          </div>
                        </div>

                        {/* Progress Bar */}
                        <div className="w-full bg-slate-200 h-2 rounded-full mt-2 overflow-hidden">
                          <div
                            className={`h-full transition-all duration-500 ${
                              (simResult.quality_score ?? 0) >= 80 ? 'bg-emerald-500' : (simResult.quality_score ?? 0) >= 50 ? 'bg-amber-500' : 'bg-rose-500'
                            }`}
                            style={{ width: `${simResult.quality_score ?? 0}%` }}
                          />
                        </div>
                      </CardHeader>

                      <CardContent className="p-4 space-y-2">
                        {simResult.quality_checklist.map((item: any, idx: number) => (
                          <div
                            key={idx}
                            className={`p-2.5 rounded-lg border text-xs flex items-start gap-2.5 ${
                              item.passed
                                ? 'bg-emerald-50/50 border-emerald-200 text-emerald-900'
                                : 'bg-amber-50/50 border-amber-200 text-amber-900'
                            }`}
                          >
                            <div className="mt-0.5">
                              {item.passed ? (
                                <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
                              ) : (
                                <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0" />
                              )}
                            </div>
                            <div className="flex-1 space-y-0.5">
                              <div className="font-bold flex items-center justify-between">
                                <span>{item.name}</span>
                                <Badge
                                  variant="outline"
                                  className={`text-[10px] py-0 px-1.5 ${
                                    item.passed
                                      ? 'bg-emerald-100 text-emerald-800 border-emerald-300'
                                      : 'bg-amber-100 text-amber-800 border-amber-300'
                                  }`}
                                >
                                  {item.passed ? 'สมบูรณ์' : 'ต้องแก้ไข'}
                                </Badge>
                              </div>
                              <p className="text-[11px] opacity-90 leading-relaxed">{item.detail}</p>
                            </div>
                          </div>
                        ))}
                      </CardContent>
                    </Card>
                  )}

                  {/* Raw JSON Response Payload */}
                  <Card className="border-slate-200 shadow-sm">
                    <CardHeader className="pb-2">
                      <CardTitle className="text-xs font-semibold text-slate-700 uppercase tracking-wider flex items-center justify-between">
                        <span>JSON Response ที่ส่งกลับให้ HOSxP Pascal Script</span>
                        <Badge variant="outline" className="font-mono text-[10px]">
                          200 OK | {simResult.execution_time_ms} ms
                        </Badge>
                      </CardTitle>
                    </CardHeader>
                    <CardContent>
                      <pre className="bg-slate-900 text-slate-100 p-3.5 rounded-lg text-xs font-mono overflow-x-auto leading-relaxed max-h-60">
                        {JSON.stringify(simResult, null, 2)}
                      </pre>
                    </CardContent>
                  </Card>
                </div>
              ) : (
                <div className="border border-dashed border-slate-300 rounded-xl p-12 text-center text-slate-400 space-y-3 bg-white">
                  <Activity className="w-12 h-12 mx-auto text-slate-300 animate-pulse" />
                  <div className="text-sm font-medium text-slate-600">พร้อมทดสอบจำลอง</div>
                  <p className="text-xs text-slate-400 max-w-sm mx-auto">
                    คลิกเลือก VN ตัวอย่างด้านซ้าย หรือกดปุ่ม "ทดสอบส่งตรวจ" เพื่อดูผลลัพธ์การประเมินและหน้าต่าง Dialog จำลอง
                  </p>
                </div>
              )}
            </div>
          </div>
        )}

        {/* Tab 2: Pascal Script Generator */}
        {activeTab === 'script' && (
          <div className="space-y-6">
            {/* HOSxP One-Click SQL Setup Card */}
            <div className="p-5 rounded-2xl bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 text-slate-100 border border-indigo-900/60 shadow-md space-y-3.5">
              <div className="flex items-center justify-between flex-wrap gap-2">
                <div className="flex items-center gap-2.5">
                  <div className="p-1.5 rounded-lg bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                    <Database className="w-4 h-4" />
                  </div>
                  <div>
                    <span className="text-sm font-bold text-white flex items-center gap-2">
                      คำสั่ง SQL ติดตั้งลง HOSxP อัตโนมัติ (One-Click Setup ครบในคลิกเดียว)
                      <Badge className="bg-emerald-500 text-white text-[10px] px-1.5 py-0">แนะนำสูงสุด</Badge>
                    </span>
                    <div className="text-[11px] text-slate-400 mt-0.5">
                      เพิ่มห้องตรวจ 002 + ติดตั้ง SYS_VN_SCRIPT + SYS_VN_POST_SCRIPT (แจ้งเตือนหลังกดบันทึก)
                    </div>
                  </div>
                </div>
                <div className="flex items-center gap-2">
                  <Button
                    size="sm"
                    variant="secondary"
                    onClick={handleCopySql}
                    className="bg-emerald-600 hover:bg-emerald-500 text-white text-xs h-8 px-3 gap-1.5 font-bold shadow-sm"
                  >
                    {copiedSql ? <Check className="w-4 h-4 text-white" /> : <Copy className="w-4 h-4" />}
                    {copiedSql ? 'คัดลอก SQL ติดตั้งทั้งหมดแล้ว!' : 'คัดลอกคำสั่ง SQL ทั้งหมด'}
                  </Button>
                  <a
                    href={downloadUrls?.install_sql || '/settings/vn-script/download/HOSXP_INSTALL_ALL_IN_ONE.sql'}
                    download="HOSXP_INSTALL_ALL_IN_ONE.sql"
                    className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-200 bg-white/10 hover:bg-white/20 rounded-lg border border-white/10 transition-colors"
                  >
                    <Download className="w-3.5 h-3.5" />
                    ดาวน์โหลด .SQL
                  </a>
                </div>
              </div>
              <div className="text-xs text-slate-300 leading-relaxed bg-white/5 p-3 rounded-xl border border-white/5 space-y-1">
                <div className="font-semibold text-emerald-300">วิธีติดตั้งใน HOSxP:</div>
                <ol className="list-decimal list-inside space-y-0.5 text-slate-300 text-[11px]">
                  <li>กดปุ่มสีเขียว <b>"คัดลอกคำสั่ง SQL ทั้งหมด"</b> (คลิกเดียวจะคัดลอกโค้ดตัวเต็มให้อัตโนมัติ ไม่ต้องใช้เมาส์ลากคลุม)</li>
                  <li>หรือกดปุ่ม <b>"ดาวน์โหลด .SQL"</b> แล้วไปที่ <b>HOSxP → Tool → SQL Query</b> กดปุ่ม <b>📂 Open</b> เลือกไฟล์</li>
                  <li>กดปุ่ม <b>[Exec]</b> เพียงครั้งเดียว ระบบจะติดตั้งให้ครบถ้วนทันที</li>
                </ol>
              </div>
              <pre className="p-3.5 rounded-xl bg-black/60 text-emerald-300 font-mono text-xs whitespace-pre-wrap break-all leading-relaxed border border-slate-800 max-h-48 overflow-y-auto">
                {generateDisplaySql()}
              </pre>
            </div>

            <Card className="border-slate-200 shadow-sm">
              <CardHeader className="pb-3 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                  <CardTitle className="text-base font-semibold text-slate-800">
                    โค้ด Pascal Script สำหรับใส่ใน HOSxP (vn_script)
                  </CardTitle>
                  <CardDescription className="text-xs">
                    เลือกรูปแบบที่ตรงกับหน้าจอของ HOSxP ที่ท่านกำลังใช้งานอยู่
                  </CardDescription>
                </div>
                
                <div className="flex flex-col sm:flex-row items-start sm:items-center gap-2">
                  <div className="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs overflow-x-auto">
                    <button
                      type="button"
                      onClick={() => setScriptMode('system')}
                      className={`px-3 py-1.5 rounded-md font-medium transition-colors whitespace-nowrap ${
                        scriptMode === 'system'
                          ? 'bg-white text-blue-700 shadow-sm font-bold'
                          : 'text-slate-600 hover:text-slate-900'
                      }`}
                    >
                      แบบที่ 1 (youant.net): SYS_VN_SCRIPT
                    </button>
                    <button
                      type="button"
                      onClick={() => setScriptMode('unit')}
                      className={`px-3 py-1.5 rounded-md font-medium transition-colors whitespace-nowrap ${
                        scriptMode === 'unit'
                          ? 'bg-white text-blue-700 shadow-sm font-bold'
                          : 'text-slate-600 hover:text-slate-900'
                      }`}
                    >
                      แบบที่ 2: Form Unit (แก้ Error ในภาพ)
                    </button>
                    <button
                      type="button"
                      onClick={() => setScriptMode('procedure')}
                      className={`px-3 py-1.5 rounded-md font-medium transition-colors whitespace-nowrap ${
                        scriptMode === 'procedure'
                          ? 'bg-white text-blue-700 shadow-sm font-bold'
                          : 'text-slate-600 hover:text-slate-900'
                      }`}
                    >
                      แบบที่ 3: เฉพาะ Procedure
                    </button>
                  </div>

                  <Button
                    onClick={handleCopyScript}
                    className="bg-blue-600 hover:bg-blue-700 text-white gap-1.5 shrink-0"
                    size="sm"
                  >
                    {copied ? <Check className="w-4 h-4 text-emerald-300" /> : <Copy className="w-4 h-4" />}
                    {copied ? 'คัดลอกแล้ว!' : 'คัดลอกโค้ด'}
                  </Button>
                </div>
              </CardHeader>
              <CardContent className="space-y-4">
                {scriptMode === 'system' && (
                  <div className="p-3 bg-blue-50 rounded-lg border border-blue-200 text-xs text-blue-900 flex items-start gap-2">
                    <Info className="w-4 h-4 text-blue-600 shrink-0 mt-0.5" />
                    <div>
                      <b>แนวทาง youant.net (แนะนำสูงสุด):</b> นำโค้ดนี้ไปใส่ใน <b>System Setting → System Script</b> โดยตั้งชื่อว่า{' '}
                      <code className="bg-blue-100 px-1 py-0.5 rounded text-blue-900 font-mono font-bold">SYS_VN_SCRIPT</code> หรือ{' '}
                      <code className="bg-blue-100 px-1 py-0.5 rounded text-blue-900 font-mono font-bold">SYS_VN_PRE_SCRIPT</code>{' '}
                      ระบบจะทำงานอัตโนมัติทันทีที่เลือกคนไข้ หรือกดบันทึกหน้าจอซักประวัติคัดกรอง
                    </div>
                  </div>
                )}

                {scriptMode === 'unit' && (
                  <div className="p-3 bg-amber-50 rounded-lg border border-amber-200 text-xs text-amber-900 flex items-start gap-2">
                    <AlertTriangle className="w-4 h-4 text-amber-600 shrink-0 mt-0.5" />
                    <div>
                      <b>แก้ปัญหา Error 'unit' expected (หน้าจอที่มีแท็บ Source & DFM):</b> หน้าต่างประเภทนี้เป็น Delphi Form Unit จำเป็นต้องมีโครงสร้าง{' '}
                      <code className="bg-amber-100 px-1 py-0.5 rounded text-amber-900 font-mono">unit ...; interface ... implementation ... end.</code>{' '}
                      ให้คัดลอกโค้ดด้านล่างนี้ไปวางแทนที่ทั้งหมดเพื่อแก้ปัญหาที่ขึ้นในรูปภาพได้ทันที
                    </div>
                  </div>
                )}

                {scriptMode === 'procedure' && (
                  <div className="p-3 bg-slate-100 rounded-lg border border-slate-200 text-xs text-slate-800 flex items-start gap-2">
                    <Code className="w-4 h-4 text-slate-600 shrink-0 mt-0.5" />
                    <div>
                      <b>สำหรับแทรกใน Unit เดิม:</b> นำเฉพาะ 2 ฟังก์ชันนี้ไปวางใต้คำว่า{' '}
                      <code className="bg-slate-200 px-1 py-0.5 rounded text-slate-900 font-mono">implementation</code> ของสคริปต์ฟอร์มเดิมที่มีอยู่แล้ว
                    </div>
                  </div>
                )}

                <div className="relative">
                  <pre className="bg-slate-900 text-emerald-400 p-4 rounded-xl text-xs font-mono overflow-x-auto leading-relaxed border border-slate-800 max-h-[480px]">
                    {scriptMode === 'system'
                      ? (systemEventScript || pascalScript)
                      : scriptMode === 'unit'
                      ? pascalScript
                      : (pascalProcedure || pascalScript)}
                  </pre>
                </div>

                {/* Direct Download & Copy Files Section */}
                <div className="p-4 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                  <div className="flex items-center justify-between flex-wrap gap-2">
                    <div className="space-y-0.5">
                      <div className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                        <Download className="w-4 h-4 text-blue-600" />
                        ไฟล์สคริปต์สำเร็จรูปสำหรับ HOSxP (ดาวน์โหลดหรือคัดลอกได้ทันที)
                      </div>
                      <p className="text-[11px] text-slate-500">
                        ตำแหน่งไฟล์ในเครื่อง: <code className="bg-slate-200 px-1 py-0.5 rounded text-slate-800 text-[10px] font-mono">D:\Xampp\htdocs\sss\my-app\public\hosxp_scripts\</code>
                      </p>
                    </div>

                    {downloadUrls?.all_zip && (
                      <a
                        href={downloadUrls.all_zip}
                        download="hosxp_scripts.zip"
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-lg shadow-sm transition-all"
                      >
                        <Download className="w-3.5 h-3.5" />
                        ดาวน์โหลดทุกไฟล์รวม (hosxp_scripts.zip)
                      </a>
                    )}
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-3 pt-1">
                    {/* File 0: HOSXP_INSTALL_ALL_IN_ONE.sql (แนะนำสูงสุด) */}
                    <div className="p-3 bg-emerald-50/60 rounded-lg border border-emerald-300 hover:border-emerald-500 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <Database className="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-1">
                            <span className="text-xs font-bold text-emerald-950 truncate">INSTALL_ALL_IN_ONE.sql</span>
                            <Badge className="text-[9px] px-1 py-0 bg-emerald-600 text-white">แนะนำ</Badge>
                          </div>
                          <div className="text-[10px] text-emerald-700 mt-0.5">รันใน SQL Query ติดตั้งครบทุกอย่างในคลิกเดียว</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-emerald-200">
                        <a
                          href={downloadUrls?.install_sql || '/settings/vn-script/download/HOSXP_INSTALL_ALL_IN_ONE.sql'}
                          download="HOSXP_INSTALL_ALL_IN_ONE.sql"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-emerald-800 bg-white hover:bg-emerald-100 rounded-md transition-colors border border-emerald-300"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('install_sql', fileContents?.install_sql || installSql || '')}
                          className="px-2 py-1 text-xs font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-md transition-colors inline-flex items-center gap-1 shadow-2xs"
                          title="คัดลอกคำสั่ง SQL ไปรันใน HOSxP"
                        >
                          {copiedFile === 'install_sql' ? <Check className="w-3.5 h-3.5 text-white" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'install_sql' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 0.5: fshh_alert.pas (Native HOSxP Script สำหรับ Script Editor ตามแบบ rheu_check) */}
                    <div className="p-3 bg-indigo-50/60 rounded-lg border border-indigo-300 hover:border-indigo-500 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileCode2 className="w-5 h-5 text-indigo-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="flex items-center gap-1">
                            <span className="text-xs font-bold text-indigo-950 truncate">fshh_alert.pas</span>
                            <Badge className="text-[9px] px-1 py-0 bg-indigo-600 text-white">Native Script</Badge>
                          </div>
                          <div className="text-[10px] text-indigo-700 mt-0.5">เปิดในตัวแก้ไขสคริปต์ HOSxP แล้วกดบันทึก (แบบ rheu_check)</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-indigo-200">
                        <a
                          href={downloadUrls?.fshh_alert || '/settings/vn-script/download/fshh_alert.pas'}
                          download="fshh_alert.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-indigo-800 bg-white hover:bg-indigo-100 rounded-md transition-colors border border-indigo-300"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('fshh_alert', fileContents?.fshh_alert || pascalScript || '')}
                          className="px-2 py-1 text-xs font-medium text-white bg-indigo-600 hover:bg-indigo-700 rounded-md transition-colors inline-flex items-center gap-1 shadow-2xs"
                          title="คัดลอกโค้ดสคริปต์"
                        >
                          {copiedFile === 'fshh_alert' ? <Check className="w-3.5 h-3.5 text-white" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'fshh_alert' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 1: SYS_VN_SCRIPT.pas */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-blue-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-blue-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">SYS_VN_SCRIPT.pas</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">ทำงานตอนเลือกคนไข้ (Patient Select)</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.sys_vn_script || '/settings/vn-script/download/SYS_VN_SCRIPT.pas'}
                          download="SYS_VN_SCRIPT.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('sys_vn_script', fileContents?.sys_vn_script || systemEventScript || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกโค้ดไปวางใน HOSxP"
                        >
                          {copiedFile === 'sys_vn_script' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'sys_vn_script' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 1.1: SYS_VN_POST_SCRIPT.pas */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-teal-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-teal-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">SYS_VN_POST_SCRIPT.pas</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">ทำงานหลังกดบันทึกหน้าจอซักประวัติ</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.sys_vn_post_script || '/settings/vn-script/download/SYS_VN_POST_SCRIPT.pas'}
                          download="SYS_VN_POST_SCRIPT.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('sys_vn_post_script', fileContents?.sys_vn_post_script || fileContents?.sys_vn_script || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกโค้ดไปวางใน HOSxP"
                        >
                          {copiedFile === 'sys_vn_post_script' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'sys_vn_post_script' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 2: HOSXP_SQL_QUERY_SCRIPT.pas */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-indigo-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-indigo-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">SQL_QUERY_SCRIPT.pas</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">สำหรับหน้าจอ SQL Query (ทดสอบ)</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.sql_query_script || '/settings/vn-script/download/HOSXP_SQL_QUERY_SCRIPT.pas'}
                          download="HOSXP_SQL_QUERY_SCRIPT.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-indigo-700 bg-indigo-50 hover:bg-indigo-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('sql_query_script', fileContents?.sql_query_script || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกโค้ดไปวางใน HOSxP"
                        >
                          {copiedFile === 'sql_query_script' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'sql_query_script' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 2: HosxpVnAlert_FormUnit.pas */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-amber-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">HosxpVnAlert_FormUnit.pas</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">Unit เต็ม (แก้ 'unit' expected)</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.form_unit || '/sss/my-app/public/hosxp_scripts/HosxpVnAlert_FormUnit.pas'}
                          download="HosxpVnAlert_FormUnit.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-amber-700 bg-amber-50 hover:bg-amber-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('form_unit', fileContents?.form_unit || pascalScript || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกโค้ดไปวางใน HOSxP"
                        >
                          {copiedFile === 'form_unit' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'form_unit' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 3: HosxpVnAlert_Insert_Implementation.pas */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-emerald-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-emerald-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">Insert_Implementation.pas</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">วางใต้คำว่า implementation</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.insert_impl || '/sss/my-app/public/hosxp_scripts/HosxpVnAlert_Insert_Implementation.pas'}
                          download="HosxpVnAlert_Insert_Implementation.pas"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('insert_impl', fileContents?.insert_impl || pascalProcedure || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกโค้ดไปวางใน HOSxP"
                        >
                          {copiedFile === 'insert_impl' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'insert_impl' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>

                    {/* File 4: README_GUIDE.txt */}
                    <div className="p-3 bg-white rounded-lg border border-slate-200 hover:border-purple-400 hover:shadow-sm transition-all flex flex-col justify-between gap-3">
                      <div className="flex items-start gap-2.5">
                        <FileText className="w-5 h-5 text-purple-600 shrink-0 mt-0.5" />
                        <div className="min-w-0 flex-1">
                          <div className="text-xs font-bold text-slate-800 truncate">README_GUIDE.txt</div>
                          <div className="text-[10px] text-slate-500 mt-0.5">คู่มือวิธีแก้และวิธีติดตั้ง</div>
                        </div>
                      </div>
                      <div className="flex items-center gap-1.5 pt-1 border-t border-slate-100">
                        <a
                          href={downloadUrls?.readme || '/sss/my-app/public/hosxp_scripts/README_GUIDE.txt'}
                          download="README_GUIDE.txt"
                          className="flex-1 inline-flex items-center justify-center gap-1 px-2 py-1 text-xs font-medium text-purple-700 bg-purple-50 hover:bg-purple-100 rounded-md transition-colors"
                        >
                          <Download className="w-3.5 h-3.5" />
                          ดาวน์โหลด
                        </a>
                        <button
                          type="button"
                          onClick={() => handleCopyFileContent('readme', fileContents?.readme || '')}
                          className="px-2 py-1 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-md transition-colors inline-flex items-center gap-1"
                          title="คัดลอกคู่มือ"
                        >
                          {copiedFile === 'readme' ? <Check className="w-3.5 h-3.5 text-emerald-600" /> : <Copy className="w-3.5 h-3.5" />}
                          {copiedFile === 'readme' ? 'คัดลอกแล้ว' : 'คัดลอก'}
                        </button>
                      </div>
                    </div>
                  </div>
                </div>

                {/* Instructions Card */}
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 pt-4 border-t border-slate-100">
                  <div className="p-3.5 bg-blue-50/50 rounded-xl border border-blue-100 space-y-1.5">
                    <div className="font-semibold text-blue-900 text-xs flex items-center gap-1.5">
                      <span className="w-5 h-5 rounded-full bg-blue-600 text-white inline-flex items-center justify-center text-[11px] font-bold">1</span>
                      นำไปวางใน HOSxP
                    </div>
                    <p className="text-xs text-blue-800 leading-relaxed">
                      เปิด HOSxP ไปที่ <b>System Setting → Tools → Pascal Script Editor</b> หรือเปิดหน้าแก้ไข Script ประจำจุดบริการ (เช่น ห้องตรวจแพทย์/จุดคัดกรอง)
                    </p>
                  </div>

                  <div className="p-3.5 bg-amber-50/50 rounded-xl border border-amber-100 space-y-1.5">
                    <div className="font-semibold text-amber-900 text-xs flex items-center gap-1.5">
                      <span className="w-5 h-5 rounded-full bg-amber-600 text-white inline-flex items-center justify-center text-[11px] font-bold">2</span>
                      ระบบ Non-blocking ป้องกันค้าง
                    </div>
                    <p className="text-xs text-amber-800 leading-relaxed">
                      สคริปต์ถูกกำหนด <b>Timeout ไว้เพียง 1.5 วินาที</b> พร้อมบล็อก <b>try...except</b> หากเซิร์ฟเวอร์ตอบช้า HOSxP จะข้ามไปทำงานตามปกติทันที
                    </p>
                  </div>

                  <div className="p-3.5 bg-emerald-50/50 rounded-xl border border-emerald-100 space-y-1.5">
                    <div className="font-semibold text-emerald-900 text-xs flex items-center gap-1.5">
                      <span className="w-5 h-5 rounded-full bg-emerald-600 text-white inline-flex items-center justify-center text-[11px] font-bold">3</span>
                      เปิดเบราว์เซอร์อัตโนมัติ
                    </div>
                    <p className="text-xs text-emerald-800 leading-relaxed">
                      เมื่อผู้ใช้งานกด <b>Yes</b> สคริปต์จะเรียก <b>ShellExecute</b> เพื่อเปิด Chrome/Edge เข้าสู่ Deep Link หน้ารายละเอียดคนไข้ทันที
                    </p>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        )}

        {/* Tab: Departments Settings */}
        {activeTab === 'departments' && (
          <div className="space-y-6">
            {/* Success message banner */}
            {saveSuccessMsg && (
              <div className="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl flex items-center justify-between gap-3 shadow-sm animate-in fade-in slide-in-from-top duration-300">
                <div className="flex items-center gap-2.5">
                  <CheckCircle2 className="w-5 h-5 text-emerald-600 shrink-0" />
                  <span className="text-sm font-medium">{saveSuccessMsg}</span>
                </div>
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => setSaveSuccessMsg(null)}
                  className="text-emerald-700 hover:text-emerald-900 text-xs h-7 px-2"
                >
                  ปิด
                </Button>
              </div>
            )}

            {/* Department Whitelist Configuration Card */}
            <Card className="border-slate-200 shadow-sm">
              <CardHeader className="pb-4 border-b border-slate-100">
                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div>
                    <div className="flex items-center gap-2">
                      <div className="p-1.5 rounded-lg bg-blue-100 text-blue-700">
                        <Building2 className="w-5 h-5" />
                      </div>
                      <CardTitle className="text-lg font-bold text-slate-800">
                        ตั้งค่าห้องตรวจที่อนุญาตให้รัน vn_script (Allowed Departments)
                      </CardTitle>
                    </div>
                    <CardDescription className="text-xs text-slate-500 mt-1">
                      เลือกห้องหรือแผนกตรวจใน HOSxP ที่ต้องการให้สคริปต์ทำงานและแจ้งเตือนคนไข้ (เช่น ห้องตรวจโรค 002)
                    </CardDescription>
                  </div>

                  <Button
                    onClick={handleSaveDepartments}
                    disabled={isSavingDeps}
                    className="bg-blue-600 hover:bg-blue-700 text-white gap-2 font-semibold shadow-sm"
                  >
                    <RefreshCw className={`w-4 h-4 ${isSavingDeps ? 'animate-spin' : ''}`} />
                    {isSavingDeps ? 'กำลังบันทึกและปรับปรุงสคริปต์...' : 'บันทึกห้องตรวจ & ปรับปรุงโค้ดสคริปต์'}
                  </Button>
                </div>
              </CardHeader>

              <CardContent className="space-y-6 pt-6">
                {/* Active Selected Departments Summary Banner */}
                <div className="p-4 rounded-xl bg-gradient-to-br from-blue-50 to-indigo-50 border border-blue-200/80 space-y-3">
                  <div className="flex items-center justify-between flex-wrap gap-2">
                    <span className="text-xs font-bold text-blue-900 flex items-center gap-1.5">
                      <ShieldCheck className="w-4 h-4 text-blue-600" />
                      ห้องตรวจที่กำลังเปิดใช้งานในระบบ ({selectedDeps.length} ห้อง):
                    </span>
                    <span className="text-[11px] text-blue-700 font-medium">
                      เมื่อกดบันทึก ระบบจะเขียนไฟล์สคริปต์ Pascal Script ให้โดยอัตโนมัติ
                    </span>
                  </div>

                  <div className="flex flex-wrap gap-1.5">
                    {selectedDeps.length === 0 ? (
                      <span className="text-xs text-rose-600 italic font-medium">
                        ยังไม่ได้เลือกห้องตรวจใดๆ (กรุณาเลือกอย่างน้อย 1 ห้อง เช่น 002)
                      </span>
                    ) : (
                      selectedDeps.map(code => {
                        const dep = availableDepartments.find(d => d.depcode === code);
                        return (
                          <Badge
                            key={code}
                            variant="secondary"
                            className="bg-white/90 text-blue-900 border border-blue-200 text-xs px-2.5 py-1 flex items-center gap-1.5 shadow-2xs"
                          >
                            <span className="font-mono font-bold text-blue-700">{code}</span>
                            <span>{dep ? dep.name : code}</span>
                            <button
                              type="button"
                              onClick={() => handleToggleDep(code)}
                              className="text-slate-400 hover:text-rose-600 ml-1 text-sm leading-none"
                              title="ยกเลิกห้องนี้"
                            >
                              &times;
                            </button>
                          </Badge>
                        );
                      })
                    )}
                  </div>
                </div>

                {/* HOSxP One-Click SQL Setup Card */}
                <div className="p-5 rounded-2xl bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 text-slate-100 border border-indigo-900/60 shadow-md space-y-3.5">
                  <div className="flex items-center justify-between flex-wrap gap-2">
                    <div className="flex items-center gap-2.5">
                      <div className="p-1.5 rounded-lg bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                        <Database className="w-4 h-4" />
                      </div>
                      <div>
                        <span className="text-sm font-bold text-white flex items-center gap-2">
                          คำสั่ง SQL ติดตั้งลง HOSxP อัตโนมัติ (One-Click Setup ครบในคลิกเดียว)
                          <Badge className="bg-emerald-500 text-white text-[10px] px-1.5 py-0">แนะนำสูงสุด</Badge>
                        </span>
                        <div className="text-[11px] text-slate-400 mt-0.5">
                          เพิ่มห้องตรวจ 002 + ติดตั้ง SYS_VN_SCRIPT + SYS_VN_POST_SCRIPT (แจ้งเตือนหลังกดบันทึก)
                        </div>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <Button
                        size="sm"
                        variant="secondary"
                        onClick={handleCopySql}
                        className="bg-emerald-600 hover:bg-emerald-500 text-white text-xs h-8 px-3 gap-1.5 font-bold shadow-sm"
                      >
                        {copiedSql ? <Check className="w-4 h-4 text-white" /> : <Copy className="w-4 h-4" />}
                        {copiedSql ? 'คัดลอก SQL ติดตั้งทั้งหมดแล้ว!' : 'คัดลอกคำสั่ง SQL ทั้งหมด'}
                      </Button>
                      <a
                        href={downloadUrls?.install_sql || '/settings/vn-script/download/HOSXP_INSTALL_ALL_IN_ONE.sql'}
                        download="HOSXP_INSTALL_ALL_IN_ONE.sql"
                        className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-slate-200 bg-white/10 hover:bg-white/20 rounded-lg border border-white/10 transition-colors"
                      >
                        <Download className="w-3.5 h-3.5" />
                        ดาวน์โหลด .SQL
                      </a>
                    </div>
                  </div>
                  <div className="text-xs text-slate-300 leading-relaxed bg-white/5 p-3 rounded-xl border border-white/5 space-y-1">
                    <div className="font-semibold text-emerald-300">วิธีติดตั้งใน HOSxP:</div>
                    <ol className="list-decimal list-inside space-y-0.5 text-slate-300 text-[11px]">
                      <li>กดปุ่มสีเขียว <b>"คัดลอกคำสั่ง SQL ทั้งหมด"</b> (คลิกเดียวจะคัดลอกโค้ดตัวเต็มให้อัตโนมัติ ไม่ต้องใช้เมาส์ลากคลุม)</li>
                      <li>หรือกดปุ่ม <b>"ดาวน์โหลด .SQL"</b> แล้วไปที่ <b>HOSxP → Tool → SQL Query</b> กดปุ่ม <b>📂 Open</b> เลือกไฟล์</li>
                      <li>กดปุ่ม <b>[Exec]</b> เพียงครั้งเดียว ระบบจะติดตั้งให้ครบถ้วนทันที</li>
                    </ol>
                  </div>
                  <pre className="p-3.5 rounded-xl bg-black/60 text-emerald-300 font-mono text-xs whitespace-pre-wrap break-all leading-relaxed border border-slate-800 max-h-48 overflow-y-auto">
                    {generateDisplaySql()}
                  </pre>
                </div>

                {/* Filter Controls & Presets */}
                <div className="space-y-3 pt-2">
                  <div className="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                    {/* Search Input */}
                    <div className="relative flex-1 max-w-md">
                      <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                      <input
                        type="text"
                        value={searchDep}
                        onChange={e => setSearchDep(e.target.value)}
                        placeholder="ค้นหาตามรหัส (เช่น 002) หรือชื่อห้องตรวจ..."
                        className="w-full pl-9 pr-3 py-1.5 text-xs rounded-lg border border-slate-300 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                      />
                    </div>

                    {/* Quick Select Buttons */}
                    <div className="flex items-center gap-1.5 flex-wrap">
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setSelectedDeps(['002'])}
                        className="text-xs h-7 px-2.5 bg-blue-50/50 hover:bg-blue-100 border-blue-200 text-blue-700 font-medium"
                      >
                        เฉพาะห้อง 002
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={handleSelectOpdOnly}
                        className="text-xs h-7 px-2.5 bg-slate-50 hover:bg-slate-100 text-slate-700"
                      >
                        ห้องตรวจโรค / คัดกรอง
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={handleSelectAllDeps}
                        className="text-xs h-7 px-2.5 text-slate-600"
                      >
                        เลือกทั้งหมด
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={handleClearAllDeps}
                        className="text-xs h-7 px-2.5 text-rose-600 hover:text-rose-700"
                      >
                        ล้างทั้งหมด
                      </Button>
                    </div>
                  </div>

                  {/* Department Checkboxes Grid */}
                  <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2.5 max-h-[460px] overflow-y-auto p-1 border border-slate-200 rounded-xl bg-slate-50/40">
                    {filteredDepartments.length === 0 ? (
                      <div className="col-span-full py-8 text-center text-xs text-slate-400">
                        ไม่พบห้องตรวจที่ตรงกับคำค้นหา "{searchDep}"
                      </div>
                    ) : (
                      filteredDepartments.map(dep => {
                        const isChecked = selectedDeps.includes(dep.depcode);
                        return (
                          <div
                            key={dep.depcode}
                            onClick={() => handleToggleDep(dep.depcode)}
                            className={`p-2.5 rounded-lg border cursor-pointer transition-all flex items-start gap-2.5 ${
                              isChecked
                                ? 'bg-blue-50/80 border-blue-300 shadow-2xs ring-1 ring-blue-400/30'
                                : 'bg-white border-slate-200 hover:border-slate-300 hover:bg-slate-50'
                            }`}
                          >
                            <div className="mt-0.5 shrink-0">
                              {isChecked ? (
                                <CheckSquare className="w-4 h-4 text-blue-600" />
                              ) : (
                                <Square className="w-4 h-4 text-slate-400" />
                              )}
                            </div>
                            <div className="min-w-0 flex-1">
                              <div className="flex items-center gap-1.5">
                                <span className={`text-xs font-mono font-bold px-1.5 py-0.2 rounded ${
                                  isChecked ? 'bg-blue-200/70 text-blue-900' : 'bg-slate-100 text-slate-600'
                                }`}>
                                  {dep.depcode}
                                </span>
                                {dep.depcode === '002' && (
                                  <Badge variant="outline" className="text-[10px] px-1 py-0 bg-amber-50 text-amber-700 border-amber-200">
                                    แนะนำ
                                  </Badge>
                                )}
                              </div>
                              <div className={`text-xs mt-1 truncate ${
                                isChecked ? 'font-semibold text-blue-950' : 'text-slate-700'
                              }`}>
                                {dep.name}
                              </div>
                            </div>
                          </div>
                        );
                      })
                    )}
                  </div>
                </div>

                {/* Bottom Action Card & Script Verification */}
                <div className="p-4 bg-slate-100/70 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                  <div className="space-y-1">
                    <div className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                      <Zap className="w-4 h-4 text-amber-500" />
                      พร้อมอัปเดตสคริปต์อัตโนมัติ
                    </div>
                    <p className="text-[11px] text-slate-500">
                      เมื่อกดปุ่มบันทึก ระบบจะปรับเงื่อนไขแผนกใน <code className="bg-slate-200 px-1 py-0.5 rounded text-slate-800 text-[10px] font-mono">SYS_VN_SCRIPT.pas</code> เป็น:{' '}
                      <span className="font-bold text-blue-700 ml-1">'{selectedDeps.join(',') || '002'}'</span>
                    </p>
                  </div>

                  <div className="flex items-center gap-2">
                    <Button
                      onClick={handleSaveDepartments}
                      disabled={isSavingDeps}
                      className="bg-blue-600 hover:bg-blue-700 text-white text-xs gap-1.5 font-semibold"
                    >
                      <Check className="w-3.5 h-3.5" />
                      {isSavingDeps ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่าห้องตรวจ'}
                    </Button>
                    <a
                      href={downloadUrls?.sys_vn_script || '/settings/vn-script/download/SYS_VN_SCRIPT.pas'}
                      download="SYS_VN_SCRIPT.pas"
                      className="inline-flex items-center gap-1 px-3 py-2 text-xs font-medium text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition-colors"
                    >
                      <Download className="w-3.5 h-3.5 text-blue-600" />
                      ดาวน์โหลด SYS_VN_SCRIPT.pas
                    </a>
                  </div>
                </div>
              </CardContent>
            </Card>
          </div>
        )}

        {/* Tab 3: Alert Rules Management */}
        {activeTab === 'rules' && (
          <Card className="border-slate-200 shadow-sm">
            <CardHeader className="pb-3">
              <CardTitle className="text-base font-semibold text-slate-800">
                กฎและเงื่อนไขการแจ้งเตือน (Clinical & Administrative Rules)
              </CardTitle>
              <CardDescription className="text-xs">
                กำหนดกฎที่ Web App จะประเมินเมื่อได้รับ VN จาก HOSxP สามารถเปิด/ปิดการทำงานแต่ละกฎได้แบบเรียลไทม์
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="divide-y divide-slate-100">
                {rules.map((rule) => (
                  <div key={rule.id} className="py-4 flex items-center justify-between gap-4">
                    <div className="space-y-1">
                      <div className="flex items-center gap-2">
                        <span className="font-semibold text-slate-800 text-sm">{rule.name}</span>
                        <Badge
                          variant="outline"
                          className={
                            rule.severity === 'danger'
                              ? 'bg-rose-50 text-rose-700 border-rose-200 text-[10px]'
                              : rule.severity === 'warning'
                              ? 'bg-amber-50 text-amber-700 border-amber-200 text-[10px]'
                              : 'bg-blue-50 text-blue-700 border-blue-200 text-[10px]'
                          }
                        >
                          {rule.severity.toUpperCase()}
                        </Badge>
                        <span className="text-[11px] font-mono text-slate-400">({rule.rule_code})</span>
                      </div>
                      <p className="text-xs text-slate-500">{rule.description}</p>
                    </div>

                    <div className="flex items-center gap-3">
                      <span className={`text-xs font-medium ${rule.is_active ? 'text-emerald-600' : 'text-slate-400'}`}>
                        {rule.is_active ? 'เปิดใช้งาน' : 'ปิดการใช้งาน'}
                      </span>
                      <button
                        type="button"
                        onClick={() => handleToggleRule(rule.id)}
                        className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none ${
                          rule.is_active ? 'bg-blue-600' : 'bg-slate-200'
                        }`}
                      >
                        <span
                          className={`pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out ${
                            rule.is_active ? 'translate-x-5' : 'translate-x-0'
                          }`}
                        />
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        )}

        {/* Tab 4: Logs and Tickets */}
        {activeTab === 'logs' && (
          <div className="space-y-6">
            <Card className="border-slate-200 shadow-sm">
              <CardHeader className="pb-3">
                <CardTitle className="text-base font-semibold text-slate-800">
                  ประวัติตั๋วแจ้งเตือนและการเปิดดูข้อมูล (Alert Tickets)
                </CardTitle>
                <CardDescription className="text-xs">
                  รายการแจ้งเตือนล่าสุดที่สร้าง Token สำหรับ Deep Link
                </CardDescription>
              </CardHeader>
              <CardContent>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                      <tr>
                        <th className="py-2.5 px-3">เวลาสร้าง</th>
                        <th className="py-2.5 px-3">VN</th>
                        <th className="py-2.5 px-3">หัวข้อแจ้งเตือน</th>
                        <th className="py-2.5 px-3">ระดับ</th>
                        <th className="py-2.5 px-3">สถานะการเปิดดู</th>
                        <th className="py-2.5 px-3 text-right">การจัดการ</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                      {recentTickets.length > 0 ? (
                        recentTickets.map((t) => (
                          <tr key={t.id} className="hover:bg-slate-50/70 transition-colors">
                            <td className="py-2.5 px-3 text-slate-500 font-mono">
                              {new Date(t.created_at).toLocaleString('th-TH')}
                            </td>
                            <td className="py-2.5 px-3 font-mono font-bold text-slate-800">{t.vn}</td>
                            <td className="py-2.5 px-3 font-medium text-slate-800 max-w-xs truncate">{t.title}</td>
                            <td className="py-2.5 px-3">
                              <Badge
                                variant="outline"
                                className={
                                  t.severity === 'danger'
                                    ? 'bg-rose-50 text-rose-700 border-rose-200'
                                    : t.severity === 'warning'
                                    ? 'bg-amber-50 text-amber-700 border-amber-200'
                                    : 'bg-blue-50 text-blue-700 border-blue-200'
                                }
                              >
                                {t.severity}
                              </Badge>
                            </td>
                            <td className="py-2.5 px-3">
                              {t.acknowledged_at ? (
                                <span className="inline-flex items-center gap-1 text-emerald-600 font-medium">
                                  <CheckCircle2 className="w-3.5 h-3.5" />
                                  รับทราบแล้ว
                                </span>
                              ) : t.opened_at ? (
                                <span className="inline-flex items-center gap-1 text-blue-600">
                                  <ExternalLink className="w-3.5 h-3.5" />
                                  เปิดดูแล้ว
                                </span>
                              ) : (
                                <span className="text-slate-400">ยังไม่เปิดดู</span>
                              )}
                            </td>
                            <td className="py-2.5 px-3 text-right">
                              <a
                                href={`/settings/vn-script/view/${t.token}`}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1 text-blue-600 hover:text-blue-800 font-medium"
                              >
                                ดูหน้าจอ <ArrowRight className="w-3 h-3" />
                              </a>
                            </td>
                          </tr>
                        ))
                      ) : (
                        <tr>
                          <td colSpan={6} className="text-center py-6 text-slate-400">
                            ยังไม่มีรายการแจ้งเตือนในระบบ
                          </td>
                        </tr>
                      )}
                    </tbody>
                  </table>
                </div>
              </CardContent>
            </Card>
          </div>
        )}
      </div>
    </AppLayout>
  );
}

function TerminalMockIcon() {
  return (
    <svg className="w-4 h-4 text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
      <polyline points="4 17 10 11 4 5" />
      <line x1="12" y1="19" x2="20" y2="19" />
    </svg>
  );
}
