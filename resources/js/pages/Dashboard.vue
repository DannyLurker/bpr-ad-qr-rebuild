<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { dashboard } from '@/routes';
import { useAuth } from '@/composables/useAuth';
import { computed } from 'vue';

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
</script>

<template>

    <Head title="Dashboard" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <div class="relative overflow-hidden rounded-xl border border-border bg-card p-6 shadow-xs">
            <div class="bg-brand-gradient absolute inset-x-0 top-0 h-1" aria-hidden="true" />
            <div class="space-y-2">
                <p class="font-label text-xs font-bold tracking-wider text-brand-red uppercase">
                    Beranda
                </p>
                <h1 class="text-2xl font-bold tracking-tight text-foreground">
                    Selamat datang, {{ userName }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    Anda masuk sebagai {{ roleName }}.
                </p>
            </div>
        </div>
    </div>
</template>
