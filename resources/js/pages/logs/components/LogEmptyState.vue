<script setup lang="ts">
import { ScrollText } from '@lucide/vue';
</script>

<template>
    <div
        class="flex flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
    >
        <ScrollText class="size-10 text-muted-foreground" aria-hidden="true" />
        <p class="max-w-xs text-sm text-muted-foreground">
            Tidak ada data untuk filter ini. Coba longgarkan filter periode atau
            kata kunci yang Anda pakai.
        </p>
    </div>
</template>
