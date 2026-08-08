<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Enums\VatRateEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Services\InvoiceDraftService;
use App\Services\InvoiceEmailService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentService;
use App\Services\InvoicePdfService;
use App\Services\InvoicingDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

    /**
     * Show the filtered company-scoped invoice list.
     */
    public function index(Request $request): InertiaResponse
    {
        $search = Typer::mustParseNullableString($request->query('search'));
        $status = Typer::mustParseNullableString($request->query('status'));
        $clientId = Typer::parseNullableInt($request->query('client_id'));
        $settlement = Typer::mustParseNullableString($request->query('settlement'));
        $documentType = Typer::mustParseNullableString($request->query('document_type'));
        $query = Invoice::query()->where('company_id', $this->activeCompany()->getKey())->latest('issue_date');
        if ($search !== null && $search !== '') { Invoice::scopeSearch($query, $search); }
        if ($status !== null && $status !== '') { $query->where('status', $status); }
        if ($clientId !== null) { $query->where('client_id', $clientId); }
        if ($documentType !== null && \in_array($documentType, InvoiceDocumentTypeEnum::values(), true)) { $query->where('document_type', $documentType); }
        if ($settlement !== null && \in_array($settlement, InvoicePaymentStateEnum::values(), true)) {
            $paid = '(SELECT COALESCE(SUM(invoice_payments.amount), 0) FROM invoice_payments WHERE invoice_payments.invoice_id = invoices.id AND invoice_payments.company_id = invoices.company_id AND invoice_payments.reversed_at IS NULL)';
            $advance = '(SELECT COALESCE(SUM(invoice_advance_allocations.amount), 0) FROM invoice_advance_allocations WHERE invoice_advance_allocations.final_invoice_id = invoices.id AND invoice_advance_allocations.company_id = invoices.company_id)';
            $credited = '(SELECT COALESCE(-SUM(credit_notes.total_with_vat), 0) FROM invoices AS credit_notes WHERE credit_notes.corrected_invoice_id = invoices.id AND credit_notes.company_id = invoices.company_id AND credit_notes.document_type = \'credit_note\' AND credit_notes.status = \'issued\')';
            $adjusted = '(CASE WHEN invoices.total_with_vat - ' . $credited . ' > 0 THEN invoices.total_with_vat - ' . $credited . ' ELSE 0 END)';
            $covered = '(' . $paid . ' + ' . $advance . ')';
            $query->whereIn('document_type', [InvoiceDocumentTypeEnum::INVOICE->value, InvoiceDocumentTypeEnum::PROFORMA->value]);
            $query->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
            match (InvoicePaymentStateEnum::from($settlement)) {
                InvoicePaymentStateEnum::UNPAID => $query->whereRaw($covered . ' = 0 AND ' . $adjusted . ' > 0'),
                InvoicePaymentStateEnum::PARTIAL => $query->whereRaw($covered . ' > 0 AND ' . $covered . ' < ' . $adjusted),
                InvoicePaymentStateEnum::SETTLED => $query->whereRaw($covered . ' = ' . $adjusted),
                InvoicePaymentStateEnum::OVERPAID => $query->whereRaw($covered . ' > ' . $adjusted),
            };
        }
        $paginator = $query->paginate(20)->withQueryString();
        $paginator->through(fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice));

        return Inertia::render('invoices/Index', [
            'invoices' => $paginator, 'filters' => ['search' => $search, 'status' => $status, 'client_id' => $clientId, 'settlement' => $settlement, 'document_type' => $documentType],
            'clients' => $this->clientOptions(), 'statuses' => InvoiceStatusEnum::values(), 'document_types' => InvoiceDocumentTypeEnum::values(), 'settlement_states' => InvoicePaymentStateEnum::values(),
        ]);
    }

    /**
     * Show the invoice creation form.
     */
    public function create(): InertiaResponse
    {
        $company = $this->activeCompany();
        $today = Carbon::today();

        return Inertia::render('invoices/Form', [
            'invoice' => null, 'clients' => $this->clientOptions(), 'projects' => $this->projectOptions(),
            'vat_rates' => $company->isVatPayer() ? VatRateEnum::values() : [VatRateEnum::ZERO->value], 'is_vat_payer' => $company->isVatPayer(),
            'default_due_days' => $company->getDefaultDueDays(),
            'defaults' => ['issue_date' => $today->toDateString(), 'tax_date' => $today->toDateString(), 'due_date' => $today->copy()->addDays($company->getDefaultDueDays())->toDateString()],
        ]);
    }

    /**
     * Persist a new invoice draft.
     */
    public function store(Request $request): RedirectResponse
    {
        $input = $this->invoiceInput($request);
        $invoice = Resolver::resolve(InvoiceDraftService::class)->create(
            $this->activeCompany(),
            User::mustAuth(),
            $input['client'],
            $input['project'],
            $input['issue_date'],
            $input['tax_date'],
            $input['due_date'],
            $input['notes'],
            $input['items'],
        );
        Inertia::flash('success', \__('Invoice draft created.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Show an invoice and its lifecycle actions.
     */
    public function show(): InertiaResponse
    {
        $invoice = $this->scopedInvoice();
        $emailService = Resolver::resolve(InvoiceEmailService::class);

        return Inertia::render('invoices/Show', [
            'invoice' => Resolver::resolve(InvoicingDataService::class)->invoice($invoice, true),
            'email_defaults' => \in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true) ? $emailService->defaults($invoice) : null,
            'email_deliveries' => $invoice->getStatus() === InvoiceStatusEnum::DRAFT ? [] : $emailService->deliveries($invoice),
            'is_vat_payer' => $this->activeCompany()->isVatPayer(),
        ]);
    }

    /**
     * Show the invoice editing form.
     */
    public function edit(): InertiaResponse
    {
        $invoice = $this->scopedInvoice();
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE || $invoice->getStatus() !== InvoiceStatusEnum::DRAFT) { throw new ConflictHttpException('Only draft invoices may be edited.'); }

        return Inertia::render('invoices/Form', [
            'invoice' => Resolver::resolve(InvoicingDataService::class)->invoice($invoice, true), 'clients' => $this->clientOptions(),
            'projects' => $this->projectOptions(), 'vat_rates' => $this->activeCompany()->isVatPayer() ? VatRateEnum::values() : [VatRateEnum::ZERO->value], 'is_vat_payer' => $this->activeCompany()->isVatPayer(),
            'default_due_days' => $this->activeCompany()->getDefaultDueDays(), 'defaults' => null,
        ]);
    }

    /**
     * Update an invoice draft with authoritative totals.
     */
    public function update(Request $request): RedirectResponse
    {
        $invoice = $this->scopedInvoice();
        $input = $this->invoiceInput($request);
        Resolver::resolve(InvoiceDraftService::class)->update(
            $invoice,
            $this->activeCompany(),
            $input['client'],
            $input['project'],
            $input['issue_date'],
            $input['tax_date'],
            $input['due_date'],
            $input['notes'],
            $input['items'],
        );
        Inertia::flash('success', \__('Invoice draft updated.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Delete an invoice draft.
     */
    public function destroy(): RedirectResponse
    {
        $invoice = $this->scopedInvoice();
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE || $invoice->getStatus() !== InvoiceStatusEnum::DRAFT) { throw new ConflictHttpException('Only draft invoices may be deleted.'); }
        DB::transaction(static function () use ($invoice): void { $invoice->items()->delete();
            $invoice->delete(); });
        Inertia::flash('success', \__('Invoice draft deleted.'));

        return Resolver::resolveRedirector()->to('/invoices');
    }

    /**
     * Issue an invoice with an atomic company/month sequence and snapshots.
     */
    public function issue(): RedirectResponse
    {
        $invoice = Resolver::resolve(InvoiceIssueService::class)->issue($this->scopedInvoice(), $this->activeCompany());
        Resolver::resolve(InvoicePdfService::class)->contents($invoice);
        Inertia::flash('success', \__('Invoice issued.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Mark an issued invoice paid on a required date.
     */
    public function markPaid(Request $request): RedirectResponse
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest($request, ['paid_at' => $validity->paidAt()->required()->toArray()]);
        $invoice = $this->scopedInvoice();
        if ($invoice->getStatus() !== InvoiceStatusEnum::ISSUED) { throw new ConflictHttpException('Only issued invoices may be paid.'); }
        Resolver::resolve(InvoicePaymentService::class)->markPaid(
            $invoice,
            $this->activeCompany(),
            User::mustAuth(),
            $validated->assertString('paid_at'),
        );
        Inertia::flash('success', \__('Invoice marked paid.'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Reverse a manual payment.
     */
    public function undoPayment(): RedirectResponse
    {
        $invoice = $this->scopedInvoice();
        Resolver::resolve(InvoicePaymentService::class)->undoMarkPaid($invoice, $this->activeCompany(), User::mustAuth());
        Inertia::flash('success', \__('Payment reversed.'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Download a private snapshot-based PDF.
     */
    public function pdf(): Response
    {
        $invoice = $this->scopedInvoice();
        if ($invoice->getStatus() === InvoiceStatusEnum::DRAFT) { throw new ConflictHttpException('Draft invoices do not have PDFs.'); }
        $contents = Resolver::resolve(InvoicePdfService::class)->contents($invoice);

        return Resolver::resolveResponseFactory()->make($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . match ($invoice->getDocumentType()) {
                InvoiceDocumentTypeEnum::CREDIT_NOTE => 'credit-note-',
                InvoiceDocumentTypeEnum::PROFORMA => 'proforma-',
                InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT => 'advance-tax-document-',
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION => 'advance-tax-correction-',
                InvoiceDocumentTypeEnum::INVOICE => 'invoice-',
            } . $invoice->getNumber() . '.pdf"',
        ]);
    }

    /**
     * Validate and resolve one draft payload within the active company.
     *
     * @return array{client:Client,project:Project|null,issue_date:string,tax_date:string,due_date:string,notes:string|null,items:list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}>}
     */
    protected function invoiceInput(Request $request): array
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest($request, [
            'client_id' => $validity->clientId()->required()->toArray(), 'project_id' => $validity->projectId()->nullable()->toArray(),
            'issue_date' => $validity->date()->required()->toArray(), 'tax_date' => $validity->date()->required()->toArray(),
            'due_date' => $validity->date()->required()->toArray(), 'notes' => $validity->notes()->nullable()->toArray(),
            'items' => $validity->items()->required()->toArray(), 'items.*.description' => $validity->description()->required()->toArray(),
            'items.*.quantity' => $validity->quantity()->required()->toArray(), 'items.*.unit' => $validity->unit()->required()->toArray(),
            'items.*.unit_price_without_vat' => $validity->unitPrice()->required()->toArray(), 'items.*.vat_rate' => $validity->vatRate()->required()->toArray(),
        ]);
        $company = $this->activeCompany();
        $client = Client::query()->where('company_id', $company->getKey())->whereKey($validated->mustParseInt('client_id'))->whereNull('archived_at')->firstOrFail();
        $projectId = $validated->mustParseNullableInt('project_id');
        $project = $projectId === null ? null : Project::query()->where('company_id', $company->getKey())->where('client_id', $client->getKey())->whereKey($projectId)->firstOrFail();
        $issueDate = $validated->assertString('issue_date');
        $taxDate = $validated->assertString('tax_date');
        $dueDate = $validated->assertString('due_date');
        if (Carbon::parse($dueDate)->lt(Carbon::parse($issueDate))) { Thrower::default()->message('due_date', Typer::assertString(\__('Due date must not be before issue date.')))->throw(); }
        $items = [];
        foreach ($validated->assertArray('items') as $item) {
            $parser = new Parser(Typer::assertArray($item));
            $items[] = [
                'description' => $parser->assertString('description'), 'quantity' => $parser->assertString('quantity'),
                'unit' => $parser->assertString('unit'), 'unit_price_without_vat' => $parser->assertString('unit_price_without_vat'),
                'vat_rate' => $company->isVatPayer() ? $parser->assertString('vat_rate') : VatRateEnum::ZERO->value,
            ];
        }

        return ['client' => $client, 'project' => $project, 'issue_date' => $issueDate, 'tax_date' => $taxDate, 'due_date' => $dueDate, 'notes' => $validated->assertNullableString('notes'), 'items' => $items];
    }

    /**
     * @return array<int, array{id:int,name:string,payment_due_days:int|null}>
     */
    protected function clientOptions(): array
    {
        return Client::query()->where('company_id', $this->activeCompany()->getKey())->whereNull('archived_at')->orderBy('name')->get()
            ->map(static fn(Client $client): array => ['id' => $client->getKey(), 'name' => $client->getName(), 'payment_due_days' => $client->getPaymentDueDays()])->values()->all();
    }

    /**
     * @return array<int, array{id:int,client_id:int,name:string,payment_due_days:int|null}>
     */
    protected function projectOptions(): array
    {
        return Project::query()->where('company_id', $this->activeCompany()->getKey())->where('status', 'active')->orderBy('name')->get()
            ->map(static fn(Project $project): array => ['id' => $project->getKey(), 'client_id' => $project->getClientId(), 'name' => $project->getName(), 'payment_due_days' => $project->getPaymentDueDays()])->values()->all();
    }
}
