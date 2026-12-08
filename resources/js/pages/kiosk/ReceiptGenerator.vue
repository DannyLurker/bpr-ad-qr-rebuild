<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { KeyRound, MonitorCheck, Printer, QrCode } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

const serviceSteps = [
    {
        title: 'Pindai QR nasabah',
        description:
            'Gunakan pemindai kamera atau barcode reader untuk membaca QR nasabah.',
        icon: QrCode,
    },
    {
        title: 'Verifikasi PIN',
        description:
            'Nasabah memasukkan PIN enam digit pada layar kios sebelum transaksi.',
        icon: KeyRound,
    },
    {
        title: 'Cetak slip transaksi',
        description:
            'Slip setoran atau penarikan dicetak melalui printer termal lobi.',
        icon: Printer,
    },
];
</script>

<template>
    <Head title="Kios Layanan Slip Transaksi" />

    <section class="space-y-6">
        <div
            class="relative overflow-hidden rounded-xl border border-border bg-card p-6 shadow-xs md:p-8"
        >
            <div
                class="absolute inset-x-0 top-0 h-1.5 bg-brand-gradient"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute -top-24 -right-20 size-64 rounded-full border-[20px] border-brand-gold/15"
                aria-hidden="true"
            />

            <div class="relative max-w-3xl space-y-4">
                <Badge variant="outline" class="min-h-8 gap-1.5 px-3">
                    <MonitorCheck class="size-3.5" aria-hidden="true" />
                    Mode Kios Aktif
                </Badge>
                <h1
                    class="text-3xl font-bold tracking-tight text-foreground md:text-4xl"
                >
                    Cetak Slip Transaksi
                </h1>
                <p class="max-w-2xl text-base text-muted-foreground">
                    Terminal lobi siap melayani nasabah BPR Agra Dhana. Ikuti
                    tiga langkah berikut untuk mencetak slip setoran atau
                    penarikan.
                </p>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <Card
                v-for="(step, index) in serviceSteps"
                :key="step.title"
                class="border-border bg-card"
            >
                <CardHeader class="space-y-3">
                    <div class="flex items-center justify-between">
                        <div
                            class="flex size-12 items-center justify-center rounded-lg bg-accent text-accent-foreground"
                        >
                            <component
                                :is="step.icon"
                                class="size-6"
                                aria-hidden="true"
                            />
                        </div>
                        <span
                            class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground"
                        >
                            Langkah {{ index + 1 }}
                        </span>
                    </div>
                    <CardTitle class="text-lg font-semibold">
                        {{ step.title }}
                    </CardTitle>
                    <CardDescription class="text-sm leading-relaxed">
                        {{ step.description }}
                    </CardDescription>
                </CardHeader>
            </Card>
        </div>

        <Card class="border-border bg-muted/40">
            <CardContent class="flex items-start gap-3 p-5">
                <MonitorCheck
                    class="mt-0.5 size-5 shrink-0 text-brand-red"
                    aria-hidden="true"
                />
                <div class="space-y-1">
                    <p class="text-sm font-medium text-foreground">
                        Terminal terhubung dan terisolasi dari ruang kerja staf
                    </p>
                    <p class="text-sm text-muted-foreground">
                        Alur pemindaian QR, verifikasi PIN, dan pencetakan slip
                        termal akan diaktifkan pada tahap berikutnya. Perangkat
                        ini tidak menampilkan navigasi administrasi.
                    </p>
                </div>
            </CardContent>
        </Card>
    </section>
</template>
