<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    ArrowDownLeft,
    ArrowLeft,
    ArrowUpRight,
    Check,
    CircleAlert,
    KeyRound,
    Landmark,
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
import { apiRequest } from '@/lib/apiClient';
import { formatRupiah } from '@/lib/formatters';
import {
    changePin as changePinRoute,
    customer as customerRoute,
    enter as enterRoute,
    reset as resetRoute,
    selectTransaction as selectTransactionRoute,
    verifyPin as verifyPinRoute,
} from '@/actions/App/Http/Controllers/Bff/KioskController';
import type {
    ApiErrorDetails,
    ApiFailureResult,
    KioskCustomerData as KioskCustomerEnvelope,
    KioskEntryData,
    KioskPinData,
    KioskResetData,
    KioskTransactionData,
} from '@/types/api';

type KioskStep =
    | 'idle'
    | 'pin'
    | 'pin_change'
    | 'verified'
    | 'transaction_form'
    | 'deposit_only';

type EntryTab = 'qr' | 'account_number';

type TransactionChoice = 'deposit' | 'withdrawal';

type KioskCustomerProjection = NonNullable<KioskCustomerEnvelope['customer']>;

type DepositAccount = Extract<KioskEntryData, { step: 'deposit_only' }>;

interface KioskStateProp {
    step: KioskStep;
    masked_name?: string | null;
    account_count?: number | null;
    transaction_type?: TransactionChoice | null;
}

const props = defineProps<{
    kiosk_state: KioskStateProp;
    customer: KioskCustomerProjection | null;
    availability: 'available' | 'unavailable' | null;
    qr_code: string | null;
    pin_max_failed_attempts: number;
    idle_timeout_seconds: number;
    last_activity_at: number | null;
    expired_notice: boolean | string | null;
}>();

const EXPIRED_COPY = 'Sesi kios telah berakhir. Silakan mulai kembali.';
const UNAVAILABLE_COPY = 'Data nasabah belum tersedia. Silakan coba lagi.';

const step = ref<KioskStep>(props.kiosk_state.step);
const entryTab = ref<EntryTab>('qr');
const qrValue = ref('');
const accountNumber = ref('');
const isLoading = ref(false);

const maskedName = ref(props.kiosk_state.masked_name ?? '');
const accountCount = ref(props.kiosk_state.account_count ?? 0);
const depositAccount = ref<DepositAccount | null>(null);

const pinValue = ref('');
const pinStage = ref<'new' | 'confirm'>('new');
const newPinDraft = ref('');

const customerData = ref<KioskCustomerProjection | null>(props.customer);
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
const isExpiring = ref(false);

const idleRemainingSeconds = computed(() => {
    if (step.value === 'idle' || lastActivityAt.value === null) {
        return idleTimeoutSeconds.value;
    }

    const elapsed = Math.floor(Date.now() / 1000) - lastActivityAt.value;

    return Math.max(0, idleTimeoutSeconds.value - elapsed);
});

const idleMinutes = computed(() =>
    Math.max(1, Math.round(idleTimeoutSeconds.value / 60)),
);

const pinTitle = computed(() => {
    if (step.value === 'pin') {
        return 'Verifikasi PIN';
    }

    return pinStage.value === 'new' ? 'Buat PIN baru' : 'Konfirmasi PIN baru';
});

const pinHint = computed(() => {
    if (step.value === 'pin') {
        return `PIN salah ${props.pin_max_failed_attempts} kali akan mengunci akses sementara.`;
    }

    return pinStage.value === 'new'
        ? 'Buat PIN baru yang hanya Anda ketahui.'
        : 'Masukkan kembali enam angka PIN baru Anda.';
});

const pinSubmitLabel = computed(() => {
    if (isLoading.value) {
        return 'Memeriksa…';
    }

    if (step.value === 'pin') {
        return 'Verifikasi PIN';
    }

    return pinStage.value === 'new' ? 'Lanjutkan' : 'Simpan PIN';
});

const transactionLabel = computed(() =>
    transactionType.value === 'withdrawal' ? 'Penarikan' : 'Setor',
);

function readFieldMessages(details: ApiErrorDetails, field: string): string[] {
    if (details === null || Array.isArray(details)) {
        return [];
    }

    const value = details[field];

    if (typeof value === 'string') {
        return [value];
    }

    if (Array.isArray(value)) {
        return value.filter((item): item is string => typeof item === 'string');
    }

    return [];
}

function readNumberDetail(
    details: ApiErrorDetails,
    field: string,
): number | null {
    if (details === null || Array.isArray(details)) {
        return null;
    }

    const value = details[field];

    return typeof value === 'number' ? value : null;
}

function clearCustomerState(): void {
    maskedName.value = '';
    accountCount.value = 0;
    depositAccount.value = null;
    pinValue.value = '';
    pinStage.value = 'new';
    newPinDraft.value = '';
    customerData.value = null;
    availability.value = null;
    transactionType.value = null;
    isTransactionDialogOpen.value = false;
    lastActivityAt.value = null;
}

function resetToIdle(notice: string | null = null): void {
    step.value = 'idle';
    qrValue.value = '';
    accountNumber.value = '';
    clearCustomerState();
    errorMessage.value = null;
    noticeMessage.value = notice;
}

function syncTiming(data: {
    last_activity_at: number;
    idle_timeout_seconds: number;
}): void {
    lastActivityAt.value = data.last_activity_at;
    idleTimeoutSeconds.value = data.idle_timeout_seconds;
}

/**
 * The server touches the state on a failed PIN or PIN change but its error
 * envelope carries no timestamp, so the client restarts its own window.
 */
function markLocalActivity(): void {
    lastActivityAt.value = Math.floor(Date.now() / 1000);
}

function applyVerified(data: KioskCustomerEnvelope): void {
    syncTiming(data);
    customerData.value = data.customer;
    availability.value = data.availability;
    newPinDraft.value = '';
    pinStage.value = 'new';
    pinValue.value = '';
    step.value = 'verified';
}

function handleSessionFailure(result: ApiFailureResult): boolean {
    if (result.error.code !== 'KIOSK_SESSION_EXPIRED') {
        return false;
    }

    resetToIdle(result.message || EXPIRED_COPY);

    return true;
}

function selectEntryTab(tab: EntryTab): void {
    entryTab.value = tab;
    errorMessage.value = null;
}

function handleTabKeydown(event: KeyboardEvent): void {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) {
        return;
    }

    event.preventDefault();

    const nextTab: EntryTab =
        event.key === 'Home'
            ? 'qr'
            : event.key === 'End'
                ? 'account_number'
                : entryTab.value === 'qr'
                    ? 'account_number'
                    : 'qr';

    selectEntryTab(nextTab);

    const targetId = nextTab === 'qr' ? 'entry-tab-qr' : 'entry-tab-account';

    void nextTick(() => {
        document.getElementById(targetId)?.focus();
    });
}

async function submitQrEntry(): Promise<void> {
    const value = qrValue.value.trim();

    if (value === '' || isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;
    noticeMessage.value = null;

    try {
        const result = await apiRequest<KioskEntryData>(enterRoute.post(), {
            body: {
                entry_type: 'qr',
                value,
            },
        });

        if (!result.ok) {
            clearCustomerState();
            errorMessage.value =
                result.status === 404
                    ? 'Kode QR tidak ditemukan atau tidak valid. Silakan periksa kembali.'
                    : result.message;

            return;
        }

        applyEntry(result.data);
    } finally {
        isLoading.value = false;
    }
}

async function submitAccountEntry(): Promise<void> {
    const value = accountNumber.value.trim();

    if (value === '' || isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;
    noticeMessage.value = null;

    try {
        const result = await apiRequest<KioskEntryData>(enterRoute.post(), {
            body: {
                entry_type: 'account_number',
                value,
            },
        });

        if (!result.ok) {
            clearCustomerState();
            errorMessage.value =
                result.status === 404
                    ? 'Nomor rekening tidak ditemukan. Periksa kembali nomor Anda atau gunakan lembar QR.'
                    : result.message;

            return;
        }

        applyEntry(result.data);
    } finally {
        isLoading.value = false;
    }
}

function applyEntry(data: KioskEntryData): void {
    syncTiming(data);

    if (data.step === 'pin') {
        maskedName.value = data.masked_name;
        accountCount.value = data.account_count;
        depositAccount.value = null;
        pinValue.value = '';
        pinStage.value = 'new';
        newPinDraft.value = '';
        step.value = 'pin';

        return;
    }

    maskedName.value = data.masked_name;
    accountCount.value = 0;
    depositAccount.value = data;
    pinValue.value = '';
    step.value = 'deposit_only';
}

function appendDigit(digit: string): void {
    if (isLoading.value || pinValue.value.length >= 6) {
        return;
    }

    if (/^\d$/.test(digit)) {
        pinValue.value += digit;
    }
}

function removeDigit(): void {
    if (isLoading.value) {
        return;
    }

    pinValue.value = pinValue.value.slice(0, -1);
}

function clearDigits(): void {
    if (isLoading.value) {
        return;
    }

    pinValue.value = '';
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
            const result = await apiRequest<KioskPinData>(
                verifyPinRoute.post(),
                { body: { pin: submittedPin } },
            );

            if (!result.ok) {
                if (handleSessionFailure(result)) {
                    return;
                }

                applyPinFailure(result);

                return;
            }

            syncTiming(result.data);

            if (result.data.step === 'pin_change') {
                pinStage.value = 'new';
                newPinDraft.value = '';
                step.value = 'pin_change';

                return;
            }

            applyVerified(result.data);

            return;
        }

        if (step.value === 'pin_change') {
            const result = await apiRequest<KioskCustomerEnvelope>(
                changePinRoute.post(),
                {
                    body: {
                        pin: newPinDraft.value,
                        pin_confirmation: submittedPin,
                    },
                },
            );

            if (!result.ok) {
                if (handleSessionFailure(result)) {
                    return;
                }

                if (result.error.code === 'CONFLICT') {
                    resetToIdle(
                        result.message ||
                        'Sesi PIN sudah berubah. Silakan mulai kembali.',
                    );

                    return;
                }

                applyPinChangeFailure(result);

                return;
            }

            applyVerified(result.data);
        }
    } finally {
        isLoading.value = false;
    }
}

function applyPinFailure(result: ApiFailureResult): void {
    const remainingAttempts = readNumberDetail(
        result.error.details,
        'remaining_attempts',
    );
    const lockMinutes = readNumberDetail(result.error.details, 'lock_minutes');

    markLocalActivity();

    if (result.status === 422 && remainingAttempts !== null) {
        errorMessage.value = `PIN salah. Sisa ${remainingAttempts} percobaan.`;

        return;
    }

    if (result.status === 423 && lockMinutes !== null) {
        errorMessage.value = `Akses terkunci sementara. Coba lagi dalam ${lockMinutes} menit.`;

        return;
    }

    errorMessage.value = result.message;
}

function applyPinChangeFailure(result: ApiFailureResult): void {
    const pinMessages = readFieldMessages(result.error.details, 'pin');
    const confirmationMessages = readFieldMessages(
        result.error.details,
        'pin_confirmation',
    );

    markLocalActivity();
    errorMessage.value =
        confirmationMessages[0] ??
        pinMessages[0] ??
        'PIN baru belum memenuhi ketentuan.';

    pinValue.value = '';

    if (pinMessages.length > 0) {
        newPinDraft.value = '';
        pinStage.value = 'new';

        return;
    }

    if (confirmationMessages.length > 0) {
        pinStage.value = 'confirm';
    }
}

async function loadCustomer(): Promise<void> {
    if (isLoading.value) {
        return;
    }

    isLoading.value = true;
    errorMessage.value = null;

    try {
        const result = await apiRequest<KioskCustomerEnvelope>(
            customerRoute.get(),
        );

        if (!result.ok) {
            if (handleSessionFailure(result)) {
                return;
            }

            availability.value = 'unavailable';
            errorMessage.value = result.message || UNAVAILABLE_COPY;

            return;
        }

        syncTiming(result.data);
        customerData.value = result.data.customer;
        availability.value = result.data.availability;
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
        const result = await apiRequest<KioskTransactionData>(
            selectTransactionRoute.post(),
            { body: { type: choice } },
        );

        if (!result.ok) {
            if (handleSessionFailure(result)) {
                return;
            }

            isTransactionDialogOpen.value = false;
            errorMessage.value = result.message;

            return;
        }

        syncTiming(result.data);
        transactionType.value = result.data.transaction_type;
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
        await apiRequest<KioskResetData>(resetRoute.post());
    } finally {
        isLoading.value = false;
        resetToIdle();
    }
}

async function expireSession(): Promise<void> {
    if (isExpiring.value) {
        return;
    }

    isExpiring.value = true;

    try {
        await apiRequest<KioskResetData>(resetRoute.post());
    } finally {
        isExpiring.value = false;
        resetToIdle(EXPIRED_COPY);
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (step.value !== 'pin' && step.value !== 'pin_change') {
        return;
    }

    if (event.ctrlKey || event.metaKey || event.altKey) {
        return;
    }

    const target = event.target as HTMLElement | null;
    const focusedButton = target?.tagName === 'BUTTON';

    if (/^\d$/.test(event.key)) {
        event.preventDefault();
        appendDigit(event.key);

        return;
    }

    if (event.key === 'Backspace') {
        event.preventDefault();
        removeDigit();

        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        clearDigits();

        return;
    }

    if (
        event.key === 'Enter' &&
        pinValue.value.length === 6 &&
        !focusedButton
    ) {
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
            void expireSession();
        }
    }, 1000);

    if (step.value === 'verified' && customerData.value === null) {
        void loadCustomer();
    }

    if (props.qr_code && step.value === 'idle' && !hasAutoSubmittedQr.value) {
        hasAutoSubmittedQr.value = true;
        window.history.replaceState(
            window.history.state,
            '',
            window.location.pathname,
        );
        qrValue.value = props.qr_code;
        void submitQrEntry();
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
        <h1 class="sr-only">Kios Layanan Slip Transaksi</h1>

        <div v-if="noticeMessage"
            class="rounded-xl border border-warning/30 bg-warning/10 px-4 py-3 text-sm font-medium text-foreground"
            role="status">
            {{ noticeMessage }}
        </div>

        <div v-if="errorMessage"
            class="rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm font-medium text-destructive"
            role="alert">
            {{ errorMessage }}
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1.25fr_0.75fr]">
            <section aria-label="Layanan transaksi nasabah"
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6">
                <div v-if="step === 'idle'" class="flex flex-col gap-5">
                    <div class="space-y-1.5">
                        <p class="font-label text-xs font-bold tracking-[0.15em] text-primary">
                            LAYANAN TRANSAKSI
                        </p>
                        <h2 class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Selamat datang
                        </h2>
                        <p class="max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base">
                            Pindai QR nasabah atau masukkan nomor rekening untuk
                            memulai.
                        </p>
                    </div>

                    <div role="tablist" aria-label="Cara masuk" class="flex gap-1 border-b border-border"
                        @keydown="handleTabKeydown">
                        <button id="entry-tab-qr" type="button" role="tab" :aria-selected="entryTab === 'qr'"
                            aria-controls="entry-panel-qr" :tabindex="entryTab === 'qr' ? 0 : -1"
                            class="min-h-14 border-b-2 px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="entryTab === 'qr'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                                " @click="selectEntryTab('qr')">
                            Pindai QR
                        </button>
                        <button id="entry-tab-account" type="button" role="tab"
                            :aria-selected="entryTab === 'account_number'" aria-controls="entry-panel-account"
                            :tabindex="entryTab === 'account_number' ? 0 : -1"
                            class="min-h-14 border-b-2 px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="entryTab === 'account_number'
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:text-foreground'
                                " @click="selectEntryTab('account_number')">
                            Nomor rekening
                        </button>
                    </div>

                    <div v-show="entryTab === 'qr'" id="entry-panel-qr" role="tabpanel" aria-labelledby="entry-tab-qr">
                        <form class="space-y-3" @submit.prevent="submitQrEntry">
                            <label for="qr-value" class="block text-sm font-semibold text-foreground">
                                Kode atau tautan QR
                            </label>
                            <div class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4">
                                <QrCode class="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <input id="qr-value" v-model="qrValue" autocomplete="off" inputmode="text"
                                    class="min-w-0 flex-1 border-0 bg-transparent text-base outline-none placeholder:text-muted-foreground sm:text-lg "
                                    placeholder="Tempel atau pindai kode QR" data-focus-ring="none" />

                            </div>
                            <p class="text-xs leading-relaxed text-muted-foreground sm:text-sm">
                                Masukkan kode dari lembar QR Anda. Kode hanya
                                diperiksa oleh sistem bank.
                            </p>
                            <button type="submit"
                                class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="isLoading || !qrValue.trim()">
                                {{
                                    isLoading ? 'Memeriksa kode…' : 'Lanjutkan'
                                }}
                            </button>
                        </form>
                    </div>

                    <div v-show="entryTab === 'account_number'" id="entry-panel-account" role="tabpanel"
                        aria-labelledby="entry-tab-account">
                        <form class="space-y-3" @submit.prevent="submitAccountEntry">
                            <label for="account-number" class="block text-sm font-semibold text-foreground">
                                Nomor rekening nasabah
                            </label>
                            <div class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4">
                                <Landmark class="size-5 shrink-0 text-muted-foreground" aria-hidden="true" />
                                <input id="account-number" v-model="accountNumber" autocomplete="off"
                                    inputmode="numeric"
                                    class="min-w-0 flex-1 border-0 bg-transparent font-mono text-base outline-none placeholder:text-muted-foreground sm:text-lg"
                                    data-focus-ring="none" placeholder="Masukkan nomor rekening" />
                            </div>
                            <p class="text-xs leading-relaxed text-muted-foreground sm:text-sm">
                                Jalur nomor rekening hanya untuk setoran. Saldo
                                tidak ditampilkan.
                            </p>
                            <button type="submit"
                                class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="isLoading || !accountNumber.trim()">
                                {{
                                    isLoading
                                        ? 'Memeriksa rekening…'
                                        : 'Lanjutkan'
                                }}
                            </button>
                        </form>
                    </div>

                    <p class="flex items-start gap-2 text-xs leading-relaxed text-muted-foreground sm:text-sm">
                        <ShieldCheck class="mt-0.5 size-4 shrink-0 text-success" aria-hidden="true" />
                        Saldo hanya ditampilkan setelah PIN terverifikasi.
                    </p>
                </div>

                <div v-else-if="step === 'pin' || step === 'pin_change'" class="mx-auto flex max-w-md flex-col gap-3.5">
                    <button type="button"
                        class="flex min-h-14 w-fit items-center gap-2 rounded-lg px-3 text-sm font-semibold text-muted-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        :disabled="isLoading" @click="finishCustomer">
                        <ArrowLeft class="size-4" aria-hidden="true" />
                        Batal
                    </button>

                    <div class="space-y-1.5 text-center">
                        <div
                            class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-accent text-primary">
                            <KeyRound class="size-6" aria-hidden="true" />
                        </div>
                        <h2 class="text-2xl font-bold text-foreground">
                            {{ pinTitle }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ maskedName }}
                            <span v-if="step === 'pin'">
                                · {{ accountCount }} rekening
                            </span>
                        </p>
                    </div>

                    <ul v-if="step === 'pin_change' && pinStage === 'new'"
                        class="space-y-1 rounded-xl bg-muted/60 px-4 py-3 text-left text-sm text-muted-foreground">
                        <li>Gunakan enam angka.</li>
                        <li>
                            Jangan pakai angka sama berulang atau berurutan.
                        </li>
                        <li>Jangan pakai PIN sementara Anda.</li>
                    </ul>

                    <div class="flex justify-center gap-3" aria-hidden="true">
                        <span v-for="index in 6" :key="index" class="size-4 rounded-full border-2 border-primary"
                            :class="index <= pinValue.length
                                ? 'bg-primary'
                                : 'bg-card'
                                " />
                    </div>

                    <p class="sr-only" aria-live="polite">
                        {{ pinValue.length }} dari 6 digit PIN dimasukkan.
                    </p>

                    <p class="text-center text-sm text-muted-foreground" aria-live="polite">
                        {{ pinHint }}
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
                            class="min-h-14 rounded-xl border border-border bg-card text-lg font-semibold text-foreground shadow-xs hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading" @click="
                                digit === 'Hapus'
                                    ? removeDigit()
                                    : digit === 'Kosongkan'
                                        ? clearDigits()
                                        : appendDigit(digit)
                                ">
                            {{ digit }}
                        </button>
                    </div>

                    <button type="button"
                        class="min-h-14 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="pinValue.length !== 6 || isLoading" @click="submitPin">
                        {{ pinSubmitLabel }}
                    </button>
                </div>

                <div v-else-if="step === 'verified'" class="flex flex-col gap-4">
                    <div class="flex items-center gap-3">
                        <div class="flex size-11 items-center justify-center rounded-xl bg-success/10 text-success">
                            <Check class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-success">
                                PIN terverifikasi
                            </p>
                            <h2 class="text-xl font-bold text-foreground">
                                Ringkasan nasabah
                            </h2>
                        </div>
                    </div>

                    <div v-if="customerData" class="space-y-4">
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
                                    <div class="min-w-0">
                                        <p class="font-semibold text-foreground">
                                            {{ account.produk_label }}
                                        </p>
                                        <p class="mt-0.5 font-mono text-sm break-all text-muted-foreground">
                                            {{ account.norek }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 text-right">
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
                        class="flex flex-col items-center justify-center gap-3 rounded-xl border border-warning/30 bg-warning/10 p-6 text-center">
                        <CircleAlert class="size-7 text-warning" aria-hidden="true" />
                        <p class="font-semibold text-foreground">
                            Data rekening belum dapat dimuat.
                        </p>
                        <p class="text-sm text-foreground">
                            {{
                                isLoading
                                    ? 'Memuat data rekening…'
                                    : 'Periksa koneksi jaringan lalu coba lagi.'
                            }}
                        </p>
                        <button type="button"
                            class="min-h-14 rounded-xl border border-warning/40 bg-card px-5 font-semibold text-foreground hover:bg-warning/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading" @click="loadCustomer">
                            Coba lagi
                        </button>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button type="button"
                            class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!customerData || isLoading" @click="isTransactionDialogOpen = true">
                            Lanjutkan
                        </button>
                        <button type="button"
                            class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading" @click="finishCustomer">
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
                        Formulir {{ transactionLabel }} akan tersedia pada tahap
                        berikutnya.
                    </p>
                    <button type="button"
                        class="min-h-14 rounded-xl border border-border px-6 font-semibold hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading" @click="finishCustomer">
                        Selesai
                    </button>
                </div>

                <div v-else-if="step === 'deposit_only'" class="flex flex-col gap-4">
                    <div class="space-y-1.5">
                        <p class="font-label text-xs font-bold tracking-[0.15em] text-primary">
                            SETORAN TUNAI
                        </p>
                        <h2 class="text-2xl font-bold text-foreground">
                            Setoran ke rekening
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ maskedName }}
                        </p>
                    </div>

                    <div v-if="depositAccount"
                        class="flex items-center gap-3 rounded-xl border border-primary/20 bg-accent px-4 py-3">
                        <Landmark class="size-5 shrink-0 text-primary" aria-hidden="true" />
                        <div class="min-w-0">
                            <p class="text-xs text-muted-foreground">
                                Rekening tujuan setoran
                            </p>
                            <p class="font-mono text-sm font-semibold break-all text-foreground">
                                {{ depositAccount.matched_norek }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ depositAccount.produk_label }}
                            </p>
                        </div>
                    </div>

                    <p class="rounded-xl bg-muted/60 px-4 py-3 text-sm leading-relaxed text-muted-foreground">
                        Untuk penarikan tunai, silakan gunakan lembar QR atau
                        hubungi petugas.
                    </p>

                    <div class="rounded-xl border border-dashed border-border px-4 py-6 text-center">
                        <p class="text-sm text-muted-foreground">
                            Formulir Setor akan tersedia pada tahap berikutnya.
                        </p>
                    </div>

                    <button type="button"
                        class="min-h-14 rounded-xl bg-primary px-6 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading" @click="finishCustomer">
                        Selesai
                    </button>
                </div>
            </section>

            <aside class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6">
                <div class="space-y-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-xl border border-border bg-muted/50 text-primary">
                        <ShieldCheck class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-lg font-bold text-foreground">
                        Transaksi aman dan nyaman
                    </h2>
                </div>

                <ol class="space-y-3 text-sm text-muted-foreground">
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                            1
                        </span>
                        <span>
                            Pindai QR atau masukkan nomor rekening Anda.
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground">
                            2
                        </span>
                        <span>
                            Jika memakai lembar QR, masukkan PIN enam digit.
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
                    <strong class="font-semibold text-foreground">Selesai</strong>. Sesi berakhir otomatis setelah {{
                        idleMinutes }} menit
                    tanpa aktivitas.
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
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="isLoading" @click="selectTransaction('deposit')">
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-success/10 text-success">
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
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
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
