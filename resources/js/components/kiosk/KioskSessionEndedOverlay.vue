<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue';
import { LogIn, MonitorCheck } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';

const overlay = useTemplateRef<HTMLElement>('overlay');

onMounted(() => {
    overlay.value?.querySelector('a')?.focus();
});
</script>

<template>
    <section
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="kiosk-session-ended-title"
        aria-describedby="kiosk-session-ended-description"
        ref="overlay"
        class="fixed inset-0 z-30 flex items-center justify-center overflow-y-auto bg-background px-6 py-10"
    >
        <div
            class="pointer-events-none absolute inset-x-0 top-0 h-1.5 bg-brand-gradient"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -right-28 -bottom-36 size-80 rounded-full border-[24px] border-[rgba(200,0,10,0.05)]"
            aria-hidden="true"
        />

        <div
            class="relative w-full max-w-2xl space-y-8 rounded-xl border border-border bg-card p-8 text-center shadow-lg sm:p-12"
        >
            <div class="flex justify-center">
                <AppLogo />
            </div>

            <div
                class="mx-auto flex size-20 items-center justify-center rounded-full border border-[rgba(220,38,38,0.22)] bg-[rgba(220,38,38,0.04)] text-destructive"
            >
                <MonitorCheck class="size-10" aria-hidden="true" />
            </div>

            <div class="mx-auto max-w-xl space-y-3">
                <p
                    class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
                >
                    Sesi Perangkat
                </p>
                <h1
                    id="kiosk-session-ended-title"
                    class="font-display text-2xl text-foreground sm:text-3xl"
                >
                    Sesi Kios Berakhir
                </h1>
                <p
                    id="kiosk-session-ended-description"
                    class="text-base leading-relaxed text-muted-foreground"
                >
                    Sesi terminal ini telah berakhir. Silakan masuk kembali
                    sebelum melanjutkan layanan.
                </p>
            </div>

            <Button as-child class="min-h-14 min-w-14 gap-2 px-8 text-base">
                <Link :href="login()">
                    <LogIn class="size-5" aria-hidden="true" />
                    Masuk Kembali
                </Link>
            </Button>
        </div>
    </section>
</template>
