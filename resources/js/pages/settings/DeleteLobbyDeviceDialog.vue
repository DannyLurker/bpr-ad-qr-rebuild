<script setup lang="ts">
import { AlertCircle, Trash2 } from '@lucide/vue';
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
import type { LobbyDeviceData } from '@/types/api';

defineProps<{
    open: boolean;
    device: LobbyDeviceData | null;
    error: string | null;
    isDeleting: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <DialogHeader class="space-y-3">
                <div class="flex items-center gap-3">
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-[rgba(185,28,28,0.08)] text-brand-red"
                    >
                        <Trash2 class="size-5" aria-hidden="true" />
                    </div>
                    <DialogTitle class="text-lg font-bold text-foreground">
                        Hapus perangkat kios
                    </DialogTitle>
                </div>
                <DialogDescription
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    Perangkat dan akun login kiosnya akan dihapus dari daftar
                    aktif. Kode perangkat dan email tetap tersimpan untuk
                    keperluan audit dan tidak dapat dipakai ulang.
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="device !== null"
                class="grid gap-4 rounded-lg border border-border bg-muted/40 p-4 sm:grid-cols-2"
            >
                <div>
                    <p
                        class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Kode perangkat
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-semibold text-foreground tabular-nums"
                    >
                        {{ device.device_code }}
                    </p>
                </div>
                <div>
                    <p
                        class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Nama perangkat
                    </p>
                    <p class="mt-1 text-sm font-semibold text-foreground">
                        {{ device.device_name }}
                    </p>
                </div>
            </div>

            <div
                v-if="device?.has_active_session"
                class="flex items-start gap-3 rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] p-3.5 text-sm"
                role="note"
            >
                <AlertCircle
                    class="mt-0.5 size-4 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <p class="leading-relaxed text-foreground">
                    Perangkat ini memiliki sesi kios yang sedang berjalan. Sesi
                    akan dihentikan dan terminal kembali ke layar masuk.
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
                    :disabled="isDeleting"
                    @click="emit('update:open', false)"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="min-h-11 w-full bg-brand-red text-white hover:bg-brand-red/90 sm:w-auto"
                    :disabled="isDeleting"
                    :aria-busy="isDeleting"
                    @click="emit('confirm')"
                >
                    <Spinner v-if="isDeleting" aria-hidden="true" />
                    Hapus perangkat
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
