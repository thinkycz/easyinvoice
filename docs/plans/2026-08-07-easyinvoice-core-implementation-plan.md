# EasyInvoice Core Implementation Plan

## Phase 1: Product shell and company scope

- Relocate the assistant entry page to `/assistant` while preserving conversation and agent endpoints.
- Add company, membership, active-company state, shared props, ownership helpers, onboarding, navigation, and shared UI primitives.

## Phase 2: Clients

- Add company-scoped client model, validation, list/search/filter, create, detail, edit, archive, and restore.

## Phase 3: Projects

- Add company/client-scoped project model, validation, list/filter, create, detail, edit, and lifecycle statuses.

## Phase 4: Invoice drafts

- Add fixed-point calculator, invoice/item persistence, server-authoritative totals, list/filter, editor, detail, update, and draft deletion.

## Phase 5: Issue and PDF

- Add transactional monthly sequencing, immutable snapshots, draft-to-issued transition, private mPDF rendering, and authorized download.

## Phase 6: Payments and dashboard

- Add mark-paid/undo-payment transitions and invoice dashboard KPIs, recent invoices, overdue state, and shortcuts.

## Phase 7: Verification

- Run targeted Pest and Vitest coverage during each phase.
- Run formatting, architecture/static analysis, unit/feature suites, type-check, build, browser smoke, and rendered PDF inspection.

## Phase 8: Manual invoice email delivery

- Add company-scoped delivery attempts, queued snapshot-PDF sending, editable Czech defaults, and delivery history.

## Phase 9: Payment ledger and partial payments

- Replace the single-payment mutation path with auditable payment records, derived settlement balances, partial and excess payments, and reversible corrections.
- Preserve the draft/issued/paid lifecycle while deriving unpaid, partial, settled, and overpaid presentation from active payments.
- Update invoice detail, list filtering, dashboard balances, and email defaults without changing immutable issued PDFs.

## Phase 10: Credit notes and controlled cancellation

- Add standard-invoice and credit-note document types, corrective-document lineage, immutable cancellation audit fields, and linked corrective items.
- Support positive correction entry with authoritative negative persisted totals, original-line caps, transactional issuing, and type-aware immutable PDFs and emails.
- Recalculate settlement against the original invoice's adjusted total while retaining payment and correction audit history.
- Allow controlled internal cancellation only for eligible unsent, unpaid invoices, without reusing their number or deleting their artifacts.
- Add corrective-document UI, filters, dashboard netting, three-locale copy, and focused browser coverage.

## Phase 11: Proforma foundation and final settlement

- Status: implemented and verified on 2026-08-08.
- Add company-scoped proformas with nullable tax date, an independent `9YYMMNNN` sequence, immutable snapshot PDF/email delivery, audited cancellation, and payment-ledger support.
- Convert a paid or partially paid proforma into one editable standard-invoice draft while retaining company, client, currency, and source-document lineage.
- Allocate active proforma payments oldest-first when the final invoice issues, without copying payment rows or weakening issued-document immutability.
- Extend settlement, dashboard, PDF, email, list/detail UI, and three-locale contracts with applied-advance and open-proforma behavior.
- Warn VAT-paying companies that received advances require tax-document processing.

## Phase 12: Czech tax documents for received advances

- Status: implemented and verified on 2026-08-08.
- Automatically issue an immutable, officially numbered Czech VAT document for each qualifying VAT-payer proforma payment, including proportional mixed-rate allocation and full overpayment documentation.
- Issue an exact linked negative correction when an unallocated documented payment is reversed.
- Persist payment/document lineage, immutable VAT lines, and final-invoice VAT settlement by rate without copying or mutating payment records.
- Queue snapshot-based Czech PDF delivery after commit and surface missing recipients, terminal failures, uncovered historical payments, and VAT-status mismatches in a company-scoped compliance queue.
- Keep historical generation explicit, block already-issued final invoices for manual review, and leave non-VAT proforma payments outside the compliance queue.

## Phase 13: Advance refunds and audited VAT corrections

- Status: implemented and verified on 2026-08-08.
- Record completed partial and full refunds against unallocated proforma payments while preserving the original payment audit trail.
- Derive commercial settlement, conversion, cancellation, and final allocation from gross receipts less active refunds.
- Issue immutable negative VAT corrections for VAT-payer refunds and exact positive corrections when an erroneous refund record is reversed.
- Normalize advance-correction lineage so one original tax document can retain payment-reversal and multiple refund-related corrections.
- Keep issued-final refunds, standard-invoice overpayment refunds, manual VAT adjustments, and bank execution deferred.

## Implementation Constraints

- Use core scaffolding commands after dependencies are installed, then adapt generated code to the Inertia web conventions.
- Every controller requires a mirrored feature test.
- Every model requires explicit getters, casts, `querySelect()`, and `scopeSearch()`.
- Every business query is scoped explicitly through the authenticated user's active company membership.
- Multi-step writes are transactional; i18n keys are added to all three locales.
- The existing assistant must remain behaviorally intact.
