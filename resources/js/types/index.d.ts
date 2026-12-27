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
    isSuperAdmin?: boolean;
    roles: string[];
    roleLabels?: string[];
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

export interface EmployeeRoleBadge {
    name: string;
    display_name: string;
    is_active: boolean;
}

export interface EmployeeDetail {
    id: number;
    user_id?: number;
    employee_code: string;
    name: string;
    email: string;
    role: RoleName | null;
    roles?: EmployeeRoleBadge[];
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

export type AttendanceStatus = 'clocked_in' | 'on_break' | 'clocked_out';
export type BreakType = 'general' | 'lunch' | 'short';
export type CorrectionType = 'clock_in' | 'clock_out' | 'work_mode' | 'full_session';
export type CorrectionStatus = 'pending' | 'approved' | 'rejected';

export interface BreakItem {
    id: number;
    break_type: BreakType;
    started_at: string;
    ended_at: string | null;
    duration_seconds: number;
}

export interface AttendanceEventItem {
    id: number;
    event_type: string;
    source: string;
    occurred_at: string;
    actor_name: string | null;
    correction_request_id: number | null;
    metadata: Record<string, unknown> | null;
}

export interface AttendanceHistoryItem {
    id: number;
    work_date: string;
    work_mode: WorkMode;
    status: AttendanceStatus;
    clocked_in_at: string;
    clocked_out_at: string | null;
    total_break_seconds: number;
    net_work_seconds: number;
    breaks_count: number;
    pending_corrections_count?: number;
}

export interface TeamAttendanceItem extends AttendanceHistoryItem {
    employee_code: string;
    employee_name: string;
    department: string | null;
}

export interface CorrectionItem {
    id: number;
    attendance_session_id?: number;
    employee_code?: string;
    employee_name?: string;
    work_date?: string;
    correction_type: CorrectionType;
    original_clock_in_at: string;
    original_clock_out_at: string | null;
    original_work_mode: WorkMode;
    requested_clock_in_at: string | null;
    requested_clock_out_at: string | null;
    requested_work_mode: WorkMode | null;
    reason: string;
    status: CorrectionStatus;
    created_at: string | null;
    decided_by: string | null;
    decision_note: string | null;
    decided_at: string | null;
    can_review?: boolean;
}

export type ProjectStatus = 'planned' | 'active' | 'on_hold' | 'completed' | 'archived';
export type ProjectMemberRole = 'lead' | 'member';
export type TaskPriority = 'low' | 'medium' | 'high' | 'critical';
export type TaskStatus = 'todo' | 'in_progress' | 'blocked' | 'completed' | 'cancelled';
export type TaskCommentType = 'comment' | 'progress_update' | 'blocker';

export interface ProjectListItem {
    id: number;
    code: string;
    name: string;
    client_name: string | null;
    status: ProjectStatus;
    starts_on: string | null;
    due_on: string | null;
    members_count: number;
    total_tasks_count: number;
    open_tasks_count: number;
    completed_tasks_count: number;
}

export interface ProjectMemberItem {
    id: number;
    employee_id: number;
    employee_code: string;
    name: string;
    email: string;
    job_title: string | null;
    project_role: ProjectMemberRole;
    joined_at: string;
}

export interface TaskAssigneeItem {
    id: number;
    employee_code: string;
    name: string;
}

export interface TaskListItem {
    id: number;
    title: string;
    priority: TaskPriority;
    status: TaskStatus;
    estimated_hours: string | null;
    due_date: string | null;
    project?: {
        id: number;
        code: string;
        name: string;
    };
    assignees: TaskAssigneeItem[];
}

export interface TaskCommentItem {
    id: number;
    comment_type: TaskCommentType;
    body: string;
    author_name: string;
    created_at: string | null;
}

export interface TaskStatusHistoryItem {
    id: number;
    from_status: TaskStatus | null;
    to_status: TaskStatus;
    changed_by_name: string;
    note: string | null;
    changed_at: string;
}

export type TaskTimerStatus = 'running' | 'paused' | 'stopped';

export interface TrackableTaskOption {
    id: number;
    title: string;
    status: TaskStatus;
    priority: TaskPriority;
    project: {
        id: number;
        code: string;
        name: string;
    };
}

export interface TaskTimeSessionItem {
    id: number;
    work_date: string;
    status: TaskTimerStatus;
    started_at: string;
    ended_at: string | null;
    duration_seconds: number;
    employee?: {
        id: number;
        employee_code: string;
        name: string;
    };
    task: {
        id: number;
        title: string;
    };
    project: {
        id: number;
        code: string;
        name: string;
    };
}

export interface TaskTimeSummaryItem {
    task_id: number;
    task_title: string;
    project_code: string;
    session_count: number;
    finalized_seconds: number;
}

export type DailyReportStatus = 'draft' | 'submitted' | 'approved' | 'changes_requested';

export interface DailyReportListItem {
    id: number;
    work_date: string;
    status: DailyReportStatus;
    submitted_at: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    tasks_count: number;
    is_editable?: boolean;
    employee_code?: string;
    employee_name?: string;
    can_review?: boolean;
}

export interface RoleListItem {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
    guard_name: string;
    permissions_count: number;
    users_count: number;
    is_active: boolean;
    is_system: boolean;
    is_super_admin: boolean;
    created_at: string | null;
    can_edit: boolean;
    can_deactivate: boolean;
    can_activate: boolean;
}

export interface RolePermissionOption {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
    is_active: boolean;
    is_system: boolean;
    is_assigned: boolean;
    can_assign: boolean;
    can_remove: boolean;
}

export interface RolePermissionModule {
    module: string;
    label: string;
    permissions: RolePermissionOption[];
}

export interface RoleAssignedUser {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
}

export interface PermissionListItem {
    id: number;
    name: string;
    display_name: string;
    module: string;
    module_label: string;
    description: string | null;
    guard_name: string;
    roles_count: number;
    direct_users_count: number;
    is_active: boolean;
    is_system: boolean;
    can_edit: boolean;
}

export interface PermissionRoleUsage {
    id: number;
    name: string;
    display_name: string;
    is_active: boolean;
    is_system: boolean;
    users_count: number;
}

export interface PermissionUserUsage {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    via_roles?: Array<{
        name: string;
        display_name: string;
        is_active: boolean;
    }>;
}

export interface UserAccessListItem {
    id: number;
    name: string;
    email: string;
    employee_code: string | null;
    is_active: boolean;
    roles: Array<{
        id: number;
        name: string;
        display_name: string;
        is_active: boolean;
        is_super_admin: boolean;
    }>;
    direct_permissions_count: number;
    effective_permissions_count: number;
}

export interface UserAccessRoleOption {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
    permissions_count: number;
    is_active: boolean;
    is_system: boolean;
    is_super_admin: boolean;
    is_assigned: boolean;
    can_assign: boolean;
    can_remove: boolean;
}

export interface UserDirectPermissionModule {
    module: string;
    label: string;
    permissions: Array<RolePermissionOption & { is_inherited: boolean }>;
}

export interface UserEffectivePermissionItem {
    id: number;
    name: string;
    display_name: string;
    module: string;
    module_label: string;
    description: string | null;
    sources: Array<{
        type: string;
        label: string;
        role_id?: number;
        role_name?: string;
    }>;
}

export interface UserAccessHistoryItem {
    id: number;
    event: string;
    actor: {
        id: number;
        name: string;
        email: string;
    } | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    created_at: string | null;
}




