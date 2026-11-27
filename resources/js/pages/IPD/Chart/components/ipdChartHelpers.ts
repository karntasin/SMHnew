import type { InkStroke } from './SheetInkOverlay';
import type { ChartTextBlock } from './SheetTypedTextOverlay';

export interface ChartPatientInfo {
    hn: string;
    an: string | null;
    patient_name: string;
    age: string | null;
    gender: string | null;
    affiliation: string | null;
    ward: string | null;
    pttype: string | null;
    admit_date: string | null;
    dc_date: string | null;
}

export interface ChartRevisionChange {
    field: string;
    label: string;
    before: string | null;
    after: string | null;
}

export type ChartRevisionFormType = 'admission_note' | 'discharge_summary' | 'inpatient_summary' | 'chart_annotation';

export interface ChartRevisionItem {
    id: number;
    form_type: ChartRevisionFormType;
    form_id: number;
    an: string | null;
    hn: string;
    version_number: number;
    action: 'created' | 'updated' | 'restored';
    change_summary: string | null;
    changed_fields: ChartRevisionChange[] | null;
    snapshot_data: Record<string, any>;
    edited_by?: number | null;
    editor?: { id: number; name: string } | null;
    created_at: string;
}

export type ChartAnnotationMap = Record<string, InkStroke[]>;
export type ChartTextBlockMap = Record<string, ChartTextBlock[]>;

export interface ChartAdmissionNoteRecord {
    id: number;
    hn: string;
    an: string | null;
    patient_name: string;
    admit_date: string | null;
    doctor_name: string | null;
    doctor_license: string | null;
    provisional_diagnosis: string | null;
    chief_complaint: string | null;
    form_data: Record<string, any>;
    created_at: string;
    updated_at: string;
    creator?: { id: number; name: string } | null;
    updater?: { id: number; name: string } | null;
}

export interface ChartDischargeSummaryRecord {
    id: number;
    hn: string;
    an: string | null;
    patient_name: string;
    admit_date: string | null;
    dc_date: string | null;
    doctor_name: string | null;
    doctor_license: string | null;
    final_diag: string | null;
    cause_of_admission: string | null;
    form_data: Record<string, any>;
    created_at: string;
    updated_at: string;
    creator?: { id: number; name: string } | null;
    updater?: { id: number; name: string } | null;
}

export interface ChartInpatientSummaryRecord {
    id: number;
    hn: string;
    an: string | null;
    patient_name: string;
    admit_date: string | null;
    dc_date: string | null;
    ward?: string | null;
    department?: string | null;
    doctor_name: string | null;
    doctor_license: string | null;
    form_data: Record<string, any>;
    created_at: string;
    updated_at: string;
    creator?: { id: number; name: string } | null;
    updater?: { id: number; name: string } | null;
}

export function getCsrfHeaders(includeJsonContentType = true): Record<string, string> {
    const metaToken =
        typeof document !== 'undefined'
            ? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            : '';

    let cookieToken = '';
    if (typeof document !== 'undefined') {
        const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
        if (match) {
            cookieToken = decodeURIComponent(match[1]);
        }
    }

    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    if (includeJsonContentType) {
        headers['Content-Type'] = 'application/json';
    }
    if (metaToken) {
        headers['X-CSRF-TOKEN'] = metaToken;
    } else if (cookieToken) {
        headers['X-XSRF-TOKEN'] = cookieToken;
    }
    return headers;
}

export function formatThaiDateTime(value?: string | null): string {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleString('th-TH', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatThaiDate(value?: string | null): string {
    if (!value) return '-';
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleDateString('th-TH', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}
