<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

defineProps<{
    idPrefix: string;
    isLoading: boolean;
}>();

const fromDate = defineModel<string>('fromDate', { required: true });
const untilDate = defineModel<string>('untilDate', { required: true });

const emit = defineEmits<{
    change: [];
}>();
</script>

<template>
    <div class="grid gap-2">
        <Label :for="`${idPrefix}-from`">Dari</Label>
        <Input
            :id="`${idPrefix}-from`"
            v-model="fromDate"
            type="date"
            class="min-h-11 tabular-nums"
            :disabled="isLoading"
            @change="emit('change')"
        />
    </div>
    <div class="grid gap-2">
        <Label :for="`${idPrefix}-until`">Sampai</Label>
        <Input
            :id="`${idPrefix}-until`"
            v-model="untilDate"
            type="date"
            class="min-h-11 tabular-nums"
            :disabled="isLoading"
            @change="emit('change')"
        />
    </div>
</template>
