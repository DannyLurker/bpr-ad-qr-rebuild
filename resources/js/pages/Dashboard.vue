<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { MonitorCheck, Printer, QrCode, ShieldCheck } from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { useAuth } from '@/composables/useAuth';
import { dashboard } from '@/routes';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Beranda',
                href: dashboard(),
            },
        ],
    },
});

const { user } = useAuth();
const userName = computed(() => user.value?.name ?? 'Pengguna');
const roleName = computed(() => user.value?.role?.name ?? 'Staf');
const isActive = computed(() => user.value?.is_active === true);

const serviceHighlights = [
    {
        title: 'Layanan nasabah',
        description:
            'Verifikasi identitas dan PIN nasabah dilakukan langsung pada terminal lobi.',
        icon: QrCode,
    },
    {
        title: 'Slip transaksi',
        description:
            'Slip setoran dan penarikan dicetak melalui printer termal di lobi.',
        icon: Printer,
    },
    {
        title: 'Pengawasan perangkat',
        description:
            'Sesi perangkat lobi dipantau dan dikelola dari ruang kerja staf.',
        icon: MonitorCheck,
    },
];
</script>

<template>
    <Head title="Beranda" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <section
            class="relative overflow-hidden rounded-xl border border-border bg-card p-6 shadow-xs md:p-8"
        >
            <div
                class="absolute inset-x-0 top-0 h-1 bg-brand-gradient"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute -top-20 -right-20 size-64 rounded-full border-[20px] border-[rgba(230,184,0,0.15)]"
                aria-hidden="true"
            />

            <div
                class="relative flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="max-w-2xl space-y-3">
                    <p
                        class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
                    >
                        Beranda
                    </p>
                    <h1
                        class="text-3xl font-bold tracking-tight text-foreground"
                    >
                        Selamat datang, {{ userName }}
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Anda masuk sebagai
                        <span class="font-medium text-foreground">{{
                            roleName
                        }}</span
                        >.
                    </p>
                    <p class="text-base font-medium text-foreground">
                        Siap melayani transaksi nasabah.
                    </p>
                </div>

                <div
                    class="flex shrink-0 items-center gap-3 rounded-lg border border-border bg-[rgba(249,250,251,0.6)] px-4 py-3"
                >
                    <div
                        class="flex size-10 items-center justify-center rounded-md bg-brand-red text-primary-foreground"
                    >
                        <ShieldCheck class="size-5" aria-hidden="true" />
                    </div>
                    <div class="space-y-1">
                        <p class="text-xs text-muted-foreground">Status akun</p>
                        <Badge :variant="isActive ? 'default' : 'destructive'">
                            {{ isActive ? 'Aktif' : 'Tidak aktif' }}
                        </Badge>
                    </div>
                </div>
            </div>
        </section>

        <section aria-labelledby="service-overview-heading" class="space-y-4">
            <div class="space-y-1">
                <h2
                    id="service-overview-heading"
                    class="text-lg font-semibold text-foreground"
                >
                    Ringkasan layanan
                </h2>
                <p class="text-sm text-muted-foreground">
                    Area kerja utama yang mendukung operasional lobi bank.
                </p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <article
                    v-for="item in serviceHighlights"
                    :key="item.title"
                    class="rounded-lg border border-border bg-card p-4 shadow-xs"
                >
                    <div
                        class="mb-3 flex size-10 items-center justify-center rounded-md bg-accent text-accent-foreground"
                    >
                        <component
                            :is="item.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </div>
                    <h3 class="text-sm font-semibold text-foreground">
                        {{ item.title }}
                    </h3>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ item.description }}
                    </p>
                </article>
            </div>
        </section>
    </div>
</template>
