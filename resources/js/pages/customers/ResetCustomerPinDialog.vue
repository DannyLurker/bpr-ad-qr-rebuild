<script setup lang="ts">
import { AlertCircle, KeyRound } from '@lucide/vue';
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

defineProps<{
    open: boolean;
    customerName: string;
    cif: string | null;
    isResetting: boolean;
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
                        <KeyRound class="size-5" aria-hidden="true" />
                    </div>
                    <DialogTitle class="text-lg font-bold text-foreground">
                        Konfirmasi reset PIN
                    </DialogTitle>
                </div>
                <DialogDescription
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    PIN sementara nasabah akan diatur kembali ke CIF. Petugas
                    tidak akan melihat atau memasukkan PIN baru.
                </DialogDescription>
            </DialogHeader>

            <div
                class="grid gap-4 rounded-lg border border-border bg-muted/40 p-4 sm:grid-cols-2"
            >
                <div>
                    <p
                        class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        CIF nasabah
                    </p>
                    <p
                        class="mt-1 font-mono text-base font-semibold text-foreground tabular-nums"
                    >
                        {{ cif }}
                    </p>
                </div>
                <div>
                    <p
                        class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                    >
                        Nama nasabah
                    </p>
                    <p class="mt-1 text-sm font-semibold text-foreground">
                        {{ customerName }}
                    </p>
                </div>
            </div>

            <div
                class="flex items-start gap-3 rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] p-3.5 text-sm"
                role="note"
            >
                <AlertCircle
                    class="mt-0.5 size-4 shrink-0 text-warning"
                    aria-hidden="true"
                />
                <p class="leading-relaxed text-foreground">
                    Sesi kiosk yang sedang berjalan tidak akan terputus. PIN
                    sementara berlaku pada pemindaian QR berikutnya dan nasabah
                    wajib membuat PIN baru.
                </p>
            </div>

            <DialogFooter class="gap-2 sm:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 w-full sm:w-auto"
                    :disabled="isResetting"
                    @click="emit('update:open', false)"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="min-h-11 w-full bg-brand-red text-white hover:bg-brand-red/90 sm:w-auto"
                    :disabled="isResetting"
                    :aria-busy="isResetting"
                    @click="emit('confirm')"
                >
                    <Spinner v-if="isResetting" aria-hidden="true" />
                    <KeyRound v-else aria-hidden="true" />
                    Konfirmasi reset
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
