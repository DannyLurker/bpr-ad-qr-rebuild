<script setup lang="ts">
import { Check } from '@lucide/vue';

defineProps<{
    isLoading: boolean;
}>();

const emit = defineEmits<{
    finish: [];
}>();
</script>

<template>
    <div
        class="flex flex-col gap-5 py-4 text-center"
        role="status"
        aria-live="polite"
    >
        <div
            class="mx-auto flex size-14 items-center justify-center rounded-full bg-[rgba(21,128,61,0.1)] text-success"
        >
            <Check class="size-7" aria-hidden="true" />
        </div>
        <div class="space-y-2">
            <h2 class="text-xl font-bold text-foreground">
                Slip dikirim ke printer
            </h2>
            <p class="text-sm leading-relaxed text-muted-foreground">
                Pengiriman slip diterima printer. Ambil slip, lalu tekan Selesai
                untuk mengakhiri sesi nasabah.
            </p>
        </div>
        <button
            type="button"
            class="min-h-14 w-full rounded-xl bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="isLoading"
            @click="emit('finish')"
        >
            Selesai
        </button>
    </div>
</template>
