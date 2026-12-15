<script setup lang="ts">
import AppLogo from '@/components/AppLogo.vue';
import { Toaster } from '@/components/ui/sonner';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="relative flex min-h-svh flex-col items-center justify-center overflow-hidden bg-background px-6 py-10"
    >
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-1.5 bg-brand-gradient"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full border-[24px] border-[rgba(230,184,0,0.1)]"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -bottom-24 -left-24 size-72 rounded-full border-[24px] border-[rgba(200,0,10,0.05)]"
            aria-hidden="true"
        />

        <div class="relative w-full max-w-sm">
            <div class="mb-8 flex justify-center">
                <AppLogo />
            </div>

            <div
                class="rounded-xl border border-border bg-card p-6 shadow-sm sm:p-8"
            >
                <div class="mb-6 space-y-2 text-center">
                    <h1
                        class="text-2xl font-bold tracking-tight text-foreground"
                    >
                        {{ title }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>

            <p class="mt-6 text-center text-xs text-muted-foreground">
                Layanan internal BPR Agra Dhana
            </p>
        </div>

        <Toaster />
    </div>
</template>
