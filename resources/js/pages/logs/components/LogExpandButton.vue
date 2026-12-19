<script setup lang="ts">
import { ChevronDown, ChevronRight } from '@lucide/vue';
import { Button } from '@/components/ui/button';

defineProps<{
    expanded: boolean;
}>();

const emit = defineEmits<{
    toggle: [];
}>();
</script>

<template>
    <Button
        type="button"
        variant="ghost"
        size="icon"
        class="min-h-11 min-w-11"
        :aria-expanded="expanded"
        aria-label="Tampilkan atau sembunyikan detail baris"
        @click="emit('toggle')"
    >
        <ChevronDown v-if="expanded" aria-hidden="true" />
        <ChevronRight v-else aria-hidden="true" />
    </Button>
</template>
