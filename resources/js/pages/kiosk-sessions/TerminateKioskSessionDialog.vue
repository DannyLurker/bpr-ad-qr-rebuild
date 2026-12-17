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
import type { LobbyDeviceSessionData } from '@/types/api';

const props = defineProps<{
    open: boolean;
    session: LobbyDeviceSessionData | null;
    error: string | null;
    isTerminating: boolean;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

const handleOpenChange = (value: boolean): void => {
    if (!value && props.isTerminating) {
        return;
    }

    emit('update:open', value);
};

const handleConfirm = (): void => {
    if (props.isTerminating || props.session === null) {
        return;
    }

    emit('confirm');
};
</script>

<template>
    <Dialog :open="open" @update:open="handleOpenChange">
        <DialogContent class="gap-5 border-border bg-card sm:max-w-md">
            <DialogHeader class="space-y-1.5 text-left">
                <p
                    class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
                >
                    Sesi kios
                </p>
                <DialogTitle
                    class="text-xl font-bold tracking-tight text-foreground"
                >
                    Akhiri sesi perangkat?
                </DialogTitle>
                <DialogDescription
                    class="text-sm leading-relaxed text-muted-foreground"
                >
                    Koneksi perangkat ini akan diputus dan akun kiosnya langsung
                    dapat masuk kembali.
                </DialogDescription>
            </DialogHeader>

            <dl
                v-if="session !== null"
                class="divide-y divide-border border-y border-border text-sm"
            >
                <div class="flex items-baseline justify-between gap-4 py-2.5">
                    <dt class="shrink-0 text-muted-foreground">Perangkat</dt>
                    <dd class="min-w-0 text-right">
                        <span class="block font-semibold text-foreground">
                            {{ session.device_name ?? '-' }}
                        </span>
                        <span
                            v-if="session.device_code"
                            class="block text-xs text-muted-foreground tabular-nums"
                        >
                            {{ session.device_code }}
                        </span>
                    </dd>
                </div>

                <div
                    v-if="session.location"
                    class="flex items-baseline justify-between gap-4 py-2.5"
                >
                    <dt class="shrink-0 text-muted-foreground">Lokasi</dt>
                    <dd class="min-w-0 text-right font-medium text-foreground">
                        {{ session.location }}
                    </dd>
                </div>

                <div class="flex items-baseline justify-between gap-4 py-2.5">
                    <dt class="shrink-0 text-muted-foreground">Alamat IP</dt>
                    <dd class="font-semibold text-foreground tabular-nums">
                        {{ session.ip_address }}
                    </dd>
                </div>
            </dl>

            <p
                class="border-l-2 border-warning pl-3 text-sm leading-relaxed text-muted-foreground"
                role="note"
            >
                <span class="font-semibold text-foreground">Dampak:</span>
                Terminal akan kembali ke layar masuk
            </p>

            <p
                v-if="error !== null"
                class="border-l-2 border-destructive bg-destructive/5 px-3 py-2 text-sm text-destructive"
                role="alert"
            >
                {{ error }}
            </p>

            <DialogFooter class="gap-2 pt-1 sm:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 w-full sm:w-auto"
                    :disabled="isTerminating"
                    @click="handleOpenChange(false)"
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    class="min-h-11 w-full bg-brand-red text-white hover:bg-brand-red/90 sm:w-auto"
                    :disabled="isTerminating || session === null"
                    :aria-busy="isTerminating"
                    @click="handleConfirm"
                >
                    <Spinner v-if="isTerminating" aria-hidden="true" />
                    {{ isTerminating ? 'Mengakhiri…' : 'Akhiri sesi' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
