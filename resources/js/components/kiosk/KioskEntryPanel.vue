<script setup lang="ts">
import { Landmark, QrCode, ShieldCheck } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import KioskQrScanner from '@/components/kiosk/KioskQrScanner.vue';
import type { EntryTab } from '@/composables/useKioskReceiptGenerator';

defineProps<{
    entryTab: EntryTab;
    isLoading: boolean;
    qrError: string | null;
    accountError: string | null;
}>();

const emit = defineEmits<{
    selectTab: [tab: EntryTab];
    tabKeydown: [event: KeyboardEvent];
    scanned: [value: string];
    submitQr: [];
    submitAccount: [];
}>();

const qrValue = defineModel<string>('qrValue', { required: true });
const accountNumber = defineModel<string>('accountNumber', {
    required: true,
});
</script>

<template>
    <div class="flex flex-col gap-4">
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
                Pindai QR nasabah atau masukkan nomor rekening untuk memulai.
            </p>
        </div>

        <div
            role="tablist"
            aria-label="Cara masuk"
            class="flex gap-1 border-b border-border"
            @keydown="emit('tabKeydown', $event)"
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
                @click="emit('selectTab', 'qr')"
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
                @click="emit('selectTab', 'account_number')"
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
                    :active="entryTab === 'qr'"
                    @detected="emit('scanned', $event)"
                />

                <form class="space-y-3" @submit.prevent="emit('submitQr')">
                    <label
                        for="qr-value"
                        class="block text-sm font-semibold text-foreground"
                    >
                        Kode atau tautan QR
                    </label>
                    <div
                        class="flex min-h-14 items-center gap-3 rounded-xl border-2 border-input px-4 focus-within:border-primary focus-within:ring-2 focus-within:ring-[rgba(200,0,10,0.15)]"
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
                            :aria-invalid="qrError !== null"
                            :aria-describedby="
                                qrError !== null ? 'qr-value-error' : undefined
                            "
                        />
                    </div>
                    <InputError
                        id="qr-value-error"
                        :message="qrError ?? ''"
                        role="alert"
                    />
                    <p class="text-xs leading-relaxed text-muted-foreground">
                        Masukkan kode dari lembar QR Anda. Kode hanya diperiksa
                        oleh sistem bank.
                    </p>
                    <button
                        type="submit"
                        class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                        :disabled="isLoading || !qrValue.trim()"
                    >
                        {{ isLoading ? 'Memeriksa kode…' : 'Lanjutkan' }}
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
            <form class="space-y-3" @submit.prevent="emit('submitAccount')">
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
                        :aria-invalid="accountError !== null"
                        :aria-describedby="
                            accountError !== null
                                ? 'account-number-error'
                                : undefined
                        "
                    />
                </div>
                <InputError
                    id="account-number-error"
                    :message="accountError ?? ''"
                    role="alert"
                />
                <p
                    class="text-xs leading-relaxed text-muted-foreground sm:text-sm"
                >
                    Jalur nomor rekening hanya untuk setoran. Saldo tidak
                    ditampilkan.
                </p>
                <button
                    type="submit"
                    class="min-h-14 w-full rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="isLoading || !accountNumber.trim()"
                >
                    {{ isLoading ? 'Memeriksa rekening…' : 'Lanjutkan' }}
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
            Saldo hanya ditampilkan pada formulir slip setelah PIN
            terverifikasi.
        </p>
    </div>
</template>
