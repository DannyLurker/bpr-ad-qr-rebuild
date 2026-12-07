<script setup lang="ts">
import ForcePasswordChangeController from '@/actions/App/Http/Controllers/Auth/ForcePasswordChangeController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import Alert from '@/components/ui/alert/Alert.vue';
import AlertDescription from '@/components/ui/alert/AlertDescription.vue';
import AlertTitle from '@/components/ui/alert/AlertTitle.vue';
import Button from '@/components/ui/button/Button.vue';
import Label from '@/components/ui/label/Label.vue';
import Spinner from '@/components/ui/spinner/Spinner.vue';
import { logout } from '@/routes';
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { LogOut, ShieldAlert } from '@lucide/vue';

defineOptions({
    layout: {
        title: 'Ganti Kata Sandi Wajib',
        description:
            'Demi keamanan akun, Anda wajib mengganti kata sandi sementara sebelum melanjutkan.',
    },
});

const props = defineProps<{
    passwordRules: string;
}>();

const handleLogout = (): void => {
    router.flushAll();
};
</script>

<template>
    <Head title="Ganti Kata Sandi Wajib" />

    <div class="flex flex-col gap-6">
        <Alert>
            <ShieldAlert aria-hidden="true" />
            <AlertTitle>Pembaruan Kata Sandi Diperlukan</AlertTitle>
            <AlertDescription>
                Buat kata sandi baru yang kuat dan berbeda dari kata sandi
                sementara Anda saat ini.
            </AlertDescription>
        </Alert>

        <Form
            v-bind="ForcePasswordChangeController.update.form()"
            reset-on-error
            :reset-on-success="['password', 'password_confirmation']"
            v-slot="{ errors, processing }"
            class="flex flex-col gap-5"
        >
            <div class="grid gap-2">
                <Label for="password">Kata Sandi Baru</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="new-password"
                    :passwordrules="props.passwordRules"
                    placeholder="Masukkan kata sandi baru"
                    :aria-invalid="Boolean(errors.password)"
                    aria-describedby="password-error"
                />
                <InputError id="password-error" :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation"
                    >Konfirmasi Kata Sandi Baru</Label
                >
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    :tabindex="2"
                    autocomplete="new-password"
                    :passwordrules="props.passwordRules"
                    placeholder="Ulangi kata sandi baru"
                    :aria-invalid="Boolean(errors.password_confirmation)"
                    aria-describedby="password-confirmation-error"
                />
                <InputError
                    id="password-confirmation-error"
                    :message="errors.password_confirmation"
                />
            </div>

            <Button
                type="submit"
                class="min-h-11 w-full"
                :tabindex="3"
                :disabled="processing"
                data-test="force-password-change-button"
            >
                <Spinner v-if="processing" />
                Simpan Kata Sandi Baru
            </Button>
        </Form>

        <div class="flex justify-center">
            <Link
                :href="logout()"
                method="post"
                as="button"
                @click="handleLogout"
                class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-md px-3 text-sm text-muted-foreground underline underline-offset-4 transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                data-test="force-password-change-logout-button"
            >
                <LogOut class="size-4" aria-hidden="true" />
                Keluar dari akun ini
            </Link>
        </div>
    </div>
</template>
