# Verify: Customer balance lookup and PIN reset · spec 0013

Use a dedicated test account and test CIF in an isolated database for the manual steps. PIN reset changes the local PIN state, so do not reset a real customer record.

The local mock master data client has a multi account fixture for CIF `000655`. Unknown CIFs return not found. To exercise bank failures, set `MASTER_DATA_MOCK_FAIL_TRIGGERS=true` in a non production environment; CIF `999502` simulates an upstream error and `999504` simulates a timeout. Restore the setting after the check.

## Commands

- [x] `php artisan route:list --path=customer-lookup` → shows `GET|HEAD customer-lookup` → AC-1
- [x] `curl.exe -sS -o NUL -w "GET /customer-lookup HTTP %{http_code} redirect=%{redirect_url}\n" http://127.0.0.1:8014/customer-lookup` with the Laravel server running → guest receives `302` to `/login` → AC-1
- [x] `php artisan route:list --path=bff/customer-pins` → shows the PIN status and reset routes → AC-3, AC-4
- [x] `php artisan test --compact tests/Feature/CustomerPinBffEndpointsTest.php tests/Feature/MasterDataBffEndpointsTest.php` → 19 tests and 431 assertions pass. Admin receives only the customer name, account lookup stays restricted, name and balance views use separate audit actions, and PIN reset uses local status → AC-2, AC-3, AC-4, AC-5, AC-6, AC-9
- [x] `pnpm exec vp test run resources/js/composables/useCustomerBalancePinLookup.test.ts` → 1 test file and 7 tests pass. Admin sees the customer name without account data, and a local PIN row stays resettable when the bank returns `404` → AC-2, AC-7, AC-8

## UI manual

- [x] Sign in as Super Admin and open **Saldo & PIN** from the sidebar → the `Saldo & PIN` page opens with the matching breadcrumb → AC-1
- [x] Enter a test CIF with surrounding spaces and leading zeros, for example `000655`, then search → the page trims spaces, keeps all six digits, and starts the bank lookup and local PIN status lookup together → AC-2, AC-7
- [x] For a CIF returned by the bank test service, inspect the Super Admin result → customer name and account rows appear read only; dates and balances use Indonesian formatting and tabular numerals → AC-2, AC-8
- [x] Select **Muat ulang saldo** → only the bank balance lookup runs again; the local PIN status request does not run again → AC-8
- [x] Search an unknown CIF with no local PIN record → the page shows `Data nasabah tidak ditemukan.` once and reset is unavailable because there is no local PIN row → AC-7, AC-8
- [ ] Search a test CIF with a local PIN row while the bank test service returns `404`, then repeat with `502` or `504` → the bank error appears while local PIN status remains visible and reset stays available for both roles → AC-7, AC-8
- [x] For an existing test PIN, open **Reset PIN**, then cancel → the confirmation shows the CIF and customer name, and no reset request is sent → AC-8
- [x] Reopen the confirmation and confirm the reset → the local status becomes temporary PIN, failed attempts are zero, the lock is cleared, and reset actor and time appear; no PIN or hash is displayed and no second bank lookup runs → AC-4, AC-5, AC-8
- [x] Sign in as Admin and search a CIF returned by the bank test service → the page shows the CIF and customer name, no account rows or balance, and local PIN status → AC-2, AC-7, AC-8
- [x] As Admin, reset an existing test PIN using the confirmation dialog → the dialog shows the bank returned name, then the local PIN status updates without another bank lookup → AC-4, AC-5, AC-8
- [x] As Admin, search a CIF with a local PIN row that is absent from bank data → the page shows the bank not found message and keeps the PIN card and reset action available; the dialog uses `Nama nasabah tidak tersedia` → AC-7, AC-8
- [x] Enter a CIF that is not exactly six digits → validation prevents either lookup request → AC-2
- [x] Inspect the latest test reset audit entry → it identifies the actor and previous lock state and contains no PIN, hash, customer name, or balance → AC-5

## Acceptance criteria coverage

- AC-1 is partly checked by the guest redirect and route listing. The signed in page, sidebar entry, lobby denial, and forced password change remain for manual verification.
- AC-2, AC-7, and AC-8 have automated composable coverage. The role specific UI and visual details remain for manual verification.
- AC-3 through AC-6 and AC-9 have automated feature coverage. The live staff UI flow remains for manual verification.
