export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string | null;
    role_label: string | null;
    is_active: boolean;
    permissions: string[];
}

export interface AuthData {
    user: AuthUser | null;
    can: {
        manage_users: boolean;
    };
}

export interface FlashProps {
    status: string | null;
    success: string | null;
    warning: string | null;
    error: string | null;
}

export interface SharedPageProps {
    auth: AuthData;
    flash: FlashProps;
    appName: string;
    errors: Record<string, string>;
}
