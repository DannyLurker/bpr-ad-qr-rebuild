<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { LogSortOrder } from '@/composables/logPresets';

defineProps<{
    isLoading: boolean;
}>();

const sortOrder = defineModel<LogSortOrder>('sortOrder', { required: true });

const emit = defineEmits<{
    sort: [order: LogSortOrder];
}>();

function choose(order: LogSortOrder): void {
    sortOrder.value = order;
    emit('sort', order);
}
</script>

<template>
    <div class="grid gap-2">
        <Label>Urutan</Label>
        <div class="flex gap-2" role="group" aria-label="Urutan">
            <Button
                type="button"
                class="min-h-11 min-w-11 flex-1"
                :variant="sortOrder === 'desc' ? 'default' : 'outline'"
                :aria-pressed="sortOrder === 'desc'"
                :disabled="isLoading"
                @click="choose('desc')"
            >
                Terbaru
            </Button>
            <Button
                type="button"
                class="min-h-11 min-w-11 flex-1"
                :variant="sortOrder === 'asc' ? 'default' : 'outline'"
                :aria-pressed="sortOrder === 'asc'"
                :disabled="isLoading"
                @click="choose('asc')"
            >
                Terlama
            </Button>
        </div>
    </div>
</template>
