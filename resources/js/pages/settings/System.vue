<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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

const {
    settings,
    form,
    fieldErrors,
    pageError,
    successMessage,
    isLoading,
    isSaving,
    load,
    save,
} = useSystemSettings();

const isBusy = computed(() => isLoading.value || isSaving.value);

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

    <div class="flex flex-col space-y-6">
        <Heading
            variant="small"
            title="Pengaturan Sistem"
            description="Atur batas perangkat kios, waktu idle sesi, dan kebijakan kunci PIN. Perubahan langsung berlaku untuk semua permintaan berikutnya."
        />

        <p
            v-if="isLoading && settings === null"
            class="text-sm text-muted-foreground"
            role="status"
        >
            Memuat pengaturan sistem...
        </p>

        <div
            v-else-if="pageError !== null && settings === null"
            class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-4"
            role="alert"
        >
            <p class="text-sm font-medium text-danger">{{ pageError }}</p>
            <Button
                type="button"
                variant="outline"
                class="mt-3 min-h-11"
                :disabled="isBusy"
                @click="load"
            >
                Coba Lagi
            </Button>
        </div>

        <template v-else>
            <div
                v-if="deviceUsage !== null"
                class="rounded-lg border bg-card p-4"
            >
                <p class="text-sm text-muted-foreground">
                    Perangkat kios terdaftar
                </p>
                <p class="mt-1 text-base font-medium tabular-nums">
                    {{ deviceUsage.current }} dari
                    {{ deviceUsage.max }} perangkat
                </p>
                <p
                    v-if="deviceUsage.overLimit"
                    class="mt-2 text-sm text-warning"
                >
                    Jumlah perangkat saat ini melebihi batas yang tersimpan.
                    Perangkat yang ada tetap dapat digunakan, tetapi perangkat
                    baru tidak dapat ditambahkan sampai jumlahnya turun di bawah
                    batas.
                </p>
            </div>

            <p
                v-if="pageError !== null"
                class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-4 text-sm font-medium text-danger"
                role="alert"
            >
                {{ pageError }}
            </p>

            <form class="space-y-6" @submit.prevent="save">
                <div
                    v-for="field in fields"
                    :key="field.key"
                    class="grid gap-2"
                >
                    <Label :for="field.key">{{ field.label }}</Label>
                    <Input
                        :id="field.key"
                        v-model.number="form[field.key]"
                        class="mt-1 block min-h-11 w-full tabular-nums"
                        type="number"
                        :min="field.min"
                        :max="field.max"
                        step="1"
                        inputmode="numeric"
                        required
                        :disabled="isBusy"
                        :aria-describedby="`${field.key}-hint`"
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
                        class="mt-1"
                        :message="fieldErrors[field.key]"
                    />
                </div>

                <p
                    v-if="successMessage !== null"
                    class="text-sm font-medium text-success"
                    role="status"
                >
                    {{ successMessage }}
                </p>

                <p
                    v-if="lastUpdatedText !== null"
                    class="text-sm text-muted-foreground tabular-nums"
                >
                    {{ lastUpdatedText }}
                </p>

                <div class="flex items-center gap-4">
                    <Button
                        type="submit"
                        class="min-h-11"
                        :disabled="isBusy"
                        data-test="save-system-settings-button"
                    >
                        {{ isSaving ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                    </Button>
                </div>
            </form>
        </template>
    </div>
</template>
