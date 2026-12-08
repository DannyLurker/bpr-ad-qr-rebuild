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
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 44 32"
        fill="none"
        stroke="currentColor"
        stroke-width="2.5"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
        :class="className"
        v-bind="$attrs"
    >
        <!-- Interlocking rings echo the partnership mark in the BPR Agra Dhana logo. -->
        <circle cx="15" cy="16" r="11" />
        <circle cx="29" cy="16" r="11" />
        <!-- Simplified A -->
        <path d="M10.5 22 15 10l4.5 12" />
        <path d="M12.1 18.4h5.8" />
        <!-- Simplified D -->
        <path d="M25 10v12h1.8a6 6 0 0 0 0-12H25Z" />
    </svg>
</template>
