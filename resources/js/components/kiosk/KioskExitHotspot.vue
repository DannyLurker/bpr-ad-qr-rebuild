<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';

const props = defineProps<{
    clicks: number;
    windowMs: number;
}>();

const emit = defineEmits<{
    open: [];
}>();

const clickCount = ref(0);
let resetTimer: ReturnType<typeof setTimeout> | undefined;

const reset = (): void => {
    clickCount.value = 0;
    resetTimer = undefined;
};

const registerClick = (): void => {
    clickCount.value += 1;

    if (clickCount.value === 1) {
        resetTimer = setTimeout(reset, props.windowMs);
    }

    if (clickCount.value >= props.clicks) {
        if (resetTimer !== undefined) {
            clearTimeout(resetTimer);
        }

        reset();
        emit('open');
    }
};

onBeforeUnmount(() => {
    if (resetTimer !== undefined) {
        clearTimeout(resetTimer);
    }
});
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
