<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    EllipsisVertical,
    KeyRound,
    Pencil,
    Plus,
    Search,
    ShieldCheck,
    Trash2,
    UserRound,
    UserRoundCheck,
    UserRoundX,
} from '@lucide/vue';
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUserManagement } from '@/composables/useUserManagement';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { index as usersIndex } from '@/routes/users';
import PasswordResetDialog from './PasswordResetDialog.vue';
import LobbyDeviceFormDialog from './LobbyDeviceFormDialog.vue';
import UserActionDialog from './UserActionDialog.vue';
import UserFormDialog from './UserFormDialog.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Pengguna',
                href: usersIndex(),
            },
        ],
    },
});

const {
    users,
    pagination,
    superAdminCount,
    currentPage,
    searchText,
    roleFilter,
    statusFilter,
    isLoading,
    pageError,
    pageErrorRequestId,
    successMessage,
    pendingAction,
    mutationError,
    isUserFormDialogOpen,
    editingUser,
    userForm,
    userFormErrors,
    isPasswordVisible,
    actionTarget,
    userAction,
    isUserActionDialogOpen,
    resettingUser,
    resetPasswordForm,
    resetPasswordError,
    resetPasswordFieldError,
    isResetPasswordVisible,
    isResetPasswordDialogOpen,
    isLobbyDeviceDialogOpen,
    lobbyDeviceForm,
    lobbyDeviceErrors,
    isBusy,
    load,
    applyFilters,
    clearFilters,
    openCreateDialog,
    openEditDialog,
    generateFormPassword,
    generateResetPassword,
    submitUserForm,
    openUserActionDialog,
    confirmUserAction,
    activateUser,
    openResetPasswordDialog,
    openLobbyDeviceEditDialog,
    submitLobbyDeviceEdit,
    submitResetPassword,
} = useUserManagement();

const pageErrors = computed(() =>
    pageError.value !== null ? [pageError.value] : [],
);
const pageCount = computed(() => pagination.value?.last_page ?? 1);
const rangeText = computed(() => {
    if (pagination.value === null || pagination.value.total === 0) {
        return 'Belum ada akun yang sesuai.';
    }

    const first =
        (pagination.value.current_page - 1) * pagination.value.per_page + 1;
    const last = Math.min(
        first + pagination.value.per_page - 1,
        pagination.value.total,
    );

    return `Menampilkan ${first} sampai ${last} dari ${pagination.value.total} akun`;
});

const thClass =
    'whitespace-nowrap px-4 py-3 font-label text-xs font-bold tracking-[0.12em] text-white uppercase';
const tdClass = 'px-4 py-3 align-top';

function lastLoginText(lastLoginAt: string | null): string {
    if (lastLoginAt === null) {
        return 'Belum pernah masuk';
    }

    return `${formatDateId(lastLoginAt)}, ${formatTimeWib(lastLoginAt)}`;
}

onMounted(() => {
    void load(1);
});
</script>

<template>
    <Head title="Pengguna" />

    <h1 class="sr-only">Pengguna</h1>

    <div class="flex min-w-0 flex-col gap-6">
        <Heading
            variant="small"
            title="Pengguna"
            description="Kelola akun Admin dan atur ulang kata sandi akun lobi."
        />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <Badge
                    v-if="superAdminCount !== null"
                    variant="secondary"
                    class="min-h-8 tabular-nums"
                >
                    {{ superAdminCount }} Super Admin
                </Badge>
                <p class="text-sm text-muted-foreground">
                    Akun Super Admin dilindungi dari perubahan.
                </p>
            </div>
            <Button
                type="button"
                class="min-h-11 w-full sm:w-auto"
                :disabled="isBusy"
                @click="openCreateDialog"
            >
                <Plus aria-hidden="true" />
                Tambah Admin
            </Button>
        </div>

        <p
            v-if="successMessage !== null"
            class="rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-3 text-sm font-medium text-success"
            role="status"
        >
            {{ successMessage }}
        </p>

        <p
            v-if="
                mutationError !== null &&
                !isUserFormDialogOpen &&
                !isUserActionDialogOpen &&
                !isResetPasswordDialogOpen &&
                !isLobbyDeviceDialogOpen
            "
            class="rounded-lg border border-destructive/25 bg-destructive/5 p-3 text-sm font-medium text-destructive"
            role="alert"
        >
            {{ mutationError }}
        </p>

        <Card
            class="min-w-0 border-t-2 border-border border-t-brand-gold bg-card"
        >
            <CardHeader>
                <CardTitle class="text-lg">Daftar akun</CardTitle>
                <CardDescription>
                    Peran dan status akun menentukan akses ke aplikasi.
                </CardDescription>
            </CardHeader>

            <CardContent class="min-w-0 space-y-5">
                <form
                    class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(12rem,1fr)_minmax(10rem,0.6fr)_minmax(10rem,0.6fr)_auto]"
                    @submit.prevent="applyFilters"
                >
                    <div class="grid gap-2 sm:col-span-2 xl:col-span-1">
                        <Label for="user-search">Cari nama atau email</Label>
                        <Input
                            id="user-search"
                            v-model="searchText"
                            class="min-h-11"
                            type="search"
                            autocomplete="off"
                            placeholder="Nama atau email"
                            :disabled="pendingAction !== null"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label for="user-role-filter">Peran</Label>
                        <Select
                            v-model="roleFilter"
                            :disabled="pendingAction !== null"
                        >
                            <SelectTrigger
                                id="user-role-filter"
                                class="min-h-11 w-full bg-background"
                            >
                                <SelectValue placeholder="Semua peran" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all" class="min-h-11">
                                    Semua peran
                                </SelectItem>
                                <SelectItem
                                    value="super_admin"
                                    class="min-h-11"
                                >
                                    Super Admin
                                </SelectItem>
                                <SelectItem value="admin" class="min-h-11">
                                    Admin
                                </SelectItem>
                                <SelectItem
                                    value="lobby_device"
                                    class="min-h-11"
                                >
                                    Perangkat Lobi
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="user-status-filter">Status</Label>
                        <Select
                            v-model="statusFilter"
                            :disabled="pendingAction !== null"
                        >
                            <SelectTrigger
                                id="user-status-filter"
                                class="min-h-11 w-full bg-background"
                            >
                                <SelectValue placeholder="Semua status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all" class="min-h-11">
                                    Semua status
                                </SelectItem>
                                <SelectItem value="active" class="min-h-11">
                                    Aktif
                                </SelectItem>
                                <SelectItem value="inactive" class="min-h-11">
                                    Nonaktif
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11 rounded-md border shadow-xs"
                        :disabled="pendingAction !== null"
                        @click="clearFilters"
                    >
                        Muat ulang
                    </Button>
                </form>

                <AlertError
                    v-if="pageError !== null"
                    :errors="pageErrors"
                    :request-id="pageErrorRequestId"
                />

                <Card
                    v-if="isLoading && users.length === 0"
                    class="border-border bg-muted/40 shadow-none"
                >
                    <CardContent>
                        <p
                            class="py-5 text-sm text-muted-foreground"
                            role="status"
                        >
                            Memuat daftar pengguna...
                        </p>
                    </CardContent>
                </Card>

                <div
                    v-else-if="pageError !== null && users.length === 0"
                    class="flex flex-col items-start gap-3 rounded-lg border border-border bg-muted/40 p-5"
                >
                    <p class="text-sm text-foreground">
                        Daftar pengguna belum dapat dimuat.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11"
                        :disabled="isBusy"
                        @click="load(currentPage)"
                    >
                        Coba Lagi
                    </Button>
                </div>

                <template v-else>
                    <p
                        v-if="isLoading"
                        class="text-sm text-muted-foreground"
                        role="status"
                    >
                        Memperbarui daftar...
                    </p>

                    <div
                        v-if="users.length === 0"
                        class="flex flex-col items-center gap-3 rounded-lg bg-muted/40 p-7 text-center"
                    >
                        <UserRound
                            class="size-9 text-brand-red"
                            aria-hidden="true"
                        />
                        <div class="grid gap-1">
                            <p class="font-semibold text-foreground">
                                Belum ada akun yang sesuai
                            </p>
                            <p class="max-w-sm text-sm text-muted-foreground">
                                Ubah filter pencarian atau tambahkan akun Admin
                                baru.
                            </p>
                        </div>
                        <Button
                            v-if="
                                roleFilter === 'all' &&
                                statusFilter === 'all' &&
                                searchText.trim() === ''
                            "
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="isBusy"
                            @click="openCreateDialog"
                        >
                            Tambah Admin
                        </Button>
                        <Button
                            v-else
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="isBusy"
                            @click="clearFilters"
                        >
                            Atur ulang filter
                        </Button>
                    </div>

                    <div
                        v-else
                        class="min-w-0 overflow-x-auto rounded-lg border border-border"
                    >
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <caption class="sr-only">
                                Daftar akun, status, sesi, dan tindakan yang
                                tersedia
                            </caption>
                            <thead>
                                <tr class="bg-brand-red">
                                    <th scope="col" :class="thClass">
                                        Pengguna
                                    </th>
                                    <th scope="col" :class="thClass">Peran</th>
                                    <th scope="col" :class="thClass">Status</th>
                                    <th scope="col" :class="thClass">Sesi</th>
                                    <th scope="col" :class="thClass">
                                        Masuk terakhir
                                    </th>
                                    <th scope="col" :class="thClass">
                                        Perangkat
                                    </th>
                                    <th scope="col" :class="thClass">
                                        Tindakan
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="user in users"
                                    :key="user.id"
                                    class="border-b border-gray-200 last:border-b-0 even:bg-gray-50"
                                >
                                    <td :class="tdClass">
                                        <p
                                            class="max-w-56 font-semibold break-words text-foreground"
                                        >
                                            {{ user.name }}
                                        </p>
                                        <p
                                            class="mt-1 max-w-56 text-xs break-all text-muted-foreground"
                                        >
                                            {{ user.email }}
                                        </p>
                                    </td>
                                    <td :class="tdClass">
                                        <Badge
                                            v-if="
                                                user.role.code === 'super_admin'
                                            "
                                            variant="outline"
                                            class="border-brand-gold bg-[rgba(230,184,0,0.12)] text-foreground"
                                        >
                                            <ShieldCheck aria-hidden="true" />
                                            {{ user.role.label }}
                                        </Badge>
                                        <Badge v-else variant="secondary">
                                            {{ user.role.label }}
                                        </Badge>
                                        <Badge
                                            v-if="
                                                user.role.code === 'super_admin'
                                            "
                                            variant="secondary"
                                            class="mt-1 block w-fit"
                                        >
                                            Dilindungi
                                        </Badge>
                                        <p
                                            v-if="
                                                user.role.code ===
                                                    'lobby_device' &&
                                                user.device_name !== null
                                            "
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            {{ user.device_name }}
                                        </p>
                                    </td>
                                    <td :class="tdClass">
                                        <Badge
                                            v-if="user.is_active"
                                            variant="outline"
                                            class="border-[rgba(21,128,61,0.2)] bg-[rgba(21,128,61,0.1)] text-success"
                                        >
                                            Aktif
                                        </Badge>
                                        <Badge v-else variant="secondary">
                                            Nonaktif
                                        </Badge>
                                        <p
                                            v-if="user.must_change_password"
                                            class="mt-1 text-xs text-warning"
                                        >
                                            Wajib ganti kata sandi
                                        </p>
                                    </td>
                                    <td :class="tdClass">
                                        <span
                                            v-if="user.has_active_session"
                                            class="font-medium whitespace-nowrap text-success"
                                        >
                                            Sesi aktif
                                        </span>
                                        <span
                                            v-else
                                            class="whitespace-nowrap text-muted-foreground"
                                        >
                                            Tidak ada sesi
                                        </span>
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        <p>
                                            {{
                                                lastLoginText(
                                                    user.last_login_at,
                                                )
                                            }}
                                        </p>
                                        <p
                                            v-if="user.last_login_ip !== null"
                                            class="mt-1 text-xs text-muted-foreground"
                                        >
                                            {{ user.last_login_ip }}
                                        </p>
                                    </td>
                                    <td :class="tdClass">
                                        <template
                                            v-if="
                                                user.role.code ===
                                                'lobby_device'
                                            "
                                        >
                                            <p
                                                class="font-medium text-foreground"
                                            >
                                                {{
                                                    user.device_name ??
                                                    'Perangkat Lobi'
                                                }}
                                            </p>
                                            <p
                                                class="mt-1 text-xs text-muted-foreground tabular-nums"
                                            >
                                                {{ user.device_code ?? '-' }}
                                            </p>
                                        </template>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                            >-</span
                                        >
                                    </td>
                                    <td :class="tdClass" class="text-right">
                                        <DropdownMenu
                                            v-if="user.role.code === 'admin'"
                                        >
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    class="min-h-11 min-w-11"
                                                    :disabled="isBusy"
                                                    :aria-label="`Tindakan untuk ${user.name}`"
                                                >
                                                    <EllipsisVertical
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                class="w-48"
                                            >
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openEditDialog(user)
                                                    "
                                                >
                                                    <Pencil
                                                        aria-hidden="true"
                                                    />
                                                    Ubah
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openResetPasswordDialog(
                                                            user,
                                                        )
                                                    "
                                                >
                                                    <KeyRound
                                                        aria-hidden="true"
                                                    />
                                                    Reset kata sandi
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    v-if="user.is_active"
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openUserActionDialog(
                                                            user,
                                                            'deactivate',
                                                        )
                                                    "
                                                >
                                                    <UserRoundX
                                                        aria-hidden="true"
                                                    />
                                                    Nonaktifkan
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    v-else
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="activateUser(user)"
                                                >
                                                    <UserRoundCheck
                                                        aria-hidden="true"
                                                    />
                                                    Aktifkan
                                                </DropdownMenuItem>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer text-danger focus:text-danger"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openUserActionDialog(
                                                            user,
                                                            'delete',
                                                        )
                                                    "
                                                >
                                                    <Trash2
                                                        aria-hidden="true"
                                                    />
                                                    Hapus
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <DropdownMenu
                                            v-else-if="
                                                user.role.code ===
                                                'lobby_device'
                                            "
                                        >
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    class="min-h-11 min-w-11"
                                                    :disabled="isBusy"
                                                    :aria-label="`Tindakan untuk ${user.name}`"
                                                >
                                                    <EllipsisVertical
                                                        aria-hidden="true"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="end"
                                                class="w-48"
                                            >
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openLobbyDeviceEditDialog(
                                                            user,
                                                        )
                                                    "
                                                >
                                                    <Pencil
                                                        aria-hidden="true"
                                                    />
                                                    Ubah perangkat
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openResetPasswordDialog(
                                                            user,
                                                        )
                                                    "
                                                >
                                                    <KeyRound
                                                        aria-hidden="true"
                                                    />
                                                    Reset kata sandi
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <span
                                            v-else
                                            class="text-muted-foreground"
                                        >
                                            Hanya dapat dilihat
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="pagination !== null && users.length > 0"
                        class="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p class="text-sm text-muted-foreground tabular-nums">
                            {{ rangeText }}
                        </p>
                        <div class="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                :disabled="isBusy || currentPage <= 1"
                                :aria-label="`Halaman sebelumnya, halaman ${currentPage} dari ${pageCount}`"
                                @click="load(currentPage - 1)"
                            >
                                <ChevronLeft aria-hidden="true" />
                                Sebelumnya
                            </Button>
                            <span
                                class="min-w-24 text-center text-sm tabular-nums"
                            >
                                {{ currentPage }} / {{ pageCount }}
                            </span>
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11"
                                :disabled="isBusy || currentPage >= pageCount"
                                :aria-label="`Halaman berikutnya, halaman ${currentPage} dari ${pageCount}`"
                                @click="load(currentPage + 1)"
                            >
                                Berikutnya
                                <ChevronRight aria-hidden="true" />
                            </Button>
                        </div>
                    </div>
                </template>
            </CardContent>
        </Card>

        <UserFormDialog
            v-model:open="isUserFormDialogOpen"
            :mode="editingUser === null ? 'create' : 'edit'"
            :form="userForm"
            :errors="userFormErrors"
            :error="mutationError"
            :is-submitting="
                pendingAction === 'create' || pendingAction === 'update'
            "
            :is-password-visible="isPasswordVisible"
            @submit="submitUserForm"
            @generate-password="generateFormPassword"
            @toggle-password-visibility="isPasswordVisible = !isPasswordVisible"
        />

        <UserActionDialog
            v-model:open="isUserActionDialogOpen"
            :action="userAction"
            :user="actionTarget"
            :error="mutationError"
            :is-submitting="pendingAction === userAction"
            @confirm="confirmUserAction"
        />

        <PasswordResetDialog
            v-model:open="isResetPasswordDialogOpen"
            :name="resettingUser?.name ?? null"
            :email="resettingUser?.email ?? null"
            :has-active-session="resettingUser?.has_active_session ?? false"
            :password="resetPasswordForm.password"
            :password-error="resetPasswordFieldError"
            :error="resetPasswordError"
            :is-submitting="pendingAction === 'reset-password'"
            :is-password-visible="isResetPasswordVisible"
            @update:password="resetPasswordForm.password = $event"
            @generate-password="generateResetPassword"
            @toggle-password-visibility="
                isResetPasswordVisible = !isResetPasswordVisible
            "
            @submit="submitResetPassword"
        />

        <LobbyDeviceFormDialog
            v-model:open="isLobbyDeviceDialogOpen"
            mode="edit"
            :form="lobbyDeviceForm"
            :errors="lobbyDeviceErrors"
            :capacity-error="null"
            :mutation-error="mutationError"
            :is-submitting="pendingAction === 'update-device'"
            @submit="submitLobbyDeviceEdit"
        />
    </div>
</template>
