<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Activity, History, MonitorSmartphone, OctagonX } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import {
    truncateUserAgent,
    useLobbyDeviceSessions,
} from '@/composables/useLobbyDeviceSessions';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { index } from '@/routes/kiosk-sessions';
import TerminateKioskSessionDialog from './TerminateKioskSessionDialog.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Sesi Kios',
                href: index(),
            },
        ],
    },
});

const {
    activeSessions,
    recentSessions,
    pagination,
    isLoading,
    pageError,
    pageErrorRequestId,
    successMessage,
    isTerminateDialogOpen,
    terminatingSession,
    terminateError,
    terminatingId,
    isBusy,
    currentPage,
    lastPage,
    load,
    openTerminateDialog,
    confirmTerminate,
    goToPage,
} = useLobbyDeviceSessions();

const pageErrors = computed(() =>
    pageError.value !== null ? [pageError.value] : [],
);

const thClass =
    'px-4 py-3 font-label text-xs font-bold tracking-[0.15em] text-white uppercase';
const tdClass = 'px-4 py-3';

function formatTimestamp(value: string | null): string {
    if (value === null) {
        return '-';
    }

    return `${formatDateId(value)}, ${formatTimeWib(value)}`;
}

onMounted(() => {
    void load(1);
});
</script>

<template>
    <Head title="Sesi Kios" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="space-y-2">
                <p
                    class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
                >
                    Operasional
                </p>
                <h1 class="text-3xl font-bold tracking-tight text-foreground">
                    Sesi Kios
                </h1>
                <p class="max-w-2xl text-base text-muted-foreground">
                    Pantau perangkat kios yang sedang masuk beserta alamat IP
                    yang dipakai, dan akhiri sesi yang macet.
                </p>
            </div>
            <Button
                type="button"
                variant="outline"
                class="min-h-11"
                :disabled="isBusy"
                :aria-busy="isLoading"
                data-test="reload-kiosk-sessions-button"
                @click="load(currentPage)"
            >
                <Spinner v-if="isLoading" aria-hidden="true" />
                {{ isLoading ? 'Memuat...' : 'Muat Ulang' }}
            </Button>
        </header>

        <p
            v-if="successMessage !== null"
            class="rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-3 text-sm font-medium text-success"
            role="status"
        >
            {{ successMessage }}
        </p>

        <Card
            v-if="isLoading && activeSessions.length === 0"
            class="border-border bg-card"
        >
            <CardContent>
                <p class="py-6 text-sm text-muted-foreground" role="status">
                    Memuat sesi kios...
                </p>
            </CardContent>
        </Card>

        <template v-else-if="pageError !== null && activeSessions.length === 0">
            <AlertError :errors="pageErrors" :request-id="pageErrorRequestId" />
            <div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="isBusy"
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
                <CardHeader>
                    <CardTitle class="text-lg">Sesi aktif</CardTitle>
                    <CardDescription>
                        Perangkat kios yang sedang masuk saat ini.
                    </CardDescription>
                    <CardAction v-if="activeSessions.length > 0">
                        <Badge variant="secondary" class="tabular-nums">
                            {{ activeSessions.length }} sesi berjalan
                        </Badge>
                    </CardAction>
                </CardHeader>

                <CardContent>
                    <div
                        v-if="activeSessions.length === 0"
                        class="flex flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <MonitorSmartphone
                            class="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Tidak ada sesi kios yang sedang berjalan.
                        </p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-200 text-left text-sm">
                            <thead>
                                <tr class="bg-brand-red">
                                    <th :class="thClass">Perangkat</th>
                                    <th :class="thClass">Alamat IP</th>
                                    <th :class="thClass">User agent</th>
                                    <th :class="thClass">Mulai</th>
                                    <th :class="thClass">Aktivitas terakhir</th>
                                    <th :class="thClass">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="session in activeSessions"
                                    :key="session.id"
                                    class="border-b border-gray-200 last:border-b-0 even:bg-gray-50"
                                >
                                    <td :class="tdClass">
                                        <span class="font-medium">{{
                                            session.device_name ?? '-'
                                        }}</span>
                                        <span
                                            class="mt-0.5 block font-mono text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ session.device_code ?? '-' }}
                                        </span>
                                        <span
                                            v-if="session.location !== null"
                                            class="block text-xs text-muted-foreground"
                                        >
                                            {{ session.location }}
                                        </span>
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'font-mono tabular-nums',
                                        ]"
                                        :title="session.ip_address"
                                    >
                                        {{ session.ip_address }}
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'text-muted-foreground',
                                        ]"
                                        :title="session.user_agent ?? undefined"
                                    >
                                        {{
                                            truncateUserAgent(
                                                session.user_agent,
                                            )
                                        }}
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        {{
                                            formatTimestamp(session.started_at)
                                        }}
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        {{
                                            formatTimestamp(
                                                session.last_activity_at,
                                            )
                                        }}
                                    </td>
                                    <td :class="tdClass">
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            class="min-h-11"
                                            :disabled="
                                                isBusy ||
                                                terminatingId === session.id
                                            "
                                            :aria-busy="
                                                terminatingId === session.id
                                            "
                                            :data-test="`terminate-session-${session.id}`"
                                            @click="
                                                openTerminateDialog(session)
                                            "
                                        >
                                            <Spinner
                                                v-if="
                                                    terminatingId === session.id
                                                "
                                                aria-hidden="true"
                                            />
                                            <OctagonX
                                                v-else
                                                aria-hidden="true"
                                            />
                                            {{
                                                terminatingId === session.id
                                                    ? 'Mengakhiri...'
                                                    : 'Akhiri Sesi'
                                            }}
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">
                        Riwayat sesi terakhir
                    </CardTitle>
                    <CardDescription>
                        Sesi kios yang sudah berakhir, terbaru di atas.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <div
                        v-if="recentSessions.length === 0"
                        class="flex flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <History
                            class="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Belum ada sesi kios yang berakhir.
                        </p>
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-180 text-left text-sm">
                            <thead>
                                <tr class="bg-brand-red">
                                    <th :class="thClass">Perangkat</th>
                                    <th :class="thClass">Alamat IP</th>
                                    <th :class="thClass">Mulai</th>
                                    <th :class="thClass">Berakhir</th>
                                    <th :class="thClass">Alasan</th>
                                    <th :class="thClass">Diakhiri oleh</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="session in recentSessions"
                                    :key="session.id"
                                    class="border-b border-gray-200 last:border-b-0 even:bg-gray-50"
                                >
                                    <td :class="tdClass">
                                        <span class="font-medium">{{
                                            session.device_name ?? '-'
                                        }}</span>
                                        <span
                                            class="mt-0.5 block font-mono text-xs text-muted-foreground tabular-nums"
                                        >
                                            {{ session.device_code ?? '-' }}
                                        </span>
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'font-mono tabular-nums',
                                        ]"
                                    >
                                        {{ session.ip_address }}
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        {{
                                            formatTimestamp(session.started_at)
                                        }}
                                    </td>
                                    <td
                                        :class="[
                                            tdClass,
                                            'whitespace-nowrap tabular-nums',
                                        ]"
                                    >
                                        {{ formatTimestamp(session.ended_at) }}
                                    </td>
                                    <td :class="tdClass">
                                        {{
                                            session.termination_reason_label ??
                                            '-'
                                        }}
                                    </td>
                                    <td :class="tdClass">
                                        {{ session.terminated_by_name ?? '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </CardContent>

                <CardFooter
                    v-if="pagination !== null && pagination.last_page > 1"
                    class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-muted-foreground tabular-nums">
                        Halaman {{ currentPage }} dari {{ lastPage }}
                    </p>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="isBusy || currentPage <= 1"
                            @click="goToPage(currentPage - 1)"
                        >
                            Sebelumnya
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11"
                            :disabled="isBusy || currentPage >= lastPage"
                            @click="goToPage(currentPage + 1)"
                        >
                            Berikutnya
                        </Button>
                    </div>
                </CardFooter>
            </Card>

            <div
                class="flex items-start gap-3 rounded-lg border-l-4 border-brand-orange bg-[rgba(249,250,251,0.4)] p-4"
            >
                <Activity
                    class="mt-0.5 size-5 shrink-0 text-brand-red"
                    aria-hidden="true"
                />
                <p class="text-sm text-muted-foreground">
                    Daftar ini hanya diperbarui saat tombol Muat Ulang ditekan.
                    Alamat IP adalah alamat klien yang tercatat saat perangkat
                    kios masuk.
                </p>
            </div>
        </template>

        <TerminateKioskSessionDialog
            v-model:open="isTerminateDialogOpen"
            :session="terminatingSession"
            :error="terminateError"
            :is-terminating="terminatingId !== null"
            @confirm="confirmTerminate"
        />
    </div>
</template>
