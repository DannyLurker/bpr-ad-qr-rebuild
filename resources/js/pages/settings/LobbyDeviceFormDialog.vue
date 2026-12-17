<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import InputError from '@/components/InputError.vue';

export interface LobbyDeviceFormValues {
    device_code: string;
    device_name: string;
    location: string;
    printer_ip: string;
    is_active: boolean;
    email?: string;
    password?: string;
}

const props = defineProps<{
    open: boolean;
    mode: 'create' | 'edit';
    form: LobbyDeviceFormValues;
    errors: Record<string, string>;
    capacityError: string | null;
    mutationError: string | null;
    isSubmitting: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    submit: [];
}>();

const isCreate = props.mode === 'create';

const labelClass =
    'font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="text-lg font-bold text-foreground">
                    {{
                        isCreate
                            ? 'Tambah Perangkat Kios'
                            : 'Ubah Perangkat Kios'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        isCreate
                            ? 'Buat perangkat kios beserta akun login kiosnya. Kata sandi sementara wajib diganti saat pertama kali masuk.'
                            : 'Perubahan nama dan status aktif tersinkron ke akun login kios.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="capacityError !== null"
                class="rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] p-3 text-sm font-medium text-warning"
                role="alert"
            >
                {{ capacityError }}
            </p>
            <p
                v-else-if="mutationError !== null"
                class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-3 text-sm font-medium text-danger"
                role="alert"
            >
                {{ mutationError }}
            </p>

            <form class="space-y-5" @submit.prevent="emit('submit')">
                <div class="grid gap-2">
                    <Label for="device_code" :class="labelClass"
                        >Kode perangkat</Label
                    >
                    <Input
                        id="device_code"
                        v-model="form.device_code"
                        class="min-h-11 uppercase tabular-nums"
                        type="text"
                        maxlength="50"
                        required
                        autocomplete="off"
                        placeholder="LOBBY-01"
                        :disabled="isSubmitting"
                        aria-describedby="device_code-hint"
                        :aria-invalid="
                            errors.device_code !== undefined
                                ? 'true'
                                : undefined
                        "
                    />
                    <p
                        id="device_code-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Huruf, angka, tanda hubung, atau garis bawah. Otomatis
                        huruf besar.
                    </p>
                    <InputError class="mt-1" :message="errors.device_code" />
                </div>

                <div class="grid gap-2">
                    <Label for="device_name" :class="labelClass"
                        >Nama perangkat</Label
                    >
                    <Input
                        id="device_name"
                        v-model="form.device_name"
                        class="min-h-11"
                        type="text"
                        maxlength="150"
                        required
                        autocomplete="off"
                        placeholder="Kios Lobi Utama"
                        :disabled="isSubmitting"
                        :aria-invalid="
                            errors.device_name !== undefined
                                ? 'true'
                                : undefined
                        "
                    />
                    <InputError class="mt-1" :message="errors.device_name" />
                </div>

                <div class="grid gap-2">
                    <Label for="location" :class="labelClass"
                        >Lokasi (opsional)</Label
                    >
                    <Input
                        id="location"
                        v-model="form.location"
                        class="min-h-11"
                        type="text"
                        maxlength="150"
                        autocomplete="off"
                        placeholder="Lobi Utama"
                        :disabled="isSubmitting"
                        :aria-invalid="
                            errors.location !== undefined ? 'true' : undefined
                        "
                    />
                    <InputError class="mt-1" :message="errors.location" />
                </div>

                <div class="grid gap-2">
                    <Label for="printer_ip" :class="labelClass"
                        >IP printer (opsional)</Label
                    >
                    <Input
                        id="printer_ip"
                        v-model="form.printer_ip"
                        class="min-h-11 tabular-nums"
                        type="text"
                        inputmode="decimal"
                        autocomplete="off"
                        placeholder="192.168.1.50"
                        :disabled="isSubmitting"
                        aria-describedby="printer_ip-hint"
                        :aria-invalid="
                            errors.printer_ip !== undefined ? 'true' : undefined
                        "
                    />
                    <p
                        id="printer_ip-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Alamat IPv4 atau IPv6 printer thermal. Kosongkan jika
                        belum ditentukan.
                    </p>
                    <InputError class="mt-1" :message="errors.printer_ip" />
                </div>

                <div v-if="isCreate" class="grid gap-2">
                    <Label for="email" :class="labelClass"
                        >Email akun kios</Label
                    >
                    <Input
                        id="email"
                        v-model="form.email"
                        class="min-h-11"
                        type="email"
                        maxlength="255"
                        required
                        autocomplete="off"
                        placeholder="lobby-01@bprad.local"
                        :disabled="isSubmitting"
                        :aria-invalid="
                            errors.email !== undefined ? 'true' : undefined
                        "
                    />
                    <InputError class="mt-1" :message="errors.email" />
                </div>

                <div v-if="isCreate" class="grid gap-2">
                    <Label for="password" :class="labelClass"
                        >Kata sandi sementara</Label
                    >
                    <Input
                        id="password"
                        v-model="form.password"
                        class="min-h-11"
                        type="password"
                        required
                        autocomplete="new-password"
                        :disabled="isSubmitting"
                        aria-describedby="password-hint"
                        :aria-invalid="
                            errors.password !== undefined ? 'true' : undefined
                        "
                    />
                    <p id="password-hint" class="text-sm text-muted-foreground">
                        Akun kios wajib mengganti kata sandi ini saat pertama
                        kali masuk.
                    </p>
                    <InputError class="mt-1" :message="errors.password" />
                </div>

                <div class="flex items-center gap-3">
                    <Checkbox
                        id="is_active"
                        v-model="form.is_active"
                        :disabled="isSubmitting"
                    />
                    <Label for="is_active" class="min-h-11 content-center">
                        Perangkat aktif
                    </Label>
                </div>
                <p v-if="!isCreate" class="text-sm text-muted-foreground">
                    Menonaktifkan perangkat akan menghentikan sesi kios yang
                    sedang berjalan dan mengunci akunnya.
                </p>
                <InputError class="mt-1" :message="errors.is_active" />

                <DialogFooter class="gap-2 sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 w-full sm:w-auto"
                        :disabled="isSubmitting"
                        @click="emit('update:open', false)"
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        class="min-h-11 w-full sm:w-auto"
                        :disabled="isSubmitting"
                        :aria-busy="isSubmitting"
                    >
                        <Spinner v-if="isSubmitting" aria-hidden="true" />
                        {{
                            isSubmitting
                                ? 'Menyimpan...'
                                : isCreate
                                  ? 'Tambah Perangkat'
                                  : 'Simpan Perubahan'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
