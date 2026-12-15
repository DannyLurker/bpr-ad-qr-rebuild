<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { FileText, Upload, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import AlertError from '@/components/AlertError.vue';
import InputError from '@/components/InputError.vue';
import QrModeSwitch from '@/components/QrModeSwitch.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardAction,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { apiBlobRequest, apiRequest } from '@/lib/apiClient';
import { formatFileSizeId } from '@/lib/formatters';
import { qrGenerator } from '@/routes';
import { bulk as qrGeneratorBulk } from '@/routes/qr-generator';
import type {
    ApiErrorDetails,
    BulkQrPdfRequest,
    BulkQrValidateData,
} from '@/types/api';
import ValidateBulkQrController from '@/actions/App/Http/Controllers/Bff/ValidateBulkQrController';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'QR Nasabah',
                href: qrGenerator(),
            },
            {
                title: 'Impor Massal',
                href: qrGeneratorBulk(),
            },
        ],
    },
});

const MAX_FILE_BYTES = 5 * 1024 * 1024;

const selectedFile = ref<File | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);
const validation = ref<BulkQrValidateData | null>(null);
const fieldError = ref<string | null>(null);
const alertErrors = ref<string[]>([]);
const alertRequestId = ref<string | null>(null);
const isValidating = ref(false);
const isDownloading = ref(false);
const isDragOver = ref(false);

const isBusy = computed(() => isValidating.value || isDownloading.value);

const canValidate = computed(
    () => selectedFile.value !== null && !isBusy.value,
);

const canDownload = computed(
    () =>
        validation.value !== null &&
        validation.value.valid_count > 0 &&
        !isBusy.value,
);

const validCount = computed(() => validation.value?.valid_count ?? 0);
const invalidCount = computed(() => validation.value?.invalid_count ?? 0);
const totalLines = computed(() => validation.value?.total_lines ?? 0);

const formatCount = (value: number): string =>
    new Intl.NumberFormat('id-ID').format(value);

const resultSubtitle = computed(() => {
    if (validation.value === null) {
        return 'Unggah dan validasi berkas .txt untuk melihat hasil.';
    }

    if (validation.value.duplicate_count > 0) {
        return `Format 6 digit diperiksa secara lokal · ${formatCount(validation.value.duplicate_count)} duplikat dilewati`;
    }

    return 'Format 6 digit diperiksa secara lokal';
});

const dropzoneClass = computed(() => [
    'space-y-3 rounded-lg border-2 border-dashed p-6 text-center transition-colors',
    isDragOver.value
        ? 'border-brand-red bg-[rgba(200,0,10,0.04)]'
        : 'border-border bg-[rgba(249,250,251,0.4)]',
]);

const extractFileError = (details: ApiErrorDetails): string | null => {
    if (details === null || Array.isArray(details)) {
        return null;
    }

    const value = details.file;

    if (typeof value === 'string') {
        return value;
    }

    if (Array.isArray(value) && typeof value[0] === 'string') {
        return value[0];
    }

    return null;
};

const resetFileInput = (): void => {
    if (fileInput.value !== null) {
        fileInput.value.value = '';
    }
};

const selectFile = (file: File | undefined): void => {
    if (file === undefined || isBusy.value) {
        return;
    }

    validation.value = null;
    alertErrors.value = [];
    alertRequestId.value = null;

    if (!file.name.toLowerCase().endsWith('.txt')) {
        selectedFile.value = null;
        fieldError.value = 'Berkas harus berformat .txt.';
        resetFileInput();

        return;
    }

    if (file.size > MAX_FILE_BYTES) {
        selectedFile.value = null;
        fieldError.value = 'Ukuran berkas maksimal 5 MB.';
        resetFileInput();

        return;
    }

    fieldError.value = null;
    selectedFile.value = file;
};

const onFileChange = (event: Event): void => {
    const input = event.target as HTMLInputElement;
    selectFile(input.files?.[0]);
};

const onDrop = (event: DragEvent): void => {
    event.preventDefault();
    isDragOver.value = false;
    selectFile(event.dataTransfer?.files[0]);
};

const pickFile = (): void => {
    if (isBusy.value) {
        return;
    }

    fileInput.value?.click();
};

const clearFile = (): void => {
    if (isBusy.value) {
        return;
    }

    selectedFile.value = null;
    validation.value = null;
    fieldError.value = null;
    alertErrors.value = [];
    alertRequestId.value = null;
    resetFileInput();
};

const submit = async (): Promise<void> => {
    if (!canValidate.value || selectedFile.value === null) {
        return;
    }

    fieldError.value = null;
    alertErrors.value = [];
    alertRequestId.value = null;
    isValidating.value = true;

    try {
        const body = new FormData();
        body.append('file', selectedFile.value);

        const endpoint = ValidateBulkQrController();
        const result = await apiRequest<BulkQrValidateData>(
            {
                method: endpoint.method,
                url: endpoint.url,
            },
            { body },
        );

        if (!result.ok) {
            const validationMessage = extractFileError(result.error.details);

            if (validationMessage !== null) {
                fieldError.value = validationMessage;

                return;
            }

            alertErrors.value = [result.message];
            alertRequestId.value = result.meta?.request_id ?? null;

            return;
        }

        validation.value = result.data;
    } finally {
        isValidating.value = false;
    }
};

const downloadPdf = async (): Promise<void> => {
    if (!canDownload.value || validation.value === null) {
        return;
    }

    const payload: BulkQrPdfRequest = {
        cifs: validation.value.valid_cifs,
    };

    alertErrors.value = [];
    alertRequestId.value = null;
    isDownloading.value = true;

    try {
        // The Wayfinder helper for this route arrives with the route in build plan 4.
        const result = await apiBlobRequest(
            { url: '/bff/qr-tokens/bulk/pdf', method: 'post' },
            { body: payload },
        );

        if (!result.ok) {
            alertErrors.value = [result.message];
            alertRequestId.value = result.meta?.request_id ?? null;

            return;
        }

        const objectUrl = URL.createObjectURL(result.blob);
        const link = document.createElement('a');

        link.href = objectUrl;
        link.download = result.fileName ?? 'lembar-qr-nasabah-massal.pdf';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(objectUrl);
    } finally {
        isDownloading.value = false;
    }
};
</script>

<template>
    <Head title="Impor QR Massal" />

    <div class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="space-y-2">
            <p
                class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
            >
                OPERASIONAL / QR NASABAH
            </p>
            <h1 class="text-3xl font-bold tracking-tight text-brand-red">
                Impor QR massal
            </h1>
            <p class="max-w-2xl text-base text-muted-foreground">
                Unggah daftar CIF untuk memvalidasi dan menyiapkan lembar QR
                PDF.
            </p>
        </header>

        <QrModeSwitch current="bulk" />

        <AlertError
            v-if="alertErrors.length > 0"
            :errors="alertErrors"
            :request-id="alertRequestId"
        />

        <div class="grid gap-6 lg:grid-cols-2">
            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Daftar CIF</CardTitle>
                    <CardDescription>
                        Gunakan berkas .txt berisi satu CIF per baris.
                    </CardDescription>
                </CardHeader>

                <CardContent>
                    <form
                        class="space-y-4"
                        :aria-busy="isBusy"
                        @submit.prevent="submit"
                    >
                        <div
                            :class="dropzoneClass"
                            @dragenter.prevent="isDragOver = true"
                            @dragover.prevent="isDragOver = true"
                            @dragleave="isDragOver = false"
                            @drop="onDrop"
                        >
                            <div
                                class="mx-auto flex size-12 items-center justify-center rounded-full bg-card"
                            >
                                <Upload
                                    class="size-5 text-brand-red"
                                    aria-hidden="true"
                                />
                            </div>
                            <p class="font-medium text-foreground">
                                Pilih atau letakkan berkas di sini
                            </p>
                            <p class="text-sm text-muted-foreground">
                                .txt · maksimal 5 MB
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                class="min-h-11 text-brand-red hover:text-brand-red"
                                :disabled="isBusy"
                                @click="pickFile"
                            >
                                Pilih berkas
                            </Button>
                            <input
                                ref="fileInput"
                                id="bulk-cif-file"
                                type="file"
                                accept=".txt"
                                class="hidden"
                                :disabled="isBusy"
                                aria-label="Berkas daftar CIF"
                                aria-describedby="bulk-file-error"
                                @change="onFileChange"
                            />
                        </div>

                        <InputError
                            id="bulk-file-error"
                            :message="fieldError ?? ''"
                        />

                        <div
                            v-if="selectedFile !== null"
                            class="flex items-center justify-between gap-3 rounded-lg border border-border bg-card p-4"
                        >
                            <div class="min-w-0">
                                <p
                                    class="flex items-center gap-2 font-medium text-foreground"
                                >
                                    <FileText
                                        class="size-4 shrink-0 text-muted-foreground"
                                        aria-hidden="true"
                                    />
                                    <span class="truncate">{{
                                        selectedFile.name
                                    }}</span>
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{ formatFileSizeId(selectedFile.size) }}
                                </p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                <Badge
                                    variant="outline"
                                    class="border-[rgba(21,128,61,0.2)] bg-[rgba(21,128,61,0.1)] text-success"
                                >
                                    Siap divalidasi
                                </Badge>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="min-h-11 text-brand-red hover:text-brand-red"
                                    :disabled="isBusy"
                                    @click="clearFile"
                                >
                                    <X aria-hidden="true" />
                                    Hapus
                                </Button>
                            </div>
                        </div>

                        <Button
                            type="submit"
                            class="min-h-11 w-full"
                            :disabled="!canValidate"
                            :aria-busy="isValidating"
                        >
                            <Spinner v-if="isValidating" aria-hidden="true" />
                            Validasi daftar CIF
                        </Button>
                        <p class="sr-only" role="status">
                            {{
                                isValidating
                                    ? 'Sedang memvalidasi daftar CIF.'
                                    : ''
                            }}
                        </p>
                    </form>
                </CardContent>
            </Card>

            <Card class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">Hasil validasi</CardTitle>
                    <CardDescription>
                        {{ resultSubtitle }}
                    </CardDescription>
                    <CardAction>
                        <Badge variant="outline">
                            {{ formatCount(totalLines) }} total
                        </Badge>
                    </CardAction>
                </CardHeader>

                <CardContent class="flex flex-1 flex-col">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="rounded-lg border border-border p-4">
                            <p class="text-sm text-muted-foreground">
                                CIF valid
                            </p>
                            <p
                                class="mt-1 text-2xl font-bold text-success tabular-nums"
                            >
                                {{ formatCount(validCount) }}
                            </p>
                        </div>
                        <div class="rounded-lg border border-border p-4">
                            <p class="text-sm text-muted-foreground">
                                Tidak valid
                            </p>
                            <p
                                class="mt-1 text-2xl font-bold text-brand-red tabular-nums"
                            >
                                {{ formatCount(invalidCount) }}
                            </p>
                        </div>
                    </div>

                    <div
                        v-if="validation === null"
                        class="mt-6 flex min-h-40 flex-1 items-center justify-center rounded-lg bg-[rgba(249,250,251,0.4)] p-6 text-center"
                    >
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Hasil validasi muncul setelah daftar CIF diperiksa.
                        </p>
                    </div>

                    <div
                        v-else
                        class="mt-6 max-h-96 overflow-y-auto rounded-lg border border-border"
                    >
                        <table class="w-full text-sm">
                            <thead>
                                <tr>
                                    <th
                                        scope="col"
                                        class="sticky top-0 bg-brand-red px-3 py-2 text-left font-label text-xs font-bold tracking-[0.15em] text-white uppercase"
                                    >
                                        BARIS
                                    </th>
                                    <th
                                        scope="col"
                                        class="sticky top-0 bg-brand-red px-3 py-2 text-left font-label text-xs font-bold tracking-[0.15em] text-white uppercase"
                                    >
                                        CIF
                                    </th>
                                    <th
                                        scope="col"
                                        class="sticky top-0 bg-brand-red px-3 py-2 text-left font-label text-xs font-bold tracking-[0.15em] text-white uppercase"
                                    >
                                        KETERANGAN
                                    </th>
                                    <th
                                        scope="col"
                                        class="sticky top-0 bg-brand-red px-3 py-2 text-left font-label text-xs font-bold tracking-[0.15em] text-white uppercase"
                                    >
                                        STATUS
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in validation.results"
                                    :key="`${row.line_number}-${row.status}`"
                                    class="border-t border-border"
                                >
                                    <td class="px-3 py-2 tabular-nums">
                                        {{ row.line_number }}
                                    </td>
                                    <td class="px-3 py-2 font-mono break-all">
                                        {{ row.value }}
                                    </td>
                                    <td class="px-3 py-2">
                                        {{ row.reason ?? '' }}
                                    </td>
                                    <td
                                        class="px-3 py-2"
                                        :class="
                                            row.status === 'valid'
                                                ? 'text-success'
                                                : 'text-brand-red'
                                        "
                                    >
                                        {{
                                            row.status === 'valid'
                                                ? 'Valid'
                                                : 'Tidak valid'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-6 space-y-3">
                        <Button
                            type="button"
                            class="min-h-11 w-full"
                            :disabled="!canDownload"
                            :aria-busy="isDownloading"
                            @click="downloadPdf"
                        >
                            <Spinner v-if="isDownloading" aria-hidden="true" />
                            Unduh PDF · {{ formatCount(validCount) }} QR valid
                        </Button>
                        <p class="text-sm text-muted-foreground">
                            CIF tidak valid dikecualikan. Aktivitas impor dan
                            unduhan akan tercatat.
                        </p>
                        <p class="sr-only" role="status">
                            {{
                                isDownloading
                                    ? 'Sedang mengunduh berkas PDF.'
                                    : ''
                            }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
