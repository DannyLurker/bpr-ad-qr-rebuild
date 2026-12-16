<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useCustomerBalancePinLookup } from '@/composables/useCustomerBalancePinLookup';
import { customerLookup } from '@/routes';
import CustomerBalanceCard from './CustomerBalanceCard.vue';
import CustomerPinCard from './CustomerPinCard.vue';
import ResetCustomerPinDialog from './ResetCustomerPinDialog.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Saldo & PIN',
                href: customerLookup(),
            },
        ],
    },
});

const {
    cifInput,
    submittedCif,
    customer,
    pinStatus,
    pinFailure,
    fieldError,
    pageError,
    resetMessage,
    isSearching,
    isRefreshingBalance,
    isResettingPin,
    isResetDialogOpen,
    isBusy,
    customerName,
    canResetPin,
    showSingleNotFound,
    bankMessage,
    bankAccessMessage,
    isSuperAdmin,
    clearFieldError,
    search,
    refreshBalance,
    openResetDialog,
    resetPin,
} = useCustomerBalancePinLookup();
</script>

<template>
    <Head title="Saldo & PIN" />

    <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
        <header class="space-y-2">
            <p
                class="font-label text-xs font-bold tracking-[0.15em] text-muted-foreground uppercase"
            >
                LAYANAN NASABAH
            </p>
            <h1 class="text-3xl font-bold tracking-tight text-brand-red">
                Saldo & PIN
            </h1>
            <p class="max-w-2xl text-base text-muted-foreground">
                {{
                    isSuperAdmin
                        ? 'Cari CIF untuk melihat saldo rekening dan status PIN kiosk. Setiap pencarian saldo tercatat dalam audit.'
                        : 'Cari CIF untuk melihat nama dan status PIN kiosk. Informasi rekening dan saldo hanya dapat dilihat oleh Super Admin.'
                }}
            </p>
        </header>

        <Card class="border-border bg-card">
            <CardHeader>
                <CardTitle class="flex items-center gap-2 text-lg">
                    <Search class="size-5 text-brand-red" aria-hidden="true" />
                    Cari nasabah
                </CardTitle>
                <CardDescription>
                    Masukkan CIF yang terdiri dari enam digit angka.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    class="flex flex-col gap-3 sm:flex-row sm:items-end"
                    :aria-busy="isSearching"
                    @submit.prevent="search"
                >
                    <div class="w-full space-y-2 sm:max-w-sm">
                        <Label
                            for="customer-cif"
                            class="font-label text-xs font-bold tracking-[0.12em] text-muted-foreground uppercase"
                        >
                            CIF nasabah
                        </Label>
                        <Input
                            id="customer-cif"
                            v-model="cifInput"
                            inputmode="numeric"
                            autocomplete="off"
                            maxlength="6"
                            placeholder="Enam digit CIF"
                            :aria-invalid="fieldError !== null"
                            aria-describedby="cif-hint cif-error"
                            :disabled="isBusy"
                            @input="clearFieldError"
                        />
                        <p id="cif-hint" class="text-sm text-muted-foreground">
                            Angka nol di awal CIF tetap digunakan.
                        </p>
                        <p
                            v-if="fieldError"
                            id="cif-error"
                            class="text-sm text-destructive"
                            role="alert"
                        >
                            {{ fieldError }}
                        </p>
                    </div>
                    <Button
                        type="submit"
                        class="mb-7.5 min-h-11 w-full sm:w-auto"
                        :disabled="isBusy"
                        :aria-busy="isSearching"
                    >
                        <Spinner v-if="isSearching" aria-hidden="true" />
                        <Search v-else aria-hidden="true" />
                        Cari nasabah
                    </Button>
                </form>
            </CardContent>
        </Card>

        <p v-if="isSearching" class="sr-only" role="status" aria-live="polite">
            Sedang memuat saldo dan status PIN nasabah.
        </p>

        <section
            v-if="submittedCif !== null"
            class="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(19rem,0.8fr)]"
            aria-label="Hasil pencarian nasabah"
        >
            <CustomerBalanceCard
                :customer="customer"
                :customer-name="customerName"
                :is-searching="isSearching"
                :is-refreshing="isRefreshingBalance"
                :is-busy="isBusy"
                :show-single-not-found="showSingleNotFound"
                :bank-message="bankMessage"
                :access-message="bankAccessMessage"
                :can-view-balance="isSuperAdmin"
                @refresh="refreshBalance"
            />

            <CustomerPinCard
                v-if="!showSingleNotFound"
                :pin-status="pinStatus"
                :pin-failure="pinFailure"
                :is-searching="isSearching"
                :can-reset-pin="canResetPin"
                :reset-message="resetMessage"
                @open-reset="openResetDialog"
            />
        </section>

        <p
            v-if="pageError"
            class="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive"
            role="alert"
        >
            {{ pageError }}
        </p>

        <ResetCustomerPinDialog
            v-model:open="isResetDialogOpen"
            :customer-name="customerName"
            :cif="submittedCif"
            :is-resetting="isResettingPin"
            @confirm="resetPin"
        />
    </main>
</template>
