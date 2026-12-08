<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useAuth } from '@/composables/useAuth';
import { logout } from '@/routes';

const { user, role } = useAuth();

const handleLogout = (): void => {
    router.flushAll();
};
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-background text-foreground">
        <header class="border-b border-border bg-card select-none">
            <div
                class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-6 py-4"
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

                <div class="flex shrink-0 items-center gap-3">
                    <Badge
                        variant="secondary"
                        class="hidden min-h-8 px-3 sm:inline-flex"
                    >
                        {{ role?.name ?? 'Perangkat Lobi' }}
                    </Badge>
                    <!-- TODO(feature-9): replace this temporary self logout with the 3 click Admin Exit Modal in #status. -->
                    <Button
                        as-child
                        variant="outline"
                        class="min-h-14 min-w-14 px-5"
                        data-test="kiosk-logout-button"
                    >
                        <Link
                            :href="logout()"
                            method="post"
                            as="button"
                            @click="handleLogout"
                        >
                            <LogOut class="size-4" aria-hidden="true" />
                            Keluar
                        </Link>
                    </Button>
                </div>
            </div>
        </header>

        <main
            class="mx-auto flex w-full max-w-6xl flex-1 flex-col px-6 py-8 md:py-10"
        >
            <slot />
        </main>

        <footer
            class="border-t border-border px-6 py-3 text-center text-xs text-muted-foreground select-none"
        >
            BPR Agra Dhana · Terminal layanan nasabah
        </footer>

        <!-- TODO(feature-9): #status hosts the Admin Exit Modal. It stays inert in this slice. -->
        <div
            id="status"
            class="pointer-events-none fixed bottom-4 left-4 z-40"
            aria-live="polite"
        />
    </div>
</template>
