# EasyInvoice Core Phase Tracker

## Status

- Current phase: Phase 10 — credit notes and controlled cancellation
- Overall status: complete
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

## Verification summary

- PHPStan: clean at repository strictness in single-process mode
- Pest final: 233 passed, 6,003 assertions; one pre-existing risky architecture case with no matching index-controller subjects
- Credit/cancellation slice: controller, migration, calculator, correction, cancellation, payment, PDF, email, and dashboard coverage passing
- Vitest: 27 passed
- TypeScript and production Vite build: passed
- Dependency audits: no Composer or npm production vulnerabilities
- Browser runtime: credit draft → issue → corrective email defaults/history → adjusted original settlement and eligible invoice → cancel → retained PDF passed; document filters, Assistant, and Settings also passed with no console warnings or errors
- PDF: corrective A4 output and retained cancelled-invoice artifact were exercised; corrective content uses immutable snapshots and original-document lineage

## Environment note

The default PHPStan worker requires a local TCP socket. Both the baseline and final `make check` passed with the approved local permission, and focused PHPStan checks also pass in single-process `--debug` mode.

## Decisions

- Invoicing and assistant coexist; invoicing owns `/dashboard` and the assistant owns `/assistant`.
- Schema is multi-company-ready; MVP UI exposes one active company.
- No legacy-data import is included.
- MVP invoices are standard Czech CZK invoices only.
- Deferred modules remain outside this delivery.
- Credit notes and controlled cancellation are complete; proformas and advance invoices remain the next deferred dependency slice.
