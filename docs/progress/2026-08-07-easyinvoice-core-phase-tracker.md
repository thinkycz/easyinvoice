# EasyInvoice Core Phase Tracker

## Status

- Current phase: Phase 11 — proforma foundation and final settlement (complete)
- Next phase: Phase 12 — Czech tax documents for received advances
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

## Verification summary

- PHPStan: clean at repository maximum strictness
- Pest final: 244 passed, 6,439 assertions; one pre-existing risky architecture case with no matching index-controller subjects
- Proforma slice: controller, migration, numbering, conversion, allocation, cancellation, payment, PDF, email, and dashboard coverage passing
- Vitest: 27 passed
- TypeScript and production Vite build: passed
- Dependency audits: no Composer or npm production vulnerabilities
- Browser runtime: proforma draft → issue → immutable PDF/email → partial payment → conversion → edited final → automatic advance allocation → direct settlement passed; allocated source payments and post-final source-payment actions were locked, sent email history survived proforma cancellation, dashboard isolation was correct, and Assistant loaded with no console errors
- PDF: proforma and final A4 output, dedicated filenames, immutable proforma bytes, snapshot content, source lineage, applied advance, and remaining balance were exercised

## Environment note

The default PHPStan worker requires a local TCP socket. Both the baseline and final `make check` passed with the approved local permission, and focused PHPStan checks also pass in single-process `--debug` mode.

## Decisions

- Invoicing and assistant coexist; invoicing owns `/dashboard` and the assistant owns `/assistant`.
- Schema is multi-company-ready; MVP UI exposes one active company.
- No legacy-data import is included.
- MVP invoices are standard Czech CZK invoices only.
- Deferred modules remain outside this delivery.
- Credit notes, controlled cancellation, proformas, and final advance allocation are complete; automatic advance-payment tax documents remain deferred to Phase 12.
