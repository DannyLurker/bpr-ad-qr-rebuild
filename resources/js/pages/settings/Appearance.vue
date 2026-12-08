<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Sun } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Tema Terang',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <div class="space-y-6">
        <Head title="Tema Terang" />

        <h1 class="sr-only">Tema Terang</h1>

        <Heading
            variant="small"
            title="Tema Terang"
            description="Aplikasi ini selalu menggunakan tema terang. Tidak ada pilihan tema gelap atau sistem."
        />

        <div
            class="overflow-hidden rounded-lg border border-border bg-card shadow-xs"
        >
            <div class="h-1 w-full bg-brand-gradient" aria-hidden="true" />
            <div class="flex items-start gap-3 p-4">
                <div
                    class="flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground"
                >
                    <Sun class="size-5" aria-hidden="true" />
                </div>
                <div class="space-y-1">
                    <p class="text-sm font-medium text-foreground">
                        Kebijakan Tema Terang Aktif
                    </p>
                    <p class="text-sm text-muted-foreground">
                        Aplikasi ini selalu menggunakan tema terang. Tidak ada
                        pilihan tema gelap atau sistem.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
