export type RoleCode = 'super_admin' | 'admin' | 'lobby_device';

export type UserRole = {
    id: number;
    code: RoleCode;
    name: string;
};

export type User = {
    id: number;
    name: string;
    email: string;
    is_active: boolean;
    must_change_password: boolean;
    role: UserRole | null;
    avatar?: string;
};

export type Auth = {
    user: User | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
