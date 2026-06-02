# FrontAccounting-style logic checklist

This ERP is aligned with FrontAccounting (FA) patterns: validate first, post atomically, show success only after confirmed save.

## Rules (must pass)

| Rule | Status | Where |
|------|--------|--------|
| Debits = credits before GL journal post | OK | `JournalEntry.tsx` → `postBankingJournal` |
| Banking posts use DB transaction | OK | `BankingTransactionService.php` |
| Sales order header + lines atomic | OK | `POST /api/sales-orders/post-with-details` |
| Success dialog only after verified save | OK | Sales order entry/update, customer payments |
| API errors shown in dialog (not silent) | OK | `MessageDialogContext`, `AddedConfirmationModal` |
| Company Setup flags gate modules | OK | Manufacturing, Fixed Assets, Dimension |
| Fiscal year reference numbering | OK | `TransactionReferenceService` |
| Closed FY blocks entry (forms) | Partial | Sales/payment forms validate dates |

## How to test (quick)

1. **Sales order** – Add order with 1+ lines → Save → Success only if order appears in inquiry.
2. **Turn off auto reference** – Company Setup → uncheck auto increase → reference manual, no fake number.
3. **Dimension module** – Optional Modules → Dimension → save → sidebar shows/hides Dimension.
4. **Journal** – Unbalanced lines → error, no success page.
5. **Customer payment** – Save without customer → error dialog, no success.

## Frontend helpers

- `src/utils/transactionSave.ts` – `runTransactionSave()` wraps API calls; never treats failures as success.
- `src/context/MessageDialogContext.tsx` – `showError` / `showSuccess` for FA-style messages.

## Backend services (atomic posting)

- `app/Services/Banking/BankingTransactionService.php`
- `app/Services/Sales/SalesOrderPostingService.php`
- `app/Services/Accounting/AllocationService.php`
- `app/Services/Accounting/VoidTransactionService.php`

## Remaining work (other screens)

Many maintenance forms still use `AddedConfirmationModal` with `addFunc={async () => {}}` after save in the same handler. That is OK if `setOpen(true)` runs only after a successful API call. New transaction screens should use `runTransactionSave` + `showError` like sales orders.
