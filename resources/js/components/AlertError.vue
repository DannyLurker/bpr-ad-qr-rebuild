<script setup lang="ts">
import { AlertCircle, Check, Copy } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

type Props = {
    errors: string[];
    title?: string;
    requestId?: string | null;
};

type CopyState = 'idle' | 'copied' | 'failed';

const props = withDefaults(defineProps<Props>(), {
    title: 'Terjadi kesalahan.',
    requestId: null,
});

const uniqueErrors = computed(() => Array.from(new Set(props.errors)));
const copyState = ref<CopyState>('idle');
let resetTimer: ReturnType<typeof setTimeout> | undefined;

const copyLabel = computed(() => {
    if (copyState.value === 'copied') {
        return 'Tersalin';
    }

    if (copyState.value === 'failed') {
        return 'Gagal menyalin';
    }

    return 'Salin';
});

const copyStatusMessage = computed(() => {
    if (copyState.value === 'copied') {
        return 'ID permintaan berhasil disalin.';
    }

    if (copyState.value === 'failed') {
        return 'ID permintaan gagal disalin.';
    }

    return '';
});

const scheduleReset = (): void => {
    clearTimeout(resetTimer);
    resetTimer = setTimeout(() => {
        copyState.value = 'idle';
    }, 2000);
};

const writeToClipboard = async (value: string): Promise<boolean> => {
    if (navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(value);

            return true;
        } catch {
            // Fall through to the legacy textarea fallback.
        }
    }

    const textarea = document.createElement('textarea');

    textarea.value = value;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();

    try {
        return document.execCommand('copy');
    } catch {
        return false;
    } finally {
        textarea.remove();
    }
};

const copyRequestId = async (): Promise<void> => {
    if (!props.requestId) {
        return;
    }

    copyState.value = (await writeToClipboard(props.requestId))
        ? 'copied'
        : 'failed';

    scheduleReset();
};

watch(
    () => props.requestId,
    () => {
        clearTimeout(resetTimer);
        copyState.value = 'idle';
    },
);

onBeforeUnmount(() => {
    clearTimeout(resetTimer);
});
</script>

<template>
    <Alert variant="destructive">
        <AlertCircle class="size-4" />
        <AlertTitle>{{ title }}</AlertTitle>
        <AlertDescription>
            <ul class="list-inside list-disc text-sm">
                <li v-for="(error, index) in uniqueErrors" :key="index">
                    {{ error }}
                </li>
            </ul>

            <div
                v-if="requestId"
                class="mt-3 flex flex-wrap items-center gap-2 border-t border-[rgba(185,28,28,0.2)] pt-3"
            >
                <p class="text-xs text-[rgba(185,28,28,0.8)]">
                    ID Permintaan:
                    <code
                        class="font-mono text-xs break-all text-destructive select-text"
                    >
                        {{ requestId }}
                    </code>
                </p>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    aria-label="Salin ID permintaan"
                    @click="copyRequestId"
                >
                    <Check
                        v-if="copyState === 'copied'"
                        class="size-4"
                        aria-hidden="true"
                    />
                    <Copy v-else class="size-4" aria-hidden="true" />
                    {{ copyLabel }}
                </Button>
                <p class="sr-only" role="status">
                    {{ copyStatusMessage }}
                </p>
            </div>
        </AlertDescription>
    </Alert>
</template>
