<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { cn } from '@/lib/utils';
import { qrGenerator } from '@/routes';
import { bulk as qrGeneratorBulk } from '@/routes/qr-generator';

defineProps<{
    current: 'single' | 'bulk';
}>();

const linkClass = (active: boolean): string =>
    cn(
        'inline-flex min-h-11 items-center justify-center rounded-md px-4 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-brand-orange focus-visible:outline-none',
        active
            ? 'bg-brand-red text-white hover:bg-brand-red-dark'
            : 'text-muted-foreground hover:bg-[rgba(249,250,251,0.4)] hover:text-foreground',
    );
</script>

<template>
    <nav
        aria-label="Mode generator QR"
        class="inline-flex items-center gap-1 self-start rounded-lg border border-border bg-card p-1"
    >
        <Link
            :href="qrGenerator()"
            :class="linkClass(current === 'single')"
            :aria-current="current === 'single' ? 'page' : undefined"
        >
            Satuan
        </Link>
        <Link
            :href="qrGeneratorBulk()"
            :class="linkClass(current === 'bulk')"
            :aria-current="current === 'bulk' ? 'page' : undefined"
        >
            Massal
        </Link>
    </nav>
</template>
