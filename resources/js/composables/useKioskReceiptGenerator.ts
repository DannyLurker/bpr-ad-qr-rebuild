import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import {
    changePin as changePinRoute,
    customer as customerRoute,
    enter as enterRoute,
    reset as resetRoute,
    selectTransaction as selectTransactionRoute,
    verifyPin as verifyPinRoute,
} from '@/actions/App/Http/Controllers/Bff/KioskController';
import { apiRequest } from '@/lib/apiClient';
import type {
    ApiErrorDetails,
    ApiFailureResult,
    KioskCustomerData as KioskCustomerEnvelope,
    KioskEntryData,
    KioskPinData,
    KioskResetData,
    KioskTransactionData,
} from '@/types/api';

export type KioskStep =
    | 'idle'
    | 'pin'
    | 'pin_change'
    | 'verified'
    | 'transaction_form'
    | 'deposit_only';

export type EntryTab = 'qr' | 'account_number';

export type TransactionChoice = 'deposit' | 'withdrawal';

export type PinStage = 'new' | 'confirm';

export type KioskCustomerProjection = NonNullable<
    KioskCustomerEnvelope['customer']
>;

export type DepositAccount = Extract<KioskEntryData, { step: 'deposit_only' }>;

export interface KioskStateProp {
    step: KioskStep;
    masked_name?: string | null;
    account_count?: number | null;
    transaction_type?: TransactionChoice | null;
}

export interface KioskReceiptGeneratorProps {
    kiosk_state: KioskStateProp;
    customer: KioskCustomerProjection | null;
    availability: 'available' | 'unavailable' | null;
    qr_code: string | null;
    pin_max_failed_attempts: number;
    idle_timeout_seconds: number;
    last_activity_at: number | null;
    expired_notice: boolean | string | null;
}

export interface UseKioskReceiptGeneratorReturn {
    step: Ref<KioskStep>;
    entryTab: Ref<EntryTab>;
    qrValue: Ref<string>;
    accountNumber: Ref<string>;
    isLoading: Ref<boolean>;
    maskedName: Ref<string>;
    accountCount: Ref<number>;
    depositAccount: Ref<DepositAccount | null>;
    pinValue: Ref<string>;
    pinStage: Ref<PinStage>;
    customerData: Ref<KioskCustomerProjection | null>;
    transactionType: Ref<TransactionChoice | null>;
    isTransactionDialogOpen: Ref<boolean>;
    errorMessage: Ref<string | null>;
    noticeMessage: Ref<string | null>;
    idleMinutes: ComputedRef<number>;
    pinTitle: ComputedRef<string>;
    pinHint: ComputedRef<string>;
    pinSubmitLabel: ComputedRef<string>;
    transactionLabel: ComputedRef<string>;
    selectEntryTab: (tab: EntryTab) => void;
    handleTabKeydown: (event: KeyboardEvent) => void;
    handleScannedQr: (value: string) => void;
    submitQrEntry: () => Promise<void>;
    submitAccountEntry: () => Promise<void>;
    appendDigit: (digit: string) => void;
    removeDigit: () => void;
    clearDigits: () => void;
    submitPin: () => Promise<void>;
    loadCustomer: () => Promise<void>;
    selectTransaction: (choice: TransactionChoice) => Promise<void>;
    finishCustomer: () => Promise<void>;
}

const EXPIRED_COPY = 'Sesi kios telah berakhir. Silakan mulai kembali.';
const UNAVAILABLE_COPY = 'Data nasabah belum tersedia. Silakan coba lagi.';

/**
 * Owns the lobby kiosk entry, PIN, and transaction state for the receipt generator page.
 */
export function useKioskReceiptGenerator(
    props: Readonly<KioskReceiptGeneratorProps>,
): UseKioskReceiptGeneratorReturn {
    const step = ref<KioskStep>(props.kiosk_state.step);
    const entryTab = ref<EntryTab>('qr');
    const qrValue = ref('');
    const accountNumber = ref('');
    const isLoading = ref(false);

    const maskedName = ref(props.kiosk_state.masked_name ?? '');
    const accountCount = ref(props.kiosk_state.account_count ?? 0);
    const depositAccount = ref<DepositAccount | null>(null);

    const pinValue = ref('');
    const pinStage = ref<PinStage>('new');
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

        return pinStage.value === 'new'
            ? 'Buat PIN baru'
            : 'Konfirmasi PIN baru';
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

    function readFieldMessages(
        details: ApiErrorDetails,
        field: string,
    ): string[] {
        if (details === null || Array.isArray(details)) {
            return [];
        }

        const value = details[field];

        if (typeof value === 'string') {
            return [value];
        }

        if (Array.isArray(value)) {
            return value.filter(
                (item): item is string => typeof item === 'string',
            );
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

        const targetId =
            nextTab === 'qr' ? 'entry-tab-qr' : 'entry-tab-account';

        void nextTick(() => {
            document.getElementById(targetId)?.focus();
        });
    }

    function handleScannedQr(value: string): void {
        if (step.value !== 'idle' || isLoading.value) {
            return;
        }

        qrValue.value = value;
        void submitQrEntry();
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
        const lockMinutes = readNumberDetail(
            result.error.details,
            'lock_minutes',
        );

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

    return {
        step,
        entryTab,
        qrValue,
        accountNumber,
        isLoading,
        maskedName,
        accountCount,
        depositAccount,
        pinValue,
        pinStage,
        customerData,
        transactionType,
        isTransactionDialogOpen,
        errorMessage,
        noticeMessage,
        idleMinutes,
        pinTitle,
        pinHint,
        pinSubmitLabel,
        transactionLabel,
        selectEntryTab,
        handleTabKeydown,
        handleScannedQr,
        submitQrEntry,
        submitAccountEntry,
        appendDigit,
        removeDigit,
        clearDigits,
        submitPin,
        loadCustomer,
        selectTransaction,
        finishCustomer,
    };
}
