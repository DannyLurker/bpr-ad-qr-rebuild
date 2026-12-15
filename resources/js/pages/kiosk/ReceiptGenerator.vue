<script setup lang="ts">
import KioskEntryPanel from '@/components/kiosk/KioskEntryPanel.vue';
import KioskPinEntry from '@/components/kiosk/KioskPinEntry.vue';
import KioskSlipForm from '@/components/kiosk/KioskSlipForm.vue';
import KioskSlipPreview from '@/components/kiosk/KioskSlipPreview.vue';
import KioskStepsAside from '@/components/kiosk/KioskStepsAside.vue';
import KioskSuccessScreen from '@/components/kiosk/KioskSuccessScreen.vue';
import KioskTransactionDialog from '@/components/kiosk/KioskTransactionDialog.vue';
import { useKioskReceiptGenerator } from '@/composables/useKioskReceiptGenerator';
import type { KioskReceiptGeneratorProps } from '@/composables/useKioskReceiptGenerator';

const props = defineProps<KioskReceiptGeneratorProps>();

const {
    step,
    entryTab,
    isQrFlow,
    qrValue,
    accountNumber,
    isLoading,
    maskedName,
    accountCount,
    depositAccount,
    matchedAccountNumber,
    selectedAccountNumber,
    amountInput,
    phoneNumberInput,
    sourceOfFundsInput,
    remarksInput,
    slipReview,
    showDuplicateWarning,
    duplicateRiskAcknowledged,
    pinValue,
    pinStage,
    customerData,
    transactionType,
    isTransactionDialogOpen,
    errorMessage,
    qrFieldError,
    accountFieldError,
    pinFieldError,
    slipFieldErrors,
    noticeMessage,
    idleMinutes,
    pinTitle,
    pinHint,
    pinSubmitLabel,
    slipTitle,
    canPreview,
    selectEntryTab,
    handleTabKeydown,
    handleScannedQr,
    submitQrEntry,
    submitAccountEntry,
    appendDigit,
    removeDigit,
    clearDigits,
    submitPin,
    loadCustomer,
    selectTransaction,
    openTransactionDialog,
    backFromSlipForm,
    addAmountToInput,
    normalizeAmountInput,
    submitSlipPreview,
    submitSlipPrint,
    backToSlipForm,
    finishCustomer,
} = useKioskReceiptGenerator(props);
</script>

<template>
    <div class="my-auto space-y-3">
        <h1 class="sr-only">Kios Layanan Slip Transaksi</h1>

        <div
            v-if="noticeMessage"
            class="rounded-xl border border-[rgba(217,119,6,0.3)] bg-[rgba(217,119,6,0.1)] px-3.5 py-2.5 text-sm font-medium text-foreground"
            role="status"
        >
            {{ noticeMessage }}
        </div>

        <div class="grid items-start gap-5 lg:grid-cols-[1.25fr_0.75fr]">
            <section
                aria-label="Layanan transaksi nasabah"
                class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-6"
            >
                <KioskEntryPanel
                    v-if="step === 'idle'"
                    v-model:qr-value="qrValue"
                    v-model:account-number="accountNumber"
                    :entry-tab="entryTab"
                    :is-loading="isLoading"
                    :qr-error="qrFieldError"
                    :account-error="accountFieldError"
                    @select-tab="selectEntryTab"
                    @tab-keydown="handleTabKeydown"
                    @scanned="handleScannedQr"
                    @submit-qr="submitQrEntry"
                    @submit-account="submitAccountEntry"
                />

                <KioskPinEntry
                    v-else-if="step === 'pin' || step === 'pin_change'"
                    :title="pinTitle"
                    :hint="
                        step === 'pin' || pinStage === 'confirm'
                            ? pinHint
                            : null
                    "
                    :submit-label="pinSubmitLabel"
                    :pin-length="pinValue.length"
                    :show-rules="step === 'pin_change' && pinStage === 'new'"
                    :show-account-count="step === 'pin'"
                    :masked-name="maskedName"
                    :account-count="accountCount"
                    :is-loading="isLoading"
                    :error="pinFieldError"
                    @digit="appendDigit"
                    @remove="removeDigit"
                    @clear="clearDigits"
                    @submit="submitPin"
                    @cancel="finishCustomer"
                />

                <div
                    v-else-if="step === 'verified'"
                    class="flex flex-col gap-4"
                >
                    <div>
                        <p class="text-xs font-semibold text-success">
                            PIN terverifikasi
                        </p>
                        <h2 class="text-xl font-bold text-foreground">
                            Pilih jenis transaksi
                        </h2>
                        <p class="mt-1 text-sm text-muted-foreground">
                            Silakan pilih setoran atau penarikan untuk
                            melanjutkan.
                        </p>
                    </div>
                    <div class="flex flex-col gap-3 sm:flex-row">
                        <button
                            type="button"
                            class="min-h-14 flex-1 rounded-lg bg-primary px-5 font-bold text-primary-foreground transition hover:bg-brand-red-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="isLoading"
                            @click="openTransactionDialog"
                        >
                            Pilih jenis transaksi
                        </button>
                        <button
                            type="button"
                            class="min-h-14 rounded-lg border border-border px-5 font-semibold text-foreground hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="isLoading"
                            @click="finishCustomer"
                        >
                            Selesai
                        </button>
                    </div>
                </div>

                <KioskSlipForm
                    v-else-if="step === 'slip_form'"
                    v-model:selected-account-number="selectedAccountNumber"
                    v-model:amount-input="amountInput"
                    v-model:phone-number-input="phoneNumberInput"
                    v-model:source-of-funds-input="sourceOfFundsInput"
                    v-model:remarks-input="remarksInput"
                    v-model:duplicate-risk-acknowledged="
                        duplicateRiskAcknowledged
                    "
                    :is-qr-flow="isQrFlow"
                    :transaction-type="transactionType"
                    :slip-title="slipTitle"
                    :masked-name="maskedName"
                    :customer-data="customerData"
                    :matched-account-number="matchedAccountNumber"
                    :deposit-account="depositAccount"
                    :is-loading="isLoading"
                    :can-preview="canPreview"
                    :show-duplicate-warning="showDuplicateWarning"
                    :field-errors="slipFieldErrors"
                    @submit="submitSlipPreview"
                    @cancel="finishCustomer"
                    @retry="loadCustomer"
                    @switch-transaction="selectTransaction"
                    @back="backFromSlipForm"
                    @add-amount="addAmountToInput"
                    @normalize-amount="normalizeAmountInput"
                />

                <KioskSlipPreview
                    v-else-if="step === 'slip_review' && slipReview"
                    :review="slipReview"
                    :is-loading="isLoading"
                    @back="backToSlipForm"
                    @cancel="finishCustomer"
                    @print="submitSlipPrint"
                />

                <KioskSuccessScreen
                    v-else-if="step === 'slip_printed'"
                    :is-loading="isLoading"
                    @finish="finishCustomer"
                />
            </section>

            <KioskStepsAside :idle-minutes="idleMinutes" />
        </div>

        <KioskTransactionDialog
            v-model="isTransactionDialogOpen"
            :is-loading="isLoading"
            @select="selectTransaction"
        />
    </div>
    <div
        v-if="errorMessage"
        class="mt-4 rounded-xl border border-[rgba(220,38,38,0.22)] bg-[rgba(220,38,38,0.04)] px-3.5 py-2.5 text-sm font-medium text-destructive"
        role="alert"
    >
        {{ errorMessage }}
    </div>
</template>
