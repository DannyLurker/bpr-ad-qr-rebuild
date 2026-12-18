<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { index } from '@/routes/logs';
import ActivityLogsTab from './ActivityLogsTab.vue';
import TransactionLogsTab from './TransactionLogsTab.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Log',
                href: index(),
            },
        ],
    },
});

const activeTab = ref('aktivitas');
</script>

<template>
    <Head title="Log" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="space-y-2">
            <p
                class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
            >
                Operasional
            </p>
            <h1 class="text-3xl font-bold tracking-tight text-foreground">
                Log
            </h1>
            <p class="max-w-2xl text-base text-muted-foreground">
                Lihat catatan aktivitas dan transaksi perangkat kios untuk
                menelusuri kejadian di loket. Halaman ini hanya untuk Super
                Admin.
            </p>
        </header>

        <Tabs v-model="activeTab" class="w-full">
            <TabsList>
                <TabsTrigger value="aktivitas" class="min-h-11">
                    Aktivitas
                </TabsTrigger>
                <TabsTrigger value="transaksi" class="min-h-11">
                    Transaksi
                </TabsTrigger>
            </TabsList>
            <TabsContent value="aktivitas">
                <ActivityLogsTab />
            </TabsContent>
            <TabsContent value="transaksi">
                <TransactionLogsTab />
            </TabsContent>
        </Tabs>
    </div>
</template>
