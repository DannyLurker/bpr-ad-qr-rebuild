<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    Activity,
    EllipsisVertical,
    KeyRound,
    MonitorSmartphone,
    Pencil,
    Plus,
    Trash2,
} from '@lucide/vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useLobbyDevices } from '@/composables/useLobbyDevices';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { index } from '@/routes/lobby-devices';
import DeleteLobbyDeviceDialog from './DeleteLobbyDeviceDialog.vue';
import LobbyDeviceFormDialog from './LobbyDeviceFormDialog.vue';
import PasswordResetDialog from './PasswordResetDialog.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Perangkat Kios',
                href: index(),
            },
        ],
    },
});

const {
    devices,
    currentDeviceCount,
    maxLobbyDevices,
    isLoading,
    pageError,
    pageErrorRequestId,
    successMessage,
    pendingAction,
    mutationError,
    capacityError,
    isCreateDialogOpen,
    isEditDialogOpen,
    isDeleteDialogOpen,
    isResetPasswordDialogOpen,
    deletingDevice,
    resettingDevice,
    createForm,
    editForm,
    resetPasswordForm,
    createErrors,
    editErrors,
    resetPasswordFieldError,
    resetPasswordError,
    isResetPasswordVisible,
    isBusy,
    isAtCapacity,
    load,
    openCreateDialog,
    openEditDialog,
    openDeleteDialog,
    openResetPasswordDialog,
    generateResetPassword,
    submitCreate,
    submitEdit,
    confirmDelete,
    submitResetPassword,
} = useLobbyDevices();

const pageErrors = computed(() =>
    pageError.value !== null ? [pageError.value] : [],
);

function lastSeenText(device: {
    last_ip_address: string | null;
    last_seen_at: string | null;
}): string {
    if (device.last_seen_at === null) {
        return device.last_ip_address ?? '-';
    }

    const ipText =
        device.last_ip_address !== null ? `${device.last_ip_address} · ` : '';

    return `${ipText}${formatDateId(device.last_seen_at)}, ${formatTimeWib(device.last_seen_at)}`;
}

const thClass =
    'px-4 py-3 font-label text-xs font-bold tracking-[0.15em] text-white uppercase';
const tdClass = 'px-4 py-3';

onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Perangkat Kios" />

    <h1 class="sr-only">Perangkat Kios</h1>

    <div class="flex flex-col gap-6">
        <Heading
            variant="small"
            title="Perangkat Kios"
            description="Kelola perangkat kios dan akun login kiosnya. Perangkat baru dibuat beserta akunnya dalam satu langkah."
        />

        <div class="flex flex-wrap items-center gap-3">
            <Button
                type="button"
                class="min-h-11"
                :disabled="isBusy || isAtCapacity"
                data-test="create-lobby-device-button"
                @click="openCreateDialog"
            >
                <Plus aria-hidden="true" />
                Tambah Perangkat
            </Button>
            <p v-if="isAtCapacity" class="text-sm text-warning" role="note">
                Batas jumlah perangkat telah tercapai. Perangkat baru tidak
                dapat ditambahkan sampai jumlahnya turun di bawah batas.
            </p>
        </div>

        <p
            v-if="successMessage !== null"
            class="rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-3 text-sm font-medium text-success"
            role="status"
        >
            {{ successMessage }}
        </p>

        <Card
            v-if="isLoading && devices.length === 0"
            class="border-border bg-card"
        >
            <CardContent>
                <p class="py-6 text-sm text-muted-foreground" role="status">
                    Memuat perangkat kios...
                </p>
            </CardContent>
        </Card>

        <template v-else-if="pageError !== null && devices.length === 0">
            <AlertError :errors="pageErrors" :request-id="pageErrorRequestId" />
            <div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="isBusy"
                    @click="load"
                >
                    Coba Lagi
                </Button>
            </div>
        </template>

        <template v-else>
            <AlertError
                v-if="pageError !== null"
                :errors="pageErrors"
                :request-id="pageErrorRequestId"
            />

            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Daftar perangkat</CardTitle>
                    <CardDescription>
                        Semua perangkat kios terdaftar beserta akun login
                        kiosnya.
                    </CardDescription>
                    <CardAction>
                        <Badge
                            v-if="isAtCapacity"
                            variant="outline"
                            class="border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] text-warning tabular-nums"
                        >
                            {{ currentDeviceCount }} dari {{ maxLobbyDevices }}
                            perangkat · Batas tercapai
                        </Badge>
                        <Badge v-else variant="secondary" class="tabular-nums">
                            {{ currentDeviceCount }} dari {{ maxLobbyDevices }}
                            perangkat
                        </Badge>
                    </CardAction>
                </CardHeader>

                <CardContent>
                    <div
                        v-if="devices.length === 0"
                        class="flex flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <MonitorSmartphone
                            class="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Belum ada perangkat kios terdaftar. Tambahkan
                            perangkat pertama untuk mulai menghubungkan terminal
                            kios.
                        </p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-160 text-left text-sm">
                            <thead>
                                <tr class="bg-brand-red">
                                    <th :class="thClass">Kode</th>
                                    <th :class="thClass">Nama</th>
                                    <th :class="thClass">Lokasi</th>
                                    <th :class="thClass">IP printer</th>
                                    <th :class="thClass">Email akun</th>
                                    <th :class="thClass">Status</th>
                                    <th :class="thClass">Terakhir terlihat</th>
                                    <th :class="thClass">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="device in devices"
                                    :key="device.id"
                                    class="border-b border-gray-200 last:border-b-0 even:bg-gray-50"
                                >
                                    <td
                                        :class="[
                                            tdClass,
                                            'font-mono font-semibold tabular-nums',
                                        ]"
                                    >
                                        {{ device.device_code }}
                                    </td>
                                    <td :class="tdClass">
                                        <span class="font-medium">{{
                                            device.device_name
                                        }}</span>
                                        <span
                                            v-if="device.has_active_session"
                                            class="mt-1 block"
                                        >
                                            <Badge
                                                variant="outline"
                                                class="border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] text-warning"
                                            >
                                                Sesi aktif
                                            </Badge>
                                        </span>
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'text-muted-foreground',
                                        ]"
                                    >
                                        {{ device.location ?? '-' }}
                                    </td>
                                    <td :class="[tdClass, 'tabular-nums']">
                                        {{ device.printer_ip ?? '-' }}
                                    </td>
                                    <td :class="[tdClass, 'tabular-nums']">
                                        {{ device.user_email ?? '-' }}
                                    </td>
                                    <td :class="tdClass">
                                        <Badge
                                            v-if="device.is_active"
                                            variant="outline"
                                            class="border-[rgba(21,128,61,0.2)] bg-[rgba(21,128,61,0.1)] text-success"
                                        >
                                            Aktif
                                        </Badge>
                                        <Badge v-else variant="secondary">
                                            Nonaktif
                                        </Badge>
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        {{ lastSeenText(device) }}
                                    </td>
                                    <td :class="tdClass">
                                        <DropdownMenu>
                                            <DropdownMenuTrigger as-child>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    class="min-h-11 min-w-11"
                                                    :disabled="isBusy"
                                                    :aria-label="`Aksi untuk ${device.device_name}`"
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
                                                        openResetPasswordDialog(
                                                            device,
                                                        )
                                                    "
                                                >
                                                    <KeyRound
                                                        aria-hidden="true"
                                                    />
                                                    Reset Kata Sandi
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openEditDialog(device)
                                                    "
                                                >
                                                    <Pencil
                                                        aria-hidden="true"
                                                    />
                                                    Ubah
                                                </DropdownMenuItem>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    class="min-h-11 cursor-pointer text-danger focus:text-danger"
                                                    :disabled="isBusy"
                                                    @select="
                                                        openDeleteDialog(device)
                                                    "
                                                >
                                                    <Trash2
                                                        aria-hidden="true"
                                                    />
                                                    Hapus
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <div
                class="flex items-start gap-3 rounded-lg border-l-4 border-brand-orange bg-[rgba(249,250,251,0.4)] p-4"
            >
                <Activity
                    class="mt-0.5 size-5 shrink-0 text-brand-red"
                    aria-hidden="true"
                />
                <p class="text-sm text-muted-foreground">
                    Pembuatan, perubahan, dan penghapusan perangkat dicatat di
                    log aktivitas. Kode perangkat dan email yang terhapus tetap
                    tersimpan untuk keperluan audit.
                </p>
            </div>
        </template>

        <LobbyDeviceFormDialog
            v-model:open="isCreateDialogOpen"
            mode="create"
            :form="createForm"
            :errors="createErrors"
            :capacity-error="capacityError"
            :mutation-error="mutationError"
            :is-submitting="pendingAction === 'create'"
            @submit="submitCreate"
        />

        <LobbyDeviceFormDialog
            v-model:open="isEditDialogOpen"
            mode="edit"
            :form="editForm"
            :errors="editErrors"
            :capacity-error="null"
            :mutation-error="mutationError"
            :is-submitting="pendingAction === 'update'"
            @submit="submitEdit"
        />

        <DeleteLobbyDeviceDialog
            v-model:open="isDeleteDialogOpen"
            :device="deletingDevice"
            :error="mutationError"
            :is-deleting="pendingAction === 'delete'"
            @confirm="confirmDelete"
        />

        <PasswordResetDialog
            v-model:open="isResetPasswordDialogOpen"
            :name="resettingDevice?.device_name ?? null"
            :email="resettingDevice?.user_email ?? null"
            :has-active-session="resettingDevice?.has_active_session ?? false"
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
    </div>
</template>
