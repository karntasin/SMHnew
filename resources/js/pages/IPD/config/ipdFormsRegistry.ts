export type IpdFormCategoryId = 'admission' | 'progress' | 'procedure' | 'discharge';

export interface IpdFormCategory {
    id: IpdFormCategoryId;
    label: string;
    thaiLabel: string;
    description: string;
    accentClass: string;
}

export interface IpdFormDefinition {
    id: string;
    title: string;
    thaiTitle: string;
    shortTitle: string;
    description: string;
    category: IpdFormCategoryId;
    status: 'active' | 'planned';
    indexUrl?: string;
    createUrl?: string;
    icon: 'admission' | 'discharge' | 'progress' | 'order' | 'operative' | 'consult';
    badgeText?: string;
    voiceReady?: boolean;
    /** ลำดับการแสดงผลในแถบคั่นแฟ้ม (Binder Tabs) ของ IPD Chart */
    binderOrder?: number;
    /** สีเส้นขอบซ้ายของแถบคั่นแฟ้มใน IPD Chart */
    binderAccentClass?: string;
    /** สีปุ่ม/Badge ของฟอร์มใน IPD Chart */
    binderButtonClass?: string;
    /** จำนวนหน้ามาตรฐานต่อ 1 ฉบับ */
    pageCount?: number;
}

export const IPD_FORM_CATEGORIES: IpdFormCategory[] = [
    {
        id: 'admission',
        label: 'Admission',
        thaiLabel: 'แรกรับผู้ป่วย',
        description: 'บันทึกซักประวัติ ตรวจร่างกาย และแผนการรักษาแรกรับ',
        accentClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    },
    {
        id: 'progress',
        label: 'Progress & Orders',
        thaiLabel: 'ติดตามอาการ / คำสั่งแพทย์',
        description: 'บันทึกอาการรายวัน (SOAP) และคำสั่งการรักษาผู้ป่วยใน',
        accentClass: 'bg-sky-50 text-sky-700 border-sky-200',
    },
    {
        id: 'procedure',
        label: 'Procedures & Consult',
        thaiLabel: 'หัตถการ / ปรึกษาแพทย์',
        description: 'บันทึกการผ่าตัด หัตถการ และแบบฟอร์มส่งปรึกษาต่างแผนก',
        accentClass: 'bg-violet-50 text-violet-700 border-violet-200',
    },
    {
        id: 'discharge',
        label: 'Discharge',
        thaiLabel: 'จำหน่ายผู้ป่วย',
        description: 'สรุปผลการรักษา การวินิจฉัยสุดท้าย และแผนดูแลต่อเนื่อง',
        accentClass: 'bg-teal-50 text-teal-700 border-teal-200',
    },
];

export const IPD_FORMS_REGISTRY: IpdFormDefinition[] = [
    {
        id: 'admission_note',
        title: 'Admission Note',
        thaiTitle: 'แบบบันทึกการรับผู้ป่วยใน (Admission Note)',
        shortTitle: 'Admission Note',
        description: 'ประวัติแรกรับ การตรวจร่างกาย ผล Lab ปัญหา และแผนการรักษา',
        category: 'admission',
        status: 'active',
        indexUrl: '/ipd/admission-notes',
        createUrl: '/ipd/admission-notes/create',
        icon: 'admission',
        badgeText: 'พร้อมใช้งาน',
        voiceReady: true,
        binderOrder: 20,
        binderAccentClass: 'border-l-emerald-500',
        binderButtonClass: 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100',
        pageCount: 3,
    },
    {
        id: 'inpatient_summary',
        title: 'Admit Summary',
        thaiTitle: 'แบบสรุปข้อมูลผู้ป่วยใน (Admit Summary)',
        shortTitle: 'Admit Summary',
        description: 'สรุปข้อมูลผู้ป่วยใน การวินิจฉัย 5 ประเภท, ICD-10, หัตถการ และการจำหน่าย',
        category: 'admission',
        status: 'active',
        indexUrl: '/ipd/inpatient-summaries',
        createUrl: '/ipd/inpatient-summaries/create',
        icon: 'admission',
        badgeText: 'พร้อมใช้งาน',
        voiceReady: true,
        binderOrder: 10,
        binderAccentClass: 'border-l-purple-500',
        binderButtonClass: 'border-purple-200 bg-purple-50 text-purple-700 hover:bg-purple-100',
        pageCount: 1,
    },
    {
        id: 'progress_note',
        title: 'Doctor Progress Note',
        thaiTitle: 'บันทึกความก้าวหน้าอาการ (Progress Note)',
        shortTitle: 'Progress Note',
        description: 'บันทึกการเยี่ยมตรวจผู้ป่วยรายวันแบบ SOAP (S / O / A / P)',
        category: 'progress',
        status: 'planned',
        icon: 'progress',
        badgeText: 'เตรียมเปิดใช้งานเร็วๆ นี้',
        binderOrder: 30,
        binderAccentClass: 'border-l-sky-400',
    },
    {
        id: 'doctors_order',
        title: "Doctor's Order Sheet",
        thaiTitle: 'ใบคำสั่งการรักษาแพทย์ (Doctor Order)',
        shortTitle: "Doctor's Order",
        description: 'บันทึกคำสั่งการรักษา One Day / Continuous และคำสั่ง Lab/X-ray',
        category: 'progress',
        status: 'planned',
        icon: 'order',
        badgeText: 'เตรียมเปิดใช้งานเร็วๆ นี้',
        binderOrder: 40,
        binderAccentClass: 'border-l-sky-400',
    },
    {
        id: 'operative_note',
        title: 'Operative / Procedure Note',
        thaiTitle: 'บันทึกการผ่าตัดและหัตถการ',
        shortTitle: 'Operative Note',
        description: 'รายละเอียดการทำหัตถการ การผ่าตัด ภาวะแทรกซ้อน และคำแนะนำหลังทำ',
        category: 'procedure',
        status: 'planned',
        icon: 'operative',
        badgeText: 'เตรียมเปิดใช้งานเร็วๆ นี้',
        binderOrder: 50,
        binderAccentClass: 'border-l-violet-400',
    },
    {
        id: 'consultation_note',
        title: 'Consultation Note',
        thaiTitle: 'แบบฟอร์มปรึกษาแพทย์ต่างแผนก',
        shortTitle: 'Consult Note',
        description: 'ส่งปรึกษาและตอบรับคำปรึกษาแพทย์เฉพาะทางภายในโรงพยาบาล',
        category: 'procedure',
        status: 'planned',
        icon: 'consult',
        badgeText: 'เตรียมเปิดใช้งานเร็วๆ นี้',
        binderOrder: 60,
        binderAccentClass: 'border-l-violet-400',
    },
    {
        id: 'discharge_summary',
        title: 'Discharge Summary',
        thaiTitle: 'ใบสรุปผลการรักษาผู้ป่วยใน (Discharge Summary)',
        shortTitle: 'Discharge Summary',
        description: 'สรุปโรค สาเหตุ การรักษา ยากลับบ้าน และการติดตามผลหลังจำหน่าย',
        category: 'discharge',
        status: 'active',
        indexUrl: '/ipd/discharge-summaries',
        createUrl: '/ipd/discharge-summaries/create',
        icon: 'discharge',
        badgeText: 'พร้อมใช้งาน',
        voiceReady: true,
        binderOrder: 70,
        binderAccentClass: 'border-l-teal-500',
        binderButtonClass: 'border-teal-200 bg-teal-50 text-teal-700 hover:bg-teal-100',
        pageCount: 1,
    },
];

export function buildIpdFormUrl(baseUrl: string, ctx?: { an?: string | null; hn?: string | null }): string {
    if (!ctx?.an && !ctx?.hn) {
        return baseUrl;
    }
    const params = new URLSearchParams();
    if (ctx.an) params.set('an', ctx.an);
    if (ctx.hn) params.set('hn', ctx.hn);
    const sep = baseUrl.includes('?') ? '&' : '?';
    return `${baseUrl}${sep}${params.toString()}`;
}
