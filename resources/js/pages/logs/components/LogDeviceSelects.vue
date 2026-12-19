<script setup lang="ts">
import { computed } from 'vue';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { LogDeviceData } from '@/types/api';

const props = defineProps<{
    idPrefix: string;
    devices: LogDeviceData[];
    isLoading: boolean;
}>();

const deviceFilter = defineModel<string>('deviceFilter', { required: true });
const emailFilter = defineModel<string>('emailFilter', { required: true });

const emit = defineEmits<{
    apply: [];
}>();

const deviceEmailOptions = computed(() => {
    const seen = new Set<string>();
    const emails: string[] = [];

    for (const device of props.devices) {
        if (device.email !== null && !seen.has(device.email)) {
            seen.add(device.email);
            emails.push(device.email);
        }
    }

    return emails;
});
</script>

<template>
    <div class="grid gap-2">
        <Label :for="`${idPrefix}-device`">Perangkat</Label>
        <Select
            v-model="deviceFilter"
            :disabled="isLoading"
            @update:model-value="emit('apply')"
        >
            <SelectTrigger
                :id="`${idPrefix}-device`"
                class="min-h-11 w-full bg-background"
            >
                <SelectValue placeholder="Semua perangkat" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all" class="min-h-11">
                    Semua perangkat
                </SelectItem>
                <SelectItem
                    v-for="device in devices"
                    :key="device.id"
                    :value="String(device.id)"
                    class="min-h-11"
                >
                    {{ device.device_code }} · {{ device.email ?? '-' }}
                    <span
                        v-if="device.is_deleted"
                        class="text-muted-foreground"
                    >
                        (dihapus)
                    </span>
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
    <div class="grid gap-2">
        <Label :for="`${idPrefix}-email`">Email perangkat</Label>
        <Select
            v-model="emailFilter"
            :disabled="isLoading"
            @update:model-value="emit('apply')"
        >
            <SelectTrigger
                :id="`${idPrefix}-email`"
                class="min-h-11 w-full bg-background"
            >
                <SelectValue placeholder="Semua email" />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value="all" class="min-h-11">
                    Semua email
                </SelectItem>
                <SelectItem
                    v-for="email in deviceEmailOptions"
                    :key="email"
                    :value="email"
                    class="min-h-11"
                >
                    {{ email }}
                </SelectItem>
            </SelectContent>
        </Select>
    </div>
</template>
