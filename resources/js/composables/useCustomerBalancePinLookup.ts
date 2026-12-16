import { computed, ref } from 'vue';
import LookupCustomerByCifController from '@/actions/App/Http/Controllers/Bff/LookupCustomerByCifController';
import { apiRequest } from '@/lib/apiClient';
import { useAuth } from '@/composables/useAuth';
import {
    reset as resetCustomerPin,
    show as showCustomerPin,
} from '@/routes/bff/customer-pins';
import type {
    ApiFailureResult,
    CustomerPinStatusData,
    MasterDataFullData,
    MasterDataNameData,
    MasterDataLookupResponseData,
} from '@/types/api';

const INVALID_MASTER_RESPONSE: ApiFailureResult = {
    ok: false,
    status: 500,
    message: 'Data saldo nasabah tidak dapat ditampilkan.',
    error: { code: 'INVALID_RESPONSE', details: null },
    meta: null,
};

export function useCustomerBalancePinLookup() {
    const { isSuperAdmin } = useAuth();
    const cifInput = ref('');
    const submittedCif = ref<string | null>(null);
    const customer = ref<MasterDataFullData | null>(null);
    const customerNameOnly = ref<MasterDataNameData | null>(null);
    const pinStatus = ref<CustomerPinStatusData | null>(null);
    const masterFailure = ref<ApiFailureResult | null>(null);
    const pinFailure = ref<ApiFailureResult | null>(null);
    const fieldError = ref<string | null>(null);
    const pageError = ref<string | null>(null);
    const resetMessage = ref<string | null>(null);
    const bankAccessMessage = ref<string | null>(null);
    const isSearching = ref(false);
    const isRefreshingBalance = ref(false);
    const isResettingPin = ref(false);
    const isResetDialogOpen = ref(false);

    const isBusy = computed(
        () =>
            isSearching.value ||
            isRefreshingBalance.value ||
            isResettingPin.value,
    );

    const customerName = computed(
        () =>
            customer.value?.nama_cif ??
            customerNameOnly.value?.nama_cif ??
            'Nama nasabah tidak tersedia',
    );

    const canResetPin = computed(
        () =>
            pinStatus.value?.exists === true &&
            pinStatus.value.status !== 'not_provisioned' &&
            !isBusy.value,
    );

    const showSingleNotFound = computed(
        () =>
            masterFailure.value?.status === 404 &&
            pinStatus.value?.exists === false &&
            pinFailure.value === null,
    );

    const bankMessage = computed(() => {
        if (
            masterFailure.value?.status === 502 ||
            masterFailure.value?.status === 504
        ) {
            return isSuperAdmin.value
                ? 'Server bank sedang tidak tersedia. Saldo belum dapat dimuat, tetapi status PIN lokal tetap bisa diperiksa.'
                : 'Server bank sedang tidak tersedia. Status PIN lokal tetap bisa diperiksa dan direset jika data PIN lokal tersedia.';
        }

        if (masterFailure.value?.status === 404) {
            return 'Data nasabah tidak ditemukan di server bank. Status PIN lokal tetap tersedia.';
        }

        return masterFailure.value?.message ?? null;
    });

    const clearFieldError = (): void => {
        fieldError.value = null;
    };

    const fetchMasterCustomer = async (cif: string): Promise<void> => {
        const lookupRoute = LookupCustomerByCifController();
        const result = await apiRequest<MasterDataLookupResponseData>(
            { method: lookupRoute.method, url: lookupRoute.url },
            { body: { cif }, suppressErrorToast: true },
        );

        if (!result.ok) {
            customer.value = null;
            customerNameOnly.value = null;
            masterFailure.value = result;
            bankAccessMessage.value = null;

            return;
        }

        if (result.data === null) {
            customer.value = null;
            customerNameOnly.value = null;
            masterFailure.value = INVALID_MASTER_RESPONSE;
            bankAccessMessage.value = null;

            return;
        }

        if ('accounts' in result.data) {
            if (!isSuperAdmin.value) {
                customer.value = null;
                customerNameOnly.value = null;
                masterFailure.value = INVALID_MASTER_RESPONSE;
                bankAccessMessage.value = null;

                return;
            }

            customer.value = result.data;
            customerNameOnly.value = null;
            masterFailure.value = null;
            bankAccessMessage.value = null;

            return;
        }

        if (!isSuperAdmin.value && 'nama_cif' in result.data) {
            customer.value = null;
            customerNameOnly.value = result.data;
            masterFailure.value = null;
            bankAccessMessage.value = result.message;

            return;
        }

        customer.value = null;
        customerNameOnly.value = null;
        masterFailure.value = INVALID_MASTER_RESPONSE;
        bankAccessMessage.value = null;
    };

    const search = async (): Promise<void> => {
        if (isBusy.value) {
            return;
        }

        const cif = cifInput.value.trim();
        if (!/^\d{6}$/.test(cif)) {
            fieldError.value = 'CIF harus terdiri dari tepat 6 digit angka.';

            return;
        }

        fieldError.value = null;
        pageError.value = null;
        resetMessage.value = null;
        bankAccessMessage.value = null;
        submittedCif.value = cif;
        customer.value = null;
        customerNameOnly.value = null;
        pinStatus.value = null;
        masterFailure.value = null;
        pinFailure.value = null;
        isSearching.value = true;

        try {
            const [, pinResult] = await Promise.all([
                fetchMasterCustomer(cif),
                apiRequest<CustomerPinStatusData>(showCustomerPin({ cif }), {
                    suppressErrorToast: true,
                }),
            ]);

            if (pinResult.ok) {
                pinStatus.value = pinResult.data;
            } else {
                pinFailure.value = pinResult;
            }
        } finally {
            isSearching.value = false;
        }
    };

    const refreshBalance = async (): Promise<void> => {
        if (
            !isSuperAdmin.value ||
            submittedCif.value === null ||
            isBusy.value
        ) {
            return;
        }

        pageError.value = null;
        resetMessage.value = null;
        isRefreshingBalance.value = true;

        try {
            await fetchMasterCustomer(submittedCif.value);
        } finally {
            isRefreshingBalance.value = false;
        }
    };

    const openResetDialog = (): void => {
        if (canResetPin.value) {
            isResetDialogOpen.value = true;
        }
    };

    const resetPin = async (): Promise<void> => {
        if (!canResetPin.value || submittedCif.value === null) {
            return;
        }

        pageError.value = null;
        resetMessage.value = null;
        isResettingPin.value = true;

        try {
            const result = await apiRequest<CustomerPinStatusData>(
                resetCustomerPin({ cif: submittedCif.value }),
                { suppressErrorToast: true },
            );

            if (!result.ok) {
                pageError.value = result.message;

                return;
            }

            pinStatus.value = result.data;
            pinFailure.value = null;
            resetMessage.value =
                result.message ?? 'PIN nasabah berhasil direset.';
            isResetDialogOpen.value = false;
        } finally {
            isResettingPin.value = false;
        }
    };

    return {
        cifInput,
        submittedCif,
        customer,
        customerNameOnly,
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
    };
}
