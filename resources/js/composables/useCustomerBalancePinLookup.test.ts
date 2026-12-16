import { effectScope } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import type {
    ApiFailureResult,
    ApiSuccessResult,
    CustomerPinStatusData,
    MasterDataFullData,
    MasterDataNameData,
} from '@/types/api';

const authState = vi.hoisted(() => ({ isSuperAdmin: false }));

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

vi.mock('@/composables/useAuth', () => ({
    useAuth: () => ({
        isSuperAdmin: {
            get value() {
                return authState.isSuperAdmin;
            },
        },
    }),
}));

import { useCustomerBalancePinLookup } from '@/composables/useCustomerBalancePinLookup';

const mockedApiRequest = vi.mocked(apiRequest);

function successResult<T>(
    data: T,
    message: string | null = null,
): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message,
        data,
        meta: { request_id: 'lookup-test' },
    };
}

function failureResult(status: number): ApiFailureResult {
    return {
        ok: false,
        status,
        message: 'Saldo belum dapat dimuat.',
        error: { code: 'BAD_GATEWAY', details: null },
        meta: { request_id: 'lookup-test' },
    };
}

function pinStatus(
    overrides: Partial<CustomerPinStatusData> = {},
): CustomerPinStatusData {
    return {
        cif: '000655',
        exists: true,
        status: 'active',
        must_change_pin: false,
        failed_attempts: 0,
        max_failed_attempts: 5,
        locked_until: null,
        pin_changed_at: '2026-12-01T10:00:00Z',
        last_reset_at: null,
        last_reset_by_name: null,
        ...overrides,
    };
}

function customerData(): MasterDataFullData {
    return {
        cif: '000655',
        nama_cif: 'Budi Santoso',
        accounts: [
            {
                norek: '1001000101',
                cif: '000655',
                nama_cif: 'Budi Santoso',
                nama_rek: 'Budi Santoso',
                nama_rekening: 'Budi Santoso',
                produk: 'TABUNGAN',
                produk_label: 'Tabungan',
                kdunit: '001',
                tanggal_buka: '2024-01-02',
                saldo: '125000',
            },
        ],
    };
}

function customerNameData(): MasterDataNameData {
    return {
        cif: '000655',
        nama_cif: 'Budi Santoso',
    };
}

function createLookup() {
    const scope = effectScope();
    const lookup = scope.run(() => useCustomerBalancePinLookup());

    if (!lookup) {
        throw new Error('Expected the lookup composable to initialise.');
    }

    return { lookup, scope };
}

describe('useCustomerBalancePinLookup', () => {
    beforeEach(() => {
        authState.isSuperAdmin = false;
        mockedApiRequest.mockReset();
    });

    it('shows the customer name and local PIN status without account data for Admin', async () => {
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return successResult(
                    customerNameData(),
                    'Nama nasabah ditemukan. Data rekening dan saldo hanya dapat dilihat oleh Super Admin.',
                );
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(pinStatus());
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = ' 000655 ';

        await lookup.search();

        expect(lookup.submittedCif.value).toBe('000655');
        expect(lookup.customer.value).toBeNull();
        expect(lookup.customerNameOnly.value).toEqual(customerNameData());
        expect(lookup.customerName.value).toBe('Budi Santoso');
        expect(lookup.bankAccessMessage.value).toBe(
            'Nama nasabah ditemukan. Data rekening dan saldo hanya dapat dilihat oleh Super Admin.',
        );
        expect(lookup.pinStatus.value?.status).toBe('active');
        expect(mockedApiRequest).toHaveBeenCalledTimes(2);
        scope.stop();
    });

    it('keeps an existing Admin PIN resettable when the CIF is missing from bank data', async () => {
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return failureResult(404);
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(pinStatus());
            }

            if (route.url === '/bff/customer-pins/000655/reset') {
                return successResult(
                    pinStatus({
                        status: 'temp_pin',
                        must_change_pin: true,
                        last_reset_at: '2026-12-16T10:00:00Z',
                        last_reset_by_name: 'Petugas',
                    }),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '000655';

        await lookup.search();

        expect(lookup.showSingleNotFound.value).toBe(false);
        expect(lookup.canResetPin.value).toBe(true);
        lookup.openResetDialog();
        await lookup.resetPin();

        expect(lookup.pinStatus.value?.status).toBe('temp_pin');
        expect(lookup.canResetPin.value).toBe(true);
        expect(mockedApiRequest).toHaveBeenCalledTimes(3);
        scope.stop();
    });

    it('shows Super Admin balances and allows manual refresh without reading PIN again', async () => {
        authState.isSuperAdmin = true;
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return successResult(customerData());
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(pinStatus());
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '000655';

        await lookup.search();
        await lookup.refreshBalance();

        expect(lookup.customer.value?.accounts[0]?.saldo).toBe('125000');
        expect(lookup.bankAccessMessage.value).toBeNull();
        expect(mockedApiRequest).toHaveBeenCalledTimes(3);
        expect(
            mockedApiRequest.mock.calls.filter(([route]) =>
                route.url.includes('/customer-pins/'),
            ),
        ).toHaveLength(1);
        scope.stop();
    });

    it('keeps local PIN reset available during a bank outage without another bank lookup', async () => {
        authState.isSuperAdmin = true;
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return failureResult(502);
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(pinStatus());
            }

            if (route.url === '/bff/customer-pins/000655/reset') {
                return successResult(
                    pinStatus({
                        status: 'temp_pin',
                        must_change_pin: true,
                        last_reset_at: '2026-12-16T10:00:00Z',
                        last_reset_by_name: 'Petugas',
                    }),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '000655';

        await lookup.search();
        lookup.openResetDialog();
        await lookup.resetPin();

        expect(lookup.bankMessage.value).toContain(
            'Server bank sedang tidak tersedia',
        );
        expect(lookup.pinStatus.value?.status).toBe('temp_pin');
        expect(lookup.resetMessage.value).toBe('PIN nasabah berhasil direset.');
        expect(lookup.isResetDialogOpen.value).toBe(false);
        expect(mockedApiRequest).toHaveBeenCalledTimes(3);
        scope.stop();
    });

    it('shows one not found state only when both bank data and local PIN are absent', async () => {
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return failureResult(404);
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(
                    pinStatus({ exists: false, status: 'not_provisioned' }),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '000655';

        await lookup.search();

        expect(lookup.showSingleNotFound.value).toBe(true);
        expect(lookup.pinStatus.value?.exists).toBe(false);
        scope.stop();
    });

    it('keeps an existing PIN resettable when the bank lookup returns not found', async () => {
        authState.isSuperAdmin = true;
        mockedApiRequest.mockImplementation(async (route) => {
            if (route.url === '/bff/master-data/lookup-cif') {
                return failureResult(404);
            }

            if (route.url === '/bff/customer-pins/000655') {
                return successResult(pinStatus({ status: 'locked' }));
            }

            throw new Error(`Unexpected route ${route.url}`);
        });
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '000655';

        await lookup.search();

        expect(lookup.showSingleNotFound.value).toBe(false);
        expect(lookup.bankMessage.value).toContain(
            'tidak ditemukan di server bank',
        );
        expect(lookup.canResetPin.value).toBe(true);
        expect(lookup.pinStatus.value?.status).toBe('locked');
        scope.stop();
    });

    it('rejects a non-six-digit CIF before making requests', async () => {
        const { lookup, scope } = createLookup();
        lookup.cifInput.value = '12345';

        await lookup.search();

        expect(lookup.fieldError.value).toBe(
            'CIF harus terdiri dari tepat 6 digit angka.',
        );
        expect(mockedApiRequest).not.toHaveBeenCalled();
        scope.stop();
    });
});
