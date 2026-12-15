<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Activity, ArrowRight, Download, QrCode } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import QrModeSwitch from '@/components/QrModeSwitch.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { apiRequest } from '@/lib/apiClient';
import { showErrorToast } from '@/lib/errorToast';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { qrGenerator } from '@/routes';
import { pdf as qrTokenPdfRoute } from '@/routes/bff/qr-tokens';
import type { ApiErrorDetails, QrTokenData } from '@/types/api';
import StoreQrTokenController from '@/actions/App/Http/Controllers/Bff/StoreQrTokenController';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'QR Nasabah',
                href: qrGenerator(),
            },
        ],
    },
});

const cif = ref('');
const mintedToken = ref<QrTokenData | null>(null);
const fieldError = ref<string | null>(null);
const alertErrors = ref<string[]>([]);
const alertRequestId = ref<string | null>(null);
const isSubmitting = ref(false);
const isDownloading = ref(false);

const canDownload = computed(
    () => mintedToken.value !== null && !isDownloading.value,
);

const createdLine = computed(() => {
    if (mintedToken.value === null) {
        return null;
    }

    return `Dibuat ${formatDateId(mintedToken.value.created_at)} · ${formatTimeWib(mintedToken.value.created_at)}`;
});

const extractCifError = (details: ApiErrorDetails): string | null => {
    if (details === null || Array.isArray(details)) {
        return null;
    }

    const value = details.cif;

    if (typeof value === 'string') {
        return value;
    }

    return null;
};

watch(cif, (value) => {
    if (mintedToken.value === null) {
        return;
    }

    if (value.trim() === mintedToken.value.cif) {
        return;
    }

    mintedToken.value = null;
    fieldError.value = null;
});

const submit = async (): Promise<void> => {
    if (isSubmitting.value) {
        return;
    }

    fieldError.value = null;
    alertErrors.value = [];
    alertRequestId.value = null;
    isSubmitting.value = true;

    const endpoint = StoreQrTokenController();

    try {
        const result = await apiRequest<QrTokenData>(
            {
                method: endpoint.method,
                url: endpoint.url,
            },
            {
                body: {
                    cif: cif.value.trim(),
                },
            },
        );

        if (!result.ok) {
            const validationMessage = extractCifError(result.error.details);

            if (validationMessage !== null) {
                fieldError.value = validationMessage;

                return;
            }

            alertErrors.value = [result.message];
            alertRequestId.value = result.meta?.request_id ?? null;
            return;
        }

        mintedToken.value = result.data;
        cif.value = result.data.cif;
    } finally {
        isSubmitting.value = false;
    }
};

const readErrorMessage = async (
    response: Response,
): Promise<{ message: string; requestId: string | null }> => {
    const headerRequestId = response.headers.get('X-Request-Id');

    try {
        const payload: unknown = await response.json();

        if (typeof payload === 'object' && payload !== null) {
            const message =
                'message' in payload && typeof payload.message === 'string'
                    ? payload.message
                    : 'Gagal mengunduh berkas PDF. Silakan coba lagi.';

            const meta =
                'meta' in payload &&
                typeof payload.meta === 'object' &&
                payload.meta !== null
                    ? payload.meta
                    : null;

            const requestId =
                meta !== null &&
                'request_id' in meta &&
                typeof meta.request_id === 'string'
                    ? meta.request_id
                    : headerRequestId;

            return { message, requestId };
        }
    } catch {
        // Fall through to the generic message below.
    }

    return {
        message: 'Gagal mengunduh berkas PDF. Silakan coba lagi.',
        requestId: headerRequestId,
    };
};

const downloadPdf = async (): Promise<void> => {
    if (mintedToken.value === null || isDownloading.value) {
        return;
    }

    const token = mintedToken.value;
    alertErrors.value = [];
    alertRequestId.value = null;
    isDownloading.value = true;

    try {
        const response = await fetch(
            qrTokenPdfRoute({ code: token.code }).url,
            {
                method: 'GET',
                headers: {
                    Accept: 'application/pdf',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            },
        );

        if (!response.ok) {
            const failure = await readErrorMessage(response);

            showErrorToast();
            alertErrors.value = [failure.message];
            alertRequestId.value = failure.requestId;

            return;
        }

        const blob = await response.blob();
        const objectUrl = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = objectUrl;
        link.download = `lembar-qr-nasabah-${token.code}.pdf`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(objectUrl);
    } catch {
        showErrorToast();
        alertErrors.value = [
            'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
        ];
    } finally {
        isDownloading.value = false;
    }
};
</script>

<template>
    <Head title="Buat QR Nasabah" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="space-y-2">
            <p
                class="font-label text-xs font-bold tracking-[0.15em] text-brand-red uppercase"
            >
                Operasional
            </p>
            <h1 class="text-3xl font-bold tracking-tight text-foreground">
                Buat QR Nasabah
            </h1>
            <p class="max-w-2xl text-base text-muted-foreground">
                Masukkan CIF, periksa kode QR, lalu unduh lembar PDF.
            </p>
        </header>

        <QrModeSwitch current="single" />

        <AlertError
            v-if="alertErrors.length > 0"
            :errors="alertErrors"
            :request-id="alertRequestId"
        />

        <div class="grid gap-6 lg:grid-cols-2">
            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Data nasabah</CardTitle>
                    <CardDescription>Masukkan CIF nasabah.</CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        class="space-y-4"
                        :aria-busy="isSubmitting"
                        @submit.prevent="submit"
                    >
                        <div class="grid gap-2">
                            <Label
                                for="cif"
                                class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
                            >
                                NOMOR CIF
                            </Label>
                            <div class="relative">
                                <QrCode
                                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <Input
                                    id="cif"
                                    v-model="cif"
                                    name="cif"
                                    class="pl-10"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    placeholder="001284"
                                    :disabled="isSubmitting"
                                    :aria-invalid="fieldError !== null"
                                    aria-describedby="cif-help cif-error"
                                    maxlength="7"
                                />
                            </div>
                            <InputError
                                id="cif-error"
                                :message="fieldError ?? ''"
                            />
                            <p
                                id="cif-help"
                                class="text-sm text-muted-foreground"
                            >
                                Kode QR tidak memuat CIF dalam bentuk teks
                                terbuka.
                            </p>
                        </div>

                        <Button
                            type="submit"
                            class="min-h-11 w-full"
                            :disabled="isSubmitting"
                            :aria-busy="isSubmitting"
                        >
                            <Spinner v-if="isSubmitting" aria-hidden="true" />
                            Buat QR
                            <ArrowRight
                                v-if="!isSubmitting"
                                aria-hidden="true"
                            />
                        </Button>
                        <p class="sr-only" role="status">
                            {{ isSubmitting ? 'Sedang membuat kode QR.' : '' }}
                        </p>
                    </form>
                </CardContent>
            </Card>

            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Pratinjau QR</CardTitle>
                    <CardDescription>
                        Token acak · tanpa data pribadi
                    </CardDescription>
                    <CardAction v-if="mintedToken !== null">
                        <Badge
                            variant="outline"
                            class="border-[rgba(21,128,61,0.2)] bg-[rgba(21,128,61,0.1)] text-success"
                        >
                            Siap diunduh
                        </Badge>
                    </CardAction>
                </CardHeader>

                <CardContent class="flex flex-1 flex-col">
                    <div
                        v-if="mintedToken === null"
                        class="flex min-h-60 flex-1 flex-col items-center justify-center gap-3 rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <QrCode
                            class="size-10 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Pratinjau QR muncul setelah kode dibuat.
                        </p>
                    </div>
                    <div
                        v-else
                        class="flex min-h-60 flex-1 items-center justify-center rounded-lg bg-[rgba(249,250,251,0.4)] p-6"
                    >
                        <img
                            :src="mintedToken.qr_png_data_url"
                            alt="Pratinjau kode QR nasabah"
                            class="size-60 max-w-full rounded-sm bg-white"
                            width="240"
                            height="240"
                        />
                    </div>
                </CardContent>

                <CardFooter
                    class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-muted-foreground">
                        {{ createdLine ?? 'Belum ada kode QR.' }}
                    </p>
                    <Button
                        type="button"
                        class="min-h-11"
                        :disabled="!canDownload"
                        :aria-busy="isDownloading"
                        @click="downloadPdf"
                    >
                        <Spinner v-if="isDownloading" aria-hidden="true" />
                        <Download v-else aria-hidden="true" />
                        Unduh PDF
                    </Button>
                </CardFooter>
            </Card>
        </div>

        <div
            class="flex items-start gap-3 rounded-lg border-l-4 border-brand-orange bg-[rgba(249,250,251,0.4)] p-4"
        >
            <Activity
                class="mt-0.5 size-5 shrink-0 text-brand-red"
                aria-hidden="true"
            />
            <p class="text-sm text-muted-foreground">
                Pembuatan dan unduhan QR dicatat di log aktivitas. Berkas PDF
                hanya tersedia melalui unduhan terautentikasi.
            </p>
        </div>
    </div>
</template>
