# Verify: Master Data BFF Bridge · spec 0004 · updated 2026-12-06

_Steps derived from spec 0004 acceptance criteria (`AC-1` through `AC-7`). `/check verify` runs these; `/test` locks the durable ones._

## UI / manual

- [x] Inspect `AppServiceProvider` and confirm `MasterDataClientInterface` is bound lazily per resolution from `config('bpr.master_data.driver')`, resolving `mock` / `http` and throwing `InvalidArgumentException` for any other driver -> `AC-1`
- [x] Inspect `MasterDataProjection`, `MasterDataCustomer`, `MasterDataAccount`, `CustomerNameMasker`, and `MasterDataPayloadNormalizer` and confirm the four strict projections, leading-zero string identifiers, intact `nama_cif` / `nama_rek` / `nama_rekening` fields, Indonesian `produk_label` mapping, and mask rules (`<=1` -> `*`, `2..3` -> 1 + `*`, `>=4` -> 2 + `*`, blank fallback `Nasabah`) -> `AC-1`, `AC-3`, `AC-5`
- [x] Inspect `MockMasterDataClient` and confirm deterministic `000101` / `1001000101` and `000655` / `1000655001`..`1000655003` fixtures, account number resolution to the owning CIF, missing customer `404`, and `999504` / `999502` triggers disabled by default and forced off in production -> `AC-2`, `AC-4`
- [x] Inspect `HttpMasterDataClient` and confirm JSON `POST` bodies without `diterima`, identifiers never appended to URLs, required config validation, auth header omitted for blank tokens, `8`s / `3`s timeouts, one retry scoped to `ConnectionException` / `5xx`, TLS toggle, HTTPS required in production, and zero cache writes -> `AC-3`
- [x] Inspect `MasterDataNotFoundException` / `MasterDataTimeoutException` / `MasterDataUpstreamException` and confirm they extend `HttpException` with empty messages so `ApiExceptionRenderer` returns fixed Indonesian `404` / `504` / `502` envelopes without leaking hosts, tokens, or upstream text -> `AC-4`
- [x] Inspect both `LookupCifRequest` / `LookupAccountRequest` and confirm input trimming, identifier rules (CIF exactly six digits / account number `4..32`), nullable projection enum validation (`422`) before role checks, and the constant `Data nasabah ditemukan.` success message -> `AC-5`
- [x] Inspect `routes/web.php` and confirm both `POST /bff/master-data/lookup-cif` (`bff.master-data.lookup-cif`) and `POST /bff/master-data/lookup-account` (`bff.master-data.lookup-account`) sit behind `['auth', 'throttle:60,1']` and only call the server-side service -> `AC-5`, `AC-6`
- [x] Inspect `MasterDataLookupService` and confirm `lobby_device` is locked to `pre_pin` on CIF and `deposit_only` on account lookups (`403` otherwise), admins default to `staff` and may request any projection, `kiosk` is unlocked server-side post-PIN only, and every successful balance-exposing (`staff` or `kiosk`) lookup writes `activity_logs` metadata without raw balances or customer names -> `AC-5`, `AC-6`
- [x] Inspect `openapi/openapi.yaml`, `resources/js/types/api.ts`, and `resources/js/routes/bff/master-data/index.ts` and confirm both endpoints, request schemas, projection / transaction enums, the `MasterDataLookupData` `oneOf` union, exported TypeScript types, and Wayfinder helpers -> `AC-7`
- [x] Search `resources/js/` for bank API configuration or direct upstream URLs (`master_data`, `MASTER_DATA`, `base_url`, `bank.internal`) and confirm zero frontend references; lookups only travel through BFF route helpers -> `AC-1`, `AC-5`

## Commands

- [x] `php artisan test --compact tests/Feature/MockMasterDataClientTest.php tests/Feature/HttpMasterDataClientTest.php tests/Feature/MasterDataPayloadNormalizerTest.php tests/Feature/MasterDataLookupServiceTest.php tests/Feature/MasterDataBffEndpointsTest.php tests/Feature/MasterDataFoundationTest.php tests/Unit/MasterDataFoundationTest.php` -> 41 tests / 495 assertions pass -> `AC-1` .. `AC-7`
- [x] `php artisan wayfinder:generate --with-form` -> helpers regenerate cleanly with no Git drift -> `AC-7`
- [x] `pnpm run api:check` -> exits `0`, zero drift against `resources/js/types/open-api.d.ts` -> `AC-7`
- [x] `pnpm run check` -> all 102 files formatted and 65 files lint clean -> `AC-7`
- [x] `pnpm run types:check` -> `vue-tsc --noEmit` exits `0` -> `AC-7`
- [x] `pnpm test` -> 10 Vitest tests pass -> `AC-7`
- [x] `composer ci:check` -> `vp check`, `api:check`, `types:check`, Vitest, Pint, PHPStan (`0` errors), and Pest (151 tests / 1255 assertions) pass -> `AC-1` .. `AC-7`

## Acceptance-criteria coverage

- `AC-1` covered by [MasterDataClientInterface.php](../../../app/Services/MasterData/Contracts/MasterDataClientInterface.php), [AppServiceProvider.php](../../../app/Providers/AppServiceProvider.php), [HttpMasterDataClientTest.php](../../../tests/Feature/HttpMasterDataClientTest.php), and the lazy binding inspection
- `AC-2` covered by [MockMasterDataClient.php](../../../app/Services/MasterData/MockMasterDataClient.php), [MockMasterDataClientTest.php](../../../tests/Feature/MockMasterDataClientTest.php), and the fixture / failure-trigger inspection
- `AC-3` covered by [HttpMasterDataClient.php](../../../app/Services/MasterData/HttpMasterDataClient.php), [MasterDataPayloadNormalizer.php](../../../app/Services/MasterData/Support/MasterDataPayloadNormalizer.php), [HttpMasterDataClientTest.php](../../../tests/Feature/HttpMasterDataClientTest.php), and [MasterDataPayloadNormalizerTest.php](../../../tests/Feature/MasterDataPayloadNormalizerTest.php)
- `AC-4` covered by the empty-message `HttpException` subclasses, normalizer error mapping tests, and [MasterDataBffEndpointsTest.php](../../../tests/Feature/MasterDataBffEndpointsTest.php)
- `AC-5` covered by [LookupCifRequest.php](../../../app/Http/Requests/Bff/LookupCifRequest.php), [LookupAccountRequest.php](../../../app/Http/Requests/Bff/LookupAccountRequest.php), both BFF controllers, and [MasterDataBffEndpointsTest.php](../../../tests/Feature/MasterDataBffEndpointsTest.php)
- `AC-6` covered by [MasterDataLookupService.php](../../../app/Services/MasterData/MasterDataLookupService.php), [MasterDataLookupServiceTest.php](../../../tests/Feature/MasterDataLookupServiceTest.php), and the endpoint role / audit assertions
- `AC-7` covered by [openapi.yaml](../../../openapi/openapi.yaml), [api.ts](../../../resources/js/types/api.ts), `pnpm run api:check`, `pnpm run types:check`, Wayfinder regeneration, and `composer ci:check`
