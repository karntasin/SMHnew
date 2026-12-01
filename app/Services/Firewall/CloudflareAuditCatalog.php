<?php

namespace App\Services\Firewall;

/**
 * Thai-language catalog and reference mapping for cloudflare/security-audit-skill.
 */
class CloudflareAuditCatalog
{
    public const REPOSITORY_URL = 'https://github.com/cloudflare/security-audit-skill';

    /** @return array<string, mixed> */
    public function skillInfo(): array
    {
        $skillDir = $this->resolveSkillDirectory();
        $installed = $skillDir !== null && is_file($skillDir.DIRECTORY_SEPARATOR.'SKILL.md');

        return [
            'name' => 'cloudflare/security-audit-skill',
            'repository_url' => self::REPOSITORY_URL,
            'installed' => $installed,
            'skill_dir' => $skillDir ?? 'C:\\Users\\Karntasin\\.gemini\\config\\skills\\security-audit',
            'philosophy_th' => 'ตรวจความปลอดภัยจากซอร์สโค้ดจริงเป็นหลัก (Defensive Source-First) โดยแยกหน้าที่ระหว่างผู้ค้นหาจุดเสี่ยง (Hunter) กับผู้ตรวจสอบอิสระ (Verifier) เพื่อลด False Positive และให้คำแนะนำแก้ที่ต้นเหตุและแคบที่สุด',
            'rules_th' => [
                'ทุกจุดเสี่ยงต้องระบุ Trust Boundary, Input ต้นทาง, Control ที่คาดหวัง และผลกระทบจริง (ไม่รายงานแค่ Best Practice ลอยๆ)',
                'หากเป็นข้อจำกัดฝั่งเซิร์ฟเวอร์/ไฟร์วอลล์/Proxy ที่ไม่เห็นในโค้ด ให้จัดเป็น needs_validation พร้อมแผนตรวจสอบที่ปลอดภัย',
                'ห้ามยิงทดสอบหรือสร้างภาระบนระบบ Production หรือฐานข้อมูล HOSxP จริง (ใช้เฉพาะ Source Inspection และ Sandbox/Local Fixture)',
                'การประเมินความรุนแรง (Severity) ต้องไม่เกินผลกระทบที่พิสูจน์ได้จริง',
            ],
        ];
    }

    /** @return list<array<string, string>> */
    public function phases(): array
    {
        return [
            [
                'step' => '1',
                'key' => 'recon',
                'title' => 'Reconnaissance (สำรวจโครงสร้าง & Trust Boundary)',
                'summary' => 'ทำแผนที่ Route, Middleware, Authentication, PDPA/HOSxP Boundary และจุดเชื่อมต่อ FortiGate เพื่อแบ่งพื้นที่ตรวจให้ครบถ้วน',
                'artifact' => 'architecture.md, coverage-ledger.json',
            ],
            [
                'step' => '2',
                'key' => 'hunting',
                'title' => 'Coverage-Led Hunting (ล่าจุดเสี่ยงตามหมวดโจมตี)',
                'summary' => 'ส่งตัวตรวจแยกตามหมวดหมู่ (Auth, Access Control, Injection, Client-Side, PDPA, Config) เพื่อไม่ให้ตกหล่นจุดสำคัญ',
                'artifact' => 'candidate findings',
            ],
            [
                'step' => '3',
                'key' => 'validation',
                'title' => 'Candidate Validation (ตรวจหักล้างโดยผู้ตรวจอิสระ)',
                'summary' => 'ผู้ตรวจคนละตัวกับผู้ล่าจะอ่านซอร์สโค้ดซ้ำและพยายามหักล้าง เพื่อยืนยันว่า confirmed จริง หรือจัดเป็น needs_validation / rejected',
                'artifact' => 'validated verdicts',
            ],
            [
                'step' => '4',
                'key' => 'structured',
                'title' => 'Structured Output (จัดรูป findings.json ตาม Schema)',
                'summary' => 'บันทึกผลในรูปแบบมาตรฐาน JSON พร้อม fingerprint, trace (entrypoint → sink), evidence และ remediation เพื่อนำเข้าหน้านี้ได้ทันที',
                'artifact' => 'findings.json',
            ],
            [
                'step' => '5',
                'key' => 'verification',
                'title' => 'Independent Verification (ทวนสอบความถูกต้องรอบสุดท้าย)',
                'summary' => 'ตรวจสอบซ้ำว่าบรรทัดโค้ด, เงื่อนไข, ระดับความรุนแรง และแนวทางแก้ไขตรงกับซอร์สโค้ดปัจจุบันจริง',
                'artifact' => 'verified records',
            ],
            [
                'step' => '6',
                'key' => 'reporting',
                'title' => 'Target-Neutral Reporting & Remediation',
                'summary' => 'สรุปรายงานให้ผู้ดูแลระบบพร้อมแนวทางแก้ไขโค้ด Web App และกฎป้องกันบน FortiGate Firewall',
                'artifact' => 'REPORT.md, FortiOS CLI Rules',
            ],
        ];
    }

    /** @return list<array<string, string>> */
    public function severities(): array
    {
        return [
            [
                'key' => 'critical',
                'label' => 'วิกฤต (Critical)',
                'color' => 'rose',
                'meaning' => 'ผู้โจมตีที่ไม่ต้องล็อกอินสามารถรันคำสั่งบนเครื่อง, เข้าถึงฐานข้อมูลทั้งหมด หรือยึดบัญชีผู้ใช้งานใดก็ได้',
                'action' => 'แก้ทันทีและปิดช่องทางบน FortiGate ทันที',
            ],
            [
                'key' => 'high',
                'label' => 'สูง (High)',
                'color' => 'orange',
                'meaning' => 'เจาะข้ามการควบคุมความปลอดภัยหลักได้จริง เช่น Bypass Auth, อ่าน/แก้ข้อมูลข้ามสิทธิ์, XSS กระทบผู้ใช้อื่น หรือหยุดบริการสำคัญ',
                'action' => 'เร่งแก้ไขภายใน 24–48 ชม. พร้อมตั้งกฎ IPS/Blacklist',
            ],
            [
                'key' => 'medium',
                'label' => 'ปานกลาง (Medium)',
                'color' => 'amber',
                'meaning' => 'ละเมิด Trust Boundary ในขอบเขตจำกัด หรือต้องอาศัยเงื่อนไขเฉพาะร่วมด้วย',
                'action' => 'วางแผนแก้ไขในรอบอัปเดตถัดไปและลดความเสี่ยงด้วย Header/WAF',
            ],
            [
                'key' => 'low',
                'label' => 'ต่ำ (Low)',
                'color' => 'sky',
                'meaning' => 'เปิดเผยข้อมูลภายในที่ไม่ใช่ความลับ หรือต้องใช้ความพยายามสูงมากแต่ได้ผลกระทบเล็กน้อย',
                'action' => 'ปรับปรุงเพื่อยกระดับความมั่นคงปลอดภัย (Hardening)',
            ],
            [
                'key' => 'informational',
                'label' => 'ข้อมูลประกอบ (Info)',
                'color' => 'slate',
                'meaning' => 'ข้อสังเกตเชิงโครงสร้างที่ยังไม่มีผลกระทบตรง แต่อาจเป็นส่วนประกอบร่วมกับช่องโหว่อื่น',
                'action' => 'บันทึกไว้ทบทวนในการตรวจรอบถัดไป',
            ],
            [
                'key' => 'needs_validation',
                'label' => 'รอตรวจสอบเพิ่ม (Needs Validation)',
                'color' => 'violet',
                'meaning' => 'พบเส้นทางเสี่ยงในโค้ด แต่ต้องยืนยันค่าตั้งค่าฝั่ง Server/Apache/FortiGate/Proxy เพิ่มเติมก่อนสรุปความรุนแรง',
                'action' => 'ตรวจค่าตั้งค่าจริงตามแผนตรวจสอบที่แนบไว้',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function attackClasses(): array
    {
        return [
            [
                'key' => 'access_control',
                'title' => 'Access Control & Route Exposure',
                'title_th' => 'การควบคุมสิทธิ์และการเปิดเส้นทางโดยไม่ตั้งใจ',
                'summary_th' => 'ตรวจว่าทุก Route/API ตรวจ Authentication และ Spatie Permission ตรงกับทรัพยากรจริง รวมถึง Batch/Export และ Route ช่วยเหลือเช่น /dev/*',
                'hospital_focus' => 'ตรวจ routes/web.php, Middleware auth/menu.permission, การลบ/แก้ไขข้อมูลผู้ป่วยและคลังยา',
                'fortigate_angle' => 'จำกัด IP ภายในหรือบล็อก URL อ่อนไหว (/dev/*, /.env) จาก WAN ด้วย FortiGate Policy/WebFilter',
            ],
            [
                'key' => 'web_auth',
                'title' => 'HTTP Protocol, Session, CSRF & Proxy Trust',
                'title_th' => 'โปรโตคอลเว็บ, Session, CSRF และความเชื่อถือ Proxy Header',
                'summary_th' => 'ตรวจ X-Forwarded-*, Host Header, CSRF Exceptions, การหมุน Session หลังล็อกอิน, Cookie Flags และ Webhook Signature',
                'hospital_focus' => 'ตรวจ bootstrap/app.php (trustProxies, validateCsrfTokens except), config/session.php, Webhook LINE/S-Chat',
                'fortigate_angle' => 'เปิด HSTS/HTTPS Offloading และจำกัด Source IP ที่ยิงเข้า Webhook/API เฉพาะ',
            ],
            [
                'key' => 'data_isolation_pdpa',
                'title' => 'Data Isolation, PDPA & Export Leakage',
                'title_th' => 'การแยกข้อมูลส่วนบุคคล (PDPA) และการรั่วไหลผ่าน Export',
                'summary_th' => 'ตรวจการส่งออก Excel/PDF/API ว่ามี PiiMask / MaskPiiResponse ครอบคลุม ไม่หลุด HN, CID หรือชื่อ-สกุลเต็ม และไม่เขียนลง HOSxP',
                'hospital_focus' => 'ตรวจ App\\Support\\PiiMask, MaskPiiResponse, HosxpReadOnlyServiceProvider และ Export Controllers',
                'fortigate_angle' => 'เฝ้าระวัง Rate การ Export/Download ผิดปกติผ่าน SecurityMonitor และ Firewall DLP/Logging',
            ],
            [
                'key' => 'injection',
                'title' => 'Injection (SQL, Command, Path, SSRF)',
                'title_th' => 'การฉีดคำสั่งอันตราย (SQLi, Command, Path Traversal, SSRF)',
                'summary_th' => 'ไล่ข้อมูลจาก Request ไปยัง Query Builder (DB::raw), exec/shell_exec, File Path หรือ Http::get ไปยัง URL ภายนอก',
                'hospital_focus' => 'ตรวจรายงาน HOSxP (raw SQL), การอัปโหลด/ดาวน์โหลดเอกสาร, และ URL Sync ภายนอก',
                'fortigate_angle' => 'เปิด IPS Signature ป้องกัน SQLi/RCE และจำกัด Egress จาก Web Server ออกอินเทอร์เน็ต',
            ],
            [
                'key' => 'client_side',
                'title' => 'Client-Side Security (XSS, CSP & DOM)',
                'title_th' => 'ความปลอดภัยฝั่งเบราว์เซอร์ (XSS, CSP และ DOM)',
                'summary_th' => 'ตรวจ Content-Security-Policy, dangerouslySetInnerHTML, Blade {!! !!} และการใช้ localStorage เก็บข้อมูลละเอียดอ่อน',
                'hospital_focus' => 'ตรวจ SecurityHeaders.php (CSP unsafe-inline/unsafe-eval), หน้า Blade (/tv) และ React Components',
                'fortigate_angle' => 'เสริมการตรวจจับ XSS/Malicious Payload ด้วย FortiGate IPS/WAF Policy',
            ],
            [
                'key' => 'crypto_secrets',
                'title' => 'Cryptography, Tokens & Secrets',
                'title_th' => 'การเข้ารหัส, โทเคน และความลับในระบบ',
                'summary_th' => 'ตรวจ Hardcoded API Token/Password, การปิด verify_ssl ใน Http Client, ความแข็งแรงของ Webhook Secret และ Log ที่อาจบันทึกความลับ',
                'hospital_focus' => 'ตรวจ .env, FORTIGATE_API_TOKEN, FORTIGATE_VERIFY_SSL และไฟล์ใน public/',
                'fortigate_angle' => 'ใช้ Certificate จริงให้ FortiGate Management API และจำกัด Trusted Host ที่เรียก API',
            ],
            [
                'key' => 'resource_exhaustion',
                'title' => 'Resource Exhaustion & Availability',
                'title_th' => 'การใช้ทรัพยากรเกินพิกัดและการโจมตีให้ระบบช้า (DoS)',
                'summary_th' => 'ตรวจ Endpoint ที่ Query หนักโดยไม่มี Limit/Rate Limit, การอัปโหลดไฟล์ใหญ่, และการทำงานของ Syslog/Polling Daemon',
                'hospital_focus' => 'ตรวจ Rate Limiting บน Login/Export/Search, FortiGate Syslog UDP 5514 และ Memory Log Retention',
                'fortigate_angle' => 'ตั้ง FortiGate DoS Policy (SYN/UDP/HTTP Flood) และจำกัด Connection Rate ต่อ IP',
            ],
            [
                'key' => 'obvious_exposures',
                'title' => 'Obvious Exposures & Misconfiguration',
                'title_th' => 'ช่องโหว่พื้นฐานและการตั้งค่าผิดพลาดที่มองข้ามง่าย',
                'summary_th' => 'ตรวจ APP_DEBUG=true บน Production, ไฟล์ชั่วคราวใน public/, Endpoint ทดสอบที่ลืมลบ และ Dependency ที่มี CVE',
                'hospital_focus' => 'ตรวจ .env, public/, routes/web.php (/dev/*), composer.lock และ package.json',
                'fortigate_angle' => 'ซ่อน Server Banner และบล็อกการสแกน Path ยอดนิยม (/.env, /.git, /phpinfo.php)',
            ],
        ];
    }

    /** @return list<array<string, string>> */
    public function promptTemplates(): array
    {
        return [
            [
                'key' => 'quick',
                'title' => 'สแกนด่วนแบบครอบคลุม (Quick Audit)',
                'description' => 'เหมาะสำหรับตรวจเช็กรอบสั้นหลังแก้โค้ดสำคัญ ใช้เวลาไม่นานและได้ไฟล์ findings.json นำเข้าหน้านี้ได้ทันที',
                'prompt' => "ใช้ skill security-audit (โหมด Full audit, profile: quick) ตรวจสอบโปรเจกต์ d:\\Xampp\\htdocs\\sss\\my-app โฟกัสที่ routes/web.php, bootstrap/app.php, app/Http/Middleware/ และ app/Http/Controllers/Firewall/ แล้วสรุปปัญหาเป็นภาษาไทยพร้อมส่งออก findings.json ตาม report-schema.json เพื่อนำเข้าในหน้า /firewall/security-audit",
            ],
            [
                'key' => 'web_auth',
                'title' => 'ตรวจ Auth, Session, CSRF & Access Control',
                'description' => 'เน้นเจาะลึกสิทธิ์การเข้าถึง API, Middleware, CSRF Exceptions และ Webhook Endpoints',
                'prompt' => "ใช้ skill security-audit ร่วมกับ WEB-PROTOCOL-AND-AUTH.md ตรวจขอบเขตสิทธิ์และ Authentication ของ Laravel + Inertia ใน d:\\Xampp\\htdocs\\sss\\my-app โดยเฉพาะ routes ที่อยู่นอก auth, validateCsrfTokens except, Spatie permissions และ FirewallController แล้วสร้าง findings.json",
            ],
            [
                'key' => 'pdpa_hosxp',
                'title' => 'ตรวจ PDPA, ข้อมูลผู้ป่วย และกฎ Read-Only HOSxP',
                'description' => 'ตรวจการป้องกัน HN/CID/ชื่อ-สกุล ตาม พ.ร.บ. คุ้มครองข้อมูลส่วนบุคคล และการแยกฐานข้อมูล HOSxP',
                'prompt' => "ใช้ skill security-audit ร่วมกับ DATA-ISOLATION-AND-LIFECYCLE.md ตรวจการปกปิดข้อมูลส่วนบุคคล (PiiMask / MaskPiiResponse), การ Export รายงาน และการรับประกันว่า connection 'hosxp' ถูกใช้งานแบบ Read-Only เท่านั้นใน d:\\Xampp\\htdocs\\sss\\my-app แล้วส่งออก findings.json",
            ],
            [
                'key' => 'full_standard',
                'title' => 'ตรวจเต็มรูปแบบ 6 ขั้นตอน (Standard 6-Phase Audit)',
                'description' => 'รันครบทั้ง Recon → Hunting → Independent Validation → findings.json → Verification → Report',
                'prompt' => "ใช้ skill security-audit (Full audit mode, profile: standard) ตรวจสอบระบบทั้งหมดใน d:\\Xampp\\htdocs\\sss\\my-app ปฏิบัติตามขั้นตอน 1-6 อย่างเคร่งครัด ตรวจสอบความถูกต้องด้วย validate-findings.cjs และ validate-coverage-ledger.cjs แล้วแจ้ง path ของ findings.json เพื่อนำเข้าในระบบ FortiGate Security Audit",
            ],
        ];
    }

    /** @return list<array<string, string>> */
    public function channelsInfo(): array
    {
        return [
            [
                'key' => 'web_ui',
                'title' => '1. หน้าเว็บโมดูลไฟร์วอลล์ (/firewall/security-audit)',
                'desc' => 'กดสแกนระบบเว็บแอป + Log FortiGate ได้ทันที ดูคำอธิบายภาษาไทย สร้างกฎ FortiGate CLI, กดเพิ่มเข้า Blacklist 1 คลิก และดาวน์โหลดไฟล์ .txt / .md',
            ],
            [
                'key' => 'shortcuts',
                'title' => '2. ทางลัดจากแดชบอร์ดไฟร์วอลล์ และ IM Security',
                'desc' => 'แสดงการ์ดแจ้งจำนวนจุดเสี่ยงที่ยังเปิดอยู่บนหน้าหลักไฟร์วอลล์ (/firewall) และปุ่มเชื่อมโยงจากหน้า Security & PDPA (/im/security)',
            ],
            [
                'key' => 'skill_bridge',
                'title' => '3. เชื่อมต่อ Antigravity Skill (cloudflare/security-audit-skill)',
                'desc' => 'คัดลอก Prompt สำเร็จรูปไปสั่ง AI Agent รันแล้วกดดึงไฟล์ findings.json ล่าสุดจากโฟลเดอร์ผลลัพธ์ของ Skill หรืออัปโหลดเข้ามาได้เลย',
            ],
            [
                'key' => 'scheduler_chat',
                'title' => '4. ตั้งเวลาสแกนอัตโนมัติ + แจ้งเตือนเข้า S-Chat',
                'desc' => 'คำสั่ง php artisan firewall:security-audit --notify ใน Scheduler ตรวจอัตโนมัติและส่งการ์ดสรุปเข้าห้องแชทแผนกสารสนเทศเมื่อพบ Critical/High',
            ],
            [
                'key' => 'webhook_api',
                'title' => '5. Webhook API สำหรับ CI/CD หรือสคริปต์ภายนอก',
                'desc' => 'ส่ง findings.json เข้ามาที่ POST /api/firewall/security-audit/ingest พร้อม Header X-Audit-Token หรือ Bearer Token (ตั้งค่า FIREWALL_AUDIT_INGEST_TOKEN ใน .env)',
            ],
        ];
    }

    public function resolveSkillDirectory(): ?string
    {
        $candidates = array_filter([
            config('fortigate.audit.skill_dir'),
            $this->userHomeDirectory().DIRECTORY_SEPARATOR.'.gemini'.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'skills'.DIRECTORY_SEPARATOR.'security-audit',
            'C:\\Users\\Karntasin\\.gemini\\config\\skills\\security-audit',
        ]);

        foreach ($candidates as $dir) {
            if (is_string($dir) && $dir !== '' && is_dir($dir)) {
                return $dir;
            }
        }

        return null;
    }

    public function userHomeDirectory(): string
    {
        $home = getenv('USERPROFILE') ?: getenv('HOME') ?: '';
        if ($home !== '' && is_dir($home)) {
            return rtrim($home, "\\/");
        }

        return 'C:\\Users\\Karntasin';
    }
}
