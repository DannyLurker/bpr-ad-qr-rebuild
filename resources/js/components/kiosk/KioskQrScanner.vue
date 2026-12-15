<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import type { IScannerControls } from '@zxing/browser';
import { Camera, CameraOff, CircleAlert, QrCode } from '@lucide/vue';
import {
    CAMERA_DENIED_COPY,
    CAMERA_DETECTED_COPY,
    CAMERA_INSTRUCTION_COPY,
    CAMERA_READY_COPY,
    CAMERA_STARTING_COPY,
    CAMERA_UNSUPPORTED_COPY,
    isQrCameraSupported,
} from '@/lib/kioskQrCamera';

type ScannerState =
    | 'idle'
    | 'starting'
    | 'scanning'
    | 'detected'
    | 'stopped'
    | 'denied'
    | 'unsupported';

const props = defineProps<{
    active: boolean;
}>();

const emit = defineEmits<{
    detected: [value: string];
}>();

const videoElement = ref<HTMLVideoElement | null>(null);
const state = ref<ScannerState>('idle');

let controls: IScannerControls | null = null;
let isStarting = false;
let hasDetected = false;
let isStopped = false;

const statusCopy = computed(() => {
    if (state.value === 'scanning') {
        return CAMERA_READY_COPY;
    }

    if (state.value === 'starting' || state.value === 'idle') {
        return CAMERA_STARTING_COPY;
    }

    if (state.value === 'detected') {
        return CAMERA_DETECTED_COPY;
    }

    return '';
});

function stopScanner(): void {
    controls?.stop();
    controls = null;

    const video = videoElement.value;
    const stream = video?.srcObject;

    if (video !== null && stream instanceof MediaStream) {
        stream.getTracks().forEach((track) => track.stop());
        video.srcObject = null;
    }

    video?.pause();
}

function turnOffScanner(): void {
    isStopped = true;
    stopScanner();
    state.value = 'stopped';
}

async function startScanner(): Promise<void> {
    if (
        !props.active ||
        isStarting ||
        isStopped ||
        controls !== null ||
        state.value === 'denied' ||
        state.value === 'unsupported'
    ) {
        return;
    }

    if (
        !isQrCameraSupported({
            mediaDevices: navigator.mediaDevices,
            isSecureContext: window.isSecureContext,
        })
    ) {
        state.value = 'unsupported';

        return;
    }

    const video = videoElement.value;

    if (video === null) {
        return;
    }

    isStarting = true;
    hasDetected = false;
    state.value = 'starting';

    try {
        const { BrowserQRCodeReader } = await import('@zxing/browser');
        const reader = new BrowserQRCodeReader();
        const scannerControls = await reader.decodeFromConstraints(
            { video: { facingMode: { ideal: 'user' } } },
            video,
            (result, _error, detectionControls) => {
                if (result === undefined || hasDetected || isStopped) {
                    return;
                }

                const value = result.getText().trim();

                if (value === '') {
                    return;
                }

                hasDetected = true;
                detectionControls?.stop();
                stopScanner();
                state.value = 'detected';
                emit('detected', value);
            },
        );

        controls = scannerControls;

        if (hasDetected || !props.active || isStopped) {
            stopScanner();

            if (!hasDetected) {
                state.value = isStopped ? 'stopped' : 'idle';
            }

            return;
        }

        state.value = 'scanning';
    } catch {
        stopScanner();

        if (!isStopped) {
            state.value = props.active ? 'denied' : 'idle';
        }
    } finally {
        isStarting = false;
    }
}

function restartScanner(): void {
    if (!props.active) {
        return;
    }

    isStopped = false;
    state.value = 'idle';
    hasDetected = false;
    void startScanner();
}

onMounted(() => {
    if (props.active) {
        void startScanner();
    }
});

watch(
    () => props.active,
    (active) => {
        isStopped = false;

        if (active) {
            if (
                state.value === 'denied' ||
                state.value === 'detected' ||
                state.value === 'stopped'
            ) {
                state.value = 'idle';
            }

            hasDetected = false;
            void startScanner();

            return;
        }

        stopScanner();

        if (state.value !== 'unsupported') {
            state.value = 'idle';
        }
    },
);

onUnmounted(() => {
    stopScanner();
});
</script>

<template>
    <div class="space-y-2">
        <div
            class="relative mx-auto size-[400px] max-w-full overflow-hidden rounded-xl border border-dashed border-border bg-[rgba(249,250,251,0.4)]"
        >
            <video
                ref="videoElement"
                class="size-full -scale-x-100 object-cover"
                width="640"
                height="640"
                muted
                playsinline
                aria-hidden="true"
            />

            <div
                v-if="state === 'scanning' || state === 'starting'"
                class="pointer-events-none absolute inset-0 flex items-center justify-center"
            >
                <div
                    class="relative size-52 rounded-xl border-2 border-[rgba(200,0,10,0.8)]"
                >
                    <span
                        class="absolute inset-x-3 top-1/2 h-0.5 bg-brand-orange"
                        aria-hidden="true"
                    />
                </div>
                <p
                    class="absolute inset-x-0 bottom-0 bg-[rgba(255,255,255,0.9)] px-3 py-2 text-center text-xs font-medium text-foreground"
                >
                    {{ CAMERA_INSTRUCTION_COPY }}
                </p>
            </div>

            <div
                v-else-if="state === 'detected'"
                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-card px-4 text-center"
            >
                <QrCode class="size-7 text-success" aria-hidden="true" />
                <p class="text-sm font-semibold text-foreground">
                    {{ CAMERA_DETECTED_COPY }}
                </p>
                <button
                    type="button"
                    class="min-h-14 rounded-lg border border-border px-4 text-sm font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    @click="restartScanner"
                >
                    Pindai ulang
                </button>
            </div>

            <div
                v-else-if="state === 'stopped'"
                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-card px-4 text-center"
                role="status"
            >
                <CameraOff
                    class="size-7 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="text-sm font-semibold text-foreground">
                    Kamera dimatikan
                </p>
                <button
                    type="button"
                    class="inline-flex min-h-14 items-center gap-2 rounded-lg border border-border px-4 text-sm font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                    @click="restartScanner"
                >
                    <Camera class="size-4" aria-hidden="true" />
                    Nyalakan kamera
                </button>
            </div>

            <div
                v-else-if="state === 'denied'"
                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-muted px-4 text-center"
                role="status"
            >
                <CircleAlert class="size-6 text-warning" aria-hidden="true" />
                <p class="text-sm font-medium text-foreground">
                    {{ CAMERA_DENIED_COPY }}
                </p>
            </div>

            <div
                v-else-if="state === 'unsupported'"
                class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-muted px-4 text-center"
                role="status"
            >
                <CircleAlert class="size-6 text-warning" aria-hidden="true" />
                <p class="text-sm font-medium text-foreground">
                    {{ CAMERA_UNSUPPORTED_COPY }}
                </p>
            </div>

            <div
                v-else
                class="absolute inset-0 flex items-center justify-center bg-muted"
            >
                <QrCode
                    class="size-8 text-muted-foreground"
                    aria-hidden="true"
                />
            </div>
        </div>

        <p
            class="min-h-4 text-center text-xs text-muted-foreground"
            aria-live="polite"
        >
            {{ statusCopy }}
        </p>

        <div
            v-if="state === 'scanning' || state === 'starting'"
            class="flex justify-center pt-1"
        >
            <button
                type="button"
                class="inline-flex min-h-14 items-center gap-2 rounded-lg border border-border px-4 text-sm font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                @click="turnOffScanner"
            >
                <CameraOff class="size-4" aria-hidden="true" />
                Matikan kamera
            </button>
        </div>
    </div>
</template>
