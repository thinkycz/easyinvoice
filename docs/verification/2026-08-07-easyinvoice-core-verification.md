# EasyInvoice Core Verification

## Completion claim

The MVP supports the complete company → client → optional project → draft → issue → snapshot PDF → paid/reversed workflow, while preserving the existing assistant, conversations, authentication, locale switching, and settings.

Phase 8 adds repeatable manual email delivery for issued and paid invoices, using editable Czech defaults, the immutable private PDF, queued after-commit sending, and company-scoped attempt history. The implementation is ready for review.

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

## Covered invariants

- Active-company membership is required and cross-company identifiers return 404.
- Archived clients cannot be selected for new invoices; projects must match company and client.
- Server totals ignore frontend totals and use line-level fixed-point rounding.
- Non-VAT companies are forced to 0% VAT.
- Only drafts can change or be deleted.
- Issue locks the draft, allocates `YYMMNNN`, records snapshots, and makes the invoice immutable.
- PDF content uses snapshots and is stored on the private disk.
- Payment and reversal allow only valid lifecycle transitions.
- Overdue is derived from an issued invoice whose due date is before today.
- Draft invoices cannot be emailed; issued and paid invoices can be sent repeatedly without lifecycle changes.
- Each attempt stores its recipient, Reply-To, exact subject/body, initiating user, and queued/sent/failed state.
- Email recipient defaults come from the client snapshot while Reply-To uses the current company address at send time.
- Queued mail uses the configured application sender, three bounded attempts, and the immutable snapshot-based PDF.
- Cross-company invoice identifiers remain hidden and transport errors are not exposed in stored user-facing failure text.

## Remaining scope

CC/BCC, contacts, reusable templates, automatic sends, reminders, provider webhooks, bounce tracking, and public invoice links remain deferred.
