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
import { formatRupiah } from '@/lib/formatters';

const props = defineProps<KioskReceiptGeneratorProps>();

const {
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
                    v-else-if="step === 'transaction_form'"
                    class="flex flex-col items-center justify-center gap-4 py-4 text-center"
                >
                    <div
                        class="flex size-14 items-center justify-center rounded-2xl bg-accent text-primary"
                    >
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
                    <button
                        type="button"
                        class="min-h-14 rounded-xl border border-border px-6 font-semibold hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading"
                        @click="finishCustomer"
                    >
                        Selesai
                    </button>
                </div>

                <div
                    v-else-if="step === 'deposit_only'"
                    class="flex flex-col gap-4"
                >
                    <div class="space-y-1.5">
                        <p
                            class="font-label text-xs font-bold tracking-[0.15em] text-primary"
                        >
                            SETORAN TUNAI
                        </p>
                        <h2 class="text-2xl font-bold text-foreground">
                            Setoran ke rekening
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            {{ maskedName }}
                        </p>
                    </div>

                    <div
                        v-if="depositAccount"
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
                                {{ depositAccount.matched_norek }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ depositAccount.produk_label }}
                            </p>
                        </div>
                    </div>

                    <p
                        class="rounded-xl bg-muted/60 px-4 py-3 text-sm leading-relaxed text-muted-foreground"
                    >
                        Untuk penarikan tunai, silakan gunakan lembar QR atau
                        hubungi petugas.
                    </p>

                    <div
                        class="rounded-xl border border-dashed border-border px-4 py-6 text-center"
                    >
                        <p class="text-sm text-muted-foreground">
                            Formulir Setor akan tersedia pada tahap berikutnya.
                        </p>
                    </div>

                    <button
                        type="button"
                        class="min-h-14 rounded-xl bg-primary px-6 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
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
