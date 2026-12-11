import { watch, type Ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { exit as kioskExit } from '@/routes/kiosk';

export function useKioskExitDialog(isOpen: Ref<boolean>) {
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

    return { form, submitExitRequest };
}
