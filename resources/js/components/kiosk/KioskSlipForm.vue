<script setup lang="ts">
import { CircleAlert, Landmark, X } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import type {
    DepositAccount,
    KioskCustomerProjection,
    KioskSlipFieldErrors,
    TransactionChoice,
} from '@/composables/useKioskReceiptGenerator';
import { formatRupiah } from '@/lib/formatters';
import { terbilangRupiah } from '@/lib/terbilang';

const props = defineProps<{
    isQrFlow: boolean;
    transactionType: TransactionChoice | null;
    slipTitle: string;
    maskedName: string;
    customerData: KioskCustomerProjection | null;
    matchedAccountNumber: string;
    depositAccount: DepositAccount | null;
    isLoading: boolean;
    canPreview: boolean;
    showDuplicateWarning: boolean;
    fieldErrors: KioskSlipFieldErrors;
}>();

const emit = defineEmits<{
    submit: [];
    cancel: [];
    retry: [];
    switchTransaction: [choice: TransactionChoice];
    addAmount: [amount: number];
    normalizeAmount: [];
}>();

const selectedAccountNumber = defineModel<string>('selectedAccountNumber', {
    required: true,
});
const amountInput = defineModel<string>('amountInput', { required: true });
const phoneNumberInput = defineModel<string>('phoneNumberInput', {
    required: true,
});
const sourceOfFundsInput = defineModel<string>('sourceOfFundsInput', {
    required: true,
});
const remarksInput = defineModel<string>('remarksInput', { required: true });
const duplicateRiskAcknowledged = defineModel<boolean>(
    'duplicateRiskAcknowledged',
    { required: true },
);

const isWithdrawal = computed(() => props.transactionType === 'withdrawal');

const customerStripName = computed(() => {
    if (props.isQrFlow) {
        return props.customerData?.nama_cif || props.maskedName || 'Nasabah';
    }

    return props.depositAccount?.owner_name || props.maskedName || 'Nasabah';
});

const customerCif = computed(() =>
    props.isQrFlow ? (props.customerData?.cif ?? '') : '',
);

const stripAccountNumber = computed(() =>
    props.isQrFlow
        ? selectedAccountNumber.value
        : props.matchedAccountNumber ||
          props.depositAccount?.matched_norek ||
          '',
);

const selectedAccount = computed(
    () =>
        props.customerData?.accounts.find(
            (account) => account.norek === selectedAccountNumber.value,
        ) ?? null,
);

const selectedSaldo = computed<number | null>(() => {
    const saldo = selectedAccount.value
        ? Number(selectedAccount.value.saldo)
        : Number.NaN;

    return Number.isFinite(saldo) ? saldo : null;
});

const amountNumber = computed(() => Number(amountInput.value));

const validAmount = computed(
    () => Number.isInteger(amountNumber.value) && amountNumber.value >= 1,
);

const showAmountError = computed(() => !validAmount.value);

const amountErrorMessage = computed(
    () =>
        props.fieldErrors.amount ??
        (showAmountError.value ? 'Masukkan nominal transaksi.' : null),
);

const terbilangText = computed(() => {
    if (!validAmount.value) {
        return '—';
    }

    const words = terbilangRupiah(amountNumber.value);

    return words.charAt(0).toUpperCase() + words.slice(1);
});

const formattedAmountInput = computed(() => {
    const digits = amountInput.value.replace(/\D/g, '');

    if (!digits) {
        return '';
    }

    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
});

function onAmountInput(event: Event): void {
    const target = event.target as HTMLInputElement;
    const rawDigits = target.value.replace(/\D/g, '').slice(0, 15);

    amountInput.value = rawDigits;
    target.value = formattedAmountInput.value;
    emit('normalizeAmount');
}

const quickAddAmounts = [500_000, 1_000_000, 5_000_000, 10_000_000];

const sourceOfFundsOptions = [
    { value: 'Tunai', label: 'Tunai' },
    { value: 'Non Tunai', label: 'Non Tunai' },
] as const;
</script>

<template>
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <p
                    class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                >
                    Validasi Transaksi
                </p>
                <h2 class="text-2xl font-bold text-foreground">
                    {{ slipTitle }}
                </h2>
            </div>
            <div class="flex items-center gap-2">
                <div
                    v-if="isQrFlow"
                    role="group"
                    aria-label="Jenis transaksi"
                    class="flex rounded-lg border border-border bg-muted p-1"
                >
                    <button
                        type="button"
                        class="min-h-11 rounded-md px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :class="
                            transactionType === 'deposit'
                                ? 'bg-brand-gradient text-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :disabled="isLoading || transactionType === 'deposit'"
                        :aria-pressed="transactionType === 'deposit'"
                        @click="emit('switchTransaction', 'deposit')"
                    >
                        Setor
                    </button>
                    <button
                        type="button"
                        class="min-h-11 rounded-md px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :class="
                            transactionType === 'withdrawal'
                                ? 'bg-primary text-primary-foreground'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :disabled="
                            isLoading || transactionType === 'withdrawal'
                        "
                        :aria-pressed="transactionType === 'withdrawal'"
                        @click="emit('switchTransaction', 'withdrawal')"
                    >
                        Tarik
                    </button>
                </div>
                <button
                    type="button"
                    aria-label="Tutup dan selesaikan sesi"
                    class="flex min-h-14 min-w-14 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground transition hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="isLoading"
                    @click="emit('cancel')"
                >
                    <X class="size-5" aria-hidden="true" />
                </button>
            </div>
        </div>

        <div
            class="flex flex-wrap gap-x-8 gap-y-3 rounded-lg border px-4 py-3"
            :class="
                isWithdrawal
                    ? 'border-[rgba(220,38,38,0.22)] bg-[rgba(220,38,38,0.04)]'
                    : 'border-[rgba(234,88,12,0.3)] bg-[rgba(234,88,12,0.04)]'
            "
        >
            <div class="min-w-0">
                <p
                    class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                >
                    Nasabah
                </p>
                <p
                    class="truncate text-sm font-semibold text-foreground uppercase"
                >
                    {{ customerStripName }}
                </p>
            </div>
            <div v-if="customerCif" class="min-w-0">
                <p
                    class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                >
                    Nomor CIF
                </p>
                <p class="text-sm font-semibold text-foreground tabular-nums">
                    {{ customerCif }}
                </p>
            </div>
            <div class="min-w-0">
                <p
                    class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                >
                    Nomor Rekening
                </p>
                <p
                    class="text-sm font-semibold break-all text-foreground tabular-nums"
                >
                    {{ stripAccountNumber || '—' }}
                </p>
            </div>
        </div>

        <div
            v-if="showDuplicateWarning"
            class="space-y-3 rounded-lg border border-[rgba(217,119,6,0.4)] bg-[rgba(217,119,6,0.1)] px-4 py-3"
            role="alert"
        >
            <div class="flex items-start gap-2">
                <CircleAlert
                    class="mt-0.5 size-5 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <div class="space-y-1">
                    <p class="text-sm font-bold text-foreground">
                        Periksa printer terlebih dahulu
                    </p>
                    <p class="text-sm leading-relaxed text-foreground">
                        Slip sebelumnya mungkin sudah tercetak. Periksa hasil
                        cetak pada printer. Mencetak slip baru dapat
                        menghasilkan cetakan ganda.
                    </p>
                </div>
            </div>
            <label
                class="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg px-1 text-sm font-medium text-foreground"
            >
                <input
                    v-model="duplicateRiskAcknowledged"
                    type="checkbox"
                    class="size-5 shrink-0 accent-primary"
                />
                Saya sudah memeriksa printer dan memahami slip baru dapat
                tercetak ganda.
            </label>
        </div>

        <form class="gap-5" @submit.prevent="emit('submit')">
            <div class="space-y-4">
                <div v-if="isQrFlow" class="space-y-1.5">
                    <div class="flex items-baseline justify-between gap-3">
                        <label
                            for="slip-account"
                            class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                        >
                            Pilih Rekening
                        </label>
                    </div>
                    <template v-if="customerData?.accounts.length">
                        <select
                            id="slip-account"
                            v-model="selectedAccountNumber"
                            class="min-h-14 w-full rounded-lg border border-input bg-card px-4 text-base font-medium text-foreground tabular-nums transition focus:border-primary focus:ring-2 focus:ring-[rgba(220,38,38,0.15)] focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            :aria-invalid="fieldErrors.account_number !== null"
                            :aria-describedby="
                                fieldErrors.account_number !== null
                                    ? 'slip-account-error'
                                    : undefined
                            "
                        >
                            <option value="" disabled>Pilih rekening</option>
                            <option
                                v-for="account in customerData.accounts"
                                :key="account.norek"
                                :value="account.norek"
                            >
                                {{ account.produk_label }} ·
                                {{ account.norek }}
                            </option>
                        </select>
                        <InputError
                            id="slip-account-error"
                            :message="fieldErrors.account_number ?? ''"
                            role="alert"
                        />
                        <p
                            v-if="selectedSaldo !== null && selectedAccount"
                            class="text-xs text-muted-foreground"
                        >
                            Saldo rekening terpilih ({{
                                selectedAccount.produk_label
                            }}):
                            <strong class="text-foreground tabular-nums">
                                {{ formatRupiah(selectedSaldo) }}
                            </strong>
                        </p>
                    </template>
                    <div
                        v-else
                        class="flex flex-col items-center gap-3 rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.1)] p-5 text-center"
                    >
                        <p class="text-sm font-semibold text-foreground">
                            {{
                                isLoading
                                    ? 'Memuat data rekening…'
                                    : 'Data rekening belum dapat dimuat.'
                            }}
                        </p>
                        <button
                            v-if="!isLoading"
                            type="button"
                            class="min-h-12 rounded-lg border border-[rgba(217,119,6,0.4)] bg-card px-5 font-semibold text-foreground hover:bg-[rgba(217,119,6,0.1)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            @click="emit('retry')"
                        >
                            Coba lagi
                        </button>
                    </div>
                </div>

                <div
                    v-else
                    class="flex items-center gap-3 rounded-lg border border-[rgba(220,38,38,0.22)] bg-accent px-4 py-3"
                >
                    <Landmark
                        class="size-5 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <p
                            class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                        >
                            Rekening tujuan setoran
                        </p>
                        <p
                            class="text-sm font-semibold break-all text-foreground tabular-nums"
                        >
                            {{
                                matchedAccountNumber ||
                                depositAccount?.matched_norek
                            }}
                        </p>
                    </div>
                </div>
                <InputError
                    v-if="!isQrFlow"
                    id="slip-account-error"
                    :message="fieldErrors.account_number ?? ''"
                    role="alert"
                />

                <div class="space-y-1.5">
                    <div class="flex items-baseline justify-between gap-3">
                        <label
                            for="slip-amount"
                            class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                        >
                            Nominal (Rupiah)
                        </label>
                        <span class="text-xs text-muted-foreground">
                            Hanya angka bulat
                        </span>
                    </div>
                    <div
                        class="flex min-h-14 items-center gap-2 rounded-lg border border-input px-4 transition focus-within:border-primary focus-within:ring-2 focus-within:ring-[rgba(220,38,38,0.15)]"
                    >
                        <span
                            class="text-sm font-semibold text-muted-foreground"
                        >
                            Rp
                        </span>
                        <input
                            id="slip-amount"
                            :value="formattedAmountInput"
                            inputmode="numeric"
                            autocomplete="off"
                            maxlength="19"
                            class="min-w-0 flex-1 border-0 bg-transparent text-lg text-foreground tabular-nums outline-none placeholder:text-muted-foreground focus:ring-0 focus:outline-none"
                            placeholder="0"
                            data-focus-ring="none"
                            :aria-invalid="amountErrorMessage !== null"
                            :aria-describedby="
                                amountErrorMessage !== null
                                    ? 'slip-amount-error'
                                    : undefined
                            "
                            @input="onAmountInput"
                        />
                    </div>
                    <InputError
                        id="slip-amount-error"
                        :message="amountErrorMessage ?? ''"
                        role="alert"
                    />
                    <div class="mt-4 flex flex-wrap gap-2 pt-1">
                        <button
                            v-for="amount in quickAddAmounts"
                            :key="amount"
                            type="button"
                            class="min-h-11 rounded-lg border border-border bg-card px-3.5 text-sm font-medium text-foreground tabular-nums transition hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="emit('addAmount', amount)"
                        >
                            + {{ formatRupiah(amount) }}
                        </button>
                    </div>
                    <div
                        class="mt-4 rounded-lg bg-muted px-4 py-3"
                        aria-live="polite"
                    >
                        <p
                            class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                        >
                            Terbilang
                        </p>
                        <p class="mt-0.5 text-sm text-foreground italic">
                            {{ terbilangText }}
                        </p>
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label
                        for="slip-phone"
                        class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                    >
                        Nomor Telepon Inisiator
                    </label>
                    <input
                        id="slip-phone"
                        v-model="phoneNumberInput"
                        required
                        inputmode="tel"
                        autocomplete="off"
                        maxlength="50"
                        class="min-h-14 w-full rounded-lg border border-input bg-card px-4 text-base text-foreground tabular-nums transition outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-[rgba(220,38,38,0.15)]"
                        placeholder="Contoh: 081234567890"
                        :aria-invalid="
                            fieldErrors.initiator_phone_number !== null
                        "
                        :aria-describedby="
                            fieldErrors.initiator_phone_number !== null
                                ? 'slip-phone-error'
                                : undefined
                        "
                    />
                    <InputError
                        id="slip-phone-error"
                        :message="fieldErrors.initiator_phone_number ?? ''"
                        role="alert"
                    />
                </div>

                <div
                    v-if="transactionType === 'deposit'"
                    class="space-y-1.5"
                    role="group"
                    aria-labelledby="slip-source-label"
                >
                    <p
                        id="slip-source-label"
                        class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                    >
                        Sumber Dana
                    </p>
                    <div class="space-y-2">
                        <label
                            v-for="option in sourceOfFundsOptions"
                            :key="option.value"
                            class="flex min-h-14 cursor-pointer items-center gap-3 rounded-lg border px-4 text-base font-medium text-foreground transition focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring"
                            :class="
                                sourceOfFundsInput === option.value
                                    ? 'border-brand-orange bg-accent'
                                    : 'border-border bg-card hover:bg-[rgba(249,250,251,0.5)]'
                            "
                        >
                            <input
                                v-model="sourceOfFundsInput"
                                type="radio"
                                name="slip-source-funds"
                                :value="option.value"
                                class="size-4 shrink-0 accent-primary"
                            />
                            {{ option.label }}
                        </label>
                    </div>
                    <InputError
                        id="slip-source-error"
                        :message="fieldErrors.source_of_funds ?? ''"
                        role="alert"
                    />
                </div>

                <div class="space-y-1.5">
                    <label
                        for="slip-remarks"
                        class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                    >
                        Keterangan (Opsional)
                    </label>
                    <textarea
                        id="slip-remarks"
                        v-model="remarksInput"
                        rows="2"
                        maxlength="500"
                        class="w-full rounded-lg border border-input bg-card px-4 py-3 text-base text-foreground transition outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-[rgba(220,38,38,0.15)]"
                        placeholder="Contoh: Setoran modal usaha"
                        :aria-invalid="fieldErrors.remarks !== null"
                        :aria-describedby="
                            fieldErrors.remarks !== null
                                ? 'slip-remarks-error'
                                : undefined
                        "
                    ></textarea>
                    <InputError
                        id="slip-remarks-error"
                        :message="fieldErrors.remarks ?? ''"
                        role="alert"
                    />
                </div>

                <p class="text-xs leading-relaxed text-muted-foreground">
                    Pratinjau belum mencetak apa pun. Periksa kembali data
                    sebelum mencetak slip.
                </p>

                <p
                    v-if="showDuplicateWarning && !duplicateRiskAcknowledged"
                    id="slip-duplicate-hint"
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    Centang konfirmasi di atas setelah memeriksa printer untuk
                    membuat pratinjau baru.
                </p>
            </div>

            <div
                class="mt-4 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between xl:col-span-2"
            >
                <button
                    type="submit"
                    class="min-h-14 rounded-lg px-6 text-base font-bold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        isWithdrawal
                            ? 'bg-primary text-primary-foreground hover:bg-brand-red-dark'
                            : 'bg-brand-gradient text-foreground hover:opacity-90'
                    "
                    :disabled="!canPreview"
                    :aria-describedby="
                        showDuplicateWarning && !duplicateRiskAcknowledged
                            ? 'slip-duplicate-hint'
                            : undefined
                    "
                >
                    {{
                        isLoading
                            ? 'Menyiapkan pratinjau…'
                            : isWithdrawal
                              ? 'Validasi Penarikan'
                              : 'Validasi Setoran'
                    }}
                </button>
            </div>
        </form>
    </div>
</template>
