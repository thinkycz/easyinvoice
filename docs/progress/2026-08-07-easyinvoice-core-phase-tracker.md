# EasyInvoice Core Phase Tracker

## Status

- Current phase: Phase 9 — payment ledger domain and settlement rules
- Overall status: complete and ready for review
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

## Verification summary

- PHPStan: clean at repository strictness in single-process mode
- Pest final: 218 passed, 5,557 assertions; one pre-existing risky architecture case with no matching index-controller subjects
- Email slice: 7 focused tests and 40 assertions passing
- Vitest: 26 passed
- TypeScript and production Vite build: passed
- Dependency audits: no Composer or npm production vulnerabilities
- Browser runtime: partial balance, remaining-amount email copy, settlement, overpayment, newest-first audited reversals, re-settlement, filters, Assistant, and Settings passed with no console warnings or errors
- PDF: rendered A4 output visually inspected; no clipping, overlap, broken glyphs, or alignment defects

## Environment note

The default PHPStan worker requires a local TCP socket. Both the baseline and final `make check` passed with the approved local permission, and focused PHPStan checks also pass in single-process `--debug` mode.

## Decisions

- Invoicing and assistant coexist; invoicing owns `/dashboard` and the assistant owns `/assistant`.
- Schema is multi-company-ready; MVP UI exposes one active company.
- No legacy-data import is included.
- MVP invoices are standard Czech CZK invoices only.
- Deferred modules remain outside this delivery.
- The next dependency slice is credit notes and cancellation; proformas and advance invoices remain after corrective documents stabilize.
