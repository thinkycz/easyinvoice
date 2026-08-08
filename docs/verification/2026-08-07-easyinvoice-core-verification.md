# EasyInvoice Core Verification

## Completion claim

The MVP supports the complete company → client → optional project → draft → issue → snapshot PDF → paid/reversed workflow, while preserving the existing assistant, conversations, authentication, locale switching, and settings.

Phase 8 adds repeatable manual email delivery for issued and paid invoices, using editable Czech defaults, the immutable private PDF, queued after-commit sending, and company-scoped attempt history.

Phase 9 replaces flag-only payment handling with a company-scoped, append-only ledger. It supports partial payments, exact settlement, overpayments, audited reversals, deterministic settlement dates, safe mark-paid/undo shortcuts, remaining-balance dashboard totals, and settlement filters. The implementation is ready for review.

Phase 10 adds credit notes with original-document and original-line lineage, capped negative corrections, adjusted settlement balances, snapshot-based corrective PDFs and emails, plus guarded internal cancellation with immutable audit fields. The implementation is ready for review.

## Fresh evidence

- `vendor/bin/phpstan analyse --memory-limit=1G --debug`: passed with no errors.
- `APP_ENV=testing php -d zend.assertions=1 -d memory_limit=1G vendor/bin/pest --no-coverage`: 199 passed, 4,645 assertions, one pre-existing risky no-op architecture case.
- `npm run type-check`: passed.
- `npm run build`: passed.
- `npm run test:unit`: 6 files and 26 tests passed.
- Composer audit/platform/strict validation and npm production audit: passed with zero vulnerabilities.
- `npx playwright test tests/e2e/invoicing.spec.ts --project=chromium`: passed.
- Generated invoice PDF: valid one-page A4 PDF, rendered to PNG and visually checked for content, spacing, alignment, legibility, and glyph integrity.
- Pre-email baseline `make check`: passed.
- `InvoiceEmailControllerTest`: 7 tests and 40 assertions passed.
- Focused PHPStan single-process analysis: passed with no errors.
- Vue `npm run type-check`: passed after the composer/history implementation.
- Browser runtime verification: issue → compose → send → history → resend → paid resend eligibility passed; two deliveries rendered newest-first with no application console errors.
- Final `make fix` and `make check`: passed; PHPStan, formatting, audits, type-check, production build, 26 Vitest tests, and 206 Pest tests with 5,067 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.
- Payment-focused controller, service, migration, dashboard, invoice, email, and parity checks: 18 tests and 130 assertions passed.
- Local MySQL migration: `2026_08_08_044209_create_invoice_payments_table` ran successfully in batch 3; the existing paid runtime invoice appeared as settled through its backfilled ledger entry.
- Payment-ledger browser workflow: created and issued an invoice, recorded a 400 CZK partial payment, verified 600 CZK remaining and the Czech remaining-balance email default, settled with the shortcut, added a 50 CZK overpayment, reversed it with an audit reason, reversed settlement back to partial, then settled the exact remainder again.
- Payment browser regressions: settlement filtering, Assistant, and Settings loaded successfully; browser diagnostics contained no warnings or errors.
- Final phase 9 `make fix` and `make check`: passed; PHPStan, formatting, dependency audits, type-check, production build, 26 Vitest tests, and 218 Pest tests with 5,557 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.
- Credit/cancellation browser workflow: created a partial credit note against an issued paid invoice, issued it with the next shared monthly number, verified its negative totals and original-document reference, inspected Czech corrective email defaults and attachment name, and verified the original invoice became explicitly overpaid against its adjusted total.
- Cancellation browser workflow: issued an eligible standard invoice, cancelled it with a required reason, verified its audit data and retained PDF, and confirmed payment and email actions disappeared. Credit-note filtering, Assistant, and Settings also loaded without browser console warnings or errors.
- Local MySQL migration: `2026_08_08_093732_add_corrections_and_cancellation_to_invoices` ran successfully.
- Final phase 10 `make fix` and `make check`: passed; PHPStan, formatting, dependency audits, type-check, production build, 27 Vitest tests, and 233 Pest tests with 6,003 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.

## Covered invariants

- Active-company membership is required and cross-company identifiers return 404.
- Archived clients cannot be selected for new invoices; projects must match company and client.
- Server totals ignore frontend totals and use line-level fixed-point rounding.
- Non-VAT companies are forced to 0% VAT.
- Only drafts can change or be deleted.
- Issue locks the draft, allocates `YYMMNNN`, records snapshots, and makes the invoice immutable.
- PDF content uses snapshots and is stored on the private disk.
- Payment totals use integer cents and derive unpaid, partial, settled, and overpaid independently from document lifecycle status.
- Payments are append-only; corrections retain the original row plus reversing user, timestamp, and reason.
- Invoice lifecycle and `paid_at` are recalculated from active payments, including backdated payments and reversals.
- Mark-paid records only the outstanding balance, and undo is limited to one sole active shortcut payment.
- Cross-company payment and invoice identifiers remain hidden; drafts reject payment mutations.
- Dashboard unpaid and overdue amounts sum remaining balances while counts remain invoice counts.
- Payment and reversal do not change issued PDF bytes, snapshots, totals, numbering, or email-delivery records.
- Overdue is derived from an issued invoice whose due date is before today.
- Draft invoices cannot be emailed; issued and paid invoices can be sent repeatedly without lifecycle changes.
- Each attempt stores its recipient, Reply-To, exact subject/body, initiating user, and queued/sent/failed state.
- Email recipient defaults come from the client snapshot while Reply-To uses the current company address at send time.
- Queued mail uses the configured application sender, three bounded attempts, and the immutable snapshot-based PDF.
- Cross-company invoice identifiers remain hidden and transport errors are not exposed in stored user-facing failure text.
- Credit notes retain immutable links to the corrected invoice and source lines, use the shared invoice sequence, and cannot exceed the remaining net, VAT, or gross value of any source line.
- Corrective values are entered positively but persisted and rendered as negative differences; issued correction snapshots remain independent of later company or client changes.
- Original-invoice settlement uses issued credit notes to derive adjusted total, remaining balance, and overpayment without mutating the original PDF or payment ledger.
- Internal cancellation is limited to eligible standard invoices with no active payment, issued correction, or accepted/queued email; it preserves numbering and artifacts while recording actor, time, and reason.
- Cancelled invoices are excluded from revenue, unpaid, and overdue metrics and cannot be paid, emailed, corrected, or regenerated if no PDF artifact exists.

## Remaining scope

Payment editing/deletion, refunds, receipts, attachments, payment emails, and bank matching remain deferred. Proformas and advance invoices are now the next dependency slice. CC/BCC, contacts, reusable templates, automatic sends, reminders, provider webhooks, bounce tracking, public invoice links, and jurisdiction-specific production review of corrective-document copy remain deferred.
