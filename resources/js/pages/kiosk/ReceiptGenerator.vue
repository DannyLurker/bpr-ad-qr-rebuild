<script setup lang="ts">
import {
    ArrowDownLeft,
    ArrowLeft,
    ArrowUpRight,
    Check,
    CircleAlert,
    Landmark,
    QrCode,
    ShieldCheck,
    UserRound,
} from '@lucide/vue';
import KioskQrScanner from '@/components/kiosk/KioskQrScanner.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useKioskReceiptGenerator } from '@/composables/useKioskReceiptGenerator';
import type { KioskReceiptGeneratorProps } from '@/composables/useKioskReceiptGenerator';
import { formatDateId, formatRupiah } from '@/lib/formatters';

const props = defineProps<KioskReceiptGeneratorProps>();

const {
    step,
    entryTab,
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
    normalizeAmountInput,
    submitSlipPreview,
    submitSlipPrint,
    backToSlipForm,
    finishCustomer,
} = useKioskReceiptGenerator(props);
</script>

<template>
    <div class="my-auto space-y-3">
        <h1 class="sr-only">Kios Layanan Slip Transaksi</h1>

        <div
            v-if="noticeMessage"
            class="rounded-xl border border-warning/30 bg-warning/10 px-3.5 py-2.5 text-sm font-medium text-foreground"
            role="status"
        >
            {{ noticeMessage }}
        </div>

        <div
            v-if="errorMessage"
            class="rounded-xl border border-destructive/30 bg-destructive/5 px-3.5 py-2.5 text-sm font-medium text-destructive"
            role="alert"
        >
            {{ errorMessage }}
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1.25fr_0.75fr]">
            <section
                aria-label="Layanan transaksi nasabah"
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            >
                <div v-if="step === 'idle'" class="flex flex-col gap-4">
                    <div class="space-y-1.5">
                        <p
                            class="font-label text-xs font-bold tracking-[0.15em] text-primary"
                        >
                            LAYANAN TRANSAKSI
                        </p>
                        <h2
                            class="text-2xl font-bold tracking-tight text-foreground sm:text-3xl"
                        >
                            Selamat datang
                        </h2>
                        <p
                            class="max-w-xl text-sm leading-relaxed text-muted-foreground sm:text-base"
                        >
                            Pindai QR nasabah atau masukkan nomor rekening untuk
                            memulai.
                        </p>
                    </div>

                    <div
                        role="tablist"
                        aria-label="Cara masuk"
                        class="flex gap-1 border-b border-border"
                        @keydown="handleTabKeydown"
                    >
                        <button
                            id="entry-tab-qr"
                            type="button"
                            role="tab"
                            :aria-selected="entryTab === 'qr'"
                            aria-controls="entry-panel-qr"
                            :tabindex="entryTab === 'qr' ? 0 : -1"
                            class="min-h-14 border-b-2 px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="
                                entryTab === 'qr'
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            "
                            @click="selectEntryTab('qr')"
                        >
                            Pindai QR
                        </button>
                        <button
                            id="entry-tab-account"
                            type="button"
                            role="tab"
                            :aria-selected="entryTab === 'account_number'"
                            aria-controls="entry-panel-account"
                            :tabindex="entryTab === 'account_number' ? 0 : -1"
                            class="min-h-14 border-b-2 px-4 text-sm font-semibold transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="
                                entryTab === 'account_number'
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            "
                            @click="selectEntryTab('account_number')"
                        >
                            Nomor rekening
                        </button>
                    </div>

                    <div
                        v-show="entryTab === 'qr'"
                        id="entry-panel-qr"
                        role="tabpanel"
                        aria-labelledby="entry-tab-qr"
                    >
                        <div class="flex flex-col gap-4">
                            <KioskQrScanner
                                :active="step === 'idle' && entryTab === 'qr'"
                                @detected="handleScannedQr"
                            />

                            <form
                                class="space-y-3"
                                @submit.prevent="submitQrEntry"
                            >
                                <label
                                    for="qr-value"
                                    class="block text-sm font-semibold text-foreground"
                                >
                                    Kode atau tautan QR
                                </label>
                                <div
                                    class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4 focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/15"
                                >
                                    <QrCode
                                        class="size-5 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <input
                                        id="qr-value"
                                        v-model="qrValue"
                                        autocomplete="off"
                                        inputmode="text"
                                        class="min-w-0 flex-1 border-0 bg-transparent text-base outline-none placeholder:text-muted-foreground focus:ring-0 focus:outline-none sm:text-lg"
                                        placeholder="Tempel atau pindai kode QR"
                                        data-focus-ring="none"
                                    />
                                </div>
                                <p
                                    class="text-xs leading-relaxed text-muted-foreground"
                                >
                                    Masukkan kode dari lembar QR Anda. Kode
                                    hanya diperiksa oleh sistem bank.
                                </p>
                                <button
                                    type="submit"
                                    class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                    :disabled="isLoading || !qrValue.trim()"
                                >
                                    {{
                                        isLoading
                                            ? 'Memeriksa kode…'
                                            : 'Lanjutkan'
                                    }}
                                </button>
                            </form>
                        </div>
                    </div>

                    <div
                        v-show="entryTab === 'account_number'"
                        id="entry-panel-account"
                        role="tabpanel"
                        aria-labelledby="entry-tab-account"
                    >
                        <form
                            class="space-y-3"
                            @submit.prevent="submitAccountEntry"
                        >
                            <label
                                for="account-number"
                                class="block text-sm font-semibold text-foreground"
                            >
                                Nomor rekening nasabah
                            </label>
                            <div
                                class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4"
                            >
                                <Landmark
                                    class="size-5 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <input
                                    id="account-number"
                                    v-model="accountNumber"
                                    autocomplete="off"
                                    inputmode="numeric"
                                    class="min-w-0 flex-1 border-0 bg-transparent font-mono text-base outline-none placeholder:text-muted-foreground sm:text-lg"
                                    data-focus-ring="none"
                                    placeholder="Masukkan nomor rekening"
                                />
                            </div>
                            <p
                                class="text-xs leading-relaxed text-muted-foreground sm:text-sm"
                            >
                                Jalur nomor rekening hanya untuk setoran. Saldo
                                tidak ditampilkan.
                            </p>
                            <button
                                type="submit"
                                class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="isLoading || !accountNumber.trim()"
                            >
                                {{
                                    isLoading
                                        ? 'Memeriksa rekening…'
                                        : 'Lanjutkan'
                                }}
                            </button>
                        </form>
                    </div>

                    <p
                        class="flex items-start gap-2 text-xs leading-relaxed text-muted-foreground sm:text-sm"
                    >
                        <ShieldCheck
                            class="mt-0.5 size-4 shrink-0 text-success"
                            aria-hidden="true"
                        />
                        Saldo hanya ditampilkan setelah PIN terverifikasi.
                    </p>
                </div>

                <div
                    v-else-if="step === 'pin' || step === 'pin_change'"
                    class="mx-auto flex w-full max-w-md flex-col gap-3"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <button
                            type="button"
                            class="flex min-h-14 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-muted-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :disabled="isLoading"
                            @click="finishCustomer"
                        >
                            <ArrowLeft class="size-4" aria-hidden="true" />
                            Batal
                        </button>

                        <div
                            class="inline-flex min-h-10 items-center gap-2 rounded-full border border-border bg-muted/50 px-3 text-xs font-semibold text-foreground"
                        >
                            <UserRound
                                class="size-4 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span class="truncate">{{ maskedName }}</span>
                            <span
                                v-if="step === 'pin'"
                                class="shrink-0 text-muted-foreground"
                            >
                                · {{ accountCount }} rekening
                            </span>
                        </div>
                    </div>

                    <div class="space-y-1 text-center">
                        <h2 class="text-2xl font-bold text-foreground">
                            {{ pinTitle }}
                        </h2>
                        <p
                            v-if="step === 'pin' || pinStage === 'confirm'"
                            class="text-sm text-muted-foreground"
                            aria-live="polite"
                        >
                            {{ pinHint }}
                        </p>
                    </div>

                    <ul
                        v-if="step === 'pin_change' && pinStage === 'new'"
                        class="space-y-0.5 rounded-xl bg-muted/60 px-3 py-2 text-left text-xs leading-relaxed text-muted-foreground"
                    >
                        <li>Gunakan enam angka.</li>
                        <li>
                            Jangan pakai angka sama berulang atau berurutan.
                        </li>
                        <li>Jangan pakai PIN sementara Anda.</li>
                    </ul>

                    <div class="flex justify-center gap-2" aria-hidden="true">
                        <span
                            v-for="index in 6"
                            :key="index"
                            class="size-4 rounded-full border-2 border-primary"
                            :class="
                                index <= pinValue.length
                                    ? 'bg-primary'
                                    : 'bg-card'
                            "
                        />
                    </div>

                    <p class="sr-only" aria-live="polite">
                        {{ pinValue.length }} dari 6 digit PIN dimasukkan.
                    </p>

                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="digit in [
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
                            ]"
                            :key="digit"
                            type="button"
                            class="min-h-14 rounded-xl border border-border bg-card text-lg font-semibold text-foreground shadow-xs hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="
                                digit === 'Hapus'
                                    ? removeDigit()
                                    : digit === 'Kosongkan'
                                      ? clearDigits()
                                      : appendDigit(digit)
                            "
                        >
                            {{ digit }}
                        </button>
                    </div>

                    <button
                        type="button"
                        class="min-h-14 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="pinValue.length !== 6 || isLoading"
                        @click="submitPin"
                    >
                        {{ pinSubmitLabel }}
                    </button>
                </div>

                <div
                    v-else-if="step === 'verified'"
                    class="flex flex-col gap-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-11 items-center justify-center rounded-xl bg-success/10 text-success"
                        >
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
                            <p
                                class="mt-0.5 font-mono text-xs text-muted-foreground"
                            >
                                CIF {{ customerData.cif }}
                            </p>
                        </div>

                        <div class="max-h-60 space-y-2.5 overflow-y-auto pr-1">
                            <article
                                v-for="account in customerData.accounts"
                                :key="account.norek"
                                class="rounded-xl border border-border p-3.5"
                            >
                                <div
                                    class="flex items-start justify-between gap-4"
                                >
                                    <div class="min-w-0">
                                        <p
                                            class="font-semibold text-foreground"
                                        >
                                            {{ account.produk_label }}
                                        </p>
                                        <p
                                            class="mt-0.5 font-mono text-sm break-all text-muted-foreground"
                                        >
                                            {{ account.norek }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            Saldo
                                        </p>
                                        <p
                                            class="font-bold text-foreground tabular-nums"
                                        >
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

                    <div
                        v-else
                        class="flex flex-col items-center justify-center gap-3 rounded-xl border border-warning/30 bg-warning/10 p-6 text-center"
                    >
                        <CircleAlert
                            class="size-7 text-warning"
                            aria-hidden="true"
                        />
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
                        <button
                            type="button"
                            class="min-h-14 rounded-xl border border-warning/40 bg-card px-5 font-semibold text-foreground hover:bg-warning/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="loadCustomer"
                        >
                            Coba lagi
                        </button>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button
                            type="button"
                            class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!customerData || isLoading"
                            @click="isTransactionDialogOpen = true"
                        >
                            Lanjutkan
                        </button>
                        <button
                            type="button"
                            class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="finishCustomer"
                        >
                            Selesai
                        </button>
                    </div>
                </div>

                <div
                    v-else-if="step === 'slip_form'"
                    class="flex flex-col gap-5"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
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
                            @click="finishCustomer"
                        >
                            <ArrowLeft class="size-4" aria-hidden="true" />
                            Batal
                        </button>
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
                                    <span
                                        class="block font-semibold text-foreground"
                                    >
                                        {{ account.produk_label }}
                                    </span>
                                    <span
                                        class="block font-mono text-sm break-all text-muted-foreground"
                                    >
                                        {{ account.norek }}
                                    </span>
                                </span>
                                <span class="shrink-0 text-right">
                                    <span
                                        class="block text-xs text-muted-foreground"
                                    >
                                        Saldo
                                    </span>
                                    <span
                                        class="block font-bold text-foreground tabular-nums"
                                    >
                                        {{
                                            formatRupiah(Number(account.saldo))
                                        }}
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
                                @click="loadCustomer"
                            >
                                Coba lagi
                            </button>
                        </div>
                    </fieldset>

                    <div
                        v-else
                        class="flex items-center gap-3 rounded-xl border border-primary/20 bg-accent px-4 py-3"
                    >
                        <Landmark
                            class="size-5 shrink-0 text-primary"
                            aria-hidden="true"
                        />
                        <div class="min-w-0">
                            <p class="text-xs text-muted-foreground">
                                Rekening tujuan setoran
                            </p>
                            <p
                                class="font-mono text-sm font-semibold break-all text-foreground"
                            >
                                {{
                                    matchedAccountNumber ||
                                    depositAccount?.matched_norek
                                }}
                            </p>
                        </div>
                    </div>

                    <form class="space-y-4" @submit.prevent="submitSlipPreview">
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
                                <span
                                    class="text-sm font-semibold text-muted-foreground"
                                >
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
                                    @input="normalizeAmountInput"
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
                            <div
                                v-if="transactionType === 'deposit'"
                                class="space-y-1.5"
                            >
                                <label
                                    for="slip-source"
                                    class="block text-sm font-semibold text-foreground"
                                >
                                    Sumber dana
                                    <span
                                        class="font-normal text-muted-foreground"
                                    >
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
                                    'sm:col-span-2':
                                        transactionType !== 'deposit',
                                }"
                            >
                                <label
                                    for="slip-phone"
                                    class="block text-sm font-semibold text-foreground"
                                >
                                    Nomor telepon
                                    <span
                                        class="font-normal text-muted-foreground"
                                    >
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
                            Pratinjau belum mencetak apa pun. Periksa kembali
                            data sebelum mencetak slip.
                        </p>

                        <div class="flex flex-col gap-3 sm:flex-row">
                            <button
                                type="submit"
                                class="min-h-14 flex-1 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!canPreview"
                            >
                                {{
                                    isLoading
                                        ? 'Menyiapkan pratinjau…'
                                        : 'Pratinjau slip'
                                }}
                            </button>
                            <button
                                type="button"
                                class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="isLoading"
                                @click="finishCustomer"
                            >
                                Batal
                            </button>
                        </div>
                    </form>
                </div>

                <div
                    v-else-if="step === 'slip_review' && slipReview"
                    class="flex flex-col gap-4"
                >
                    <div class="flex items-center gap-3">
                        <div
                            class="flex size-11 items-center justify-center rounded-xl bg-success/10 text-success"
                        >
                            <Check class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="text-xs font-semibold text-success">
                                Pratinjau siap
                            </p>
                            <h2 class="text-xl font-bold text-foreground">
                                Periksa slip
                            </h2>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border border-border bg-card p-5 text-sm"
                    >
                        <div class="text-center">
                            <p class="font-bold tracking-wide text-foreground">
                                BPR AGRA DHANA
                            </p>
                            <p
                                class="mt-0.5 font-label text-xs font-semibold tracking-[0.2em] text-muted-foreground"
                            >
                                {{
                                    slipReview.transaction_type === 'withdrawal'
                                        ? 'SLIP PENARIKAN'
                                        : 'SLIP SETORAN'
                                }}
                            </p>
                        </div>

                        <dl
                            class="mt-4 space-y-2 border-t border-dashed border-border pt-4"
                        >
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">Tanggal</dt>
                                <dd class="font-medium text-foreground">
                                    {{
                                        formatDateId(
                                            slipReview.transaction_date,
                                        )
                                    }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">Nama</dt>
                                <dd class="font-medium text-foreground">
                                    {{ slipReview.owner_name }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">
                                    No. Rekening
                                </dt>
                                <dd
                                    class="font-mono font-medium break-all text-foreground"
                                >
                                    {{ slipReview.account_number }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">
                                    Jenis Rekening
                                </dt>
                                <dd class="font-medium text-foreground">
                                    {{ slipReview.account_type }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">Transaksi</dt>
                                <dd class="font-medium text-foreground">
                                    {{
                                        slipReview.transaction_type ===
                                        'withdrawal'
                                            ? 'Penarikan'
                                            : 'Setoran'
                                    }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">Jumlah</dt>
                                <dd
                                    class="font-bold text-foreground tabular-nums"
                                >
                                    {{ formatRupiah(slipReview.amount) }}
                                </dd>
                            </div>
                            <div
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">Terbilang</dt>
                                <dd
                                    class="text-xs leading-relaxed text-foreground"
                                >
                                    {{ slipReview.terbilang }}
                                </dd>
                            </div>
                            <div
                                v-if="slipReview.phone_number"
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">
                                    No. Telepon
                                </dt>
                                <dd class="font-medium text-foreground">
                                    {{ slipReview.phone_number }}
                                </dd>
                            </div>
                            <div
                                v-if="slipReview.source_of_funds"
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">
                                    Sumber Dana
                                </dt>
                                <dd class="font-medium text-foreground">
                                    {{ slipReview.source_of_funds }}
                                </dd>
                            </div>
                            <div
                                v-if="slipReview.remarks"
                                class="grid grid-cols-[6.5rem_1fr] gap-2 sm:grid-cols-[8rem_1fr]"
                            >
                                <dt class="text-muted-foreground">
                                    Keterangan
                                </dt>
                                <dd
                                    class="font-medium whitespace-pre-line text-foreground"
                                >
                                    {{ slipReview.remarks }}
                                </dd>
                            </div>
                        </dl>

                        <div
                            class="mt-5 grid grid-cols-2 gap-6 border-t border-dashed border-border pt-4 text-center text-xs text-muted-foreground"
                        >
                            <div>
                                <p>Tanda tangan nasabah</p>
                                <div
                                    class="mt-10 border-t border-foreground/40"
                                    aria-hidden="true"
                                ></div>
                            </div>
                            <div>
                                <p>Tanda tangan petugas</p>
                                <div
                                    class="mt-10 border-t border-foreground/40"
                                    aria-hidden="true"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <p
                        class="rounded-xl bg-muted/60 px-4 py-3 text-xs leading-relaxed text-muted-foreground"
                    >
                        Pastikan nama, rekening, dan jumlah sudah benar sebelum
                        mengirim slip ke printer.
                    </p>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button
                            type="button"
                            class="min-h-14 flex-1 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="backToSlipForm"
                        >
                            Ubah data
                        </button>
                        <button
                            type="button"
                            class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="submitSlipPrint"
                        >
                            {{ isLoading ? 'Mengirim slip...' : 'Cetak slip' }}
                        </button>
                    </div>
                </div>

                <div
                    v-else-if="step === 'slip_printed'"
                    class="flex flex-col gap-5 py-4 text-center"
                    role="status"
                    aria-live="polite"
                >
                    <div
                        class="mx-auto flex size-14 items-center justify-center rounded-full bg-success/10 text-success"
                    >
                        <Check class="size-7" aria-hidden="true" />
                    </div>
                    <div class="space-y-2">
                        <h2 class="text-xl font-bold text-foreground">
                            Slip dikirim ke printer
                        </h2>
                        <p
                            class="text-sm leading-relaxed text-muted-foreground"
                        >
                            Pengiriman slip diterima printer. Ambil slip, lalu
                            tekan Selesai untuk mengakhiri sesi nasabah.
                        </p>
                    </div>
                    <button
                        type="button"
                        class="min-h-14 w-full rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading"
                        @click="finishCustomer"
                    >
                        Selesai
                    </button>
                </div>
            </section>

            <aside
                class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            >
                <div class="space-y-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-xl border border-border bg-muted/50 text-primary"
                    >
                        <ShieldCheck class="size-5" aria-hidden="true" />
                    </div>
                    <h2 class="text-lg font-bold text-foreground">
                        Transaksi aman dan nyaman
                    </h2>
                </div>

                <ol class="space-y-3 text-sm text-muted-foreground">
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >
                            1
                        </span>
                        <span>
                            Pindai QR atau masukkan nomor rekening Anda.
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >
                            2
                        </span>
                        <span>
                            Jika memakai lembar QR, masukkan PIN enam digit.
                        </span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >
                            3
                        </span>
                        <span>Pilih transaksi yang Anda perlukan.</span>
                    </li>
                    <li class="flex items-start gap-3">
                        <span
                            class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                        >
                            4
                        </span>
                        <span>Lengkapi jumlah dan periksa slip Anda.</span>
                    </li>
                </ol>

                <div
                    class="rounded-xl border border-border bg-muted/40 p-3.5 text-xs leading-relaxed text-muted-foreground"
                >
                    Jangan tinggalkan layar sebelum menekan
                    <strong class="font-semibold text-foreground"
                        >Selesai</strong
                    >. Sesi berakhir otomatis setelah {{ idleMinutes }} menit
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
                    <button
                        type="button"
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="isLoading"
                        @click="selectTransaction('deposit')"
                    >
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-success/10 text-success"
                        >
                            <ArrowDownLeft class="size-5" aria-hidden="true" />
                        </div>
                        <div>
                            <p class="font-bold text-foreground">Setor</p>
                            <p class="text-xs text-muted-foreground">
                                Buat slip setoran tunai ke rekening
                            </p>
                        </div>
                    </button>

                    <button
                        type="button"
                        class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-muted/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="isLoading"
                        @click="selectTransaction('withdrawal')"
                    >
                        <div
                            class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent text-primary"
                        >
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
