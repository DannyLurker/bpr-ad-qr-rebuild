<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    ArrowLeft,
    ArrowDownLeft,
    ArrowUpRight,
    Check,
    CircleAlert,
    KeyRound,
    QrCode,
    ShieldCheck,
} from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import KioskLayout from '@/layouts/KioskLayout.vue';

defineOptions({
    layout: KioskLayout,
});

type KioskStep =
    | 'idle'
    | 'pin'
    | 'pin_change'
    | 'verified'
    | 'transaction_form'
    | 'deposit_only';

type TransactionChoice = 'deposit' | 'withdrawal';

interface KioskAccount {
    norek: string;
    kdunit?: string;
    produk?: string;
    produk_label: string;
    saldo: number | string;
}

interface KioskCustomerData {
    cif: string;
    nama_cif: string;
    accounts: KioskAccount[];
    allowed_transactions: string[];
}

interface KioskStateProp {
    step: KioskStep;
    masked_name?: string | null;
    account_count?: number | null;
    transaction_type?: TransactionChoice | null;
}

interface ApiEnvelopeResponse<T = Record<string, unknown>> {
    success?: boolean;
    message?: string;
    data?: T;
    error?: {
        code?: string;
        message?: string;
        details?: Record<string, unknown>;
    };
}

const props = defineProps<{
    kiosk_state: KioskStateProp;
    customer: KioskCustomerData | null;
    availability: 'available' | 'unavailable' | null;
    qr_code: string | null;
    pin_max_failed_attempts: number;
    idle_timeout_seconds: number;
    last_activity_at: number | null;
    expired_notice: boolean | string | null;
}>();

const EXPIRED_COPY = 'Sesi kios telah berakhir. Silakan mulai kembali.';

const step = ref<KioskStep>(props.kiosk_state.step);
const qrValue = ref('');
const isLoading = ref(false);

const maskedName = ref(props.kiosk_state.masked_name ?? '');
const accountCount = ref(props.kiosk_state.account_count ?? 0);

const pinValue = ref('');
const pinStage = ref<'new' | 'confirm'>('new');
const newPinDraft = ref('');

const customerData = ref<KioskCustomerData | null>(props.customer);
const availability = ref<'available' | 'unavailable' | null>(
    props.availability,
);
const transactionType = ref<TransactionChoice | null>(
    props.kiosk_state.transaction_type ?? null,
);

const isTransactionDialogOpen = ref(false);
const errorMessage = ref<string | null>(null);
const noticeMessage = ref<string | null>(
    typeof props.expired_notice === 'string' && props.expired_notice !== ''
        ? props.expired_notice
        : props.expired_notice === true
            ? EXPIRED_COPY
            : null,
);

const lastActivityAt = ref<number | null>(props.last_activity_at);
const idleTimeoutSeconds = ref<number>(props.idle_timeout_seconds || 120);
const hasAutoSubmittedQr = ref(false);

const idleRemainingSeconds = computed(() => {
    if (step.value === 'idle' || lastActivityAt.value === null) {
        return idleTimeoutSeconds.value;
    }

    const elapsed = Math.floor(Date.now() / 1000) - lastActivityAt.value;

    return Math.max(0, idleTimeoutSeconds.value - elapsed);
});

function readXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1] ?? '') : '';
}

async function kioskFetch<T>(
    url: string,
    options: { method?: 'GET' | 'POST'; body?: Record<string, unknown> } = {},
): Promise<{ ok: boolean; status: number; payload: ApiEnvelopeResponse<T> }> {
    const method = options.method ?? 'POST';
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': readXsrfToken(),
    };

    if (options.body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers,
        body:
            options.body !== undefined
                ? JSON.stringify(options.body)
                : undefined,
    });

    let payload: ApiEnvelopeResponse<T> = {};

    try {
        payload = (await response.json()) as ApiEnvelopeResponse<T>;
    } catch {
        payload = {};
    }

    return {
        ok: response.ok,
        status: response.status,
        payload,
    };
}

function resetToIdle(notice: string | null = null): void {
    step.value = 'idle';
    qrValue.value = '';
    maskedName.value = '';
    accountCount.value = 0;
    pinValue.value = '';
    pinStage.value = 'new';
    newPinDraft.value = '';
    customerData.value = null;
    availability.value = null;
    transactionType.value = null;
    isTransactionDialogOpen.value = false;
    errorMessage.value = null;
    noticeMessage.value = notice;
    lastActivityAt.value = null;
}

function handleExpiredEnvelope(payload: ApiEnvelopeResponse): boolean {
    if (payload.error?.code === 'KIOSK_SESSION_EXPIRED') {
        resetToIdle(payload.error.message ?? EXPIRED_COPY);

        return true;
    }

    return false;
}

function extractFirstValidationError(
    details?: Record<string, unknown>,
): string | null {
    if (!details) {
        return null;
    }

    for (const value of Object.values(details)) {
        if (Array.isArray(value) && typeof value[0] === 'string') {
            return value[0];
        }

        if (typeof value === 'string') {
            return value;
        }
    }

    return null;
}

function syncTiming(data?: Record<string, unknown>): void {
    if (!data) {
        return;
    }

    if (typeof data.last_activity_at === 'number') {
        lastActivityAt.value = data.last_activity_at;
    }

    if (typeof data.idle_timeout_seconds === 'number') {
        idleTimeoutSeconds.value = data.idle_timeout_seconds;
    }
}

async function submitEntry(): Promise<void> {
    const trimmed = qrValue.value.trim();

    if (!trimmed || isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;
    noticeMessage.value = null;

    try {
        const { ok, status, payload } = await kioskFetch<{
            step: 'pin';
            masked_name: string;
            account_count: number;
            last_activity_at: number;
            idle_timeout_seconds: number;
        }>('/bff/kiosk/entry', {
            body: {
                entry_type: 'qr',
                value: trimmed,
            },
        });

        if (!ok || !payload.data) {
            if (status === 404) {
                errorMessage.value =
                    'Kode QR tidak ditemukan atau tidak valid. Silakan periksa kembali.';
            } else {
                errorMessage.value =
                    extractFirstValidationError(payload.error?.details) ??
                    payload.error?.message ??
                    'Kode QR tidak dapat diproses.';
            }

            return;
        }

        maskedName.value = payload.data.masked_name;
        accountCount.value = payload.data.account_count;
        pinValue.value = '';
        pinStage.value = 'new';
        newPinDraft.value = '';
        syncTiming(payload.data);
        step.value = 'pin';
    } finally {
        isLoading.value = false;
    }
}

function appendDigit(digit: string): void {
    if (isLoading.value || pinValue.value.length >= 6) {
        return;
    }

    if (/^\d$/.test(digit)) {
        pinValue.value += digit;
    }
}

async function submitPin(): Promise<void> {
    if (pinValue.value.length !== 6 || isLoading.value) {
        return;
    }

    errorMessage.value = null;

    if (step.value === 'pin_change' && pinStage.value === 'new') {
        newPinDraft.value = pinValue.value;
        pinValue.value = '';
        pinStage.value = 'confirm';

        return;
    }

    isLoading.value = true;
    const submittedPin = pinValue.value;
    pinValue.value = '';

    try {
        if (step.value === 'pin') {
            const { ok, status, payload } = await kioskFetch<{
                step: 'pin_change' | 'verified';
                customer?: KioskCustomerData | null;
                availability?: 'available' | 'unavailable';
                last_activity_at: number;
                idle_timeout_seconds: number;
            }>('/bff/kiosk/pin', {
                body: { pin: submittedPin },
            });

            if (!ok || !payload.data) {
                if (handleExpiredEnvelope(payload)) {
                    return;
                }

                const details = payload.error?.details;

                if (
                    status === 422 &&
                    typeof details?.remaining_attempts === 'number'
                ) {
                    errorMessage.value = `PIN salah. Sisa ${details.remaining_attempts} percobaan.`;
                } else if (
                    status === 423 &&
                    typeof details?.lock_minutes === 'number'
                ) {
                    errorMessage.value = `Akses terkunci sementara. Coba lagi dalam ${details.lock_minutes} menit.`;
                } else {
                    errorMessage.value =
                        payload.error?.message ?? 'Verifikasi PIN gagal.';
                }

                return;
            }

            syncTiming(payload.data);

            if (payload.data.step === 'pin_change') {
                pinStage.value = 'new';
                newPinDraft.value = '';
                step.value = 'pin_change';

                return;
            }

            customerData.value = payload.data.customer ?? null;
            availability.value = payload.data.availability ?? null;
            step.value = 'verified';

            return;
        }

        if (step.value === 'pin_change') {
            const { ok, status, payload } = await kioskFetch<{
                step: 'verified';
                customer: KioskCustomerData | null;
                availability: 'available' | 'unavailable';
                last_activity_at: number;
                idle_timeout_seconds: number;
            }>('/bff/kiosk/pin/change', {
                body: {
                    pin: newPinDraft.value,
                    pin_confirmation: submittedPin,
                },
            });

            if (!ok || !payload.data) {
                if (handleExpiredEnvelope(payload)) {
                    return;
                }

                if (status === 409) {
                    resetToIdle(
                        payload.error?.message ??
                        'Sesi PIN sudah berubah. Silakan mulai kembali.',
                    );

                    return;
                }

                errorMessage.value =
                    extractFirstValidationError(payload.error?.details) ??
                    payload.error?.message ??
                    'PIN baru belum memenuhi ketentuan.';
                pinStage.value = 'new';
                newPinDraft.value = '';

                return;
            }

            syncTiming(payload.data);
            customerData.value = payload.data.customer;
            availability.value = payload.data.availability;
            newPinDraft.value = '';
            pinStage.value = 'new';
            step.value = 'verified';
        }
    } finally {
        isLoading.value = false;
    }
}

async function loadCustomer(): Promise<void> {
    if (isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;

    try {
        const { ok, payload } = await kioskFetch<{
            step: 'verified';
            customer: KioskCustomerData | null;
            availability: 'available' | 'unavailable';
        }>('/bff/kiosk/customer', { method: 'GET' });

        if (!ok || !payload.data) {
            if (handleExpiredEnvelope(payload)) {
                return;
            }

            errorMessage.value =
                payload.error?.message ??
                'Data nasabah belum tersedia. Silakan coba lagi.';

            return;
        }

        customerData.value = payload.data.customer;
        availability.value = payload.data.availability;
    } finally {
        isLoading.value = false;
    }
}

async function selectTransaction(choice: TransactionChoice): Promise<void> {
    if (isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;

    try {
        const { ok, payload } = await kioskFetch<{
            step: 'transaction_form';
            transaction_type: TransactionChoice;
            last_activity_at: number;
            idle_timeout_seconds: number;
        }>('/bff/kiosk/transaction', {
            body: {
                type: choice,
                transaction_type: choice,
            },
        });

        if (!ok || !payload.data) {
            if (handleExpiredEnvelope(payload)) {
                return;
            }

            errorMessage.value =
                payload.error?.message ?? 'Transaksi tidak dapat dipilih.';

            return;
        }

        syncTiming(payload.data);
        transactionType.value = payload.data.transaction_type;
        isTransactionDialogOpen.value = false;
        step.value = 'transaction_form';
    } finally {
        isLoading.value = false;
    }
}

async function finishCustomer(): Promise<void> {
    if (isLoading.value) {
        return;
    }

    isLoading.value = true;

    try {
        await kioskFetch('/bff/kiosk/reset');
    } finally {
        isLoading.value = false;
        resetToIdle();
    }
}

function formatRupiah(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(Number.isFinite(amount) ? amount : 0);
}

function handleKeydown(event: KeyboardEvent): void {
    if (step.value !== 'pin' && step.value !== 'pin_change') {
        return;
    }

    if (/^\d$/.test(event.key)) {
        event.preventDefault();
        appendDigit(event.key);
    } else if (event.key === 'Backspace') {
        event.preventDefault();
        pinValue.value = pinValue.value.slice(0, -1);
    } else if (event.key === 'Escape') {
        event.preventDefault();
        pinValue.value = '';
    } else if (event.key === 'Enter' && pinValue.value.length === 6) {
        event.preventDefault();
        void submitPin();
    }
}

let idleCheckTimer: number | null = null;

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);

    idleCheckTimer = window.setInterval(() => {
        if (
            step.value !== 'idle' &&
            lastActivityAt.value !== null &&
            idleRemainingSeconds.value <= 0
        ) {
            void kioskFetch('/bff/kiosk/reset').finally(() => {
                resetToIdle(EXPIRED_COPY);
            });
        }
    }, 1000);

    if (
        props.qr_code &&
        step.value === 'idle' &&
        !hasAutoSubmittedQr.value
    ) {
        hasAutoSubmittedQr.value = true;
        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname,
        );
        qrValue.value = props.qr_code;
        void submitEntry();
    }
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);

    if (idleCheckTimer !== null) {
        window.clearInterval(idleCheckTimer);
    }
});

watch(step, () => {
    errorMessage.value = null;
});
</script>

<template>
    <div class="my-auto space-y-4">
        <div v-if="noticeMessage"
            class="rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-medium text-amber-950"
            role="status">
            {{ noticeMessage }}
        </div>

        <div v-if="errorMessage"
            class="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive"
            role="alert">
            {{ errorMessage }}
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1.25fr_0.75fr]">
            <div class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6">
                <div v-if="step === 'idle'" class="flex flex-col gap-5">
                    <div class="space-y-1.5">
                        <p class="font-label text-xs font-bold tracking-[0.15em] text-primary">
                            MULAI TRANSAKSI
                        </p>
                        <h2 class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Pindai QR nasabah
                        </h2>
                        <p class="max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base">
                            Masukkan kode dari lembar QR Anda. Kode akan
                            diperiksa dengan aman tanpa membuka alamat QR.
                        </p>
                    </div>

                    <form class="space-y-3" @submit.prevent="submitEntry">
                        <label for="qr-value" class="block text-sm font-semibold text-foreground">
                            Kode atau tautan QR
                        </label>
                        <div class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4">
                            <QrCode class="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                            <input id="qr-value" v-model="qrValue" data-focus-ring="none"
                                class="min-w-0 flex-1 border-0 bg-transparent text-base outline-none placeholder:text-muted-foreground/70 focus:ring-0 focus:outline-none sm:text-lg data-focus-ring='none'"
                                autocomplete="off" inputmode="text" placeholder="Tempel atau pindai kode QR" />
                        </div>
                        <button type="submit"
                            class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading || !qrValue.trim()">
                            {{ isLoading ? 'Memeriksa kode…' : 'Lanjutkan' }}
                        </button>
                    </form>

                    <p class="flex items-center gap-2 text-xs text-muted-foreground sm:text-sm">
                        <ShieldCheck class="size-4 shrink-0 text-emerald-700" aria-hidden="true" />
                        Data nasabah tidak ditampilkan sebelum PIN
                        terverifikasi.
                    </p>
                </div>

                <div v-else-if="step === 'pin' || step === 'pin_change'" class="mx-auto flex max-w-md flex-col gap-3.5">
                    <button type="button"
                        class="flex min-h-14 w-fit items-center gap-2 rounded-lg px-3 text-sm font-semibold text-muted-foreground hover:bg-muted"
                        @click="finishCustomer">
                        <ArrowLeft class="size-4" aria-hidden="true" />
                        Batal
                    </button>

                    <div class="space-y-1.5 text-center">
                        <div
                            class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-accent text-primary">
                            <KeyRound class="size-6" aria-hidden="true" />
                        </div>
                        <h2 class="text-2xl font-bold text-foreground">
                            {{
                                step === 'pin'
                                    ? 'Verifikasi PIN'
                                    : pinStage === 'new'
                                        ? 'Buat PIN baru'
                                        : 'Konfirmasi PIN baru'
                            }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ maskedName }}
                            <span v-if="step === 'pin'">
                                · {{ accountCount }} rekening
                            </span>
                        </p>
                    </div>

                    <div class="flex justify-center gap-3" aria-label="PIN enam digit">
                        <span v-for="index in 6" :key="index" class="size-4 rounded-full border-2 border-primary"
                            :class="index <= pinValue.length
                                ? 'bg-primary'
                                : 'bg-white'
                                " />
                    </div>

                    <p class="text-center text-sm text-muted-foreground" aria-live="polite">
                        {{
                            step === 'pin'
                                ? `PIN salah ${props.pin_max_failed_attempts} kali akan mengunci akses sementara.`
                                : pinStage === 'new'
                                    ? 'Gunakan enam angka yang tidak berurutan, tidak sama semua, dan berbeda dari PIN sementara.'
                                    : 'Masukkan kembali enam angka PIN baru Anda.'
                        }}
                    </p>

                    <div class="grid grid-cols-3 gap-2">
                        <button v-for="digit in [
                            '1',
                            '2',
                            '3',
                            '4',
                            '5',
                            '6',
                            '7',
                            '8',
                            '9',
                            'Hapus',
                            '0',
                            'Kosongkan',
                        ]" :key="digit" type="button"
                            class="min-h-14 rounded-xl border border-border bg-white text-lg font-semibold text-foreground shadow-xs hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            @click="
                                digit === 'Hapus'
                                    ? (pinValue = pinValue.slice(0, -1))
                                    : digit === 'Kosongkan'
                                        ? (pinValue = '')
                                        : appendDigit(digit)
                                ">
                            {{ digit }}
                        </button>
                    </div>

                    <button type="button"
                        class="min-h-14 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground hover:bg-brand-red-dark disabled:opacity-50"
                        :disabled="pinValue.length !== 6 || isLoading" @click="submitPin">
                        {{
                            isLoading
                                ? 'Memeriksa…'
                                : step === 'pin'
                                    ? 'Verifikasi PIN'
                                    : 'Lanjutkan'
                        }}
                    </button>
                </div>

                <div v-else-if="step === 'verified'" class="flex flex-col gap-4">
                    <div class="flex items-center gap-3">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                            <Check class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-emerald-800">
                                PIN terverifikasi
                            </p>
                            <h2 class="text-xl font-bold text-foreground">
                                Ringkasan nasabah
                            </h2>
                        </div>
                    </div>

                    <div v-if="customerData" class="space-y-4">
                        <p v-if="availability === 'unavailable'"
                            class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                            Saldo belum tersedia. Anda dapat mencoba memuat
                            ulang data rekening.
                        </p>

                        <div class="rounded-xl bg-muted p-4">
                            <p class="text-xs text-muted-foreground">
                                Nama nasabah
                            </p>
                            <p class="text-lg font-bold text-foreground">
                                {{ customerData.nama_cif }}
                            </p>
                            <p class="mt-0.5 font-mono text-xs text-muted-foreground">
                                CIF {{ customerData.cif }}
                            </p>
                        </div>

                        <div class="max-h-60 space-y-2.5 overflow-y-auto pr-1">
                            <article v-for="account in customerData.accounts" :key="account.norek"
                                class="rounded-xl border border-border p-3.5">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <p class="font-semibold text-foreground">
                                            {{ account.produk_label }}
                                        </p>
                                        <p class="mt-0.5 font-mono text-sm text-muted-foreground">
                                            {{ account.norek }}
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-xs text-muted-foreground">
                                            Saldo
                                        </p>
                                        <p class="font-bold text-foreground tabular-nums">
                                            {{
                                                formatRupiah(
                                                    Number(account.saldo),
                                                )
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>

                    <div v-else
                        class="flex flex-col items-center justify-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-6 text-center">
                        <CircleAlert class="size-7 text-amber-700" aria-hidden="true" />
                        <p class="font-semibold text-amber-900">
                            Data rekening belum dapat dimuat.
                        </p>
                        <button type="button"
                            class="min-h-14 rounded-xl border border-amber-400 bg-white px-5 font-semibold text-amber-900"
                            @click="loadCustomer">
                            Coba lagi
                        </button>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button type="button"
                            class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground disabled:opacity-50"
                            :disabled="!customerData" @click="isTransactionDialogOpen = true">
                            Lanjutkan
                        </button>
                        <button type="button"
                            class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted"
                            @click="finishCustomer">
                            Selesai
                        </button>
                    </div>
                </div>

                <div v-else-if="step === 'transaction_form'"
                    class="flex flex-col items-center justify-center gap-4 py-4 text-center">
                    <div class="flex size-14 items-center justify-center rounded-2xl bg-accent text-primary">
                        <Check class="size-7" aria-hidden="true" />
                    </div>
                    <h2 class="text-2xl font-bold text-foreground">
                        {{
                            transactionType === 'deposit'
                                ? 'Slip Setoran'
                                : 'Slip Penarikan'
                        }}
                    </h2>
                    <p class="max-w-md text-muted-foreground">
                        Formulir
                        {{
                            transactionType === 'deposit'
                                ? 'Setor'
                                : 'Penarikan'
                        }}
                        akan tersedia pada tahap berikutnya.
                    </p>
                    <button type="button"
                        class="min-h-14 rounded-xl border border-border px-6 font-semibold hover:bg-muted"
                        @click="finishCustomer">
                        Selesai
                    </button>
                </div>
            </div>

            <aside class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6">
                <div class="space-y-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-xl border border-border bg-muted/50 text-primary">
                        <ShieldCheck class="size-5" aria-hidden="true" />
                    </div>
                    <h3 class="text-lg font-bold text-foreground">
                        Transaksi aman dan nyaman
                    </h3>
                </div>

                <ol class="space-y-3 text-sm text-muted-foreground">
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                            1
                        </span>
                        <span>Pindai QR yang diberikan oleh petugas.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                            2
                        </span>
                        <span>
                            Masukkan PIN enam digit untuk melihat rekening.
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                            3
                        </span>
                        <span>Pilih transaksi yang Anda perlukan.</span>
                    </li>
                </ol>

                <div
                    class="rounded-xl border border-border bg-muted/40 p-3.5 text-xs leading-relaxed text-muted-foreground">
                    Jangan tinggalkan layar sebelum menekan
                    <strong class="font-semibold text-foreground">Selesai</strong>. Sesi akan berakhir otomatis setelah
                    2 menit tanpa
                    aktivitas.
                </div>
            </aside>
        </div>

        <Dialog v-model:open="isTransactionDialogOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Pilih Jenis Transaksi</DialogTitle>
                    <DialogDescription>
                        Pilih layanan transaksi yang ingin Anda lakukan.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-3 pt-2">
                    <button type="button"
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 disabled:opacity-50"
                        :disabled="isLoading" @click="selectTransaction('deposit')">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-700">
                            <ArrowDownLeft class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="font-bold text-foreground">Setor</p>
                            <p class="text-xs text-muted-foreground">
                                Buat slip setoran tunai ke rekening
                            </p>
                        </div>
                    </button>

                    <button type="button"
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 disabled:opacity-50"
                        :disabled="isLoading" @click="selectTransaction('withdrawal')">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                            <ArrowUpRight class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="font-bold text-foreground">Penarikan</p>
                            <p class="text-xs text-muted-foreground">
                                Buat slip penarikan tunai dari rekening
                            </p>
                        </div>
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>