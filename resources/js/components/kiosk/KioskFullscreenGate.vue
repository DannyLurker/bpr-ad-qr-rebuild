<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue';
import { Expand, MonitorCheck } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';

defineProps<{
    isSupported: boolean;
    activationError: string | null;
}>();

const emit = defineEmits<{
    activate: [];
}>();

// Hold the exact Indonesian copy asserted in kioskComponents.test.ts
// and keep the long ternary readable.
const supportedDescription =
    'Untuk menjaga kenyamanan dan keamanan layanan, aktifkan layar penuh sebelum menggunakan terminal.';
const unsupportedDescription =
    'Browser ini tidak mendukung mode layar penuh. Silakan hubungi petugas untuk melanjutkan layanan.';

const gateHeading = useTemplateRef<HTMLHeadingElement>('gateHeading');

onMounted(() => {
    gateHeading.value?.focus();
});
</script>

<template>
    <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="kiosk-fullscreen-title"
        aria-describedby="kiosk-fullscreen-description"
        class="fixed inset-0 z-30 flex items-center justify-center overflow-hidden bg-background px-6 py-10"
    >
        <div
            class="pointer-events-none absolute -top-32 -right-24 size-80 rounded-full border-24 border-[rgba(230,184,0,0.15)]"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -bottom-40 -left-32 size-96 rounded-full border-28 border-[rgba(200,0,10,0.05)]"
            aria-hidden="true"
        />

        <div
            class="relative w-full max-w-2xl space-y-8 rounded-xl border border-border bg-card p-8 text-center shadow-lg sm:p-12"
        >
            <div class="flex justify-center">
                <AppLogo />
            </div>

            <div
                class="mx-auto flex size-20 items-center justify-center rounded-full border border-border bg-muted text-brand-red"
            >
                <MonitorCheck class="size-10" aria-hidden="true" />
            </div>

            <div class="mx-auto max-w-xl space-y-3">
                <p
                    class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
                >
                    Terminal Layanan Nasabah
                </p>
                <h1
                    id="kiosk-fullscreen-title"
                    ref="gateHeading"
                    tabindex="-1"
                    class="font-display text-2xl text-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:text-3xl"
                >
                    {{
                        isSupported
                            ? 'Aktifkan Layar Penuh'
                            : 'Layar Penuh Tidak Tersedia'
                    }}
                </h1>
                <p
                    id="kiosk-fullscreen-description"
                    class="text-base leading-relaxed text-muted-foreground"
                >
                    {{
                        isSupported
                            ? supportedDescription
                            : unsupportedDescription
                    }}
                </p>
            </div>

            <p
                v-if="activationError"
                class="mx-auto max-w-lg rounded-md border border-[rgba(185,28,28,0.3)] bg-[rgba(185,28,28,0.05)] px-4 py-3 text-sm text-destructive"
                role="alert"
            >
                {{ activationError }}
            </p>

            <div v-if="isSupported" class="flex flex-col items-center gap-3">
                <Button
                    type="button"
                    class="min-h-14 min-w-14 gap-2 px-8 text-base"
                    @click="emit('activate')"
                >
                    <Expand class="size-5" aria-hidden="true" />
                    Aktifkan Layar Penuh
                </Button>
                <p class="text-sm text-muted-foreground">
                    Sentuh tombol di atas untuk memulai.
                </p>
            </div>
        </div>
    </section>
</template>
