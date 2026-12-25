export type RoleName = 'admin' | 'manager' | 'employee';
export type WorkMode = 'office' | 'remote';

export interface AuthEmployeeSummary {
    id: number;
    employee_code: string;
    job_title: string | null;
    is_active: boolean;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    roles: RoleName[];
    permissions: string[];
    employee: AuthEmployeeSummary | null;
}

export interface SharedProps {
    [key: string]: unknown;
    app: {
        name: string;
        displayTimezone: string;
    };
    auth: {
        user: AuthUser | null;
    };
    flash: {
        success: string | null;
        error: string | null;
        status: string | null;
    };
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{
        url: string | null;
        label: string;
        active: boolean;
    }>;
}

export interface SelectOption<T extends string = string> {
    value: T;
    label: string;
}

export interface DepartmentOption {
    id: number;
    name: string;
    code: string;
}

export interface ManagerOption {
    id: number;
    label: string;
}

export interface EmployeeListItem {
    id: number;
    employee_code: string;
    name: string;
    email: string;
    role: RoleName | null;
    job_title: string | null;
    department: string | null;
    manager: string | null;
    default_work_mode: WorkMode;
    joined_on: string | null;
    is_active: boolean;
}

export interface EmployeeDetail {
    id: number;
    employee_code: string;
    name: string;
    email: string;
    role: RoleName | null;
    job_title: string | null;
    default_work_mode: WorkMode;
    joined_on: string | null;
    is_active: boolean;
    deactivated_at: string | null;
    department: DepartmentOption | null;
    manager: {
        id: number;
        employee_code: string;
        name: string;
    } | null;
    direct_reports: Array<{
        id: number;
        employee_code: string;
        name: string;
        email: string;
        job_title: string | null;
        is_active: boolean;
    }>;
}

export interface AuditLogItem {
    id: number;
    event: string;
    actor: {
        id: number;
        name: string;
        email: string;
    } | null;
    auditable_type: string | null;
    auditable_id: number | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string | null;
}
