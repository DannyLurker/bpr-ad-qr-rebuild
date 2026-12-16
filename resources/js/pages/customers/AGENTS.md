# Customer lookup pages

`BalancePinLookup.vue` composes the customer balance and PIN status cards with the lookup and reset dialogs. Keep request and page state in `resources/js/composables/useCustomerBalancePinLookup.ts`.

Render account and balance fields only from the Super Admin BFF projection. Keep returned bank data in memory and do not persist it. Customer PIN status comes from the local PIN status endpoint; never show PIN values or hashes.

_Drafted by /sync from the introducing change, worth a quick human pass._
