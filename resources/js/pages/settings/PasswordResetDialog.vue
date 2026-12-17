<script setup lang="ts">
import { AlertCircle, Eye, EyeOff, KeyRound } from '@lucide/vue';
import { Button } from '@/components/ui/button';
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

const props = defineProps<{
    open: boolean;
    name: string | null;
    email: string | null;
    hasActiveSession: boolean;
    password: string;
    passwordError: string | null;
    error: string | null;
    isSubmitting: boolean;
    isPasswordVisible: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    'update:password': [value: string];
    generatePassword: [];
    togglePasswordVisibility: [];
    submit: [];
}>();

function setOpen(value: boolean): void {
    if (!props.isSubmitting) {
        emit('update:open', value);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-md">
            <DialogHeader>
                <DialogTitle class="text-lg font-bold text-foreground">
                    Reset kata sandi
                </DialogTitle>
                <DialogDescription>
                    Pengguna harus mengganti kata sandi sementara saat masuk
                    berikutnya.
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="name !== null || email !== null"
                class="grid gap-1 rounded-lg border border-border bg-muted/40 p-4"
            >
                <p v-if="name !== null" class="font-semibold text-foreground">
                    {{ name }}
                </p>
                <p
                    v-if="email !== null"
                    class="text-sm break-all text-muted-foreground"
                >
                    {{ email }}
                </p>
            </div>

            <div
                v-if="hasActiveSession"
                class="flex items-start gap-3 rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] p-3.5 text-sm"
                role="note"
            >
                <AlertCircle
                    class="mt-0.5 size-4 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <p class="leading-relaxed text-foreground">
                    Perangkat memiliki sesi kios aktif. Reset ini akan
                    menghentikan sesi dan mengembalikan terminal ke layar masuk.
                </p>
            </div>

            <p
                v-if="error !== null"
                class="text-sm font-medium text-danger"
                role="alert"
            >
                {{ error }}
            </p>

            <form class="grid gap-3" @submit.prevent="emit('submit')">
                <Label for="reset-password-value">Kata sandi sementara</Label>
                <div class="flex gap-2">
                    <Input
                        id="reset-password-value"
                        :model-value="password"
                        class="min-h-11 min-w-0 flex-1"
                        :type="isPasswordVisible ? 'text' : 'password'"
                        autocomplete="new-password"
                        required
                        :disabled="isSubmitting"
                        :aria-invalid="
                            passwordError !== null ? 'true' : undefined
                        "
                        aria-describedby="reset-password-hint reset-password-error"
                        @update:model-value="
                            emit('update:password', String($event))
                        "
                    />
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 shrink-0"
                        :disabled="isSubmitting"
                        @click="emit('togglePasswordVisibility')"
                    >
                        <EyeOff v-if="isPasswordVisible" aria-hidden="true" />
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
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11 w-fit rounded-md border px-2 shadow-xs"
                        :disabled="isSubmitting"
                        @click="emit('generatePassword')"
                    >
                        <KeyRound aria-hidden="true" />
                        Buat kata sandi acak
                    </Button>
                    <p
                        id="reset-password-hint"
                        class="text-sm text-muted-foreground"
                    >
                        Sampaikan kata sandi ini langsung kepada pengguna.
                    </p>
                </div>
                <p
                    v-if="passwordError !== null"
                    id="reset-password-error"
                    class="text-sm text-danger"
                    role="alert"
                >
                    {{ passwordError }}
                </p>
                <span v-else id="reset-password-error" class="sr-only" />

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
                        class="min-h-11 w-full bg-brand-red text-white hover:bg-brand-red/90 sm:w-auto"
                        :disabled="isSubmitting || password.length === 0"
                        :aria-busy="isSubmitting"
                    >
                        <Spinner v-if="isSubmitting" aria-hidden="true" />
                        <KeyRound v-else aria-hidden="true" />
                        {{ isSubmitting ? 'Menyimpan...' : 'Reset kata sandi' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
