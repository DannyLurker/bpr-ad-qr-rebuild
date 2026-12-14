<script setup lang="ts">
import { ArrowLeft, CircleAlert, Landmark } from '@lucide/vue';
import type {
    DepositAccount,
    KioskCustomerProjection,
    TransactionChoice,
} from '@/composables/useKioskReceiptGenerator';
import { formatRupiah } from '@/lib/formatters';

defineProps<{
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
}>();

const emit = defineEmits<{
    submit: [];
    cancel: [];
    retry: [];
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
</script>

<template>
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1">
                <p
                    class="font-label text-xs font-bold tracking-[0.15em] text-primary"
                >
                    SLIP TRANSAKSI
                </p>
                <h2 class="text-2xl font-bold text-foreground">
                    {{ slipTitle }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ maskedName || 'Nasabah' }}
                </p>
            </div>
            <button
                type="button"
                class="flex min-h-14 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-muted-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('cancel')"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                Batal
            </button>
        </div>

        <div
            v-if="showDuplicateWarning"
            class="space-y-3 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3"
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

        <fieldset v-if="isQrFlow" class="space-y-2">
            <legend class="text-sm font-semibold text-foreground">
                {{
                    transactionType === 'withdrawal'
                        ? 'Rekening sumber penarikan'
                        : 'Rekening tujuan setoran'
                }}
            </legend>

            <div v-if="customerData" class="space-y-2">
                <label
                    v-for="account in customerData.accounts"
                    :key="account.norek"
                    class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-ring"
                    :class="
                        selectedAccountNumber === account.norek
                            ? 'border-primary bg-accent'
                            : 'border-border hover:bg-muted/50'
                    "
                >
                    <input
                        v-model="selectedAccountNumber"
                        type="radio"
                        name="slip-account"
                        :value="account.norek"
                        class="mt-1 size-4 shrink-0 accent-primary"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-foreground">
                            {{ account.produk_label }}
                        </span>
                        <span
                            class="block font-mono text-sm break-all text-muted-foreground"
                        >
                            {{ account.norek }}
                        </span>
                    </span>
                    <span class="shrink-0 text-right">
                        <span class="block text-xs text-muted-foreground">
                            Saldo
                        </span>
                        <span
                            class="block font-bold text-foreground tabular-nums"
                        >
                            {{ formatRupiah(Number(account.saldo)) }}
                        </span>
                    </span>
                </label>
            </div>

            <div
                v-else
                class="flex flex-col items-center gap-3 rounded-xl border border-warning/30 bg-warning/10 p-5 text-center"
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
                    class="min-h-12 rounded-xl border border-warning/40 bg-card px-5 font-semibold text-foreground hover:bg-warning/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    @click="emit('retry')"
                >
                    Coba lagi
                </button>
            </div>
        </fieldset>

        <div
            v-else
            class="flex items-center gap-3 rounded-xl border border-primary/20 bg-accent px-4 py-3"
        >
            <Landmark class="size-5 shrink-0 text-primary" aria-hidden="true" />
            <div class="min-w-0">
                <p class="text-xs text-muted-foreground">
                    Rekening tujuan setoran
                </p>
                <p
                    class="font-mono text-sm font-semibold break-all text-foreground"
                >
                    {{ matchedAccountNumber || depositAccount?.matched_norek }}
                </p>
            </div>
        </div>

        <form class="space-y-4" @submit.prevent="emit('submit')">
            <div class="space-y-1.5">
                <label
                    for="slip-amount"
                    class="block text-sm font-semibold text-foreground"
                >
                    Jumlah
                </label>
                <div
                    class="flex min-h-14 items-center gap-2 rounded-xl border-2 border-input px-4 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/15"
                >
                    <span class="text-sm font-semibold text-muted-foreground">
                        Rp
                    </span>
                    <input
                        id="slip-amount"
                        v-model="amountInput"
                        inputmode="numeric"
                        autocomplete="off"
                        maxlength="15"
                        class="min-w-0 flex-1 border-0 bg-transparent font-mono text-lg text-foreground outline-none placeholder:text-muted-foreground focus:ring-0 focus:outline-none"
                        placeholder="0"
                        data-focus-ring="none"
                        @input="emit('normalizeAmount')"
                    />
                </div>
                <p class="text-xs text-muted-foreground">
                    {{
                        amountInput
                            ? formatRupiah(Number(amountInput))
                            : 'Masukkan jumlah dalam rupiah tanpa titik atau koma.'
                    }}
                </p>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div v-if="transactionType === 'deposit'" class="space-y-1.5">
                    <label
                        for="slip-source"
                        class="block text-sm font-semibold text-foreground"
                    >
                        Sumber dana
                        <span class="font-normal text-muted-foreground">
                            (opsional)
                        </span>
                    </label>
                    <input
                        id="slip-source"
                        v-model="sourceOfFundsInput"
                        autocomplete="off"
                        maxlength="150"
                        class="min-h-14 w-full rounded-xl border-2 border-input bg-card px-4 text-base text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/15"
                        placeholder="Contoh: Gaji"
                    />
                </div>

                <div
                    class="space-y-1.5"
                    :class="{
                        'sm:col-span-2': transactionType !== 'deposit',
                    }"
                >
                    <label
                        for="slip-phone"
                        class="block text-sm font-semibold text-foreground"
                    >
                        Nomor telepon
                        <span class="font-normal text-muted-foreground">
                            (opsional)
                        </span>
                    </label>
                    <input
                        id="slip-phone"
                        v-model="phoneNumberInput"
                        inputmode="tel"
                        autocomplete="off"
                        maxlength="50"
                        class="min-h-14 w-full rounded-xl border-2 border-input bg-card px-4 text-base text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/15"
                        placeholder="08xxxxxxxxxx"
                    />
                </div>
            </div>

            <div class="space-y-1.5">
                <label
                    for="slip-remarks"
                    class="block text-sm font-semibold text-foreground"
                >
                    Keterangan
                    <span class="font-normal text-muted-foreground">
                        (opsional)
                    </span>
                </label>
                <textarea
                    id="slip-remarks"
                    v-model="remarksInput"
                    rows="2"
                    maxlength="500"
                    class="w-full rounded-xl border-2 border-input bg-card px-4 py-3 text-base text-foreground outline-none placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/15"
                    placeholder="Catatan tambahan untuk slip"
                ></textarea>
            </div>

            <p
                class="rounded-xl bg-muted/60 px-4 py-3 text-sm leading-relaxed text-muted-foreground"
            >
                Pratinjau belum mencetak apa pun. Periksa kembali data sebelum
                mencetak slip.
            </p>

            <p
                v-if="showDuplicateWarning && !duplicateRiskAcknowledged"
                id="slip-duplicate-hint"
                class="text-sm leading-relaxed text-muted-foreground"
            >
                Centang konfirmasi di atas setelah memeriksa printer untuk
                membuat pratinjau baru.
            </p>

            <div class="flex flex-col gap-3 sm:flex-row">
                <button
                    type="submit"
                    class="min-h-14 flex-1 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="!canPreview"
                    :aria-describedby="
                        showDuplicateWarning && !duplicateRiskAcknowledged
                            ? 'slip-duplicate-hint'
                            : undefined
                    "
                >
                    {{ isLoading ? 'Menyiapkan pratinjau…' : 'Pratinjau slip' }}
                </button>
                <button
                    type="button"
                    class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="isLoading"
                    @click="emit('cancel')"
                >
                    Batal
                </button>
            </div>
        </form>
    </div>
</template>
