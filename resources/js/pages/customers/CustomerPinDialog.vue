<script setup lang="ts">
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
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Konfirmasi reset PIN</DialogTitle>
                <DialogDescription>
                    PIN sementara nasabah akan diatur kembali ke CIF. Petugas
                    tidak akan melihat atau memasukkan PIN.
                </DialogDescription>
            </DialogHeader>
            <div class="rounded-lg bg-muted/40 p-4 text-sm">
                <p class="text-muted-foreground">Nasabah</p>
                <p class="mt-1 font-semibold text-foreground">
                    {{ customerName }}
                </p>
                <p class="mt-3 text-muted-foreground">CIF</p>
                <p class="mt-1 font-semibold text-foreground tabular-nums">
                    {{ cif }}
                </p>
            </div>
            <p class="text-sm text-muted-foreground">
                Reset tidak menghentikan sesi kiosk yang sedang berlangsung.
                Perubahan berlaku saat nasabah memulai pemindaian berikutnya.
            </p>
            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11"
                    :disabled="isResetting"
                    @click="emit('update:open', false)"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="min-h-11"
                    :disabled="isResetting"
                    :aria-busy="isResetting"
                    @click="emit('confirm')"
                >
                    <Spinner v-if="isResetting" aria-hidden="true" />
                    Konfirmasi reset
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
