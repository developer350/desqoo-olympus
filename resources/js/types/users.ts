export type UserStatus = 'active' | 'inactive';

export type UserBulkAction =
    | 'activate'
    | 'deactivate'
    | 'send_reset_link'
    | 'delete';

export type UserSortableColumn =
    | 'name'
    | 'email'
    | 'role'
    | 'is_active'
    | 'last_login_at'
    | 'created_at';

export type SortDirection = 'asc' | 'desc';

export interface UserPermissions {
    update: boolean;
    toggle_status: boolean;
    delete: boolean;
    send_reset_link: boolean;
}

export interface UserRecord {
    id: number;
    name: string;
    email: string;
    role: string | null;
    role_label: string;
    is_active: boolean;
    status: UserStatus;
    is_system: boolean;
    last_login_at: string | null;
    last_login_formatted: string | null;
    created_at: string | null;
    created_at_formatted: string | null;
    is_self: boolean;
    can: UserPermissions;
}

export interface UserFiltersState {
    search: string;
    role: string;
    status: 'all' | UserStatus;
    sort: UserSortableColumn;
    direction: SortDirection;
    per_page: number;
}

export interface RoleOption {
    value: string;
    label: string;
    privileged: boolean;
}

export interface UserSummary {
    total: number;
    active: number;
    inactive: number;
    admins: number;
}

export interface PaginationLinkItem {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedUsers {
    data: UserRecord[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        links: PaginationLinkItem[];
        path: string;
        per_page: number;
        to: number | null;
        total: number;
    };
}

export interface UserFormPayload {
    name: string;
    email: string;
    role: string;
    is_active: boolean;
    password?: string;
    password_confirmation?: string;
}
