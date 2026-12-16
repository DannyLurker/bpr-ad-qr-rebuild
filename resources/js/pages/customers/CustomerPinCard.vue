<script setup lang="ts">
import { AlertCircle, CheckCircle2, KeyRound, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { formatDateId } from '@/lib/formatters';
import type { ApiFailureResult, CustomerPinStatusData } from '@/types/api';

const props = defineProps<{
    pinStatus: CustomerPinStatusData | null;
    pinFailure: ApiFailureResult | null;
    isSearching: boolean;
    canResetPin: boolean;
    resetMessage: string | null;
}>();

const emit = defineEmits<{
    openReset: [];
}>();

const pinStatusLabel = computed(() => {
    switch (props.pinStatus?.status) {
        case 'active':
            return 'Aktif';
        case 'temp_pin':
            return 'Menunggu perubahan PIN';
        case 'locked':
            return 'Terkunci';
        case 'not_provisioned':
            return 'Belum Aktif';
        default:
            return '';
    }
});

const statusBadgeClass = computed(() => {
    if (props.pinStatus?.status === 'active') {
        return 'bg-[rgba(21,128,61,0.1)] text-success';
    }

    if (props.pinStatus?.status === 'locked') {
        return 'bg-[rgba(185,28,28,0.08)] text-destructive';
    }

    return 'bg-muted text-muted-foreground';
});

const pinDate = (value: string | null): string =>
    value === null ? 'Belum ada' : formatDateId(value);
</script>

<template>
    <Card class="border-border bg-card">
        <CardHeader>
            <CardTitle class="flex items-center gap-2 text-lg">
                <ShieldCheck class="size-5 text-brand-red" aria-hidden="true" />
                Status PIN kiosk
            </CardTitle>
            <CardDescription>
                Status PIN lokal dapat diperiksa meski server bank sedang tidak
                tersedia.
            </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
            <div
                v-if="isSearching && pinStatus === null && pinFailure === null"
                class="flex min-h-32 items-center justify-center rounded-lg bg-muted/40 p-6 text-sm text-muted-foreground"
            >
                <span class="flex items-center gap-3">
                    <Spinner aria-hidden="true" /> Memuat status PIN…
                </span>
            </div>

            <div
                v-else-if="pinFailure"
                class="rounded-lg border border-destructive/30 bg-destructive/5 p-4"
                role="alert"
            >
                <div class="flex items-start gap-3">
                    <AlertCircle
                        class="mt-0.5 size-5 shrink-0 text-destructive"
                        aria-hidden="true"
                    />
                    <div class="space-y-1">
                        <p class="font-semibold text-foreground">
                            Status PIN gagal dimuat
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ pinFailure.message }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-else-if="pinStatus" class="space-y-4">
                <div
                    class="flex items-start justify-between gap-3 rounded-lg border border-border p-4"
                >
                    <div>
                        <p
                            class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            CIF {{ pinStatus.cif }}
                        </p>
                        <p class="mt-2 font-semibold text-foreground">
                            {{ pinStatusLabel }}
                        </p>
                    </div>
                    <span
                        :class="statusBadgeClass"
                        class="rounded-md px-2.5 py-1 text-sm font-semibold"
                    >
                        {{ pinStatusLabel }}
                    </span>
                </div>

                <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                    <div>
                        <dt class="text-muted-foreground">Percobaan gagal</dt>
                        <dd class="mt-1 font-semibold tabular-nums">
                            {{ pinStatus.failed_attempts }} dari
                            {{ pinStatus.max_failed_attempts }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">PIN diubah</dt>
                        <dd class="mt-1 font-semibold">
                            {{ pinDate(pinStatus.pin_changed_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Reset terakhir</dt>
                        <dd class="mt-1 font-semibold">
                            {{ pinDate(pinStatus.last_reset_at) }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">Petugas reset</dt>
                        <dd class="mt-1 font-semibold">
                            {{
                                pinStatus.last_reset_at !== null
                                    ? (pinStatus.last_reset_by_name ??
                                      'Petugas tidak tersedia')
                                    : 'Belum ada'
                            }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="
                        pinStatus.status === 'locked' && pinStatus.locked_until
                    "
                    class="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm"
                    role="status"
                >
                    <p class="font-semibold text-destructive">
                        Akses PIN terkunci
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        Kunci berlaku hingga
                        {{ formatDateId(pinStatus.locked_until) }}.
                    </p>
                </div>

                <div
                    v-if="resetMessage"
                    class="rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-3 text-sm text-success"
                    role="status"
                >
                    <p class="flex items-center gap-2 font-semibold">
                        <CheckCircle2 class="size-4" aria-hidden="true" />
                        {{ resetMessage }}
                    </p>
                    <p class="mt-1 text-foreground">
                        PIN sementara berlaku pada pemindaian kiosk berikutnya.
                        Sesi yang sedang berjalan tetap berlangsung.
                    </p>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 w-full border-brand-red text-brand-red hover:text-brand-red"
                    :disabled="!canResetPin"
                    @click="emit('openReset')"
                >
                    <KeyRound aria-hidden="true" />
                    {{
                        pinStatus.status === 'not_provisioned'
                            ? 'Belum Aktif'
                            : 'Reset PIN'
                    }}
                </Button>
                <p
                    v-if="pinStatus.status === 'not_provisioned'"
                    class="text-sm text-muted-foreground"
                >
                    PIN belum dibuat. Nasabah perlu memulai proses melalui kiosk
                    terlebih dahulu.
                </p>
            </div>

            <div
                v-else
                class="flex min-h-32 items-center justify-center rounded-lg bg-muted/40 p-6 text-center text-sm text-muted-foreground"
            >
                Status PIN nasabah akan muncul setelah CIF dicari.
            </div>
        </CardContent>
    </Card>
</template>
