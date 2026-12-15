<script setup lang="ts">
import { ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import KioskExitDialog from '@/components/kiosk/KioskExitDialog.vue';
import KioskExitHotspot from '@/components/kiosk/KioskExitHotspot.vue';
import KioskFullscreenGate from '@/components/kiosk/KioskFullscreenGate.vue';
import KioskSessionEndedOverlay from '@/components/kiosk/KioskSessionEndedOverlay.vue';
import { Badge } from '@/components/ui/badge';
import { Toaster } from '@/components/ui/sonner';
import { useAuth } from '@/composables/useAuth';
import { useKioskFullscreen } from '@/composables/useKioskFullscreen';
import { useKioskHeartbeat } from '@/composables/useKioskHeartbeat';

const { user, role } = useAuth();
const page = usePage();
const kioskConfig = page.props.kiosk;

if (!kioskConfig) {
    throw new Error('Kiosk layout requires the shared kiosk configuration.');
}

const { isFullscreen, isSupported, activationError, enterFullscreen } =
    useKioskFullscreen();
const { sessionEnded } = useKioskHeartbeat(kioskConfig.heartbeat_seconds);
const isExitDialogOpen = ref(false);
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-background text-foreground">
        <div
            class="flex flex-1 flex-col"
            :inert="!isFullscreen || sessionEnded"
            :aria-hidden="!isFullscreen || sessionEnded"
        >
            <header class="shrink-0 border-b border-border bg-card select-none">
                <div
                    class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-6 py-3"
                >
                    <div class="flex min-w-0 items-center gap-4">
                        <AppLogo />
                        <div
                            class="hidden h-8 w-px bg-border sm:block"
                            aria-hidden="true"
                        />
                        <div class="hidden min-w-0 sm:block">
                            <p
                                class="font-label text-[11px] font-bold tracking-[0.15em] text-muted-foreground uppercase"
                            >
                                Perangkat Lobi
                            </p>
                            <p class="truncate text-sm font-semibold">
                                {{ user?.name ?? 'Perangkat Lobi' }}
                            </p>
                        </div>
                    </div>

                    <Badge
                        variant="secondary"
                        class="hidden min-h-8 px-3 sm:inline-flex"
                    >
                        {{ role?.name ?? 'Perangkat Lobi' }}
                    </Badge>
                </div>
            </header>

            <main
                class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-6 py-4 md:py-6"
            >
                <slot />
            </main>

            <footer
                class="mt-auto shrink-0 border-t border-border px-6 py-4 text-center text-[11px] leading-tight text-muted-foreground select-none"
            >
                BPR Agra Dhana · Terminal layanan nasabah
            </footer>
        </div>

        <KioskFullscreenGate
            v-if="!isFullscreen && !sessionEnded"
            :is-supported="isSupported"
            :activation-error="activationError"
            @activate="enterFullscreen"
        />

        <KioskSessionEndedOverlay v-if="sessionEnded" />

        <div id="status" class="pointer-events-none fixed bottom-0 left-0 z-40">
            <KioskExitHotspot
                :clicks="kioskConfig.exit_clicks"
                :window-ms="kioskConfig.exit_click_window_ms"
                @open="isExitDialogOpen = true"
            />
        </div>

        <KioskExitDialog v-model:open="isExitDialogOpen" />

        <Toaster />
    </div>
</template>
