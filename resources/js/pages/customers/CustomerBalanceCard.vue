<script setup lang="ts">
import {
    AlertCircle,
    CheckCircle2,
    CircleHelp,
    RefreshCw,
    WalletCards,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import { formatDateId, formatRupiah } from '@/lib/formatters';
import type { MasterDataFullData } from '@/types/api';

defineProps<{
    customer: MasterDataFullData | null;
    customerName: string | null;
    isSearching: boolean;
    isRefreshing: boolean;
    isBusy: boolean;
    canViewBalance: boolean;
    showSingleNotFound: boolean;
    bankMessage: string | null;
    accessMessage: string | null;
}>();

const emit = defineEmits<{
    refresh: [];
}>();

const accountBalance = (value: string): string => {
    const amount = Number(value);

    return Number.isFinite(amount)
        ? formatRupiah(amount)
        : 'Saldo tidak tersedia';
};
</script>

<template>
    <Card class="min-w-0 border-border bg-card">
        <CardHeader class="flex flex-row items-start justify-between gap-4">
            <div class="space-y-1.5">
                <CardTitle class="flex items-center gap-2 text-lg">
                    <WalletCards
                        class="size-5 text-brand-red"
                        aria-hidden="true"
                    />
                    {{
                        canViewBalance
                            ? 'Saldo rekening'
                            : 'Pencarian data bank'
                    }}
                </CardTitle>
                <CardDescription>
                    {{
                        canViewBalance
                            ? 'Data diperoleh langsung dari server bank.'
                            : 'Status PIN lokal tetap dapat diperiksa.'
                    }}
                </CardDescription>
            </div>
            <Button
                v-if="canViewBalance"
                type="button"
                variant="outline"
                class="min-h-11 shrink-0"
                :disabled="isBusy"
                :aria-busy="isRefreshing"
                @click="emit('refresh')"
            >
                <Spinner v-if="isRefreshing" aria-hidden="true" />
                <RefreshCw v-else aria-hidden="true" />
                <span class="hidden sm:inline">Muat ulang saldo</span>
                <span class="sm:hidden">Muat ulang</span>
            </Button>
        </CardHeader>
        <CardContent>
            <div
                v-if="isSearching && customer === null"
                class="flex min-h-48 items-center justify-center rounded-lg bg-muted/40 p-6 text-center"
            >
                <div
                    class="flex items-center gap-3 text-sm text-muted-foreground"
                >
                    <Spinner aria-hidden="true" />
                    Memuat data nasabah…
                </div>
            </div>

            <div
                v-else-if="accessMessage"
                class="flex min-h-48 items-center gap-3 rounded-lg border border-[rgba(21,128,61,0.25)] bg-[rgba(21,128,61,0.08)] p-5 text-sm text-foreground"
                role="status"
            >
                <CheckCircle2
                    class="size-5 shrink-0 text-success"
                    aria-hidden="true"
                />
                <div class="space-y-3">
                    <p class="font-medium">{{ accessMessage }}</p>
                    <div v-if="customerName" class="space-y-1">
                        <p
                            class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Nama nasabah
                        </p>
                        <p class="font-semibold text-foreground">
                            {{ customerName }}
                        </p>
                    </div>
                </div>
            </div>

            <div
                v-else-if="showSingleNotFound"
                class="flex min-h-48 flex-col items-center justify-center gap-3 rounded-lg bg-muted/40 p-6 text-center"
                role="status"
            >
                <CircleHelp
                    class="size-8 text-muted-foreground"
                    aria-hidden="true"
                />
                <p class="font-semibold text-foreground">
                    Data nasabah tidak ditemukan.
                </p>
                <p class="max-w-md text-sm text-muted-foreground">
                    Periksa kembali CIF yang dimasukkan, lalu cari lagi.
                </p>
            </div>

            <div
                v-else-if="bankMessage"
                class="rounded-lg border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.08)] p-4"
                role="status"
            >
                <div class="flex items-start gap-3">
                    <AlertCircle
                        class="mt-0.5 size-5 shrink-0 text-warning"
                        aria-hidden="true"
                    />
                    <div class="space-y-1">
                        <p class="font-semibold text-foreground">
                            {{
                                canViewBalance
                                    ? 'Saldo belum tersedia'
                                    : 'Data nasabah belum tersedia'
                            }}
                        </p>
                        <p class="text-sm text-muted-foreground">
                            {{ bankMessage }}
                        </p>
                    </div>
                </div>
            </div>

            <div v-else-if="customer" class="space-y-5">
                <div
                    class="grid gap-4 rounded-lg bg-muted/40 p-4 sm:grid-cols-2"
                >
                    <div>
                        <p
                            class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            CIF
                        </p>
                        <p
                            class="mt-1 font-semibold text-foreground tabular-nums"
                        >
                            {{ customer.cif }}
                        </p>
                    </div>
                    <div>
                        <p
                            class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            Nama nasabah
                        </p>
                        <p class="mt-1 font-semibold text-foreground">
                            {{ customer.nama_cif }}
                        </p>
                    </div>
                </div>

                <div
                    v-if="customer.accounts.length === 0"
                    class="rounded-lg border border-border p-5 text-sm text-muted-foreground"
                    role="status"
                >
                    Data nasabah ditemukan, tetapi tidak ada rekening yang dapat
                    ditampilkan.
                </div>

                <div
                    v-else
                    class="overflow-x-auto rounded-lg border border-border"
                >
                    <table class="w-full min-w-[42rem] text-sm">
                        <caption class="sr-only">
                            Daftar rekening dan saldo nasabah
                        </caption>
                        <thead>
                            <tr>
                                <th
                                    scope="col"
                                    class="bg-brand-red px-4 py-3 text-left font-label text-xs font-bold tracking-[0.12em] text-white uppercase"
                                >
                                    Rekening
                                </th>
                                <th
                                    scope="col"
                                    class="bg-brand-red px-4 py-3 text-left font-label text-xs font-bold tracking-[0.12em] text-white uppercase"
                                >
                                    Produk
                                </th>
                                <th
                                    scope="col"
                                    class="bg-brand-red px-4 py-3 text-left font-label text-xs font-bold tracking-[0.12em] text-white uppercase"
                                >
                                    Unit
                                </th>
                                <th
                                    scope="col"
                                    class="bg-brand-red px-4 py-3 text-left font-label text-xs font-bold tracking-[0.12em] text-white uppercase"
                                >
                                    Tanggal buka
                                </th>
                                <th
                                    scope="col"
                                    class="bg-brand-red px-4 py-3 text-right font-label text-xs font-bold tracking-[0.12em] text-white uppercase"
                                >
                                    Saldo
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(account, index) in customer.accounts"
                                :key="`${account.norek}-${account.kdunit}-${index}`"
                                class="border-t border-border even:bg-muted/30"
                            >
                                <td class="px-4 py-3 font-medium tabular-nums">
                                    {{ account.norek }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ account.produk_label }}
                                </td>
                                <td class="px-4 py-3 tabular-nums">
                                    {{ account.kdunit }}
                                </td>
                                <td class="px-4 py-3 tabular-nums">
                                    {{ formatDateId(account.tanggal_buka) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right font-semibold tabular-nums"
                                >
                                    {{ accountBalance(account.saldo) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-muted-foreground">
                    Saldo hanya ditampilkan dari hasil terbaru server bank dan
                    tidak disimpan di perangkat.
                </p>
            </div>

            <div
                v-else
                class="flex min-h-48 items-center justify-center rounded-lg bg-muted/40 p-6 text-center"
            >
                <p class="max-w-sm text-sm text-muted-foreground">
                    Hasil saldo akan muncul di sini setelah CIF dicari.
                </p>
            </div>
        </CardContent>
    </Card>
</template>
