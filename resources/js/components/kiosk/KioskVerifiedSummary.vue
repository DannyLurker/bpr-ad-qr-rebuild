<script setup lang="ts">
import { Check, CircleAlert } from '@lucide/vue';
import type { KioskCustomerProjection } from '@/composables/useKioskReceiptGenerator';
import { formatRupiah } from '@/lib/formatters';

defineProps<{
    customer: KioskCustomerProjection | null;
    isLoading: boolean;
}>();

const emit = defineEmits<{
    retry: [];
    finish: [];
    chooseTransaction: [];
}>();
</script>

<template>
    <div class="flex flex-col gap-4">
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

        <div v-if="customer" class="space-y-4">
            <div class="rounded-xl bg-muted p-4">
                <p class="text-xs text-muted-foreground">Nama nasabah</p>
                <p class="text-lg font-bold text-foreground">
                    {{ customer.nama_cif }}
                </p>
                <p class="mt-0.5 font-mono text-xs text-muted-foreground">
                    CIF {{ customer.cif }}
                </p>
            </div>

            <div class="max-h-60 space-y-2.5 overflow-y-auto pr-1">
                <article
                    v-for="account in customer.accounts"
                    :key="account.norek"
                    class="rounded-xl border border-border p-3.5"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <p class="font-semibold text-foreground">
                                {{ account.produk_label }}
                            </p>
                            <p
                                class="mt-0.5 font-mono text-sm break-all text-muted-foreground"
                            >
                                {{ account.norek }}
                            </p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-xs text-muted-foreground">Saldo</p>
                            <p class="font-bold text-foreground tabular-nums">
                                {{ formatRupiah(Number(account.saldo)) }}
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
            <button
                type="button"
                class="min-h-14 rounded-xl border border-warning/40 bg-card px-5 font-semibold text-foreground hover:bg-warning/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('retry')"
            >
                Coba lagi
            </button>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row">
            <button
                type="button"
                class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="!customer || isLoading"
                @click="emit('chooseTransaction')"
            >
                Lanjutkan
            </button>
            <button
                type="button"
                class="min-h-14 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('finish')"
            >
                Selesai
            </button>
        </div>
    </div>
</template>
