import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import {
    changePin as changePinRoute,
    customer as customerRoute,
    enter as enterRoute,
    printSlip as printSlipRoute,
    previewSlip as previewSlipRoute,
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
    KioskSlipReviewData,
    KioskSlipPrintData,
    KioskTransactionData,
} from '@/types/api';

export type KioskServerStep =
    | 'idle'
    | 'pin'
    | 'pin_change'
    | 'verified'
    | 'transaction_form'
    | 'deposit_only'
    | 'slip_printed';

export type KioskStep = KioskServerStep | 'slip_form' | 'slip_review';

export type EntryTab = 'qr' | 'account_number';

export type TransactionChoice = 'deposit' | 'withdrawal';

export type PinStage = 'new' | 'confirm';

export type KioskSlipField =
    | 'account_number'
    | 'amount'
    | 'initiator_phone_number'
    | 'source_of_funds'
    | 'remarks';

export type KioskSlipFieldErrors = Record<KioskSlipField, string | null>;

export type KioskCustomerProjection = NonNullable<
    KioskCustomerEnvelope['customer']
>;

export type DepositAccount = Extract<KioskEntryData, { step: 'deposit_only' }>;

export interface KioskStateProp {
    step: KioskServerStep;
    entry_mode?: EntryTab | null;
    matched_account?: string | null;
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
    entryMode: Ref<EntryTab>;
    isQrFlow: ComputedRef<boolean>;
    qrValue: Ref<string>;
    accountNumber: Ref<string>;
    isLoading: Ref<boolean>;
    maskedName: Ref<string>;
    accountCount: Ref<number>;
    depositAccount: Ref<DepositAccount | null>;
    matchedAccountNumber: Ref<string>;
    selectedAccountNumber: Ref<string>;
    amountInput: Ref<string>;
    phoneNumberInput: Ref<string>;
    sourceOfFundsInput: Ref<string>;
    remarksInput: Ref<string>;
    slipReview: Ref<KioskSlipReviewData | null>;
    showDuplicateWarning: Ref<boolean>;
    duplicateRiskAcknowledged: Ref<boolean>;
    pinValue: Ref<string>;
    pinStage: Ref<PinStage>;
    customerData: Ref<KioskCustomerProjection | null>;
    transactionType: Ref<TransactionChoice | null>;
    isTransactionDialogOpen: Ref<boolean>;
    errorMessage: Ref<string | null>;
    qrFieldError: Ref<string | null>;
    accountFieldError: Ref<string | null>;
    pinFieldError: Ref<string | null>;
    slipFieldErrors: Ref<KioskSlipFieldErrors>;
    noticeMessage: Ref<string | null>;
    idleMinutes: ComputedRef<number>;
    pinTitle: ComputedRef<string>;
    pinHint: ComputedRef<string>;
    pinSubmitLabel: ComputedRef<string>;
    slipTitle: ComputedRef<string>;
    canPreview: ComputedRef<boolean>;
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
    openTransactionDialog: () => void;
    backFromSlipForm: () => Promise<void>;
    addAmountToInput: (amount: number) => void;
    normalizeAmountInput: () => void;
    submitSlipPreview: () => Promise<void>;
    submitSlipPrint: () => Promise<void>;
    backToSlipForm: () => void;
    finishCustomer: () => Promise<void>;
}

const EXPIRED_COPY = 'Sesi kios telah berakhir. Silakan mulai kembali.';
const UNAVAILABLE_COPY = 'Data nasabah belum tersedia. Silakan coba lagi.';
const UNCERTAIN_PRINT_COPY =
    'Pengiriman slip terputus. Kertas mungkin sudah tercetak. Periksa hasil cetak sebelum membuat pratinjau baru.';

/**
 * Owns the lobby kiosk entry, PIN, and transaction state for the receipt generator page.
 */
export function useKioskReceiptGenerator(
    props: Readonly<KioskReceiptGeneratorProps>,
): UseKioskReceiptGeneratorReturn {
    const initialStep: KioskStep =
        props.kiosk_state.step === 'transaction_form' ||
        props.kiosk_state.step === 'deposit_only'
            ? 'slip_form'
            : props.kiosk_state.step;

    const step = ref<KioskStep>(initialStep);
    const entryTab = ref<EntryTab>('qr');
    const entryMode = ref<EntryTab>(
        props.kiosk_state.entry_mode ??
            (props.kiosk_state.step === 'deposit_only'
                ? 'account_number'
                : 'qr'),
    );
    const qrValue = ref('');
    const accountNumber = ref('');
    const isLoading = ref(false);

    const maskedName = ref(props.kiosk_state.masked_name ?? '');
    const accountCount = ref(props.kiosk_state.account_count ?? 0);
    const depositAccount = ref<DepositAccount | null>(null);
    const matchedAccountNumber = ref(props.kiosk_state.matched_account ?? '');
    const selectedAccountNumber = ref('');
    const amountInput = ref('');
    const phoneNumberInput = ref('');
    const sourceOfFundsInput = ref('Tunai');
    const remarksInput = ref('');
    const slipReview = ref<KioskSlipReviewData | null>(null);
    const showDuplicateWarning = ref(false);
    const duplicateRiskAcknowledged = ref(false);

    const isQrFlow = computed(() => entryMode.value === 'qr');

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
    const qrFieldError = ref<string | null>(null);
    const accountFieldError = ref<string | null>(null);
    const pinFieldError = ref<string | null>(null);
    const slipFieldErrors = ref<KioskSlipFieldErrors>({
        account_number: null,
        amount: null,
        initiator_phone_number: null,
        source_of_funds: null,
        remarks: null,
    });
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

    const slipTitle = computed(() =>
        transactionType.value === 'withdrawal'
            ? 'Slip Penarikan'
            : 'Slip Setoran',
    );

    const canPreview = computed(() => {
        if (isLoading.value) {
            return false;
        }

        const amount = Number(amountInput.value);

        if (!Number.isInteger(amount) || amount < 1) {
            return false;
        }

        if (showDuplicateWarning.value && !duplicateRiskAcknowledged.value) {
            return false;
        }

        if (phoneNumberInput.value.trim() === '') {
            return false;
        }

        return entryMode.value === 'account_number'
            ? matchedAccountNumber.value !== ''
            : selectedAccountNumber.value !== '';
    });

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

    function clearSlipFieldErrors(): void {
        slipFieldErrors.value = {
            account_number: null,
            amount: null,
            initiator_phone_number: null,
            source_of_funds: null,
            remarks: null,
        };
    }

    function setSlipFieldErrors(details: ApiErrorDetails): boolean {
        const fields: KioskSlipField[] = [
            'account_number',
            'amount',
            'initiator_phone_number',
            'source_of_funds',
            'remarks',
        ];
        const nextErrors: KioskSlipFieldErrors = {
            account_number: null,
            amount: null,
            initiator_phone_number: null,
            source_of_funds: null,
            remarks: null,
        };
        let hasErrors = false;

        for (const field of fields) {
            const [message] = readFieldMessages(details, field);

            nextErrors[field] = message ?? null;

            if (message !== undefined) {
                hasErrors = true;
            }
        }

        slipFieldErrors.value = nextErrors;

        return hasErrors;
    }

    watch(qrValue, () => {
        qrFieldError.value = null;
    });

    watch(accountNumber, () => {
        accountFieldError.value = null;
    });

    watch(selectedAccountNumber, () => {
        slipFieldErrors.value.account_number = null;
    });

    watch(amountInput, () => {
        slipFieldErrors.value.amount = null;
    });

    watch(phoneNumberInput, () => {
        slipFieldErrors.value.initiator_phone_number = null;
    });

    watch(sourceOfFundsInput, () => {
        slipFieldErrors.value.source_of_funds = null;
    });

    watch(remarksInput, () => {
        slipFieldErrors.value.remarks = null;
    });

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

    function readBooleanDetail(
        details: ApiErrorDetails,
        field: string,
    ): boolean {
        if (details === null || Array.isArray(details)) {
            return false;
        }

        return details[field] === true;
    }

    function clearDuplicateWarning(): void {
        showDuplicateWarning.value = false;
        duplicateRiskAcknowledged.value = false;
    }

    function resetSlipForm(): void {
        selectedAccountNumber.value = '';
        amountInput.value = '';
        phoneNumberInput.value = '';
        sourceOfFundsInput.value = 'Tunai';
        remarksInput.value = '';
        slipReview.value = null;
        clearSlipFieldErrors();
    }

    function clearCustomerState(): void {
        clearDuplicateWarning();
        maskedName.value = '';
        accountCount.value = 0;
        depositAccount.value = null;
        entryMode.value = 'qr';
        matchedAccountNumber.value = '';
        resetSlipForm();
        pinValue.value = '';
        pinStage.value = 'new';
        newPinDraft.value = '';
        customerData.value = null;
        availability.value = null;
        transactionType.value = null;
        isTransactionDialogOpen.value = false;
        lastActivityAt.value = null;
        pinFieldError.value = null;
        clearSlipFieldErrors();
    }

    function resetToIdle(notice: string | null = null): void {
        step.value = 'idle';
        qrValue.value = '';
        accountNumber.value = '';
        clearCustomerState();
        errorMessage.value = null;
        qrFieldError.value = null;
        accountFieldError.value = null;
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
        entryMode.value = 'qr';
        matchedAccountNumber.value = '';
        transactionType.value = null;
        newPinDraft.value = '';
        pinStage.value = 'new';
        pinValue.value = '';
        resetSlipForm();

        const accountNumbers =
            data.customer?.accounts.map((account) => account.norek) ?? [];

        if (accountNumbers.length === 1) {
            selectedAccountNumber.value = accountNumbers[0] ?? '';
        }

        // The early customer/account summary step was removed: PIN success
        // goes straight to the transaction choice dialog. The transient
        // verified step only backs that dialog (and reload resume).
        step.value = 'verified';
        isTransactionDialogOpen.value = true;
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
        qrFieldError.value = null;
        accountFieldError.value = null;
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
        qrFieldError.value = null;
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
                qrFieldError.value =
                    readFieldMessages(result.error.details, 'value')[0] ??
                    (result.status === 404
                        ? 'Kode QR tidak ditemukan atau tidak valid. Silakan periksa kembali.'
                        : result.message);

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
        accountFieldError.value = null;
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
                accountFieldError.value =
                    readFieldMessages(result.error.details, 'value')[0] ??
                    (result.status === 404
                        ? 'Nomor rekening tidak ditemukan. Periksa kembali nomor Anda atau gunakan lembar QR.'
                        : result.message);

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
            entryMode.value = 'qr';
            matchedAccountNumber.value = '';
            transactionType.value = null;
            pinValue.value = '';
            pinStage.value = 'new';
            newPinDraft.value = '';
            step.value = 'pin';

            return;
        }

        maskedName.value = data.masked_name;
        accountCount.value = 0;
        depositAccount.value = data;
        entryMode.value = 'account_number';
        matchedAccountNumber.value = data.matched_norek;
        transactionType.value = 'deposit';
        resetSlipForm();
        pinValue.value = '';
        step.value = 'slip_form';
    }

    function appendDigit(digit: string): void {
        if (isLoading.value || pinValue.value.length >= 6) {
            return;
        }

        if (/^\d$/.test(digit)) {
            pinValue.value += digit;
            pinFieldError.value = null;
        }
    }

    function removeDigit(): void {
        if (isLoading.value) {
            return;
        }

        pinValue.value = pinValue.value.slice(0, -1);
        pinFieldError.value = null;
    }

    function clearDigits(): void {
        if (isLoading.value) {
            return;
        }

        pinValue.value = '';
        pinFieldError.value = null;
    }

    async function submitPin(): Promise<void> {
        if (pinValue.value.length !== 6 || isLoading.value) {
            return;
        }

        errorMessage.value = null;
        pinFieldError.value = null;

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
            pinFieldError.value = `PIN salah. Sisa ${remainingAttempts} percobaan.`;

            return;
        }

        if (result.status === 423 && lockMinutes !== null) {
            pinFieldError.value = `Akses terkunci sementara. Coba lagi dalam ${lockMinutes} menit.`;

            return;
        }

        pinFieldError.value = result.message;
    }

    function applyPinChangeFailure(result: ApiFailureResult): void {
        const pinMessages = readFieldMessages(result.error.details, 'pin');
        const confirmationMessages = readFieldMessages(
            result.error.details,
            'pin_confirmation',
        );

        markLocalActivity();
        pinFieldError.value =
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

            const accountNumbers =
                result.data.customer?.accounts.map(
                    (account) => account.norek,
                ) ?? [];

            if (
                !accountNumbers.includes(selectedAccountNumber.value) ||
                selectedAccountNumber.value === ''
            ) {
                selectedAccountNumber.value =
                    accountNumbers.length === 1 ? accountNumbers[0] : '';
            }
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
            slipReview.value = null;
            step.value = 'slip_form';
        } finally {
            isLoading.value = false;
        }
    }

    function normalizeAmountInput(): void {
        amountInput.value = amountInput.value.replace(/\D/g, '').slice(0, 15);
    }

    function addAmountToInput(amount: number): void {
        if (isLoading.value || !Number.isInteger(amount) || amount < 1) {
            return;
        }

        const current = Number(amountInput.value.replace(/\D/g, '')) || 0;
        amountInput.value = String(
            Math.min(current + amount, 999_999_999_999_999),
        );
        normalizeAmountInput();
    }

    function openTransactionDialog(): void {
        if (isLoading.value) {
            return;
        }

        isTransactionDialogOpen.value = true;
    }

    async function backFromSlipForm(): Promise<void> {
        if (entryMode.value === 'qr') {
            openTransactionDialog();

            return;
        }

        await finishCustomer();
    }

    async function submitSlipPreview(): Promise<void> {
        if (!canPreview.value) {
            return;
        }

        isLoading.value = true;
        errorMessage.value = null;
        clearSlipFieldErrors();

        try {
            const result = await apiRequest<KioskSlipReviewData>(
                previewSlipRoute.post(),
                {
                    body: {
                        ...(entryMode.value === 'qr'
                            ? { account_number: selectedAccountNumber.value }
                            : {}),
                        amount: Number(amountInput.value),
                        initiator_phone_number: phoneNumberInput.value.trim(),
                        source_of_funds:
                            transactionType.value === 'deposit'
                                ? sourceOfFundsInput.value.trim() || null
                                : null,
                        remarks: remarksInput.value.trim() || null,
                    },
                },
            );

            if (!result.ok) {
                if (handleSessionFailure(result)) {
                    return;
                }

                if (result.status === 404) {
                    slipFieldErrors.value.account_number =
                        'Rekening tidak ditemukan atau bukan milik nasabah ini.';

                    return;
                }

                if (result.status === 409 && result.error.code === 'CONFLICT') {
                    errorMessage.value =
                        result.message ||
                        'Pilih jenis transaksi terlebih dahulu.';

                    return;
                }

                if (setSlipFieldErrors(result.error.details)) {
                    return;
                }

                errorMessage.value = result.message;

                return;
            }

            syncTiming(result.data);
            clearDuplicateWarning();
            slipReview.value = result.data;
            step.value = 'slip_review';
        } finally {
            isLoading.value = false;
        }
    }

    async function submitSlipPrint(): Promise<void> {
        const review = slipReview.value;

        if (isLoading.value || review === null) {
            return;
        }

        isLoading.value = true;
        errorMessage.value = null;
        clearSlipFieldErrors();

        try {
            const result = await apiRequest<KioskSlipPrintData>(
                printSlipRoute.post(),
                {
                    body: {
                        idempotency_key: review.idempotency_key,
                        preview_token: review.preview_token,
                        account_number: review.account_number,
                        amount: review.amount,
                        initiator_phone_number: review.phone_number,
                        source_of_funds: review.source_of_funds,
                        remarks: review.remarks,
                    },
                },
            );

            if (!result.ok) {
                if (handleSessionFailure(result)) {
                    return;
                }

                lastActivityAt.value = Math.floor(Date.now() / 1000);
                slipReview.value = null;
                step.value = 'slip_form';

                const uncertain = readBooleanDetail(
                    result.error.details,
                    'uncertain',
                );
                const retryRequiresNewPreview = readBooleanDetail(
                    result.error.details,
                    'retry_requires_new_preview',
                );
                const isNetworkFailure = result.error.code === 'NETWORK_ERROR';

                const isUnresolvedDuplicate =
                    result.status === 409 && retryRequiresNewPreview;

                showDuplicateWarning.value =
                    uncertain || isUnresolvedDuplicate || isNetworkFailure;
                duplicateRiskAcknowledged.value = false;

                if (isNetworkFailure && !uncertain) {
                    errorMessage.value = UNCERTAIN_PRINT_COPY;

                    return;
                }

                const amountMessage = readFieldMessages(
                    result.error.details,
                    'amount',
                )[0];

                if (amountMessage !== undefined) {
                    slipFieldErrors.value.amount = amountMessage;

                    return;
                }

                errorMessage.value = result.message;

                return;
            }

            syncTiming(result.data);
            slipReview.value = null;
            step.value = 'slip_printed';
        } finally {
            isLoading.value = false;
        }
    }

    function backToSlipForm(): void {
        if (isLoading.value) {
            return;
        }

        slipReview.value = null;
        errorMessage.value = null;
        clearSlipFieldErrors();
        step.value = 'slip_form';
    }

    async function finishCustomer(): Promise<void> {
        if (isLoading.value) {
            return;
        }

        isLoading.value = true;

        try {
            const result = await apiRequest<KioskResetData>(resetRoute.post());

            if (!result.ok) {
                errorMessage.value = result.message;

                return;
            }

            resetToIdle();
        } finally {
            isLoading.value = false;
        }
    }

    async function expireSession(): Promise<void> {
        if (isExpiring.value || isLoading.value) {
            return;
        }

        isExpiring.value = true;

        try {
            await apiRequest<KioskResetData>(resetRoute.post(), {
                suppressErrorToast: true,
            });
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

        if (step.value === 'verified') {
            // Reload/resume on the server verified stage: skip the removed
            // summary screen and reopen the transaction choice directly.
            isTransactionDialogOpen.value = true;

            if (customerData.value === null) {
                void loadCustomer();
            }
        }

        if (
            step.value === 'slip_form' &&
            entryMode.value === 'qr' &&
            customerData.value === null
        ) {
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

    return {
        step,
        entryTab,
        entryMode,
        isQrFlow,
        qrValue,
        accountNumber,
        isLoading,
        maskedName,
        accountCount,
        depositAccount,
        matchedAccountNumber,
        selectedAccountNumber,
        amountInput,
        phoneNumberInput,
        sourceOfFundsInput,
        remarksInput,
        slipReview,
        showDuplicateWarning,
        duplicateRiskAcknowledged,
        pinValue,
        pinStage,
        customerData,
        transactionType,
        isTransactionDialogOpen,
        errorMessage,
        qrFieldError,
        accountFieldError,
        pinFieldError,
        slipFieldErrors,
        noticeMessage,
        idleMinutes,
        pinTitle,
        pinHint,
        pinSubmitLabel,
        slipTitle,
        canPreview,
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
        openTransactionDialog,
        backFromSlipForm,
        addAmountToInput,
        normalizeAmountInput,
        submitSlipPreview,
        submitSlipPrint,
        backToSlipForm,
        finishCustomer,
    };
}
