<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useLobbyDevices } from '@/composables/useLobbyDevices';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { index } from '@/routes/lobby-devices';
import DeleteLobbyDeviceDialog from './DeleteLobbyDeviceDialog.vue';
import LobbyDeviceFormDialog from './LobbyDeviceFormDialog.vue';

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
    successMessage,
    pendingAction,
    mutationError,
    capacityError,
    isCreateDialogOpen,
    isEditDialogOpen,
    isDeleteDialogOpen,
    deletingDevice,
    createForm,
    editForm,
    createErrors,
    editErrors,
    isBusy,
    isAtCapacity,
    load,
    openCreateDialog,
    openEditDialog,
    openDeleteDialog,
    submitCreate,
    submitEdit,
    confirmDelete,
} = useLobbyDevices();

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

onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Perangkat Kios" />

    <h1 class="sr-only">Perangkat Kios</h1>

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Perangkat Kios"
            description="Kelola perangkat kios dan akun login kiosnya. Perangkat baru dibuat beserta akunnya dalam satu langkah."
        />

        <div class="flex flex-wrap items-center gap-3">
            <Badge variant="secondary" class="tabular-nums">
                {{ currentDeviceCount }} dari {{ maxLobbyDevices }} perangkat
            </Badge>
            <Badge v-if="isAtCapacity" variant="destructive">
                Batas tercapai
            </Badge>
            <Button
                type="button"
                class="min-h-11"
                :disabled="isBusy || isAtCapacity"
                data-test="create-lobby-device-button"
                @click="openCreateDialog"
            >
                Tambah Perangkat
            </Button>
        </div>
        <p v-if="isAtCapacity" class="-mt-3 text-sm text-warning" role="note">
            Batas jumlah perangkat telah tercapai. Perangkat baru tidak dapat
            ditambahkan sampai jumlahnya turun di bawah batas.
        </p>

        <p
            v-if="successMessage !== null"
            class="text-sm font-medium text-success"
            role="status"
        >
            {{ successMessage }}
        </p>

        <p
            v-if="isLoading && devices.length === 0"
            class="text-sm text-muted-foreground"
            role="status"
        >
            Memuat perangkat kios...
        </p>

        <div
            v-else-if="pageError !== null && devices.length === 0"
            class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-4"
            role="alert"
        >
            <p class="text-sm font-medium text-danger">{{ pageError }}</p>
            <Button
                type="button"
                variant="outline"
                class="mt-3 min-h-11"
                :disabled="isBusy"
                @click="load"
            >
                Coba Lagi
            </Button>
        </div>

        <template v-else>
            <p
                v-if="pageError !== null"
                class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-4 text-sm font-medium text-danger"
                role="alert"
            >
                {{ pageError }}
            </p>

            <p
                v-if="devices.length === 0"
                class="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                Belum ada perangkat kios terdaftar. Tambahkan perangkat pertama
                untuk mulai menghubungkan terminal kios.
            </p>

            <div v-else class="overflow-x-auto rounded-lg border">
                <table class="w-full min-w-160 text-left text-sm">
                    <thead>
                        <tr
                            class="border-b bg-muted/50 text-xs tracking-wide text-muted-foreground uppercase"
                        >
                            <th class="px-4 py-3 font-semibold">Kode</th>
                            <th class="px-4 py-3 font-semibold">Nama</th>
                            <th class="px-4 py-3 font-semibold">Lokasi</th>
                            <th class="px-4 py-3 font-semibold">IP printer</th>
                            <th class="px-4 py-3 font-semibold">Email akun</th>
                            <th class="px-4 py-3 font-semibold">Status</th>
                            <th class="px-4 py-3 font-semibold">
                                Terakhir terlihat
                            </th>
                            <th class="px-4 py-3 font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="device in devices"
                            :key="device.id"
                            class="border-b last:border-b-0"
                        >
                            <td
                                class="px-4 py-3 font-mono font-semibold tabular-nums"
                            >
                                {{ device.device_code }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-medium">{{
                                    device.device_name
                                }}</span>
                                <span
                                    v-if="device.has_active_session"
                                    class="mt-1 block"
                                >
                                    <Badge variant="outline">
                                        Sesi aktif
                                    </Badge>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">
                                {{ device.location ?? '-' }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ device.printer_ip ?? '-' }}
                            </td>
                            <td class="px-4 py-3 tabular-nums">
                                {{ device.user_email ?? '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <Badge
                                    :variant="
                                        device.is_active
                                            ? 'default'
                                            : 'secondary'
                                    "
                                >
                                    {{
                                        device.is_active ? 'Aktif' : 'Nonaktif'
                                    }}
                                </Badge>
                            </td>
                            <td
                                class="px-4 py-3 whitespace-nowrap tabular-nums"
                            >
                                {{ lastSeenText(device) }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="min-h-11"
                                        :disabled="isBusy"
                                        @click="openEditDialog(device)"
                                    >
                                        Ubah
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="min-h-11 text-danger"
                                        :disabled="isBusy"
                                        @click="openDeleteDialog(device)"
                                    >
                                        Hapus
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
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
    </div>
</template>
