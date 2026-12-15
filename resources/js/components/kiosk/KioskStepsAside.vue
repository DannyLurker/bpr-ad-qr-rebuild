<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue';

defineProps<{
    idleMinutes: number;
}>();

const steps = [
    'Pindai QR atau masukkan nomor rekening Anda.',
    'Jika memakai lembar QR, masukkan PIN enam digit.',
    'Pilih transaksi yang Anda perlukan.',
    'Lengkapi jumlah dan periksa slip Anda.',
] as const;
</script>

<template>
    <aside
        class="flex flex-col gap-5 rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
    >
        <div class="space-y-3">
            <div
                class="flex size-10 items-center justify-center rounded-xl border border-border bg-[rgba(249,250,251,0.5)] text-primary"
            >
                <ShieldCheck class="size-5" aria-hidden="true" />
            </div>
            <h2 class="text-lg font-bold text-foreground">
                Transaksi aman dan nyaman
            </h2>
        </div>

        <ol class="space-y-3 text-sm text-muted-foreground">
            <li
                v-for="(step, index) in steps"
                :key="step"
                class="flex items-start gap-3"
            >
                <span
                    class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-bold text-primary-foreground"
                >
                    {{ index + 1 }}
                </span>
                <span>{{ step }}</span>
            </li>
        </ol>

        <div
            class="rounded-xl border border-border bg-[rgba(249,250,251,0.4)] p-3.5 text-xs leading-relaxed text-muted-foreground"
        >
            Jangan tinggalkan layar sebelum menekan
            <strong class="font-semibold text-foreground">Selesai</strong>. Sesi
            berakhir otomatis setelah {{ idleMinutes }} menit tanpa aktivitas.
        </div>
    </aside>
</template>
