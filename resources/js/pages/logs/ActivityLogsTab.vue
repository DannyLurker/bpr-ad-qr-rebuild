<script setup lang="ts">
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useActivityLogs } from '@/composables/useActivityLogs';
import { useExpandedRows } from '@/composables/useExpandedRows';
import LogDateInputs from '@/pages/logs/components/LogDateInputs.vue';
import LogDeviceCell from '@/pages/logs/components/LogDeviceCell.vue';
import LogDeviceSelects from '@/pages/logs/components/LogDeviceSelects.vue';
import LogEmptyState from '@/pages/logs/components/LogEmptyState.vue';
import LogExpandButton from '@/pages/logs/components/LogExpandButton.vue';
import LogPagination from '@/pages/logs/components/LogPagination.vue';
import LogPresetBar from '@/pages/logs/components/LogPresetBar.vue';
import LogSortToggle from '@/pages/logs/components/LogSortToggle.vue';
import { formatTimestamp, tdClass, thClass } from './components/logTable';

const {
    rows,
    pagination,
    filterActors,
    filterDevices,
    isLoading,
    pageError,
    pageErrorRequestId,
    fromDate,
    untilDate,
    activePreset,
    actorFilter,
    actionGroupFilter,
    cifText,
    deviceFilter,
    emailFilter,
    ipText,
    sortOrder,
    currentPage,
    lastPage,
    load,
    applyFilters,
    applyPreset,
    onDateChange,
    setSort,
    goToPage,
} = useActivityLogs();

const { toggleExpand, isExpanded } = useExpandedRows(rows);

const pageErrors = computed(() =>
    pageError.value !== null ? [pageError.value] : [],
);

const actionGroups = [
    { value: 'all', label: 'Semua grup' },
    { value: 'auth', label: 'Autentikasi' },
    { value: 'kiosk', label: 'Kios' },
    { value: 'master_data', label: 'Data nasabah' },
    { value: 'qr_token', label: 'Token QR' },
    { value: 'settings', label: 'Pengaturan' },
    { value: 'lobby_device', label: 'Perangkat kios' },
    { value: 'user', label: 'Pengguna' },
    { value: 'customer_pin', label: 'PIN nasabah' },
    { value: 'log_viewer', label: 'Pembuka halaman log' },
];

onMounted(() => {
    void load(1);
});
</script>

<template>
    <div class="flex flex-col gap-4">
        <Card
            v-if="isLoading && rows.length === 0"
            class="border-border bg-card"
        >
            <CardContent>
                <p
                    class="flex items-center gap-2 py-6 text-sm text-muted-foreground"
                    role="status"
                >
                    <Spinner aria-hidden="true" />
                    Memuat log aktivitas...
                </p>
            </CardContent>
        </Card>

        <template v-else>
            <AlertError
                v-if="pageError !== null"
                :errors="pageErrors"
                :request-id="pageErrorRequestId"
            />

            <Card class="border-border bg-card">
                <CardContent class="pt-6">
                    <div class="flex flex-col gap-4">
                        <LogPresetBar
                            :active-preset="activePreset"
                            :is-loading="isLoading"
                            @preset="applyPreset"
                            @reload="load(currentPage)"
                        />

                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <LogDateInputs
                                id-prefix="activity"
                                v-model:from-date="fromDate"
                                v-model:until-date="untilDate"
                                :is-loading="isLoading"
                                @change="onDateChange"
                            />
                            <div class="grid gap-2">
                                <Label for="activity-actor">Aktor</Label>
                                <Select
                                    v-model="actorFilter"
                                    :disabled="isLoading"
                                    @update:model-value="applyFilters"
                                >
                                    <SelectTrigger
                                        id="activity-actor"
                                        class="min-h-11 w-full bg-background"
                                    >
                                        <SelectValue
                                            placeholder="Semua aktor"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            value="all"
                                            class="min-h-11"
                                        >
                                            Semua aktor
                                        </SelectItem>
                                        <SelectItem
                                            value="system"
                                            class="min-h-11"
                                        >
                                            Sistem
                                        </SelectItem>
                                        <SelectItem
                                            v-for="actor in filterActors"
                                            :key="actor.id"
                                            :value="String(actor.id)"
                                            class="min-h-11"
                                        >
                                            {{ actor.name }}
                                            <span
                                                v-if="actor.is_deleted"
                                                class="text-muted-foreground"
                                            >
                                                (dihapus)
                                            </span>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="grid gap-2">
                                <Label for="activity-action-group">
                                    Grup aksi
                                </Label>
                                <Select
                                    v-model="actionGroupFilter"
                                    :disabled="isLoading"
                                    @update:model-value="applyFilters"
                                >
                                    <SelectTrigger
                                        id="activity-action-group"
                                        class="min-h-11 w-full bg-background"
                                    >
                                        <SelectValue placeholder="Semua grup" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="group in actionGroups"
                                            :key="group.value"
                                            :value="group.value"
                                            class="min-h-11"
                                        >
                                            {{ group.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <LogDeviceSelects
                                id-prefix="activity"
                                v-model:device-filter="deviceFilter"
                                v-model:email-filter="emailFilter"
                                :devices="filterDevices"
                                :is-loading="isLoading"
                                @apply="applyFilters"
                            />
                            <div class="grid gap-2">
                                <Label for="activity-cif">CIF</Label>
                                <Input
                                    id="activity-cif"
                                    v-model="cifText"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    placeholder="123456"
                                    class="min-h-11 tabular-nums"
                                    :disabled="isLoading"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="activity-ip">Alamat IP</Label>
                                <Input
                                    id="activity-ip"
                                    v-model="ipText"
                                    type="text"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="192.168.1.10"
                                    class="min-h-11 font-mono tabular-nums"
                                    :disabled="isLoading"
                                />
                            </div>
                            <LogSortToggle
                                v-model:sort-order="sortOrder"
                                :is-loading="isLoading"
                                @sort="setSort"
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Log aktivitas</CardTitle>
                    <CardDescription>
                        Catatan aktivitas perangkat dan staf, dapat difilter
                        dari atas.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <LogEmptyState v-if="rows.length === 0" />

                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-275 text-left text-sm">
                            <thead>
                                <tr class="bg-brand-red">
                                    <th :class="thClass">
                                        <span class="sr-only">Detail</span>
                                    </th>
                                    <th :class="thClass">Waktu</th>
                                    <th :class="thClass">Aktor</th>
                                    <th :class="thClass">Aksi</th>
                                    <th :class="thClass">Target</th>
                                    <th :class="thClass">Perangkat</th>
                                    <th :class="thClass">IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="row in rows" :key="row.id">
                                    <tr
                                        class="border-b border-gray-200 last:border-b-0 even:bg-gray-50"
                                    >
                                        <td :class="tdClass">
                                            <LogExpandButton
                                                :expanded="isExpanded(row.id)"
                                                @toggle="toggleExpand(row.id)"
                                            />
                                        </td>
                                        <td
                                            :class="[
                                                tdClass,
                                                'whitespace-nowrap tabular-nums',
                                            ]"
                                        >
                                            {{
                                                formatTimestamp(row.created_at)
                                            }}
                                        </td>
                                        <td :class="tdClass">
                                            <span class="font-medium">
                                                {{
                                                    row.actor?.name ?? 'Sistem'
                                                }}
                                            </span>
                                            <span
                                                class="mt-0.5 block text-xs text-muted-foreground"
                                            >
                                                {{
                                                    row.actor?.role_label ?? '-'
                                                }}
                                            </span>
                                            <Badge
                                                v-if="row.actor?.is_deleted"
                                                variant="secondary"
                                                class="mt-1"
                                            >
                                                dihapus
                                            </Badge>
                                        </td>
                                        <td :class="tdClass">
                                            <span class="font-mono text-xs">
                                                {{ row.action }}
                                            </span>
                                            <span
                                                v-if="row.description !== null"
                                                class="mt-0.5 block max-w-75 text-xs text-muted-foreground"
                                            >
                                                {{ row.description }}
                                            </span>
                                        </td>
                                        <td :class="tdClass">
                                            <span
                                                class="font-mono tabular-nums"
                                            >
                                                {{ row.target_id ?? '-' }}
                                            </span>
                                            <span
                                                class="mt-0.5 block text-xs text-muted-foreground"
                                            >
                                                {{ row.target_type ?? '-' }}
                                            </span>
                                        </td>
                                        <td :class="tdClass">
                                            <LogDeviceCell
                                                :device="row.device"
                                            />
                                        </td>
                                        <td
                                            :class="[
                                                tdClass,
                                                'font-mono tabular-nums',
                                            ]"
                                        >
                                            {{ row.ip_address ?? '-' }}
                                        </td>
                                    </tr>
                                    <tr
                                        v-if="isExpanded(row.id)"
                                        class="border-b border-gray-200 bg-gray-50 last:border-b-0"
                                    >
                                        <td colspan="7" class="px-4 py-4">
                                            <dl
                                                class="grid gap-4 text-sm sm:grid-cols-2"
                                            >
                                                <div class="grid gap-1">
                                                    <dt
                                                        class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
                                                    >
                                                        Deskripsi lengkap
                                                    </dt>
                                                    <dd>
                                                        {{
                                                            row.description ??
                                                            '-'
                                                        }}
                                                    </dd>
                                                </div>
                                                <div class="grid gap-1">
                                                    <dt
                                                        class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
                                                    >
                                                        User agent
                                                    </dt>
                                                    <dd class="break-all">
                                                        {{
                                                            row.user_agent ??
                                                            '-'
                                                        }}
                                                    </dd>
                                                </div>
                                                <div
                                                    class="grid gap-1 sm:col-span-2"
                                                >
                                                    <dt
                                                        class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
                                                    >
                                                        Metadata
                                                    </dt>
                                                    <dd>
                                                        <pre
                                                            class="max-h-64 overflow-auto rounded-md bg-white p-3 font-mono text-xs"
                                                            >{{
                                                                JSON.stringify(
                                                                    row.metadata,
                                                                    null,
                                                                    2,
                                                                )
                                                            }}</pre>
                                                    </dd>
                                                </div>
                                            </dl>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </CardContent>

                <LogPagination
                    v-if="pagination !== null"
                    :current-page="currentPage"
                    :last-page="lastPage"
                    :total="pagination.total"
                    :is-loading="isLoading"
                    @page="goToPage"
                />
            </Card>
        </template>
    </div>
</template>
