# Master Data BFF Bridge Guide

This guide covers how the BPR Agra Dhana QR application looks up bank customers and accounts through the Laravel BFF, how projections protect balances and PII, how to configure the mock and live bank API drivers, and what to check before cutover.

The feature is defined by [spec 0004](../specs/0004-master-data-bff-bridge/index.md). The Vue frontend never calls the bank master API directly; every lookup goes through `routes/web.php` behind `MasterDataClientInterface`.

---

## 1. Architecture Overview

```text
Vue page / kiosk flow
        |
        |  apiRequest() + Wayfinder helper
        v
POST /bff/master-data/lookup-cif
POST /bff/master-data/lookup-account
        |
        |  auth + active + password.changed + role + throttle:60,1 + CSRF + validation
        v
MasterDataLookupService
  - role ceiling
  - projection selection
  - strict account matching
  - balance-view audit
        |
        v
MasterDataClientInterface
  - MockMasterDataClient   (local/testing fixtures)
  - HttpMasterDataClient   (private bank master API)
        |
        v
MasterDataPayloadNormalizer -> MasterDataCustomer / MasterDataAccount DTOs
```

Key properties:

- Identifiers (`cif`, `norek`, `kdunit`) stay strings end to end so leading zeros survive.
- `saldo` stays a decimal string; it is never converted to a float.
- Responses are never cached or persisted. Sensitive JSON responses carry `Cache-Control: no-store, private`.
- Upstream hostnames, credentials, and raw error messages never reach the browser.
- Every successful balance-exposing lookup by a staff session writes an `activity_logs` row.

### Core files

| Path                                                  | Responsibility                                                            |
| ----------------------------------------------------- | ------------------------------------------------------------------------- |
| `app/Services/MasterData/Contracts/`                  | `MasterDataClientInterface`                                               |
| `app/Services/MasterData/MockMasterDataClient.php`    | Deterministic local fixtures                                              |
| `app/Services/MasterData/HttpMasterDataClient.php`    | Live JSON `POST` client, retries, timeout mapping, production HTTPS guard |
| `app/Services/MasterData/MasterDataLookupService.php` | Role ceilings, projections, strict matching, audit logging                |
| `app/Services/MasterData/Data/`                       | Immutable `MasterDataCustomer` and `MasterDataAccount` DTOs               |
| `app/Services/MasterData/Support/`                    | Payload normalization and customer-name masking                           |
| `app/Enums/MasterDataProjection.php`                  | `pre_pin`, `deposit_only`, `kiosk`, `staff`                               |
| `app/Http/Requests/Bff/`                              | Input trimming and validation                                             |
| `app/Http/Controllers/Bff/`                           | The two BFF endpoint controllers                                          |
| `config/bpr.php`                                      | `bpr.master_data.*` configuration                                         |
| `routes/web.php`                                      | Authenticated `/bff/master-data/*` routes                                 |
| `openapi/openapi.yaml`                                | Endpoint and schema contract                                              |
| `resources/js/types/api.ts`                           | Handwritten exported TypeScript types                                     |
| `resources/js/routes/bff/master-data/index.ts`        | Generated Wayfinder helpers                                               |

---

## 2. Endpoints

Both endpoints are `POST` routes under the `web` middleware group with `['auth', 'active', 'password.changed', 'role:super_admin,admin,lobby_device', 'throttle:60,1']`. Requests must include the session cookie and the `X-XSRF-TOKEN` header; `apiRequest()` handles both.

| Endpoint                               | Purpose                                    | Default projection by role                                     |
| -------------------------------------- | ------------------------------------------ | -------------------------------------------------------------- |
| `POST /bff/master-data/lookup-cif`     | Find a customer and all accounts by CIF    | `staff` for Admin/Super Admin, `pre_pin` for Lobby Device      |
| `POST /bff/master-data/lookup-account` | Find the owning customer by account number | `staff` for Admin/Super Admin, `deposit_only` for Lobby Device |

### Request validation

| Endpoint         | Field            | Rules                                                               |
| ---------------- | ---------------- | ------------------------------------------------------------------- |
| `lookup-cif`     | `cif`            | Required string, 1..32 characters, `[A-Za-z0-9.-]`                  |
| `lookup-cif`     | `projection`     | Optional nullable enum: `pre_pin`, `deposit_only`, `kiosk`, `staff` |
| `lookup-account` | `account_number` | Required string, 4..32 characters, `[A-Za-z0-9.-]`                  |
| `lookup-account` | `projection`     | Optional nullable enum: `pre_pin`, `deposit_only`, `kiosk`, `staff` |

Inputs are trimmed before validation. Invalid input or an unknown projection returns `422 VALIDATION_ERROR` before role checks run. Leading zeros are preserved.

### Success envelope

Both endpoints return the standard envelope from [spec 0003](../specs/0003-api-contract-envelope/index.md):

```json
{
    "success": true,
    "message": "Data nasabah ditemukan.",
    "data": {},
    "meta": {
        "request_id": "550e8400-e29b-41d4-a716-446655440000"
    }
}
```

The success message is constant for both endpoints. The `data` shape depends on the resolved projection.

---

## 3. Projections and Security Matrix

`MasterDataProjection` is resolved server-side. The browser cannot widen its own access by sending a different value when the role ceiling forbids it.

| Projection     | Fields returned                                                                                                 | `saldo` | Unmasked names | Sibling accounts | Withdrawal   | Typical caller                                                     |
| -------------- | --------------------------------------------------------------------------------------------------------------- | ------- | -------------- | ---------------- | ------------ | ------------------------------------------------------------------ |
| `pre_pin`      | `cif`, `exists`, `masked_name`, `account_count`, `allowed_transactions: []`                                     | No      | No             | No               | No           | Lobby Device on CIF lookup before PIN                              |
| `deposit_only` | `matched_norek`, `kdunit`, `produk`, `produk_label`, `masked_name`, `allowed_transactions: ['deposit']`         | No      | No             | No               | No           | Lobby Device on account lookup without PIN                         |
| `kiosk`        | `cif`, `nama_cif`, full `accounts`, `allowed_transactions: ['deposit', 'withdrawal']`, optional `matched_norek` | Yes     | Yes            | Yes              | Yes          | Server-side post-PIN flow in Feature 10; explicit Admin inspection |
| `staff`        | `cif`, `nama_cif`, full `accounts`, optional `matched_norek`                                                    | Yes     | Yes            | Yes              | Not declared | Admin / Super Admin                                                |

### Role ceilings

| Role           | `lookup-cif`                                            | `lookup-account`                                             |
| -------------- | ------------------------------------------------------- | ------------------------------------------------------------ |
| `super_admin`  | `staff` by default; may request any projection          | `staff` by default; may request any projection               |
| `admin`        | `staff` by default; may request any projection          | `staff` by default; may request any projection               |
| `lobby_device` | `pre_pin` only; any other requested projection is `403` | `deposit_only` only; any other requested projection is `403` |
| No valid role  | `403 FORBIDDEN`                                         | `403 FORBIDDEN`                                              |

Notes:

- `kiosk` over HTTP is intended for explicit Admin inspection. The real kiosk flow unlocks it server-side only after Feature 10 verifies the customer's 6-digit PIN.
- Admin-requested `deposit_only` on `lookup-cif` has no account number to match, so it falls back to the first account. Treat this as an inspection convenience, not a verified account lookup.
- `lookup-account` requires an exact `norek` match. If the upstream customer payload does not contain the requested account number, the endpoint returns `404` rather than guessing.
- `pre_pin` and `deposit_only` strip `saldo`, `cif` on account lookup, `tanggal_buka`, unmasked names, sibling accounts, and withdrawal access.
- `masked_name` masks each word: 1 character -> `*`, 2..3 -> first character + `*`, 4+ -> first two characters + `*`. A blank name falls back to `Nasabah`.

---

## 4. Configuration

All settings live under `config/bpr.php` -> `bpr.master_data`.

| Environment variable               | Default             | Purpose                                                                      |
| ---------------------------------- | ------------------- | ---------------------------------------------------------------------------- |
| `MASTER_DATA_DRIVER`               | `mock`              | Active client: `mock` or `http`. Production must use `http`.                 |
| `MASTER_DATA_MOCK_FAIL_TRIGGERS`   | `false`             | Enables `999504` -> `504` and `999502` -> `502` fixtures outside production. |
| `MASTER_DATA_HTTP_BASE_URL`        | _(empty)_           | Bank master API base URL. Required when the driver is `http`.                |
| `MASTER_DATA_HTTP_CIF_PATH`        | `/customers/lookup` | Relative path for CIF lookups.                                               |
| `MASTER_DATA_HTTP_ACCOUNT_PATH`    | `/accounts/lookup`  | Relative path for account lookups.                                           |
| `MASTER_DATA_HTTP_CIF_KEY`         | `cif`               | JSON body key for the CIF value.                                             |
| `MASTER_DATA_HTTP_ACCOUNT_KEY`     | `account_number`    | JSON body key for the account number value.                                  |
| `MASTER_DATA_HTTP_AUTH_HEADER`     | `Authorization`     | Header that carries the bank API credential.                                 |
| `MASTER_DATA_HTTP_AUTH_SCHEME`     | `Bearer`            | Optional scheme prefix; leave empty for a raw token header.                  |
| `MASTER_DATA_HTTP_AUTH_TOKEN`      | _(empty)_           | Bank API credential. The auth header is omitted when this is blank.          |
| `MASTER_DATA_HTTP_TIMEOUT`         | `8`                 | Total request timeout per attempt, in seconds.                               |
| `MASTER_DATA_HTTP_CONNECT_TIMEOUT` | `3`                 | TCP connect timeout, in seconds.                                             |
| `MASTER_DATA_HTTP_RETRY_TIMES`     | `1`                 | Retry count. The client makes `1 + retry_times` total attempts.              |
| `MASTER_DATA_HTTP_RETRY_SLEEP_MS`  | `150`               | Delay between retries, in milliseconds.                                      |
| `MASTER_DATA_HTTP_VERIFY_TLS`      | `true`              | TLS certificate verification. Keep `true` outside local debugging.           |

### Driver selection

`AppServiceProvider` binds `MasterDataClientInterface` lazily on every resolution:

- `mock` -> `MockMasterDataClient`
- `http` -> `HttpMasterDataClient`
- anything else -> `InvalidArgumentException`

Because the binding is lazy, changing the driver and clearing config is enough; no controller or frontend change is required.

### Production requirements

- `APP_ENV=production` must use `MASTER_DATA_DRIVER=http`. The Docker template ships with `http` and a warning against `mock`.
- `MASTER_DATA_HTTP_BASE_URL` must be `https://...` in production. `HttpMasterDataClient` rejects plain `http://` base URLs with `502 BAD_GATEWAY`.
- Keep `MASTER_DATA_HTTP_VERIFY_TLS=true`.
- If the bank uses a private CA, mount it through `BANK_API_CA_CERT` in `.env.docker`. Compose mounts the file at `/etc/ssl/bank/bank-api-ca.crt`, and `docker/php/entrypoint.sh` installs it into the container trust store with `update-ca-certificates`.
- Never enable mock failure triggers in production. They are ignored when `app()->isProduction()` is true, but they should remain `false`.
- Clear cached configuration after changing any value (`php artisan config:clear` or rebuild/restart the container).

---

## 5. Mock Fixtures

The mock driver is deterministic and matches the `status` / `balasan` shape of `master-api-output-example.json`.

| Lookup                | Fixture                                                             | Result                                   |
| --------------------- | ------------------------------------------------------------------- | ---------------------------------------- |
| CIF `000101`          | Account `1001000101`, product `T` (Tabungan), `Budi Santoso`        | One account, `saldo` `5000000.00`        |
| CIF `000655`          | Accounts `1000655001` (`T`), `1000655002` (`D`), `1000655003` (`D`) | Three accounts, each `saldo` `123123.00` |
| Account `1001000101`  | Resolves to CIF `000101`                                            | Customer with one account                |
| Account `1000655002`  | Resolves to CIF `000655`                                            | Customer with three accounts             |
| Unknown CIF / account | Empty `balasan` with status `001`                                   | `404 NOT_FOUND`                          |
| `999504`              | Only when `MASTER_DATA_MOCK_FAIL_TRIGGERS=true` and non-production  | `504 GATEWAY_TIMEOUT`                    |
| `999502`              | Only when `MASTER_DATA_MOCK_FAIL_TRIGGERS=true` and non-production  | `502 BAD_GATEWAY`                        |

The mock driver is for local development, automated tests, and demos only. It fabricates customer identities and balances, so it must never serve a production lobby.

---

## 6. Error Mapping

All errors use the standard error envelope and fixed Indonesian messages. Upstream details are logged server-side only.

| Condition                                                                                                                                                                        | Status | Error code           |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ | -------------------- |
| Missing/invalid session                                                                                                                                                          | `401`  | `UNAUTHENTICATED`    |
| Unauthorized projection or user without a valid role                                                                                                                             | `403`  | `FORBIDDEN`          |
| Upstream HTTP `404`, `status.code` `001`/`004`, empty `balasan`, strict `norek` mismatch                                                                                         | `404`  | `NOT_FOUND`          |
| Wrong HTTP method                                                                                                                                                                | `405`  | `METHOD_NOT_ALLOWED` |
| Invalid request body or projection                                                                                                                                               | `422`  | `VALIDATION_ERROR`   |
| More than 60 requests per minute per user                                                                                                                                        | `429`  | `RATE_LIMITED`       |
| Missing/invalid config, non-HTTPS production URL, non-timeout connection failure, non-200 upstream response, malformed JSON/structure, invalid `saldo`, unexpected `status.code` | `502`  | `BAD_GATEWAY`        |
| Upstream timeout                                                                                                                                                                 | `504`  | `GATEWAY_TIMEOUT`    |

Every response carries `X-Request-Id` and `Cache-Control: no-store, private`. Domain exceptions pass an empty message to `HttpException`, so `ApiExceptionRenderer` never leaks bank hostnames, tokens, or raw upstream text.

---

## 7. Audit Behavior

Every successful lookup whose resolved projection exposes balances (`staff` or `kiosk`) writes an `activity_logs` row:

| Column            | Value                                                                                                      |
| ----------------- | ---------------------------------------------------------------------------------------------------------- |
| `actor_user_id`   | Authenticated staff user ID                                                                                |
| `actor_role_id`   | Staff role ID                                                                                              |
| `lobby_device_id` | `null`                                                                                                     |
| `action`          | `master_data.balance_viewed`                                                                               |
| `target_type`     | `customer`                                                                                                 |
| `target_id`       | Customer CIF                                                                                               |
| `ip_address`      | Request IP                                                                                                 |
| `user_agent`      | Truncated to 512 characters                                                                                |
| `metadata`        | `lookup_type`, actual `projection`, `account_count`, `request_id`, `description`, optional `matched_norek` |

Audit metadata never contains `saldo`, `nama_cif`, `nama_rek`, or `nama_rekening`.

Notes:

- `pre_pin` and `deposit_only` lookups are not balance views and do not write this audit row.
- Failed or forbidden lookups do not write audit rows.
- Server-side post-PIN `projectCustomer()` calls in Feature 10 are outside the HTTP lookup path; Feature 10 owns any additional kiosk audit trail it needs.
- The row is written after the upstream lookup succeeds, so a `502`/`504` does not create a false balance-view record.

---

## 8. Frontend Usage

Use the generated Wayfinder helper with `apiRequest()` from `@/lib/apiClient`. Do not use raw `fetch`, and never reference `MASTER_DATA_*` values in browser code.

```ts
import { apiRequest } from '@/lib/apiClient';
import { lookupCif, lookupAccount } from '@/routes/bff/master-data';
import type { MasterDataLookupData } from '@/types/api';

const result = await apiRequest<MasterDataLookupData>(lookupCif(), {
    body: {
        cif: '000655',
        projection: 'pre_pin',
    },
});

if (!result.ok) {
    // result.message is already an Indonesian, user-safe message.
    return;
}

// Narrow the union before reading projection-specific fields.
const data = result.data;
```

Account lookup uses the same pattern:

```ts
const result = await apiRequest<MasterDataLookupData>(lookupAccount(), {
    body: { account_number: '1000655002' },
});
```

`apiRequest()` handles the session cookie, `X-XSRF-TOKEN`, `Accept`, `X-Requested-With`, request IDs, aborts, and error normalization. The generated helper definitions live in `resources/js/routes/bff/master-data/index.ts`; regenerate Wayfinder helpers after route changes rather than editing them by hand.

Exported types in `resources/js/types/api.ts`:

- `MasterDataProjection`
- `MasterDataTransactionType`
- `LookupCifRequest`
- `LookupAccountRequest`
- `MasterDataPrePinData`
- `MasterDataDepositOnlyData`
- `MasterDataAccountData`
- `MasterDataFullData`
- `MasterDataLookupData`

`MasterDataLookupData` is a union. Check which fields exist before rendering balances or account lists.

---

## 9. Live Cutover Checklist

1. Confirm the bank's final CIF/account endpoint paths, JSON body keys, auth header/scheme, token, and TLS requirements.
2. Set `MASTER_DATA_DRIVER=http`.
3. Set `MASTER_DATA_HTTP_BASE_URL` to the bank's `https://` base URL.
4. Set `MASTER_DATA_HTTP_AUTH_TOKEN` and, if needed, adjust `MASTER_DATA_HTTP_AUTH_HEADER` / `MASTER_DATA_HTTP_AUTH_SCHEME`.
5. Keep `MASTER_DATA_HTTP_VERIFY_TLS=true`. For a private bank CA, mount it with `BANK_API_CA_CERT` and restart `app` so the entrypoint installs it.
6. Confirm `MASTER_DATA_MOCK_FAIL_TRIGGERS=false`.
7. Review timeouts and retry counts for the branch LAN. The default is two total attempts with an 8-second timeout per attempt.
8. Clear config cache and restart the `app` container.
9. Smoke test with a known CIF and a known account number while authenticated:
    - `200` with `Data nasabah ditemukan.`
    - `Cache-Control: no-store, private`
    - expected projection for the role
    - one `master_data.balance_viewed` row for a `staff` or `kiosk` lookup
10. Smoke test failures: unknown CIF -> `404`, unreachable upstream -> `502`, timeout -> `504`.
11. Confirm logs contain operation context but no tokens, balances, or customer names.
12. Remove or rotate any temporary test credentials.

No database migration is required for this feature. It adds no tables and persists no bank customer data.

---

## 10. Tests and Verification

Run the focused master data suite:

```bash
php artisan test --compact \
  tests/Feature/MockMasterDataClientTest.php \
  tests/Feature/HttpMasterDataClientTest.php \
  tests/Feature/MasterDataPayloadNormalizerTest.php \
  tests/Feature/MasterDataLookupServiceTest.php \
  tests/Feature/MasterDataBffEndpointsTest.php \
  tests/Feature/MasterDataFoundationTest.php \
  tests/Unit/MasterDataFoundationTest.php
```

Expected: **41 tests / 495 assertions** pass.

Run the full project gate:

```bash
composer ci:check
pnpm run check
```

`composer ci:check` covers Pint, PHPStan, Pest, Vitest, OpenAPI type sync, and `vue-tsc`. `pnpm run check` covers formatting and linting. The full Pest suite currently reports **151 tests / 1255 assertions**.

Useful targeted checks:

```bash
pnpm run api:check   # open-api.d.ts matches openapi/openapi.yaml
pnpm run types:check # vue-tsc
pnpm test            # Vitest
```

If you change `openapi/openapi.yaml`, regenerate types with `pnpm run api:types`. If you change routes/controllers, regenerate Wayfinder helpers. Do not hand-edit generated files.

---

## 11. Troubleshooting

| Symptom                                  | Likely cause                                               | Action                                                                                   |
| ---------------------------------------- | ---------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| `502` on every lookup with driver `http` | `MASTER_DATA_HTTP_BASE_URL` blank or invalid               | Set a valid HTTPS base URL and clear config cache                                        |
| `502` after switching to production      | Base URL still uses `http://`                              | Use `https://`; production rejects plain HTTP                                            |
| TLS certificate error                    | Bank uses a private CA                                     | Mount `BANK_API_CA_CERT` and restart `app`; keep `verify_tls=true`                       |
| `401` from a kiosk page                  | Session expired or missing CSRF token                      | Use `apiRequest()` and re-authenticate                                                   |
| `403` for a kiosk lookup                 | Requested a projection outside the role ceiling            | Omit `projection` or use `pre_pin`/`deposit_only` as appropriate                         |
| `404` for an account that exists         | Upstream payload does not contain that exact `norek`       | Verify the account number and upstream response; matching is strict                      |
| Balances appear for a kiosk before PIN   | A caller requested `kiosk` or `staff` with a staff session | Expected for Admin inspection; kiosk HTTP callers are locked to `pre_pin`/`deposit_only` |
| No audit row after a staff lookup        | Lookup failed, or projection was `pre_pin`/`deposit_only`  | Check the response status and resolved projection                                        |
| Mock still returns data in production    | `MASTER_DATA_DRIVER=mock`                                  | Set `http`; the Docker template already does                                             |

---

## 12. Related Documentation

- [Spec 0004: Master Data BFF Bridge](../specs/0004-master-data-bff-bridge/index.md)
- [Spec 0004 verification](../specs/0004-master-data-bff-bridge/verify.md)
- [Master data bridge review, 2026-12-06](../reviews/2026-12-06-master-data-bridge.md)
- [Spec 0003: API contract and response envelope](../specs/0003-api-contract-envelope/index.md)
- [Docker, Nginx & LAN HTTPS guide](docker-nginx-https.md)
- [Release v0.3.0](../releases/v0.3.0.md)
- [Release v0.4.0](../releases/v0.4.0.md)
