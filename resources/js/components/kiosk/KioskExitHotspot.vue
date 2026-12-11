<script setup lang="ts">
import { useKioskExitHotspot } from '@/composables/useKioskExitHotspot';

const props = defineProps<{
    clicks: number;
    windowMs: number;
}>();

const emit = defineEmits<{
    open: [];
}>();

const registerClick = useKioskExitHotspot(props.clicks, props.windowMs, () =>
    emit('open'),
);
</script>

<template>
    <button
        type="button"
        class="pointer-events-auto size-14 rounded-md opacity-0 transition-opacity outline-none focus-visible:bg-primary focus-visible:text-primary-foreground focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        aria-label="Buka otorisasi keluar kios"
        aria-haspopup="dialog"
        @click="registerClick"
    />
</template>
