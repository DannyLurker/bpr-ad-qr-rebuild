import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { dashboard, login } from '@/routes';
import { receiptGenerator } from '@/routes/kiosk';
import { forceChange } from '@/routes/password';
import type { RoleCode, User, UserRole } from '@/types/auth';

export function useAuth() {
    const page = usePage();

    const user = computed<User | null>(() => page.props.auth?.user ?? null);
    const role = computed<UserRole | null>(() => user.value?.role ?? null);
    const roleCode = computed<RoleCode | null>(() => role.value?.code ?? null);

    const isAuthenticated = computed(() => user.value !== null);
    const isSuperAdmin = computed(() => roleCode.value === 'super_admin');
    const isAdmin = computed(() => roleCode.value === 'admin');
    const isLobbyDevice = computed(() => roleCode.value === 'lobby_device');
    const isStaff = computed(
        () => roleCode.value === 'super_admin' || roleCode.value === 'admin',
    );
    const mustChangePassword = computed(
        () => user.value?.must_change_password === true,
    );

    function hasRole(...roles: RoleCode[]): boolean {
        return roleCode.value !== null && roles.includes(roleCode.value);
    }

    const homeUrl = computed<string>(() => {
        if (!user.value) {
            return login.url();
        }

        if (mustChangePassword.value) {
            return forceChange.url();
        }

        if (isLobbyDevice.value) {
            return receiptGenerator.url();
        }

        return dashboard.url();
    });

    return {
        user,
        role,
        roleCode,
        isAuthenticated,
        isSuperAdmin,
        isAdmin,
        isLobbyDevice,
        isStaff,
        mustChangePassword,
        hasRole,
        homeUrl,
    };
}
