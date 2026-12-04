# 0003. API Contract and Response Envelope (Rationale)

## Context

This application combines standard Inertia v3 full page navigation (such as login, back office pages, and kiosk shell views) with JSON Backend for Frontend (BFF) endpoints living inside `routes/web.php` under session and CSRF protection (such as customer CIF validation, kiosk PIN verification, thermal slip printing, balance lookups, and log viewers across Features 5 through 17). Because Inertia v3 removed Axios and relies on either Inertia page visits or standalone HTTP calls, calling `web.php` JSON endpoints without a unified contract risks mismatched payload shapes, inconsistent Laravel exception JSON (`{message, errors}` vs `{message, exception, trace}`), missing Indonesian user messages, and silent TypeScript drift between backend controllers and Vue components.

At the same time, `scope-plan.md` requires strict supply chain discipline (minimal, audited packages), Indonesian user facing messages, zero leakage of internal error details or customer PII in responses, and keeping Inertia v3 page redirects working seamlessly alongside JSON BFF calls.

## Options considered

### Option 1: Hand authored OpenAPI 3.1 YAML (`openapi/openapi.yaml`) with `openapi-typescript` codegen, `ApiResponse` trait plus `X-Inertia` safe exception normalization, and a typed native `fetch` client

Maintain an explicit OpenAPI 3.1 YAML document in `openapi/openapi.yaml`, generate TypeScript types (`resources/js/types/open-api.d.ts`) using `openapi-typescript`, standardize all backend JSON responses and normalized exceptions through `App\Http\Concerns\ApiResponse` and `App\Enums\ApiErrorCode` (skipping requests carrying `X-Inertia`), and wrap native `fetch` in `resources/js/lib/apiClient.ts` integrated with Wayfinder route helpers.

**Pros**:

- Contract changes are explicit and reviewable in `openapi/openapi.yaml` before controllers or Vue callers land, fitting the Tracer Bullet workflow.
- Generates exact TypeScript types directly from the OpenAPI schema with zero runtime browser dependencies and zero third party Composer packages.
- Preserves Inertia v3 page visits while giving every JSON endpoint consistent `success`, `message`, `data`/`error`, `meta.request_id`, and `Cache-Control: no-store` semantics.

**Cons**:

- Requires developers to update `openapi/openapi.yaml` and run `pnpm run api:types` whenever BFF endpoints or schemas change.
- Adds `openapi-typescript` as a build time npm devDependency.

### Option 2: Code first PHP reflection OpenAPI generation (`dedoc/scramble`) with Inertia `useHttp` wrappers

Install a Laravel reflection package such as `dedoc/scramble` to generate OpenAPI JSON dynamically from PHP controllers and `FormRequest` classes, and wrap Inertia v3's `useHttp` composable for frontend JSON calls.

**Pros**:

- Reduces manual YAML maintenance by inferring schemas directly from PHP code.
- `useHttp` integrates loading and progress state for component level calls out of the box.

**Cons**:

- Introduces a large third party Composer package against the project's minimal dependency guideline, and couples contract accuracy to static docblock inference rather than contract first design.
- `useHttp` is designed around component reactive state, making non component service calls and binary PDF/blob checks less ergonomic than a standalone `fetch` helper.

### Option 3: Hand authored OpenAPI JSON with manual TypeScript interfaces and untouched Laravel exception handler

Write an OpenAPI JSON file and manually maintain matching TypeScript interfaces in `resources/js/types/`, wrapping only explicit controller returns with `ApiResponse`.

**Pros**:

- Zero new npm or Composer dependencies.
- Minimal setup effort for Feature 4.

**Cons**:

- Manual TypeScript types inevitably drift from OpenAPI schemas across 13 downstream slices.
- Leaving Laravel's default exception JSON untouched leaks stock `{message, errors}` or debug payloads that break the discriminated `success: false` frontend contract.

## Rationale

Option 1 gives the strongest contract guarantees with the smallest runtime footprint. Hand authoring `openapi/openapi.yaml` makes every BFF endpoint contract explicit during `/architect` and `/develop` reviews, while `openapi-typescript` turns that specification directly into compiler checked TypeScript types (`resources/js/types/open-api.d.ts`) without shipping any third party HTTP or validation library to the browser. Using native `fetch` inside `resources/js/lib/apiClient.ts` honors Inertia v3's removal of Axios while cleanly supporting Wayfinder route helpers, CSRF cookies, and deterministic handling of `401`, `419`, network drops, and non JSON proxy errors.

On the backend, placing `ApiResponse` on `Controller` and isolating `bootstrap/app.php` exception normalization behind `$request->is('bff/*') && ! $request->header('X-Inertia')` solves the two classic failure modes in Laravel + Inertia apps: stock framework exceptions (`401`, `403`, `404`, `405`, `419`, `422`, `429`, `500`) breaking the JSON envelope, and JSON exception rendering accidentally intercepting Inertia page submissions or starter kit Fortify and WebAuthn routes (such as `useTwoFactorAuth` and `.well-known/passkey-endpoints`). Excluding generated `resources/js/types/open-api.d.ts` from `vite.config.ts` lint and format rules keeps `vp check` clean alongside `openapi-typescript` output, while `symfony/yaml` (already present in `vendor/`) and Pest conformance assertions give immediate automated drift protection in CI without heavyweight runtime OpenAPI middleware.
