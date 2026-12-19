<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import type { LogDeviceData } from '@/types/api';

defineProps<{
    device: LogDeviceData | null;
}>();
</script>

<template>
    <template v-if="device !== null">
        <span class="font-medium">
            {{ device.device_code }}
        </span>
        <span class="mt-0.5 block text-xs text-muted-foreground">
            {{ device.device_name }}
        </span>
        <Badge v-if="device.is_deleted" variant="secondary" class="mt-1">
            dihapus
        </Badge>
    </template>
    <span v-else>-</span>
</template>
