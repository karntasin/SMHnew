export interface EnvAsset {
    id: number;
    name: string;
    stock_number?: string | null;
    serial_number?: string | null;
    brand?: string | null;
    model?: string | null;
    price?: number | null;
    location?: string | null;
    issue_location?: string | null;
    risk_level?: 'A' | 'B' | 'C' | 'N' | string;
    registry_status?: string | null;
    purchase_date?: string | null;
    warranty_expiry?: string | null;
    delivery_date?: string | null;
    status_note?: string | null;
    image_path?: string | null;
}

export interface MaintenancePart {
    id: string;
    name: string;
    cycle_months: number;
    last_replaced_date?: string | null;
    next_due_date?: string | null;
    status?: 'normal' | 'due_soon' | 'overdue' | 'not_set';
    days_remaining?: number | null;
}

export interface MasterPartPreset {
    id: string;
    name: string;
    default_cycle_months: number;
}

export interface QualityMedicalProfile {
    id: number;
    env_asset_id: number;
    device_category?: string | null;
    risk_level: 'A' | 'B' | 'C' | 'N';
    pm_cycle_months: number;
    last_pm_date?: string | null;
    next_pm_date?: string | null;
    maintenance_parts?: MaintenancePart[];
    maintenance_parts_with_status?: MaintenancePart[];
    parts_status?: 'normal' | 'due_soon' | 'overdue' | 'not_applicable';
    battery_replace_cycle_months?: number | null;
    last_battery_replace_date?: string | null;
    next_battery_replace_date?: string | null;
    gasket_replace_cycle_months?: number | null;
    last_gasket_replace_date?: string | null;
    next_gasket_replace_date?: string | null;
    calibration_cycle_months?: number | null;
    last_calibration_date?: string | null;
    next_calibration_date?: string | null;
    default_template_id?: number | null;
    qr_token: string;
    qr_url?: string;
    notes?: string | null;
    is_active: boolean;
    pm_status: 'normal' | 'due_soon' | 'overdue' | 'pending_schedule';
    battery_status: 'normal' | 'due_soon' | 'overdue' | 'not_applicable';
    gasket_status: 'normal' | 'due_soon' | 'overdue' | 'not_applicable';
    calibration_status: 'normal' | 'due_soon' | 'overdue' | 'not_applicable';
    asset?: EnvAsset;
    default_template?: ChecklistTemplate;
    inspections?: InspectionRecord[];
}

export interface ChecklistItem {
    id: string;
    title: string;
    description?: string;
    type: 'pass_fail' | 'number' | 'text';
    unit?: string;
    min_value?: number;
    max_value?: number;
    is_required?: boolean;
}

export interface ChecklistTemplate {
    id: number;
    name: string;
    category?: string | null;
    risk_level?: string | null;
    items: ChecklistItem[];
    is_default: boolean;
    is_active: boolean;
    profiles_count?: number;
    inspections_count?: number;
}

export interface InspectionRecord {
    id: number;
    profile_id: number;
    env_asset_id: number;
    inspection_type: 'pm' | 'routine' | 'calibration' | 'battery_gasket' | 'emergency';
    type_label?: string;
    inspection_date: string;
    inspector_id?: number | null;
    inspector_name: string;
    template_id?: number | null;
    template?: { id: number; name: string };
    overall_result: 'pass' | 'fail' | 'conditional_pass' | 'needs_repair';
    result_label?: string;
    checklist_results?: Array<{
        item_id: string;
        title: string;
        status: 'pass' | 'fail' | 'na';
        value?: string | number;
        note?: string;
    }>;
    action_battery_replaced: boolean;
    action_gasket_replaced: boolean;
    action_calibrated: boolean;
    replaced_parts?: Array<{
        id: string;
        name: string;
        cycle_months?: number;
        next_due_date?: string;
    }>;
    findings?: string | null;
    recommendations?: string | null;
    photo_path?: string | null;
    photo_url?: string | null;
    photo_notes?: string | null;
    created_at?: string;
    asset?: EnvAsset;
}

export interface DashboardMetrics {
    summary: {
        total: number;
        normal: number;
        due_soon: number;
        overdue: number;
        inspected_this_month: number;
    };
    action_alerts: {
        parts_due?: number;
        parts_overdue?: number;
        due_part_names?: Record<string, number>;
        battery_due: number;
        battery_overdue: number;
        gasket_due: number;
        gasket_overdue: number;
        cal_due: number;
    };
    by_risk: {
        A: number;
        B: number;
        C: number;
        N: number;
    };
    urgent_actions: QualityMedicalProfile[];
    recent_inspections: InspectionRecord[];
}

export interface UserOption {
    id: number;
    name: string;
    position?: string | null;
    label: string;
}

/**
 * แปลงวันที่ ISO / Y-m-d ให้เป็นวันที่ไทยสั้นกะทัดรัด (เช่น 19 ม.ค. 2570)
 * ตัดเวลาและ ISO string (เช่น T17:00:00.000000Z) ออกทั้งหมด
 */
export function formatThaiDate(dateStr?: string | null): string {
    if (!dateStr) return '-';
    try {
        const clean = String(dateStr).split('T')[0];
        const parts = clean.split('-');
        if (parts.length === 3) {
            const year = parseInt(parts[0], 10);
            const month = parseInt(parts[1], 10) - 1;
            const day = parseInt(parts[2], 10);
            const months = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
            const thaiYear = year + 543;
            return `${day} ${months[month]} ${thaiYear}`;
        }
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return clean;
        const months = ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
        return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear() + 543}`;
    } catch {
        return String(dateStr).split('T')[0];
    }
}
