# EasyInvoice Core Traceability Matrix

| Req ID | Requirement                                                    | Phase | Status | Verification                        |
| ------ | -------------------------------------------------------------- | ----: | ------ | ----------------------------------- |
| R1     | Assistant remains operational at `/assistant`                  |     1 | done   | controller + assistant regressions  |
| R2     | `/dashboard` is the invoice overview                           |  1, 6 | done   | feature + browser workflow          |
| R3     | Company membership and active-company isolation                |     1 | done   | ownership feature tests             |
| R4     | First-company onboarding and settings                          |     1 | done   | feature + browser workflow          |
| R5     | Client CRUD, search, archive, restore                          |     2 | done   | controller feature tests            |
| R6     | Optional projects with status and defaults                     |     3 | done   | controller + due-date behavior      |
| R7     | Standard CZK draft invoice workflow                            |     4 | done   | lifecycle feature + browser test    |
| R8     | Server-authoritative fixed-point VAT totals                    |     4 | done   | PHP/Vitest shared fixture           |
| R9     | Transactional `YYMMNNN` issuing                                |     5 | done   | issue lifecycle test                |
| R10    | Immutable company/client/bank snapshots                        |     5 | done   | persisted snapshot assertion        |
| R11    | Authorized private Czech PDF                                   |     5 | done   | response + visual render inspection |
| R12    | Manual paid and undo-paid lifecycle                            |     6 | done   | lifecycle feature + browser test    |
| R13    | Dashboard totals, overdue count, recent invoices               |     6 | done   | controller query coverage           |
| R14    | Three-locale UI parity                                         |   1-6 | done   | i18n parity + type-check            |
| R15    | Existing auth/settings/conversation regressions avoided        |     7 | done   | full Pest suite                     |
| R16    | Deferred functionality does not enter MVP silently             |   1-7 | done   | tracker review                      |
| R17    | Issued and paid invoices support repeatable manual email       |     8 | done   | controller feature tests            |
| R18    | Email attempts are company-scoped and auditable                |     8 | done   | ownership + history tests           |
| R19    | Queued email uses configured sender and snapshot PDF           |     8 | done   | notification + PDF tests            |
| R20    | Composer and history use the existing app design/i18n          |     8 | done   | type-check + browser workflow       |
| R21    | Issued invoices accept multiple auditable payments             |     9 | done   | service + controller + browser      |
| R22    | Settlement is derived as unpaid/partial/settled/overpaid       |     9 | done   | fixed-point fixtures + browser      |
| R23    | Payment corrections retain a reversal audit trail              |     9 | done   | reversal ownership/state/history    |
| R24    | Existing paid invoices retain behavior after backfill          |     9 | done   | migration test + MySQL runtime      |
| R25    | Invoice list/dashboard use outstanding balances                |     9 | done   | Inertia/controller + filter browser |
| R26    | Issued PDFs remain immutable across payment changes            |     9 | done   | PDF byte regression                 |
| R27    | Credit notes preserve original-document lineage                |    10 | done   | service + controller + PDF tests    |
| R28    | Corrective totals are capped and persisted as differences      |    10 | done   | calculator + transactional tests    |
| R29    | Settlement uses the original invoice's adjusted total          |    10 | done   | payment + dashboard tests           |
| R30    | Internal cancellation is guarded and fully audited             |    10 | done   | controller + race regression tests  |
| R31    | Corrective PDFs and emails remain snapshot-based               |    10 | done   | PDF + notification regressions      |
| R32    | Corrective UI and copy match existing application rules        |    10 | done   | Vitest + i18n + browser workflow    |
| R33    | Proformas use an independent immutable document lifecycle      |    11 | done   | migration + lifecycle tests         |
| R34    | Proforma payments remain auditable and allocation-ready        |    11 | done   | payment + allocation tests          |
| R35    | One paid proforma converts to one editable final draft         |    11 | done   | conversion + ownership tests        |
| R36    | Final settlement applies advances without payment copying      |    11 | done   | settlement + concurrency tests      |
| R37    | Proforma PDF/email/cancellation preserve document history      |    11 | done   | PDF + notification + cancel tests   |
| R38    | Proforma UI, metrics, warnings, and translations stay aligned  |    11 | done   | Inertia + i18n + browser workflow   |
| R39    | VAT proforma payments issue official immutable tax documents   |    12 | done   | transaction + numbering tests       |
| R40    | Mixed-rate gross payments allocate deterministically           |    12 | done   | fixed-point calculator fixtures     |
| R41    | Payment reversals issue exact linked VAT corrections           |    12 | done   | reversal + uniqueness tests         |
| R42    | Final invoices persist signed per-rate VAT settlement          |    12 | done   | final-issue settlement tests        |
| R43    | Historical and delivery gaps remain in a compliance queue      |    12 | done   | controller + dashboard tests        |
| R44    | Advance VAT PDF/email artifacts stay snapshot-based            |    12 | done   | PDF byte + notification tests       |
| R45    | Unallocated advance payments support audited partial refunds   |    13 | done   | refund service + controller tests   |
| R46    | Refunds and reversals issue signed immutable VAT corrections   |    13 | done   | VAT fixtures + PDF/email tests      |
| R47    | Settlement, conversion, and allocation use net advance value   |    13 | done   | lifecycle + final-issue tests       |
| R48    | Refund compliance and correction lineage remain company-scoped |    13 | done   | ownership + compliance tests        |
