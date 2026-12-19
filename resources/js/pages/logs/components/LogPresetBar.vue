<script setup lang="ts">
import { RefreshCw } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    LOG_PRESET_OPTIONS,
    type LogDatePreset,
} from '@/composables/logPresets';

defineProps<{
    activePreset: LogDatePreset;
    isLoading: boolean;
}>();

const emit = defineEmits<{
    preset: [preset: Exclude<LogDatePreset, 'custom'>];
    reload: [];
}>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2" role="group" aria-label="Periode">
            <Button
                v-for="preset in LOG_PRESET_OPTIONS"
                :key="preset.value"
                type="button"
                class="min-h-11 min-w-11"
                :variant="activePreset === preset.value ? 'default' : 'outline'"
                :aria-pressed="activePreset === preset.value"
                :disabled="isLoading"
                @click="emit('preset', preset.value)"
            >
                {{ preset.label }}
            </Button>
        </div>
        <Button
            type="button"
            variant="outline"
            class="min-h-11 min-w-11"
            :disabled="isLoading"
            :aria-busy="isLoading"
            @click="emit('reload')"
        >
            <Spinner v-if="isLoading" aria-hidden="true" />
            <RefreshCw v-else aria-hidden="true" />
            Muat Ulang
        </Button>
    </div>
</template>
