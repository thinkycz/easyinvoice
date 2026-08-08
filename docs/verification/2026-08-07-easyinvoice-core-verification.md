# EasyInvoice Core Verification

## Completion claim

The MVP supports the complete company → client → optional project → draft → issue → snapshot PDF → paid/reversed workflow, while preserving the existing assistant, conversations, authentication, locale switching, and settings.

Phase 8 adds repeatable manual email delivery for issued and paid invoices, using editable Czech defaults, the immutable private PDF, queued after-commit sending, and company-scoped attempt history.

Phase 9 replaces flag-only payment handling with a company-scoped, append-only ledger. It supports partial payments, exact settlement, overpayments, audited reversals, deterministic settlement dates, safe mark-paid/undo shortcuts, remaining-balance dashboard totals, and settlement filters. The implementation is ready for review.

Phase 10 adds credit notes with original-document and original-line lineage, capped negative corrections, adjusted settlement balances, snapshot-based corrective PDFs and emails, plus guarded internal cancellation with immutable audit fields. The implementation is ready for review.

Phase 11 adds independently numbered payable proformas, immutable proforma PDF/email delivery, audited cancellation, one-to-one conversion to editable final drafts, and oldest-first allocation of existing advance payments when the final invoice issues. The implementation is ready for review.

Phase 12 adds officially numbered Czech tax documents for qualifying VAT-payer proforma payments, exact reversal corrections, immutable VAT lines, final per-rate VAT settlement, automatic snapshot email delivery, and a historical/delivery compliance queue. The implementation is ready for Czech VAT professional review.

Phase 13 adds completed partial/full refunds for unallocated proforma payments, audited refund reversals, net commercial settlement, normalized multi-correction lineage, automatic signed VAT corrections, and company-scoped compliance reporting. The implementation is ready for Czech VAT professional review.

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
- Local MySQL migrations: the allocation table, retry-safe proforma invoice/sequence migration, and cancelled-email timestamp migration applied successfully. Existing official counters were backfilled as official.
- Proforma browser workflow: created a VAT-payer company and client, issued 92608001, verified Czech email defaults and the proforma PDF filename, recorded a 400 CZK partial advance, converted to an editable client-locked final draft, changed its total, issued official invoice 2608001, observed the 400 CZK oldest-first allocation and 1,052 CZK remainder, then settled the direct remainder.
- Browser guard verification: the allocated proforma payment could not be reversed, source payment actions disappeared after final issue, the advance-covered final could not be cancelled, and an emailed unpaid proforma could be cancelled while retaining its sent email history and PDF. Dashboard revenue/receivables excluded proformas while the open-proforma card showed the 810 CZK source remainder.
- Browser regressions: the Assistant loaded and browser diagnostics contained no console errors.
- Final phase 11 `make fix` and `make check`: passed; PHPStan, formatting, dependency audits, type-check, production build, 27 Vitest tests, and 244 Pest tests with 6,439 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.
- Phase 12 focused verification: 70 invoice/service/migration tests with 430 assertions passed; 62 architecture/parity tests with 6,254 assertions passed with the same pre-existing risky no-op case; TypeScript and maximum-level PHPStan passed.
- Advance VAT fixtures cover mixed 21%/12%, one-cent distribution, 0%, overpayment, automatic original/correction issuance, rollback, VAT-status mismatch, non-VAT exclusion, historical processing, issued-final review, snapshot email/PDF naming, and immutable PDF bytes.
- Local MySQL migrations: the three lineage/VAT tables and the compatibility widening of `invoices.document_type` to 32 characters applied successfully. Live reversal first exposed the previous 20-character limit; the failed transaction rolled back cleanly, and the widened schema then issued the correction successfully.
- Phase 12 browser workflow: issued mixed-rate proforma `92608003`; a 600 CZK payment automatically issued and sent `2608002`; reversal issued exact negative correction `2608003`; a 2,000 CZK overpayment issued `2608004`; conversion and an edited VAT mix produced final invoice `2608005` with 1,770 CZK commercial advance coverage, 45 CZK remaining, and signed final VAT differences against the full 2,000 CZK documented advance.
- Phase 12 visual verification: original advance tax document, negative correction, and final VAT-settlement PDF each rendered as a clean one-page A4 document with legible Czech glyphs, aligned VAT tables, legal party identifiers, source links, dates, and totals. Browser detail VAT columns, compliance queue, Assistant, and Settings rendered with no console warnings or errors.
- Final phase 12 `make fix` and `make check`: passed; maximum-level PHPStan, formatting, Composer/npm audits, type-check, production build, 27 Vitest tests, and 261 Pest tests with 7,071 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.
- Phase 13 focused refund, correction, migration, controller, conversion, settlement, and PDF/email tests passed, including mixed VAT, one-cent distribution, multiple/full refunds, exact positive reversal, non-VAT behavior, over-refund guards, issued-final/allocated guards, cancellation, and company isolation.
- Phase 13 MySQL migration initially exposed MySQL's 64-character constraint-name limit. Explicit short constraint/index names plus retry-safe recovery fixed the root cause; both migrations then applied, the existing Phase 12 correction backfilled 1:1, and no historical refunds were invented.
- Phase 13 browser workflow: issued mixed-rate proforma `92608004`, recorded a 150 CZK receipt, a 40 CZK refund, a second erroneous 10 CZK refund, and an audited reversal. Documents `2608007` through `2608009` retained signed correction history; final invoice `2608010` allocated the 110 CZK net advance and left 123 CZK due.
- Phase 13 visual verification: negative refund, positive refund-reversal, and final VAT-settlement PDFs rendered as clean one-page A4 documents with Czech labels, source/corrected-document references, refund and reversal reasons, signed VAT lines, and net advance settlement.
- Phase 13 browser regressions: allocated source actions disappeared after final issue, the compliance queue reported no refund-lineage gap, Assistant and Settings loaded, and browser diagnostics were empty.
- Final phase 13 `make fix` and `make check`: passed; maximum-level PHPStan, formatting, Composer/npm audits, type-check, production build, 27 Vitest tests, and 273 Pest tests with 7,561 assertions completed successfully. The only warning is the pre-existing risky no-op index-controller architecture case.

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
- Proformas use an independent monthly 9YYMMNNN sequence and never consume official invoice or credit-note numbers.
- Proformas have no tax date and identify item VAT as informational; VAT-payer payments generate separate immutable tax documents from the issued proforma snapshot.
- Conversion requires an active positive proforma payment and enforces one final draft/invoice per proforma; deleting the final draft releases conversion.
- Final issue allocates active source payments oldest-first without copying payment rows and persists exact allocation lineage.
- Allocated payments cannot be reversed, covered final invoices cannot be cancelled, and source proformas stop accepting payments after the final invoice issues.
- Final settlement combines applied advances and direct payments, while amount paid remains the sum of direct final-invoice payments only.
- Proforma PDFs remain immutable after payment and conversion; final PDFs and email defaults show source lineage, applied advance, and remaining balance.
- Proformas are excluded from revenue, standard receivables, and overdue metrics and appear only in the dedicated open-proforma metric.
- Every qualifying active VAT-payer proforma payment has at most one original advance tax document and one reversal correction.
- Received gross amounts allocate across immutable VAT buckets in integer cents using deterministic largest remainders; VAT is extracted per allocated bucket.
- Company VAT-status drift blocks payment recording instead of guessing tax treatment, while non-VAT companies retain the existing ledger behavior.
- Final issue requires every qualifying active advance payment to be documented and freezes signed full-supply, documented-advance, and difference values by VAT rate.
- Advance tax documents remain permanently issued and cannot enter editing, payment, cancellation, conversion, or credit-note workflows.
- Missing snapshot recipients, failed delivery, uncovered historical VAT payments, and immutable issued-final conflicts remain visible in the company-scoped compliance queue.
- Refunds are append-only completed-money-return records and cannot exceed an active unallocated proforma payment's net refundable cents.
- Active refunds block payment reversal; refund corrections preserve gross receipts while settlement, conversion, cancellation, and allocation use net receipts.
- Every VAT-payer refund has one negative correction and every reversed refund has one exact positive correction; non-VAT refunds do not fabricate VAT documents.
- Final VAT settlement sums the original advance document and all refund-related corrections while leaving earlier PDFs and payment rows immutable.

## Remaining scope

Issued-final advance refunds and direct standard-invoice overpayment refunds are the next dependency slice. Multiple finals, manual allocation, arbitrary VAT adjustments, receipts, bank matching, QR payments, public links, recurring proformas, and tax/accounting exports remain deferred.
