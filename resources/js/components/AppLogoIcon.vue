<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="2.75"
        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" :class="className"
        v-bind="$attrs">
        <!-- Stylized interlocking A and D monogram -->
        <text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="currentColor"
            font-family="inter, sans-serif" font-size="14" font-weight="900" letter-spacing="3">
            AD
        </text>
    </svg>
</template>