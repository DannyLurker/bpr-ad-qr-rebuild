<script setup lang="ts">
import { Landmark } from '@lucide/vue';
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
    <Landmark
        aria-hidden="true"
        focusable="false"
        :class="['shrink-0', className]"
        v-bind="$attrs"
    />
</template>
