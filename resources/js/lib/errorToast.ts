import { toast } from 'vue-sonner';

export const ERROR_TOAST_MESSAGE =
    'Terjadi kesalahan. Baca petunjuk kesalahan pada layar atau hubungi administrator untuk bantuan lebih lanjut';

export function showErrorToast(): void {
    toast.error(ERROR_TOAST_MESSAGE, { id: 'app-error-toast' });
}
