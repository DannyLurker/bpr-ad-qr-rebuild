import { computed, ref, watch } from 'vue';
import { apiRequest } from '@/lib/apiClient';
import { index } from '@/routes/bff/activity-logs';
import type {
    ActivityLogData,
    ActivityLogFilterOptionsData,
    LogActorData,
    LogDeviceData,
    PaginationMeta,
} from '@/types/api';

export type LogDatePreset = 'today' | '7' | '30' | 'all' | 'custom';
export type LogSortOrder = 'asc' | 'desc';

function todayInWib(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date());
}

function shiftYmd(ymd: string, days: number): string {
    const [year, month, day] = ymd.split('-').map(Number);
    const shifted = new Date(Date.UTC(year, month - 1, day + days));

    return shifted.toISOString().slice(0, 10);
}

function presetRange(preset: Exclude<LogDatePreset, 'custom'>): {
    from: string;
    until: string;
} {
    if (preset === 'all') {
        return { from: '', until: '' };
    }

    const today = todayInWib();

    if (preset === 'today') {
        return { from: today, until: today };
    }

    const daysBack = preset === '7' ? 6 : 29;

    return { from: shiftYmd(today, -daysBack), until: today };
}

export function useActivityLogs() {
    const rows = ref<ActivityLogData[]>([]);
    const pagination = ref<PaginationMeta | null>(null);
    const filterActors = ref<LogActorData[]>([]);
    const filterDevices = ref<LogDeviceData[]>([]);
    const isLoading = ref(false);
    const pageError = ref<string | null>(null);
    const pageErrorRequestId = ref<string | null>(null);

    const initialRange = presetRange('30');
    const fromDate = ref(initialRange.from);
    const untilDate = ref(initialRange.until);
    const activePreset = ref<LogDatePreset>('30');
    const actorFilter = ref('all');
    const actionGroupFilter = ref('all');
    const cifText = ref('');
    const deviceFilter = ref('all');
    const emailFilter = ref('all');
    const ipText = ref('');
    const sortOrder = ref<LogSortOrder>('desc');

    const currentPage = computed(() => pagination.value?.current_page ?? 1);
    const lastPage = computed(() => pagination.value?.last_page ?? 1);

    let latestLoadId = 0;
    let debounceTimer: ReturnType<typeof setTimeout> | null = null;

    function clearDebounce(): void {
        if (debounceTimer !== null) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
    }

    function scheduleDebouncedLoad(): void {
        clearDebounce();
        debounceTimer = setTimeout(() => {
            void load(1);
        }, 1000);
    }

    watch([cifText, ipText], scheduleDebouncedLoad);

    function buildQuery(page: number): Record<string, string | number> {
        const query: Record<string, string | number> = { page };

        if (fromDate.value !== '') {
            query.from = fromDate.value;
        }

        if (untilDate.value !== '') {
            query.until = untilDate.value;
        }

        if (actorFilter.value === 'system') {
            query.actor = 'system';
        } else if (actorFilter.value !== 'all') {
            query.actor = Number(actorFilter.value);
        }

        if (actionGroupFilter.value !== 'all') {
            query.action_group = actionGroupFilter.value;
        }

        const cif = cifText.value.trim();

        if (cif !== '') {
            query.cif = cif;
        }

        if (deviceFilter.value !== 'all') {
            query.lobby_device_id = Number(deviceFilter.value);
        }

        if (emailFilter.value !== 'all') {
            query.lobby_device_email = emailFilter.value;
        }

        const ipAddress = ipText.value.trim();

        if (ipAddress !== '') {
            query.ip_address = ipAddress;
        }

        if (sortOrder.value === 'asc') {
            query.sort = 'asc';
        }

        return query;
    }

    async function load(page: number = currentPage.value): Promise<void> {
        const requestId = ++latestLoadId;
        pageError.value = null;
        pageErrorRequestId.value = null;
        isLoading.value = true;

        try {
            const result = await apiRequest<ActivityLogData[]>(
                index({ query: buildQuery(page) }),
                { suppressErrorToast: true },
            );

            if (requestId !== latestLoadId) {
                return;
            }

            if (!result.ok) {
                pageError.value = result.message;
                pageErrorRequestId.value = result.meta?.request_id ?? null;

                return;
            }

            rows.value = result.data;
            pagination.value = result.meta.pagination ?? {
                current_page: page,
                per_page: 15,
                total: result.data.length,
                last_page: page,
            };

            const options = result.meta.filter_options as
                | ActivityLogFilterOptionsData
                | undefined;

            if (options !== undefined) {
                filterActors.value = options.actors ?? [];
                filterDevices.value = options.devices ?? [];
            }
        } finally {
            if (requestId === latestLoadId) {
                isLoading.value = false;
            }
        }
    }

    function applyFilters(): void {
        clearDebounce();
        void load(1);
    }

    function applyPreset(preset: Exclude<LogDatePreset, 'custom'>): void {
        clearDebounce();
        activePreset.value = preset;
        const range = presetRange(preset);
        fromDate.value = range.from;
        untilDate.value = range.until;
        void load(1);
    }

    function onDateChange(): void {
        activePreset.value = 'custom';
        clearDebounce();
        void load(1);
    }

    function setSort(order: LogSortOrder): void {
        sortOrder.value = order;
        clearDebounce();
        void load(1);
    }

    function goToPage(page: number): void {
        if (page < 1 || page > lastPage.value || isLoading.value) {
            return;
        }

        void load(page);
    }

    return {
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
    };
}
