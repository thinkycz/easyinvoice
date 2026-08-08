# EasyInvoice Core Phase Tracker

## Status

- Current phase: Phase 13 — advance refunds and audited VAT corrections (active)
- Next phase: issued-final and direct-invoice refund reconciliation
- Overall status: active
- Last updated: 2026-08-08

## Completed phases

- [x] Product shell, `/assistant` relocation, company membership, active-company isolation, shared props, and onboarding
- [x] Company settings with Czech invoice and bank data
- [x] Client search, pagination, detail, create/edit, archive, and restore
- [x] Optional projects with statuses, client ownership, rates, and due-day overrides
- [x] Fixed-point PHP calculator, matching TypeScript preview fixture, invoice drafts/items, filters, detail, and draft deletion
- [x] Transactional monthly numbering, immutable snapshots, private mPDF generation, and authorized PDF download
- [x] Manual payment/reversal and invoice dashboard KPIs/recent/overdue presentation
- [x] Three-locale UI/backend parity, feature/unit/architecture tests, and browser workflow
- [x] Stable pre-email baseline (`make fix` and full `make check`)
- [x] Company-scoped email delivery records, queued notification, immutable PDF attachment, retries, and status tracking
- [x] Issued/paid invoice composer, editable Czech defaults, processing/error states, and newest-first delivery history

## Completed phase 9

- [x] Payment schema, compatibility backfill, enums, model, factory, and validation
- [x] Transactional settlement service with partial, settled, overpaid, and audited reversal behavior
- [x] Payment routes, controller coverage, invoice serialization, settlement filters, dashboard balances, and email defaults
- [x] Invoice-detail payment composer, history, reversal UI, shared types, and three-locale copy
- [x] Targeted tests, migration/runtime verification, `make fix`, `make check`, and browser workflow

## Phase 9 exit gate

- [x] Existing paid invoices are backfilled as exact `mark_paid` ledger entries
- [x] Partial, settled, overpaid, backdated, reversal, and safe shortcut behavior are covered
- [x] Invoice PDF bytes and email-delivery history remain independent of payment mutations
- [x] Full `make fix` and `make check` after final changes
- [x] Browser runtime verification of issue → partial → settle → overpay → reverse → settle

## Completed phase 10

- [x] Corrective-document schema, enums, model APIs, factory support, and migration compatibility
- [x] Positive-entry credit-note calculator with negative persisted totals and original-line caps
- [x] Transactional credit-note drafting and issuing with immutable original-invoice snapshots
- [x] Adjusted settlement totals after issued credit notes, including overpayment visibility
- [x] Controlled internal cancellation with payment, correction, and email-delivery guards
- [x] Type-aware immutable PDF and queued-email behavior
- [x] Credit-note editor/detail, correction links, cancellation audit, list filters, and dashboard net totals
- [x] Three-locale copy, targeted tests, full checks, and browser workflow

## Phase 10 exit gate

- [x] Multiple credit notes cannot exceed any original invoice line
- [x] Concurrent correction/cancellation/email operations preserve a single authoritative state
- [x] Issued credit notes are immutable and reference the original document in their PDF
- [x] Original invoice settlement reflects credits without changing original PDF bytes or payment history
- [x] Cancelled invoices keep their number and artifacts but leave revenue/outstanding totals
- [x] `make fix`, `make check`, MySQL migration verification, and browser workflow pass

## Completed phase 11

- [x] Proforma schema, independent sequence, allocation ledger, enums, models, factories, and compatibility migration
- [x] Draft, issue, payment, immutable PDF/email, and audited cancellation lifecycle
- [x] One-to-one conversion into an editable final-invoice draft
- [x] Oldest-first advance allocation and allocation-aware final settlement
- [x] Proforma/final relationships, warning states, filters, dashboard metric, and three-locale UI
- [x] Targeted tests, browser/PDF workflow, MySQL migration, `make fix`, and `make check`

## Phase 11 exit gate

- [x] Existing official numbering remains unchanged while proformas allocate independent `9YYMMNNN` numbers
- [x] One proforma produces at most one final invoice and requires a positive active payment
- [x] Final issuance allocates advances once without copying payments or permitting allocated-payment reversal
- [x] Proformas never affect revenue, standard receivables, or overdue totals
- [x] PDFs, email history, snapshots, and document relationships remain immutable and company-scoped
- [x] `make fix`, `make check`, MySQL migration verification, and browser workflow pass

## Phase 12 implementation

- [x] Company-scoped payment/document lineage, immutable advance VAT lines, and final VAT settlement schema
- [x] Official-sequence advance tax documents and linked automatic reversal corrections
- [x] Deterministic proportional mixed-rate calculator using integer cents and largest remainders
- [x] Atomic VAT-payer payment integration, snapshot consistency guard, automatic after-commit email, and non-VAT compatibility
- [x] Final-issue coverage guard and per-rate supply/advance/difference snapshots
- [x] Historical-payment compliance queue, explicit generation endpoint, review-only final-invoice cases, and delivery alerts
- [x] Unified list/detail/dashboard UI, private PDF/email variants, shared TypeScript contracts, and three-locale copy
- [x] Focused calculator, service, controller, migration, PDF/email, dashboard, architecture, type-check, and PHPStan verification
- [x] MySQL migrations, rendered original/correction/final PDF inspection, and browser workflow
- [x] Final `make fix` and `make check`

## Phase 12 exit gate

- [x] Every new qualifying VAT-payer proforma payment atomically creates one officially numbered immutable tax document
- [x] Reversal creates one exact negative correction while allocated payments remain locked
- [x] Final issuance is blocked until active qualifying payments are documented and persists signed VAT differences by rate
- [x] Historical records are never silently backfilled; eligible records are explicit and issued-final cases are review-only
- [x] Missing recipients and terminal failures remain visible without changing revenue, receivable, overdue, or payment balances
- [x] Final repository-wide checks complete

## Phase 13 implementation

- [x] Company-scoped completed-refund ledger and normalized multi-correction lineage
- [x] Net commercial settlement, cancellation, conversion, and allocation behavior
- [x] Automatic negative refund corrections and exact positive refund-reversal corrections
- [x] Refund routes, validation, detail UI, compliance queue, PDF/email variants, and three-locale copy
- [x] Migration, service, controller, concurrency, PDF/email, dashboard, and regression coverage
- [x] MySQL migration, rendered PDF inspection, browser workflow, `make fix`, and `make check`

## Phase 13 exit gate

- [x] Refunds cannot exceed the unallocated payment balance or cross company/final-allocation boundaries
- [x] Every VAT-payer refund and refund reversal atomically creates exactly one immutable corrective document
- [x] Commercial and VAT settlement use net receipts without mutating historical payments or Phase 12 PDFs
- [x] Fully refunded proformas can be cancelled and net-positive advances can still convert and allocate correctly
- [x] Compliance, delivery, browser, PDF, and repository-wide verification complete

## Verification summary

- PHPStan: clean at repository maximum strictness
- Pest final: 244 passed, 6,439 assertions; one pre-existing risky architecture case with no matching index-controller subjects
- Proforma slice: controller, migration, numbering, conversion, allocation, cancellation, payment, PDF, email, and dashboard coverage passing
- Vitest: 27 passed
- TypeScript and production Vite build: passed
- Dependency audits: no Composer or npm production vulnerabilities
- Browser runtime: proforma draft → issue → immutable PDF/email → partial payment → conversion → edited final → automatic advance allocation → direct settlement passed; allocated source payments and post-final source-payment actions were locked, sent email history survived proforma cancellation, dashboard isolation was correct, and Assistant loaded with no console errors
- PDF: proforma and final A4 output, dedicated filenames, immutable proforma bytes, snapshot content, source lineage, applied advance, and remaining balance were exercised
- Phase 12 MySQL: four migrations applied, including a runtime-discovered widening of `invoices.document_type` from 20 to 32 characters for `advance_tax_correction`.
- Phase 12 browser/PDF: mixed 21%/12% payment generated and emailed `2608002`; reversal generated exact negative correction `2608003`; a 2,000 CZK overpayment generated `2608004`; edited final invoice `2608005` showed 1,770 CZK commercial coverage, 45 CZK remaining, and signed 21%/12% VAT settlement against the full 2,000 CZK documented advance. All three rendered A4 documents were visually clean and browser diagnostics were empty.
- Final phase 12 `make fix` and `make check`: passed; maximum-level PHPStan, formatting, dependency audits, type-check, production build, 27 Vitest tests, and 261 Pest tests with 7,071 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.
- Phase 13 MySQL: both migrations applied after a live MySQL constraint-name check; the retry-safe correction-lineage migration preserved the existing Phase 12 reversal row 1:1 and created no refund rows.
- Phase 13 browser/PDF: mixed-rate proforma `92608004` received 150 CZK, refunded 40 CZK plus an erroneous 10 CZK refund, reversed the erroneous refund with an exact positive correction, and issued final invoice `2608010` with 110 CZK net advance coverage and 123 CZK remaining. Refund, reversal, and final PDFs rendered as clean one-page A4 documents with signed VAT lines and complete audit wording.
- Final phase 13 `make fix` and `make check`: passed; maximum-level PHPStan, formatting, audits, type-check, production build, 27 Vitest tests, and 273 Pest tests with 7,561 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.

## Environment note

The default PHPStan worker requires a local TCP socket. Both the baseline and final `make check` passed with the approved local permission, and focused PHPStan checks also pass in single-process `--debug` mode.

## Decisions

- Invoicing and assistant coexist; invoicing owns `/dashboard` and the assistant owns `/assistant`.
- Schema is multi-company-ready; MVP UI exposes one active company.
- No legacy-data import is included.
- MVP invoices are standard Czech CZK invoices only.
- Deferred modules remain outside this delivery.
- Credit notes, controlled cancellation, proformas, final advance allocation, and automatic advance-payment tax documents are implemented. Phase 13 adds pre-final advance refunds; issued-final refunds, direct-invoice refunds, and arbitrary manual VAT corrections remain deferred.
