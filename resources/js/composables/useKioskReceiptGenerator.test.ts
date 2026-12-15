import { effectScope } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { apiRequest } from '@/lib/apiClient';
import type { ApiFailureResult, ApiSuccessResult } from '@/types/api';

vi.mock('@/lib/apiClient', () => ({
    apiRequest: vi.fn(),
}));

import {
    useKioskReceiptGenerator,
    type KioskReceiptGeneratorProps,
    type UseKioskReceiptGeneratorReturn,
} from '@/composables/useKioskReceiptGenerator';

const mockedApiRequest = vi.mocked(apiRequest);

const NOW_SECONDS = 1_700_000_000;

function successResult<T>(data: T): ApiSuccessResult<T> {
    return {
        ok: true,
        status: 200,
        message: null,
        data,
        meta: { request_id: 'test-request' },
    };
}

function failureResult(
    status: number,
    code: ApiFailureResult['error']['code'],
    message: string,
    details: ApiFailureResult['error']['details'] = null,
): ApiFailureResult {
    return {
        ok: false,
        status,
        message,
        error: { code, details },
        meta: { request_id: 'test-request' },
    };
}

function reviewData(idempotencyKey: string) {
    return {
        step: 'slip_review',
        owner_name: 'Budi Santoso',
        account_number: '1001000101',
        account_type: 'Tabungan',
        transaction_type: 'deposit',
        transaction_date: '2026-12-14',
        amount: 50000,
        terbilang: 'lima puluh ribu rupiah',
        phone_number: '081234567890',
        source_of_funds: null,
        remarks: null,
        idempotency_key: idempotencyKey,
        preview_token: `token-${idempotencyKey}`,
        last_activity_at: NOW_SECONDS,
        idle_timeout_seconds: 120,
    };
}

function printData() {
    return {
        step: 'slip_printed',
        printer_status: 'write_accepted',
        transaction_log_id: 7,
        last_activity_at: NOW_SECONDS,
        idle_timeout_seconds: 120,
    };
}

function resetData() {
    return { step: 'idle' };
}

function depositOnlyProps(): KioskReceiptGeneratorProps {
    return {
        kiosk_state: {
            step: 'deposit_only',
            entry_mode: 'account_number',
            matched_account: '1001000101',
            transaction_type: 'deposit',
        },
        customer: null,
        availability: null,
        qr_code: null,
        pin_max_failed_attempts: 5,
        idle_timeout_seconds: 120,
        last_activity_at: NOW_SECONDS,
        expired_notice: null,
    };
}

function createKiosk(
    props: KioskReceiptGeneratorProps = depositOnlyProps(),
): UseKioskReceiptGeneratorReturn {
    const scope = effectScope();
    const kiosk = scope.run(() => useKioskReceiptGenerator(props));

    if (!kiosk) {
        throw new Error('Expected the kiosk composable to initialise.');
    }

    kiosk.phoneNumberInput.value = '081234567890';

    return kiosk;
}

function mockRoutes(handlers: {
    preview?: () => unknown;
    print?: () => unknown;
    reset?: () => unknown;
}): void {
    mockedApiRequest.mockImplementation(((route: { url: string }) => {
        if (route.url.includes('/slips/preview') && handlers.preview) {
            return Promise.resolve(handlers.preview());
        }

        if (route.url.includes('/slips/print') && handlers.print) {
            return Promise.resolve(handlers.print());
        }

        if (route.url.includes('/reset') && handlers.reset) {
            return Promise.resolve(handlers.reset());
        }

        throw new Error(`Unexpected route ${route.url}`);
    }) as never);
}

const UNCERTAIN_MESSAGE =
    'Pengiriman slip terputus. Kertas mungkin sudah tercetak. Periksa hasil cetak sebelum membuat pratinjau baru.';

describe('kiosk slip print retry flow', () => {
    beforeEach(() => {
        mockedApiRequest.mockReset();
    });

    it('blocks preview while the initiator phone is empty or only whitespace', async () => {
        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        expect(kiosk.canPreview.value).toBe(true);

        kiosk.phoneNumberInput.value = '';
        expect(kiosk.canPreview.value).toBe(false);

        await kiosk.submitSlipPreview();
        expect(mockedApiRequest).not.toHaveBeenCalled();

        kiosk.phoneNumberInput.value = '   ';
        expect(kiosk.canPreview.value).toBe(false);

        kiosk.phoneNumberInput.value = '081234567890';
        expect(kiosk.canPreview.value).toBe(true);
    });

    it('adds quick amount chips to the amount input and caps at fifteen digits', () => {
        const kiosk = createKiosk();

        kiosk.amountInput.value = '50000';
        kiosk.addAmountToInput(500_000);
        expect(kiosk.amountInput.value).toBe('550000');

        kiosk.amountInput.value = '999999999999999';
        kiosk.addAmountToInput(10_000_000);
        expect(kiosk.amountInput.value).toBe('999999999999999');
    });

    it('defaults deposit source of funds to Tunai and sends the phone as a trimmed string', async () => {
        let capturedBody: Record<string, unknown> | null = null;

        mockedApiRequest.mockImplementation(((
            route: { url: string },
            options?: { body?: Record<string, unknown> },
        ) => {
            if (route.url.includes('/slips/preview')) {
                capturedBody = options?.body ?? null;

                return Promise.resolve(
                    successResult(
                        reviewData('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'),
                    ),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        }) as never);

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        expect(kiosk.sourceOfFundsInput.value).toBe('Tunai');

        await kiosk.submitSlipPreview();

        expect(capturedBody).toEqual(
            expect.objectContaining({
                initiator_phone_number: '081234567890',
                source_of_funds: 'Tunai',
            }),
        );
    });

    it('opens the transaction dialog directly after PIN success without a summary step', async () => {
        mockedApiRequest.mockImplementation(((route: { url: string }) => {
            if (route.url.includes('/pin')) {
                return Promise.resolve(
                    successResult({
                        step: 'verified',
                        customer: {
                            cif: '000101',
                            nama_cif: 'Budi Santoso',
                            allowed_transactions: ['deposit', 'withdrawal'],
                            accounts: [
                                {
                                    kdunit: '001',
                                    produk: 'TAB',
                                    produk_label: 'TABUNGAN',
                                    norek: '1001000101',
                                    cif: '000101',
                                    nama_cif: 'Budi Santoso',
                                    nama_rek: 'Budi Santoso',
                                    nama_rekening: 'Budi Santoso',
                                    tanggal_buka: '2020-01-01',
                                    saldo: '5000000.00',
                                },
                            ],
                        },
                        availability: 'available',
                        last_activity_at: NOW_SECONDS,
                        idle_timeout_seconds: 120,
                    }),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        }) as never);

        const kiosk = createKiosk({
            ...depositOnlyProps(),
            kiosk_state: {
                step: 'pin',
                entry_mode: 'qr',
                masked_name: 'Bu* Sa*',
                account_count: 1,
            },
        });
        kiosk.pinValue.value = '123456';

        await kiosk.submitPin();

        expect(kiosk.isTransactionDialogOpen.value).toBe(true);
        expect(kiosk.selectedAccountNumber.value).toBe('1001000101');
        expect(kiosk.customerData.value?.nama_cif).toBe('Budi Santoso');
    });

    it('keeps the printer error visible and blocks a new preview until the duplicate risk is acknowledged', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('11111111-1111-4111-8111-111111111111'),
                ),
            print: () =>
                failureResult(502, 'BAD_GATEWAY', UNCERTAIN_MESSAGE, {
                    printer_status: 'write_failed',
                    uncertain: true,
                    retry_requires_new_preview: true,
                }),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        expect(kiosk.step.value).toBe('slip_review');

        await kiosk.submitSlipPrint();

        expect(kiosk.step.value).toBe('slip_form');
        expect(kiosk.errorMessage.value).toBe(UNCERTAIN_MESSAGE);
        expect(kiosk.showDuplicateWarning.value).toBe(true);
        expect(kiosk.duplicateRiskAcknowledged.value).toBe(false);
        expect(kiosk.canPreview.value).toBe(false);
        expect(kiosk.amountInput.value).toBe('50000');
        expect(kiosk.slipReview.value).toBeNull();

        kiosk.duplicateRiskAcknowledged.value = true;
        expect(kiosk.canPreview.value).toBe(true);
    });

    it('treats a duplicate unresolved print conflict as a duplicate risk', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('22222222-2222-4222-8222-222222222222'),
                ),
            print: () =>
                failureResult(
                    409,
                    'CONFLICT',
                    'Permintaan cetak masih diproses. Periksa printer sebelum mencoba kembali.',
                    { retry_requires_new_preview: true },
                ),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();

        expect(kiosk.step.value).toBe('slip_form');
        expect(kiosk.showDuplicateWarning.value).toBe(true);
        expect(kiosk.canPreview.value).toBe(false);
    });

    it('shows a safe printer failure without the duplicate warning', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('33333333-3333-4333-8333-333333333333'),
                ),
            print: () =>
                failureResult(
                    503,
                    'SERVICE_UNAVAILABLE',
                    'Printer belum dikonfigurasi. Hubungi petugas sebelum mencoba kembali.',
                    {
                        printer_status: 'not_configured',
                        uncertain: false,
                        retry_requires_new_preview: true,
                    },
                ),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();

        expect(kiosk.step.value).toBe('slip_form');
        expect(kiosk.errorMessage.value).toBe(
            'Printer belum dikonfigurasi. Hubungi petugas sebelum mencoba kembali.',
        );
        expect(kiosk.showDuplicateWarning.value).toBe(false);
        expect(kiosk.canPreview.value).toBe(true);
    });

    it('shows the amount field error when a print recheck rejects the withdrawal', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('99999999-9999-4999-8999-999999999999'),
                ),
            print: () =>
                failureResult(
                    422,
                    'VALIDATION_ERROR',
                    'Data yang dimasukkan belum valid.',
                    {
                        amount: ['Jumlah penarikan melebihi saldo rekening.'],
                    },
                ),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();

        expect(kiosk.step.value).toBe('slip_form');
        expect(kiosk.slipFieldErrors.value.amount).toBe(
            'Jumlah penarikan melebihi saldo rekening.',
        );
        expect(kiosk.errorMessage.value).toBeNull();
        expect(kiosk.showDuplicateWarning.value).toBe(false);
    });

    it('puts a QR entry failure below the QR input instead of the page banner', async () => {
        mockedApiRequest.mockImplementation(((route: { url: string }) => {
            if (route.url.includes('/bff/kiosk/entry')) {
                return Promise.resolve(
                    failureResult(404, 'NOT_FOUND', 'Data tidak ditemukan.'),
                );
            }

            throw new Error(`Unexpected route ${route.url}`);
        }) as never);

        const kiosk = createKiosk({
            ...depositOnlyProps(),
            kiosk_state: {
                step: 'idle',
                entry_mode: 'qr',
            },
        });
        kiosk.qrValue.value = 'kode-qr-tidak-valid';

        await kiosk.submitQrEntry();

        expect(kiosk.qrFieldError.value).toBe(
            'Kode QR tidak ditemukan atau tidak valid. Silakan periksa kembali.',
        );
        expect(kiosk.errorMessage.value).toBeNull();
    });

    it('maps slip preview validation messages to their own fields', async () => {
        mockRoutes({
            preview: () =>
                failureResult(422, 'VALIDATION_ERROR', 'Data belum valid.', {
                    amount: ['Nominal melebihi batas transaksi.'],
                    initiator_phone_number: [
                        'Nomor telepon inisiator tidak valid.',
                    ],
                }),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();

        expect(kiosk.slipFieldErrors.value.amount).toBe(
            'Nominal melebihi batas transaksi.',
        );
        expect(kiosk.slipFieldErrors.value.initiator_phone_number).toBe(
            'Nomor telepon inisiator tidak valid.',
        );
        expect(kiosk.slipFieldErrors.value.remarks).toBeNull();
        expect(kiosk.errorMessage.value).toBeNull();
    });

    it('clears the duplicate warning after a fresh preview is issued', async () => {
        const firstKey = '44444444-4444-4444-8444-444444444444';
        const secondKey = '55555555-5555-4555-8555-555555555555';
        let previewCount = 0;

        mockRoutes({
            preview: () => {
                previewCount += 1;

                return successResult(
                    reviewData(previewCount === 1 ? firstKey : secondKey),
                );
            },
            print: () =>
                failureResult(502, 'BAD_GATEWAY', UNCERTAIN_MESSAGE, {
                    printer_status: 'timeout',
                    uncertain: true,
                    retry_requires_new_preview: true,
                }),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();
        expect(kiosk.showDuplicateWarning.value).toBe(true);

        kiosk.duplicateRiskAcknowledged.value = true;

        await kiosk.submitSlipPreview();

        expect(kiosk.step.value).toBe('slip_review');
        expect(kiosk.slipReview.value?.idempotency_key).toBe(secondKey);
        expect(kiosk.showDuplicateWarning.value).toBe(false);
        expect(kiosk.duplicateRiskAcknowledged.value).toBe(false);
    });

    it('sends only one print request while a print is in flight', async () => {
        let printCalls = 0;
        let resolvePrint: (value: unknown) => void = () => {};

        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('66666666-6666-4666-8666-666666666666'),
                ),
            print: () =>
                new Promise((resolve) => {
                    printCalls += 1;
                    resolvePrint = resolve;
                }),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();

        const first = kiosk.submitSlipPrint();
        const second = kiosk.submitSlipPrint();

        resolvePrint(successResult(printData()));
        await Promise.all([first, second]);

        expect(printCalls).toBe(1);
        expect(kiosk.step.value).toBe('slip_printed');
    });

    it('clears customer state on Selesai only after the reset succeeds', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('77777777-7777-4777-8777-777777777777'),
                ),
            print: () => successResult(printData()),
            reset: () => successResult(resetData()),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();
        expect(kiosk.step.value).toBe('slip_printed');

        await kiosk.finishCustomer();

        expect(kiosk.step.value).toBe('idle');
        expect(kiosk.amountInput.value).toBe('');
        expect(kiosk.matchedAccountNumber.value).toBe('');
        expect(kiosk.showDuplicateWarning.value).toBe(false);
    });

    it('restores the minimal success screen from a reloaded slip_printed step for both entry modes', () => {
        const printedFromQr = createKiosk({
            ...depositOnlyProps(),
            kiosk_state: {
                step: 'slip_printed',
                entry_mode: 'qr',
                transaction_type: 'withdrawal',
            },
        });
        const printedFromTypedAccount = createKiosk({
            ...depositOnlyProps(),
            kiosk_state: {
                step: 'slip_printed',
                entry_mode: 'account_number',
                matched_account: '1001000101',
                transaction_type: 'deposit',
            },
        });

        expect(printedFromQr.step.value).toBe('slip_printed');
        expect(printedFromQr.slipReview.value).toBeNull();
        expect(printedFromTypedAccount.step.value).toBe('slip_printed');
        expect(printedFromTypedAccount.slipReview.value).toBeNull();
    });

    it('restores a blank slip form from reloaded transaction and typed deposit steps', () => {
        const fromTransactionForm = createKiosk({
            ...depositOnlyProps(),
            kiosk_state: {
                step: 'transaction_form',
                entry_mode: 'qr',
                transaction_type: 'deposit',
            },
        });
        const fromTypedDeposit = createKiosk();

        expect(fromTransactionForm.step.value).toBe('slip_form');
        expect(fromTransactionForm.amountInput.value).toBe('');
        expect(fromTypedDeposit.step.value).toBe('slip_form');
        expect(fromTypedDeposit.amountInput.value).toBe('');
        expect(fromTypedDeposit.matchedAccountNumber.value).toBe('1001000101');
    });

    it('stays on the printed screen with an error when the reset request fails', async () => {
        mockRoutes({
            preview: () =>
                successResult(
                    reviewData('88888888-8888-4888-8888-888888888888'),
                ),
            print: () => successResult(printData()),
            reset: () =>
                failureResult(
                    0,
                    'NETWORK_ERROR',
                    'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
                ),
        });

        const kiosk = createKiosk();
        kiosk.amountInput.value = '50000';

        await kiosk.submitSlipPreview();
        await kiosk.submitSlipPrint();

        await kiosk.finishCustomer();

        expect(kiosk.step.value).toBe('slip_printed');
        expect(kiosk.errorMessage.value).toBe(
            'Tidak dapat terhubung ke server. Periksa koneksi jaringan Anda.',
        );
    });
});
