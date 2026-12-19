<script setup lang="ts">
import { ChevronsLeft, ChevronsRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { CardFooter } from '@/components/ui/card';

const MAX_VISIBLE_PAGES = 5;

const props = defineProps<{
    currentPage: number;
    lastPage: number;
    total: number;
    isLoading: boolean;
}>();

const emit = defineEmits<{
    page: [page: number];
}>();

const visiblePages = computed<number[]>(() => {
    const total = Math.max(1, props.lastPage);
    const windowSize = Math.min(MAX_VISIBLE_PAGES, total);
    const half = Math.floor(windowSize / 2);
    const start = Math.min(
        Math.max(1, props.currentPage - half),
        total - windowSize + 1,
    );

    return Array.from({ length: windowSize }, (_, index) => start + index);
});
</script>

<template>
    <CardFooter
        v-if="total > 0"
        class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-muted-foreground tabular-nums">
            Halaman {{ currentPage }} dari {{ lastPage }} · {{ total }} catatan
        </p>

        <nav aria-label="Navigasi halaman" class="flex items-center gap-1">
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="min-h-11 min-w-11 text-muted-foreground hover:text-foreground"
                :disabled="isLoading || currentPage <= 1"
                aria-label="Halaman sebelumnya"
                @click="emit('page', currentPage - 1)"
            >
                <ChevronsLeft class="size-4" aria-hidden="true" />
            </Button>

            <Button
                v-for="page in visiblePages"
                :key="page"
                type="button"
                :variant="page === currentPage ? 'default' : 'ghost'"
                size="icon"
                :class="[
                    'min-h-11 min-w-11 tabular-nums',
                    page === currentPage
                        ? 'cursor-default shadow-sm hover:bg-primary'
                        : 'font-normal text-muted-foreground hover:text-foreground',
                ]"
                :disabled="isLoading"
                :aria-current="page === currentPage ? 'page' : undefined"
                :aria-label="`Halaman ${page}`"
                @click="page !== currentPage && emit('page', page)"
            >
                {{ page }}
            </Button>

            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="min-h-11 min-w-11 text-muted-foreground hover:text-foreground"
                :disabled="isLoading || currentPage >= lastPage"
                aria-label="Halaman berikutnya"
                @click="emit('page', currentPage + 1)"
            >
                <ChevronsRight class="size-4" aria-hidden="true" />
            </Button>
        </nav>
    </CardFooter>
</template>
