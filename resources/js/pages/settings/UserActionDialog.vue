<script setup lang="ts">
import { AlertCircle, Trash2, UserRoundX } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { UserSummaryData } from '@/types/api';

const props = defineProps<{
    open: boolean;
    action: 'deactivate' | 'delete' | null;
    user: UserSummaryData | null;
    error: string | null;
    isSubmitting: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

function setOpen(value: boolean): void {
    if (!props.isSubmitting) {
        emit('update:open', value);
    }
}
</script>

<template>
    <Dialog :open="open" @update:open="setOpen">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="space-y-3">
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[rgba(185,28,28,0.08)] text-brand-red"
                    >
                        <Trash2
                            v-if="action === 'delete'"
                            class="size-5"
                            aria-hidden="true"
                        />
                        <UserRoundX v-else class="size-5" aria-hidden="true" />
                    </div>
                    <DialogTitle class="text-lg font-bold text-foreground">
                        {{
                            action === 'delete'
                                ? 'Hapus akun Admin'
                                : 'Nonaktifkan akun Admin'
                        }}
                    </DialogTitle>
                </div>
                <DialogDescription class="text-sm leading-relaxed">
                    {{
                        action === 'delete'
                            ? 'Akun akan dihapus dari daftar aktif. Email tetap tersimpan dan tidak dapat digunakan kembali.'
                            : 'Admin tidak dapat masuk lagi. Sesi aktif akun ini akan dicabut.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="user !== null"
                class="grid gap-1 rounded-lg border border-border bg-muted/40 p-4"
            >
                <p class="font-semibold text-foreground">{{ user.name }}</p>
                <p class="text-sm break-all text-muted-foreground">
                    {{ user.email }}
                </p>
            </div>

            <p
                v-if="error !== null"
                class="text-sm font-medium text-danger"
                role="alert"
            >
                {{ error }}
            </p>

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
                    type="button"
                    class="min-h-11 w-full bg-brand-red text-white hover:bg-brand-red/90 sm:w-auto"
                    :disabled="isSubmitting || user === null"
                    :aria-busy="isSubmitting"
                    @click="emit('confirm')"
                >
                    <Spinner v-if="isSubmitting" aria-hidden="true" />
                    <AlertCircle v-else aria-hidden="true" />
                    {{
                        isSubmitting
                            ? 'Memproses...'
                            : action === 'delete'
                              ? 'Hapus akun'
                              : 'Nonaktifkan akun'
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
