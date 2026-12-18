import type { RouteDefinition } from '@/wayfinder';
import type { components, paths } from './open-api';

export type ApiErrorCode = components['schemas']['ApiErrorCode'];
export type PaginationMeta = components['schemas']['PaginationMeta'];

export type ClientErrorCode =
    | ApiErrorCode
    | 'NETWORK_ERROR'
    | 'INVALID_RESPONSE';

export type ApiErrorDetails =
    | Record<string, string[]>
    | Record<string, unknown>
    | null;

export interface ApiMeta {
    request_id: string;
    pagination?: PaginationMeta;
    [key: string]: unknown;
}

export interface ApiErrorObject {
    code: ClientErrorCode;
    details: ApiErrorDetails;
}

export interface ApiSuccessEnvelope<T> {
    success: true;
    message: string | null;
    data: T;
    meta: ApiMeta;
}

export interface ApiErrorEnvelope {
    success: false;
    message: string;
    error: {
        code: ApiErrorCode;
        details: ApiErrorDetails;
    };
    meta: ApiMeta;
}

export interface ApiSuccessResult<T> {
    ok: true;
    status: number;
    message: string | null;
    data: T;
    meta: ApiMeta;
}

export interface ApiFailureResult {
    ok: false;
    status: number;
    message: string;
    error: ApiErrorObject;
    meta: ApiMeta | null;
}

export type ApiResult<T> = ApiSuccessResult<T> | ApiFailureResult;

export interface ApiBlobSuccess {
    ok: true;
    status: number;
    blob: Blob;
    fileName: string | null;
}

export type ApiBlobResult = ApiBlobSuccess | ApiFailureResult;

export type HttpMethod =
    | 'get'
    | 'post'
    | 'put'
    | 'patch'
    | 'delete'
    | 'head'
    | 'options';

export type WayfinderRoute = RouteDefinition<HttpMethod>;

export type UnauthorizedHandler = (
    result: ApiFailureResult,
) => void | Promise<void>;

export interface ApiRequestOptions {
    body?: FormData | Record<string, unknown> | unknown[] | null;
    headers?: HeadersInit;
    signal?: AbortSignal;
    onUnauthorized?: UnauthorizedHandler;
    suppressErrorToast?: boolean;
}

export type ContractPingData =
    paths['/bff/contract-ping']['get']['responses'][200]['content']['application/json']['data'];
export type KioskHeartbeatData =
    paths['/bff/lobby-device/heartbeat']['post']['responses'][200]['content']['application/json']['data'];
export type KioskEntryData =
    paths['/bff/kiosk/entry']['post']['responses'][200]['content']['application/json']['data'];
export type KioskPinData =
    paths['/bff/kiosk/pin']['post']['responses'][200]['content']['application/json']['data'];
export type KioskCustomerData =
    paths['/bff/kiosk/customer']['get']['responses'][200]['content']['application/json']['data'];
export type KioskTransactionData =
    paths['/bff/kiosk/transaction']['post']['responses'][200]['content']['application/json']['data'];
export type KioskSlipReviewData =
    paths['/bff/kiosk/slips/preview']['post']['responses'][200]['content']['application/json']['data'];
export type KioskSlipPrintData =
    paths['/bff/kiosk/slips/print']['post']['responses'][200]['content']['application/json']['data'];
export type KioskResetData =
    paths['/bff/kiosk/reset']['post']['responses'][200]['content']['application/json']['data'];

export type QrTokenRequest = components['schemas']['QrTokenRequest'];
export type QrTokenData = components['schemas']['QrTokenData'];
export type BulkQrValidateData = components['schemas']['BulkQrValidateData'];
export type BulkQrValidationRow = components['schemas']['BulkQrValidationRow'];
export type BulkQrPdfRequest = components['schemas']['BulkQrPdfRequest'];
export type CustomerPinStatus = components['schemas']['CustomerPinStatus'];
export type CustomerPinStatusData =
    components['schemas']['CustomerPinStatusData'];
export type SystemSettingsData = components['schemas']['SystemSettingsData'];
export type SystemSettingsRequest =
    components['schemas']['SystemSettingsRequest'];
export type LobbyDeviceData = components['schemas']['LobbyDeviceData'];
export type LobbyDevicesData = components['schemas']['LobbyDevicesData'];
export type LobbyDeviceDeletedData =
    components['schemas']['LobbyDeviceDeletedData'];
export type StoreLobbyDeviceRequest =
    components['schemas']['StoreLobbyDeviceRequest'];
export type UpdateLobbyDeviceRequest =
    components['schemas']['UpdateLobbyDeviceRequest'];
export type TerminationReason = components['schemas']['TerminationReason'];
export type LobbyDeviceSessionData =
    components['schemas']['LobbyDeviceSessionData'];
export type LobbyDeviceSessionsData =
    components['schemas']['LobbyDeviceSessionsData'];
export type UserListMeta = components['schemas']['UserListMeta'];
export type UserRoleData = components['schemas']['UserRoleData'];
export type UserSummaryData = components['schemas']['UserSummaryData'];
export type UserDeletedData = components['schemas']['UserDeletedData'];
export type StoreUserRequest = components['schemas']['StoreUserRequest'];
export type UpdateUserRequest = components['schemas']['UpdateUserRequest'];
export type ResetUserPasswordRequest =
    components['schemas']['ResetUserPasswordRequest'];
export type ActivityLogData = components['schemas']['ActivityLogData'];
export type ActivityLogListMeta = components['schemas']['ActivityLogListMeta'];
export type ActivityLogFilterOptionsData =
    components['schemas']['ActivityLogFilterOptionsData'];
export type LogActorData = components['schemas']['LogActorData'];
export type LogDeviceData = components['schemas']['LogDeviceData'];
export type TransactionLogData = components['schemas']['TransactionLogData'];
export type TransactionLogListMeta =
    components['schemas']['TransactionLogListMeta'];
export type TransactionLogFilterOptionsData =
    components['schemas']['TransactionLogFilterOptionsData'];
export type TransactionLogTypeData =
    components['schemas']['TransactionLogTypeData'];
export type DiagnosticsData =
    paths['/bff/diagnostics']['get']['responses'][200]['content']['application/json']['data'];
export type DiagnosticsMasterData =
    components['schemas']['DiagnosticsMasterData'];
export type DiagnosticsPrinterData =
    components['schemas']['DiagnosticsPrinterData'];
export type DiagnosticsDeviceOption =
    components['schemas']['DiagnosticsDeviceOption'];
export type DiagnosticsRecentCheck =
    components['schemas']['DiagnosticsRecentCheck'];
export type DiagnosticsTestPrintRequest =
    components['schemas']['DiagnosticsTestPrintRequest'];
export type DiagnosticsTestPrintData =
    paths['/bff/diagnostics/test-print']['post']['responses'][200]['content']['application/json']['data'];
export type DiagnosticsTestPrintFailureMeta =
    components['schemas']['DiagnosticsTestPrintFailureMeta'];

export type MasterDataProjection =
    components['schemas']['MasterDataProjection'];
export type MasterDataTransactionType =
    components['schemas']['MasterDataTransactionType'];
export type LookupCifRequest = components['schemas']['LookupCifRequest'];
export type LookupAccountRequest =
    components['schemas']['LookupAccountRequest'];
export type MasterDataPrePinData =
    components['schemas']['MasterDataPrePinData'];
export type MasterDataDepositOnlyData =
    components['schemas']['MasterDataDepositOnlyData'];
export type MasterDataAccountData =
    components['schemas']['MasterDataAccountData'];
export type MasterDataFullData = components['schemas']['MasterDataFullData'];
export type MasterDataNameData = components['schemas']['MasterDataNameData'];
export type MasterDataLookupData =
    components['schemas']['MasterDataLookupData'];
export type MasterDataCifLookupData =
    components['schemas']['MasterDataCifLookupData'];
export type MasterDataLookupResponseData = MasterDataCifLookupData;
