<?php

namespace App\Services\Diagnostics;

use App\Http\Middleware\AssignRequestId;
use App\Models\ActivityLog;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Diagnostics\Contracts\PrinterProbeInterface;
use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class DiagnosticsService
{
    public function __construct(
        private readonly MasterDataClientInterface $masterDataClient,
        private readonly PrinterProbeInterface $printerProbe,
    ) {}

    /**
     * @param  array{probe?: string, lobby_device_id?: int|string|null}  $filters
     * @return array{
     *     master: array<string, mixed>|null,
     *     printer: array<string, mixed>|null,
     *     devices: list<array{id: int, device_code: string, device_name: string, printer_ip: string|null, has_printer_ip: bool}>,
     *     recent_checks: list<array{kind: string, label: string, result: string, device_code: string|null, created_at: string}>
     * }
     */
    public function status(array $filters, Request $request, User $actor): array
    {
        $probeScope = $filters['probe'] ?? 'all';
        $devices = $this->activeDevices();
        $device = $this->resolveDevice($devices, $filters['lobby_device_id'] ?? null);
        $master = null;
        $printer = null;

        if (in_array($probeScope, ['all', 'master'], true)) {
            $master = $this->probeMasterData();

            if ($probeScope === 'master') {
                $this->recordMasterCheck($request, $actor, $master);
            }
        }

        if (in_array($probeScope, ['all', 'printer'], true)) {
            $printer = $this->probePrinter($device);

            if ($probeScope === 'printer') {
                $this->recordPrinterCheck($request, $actor, $device, $printer);
            }
        }

        return [
            'master' => $master,
            'printer' => $printer,
            'devices' => array_values(
                $devices->map(fn (LobbyDevice $activeDevice): array => $this->deviceOption($activeDevice))->all(),
            ),
            'recent_checks' => $this->recentChecks(),
        ];
    }

    /**
     * @return Collection<int, LobbyDevice>
     */
    private function activeDevices(): Collection
    {
        return LobbyDevice::query()
            ->where('is_active', true)
            ->orderBy('device_code')
            ->orderBy('id')
            ->get(['id', 'device_code', 'device_name', 'printer_ip']);
    }

    /**
     * @param  Collection<int, LobbyDevice>  $devices
     */
    private function resolveDevice(Collection $devices, int|string|null $requestedId): ?LobbyDevice
    {
        if ($requestedId !== null) {
            $requestedDevice = $devices->firstWhere('id', (int) $requestedId);

            if ($requestedDevice instanceof LobbyDevice) {
                return $requestedDevice;
            }
        }

        return $devices->first(fn (LobbyDevice $device): bool => $this->normalizedPrinterIp($device) !== null)
            ?? $devices->first();
    }

    /**
     * @return array{
     *     mode: string,
     *     driver_label: string,
     *     state: string,
     *     http_status: int|null,
     *     latency_ms: int|null,
     *     host_display: string|null,
     *     checked_at: string
     * }
     */
    private function probeMasterData(): array
    {
        $client = $this->masterDataClient;
        $result = $client->probe();

        return [
            'mode' => $result->mode,
            'driver_label' => class_basename($client),
            'state' => $result->state,
            'http_status' => $result->httpStatus,
            'latency_ms' => $result->latencyMs,
            'host_display' => $result->state === 'not_configured'
                ? null
                : $this->masterHostDisplay($result->mode),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{
     *     device: array{id: int, device_code: string, device_name: string}|null,
     *     state: string,
     *     printer_address: string|null,
     *     port: int,
     *     latency_ms: int|null,
     *     checked_at: string
     * }
     */
    private function probePrinter(?LobbyDevice $device): array
    {
        if ($device === null) {
            return [
                'device' => null,
                'state' => 'no_device',
                'printer_address' => null,
                'port' => PrinterAddress::PORT,
                'latency_ms' => null,
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $printerIp = $this->normalizedPrinterIp($device);
        if ($printerIp === null || filter_var($printerIp, FILTER_VALIDATE_IP) === false) {
            return [
                'device' => $this->selectedDevice($device),
                'state' => 'not_configured',
                'printer_address' => null,
                'port' => PrinterAddress::PORT,
                'latency_ms' => null,
                'checked_at' => now()->toIso8601String(),
            ];
        }

        $result = $this->printerProbe->probe(new PrinterAddress($printerIp));

        return [
            'device' => $this->selectedDevice($device),
            'state' => $result->state,
            'printer_address' => (new PrinterAddress($printerIp))->socketHost().':'.PrinterAddress::PORT,
            'port' => PrinterAddress::PORT,
            'latency_ms' => $result->latencyMs,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private function masterHostDisplay(string $mode): ?string
    {
        if ($mode !== 'http') {
            return null;
        }

        $baseUrl = config('bpr.master_data.http.base_url');
        if (! is_string($baseUrl) || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $parts = parse_url($baseUrl);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return strtolower($parts['scheme']).'://'.$parts['host'].$port;
    }

    /**
     * @param  array{mode: string, driver_label: string, state: string, http_status: int|null, latency_ms: int|null, host_display: string|null, checked_at: string}  $master
     */
    private function recordMasterCheck(Request $request, User $actor, array $master): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'action' => 'diagnostics.master_checked',
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'metadata' => [
                'request_id' => AssignRequestId::resolve($request),
                'driver_mode' => $master['mode'],
                'state' => $master['state'],
                'http_status' => $master['http_status'],
                'latency_ms' => $master['latency_ms'],
                'description' => 'Super Admin memeriksa koneksi layanan master data.',
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $printer
     */
    private function recordPrinterCheck(Request $request, User $actor, ?LobbyDevice $device, array $printer): void
    {
        ActivityLog::query()->create([
            'actor_user_id' => $actor->id,
            'actor_role_id' => $actor->role_id,
            'lobby_device_id' => $device?->id,
            'action' => 'diagnostics.printer_checked',
            'target_type' => 'lobby_device',
            'target_id' => $device === null ? null : (string) $device->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'metadata' => [
                'request_id' => AssignRequestId::resolve($request),
                'device_code' => $device?->device_code,
                'printer_ip' => $this->normalizedPrinterIp($device),
                'state' => $printer['state'],
                'latency_ms' => $printer['latency_ms'],
                'description' => $device === null
                    ? 'Super Admin memeriksa koneksi printer, tetapi belum ada perangkat aktif.'
                    : 'Super Admin memeriksa koneksi printer perangkat '.$device->device_code.'.',
            ],
        ]);
    }

    /**
     * @return list<array{kind: string, label: string, result: string, device_code: string|null, created_at: string}>
     */
    private function recentChecks(): array
    {
        return array_values(ActivityLog::query()
            ->whereIn('action', [
                'diagnostics.master_checked',
                'diagnostics.printer_checked',
                'diagnostics.test_printed',
                'diagnostics.test_print_failed',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'action', 'metadata', 'created_at'])
            ->map(function (ActivityLog $log): array {
                $metadata = $log->metadata ?? [];
                $action = $log->action;
                $state = $metadata['state'] ?? null;

                return [
                    'kind' => match ($action) {
                        'diagnostics.master_checked' => 'master_check',
                        'diagnostics.printer_checked' => 'printer_check',
                        default => 'test_print',
                    },
                    'label' => is_string($metadata['description'] ?? null) ? $metadata['description'] : '',
                    'result' => match ($action) {
                        'diagnostics.test_printed' => 'success',
                        'diagnostics.test_print_failed' => 'failed',
                        default => $this->historyResult(is_string($state) ? $state : ''),
                    },
                    'device_code' => is_string($metadata['device_code'] ?? null) ? $metadata['device_code'] : null,
                    'created_at' => $log->created_at->toIso8601String(),
                ];
            })
            ->all());
    }

    /** @return 'success'|'failed'|'simulation'|'not_configured' */
    private function historyResult(string $state): string
    {
        return match ($state) {
            'simulation' => 'simulation',
            'reachable' => 'success',
            'unreachable' => 'failed',
            'not_configured' => 'not_configured',
            default => 'failed',
        };
    }

    /**
     * @return array{id: int, device_code: string, device_name: string}
     */
    private function selectedDevice(LobbyDevice $device): array
    {
        return [
            'id' => (int) $device->id,
            'device_code' => $device->device_code,
            'device_name' => $device->device_name,
        ];
    }

    /**
     * @return array{id: int, device_code: string, device_name: string, printer_ip: string|null, has_printer_ip: bool}
     */
    private function deviceOption(LobbyDevice $device): array
    {
        $printerIp = $this->normalizedPrinterIp($device);

        return [
            'id' => (int) $device->id,
            'device_code' => $device->device_code,
            'device_name' => $device->device_name,
            'printer_ip' => $printerIp,
            'has_printer_ip' => $printerIp !== null && filter_var($printerIp, FILTER_VALIDATE_IP) !== false,
        ];
    }

    private function normalizedPrinterIp(?LobbyDevice $device): ?string
    {
        $printerIp = trim((string) $device?->printer_ip);

        return $printerIp === '' ? null : $printerIp;
    }
}
