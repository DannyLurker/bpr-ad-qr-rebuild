<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import { formatLongDateId, formatRupiah } from '@/lib/formatters';
import type { KioskSlipReviewData } from '@/types/api';

const props = defineProps<{
    review: KioskSlipReviewData;
    isLoading: boolean;
}>();

const emit = defineEmits<{
    back: [];
    cancel: [];
    print: [];
}>();

const isDeposit = computed(() => props.review.transaction_type === 'deposit');

const slipTitle = computed(() =>
    props.review.transaction_type === 'withdrawal'
        ? 'SLIP PENARIKAN'
        : 'SLIP SETORAN',
);

const amountLabel = computed(() =>
    props.review.transaction_type === 'withdrawal'
        ? 'Jumlah Penarikan'
        : 'Jumlah Setoran',
);

const phoneLabel = computed(() =>
    props.review.transaction_type === 'withdrawal'
        ? 'Nomor Telepon'
        : 'Nomor Telepon Penyetor',
);

const signatories = computed(() =>
    props.review.transaction_type === 'withdrawal'
        ? ['Penarik', 'Teller', 'Supervisor']
        : ['Penyetor', 'Teller', 'Supervisor'],
);

const transactionDate = computed(() =>
    formatLongDateId(props.review.transaction_date),
);
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-3">
            <div
                class="flex size-11 items-center justify-center rounded-xl border-[rgba(22,163,74,0.3)] bg-[rgba(22,163,74,0.1)] text-success"
            >
                <Check class="size-5" aria-hidden="true" />
            </div>
            <div>
                <p class="text-xs font-semibold text-success">Pratinjau siap</p>
                <h2 class="text-xl font-bold text-foreground">Periksa slip</h2>
            </div>
        </div>

        <div
            class="border border-border bg-card p-5 shadow-sm sm:p-6"
            aria-label="Pratinjau slip"
        >
            <div class="flex flex-col items-center text-center">
                <img
                    src="/images/logo-ad-monochrome.png"
                    alt="BANK PEREKONOMIAN RAKYAT AGRA DHANA"
                    width="2000"
                    height="262"
                    class="h-auto w-72 max-w-full"
                />
                <p
                    class="mt-3 text-xl font-bold tracking-wide text-foreground sm:text-2xl"
                    :class="
                        isDeposit
                            ? 'border-b-2 border-foreground pb-0.5'
                            : undefined
                    "
                >
                    {{ slipTitle }}
                </p>
            </div>

            <dl
                class="mt-6 grid grid-cols-[9.5rem_0.75rem_minmax(0,1fr)] gap-x-1 gap-y-2.5 text-sm sm:grid-cols-[12rem_0.75rem_minmax(0,1fr)]"
            >
                <div class="contents">
                    <dt class="text-foreground">Tanggal</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium text-foreground">
                        {{ transactionDate }}
                    </dd>
                </div>
                <div class="contents">
                    <dt class="text-foreground">Nomor Rekening</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd
                        class="font-mono font-medium break-all text-foreground tabular-nums"
                    >
                        {{ review.account_number }}
                    </dd>
                </div>
                <div class="contents">
                    <dt class="text-foreground">Nama Pemilik Rekening</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium text-foreground uppercase">
                        {{ review.owner_name }}
                    </dd>
                </div>
                <div v-if="review.phone_number" class="contents">
                    <dt class="text-foreground">{{ phoneLabel }}</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium text-foreground tabular-nums">
                        {{ review.phone_number }}
                    </dd>
                </div>
                <div class="contents">
                    <dt class="text-foreground">Jenis Rekening</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium text-foreground">
                        {{ review.account_type }}
                    </dd>
                </div>
                <div v-if="review.source_of_funds" class="contents">
                    <dt class="text-foreground">Sumber Dana</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium text-foreground">
                        {{ review.source_of_funds }}
                    </dd>
                </div>
                <div class="contents">
                    <dt class="text-foreground">{{ amountLabel }}</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-bold text-foreground tabular-nums">
                        {{ formatRupiah(review.amount) }}
                    </dd>
                </div>
                <div class="contents">
                    <dt class="text-foreground">Terbilang</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd
                        class="font-medium text-foreground"
                        :class="{ italic: isDeposit }"
                    >
                        {{ review.terbilang }}
                    </dd>
                </div>
                <div v-if="review.remarks" class="contents">
                    <dt class="text-foreground">Keterangan</dt>
                    <span aria-hidden="true" class="text-foreground">:</span>
                    <dd class="font-medium whitespace-pre-line text-foreground">
                        {{ review.remarks }}
                    </dd>
                </div>
            </dl>

            <div
                class="mt-6 grid grid-cols-3 divide-x divide-[rgba(17,24,39,0.6)] border border-[rgba(17,24,39,0.6)]"
            >
                <div
                    v-for="label in signatories"
                    :key="label"
                    class="min-h-24 pt-2.5 text-center text-sm text-foreground"
                >
                    {{ label }}
                </div>
            </div>
        </div>

        <p
            class="rounded-xl bg-[rgba(249,250,251,0.6)] px-4 py-3 text-xs leading-relaxed text-muted-foreground"
        >
            Pastikan nama, rekening, dan jumlah sudah benar sebelum mengirim
            slip ke printer.
        </p>

        <div class="flex flex-col gap-3 sm:flex-row">
            <button
                type="button"
                class="min-h-14 flex-1 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('back')"
            >
                Ubah data
            </button>
            <button
                type="button"
                class="min-h-14 flex-1 rounded-xl border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('cancel')"
            >
                Batal
            </button>
            <button
                type="button"
                class="min-h-14 flex-1 rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="emit('print')"
            >
                {{ isLoading ? 'Mengirim slip...' : 'Cetak slip' }}
            </button>
        </div>
    </div>
</template>
