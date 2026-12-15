<script setup lang="ts">
import { ArrowDownLeft, ArrowUpRight } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { TransactionChoice } from '@/composables/useKioskReceiptGenerator';

defineProps<{
    isLoading: boolean;
}>();

const emit = defineEmits<{
    select: [choice: TransactionChoice];
}>();

const open = defineModel<boolean>({ required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Pilih Jenis Transaksi</DialogTitle>
                <DialogDescription>
                    Pilih layanan transaksi yang ingin Anda lakukan.
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-3 pt-2">
                <button
                    type="button"
                    class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-[rgba(249,250,251,0.5)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isLoading"
                    @click="emit('select', 'deposit')"
                >
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg border-2 text-success"
                    >
                        <ArrowDownLeft class="size-5" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="font-bold text-foreground">Setor</p>
                        <p class="text-xs text-muted-foreground">
                            Buat slip setoran tunai ke rekening
                        </p>
                    </div>
                </button>

                <button
                    type="button"
                    class="flex min-h-14 items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-left transition hover:border-primary hover:bg-[rgba(249,250,251,0.5)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="isLoading"
                    @click="emit('select', 'withdrawal')"
                >
                    <div
                        class="flex size-10 shrink-0 items-center justify-center rounded-lg border-2 text-primary"
                    >
                        <ArrowUpRight class="size-5" aria-hidden="true" />
                    </div>
                    <div>
                        <p class="font-bold text-foreground">Penarikan</p>
                        <p class="text-xs text-muted-foreground">
                            Buat slip penarikan tunai dari rekening
                        </p>
                    </div>
                </button>
            </div>
        </DialogContent>
    </Dialog>
</template>
