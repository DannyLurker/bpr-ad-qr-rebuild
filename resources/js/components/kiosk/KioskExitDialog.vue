<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { exit as kioskExit } from '@/routes/kiosk';

const isOpen = defineModel<boolean>('open', { default: false });

const form = useForm({
    email: '',
    password: '',
});

const submitExitRequest = (): void => {
    form.post(kioskExit.url(), {
        preserveScroll: true,
        onFinish: () => form.reset('password'),
    });
};

watch(isOpen, (open) => {
    if (!open) {
        form.reset();
        form.clearErrors();
    }
});
</script>

<template>
    <Dialog :open="isOpen" @update:open="isOpen = $event">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <div
                    class="mb-2 flex size-12 items-center justify-center rounded-lg border border-border bg-accent text-accent-foreground"
                    aria-hidden="true"
                >
                    <KeyRound class="size-6" />
                </div>
                <DialogTitle>Keluar dari Kios</DialogTitle>
                <DialogDescription>
                    Masukkan kredensial Admin atau Super Admin untuk mengakhiri
                    sesi terminal ini.
                </DialogDescription>
            </DialogHeader>

            <form class="space-y-5" @submit.prevent="submitExitRequest">
                <div class="space-y-2">
                    <Label for="kiosk-exit-email">Email petugas</Label>
                    <Input
                        id="kiosk-exit-email"
                        v-model="form.email"
                        type="email"
                        name="email"
                        autocomplete="username"
                        inputmode="email"
                        required
                        :aria-invalid="Boolean(form.errors.email)"
                        :aria-describedby="
                            form.errors.email
                                ? 'kiosk-exit-email-error'
                                : undefined
                        "
                        :disabled="form.processing"
                    />
                    <InputError
                        id="kiosk-exit-email-error"
                        :message="form.errors.email"
                        role="alert"
                    />
                </div>

                <div class="space-y-2">
                    <Label for="kiosk-exit-password">Kata sandi</Label>
                    <Input
                        id="kiosk-exit-password"
                        v-model="form.password"
                        type="password"
                        name="password"
                        autocomplete="current-password"
                        required
                        :aria-invalid="Boolean(form.errors.password)"
                        :aria-describedby="
                            form.errors.password
                                ? 'kiosk-exit-password-error'
                                : undefined
                        "
                        :disabled="form.processing"
                    />
                    <InputError
                        id="kiosk-exit-password-error"
                        :message="form.errors.password"
                        role="alert"
                    />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-14 min-w-14"
                        :disabled="form.processing"
                        @click="isOpen = false"
                    >
                        Batal
                    </Button>
                    <Button
                        type="submit"
                        class="min-h-14 min-w-14 gap-2"
                        :disabled="form.processing"
                    >
                        <Spinner v-if="form.processing" aria-hidden="true" />
                        {{ form.processing ? 'Memeriksa…' : 'Akhiri Sesi' }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
