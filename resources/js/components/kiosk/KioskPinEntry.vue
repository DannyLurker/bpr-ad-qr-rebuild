<script setup lang="ts">
import { ArrowLeft, UserRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';

defineProps<{
    title: string;
    hint: string | null;
    submitLabel: string;
    pinLength: number;
    showRules: boolean;
    showAccountCount: boolean;
    maskedName: string;
    accountCount: number;
    isLoading: boolean;
    error: string | null;
}>();

const emit = defineEmits<{
    digit: [digit: string];
    remove: [];
    clear: [];
    submit: [];
    cancel: [];
}>();

const keys = [
    '1',
    '2',
    '3',
    '4',
    '5',
    '6',
    '7',
    '8',
    '9',
    'Hapus',
    '0',
    'Kosongkan',
] as const;

function pressKey(key: string): void {
    if (key === 'Hapus') {
        emit('remove');
    } else if (key === 'Kosongkan') {
        emit('clear');
    } else {
        emit('digit', key);
    }
}
</script>

<template>
    <div class="mx-auto flex w-full max-w-md flex-col gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <button
                type="button"
                class="flex min-h-14 items-center gap-2 rounded-lg px-3 text-sm font-semibold text-muted-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                :disabled="isLoading"
                @click="emit('cancel')"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                Batal
            </button>

            <div
                class="inline-flex min-h-10 items-center gap-2 rounded-full border border-border bg-[rgba(249,250,251,0.5)] px-3 text-xs font-semibold text-foreground"
            >
                <UserRound
                    class="size-4 shrink-0 text-primary"
                    aria-hidden="true"
                />
                <span class="truncate">{{ maskedName }}</span>
                <span
                    v-if="showAccountCount"
                    class="shrink-0 text-muted-foreground"
                >
                    · {{ accountCount }} rekening
                </span>
            </div>
        </div>

        <div class="space-y-1 text-center">
            <h2 class="text-2xl font-bold text-foreground">
                {{ title }}
            </h2>
            <p
                v-if="hint !== null"
                class="text-sm text-muted-foreground"
                aria-live="polite"
            >
                {{ hint }}
            </p>
        </div>

        <ul
            v-if="showRules"
            class="space-y-0.5 rounded-xl bg-[rgba(249,250,251,0.6)] px-3 py-2 text-left text-xs leading-relaxed text-muted-foreground"
        >
            <li>Gunakan enam angka.</li>
            <li>Jangan pakai angka sama berulang atau berurutan.</li>
            <li>Jangan pakai PIN sementara Anda.</li>
        </ul>

        <div class="flex justify-center gap-2" aria-hidden="true">
            <span
                v-for="index in 6"
                :key="index"
                class="size-4 rounded-full border-2 border-primary"
                :class="index <= pinLength ? 'bg-primary' : 'bg-card'"
            />
        </div>

        <InputError
            id="pin-error"
            class="text-center"
            :message="error ?? ''"
            role="alert"
        />

        <p class="sr-only" aria-live="polite">
            {{ pinLength }} dari 6 digit PIN dimasukkan.
        </p>

        <div class="grid grid-cols-3 gap-2">
            <button
                v-for="key in keys"
                :key="key"
                type="button"
                class="min-h-14 rounded-xl border border-border bg-card text-lg font-semibold text-foreground shadow-xs hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                :disabled="isLoading"
                @click="pressKey(key)"
            >
                {{ key }}
            </button>
        </div>

        <button
            type="button"
            class="min-h-14 rounded-xl bg-primary px-6 text-base font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="pinLength !== 6 || isLoading"
            @click="emit('submit')"
        >
            {{ submitLabel }}
        </button>
    </div>
</template>
