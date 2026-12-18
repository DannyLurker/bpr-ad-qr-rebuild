<script setup lang="ts">
import { ChevronDown, ChevronRight, RefreshCw, ScrollText } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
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
import {
    useActivityLogs,
    type LogDatePreset,
} from '@/composables/useActivityLogs';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { ChevronsLeft, ChevronsRight } from '@lucide/vue';

const MAX_VISIBLE_PAGES = 5;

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

const presets: { value: Exclude<LogDatePreset, 'custom'>; label: string }[] = [
    { value: 'today', label: 'Hari ini' },
    { value: '7', label: '7 hari terakhir' },
    { value: '30', label: '30 hari terakhir' },
    { value: 'all', label: 'Semua waktu' },
];

const deviceEmailOptions = computed(() => {
    const seen = new Set<string>();
    const emails: string[] = [];

    for (const device of filterDevices.value) {
        if (device.email !== null && !seen.has(device.email)) {
            seen.add(device.email);
            emails.push(device.email);
        }
    }

    return emails;
});

const expandedIds = ref<number[]>([]);

function toggleExpand(id: number): void {
    expandedIds.value = expandedIds.value.includes(id)
        ? expandedIds.value.filter((expandedId) => expandedId !== id)
        : [...expandedIds.value, id];
}

function isExpanded(id: number): boolean {
    return expandedIds.value.includes(id);
}

const thClass =
    'px-4 py-3 font-label text-xs font-bold tracking-[0.15em] text-white uppercase';
const tdClass = 'px-4 py-3';

function formatTimestamp(value: string | null): string {
    if (value === null) {
        return '-';
    }

    return `${formatDateId(value)}, ${formatTimeWib(value)}`;
}

const visiblePages = computed<number[]>(() => {
    const total = Math.max(1, lastPage.value);
    const windowSize = Math.min(MAX_VISIBLE_PAGES, total);
    const half = Math.floor(windowSize / 2);
    const start = Math.min(
        Math.max(1, currentPage.value - half),
        total - windowSize + 1,
    );

    return Array.from({ length: windowSize }, (_, index) => start + index);
});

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

        <template v-else-if="pageError !== null && rows.length === 0">
            <AlertError :errors="pageErrors" :request-id="pageErrorRequestId" />
            <div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="isLoading"
                    @click="load(1)"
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
                <CardContent class="pt-6">
                    <div class="flex flex-col gap-4">
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <div
                                class="flex flex-wrap gap-2"
                                role="group"
                                aria-label="Periode"
                            >
                                <Button
                                    v-for="preset in presets"
                                    :key="preset.value"
                                    type="button"
                                    class="min-h-11 min-w-11"
                                    :variant="
                                        activePreset === preset.value
                                            ? 'default'
                                            : 'outline'
                                    "
                                    :aria-pressed="
                                        activePreset === preset.value
                                    "
                                    :disabled="isLoading"
                                    @click="applyPreset(preset.value)"
                                >
                                    {{ preset.label }}
                                </Button>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11 min-w-11"
                                :disabled="isLoading"
                                :aria-busy="isLoading"
                                @click="load(currentPage)"
                            >
                                <Spinner v-if="isLoading" aria-hidden="true" />
                                <RefreshCw v-else aria-hidden="true" />
                                Muat Ulang
                            </Button>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <div class="grid gap-2">
                                <Label for="activity-from">Dari</Label>
                                <Input
                                    id="activity-from"
                                    v-model="fromDate"
                                    type="date"
                                    class="min-h-11 tabular-nums"
                                    :disabled="isLoading"
                                    @change="onDateChange"
                                />
                            </div>
                            <div class="grid gap-2">
                                <Label for="activity-until">Sampai</Label>
                                <Input
                                    id="activity-until"
                                    v-model="untilDate"
                                    type="date"
                                    class="min-h-11 tabular-nums"
                                    :disabled="isLoading"
                                    @change="onDateChange"
                                />
                            </div>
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
                            <div class="grid gap-2">
                                <Label for="activity-device">Perangkat</Label>
                                <Select
                                    v-model="deviceFilter"
                                    :disabled="isLoading"
                                    @update:model-value="applyFilters"
                                >
                                    <SelectTrigger
                                        id="activity-device"
                                        class="min-h-11 w-full bg-background"
                                    >
                                        <SelectValue
                                            placeholder="Semua perangkat"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            value="all"
                                            class="min-h-11"
                                        >
                                            Semua perangkat
                                        </SelectItem>
                                        <SelectItem
                                            v-for="device in filterDevices"
                                            :key="device.id"
                                            :value="String(device.id)"
                                            class="min-h-11"
                                        >
                                            {{ device.device_code }} ·
                                            {{ device.device_name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="grid gap-2">
                                <Label for="activity-email">
                                    Email perangkat
                                </Label>
                                <Select
                                    v-model="emailFilter"
                                    :disabled="isLoading"
                                    @update:model-value="applyFilters"
                                >
                                    <SelectTrigger
                                        id="activity-email"
                                        class="min-h-11 w-full bg-background"
                                    >
                                        <SelectValue
                                            placeholder="Semua email"
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            value="all"
                                            class="min-h-11"
                                        >
                                            Semua email
                                        </SelectItem>
                                        <SelectItem
                                            v-for="email in deviceEmailOptions"
                                            :key="email"
                                            :value="email"
                                            class="min-h-11"
                                        >
                                            {{ email }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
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
                            <div class="grid gap-2">
                                <Label>Urutan</Label>
                                <div
                                    class="flex gap-2"
                                    role="group"
                                    aria-label="Urutan"
                                >
                                    <Button
                                        type="button"
                                        class="min-h-11 min-w-11 flex-1"
                                        :variant="
                                            sortOrder === 'desc'
                                                ? 'default'
                                                : 'outline'
                                        "
                                        :aria-pressed="sortOrder === 'desc'"
                                        :disabled="isLoading"
                                        @click="setSort('desc')"
                                    >
                                        Terbaru
                                    </Button>
                                    <Button
                                        type="button"
                                        class="min-h-11 min-w-11 flex-1"
                                        :variant="
                                            sortOrder === 'asc'
                                                ? 'default'
                                                : 'outline'
                                        "
                                        :aria-pressed="sortOrder === 'asc'"
                                        :disabled="isLoading"
                                        @click="setSort('asc')"
                                    >
                                        Terlama
                                    </Button>
                                </div>
                            </div>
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
                    <div
                        v-if="rows.length === 0"
                        class="flex flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <ScrollText
                            class="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Tidak ada data untuk filter ini. Coba longgarkan
                            filter periode atau kata kunci yang Anda pakai.
                        </p>
                    </div>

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
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                class="min-h-11 min-w-11"
                                                :aria-expanded="
                                                    isExpanded(row.id)
                                                "
                                                aria-label="Tampilkan atau sembunyikan detail baris"
                                                @click="toggleExpand(row.id)"
                                            >
                                                <ChevronDown
                                                    v-if="isExpanded(row.id)"
                                                    aria-hidden="true"
                                                />
                                                <ChevronRight
                                                    v-else
                                                    aria-hidden="true"
                                                />
                                            </Button>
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
                                            <template
                                                v-if="row.device !== null"
                                            >
                                                <span class="font-medium">
                                                    {{ row.device.device_code }}
                                                </span>
                                                <span
                                                    class="mt-0.5 block text-xs text-muted-foreground"
                                                >
                                                    {{ row.device.device_name }}
                                                </span>
                                                <Badge
                                                    v-if="row.device.is_deleted"
                                                    variant="secondary"
                                                    class="mt-1"
                                                >
                                                    dihapus
                                                </Badge>
                                            </template>
                                            <span v-else>-</span>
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

                <CardFooter
                    v-if="pagination !== null && pagination.total > 0"
                    class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-muted-foreground tabular-nums">
                        Halaman {{ currentPage }} dari {{ lastPage }} ·
                        {{ pagination.total }} catatan
                    </p>

                    <nav
                        aria-label="Navigasi halaman"
                        class="flex items-center gap-1"
                    >
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="min-h-11 min-w-11 text-muted-foreground hover:text-foreground"
                            :disabled="isLoading || currentPage <= 1"
                            aria-label="Halaman sebelumnya"
                            @click="goToPage(currentPage - 1)"
                        >
                            <ChevronsLeft class="size-4" aria-hidden="true" />
                        </Button>

                        <Button
                            v-for="page in visiblePages"
                            :key="page"
                            type="button"
                            :variant="
                                page === currentPage ? 'default' : 'ghost'
                            "
                            size="icon"
                            :class="[
                                'min-h-11 min-w-11 tabular-nums',
                                page === currentPage
                                    ? 'cursor-default shadow-sm hover:bg-primary'
                                    : 'font-normal text-muted-foreground hover:text-foreground',
                            ]"
                            :disabled="isLoading"
                            :aria-current="
                                page === currentPage ? 'page' : undefined
                            "
                            :aria-label="`Halaman ${page}`"
                            @click="page !== currentPage && goToPage(page)"
                        >
                            {{ page }}
                        </Button>

                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            class="min-h-11 min-w-11 text-muted-foreground hover:text-foreground"
                            :disabled="isLoading || currentPage >= lastPage"
                            aria-label="Halaman berikutnya"
                            @click="goToPage(currentPage + 1)"
                        >
                            <ChevronsRight class="size-4" aria-hidden="true" />
                        </Button>
                    </nav>
                </CardFooter>
            </Card>
        </template>
    </div>
</template>
