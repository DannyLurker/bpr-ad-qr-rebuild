<script setup lang="ts">
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
</script>

<template>
    <div
        class="space-y-6"
        role="status"
        aria-label="Memuat status diagnostik"
        aria-busy="true"
    >
        <span class="sr-only">Memuat pemeriksaan diagnostik…</span>

        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <Card v-for="item in 3" :key="item" class="border-border bg-card">
                <CardHeader class="gap-3">
                    <Skeleton class="h-4 w-32" />
                    <Skeleton class="h-7 w-40" />
                </CardHeader>
                <CardContent>
                    <Skeleton class="h-4 w-48" />
                </CardContent>
            </Card>
        </section>

        <section class="grid gap-6 xl:grid-cols-2">
            <Card v-for="item in 2" :key="item" class="border-border bg-card">
                <CardHeader class="gap-3 border-b border-border pb-4">
                    <Skeleton class="h-5 w-36" />
                    <Skeleton class="h-4 w-56" />
                </CardHeader>
                <CardContent class="space-y-4 pt-5">
                    <Skeleton class="h-12 w-full" />
                    <Skeleton class="h-12 w-full" />
                    <Skeleton class="h-12 w-40" />
                </CardContent>
            </Card>
        </section>

        <Card class="border-border bg-card">
            <CardHeader class="gap-3">
                <Skeleton class="h-5 w-44" />
                <Skeleton class="h-4 w-56" />
            </CardHeader>
            <CardContent class="space-y-4">
                <Skeleton class="h-12 w-full" />
                <Skeleton class="h-12 w-full" />
            </CardContent>
        </Card>
    </div>
</template>
