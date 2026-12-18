<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\ListTransactionLogsRequest;
use App\Models\TransactionLog;
use App\Services\Logs\LogViewerService;
use Illuminate\Http\JsonResponse;

final class IndexTransactionLogsController extends Controller
{
    public function __construct(
        private readonly LogViewerService $logService,
    ) {}

    public function __invoke(ListTransactionLogsRequest $request): JsonResponse
    {
        $paginator = $this->logService->transactionLogs($request->validated());

        return $this->apiPaginated(
            paginator: $paginator,
            transformer: fn (TransactionLog $log): array => $this->present($log),
            message: 'Log transaksi berhasil dimuat.',
            meta: ['filter_options' => ['devices' => $this->logService->deviceFilterOptions()]],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(TransactionLog $log): array
    {
        return [
            'id' => (int) $log->getKey(),
            'type' => [
                'value' => $log->transaction_type->value,
                'label' => $log->transaction_type->label(),
            ],
            'cif' => $log->cif,
            'account_number' => $log->account_number,
            'account_type' => $log->account_type,
            'account_owner_name' => $log->account_owner_name,
            'initiator_phone_number' => $log->initiator_phone_number,
            'source_of_funds' => $log->source_of_funds,
            'amount' => (string) $log->amount,
            'remarks' => $log->remarks,
            'transaction_date' => $log->transaction_date->toDateString(),
            'created_at' => $log->created_at->toIso8601String(),
            'device' => $log->lobbyDevice === null ? null : [
                'id' => (int) $log->lobbyDevice->getKey(),
                'device_code' => $log->lobbyDevice->device_code,
                'device_name' => $log->lobbyDevice->device_name,
                'email' => $log->lobbyDevice->user?->email,
                'is_deleted' => $log->lobbyDevice->trashed(),
            ],
            'session_ip_address' => $log->lobbySession?->ip_address,
        ];
    }
}
