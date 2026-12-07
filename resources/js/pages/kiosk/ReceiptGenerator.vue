<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { LogOut, MonitorCheck, ShieldCheck } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useAuth } from '@/composables/useAuth';
import { logout } from '@/routes';

const { user, role } = useAuth();

const handleLogout = (): void => {
    router.flushAll();
};
</script>

<template>
    <div
        class="flex min-h-svh flex-col justify-between bg-background text-foreground"
    >
        <Head title="Kios Layanan Slip Transaksi" />

        <header
            class="border-b border-border bg-card/80 px-6 py-4 backdrop-blur-sm"
        >
            <div
                class="mx-auto flex w-full max-w-5xl items-center justify-between gap-4"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                    >
                        <AppLogoIcon
                            class="size-6 fill-current"
                            aria-hidden="true"
                        />
                    </div>
                    <div>
                        <p class="text-sm leading-tight font-semibold">
                            BPR Agra Dhana
                        </p>
                        <p class="text-xs text-muted-foreground">
                            Kios Layanan Nasabah
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <Badge variant="secondary" class="hidden sm:inline-flex">
                        {{ role?.name ?? 'Perangkat Lobi' }}
                    </Badge>
                    <Button
                        as-child
                        variant="outline"
                        class="min-h-11 px-4"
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
            class="mx-auto flex w-full max-w-3xl flex-1 items-center justify-center px-6 py-10"
        >
            <Card class="w-full border-border bg-card text-card-foreground">
                <CardHeader class="space-y-3">
                    <div class="flex items-center gap-2">
                        <Badge variant="outline" class="gap-1.5">
                            <MonitorCheck class="size-3.5" aria-hidden="true" />
                            Mode Kios Aktif
                        </Badge>
                    </div>
                    <CardTitle class="text-2xl font-semibold tracking-tight">
                        Terminal Kios Cetak Slip
                    </CardTitle>
                    <CardDescription class="text-base">
                        Perangkat lobi terhubung dan terisolasi dari halaman
                        administrasi staf. Alur pemindaian QR, verifikasi PIN,
                        dan pencetakan slip termal akan diaktifkan pada tahap
                        berikutnya.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <dl
                        class="grid gap-4 rounded-lg border border-border bg-muted/40 p-4 sm:grid-cols-2"
                    >
                        <div class="space-y-1">
                            <dt
                                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                Nama Perangkat
                            </dt>
                            <dd class="text-sm font-medium">
                                {{ user?.name ?? 'Perangkat Lobi' }}
                            </dd>
                        </div>
                        <div class="space-y-1">
                            <dt
                                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                Identitas Akun
                            </dt>
                            <dd class="text-sm font-medium">
                                {{ user?.email ?? '-' }}
                            </dd>
                        </div>
                        <div class="space-y-1 sm:col-span-2">
                            <dt
                                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                            >
                                Status Keamanan Sesi
                            </dt>
                            <dd
                                class="flex items-center gap-2 text-sm text-muted-foreground"
                            >
                                <ShieldCheck
                                    class="size-4 shrink-0 text-foreground"
                                    aria-hidden="true"
                                />
                                <span>
                                    Akses dibatasi khusus untuk terminal kios
                                    dan endpoint BFF yang diizinkan.
                                </span>
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>
        </main>

        <footer
            class="border-t border-border px-6 py-4 text-center text-xs text-muted-foreground"
        >
            Sesi perangkat lobi terisolasi · BPR Agra Dhana
        </footer>
    </div>
</template>
