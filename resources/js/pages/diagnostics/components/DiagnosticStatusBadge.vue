<script setup lang="ts">
import {
    CircleCheckIcon,
    InfoIcon,
    OctagonXIcon,
    TriangleAlertIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import {
    diagnosticToneClasses,
    type DiagnosticTone,
} from '../diagnosticsPresentation';

const props = defineProps<{
    label: string;
    tone: DiagnosticTone;
}>();

// The status symbols keep scan results clear without relying on color alone.
const statusIcon = {
    success: CircleCheckIcon,
    danger: OctagonXIcon,
    info: InfoIcon,
    warning: TriangleAlertIcon,
    neutral: InfoIcon,
};
</script>

<template>
    <Badge variant="outline" :class="diagnosticToneClasses(tone)">
        <component :is="statusIcon[props.tone]" aria-hidden="true" />
        {{ label }}
    </Badge>
</template>
