# EasyInvoice Core Source Summary

## Sources

- Approved migration plan supplied in the Codex task on 2026-08-07.
- Legacy implementation: `radekhulan/myinvoice`, including its schema, invoice specification, invoice workflow, editor behavior, calculator, sequencing, snapshots, and tenant membership.
- Destination conventions: `AGENTS.md`, `docs/guidelines.md`, architecture tests, existing Inertia pages/layouts, and shared UI components.

## MVP

- Keep the existing assistant and conversation behavior, moving its entry page to `/assistant`.
- Make `/dashboard` the invoicing overview.
- Add company membership and one active company per user.
- Deliver Czech company, client, optional project, and standard CZK invoice workflows.
- Support VAT-payer/non-VAT calculation, draft/issued/paid states, immutable issue snapshots, monthly numbering, private PDF generation, and manual payment reversal.
- Reimplement behavior only; do not import legacy data.

## Source Decisions

- Destination repository rules override legacy architecture and controller patterns.
- Invoicing is an Inertia web surface; no new JSON API is part of this MVP.
- The new app design system owns page styling. Legacy UI/CSS is reference-only.
- `Company`, `Client`, `Project`, and `Invoice` are the canonical domain terms.
- UI translations remain synchronized across Czech, English, and Slovak; MVP PDFs are Czech-only.
- Credit notes are separate numbered corrective documents linked to the original invoice and corrected lines; internal cancellation is an audited operational state, not a substitute for a corrective tax document.
- Issued credit notes reduce the original invoice's settlement basis without rewriting its immutable PDF or payment history.
- Proformas are non-tax payment requests with their own numeric `9YYMMNNN` sequence and may produce one linked final invoice after a positive payment.
- Final invoices allocate existing proforma payments instead of duplicating ledger rows.
- A VAT-payer proforma payment automatically creates an officially numbered Czech tax document with immutable payment, company, client, and VAT snapshots; an eligible reversal creates a linked exact negative correction.
- Full received amounts, including overpayments, are documented proportionally by VAT rate, while commercial final-invoice coverage remains capped and separate.
- Final invoices persist signed per-rate VAT settlement against all documented active advances; missing documents block issue.
- Completed pre-final refunds reduce the commercial advance through an immutable refund ledger while preserving gross payment history.
- VAT-payer refunds create signed negative corrections, and reversing an erroneous refund creates an exact positive correction within normalized multi-document lineage.

## Deferred

Legacy import, multiple-company UI, membership roles, custom numbering, ARES/VIES, foreign currencies and tax modes, issued-final and direct-invoice refunds, arbitrary manual VAT corrections, banking, recurring billing, purchases, tax/reporting, CRM, documents, and auxiliary modules.

## Tooling Gap

Laravel Boost's `search-docs` tool and the referenced `inertia-vue-development` skill were not exposed in this session. Installed source, repository conventions, and official Laravel 13/Inertia 3 documentation are the fallback sources.
