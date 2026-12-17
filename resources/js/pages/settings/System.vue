<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Activity, Save } from '@lucide/vue';
import { computed, onMounted } from 'vue';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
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
import { useSystemSettings } from '@/composables/useSystemSettings';
import type { SystemSettingField } from '@/composables/useSystemSettings';
import { formatDateId, formatTimeWib } from '@/lib/formatters';
import { edit } from '@/routes/system-settings';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Pengaturan Sistem',
                href: edit(),
            },
        ],
    },
});

type SettingFieldConfig = {
    key: SystemSettingField;
    label: string;
    hint: string;
    min: number;
    max: number;
};

const fields: SettingFieldConfig[] = [
    {
        key: 'max_lobby_devices',
        label: 'Jumlah maksimum perangkat kios',
        hint: 'Jumlah perangkat kios yang boleh terdaftar, dari 1 sampai 100 perangkat.',
        min: 1,
        max: 100,
    },
    {
        key: 'kiosk_idle_timeout_seconds',
        label: 'Batas waktu idle kios (detik)',
        hint: 'Waktu tunggu sebelum sesi kios yang tidak aktif dinyatakan berakhir, dari 30 sampai 3600 detik.',
        min: 30,
        max: 3600,
    },
    {
        key: 'pin_max_failed_attempts',
        label: 'Percobaan PIN gagal maksimum',
        hint: 'Jumlah percobaan PIN gagal sebelum PIN nasabah terkunci, dari 1 sampai 20 kali.',
        min: 1,
        max: 20,
    },
    {
        key: 'pin_lockout_minutes',
        label: 'Durasi kunci PIN (menit)',
        hint: 'Lama waktu PIN nasabah tetap terkunci setelah percobaan gagal maksimum, dari 1 sampai 1440 menit.',
        min: 1,
        max: 1440,
    },
];

const labelClass =
    'font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase';

const {
    settings,
    form,
    fieldErrors,
    pageError,
    pageErrorRequestId,
    successMessage,
    isLoading,
    isSaving,
    load,
    save,
} = useSystemSettings();

const isBusy = computed(() => isLoading.value || isSaving.value);

const pageErrors = computed(() =>
    pageError.value !== null ? [pageError.value] : [],
);

const deviceUsage = computed(() => {
    if (settings.value === null) {
        return null;
    }

    return {
        current: settings.value.current_device_count,
        max: settings.value.max_lobby_devices,
        overLimit:
            settings.value.current_device_count >
            settings.value.max_lobby_devices,
    };
});

const lastUpdatedText = computed(() => {
    if (settings.value?.updated_at == null) {
        return null;
    }

    const when = `${formatDateId(settings.value.updated_at)}, ${formatTimeWib(settings.value.updated_at)}`;

    return settings.value.updated_by_name !== null
        ? `Terakhir diperbarui ${when} oleh ${settings.value.updated_by_name}.`
        : `Terakhir diperbarui ${when}.`;
});

onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Pengaturan Sistem" />

    <h1 class="sr-only">Pengaturan Sistem</h1>

    <div class="flex flex-col gap-6">
        <Heading
            variant="small"
            title="Pengaturan Sistem"
            description="Atur batas perangkat kios, waktu idle sesi, dan kebijakan kunci PIN. Perubahan langsung berlaku untuk semua permintaan berikutnya."
        />

        <Card
            v-if="isLoading && settings === null"
            class="border-border bg-card"
        >
            <CardContent>
                <p class="py-6 text-sm text-muted-foreground" role="status">
                    Memuat pengaturan sistem...
                </p>
            </CardContent>
        </Card>

        <template v-else-if="pageError !== null && settings === null">
            <AlertError :errors="pageErrors" :request-id="pageErrorRequestId" />
            <div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="isBusy"
                    @click="load"
                >
                    Coba Lagi
                </Button>
            </div>
        </template>

        <template v-else>
            <Card v-if="deviceUsage !== null" class="border-border bg-card">
                <CardHeader>
                    <CardTitle class="text-lg">
                        Perangkat kios terdaftar
                    </CardTitle>
                    <CardDescription>
                        Penggunaan batas perangkat kios saat ini.
                    </CardDescription>
                    <CardAction v-if="deviceUsage.overLimit">
                        <Badge
                            variant="outline"
                            class="border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] text-warning"
                        >
                            Melebihi batas
                        </Badge>
                    </CardAction>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-bold tabular-nums">
                        {{ deviceUsage.current }} dari {{ deviceUsage.max }}
                        <span
                            class="text-base font-medium text-muted-foreground"
                        >
                            perangkat
                        </span>
                    </p>
                    <p
                        v-if="deviceUsage.overLimit"
                        class="mt-2 text-sm text-warning"
                    >
                        Jumlah perangkat saat ini melebihi batas yang tersimpan.
                        Perangkat yang ada tetap dapat digunakan, tetapi
                        perangkat baru tidak dapat ditambahkan sampai jumlahnya
                        turun di bawah batas.
                    </p>
                </CardContent>
            </Card>

            <AlertError
                v-if="pageError !== null"
                :errors="pageErrors"
                :request-id="pageErrorRequestId"
            />

            <Card class="border-border bg-card">
                <form @submit.prevent="save">
                    <CardHeader>
                        <CardTitle class="text-lg">Nilai pengaturan</CardTitle>
                        <CardDescription>
                            Berlaku langsung untuk semua perangkat kios dan
                            permintaan berikutnya.
                        </CardDescription>
                    </CardHeader>

                    <CardContent class="space-y-6">
                        <div
                            v-for="field in fields"
                            :key="field.key"
                            class="grid gap-2"
                        >
                            <Label :for="field.key" :class="labelClass">
                                {{ field.label }}
                            </Label>
                            <Input
                                :id="field.key"
                                v-model.number="form[field.key]"
                                class="block min-h-11 w-full tabular-nums"
                                type="number"
                                :min="field.min"
                                :max="field.max"
                                step="1"
                                inputmode="numeric"
                                required
                                :disabled="isBusy"
                                :aria-describedby="`${field.key}-hint ${field.key}-error`"
                                :aria-invalid="
                                    fieldErrors[field.key] !== undefined
                                        ? 'true'
                                        : undefined
                                "
                            />
                            <p
                                :id="`${field.key}-hint`"
                                class="text-sm text-muted-foreground"
                            >
                                {{ field.hint }}
                            </p>
                            <InputError
                                :id="`${field.key}-error`"
                                :message="fieldErrors[field.key] ?? ''"
                            />
                        </div>

                        <p
                            v-if="successMessage !== null"
                            class="rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-3 text-sm font-medium text-success"
                            role="status"
                        >
                            {{ successMessage }}
                        </p>
                    </CardContent>

                    <CardFooter
                        class="flex flex-col gap-3 border-t pt-6 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <p
                            v-if="lastUpdatedText !== null"
                            class="text-sm text-muted-foreground tabular-nums"
                        >
                            {{ lastUpdatedText }}
                        </p>
                        <p v-else class="text-sm text-muted-foreground">
                            Belum pernah diubah.
                        </p>
                        <Button
                            type="submit"
                            class="min-h-11 w-full sm:w-auto"
                            :disabled="isBusy"
                            :aria-busy="isSaving"
                            data-test="save-system-settings-button"
                        >
                            <Spinner v-if="isSaving" aria-hidden="true" />
                            <Save v-else aria-hidden="true" />
                            {{
                                isSaving ? 'Menyimpan...' : 'Simpan Pengaturan'
                            }}
                        </Button>
                    </CardFooter>
                </form>
            </Card>

            <div
                class="flex items-start gap-3 rounded-lg border-l-4 border-brand-orange bg-[rgba(249,250,251,0.4)] p-4"
            >
                <Activity
                    class="mt-0.5 size-5 shrink-0 text-brand-red"
                    aria-hidden="true"
                />
                <p class="text-sm text-muted-foreground">
                    Setiap perubahan pengaturan dicatat di log aktivitas beserta
                    nilai sebelumnya dan nilai baru.
                </p>
            </div>
        </template>
    </div>
</template>
