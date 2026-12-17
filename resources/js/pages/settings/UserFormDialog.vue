<script setup lang="ts">
import { Eye, EyeOff, KeyRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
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

export interface UserFormValues {
    name: string;
    email: string;
    password: string;
    is_active: boolean;
}

const props = defineProps<{
    open: boolean;
    mode: 'create' | 'edit';
    form: UserFormValues;
    errors: Record<string, string>;
    error: string | null;
    isSubmitting: boolean;
    isPasswordVisible: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    submit: [];
    generatePassword: [];
    togglePasswordVisibility: [];
}>();

const labelClass =
    'font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase';

function setOpen(value: boolean): void {
    if (!props.isSubmitting) {
        emit('update:open', value);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle class="text-lg font-bold text-foreground">
                    {{ mode === 'create' ? 'Tambah Admin' : 'Ubah Admin' }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        mode === 'create'
                            ? 'Admin baru wajib mengganti kata sandi sementara saat masuk pertama kali.'
                            : 'Perbarui nama, email, dan status akun Admin.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <p
                v-if="error !== null"
                class="rounded-lg border border-[rgba(185,28,28,0.25)] bg-[rgba(185,28,28,0.08)] p-3 text-sm font-medium text-danger"
                role="alert"
            >
                {{ error }}
            </p>

            <form class="space-y-5" @submit.prevent="emit('submit')">
                <div class="grid gap-2">
                    <Label for="user-form-name" :class="labelClass">Nama</Label>
                    <Input
                        id="user-form-name"
                        v-model="form.name"
                        class="min-h-11"
                        type="text"
                        maxlength="255"
                        autocomplete="off"
                        required
                        :disabled="isSubmitting"
                        :aria-invalid="
                            errors.name !== undefined ? 'true' : undefined
                        "
                        aria-describedby="user-form-name-error"
                    />
                    <InputError
                        id="user-form-name-error"
                        :message="errors.name"
                    />
                </div>

                <div class="grid gap-2">
                    <Label for="user-form-email" :class="labelClass"
                        >Email</Label
                    >
                    <Input
                        id="user-form-email"
                        v-model="form.email"
                        class="min-h-11"
                        type="email"
                        maxlength="255"
                        autocomplete="off"
                        required
                        :disabled="isSubmitting"
                        :aria-invalid="
                            errors.email !== undefined ? 'true' : undefined
                        "
                        aria-describedby="user-form-email-error"
                    />
                    <InputError
                        id="user-form-email-error"
                        :message="errors.email"
                    />
                </div>

                <div v-if="mode === 'create'" class="grid gap-2">
                    <Label for="user-form-password" :class="labelClass">
                        Kata sandi sementara
                    </Label>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Input
                            id="user-form-password"
                            v-model="form.password"
                            class="min-h-11 min-w-0 flex-1"
                            :type="isPasswordVisible ? 'text' : 'password'"
                            autocomplete="new-password"
                            required
                            :disabled="isSubmitting"
                            :aria-invalid="
                                errors.password !== undefined
                                    ? 'true'
                                    : undefined
                            "
                            aria-describedby="user-form-password-hint user-form-password-error"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            class="min-h-11 shrink-0"
                            :disabled="isSubmitting"
                            @click="emit('togglePasswordVisibility')"
                        >
                            <EyeOff
                                v-if="isPasswordVisible"
                                aria-hidden="true"
                            />
                            <Eye v-else aria-hidden="true" />
                            <span class="sr-only">
                                {{
                                    isPasswordVisible
                                        ? 'Sembunyikan kata sandi'
                                        : 'Tampilkan kata sandi'
                                }}
                            </span>
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11 w-fit px-2"
                        :disabled="isSubmitting"
                        @click="emit('generatePassword')"
                    >
                        <KeyRound aria-hidden="true" />
                        Buat kata sandi acak
                    </Button>
                    <p
                        id="user-form-password-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Bagikan kata sandi ini secara langsung kepada Admin.
                        Kata sandi tidak akan ditampilkan lagi setelah disimpan.
                    </p>
                    <InputError
                        id="user-form-password-error"
                        :message="errors.password"
                    />
                </div>

                <div class="flex items-center gap-3">
                    <Checkbox
                        id="user-form-active"
                        v-model="form.is_active"
                        :disabled="isSubmitting"
                    />
                    <Label
                        for="user-form-active"
                        class="min-h-11 content-center"
                    >
                        Akun aktif
                    </Label>
                </div>
                <InputError :message="errors.is_active" />

                <DialogFooter class="gap-2 sm:justify-end">
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 w-full sm:w-auto"
                        :disabled="isSubmitting"
                        @click="setOpen(false)"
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
                                : mode === 'create'
                                  ? 'Tambah Admin'
                                  : 'Simpan Perubahan'
                        }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
