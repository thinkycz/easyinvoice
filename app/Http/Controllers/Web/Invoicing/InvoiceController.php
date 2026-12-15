<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoicePaymentStateEnum;
use App\Enums\InvoiceStatusEnum;
use App\Enums\VatRateEnum;
use App\Http\Controllers\Web\Concerns\PartyInputTrait;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\CzechInvoiceRulesService;
use App\Services\InvoiceActivityService;
use App\Services\InvoiceCalculatorService;
use App\Services\InvoiceDraftService;
use App\Services\InvoiceEmailService;
use App\Services\InvoiceIssueService;
use App\Services\InvoicePaymentService;
use App\Services\InvoicePdfService;
use App\Services\InvoicingDataService;
use App\Services\PaymentQrService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
    use PartyInputTrait;
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;

    /**
     * Number of records per page.
     */
    public const int TAKE = 20;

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
        $sort = match ($request->query('sort')) {
            'oldest' => 'oldest',
            'due' => 'due',
            default => 'latest',
        };
        $query = Invoice::query()->where('company_id', $this->activeCompany()->getKey());
        match ($sort) {
            'oldest' => $query->oldest('issue_date')->oldest('id'),
            'due' => $query->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->oldest('due_date')->latest('id'),
            default => $query->latest('issue_date')->latest('id'),
        };
        if ($search !== null && $search !== '') { Invoice::scopeSearch($query, $search); }
        if ($status !== null && $status !== '') { $query->where('status', $status); }
        if ($clientId !== null) { $query->where('client_id', $clientId); }
        if ($documentType !== null && \in_array($documentType, InvoiceDocumentTypeEnum::values(), true)) { $query->where('document_type', $documentType); }
        if ($settlement !== null && \in_array($settlement, InvoicePaymentStateEnum::values(), true)) {
            ['adjusted' => $adjusted,'covered' => $covered] = Resolver::resolve(InvoicePaymentService::class)->balanceExpressions();
            $query->whereIn('document_type', [InvoiceDocumentTypeEnum::INVOICE->value, InvoiceDocumentTypeEnum::PROFORMA->value]);
            $query->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
            match (InvoicePaymentStateEnum::from($settlement)) {
                InvoicePaymentStateEnum::UNPAID => $query->whereRaw($covered . ' = 0 AND ' . $adjusted . ' > 0'),
                InvoicePaymentStateEnum::PARTIAL => $query->whereRaw($covered . ' > 0 AND ' . $covered . ' < ' . $adjusted),
                InvoicePaymentStateEnum::SETTLED => $query->whereRaw($covered . ' = ' . $adjusted),
                InvoicePaymentStateEnum::OVERPAID => $query->whereRaw($covered . ' > ' . $adjusted),
            };
        }
        $dates = $this->validateRequest($request, ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $from = $dates->assertNullableString('from');
        $to = $dates->assertNullableString('to');
        if ($from !== null) { $query->where('issue_date', '>=', $from); }
        if ($to !== null) { $query->where('issue_date', '<=', $to); }
        $currency = $request->query('currency');
        if (\in_array($currency, ['CZK', 'EUR', 'USD', 'GBP'], true)) { $query->where('currency', $currency); }
        $view = $request->query('view');
        if (\in_array($view, ['open', 'overdue', 'advances'], true)) {
            ['adjusted' => $adjusted,'covered' => $covered] = Resolver::resolve(InvoicePaymentService::class)->balanceExpressions();
            $query->whereRaw($adjusted . ' > ' . $covered)->where('document_type', $view === 'advances' ? 'proforma' : 'invoice')
                ->whereIn('status', $view === 'advances' ? ['issued', 'paid'] : ['issued']);
            if ($view === 'overdue') { $query->where('due_date', '<', Carbon::today('Europe/Prague')->toDateString()); }
        }
        if ($view === 'sales') {
            $query->whereIn('document_type', ['invoice', 'credit_note'])->whereIn('status', ['issued', 'paid']);
        }
        $paginator = $query->paginate(self::TAKE)->withQueryString();
        $paginator->through(fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice));

        return Inertia::render('invoices/Index', [
            'summaries' => $this->summaries(),
            'today' => Carbon::today('Europe/Prague')->toDateString(),
            'invoices' => $paginator, 'filters' => ['sort' => $sort, 'currency' => \is_string($currency) ? $currency : null, 'view' => \is_string($view) ? $view : null, 'from' => $from, 'to' => $to, 'search' => $search, 'status' => $status, 'client_id' => $clientId, 'settlement' => $settlement, 'document_type' => $documentType],
            'clients' => $this->clientOptions(), 'statuses' => InvoiceStatusEnum::values(), 'document_types' => InvoiceDocumentTypeEnum::values(), 'settlement_states' => InvoicePaymentStateEnum::values(),
        ]);
    }

    /**
     * Return a public CNB quote, including the actual trading date.
     */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->validateRequest($request, ['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:' . Carbon::today('Europe/Prague')->toDateString()], 'currency' => ['required', 'in:EUR,USD,GBP']]);
        $this->hit(Limit::perMinute(15)->by('rates:' . $request->ip()));
        $currency = $data->assertString('currency');
        $date = Carbon::parse($data->assertString('date'))->format('d.m.Y');
        try {
            $text = Cache::remember('rates:' . $date, 1800, static fn(): string => Http::timeout(5)->withoutRedirecting()->get(
                'https://www.cnb.cz/cs/financni-trhy/devizovy-trh/kurzy-devizoveho-trhu/kurzy-devizoveho-trhu/denni_kurz.txt',
                ['date' => $date],
            )->body());
        } catch (ConnectionException) { return new JsonResponse([], 503); }
        if (\preg_match('/^(\\d\\d\\.\\d\\d\\.\\d{4})/', $text, $header) === 1) {
            foreach (\explode("\n", $text) as $line) {
                $values = \explode('|', \mb_trim($line));
                if (($values[3] ?? null) === $currency && $values[2] === '1' && isset($values[4]) && \preg_match('/^\\d+,\\d+$/D', $values[4]) === 1) {
                    $day = Carbon::parse($header[1])->toDateString();
                    $rate = \str_replace(',', '.', $values[4]);
                    Cache::put('quote:' . $currency . ':' . $day, $rate, 86400);

                    return new JsonResponse(['date' => $day, 'rate' => $rate]);
                }
            }
        }

        return new JsonResponse([], 503);
    }

    /**
     * Show the invoice creation form.
     */
    public function create(): InertiaResponse
    {
        $access = Resolver::resolve(CompanyAccessService::class);
        $owner = $access->owner();
        $company = $access->currentCompany();
        $today = Carbon::today('Europe/Prague');
        $days = $company?->getDefaultDueDays() ?? 14;
        $draft = $owner === null ? null : DB::table('invoice_drafts')->where('user_id', $owner->getKey())->where('slot', 'new')->first();

        return Inertia::render('invoices/Form', [
            'catalog' => $company === null ? [] : DB::table('catalog_items')->where('company_id', $company->getKey())->orderBy('description')->get()
                ->concat(DB::table('invoice_items')->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
                    ->where('invoices.company_id', $company->getKey())->where('invoices.document_type', 'invoice')->whereIn('invoices.status', ['issued', 'paid'])->where('invoices.currency', 'CZK')
                    ->orderByDesc('invoices.issued_at')->orderByDesc('invoice_items.id')->limit(100)->get(['description', 'unit', 'unit_price_without_vat', 'vat_rate_snapshot as vat_rate']))
                ->unique('description')->values(),
            'workspace_scope' => $this->workspaceScope($owner), 'working_copy' => $draft?->payload, 'revision' => $draft->revision ?? 0,
            'invoice' => null, 'clients' => $company === null ? [] : $this->clientOptions(), 'projects' => $company === null ? [] : $this->projectOptions(),
            'vat_rates' => VatRateEnum::values(), 'is_vat_payer' => $company?->isVatPayer() ?? false,
            'default_due_days' => $days,
            'defaults' => ['issue_date' => $today->toDateString(), 'tax_date' => $today->toDateString(), 'due_date' => $today->copy()->addDays($days)->toDateString()],
        ]);
    }

    /**
     * Save incomplete edits against a monotonically increasing workspace revision.
     */
    public function autosave(Request $request): JsonResponse
    {
        $data = $this->validateRequest($request, ['workspace_scope' => ['sometimes', 'string', 'size:64'], 'revision' => ['required', 'integer', 'min:0'], 'payload' => ['nullable', 'string', 'json', 'max:100000']]);
        $this->hit(Limit::perMinute(100)->by('draft:' . $request->ip()));

        return DB::transaction(function () use ($data): JsonResponse {
            $access = Resolver::resolve(CompanyAccessService::class);
            $user = User::auth() ?? $access->guest(true);
            $scope = $data->assertNullableString('workspace_scope');
            if ($scope !== null && $scope !== $this->workspaceScope($user)) { return new JsonResponse([], 409); }
            $revision = $data->mustParseInt('revision');
            if ($user === null && $revision !== 0) { return new JsonResponse([], 409); }
            $user ??= $access->createGuest();
            if (!$this->replaceCopy($user, $revision, $data->assertNullableString('payload'))) { return new JsonResponse([], 409); }

            return new JsonResponse(['revision' => $revision + 1, 'workspace_scope' => $this->workspaceScope($user)]);
        });
    }

    /**
     * Copy commercial items into a fresh regular invoice without lifecycle links.
     */
    public function duplicate(): RedirectResponse
    {
        $source = $this->scopedInvoice();
        if (!\in_array($source->getDocumentType(), [InvoiceDocumentTypeEnum::INVOICE, InvoiceDocumentTypeEnum::PROFORMA], true)) {
            throw new ConflictHttpException();
        }
        $company = $this->activeCompany();
        $this->hit(Limit::perMinute(40)->by('create:' . Resolver::resolveRequest()->ip()));
        $copy = Resolver::resolve(InvoiceDraftService::class)->copy($source, $company, $this->workspaceOwner(), Carbon::today('Europe/Prague'));

        return Resolver::resolveRedirector()->to('/invoices/' . $copy->getKey() . '/edit');
    }

    /**
     * Render an unsaved draft using the same view and calculator as issued documents.
     */
    public function preview(Request $request): Response
    {
        $company = Resolver::resolve(CompanyAccessService::class)->currentCompany();
        if ($company === null && !$request->has('customer')) { throw new ConflictHttpException(); }
        $company ??= (new Company())->forceFill($this->supplierAttributes(new Request($request->array('supplier'))));
        $client = $request->has('customer') ? (new Client())->forceFill($this->customerAttributes(new Request($request->array('customer')))) : null;
        $input = $this->invoiceInput($request, $company, $client);
        $this->hit(Limit::perMinute(15)->by('preview:' . $request->ip()));
        $calculated = Resolver::resolve(InvoiceCalculatorService::class)->calculate($input['items'], $company->isVatPayer());
        $draft = (new Invoice())->forceFill([
            'issue_date' => $input['issue_date'], 'due_date' => $input['due_date'], 'tax_date' => $input['tax_date'], 'correction_date' => null, ...$this->currency($request),
            'notes' => $input['notes'], 'number' => null, 'variable_symbol' => null, 'document_type' => InvoiceDocumentTypeEnum::INVOICE->value,
            'total_without_vat' => $calculated['totals']['without_vat'], 'total_with_vat' => $calculated['totals']['with_vat'], 'total_vat' => $calculated['totals']['vat'],
        ]);
        $items = [];
        foreach ($calculated['items'] as $item) {
            $items[] = ['description' => $item['description'], 'quantity' => $item['quantity'], 'unit' => $item['unit'], 'unit_price' => $item['unit_price_without_vat'],
                'vat_rate' => $item['vat_rate_snapshot'], 'net' => $item['total_without_vat'], 'vat' => $item['total_vat'], 'gross' => $item['total_with_vat']];
        }
        $snapshots = Resolver::resolve(InvoiceIssueService::class);
        $bytes = Resolver::resolve(InvoicePdfService::class)->render([
            'invoice' => $draft, 'items' => $items, 'company' => $snapshots->companySnapshot($company), 'client' => $snapshots->clientSnapshot($input['client']),
            'bank' => ['account' => $company->getBankAccount(), 'bank_code' => $company->getBankCode(), 'bic' => $company->getBic(), 'iban' => (new PaymentQrService())->iban($company->getBankAccount(), $company->getBankCode())],
            'original' => null, 'sourceProforma' => null, 'advanceTaxCorrection' => null, 'amountDueAtIssue' => null, 'vatSettlementLines' => [], 'advanceTaxLines' => [],
        ], true);

        return Resolver::resolveResponseFactory()->make($bytes, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Persist both parties and the invoice atomically after validation.
     */
    public function store(Request $request): RedirectResponse
    {
        $currency = $this->currency($request);
        $invoice = DB::transaction(function () use ($request, $currency): Invoice {
            $access = Resolver::resolve(CompanyAccessService::class);
            $owner = User::auth() ?? $access->guest(true);
            if ($request->has('workspace_scope') && $request->input('workspace_scope') !== $this->workspaceScope($owner)) {
                Thrower::default()->message('revision', Typer::assertString(\__('Draft changed in another tab. Reload before saving.')))->throw();
            }
            $company = $owner === null ? null : $access->activeForUser($owner);
            if ($company === null) {
                $attributes = $this->supplierAttributes(new Request($request->array('supplier')));
                $owner ??= $access->createGuest();
                $company = Company::query()->create($attributes);
                $company->users()->attach($owner->getKey());
                $owner->forceFill(['active_company_id' => $company->getKey()])->save();
            }
            $owner = Typer::assertInstance($owner, User::class);
            if ($request->has('revision') && !$this->replaceCopy($owner, $request->integer('revision'), null)) {
                Thrower::default()->message('revision', Typer::assertString(\__('Draft changed in another tab. Reload before saving.')))->throw();
            }
            if ($request->has('customer')) {
                $client = Client::query()->create(['company_id' => $company->getKey(), ...$this->customerAttributes(new Request($request->array('customer')))]);
                $request->merge(['client_id' => $client->getKey()]);
            }
            $input = $this->invoiceInput($request, $company);
            $this->hit(Limit::perMinute(40)->by('create:' . $request->ip()));
            $draft = Resolver::resolve(InvoiceDraftService::class)->create(
                $company,
                $owner,
                $input['client'],
                $input['project'],
                $input['issue_date'],
                $input['tax_date'],
                $input['due_date'],
                $input['notes'],
                $input['items'],
            );
            $draft->forceFill($currency)->save();
            if ($request->boolean('issue')) { return Resolver::resolve(InvoiceIssueService::class)->issue($draft, $company); }

            return $draft;
        });
        if ($request->boolean('issue')) {
            Resolver::resolve(InvoicePdfService::class)->contents($invoice);
            Inertia::flash('success', \__('Invoice issued.'));

            return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
        }
        Inertia::flash('success', \__('Invoice draft created.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Append a private note to a company-owned document.
     */
    public function annotate(Request $request): RedirectResponse
    {
        $invoice = $this->scopedInvoice();
        $data = $this->validateRequest($request, ['note' => ['required', 'string', 'max:1000']]);
        $this->hit(Limit::perMinute(30)->by('note:' . $invoice->getCompanyId()));
        InvoiceActivityService::append($invoice, 'note', $data->assertString('note'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Show an invoice and its lifecycle actions.
     */
    public function show(): InertiaResponse
    {
        $invoice = $this->scopedInvoice();
        $emailService = Resolver::resolve(InvoiceEmailService::class);

        $neighbors = Invoice::query()->where('company_id', $invoice->getCompanyId());

        return Inertia::render('invoices/Show', [
            'previous_id' => (clone $neighbors)->where('id', '<', $invoice->getKey())->orderByDesc('id')->value('id'),
            'next_id' => (clone $neighbors)->where('id', '>', $invoice->getKey())->orderBy('id')->value('id'),
            'annotations' => DB::table('invoice_activities')->where('company_id', $invoice->getCompanyId())->where('invoice_id', $invoice->getKey())->whereIn('event', ['note', 'corrected'])->orderBy('id')->get(['event', 'note', 'created_at']),
            'invoice' => Resolver::resolve(InvoicingDataService::class)->invoice($invoice, true),
            'email_defaults' => User::auth()?->getEmailVerifiedAt() !== null && \in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true) ? $emailService->defaults($invoice) : null,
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
        $currency = $invoice->getSourceProformaId() === null && $request->has('currency') ? $this->currency($request) : [];
        DB::transaction(function () use ($invoice, $input, $currency): void {
            $updated = Resolver::resolve(InvoiceDraftService::class)->update(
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
            if ($currency !== []) { $updated->forceFill($currency)->save(); }
        });
        Inertia::flash('success', \__('Invoice draft updated.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Delete an invoice draft.
     */
    public function destroy(): RedirectResponse
    {
        Resolver::resolve(InvoiceDraftService::class)->delete($this->scopedInvoice(), $this->activeCompany(), InvoiceDocumentTypeEnum::INVOICE);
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
            $this->workspaceOwner(),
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
        Resolver::resolve(InvoicePaymentService::class)->undoMarkPaid($invoice, $this->activeCompany(), $this->workspaceOwner());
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
            'Cache-Control' => 'private, no-store',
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
    protected function invoiceInput(Request $request, Company|null $company = null, Client|null $previewClient = null): array
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest(new Request($request->only(['client_id', 'project_id', 'issue_date', 'tax_date', 'due_date', 'notes', 'items'])), [
            'items.*' => ['array:description,quantity,unit,unit_price_without_vat,vat_rate'],
            'client_id' => $previewClient === null ? $validity->clientId()->required()->toArray() : ['nullable'], 'project_id' => $validity->projectId()->nullable()->toArray(),
            'issue_date' => $validity->date()->required()->toArray(), 'tax_date' => $validity->date()->required()->toArray(),
            'due_date' => $validity->date()->required()->toArray(), 'notes' => $validity->notes()->nullable()->toArray(),
            'items' => $validity->items()->required()->toArray(), 'items.*.description' => $validity->description()->required()->toArray(),
            'items.*.quantity' => $validity->quantity()->required()->toArray(), 'items.*.unit' => $validity->unit()->required()->toArray(),
            'items.*.unit_price_without_vat' => $validity->unitPrice()->required()->toArray(), 'items.*.vat_rate' => $validity->vatRate()->required()->toArray(),
        ]);
        $company ??= $this->activeCompany();
        $client = $previewClient ?? Client::query()->where('company_id', $company->getKey())->whereKey($validated->mustParseInt('client_id'))->whereNull('archived_at')->firstOrFail();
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
                'vat_rate' => (new CzechInvoiceRulesService())->rate($company->isVatPayer(), $taxDate, $company->isVatPayer() ? $parser->assertString('vat_rate') : VatRateEnum::ZERO->value, $request->string('tax_classification', $company->isVatPayer() ? 'domestic' : 'non_payer')->toString()),
            ];
        }

        return ['client' => $client, 'project' => $project, 'issue_date' => $issueDate, 'tax_date' => $taxDate, 'due_date' => $dueDate, 'notes' => $validated->assertNullableString('notes'), 'items' => $items];
    }

    /**
     * @return array<int, array{id:int,name:string,search:string,payment_due_days:int|null}>
     */
    protected function clientOptions(): array
    {
        return Client::query()->where('company_id', $this->activeCompany()->getKey())->whereNull('archived_at')->orderBy('name')->get()
            ->map(static fn(Client $client): array => ['id' => $client->getKey(), 'name' => $client->getName(), 'search' => \implode(' ', [$client->getRegistrationNumber(), $client->getCity(), $client->getEmail()]), 'payment_due_days' => $client->getPaymentDueDays()])->values()->all();
    }

    /**
     * @return array<int, array{id:int,client_id:int,name:string,payment_due_days:int|null}>
     */
    protected function projectOptions(): array
    {
        return Project::query()->where('company_id', $this->activeCompany()->getKey())->where('status', 'active')->orderBy('name')->get()
            ->map(static fn(Project $project): array => ['id' => $project->getKey(), 'client_id' => $project->getClientId(), 'name' => $project->getName(), 'payment_due_days' => $project->getPaymentDueDays()])->values()->all();
    }

    /**
     * Company totals for the unfiltered shortcuts, keeping each currency separate.
     *
     * @return array<string,list<object>>
     */
    private function summaries(): array
    {
        $base = DB::table('invoices')->where('company_id', $this->activeCompany()->getKey());
        ['adjusted' => $adjusted, 'covered' => $covered] = Resolver::resolve(InvoicePaymentService::class)->balanceExpressions();
        $open = (clone $base)->where('status', 'issued')->where('document_type', 'invoice')->whereRaw($adjusted . ' > ' . $covered);
        $groups = [
            'all' => $base,
            'open' => $open,
            'overdue' => (clone $open)->where('due_date', '<', Carbon::today('Europe/Prague')->toDateString()),
            'paid' => (clone $base)->where('status', 'paid')->where('document_type', 'invoice'),
            'draft' => (clone $base)->where('status', 'draft'),
            'proforma' => (clone $base)->where('document_type', 'proforma'),
            'cancelled' => (clone $base)->where('status', 'cancelled'),
        ];
        $result = [];
        foreach ($groups as $key => $query) {
            $amount = match ($key) {
                'open', 'overdue' => $adjusted . ' - ' . $covered,
                'all' => 'NULL',
                default => 'total_with_vat',
            };
            $result[$key] = \array_values($query->select('currency')->selectRaw('COUNT(*) AS records, ROUND(SUM(' . $amount . '), 2) AS amount')->groupBy('currency')->orderBy('currency')->get()->all());
        }

        return $result;
    }

    /**
     * @return array{currency:string,exchange_rate:string|null,rate_date:string|null,rate_source:string|null}
     */
    private function currency(Request $request): array
    {
        $data = $this->validateRequest(new Request($request->only(['currency', 'exchange_rate', 'rate_date'])), ['currency' => ['sometimes', 'in:CZK,EUR,USD,GBP'],
            'exchange_rate' => ['required_if:currency,EUR,USD,GBP', 'nullable', 'numeric', 'decimal:0,6', 'min:0.000001', 'max:999999'],
            'rate_date' => ['required_if:currency,EUR,USD,GBP', 'nullable', 'date_format:Y-m-d']]);
        $currency = $data->assertNullableString('currency') ?? 'CZK';
        $rate = $currency === 'CZK' ? null : $data->assertString('exchange_rate');
        $date = $currency === 'CZK' ? null : $data->assertString('rate_date');

        return ['currency' => $currency, 'exchange_rate' => $rate, 'rate_date' => $date,
            'rate_source' => $rate === null ? null : ($rate === Cache::get('quote:' . $currency . ':' . $date) ? 'CNB' : 'manual')];
    }

    /**
     * Detect an account or company change in another tab independently of revision numbers.
     */
    private function workspaceScope(User|null $owner): string
    {
        return \hash('sha256', $owner === null ? 'new' : ($owner->isGuestOwner() ? 'guest:' : 'account:') . Typer::assertInt($owner->getKey()) . ':' . $owner->getActiveCompanyId());
    }

    /**
     * Lock even when no draft row yet exists. Preserve the revision after submission.
     */
    private function replaceCopy(User $owner, int $expected, string|null $payload): bool
    {
        User::query()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
        $key = ['user_id' => $owner->getKey(), 'slot' => 'new'];
        $query = DB::table('invoice_drafts')->where($key);
        $revision = $query->lockForUpdate()->value('revision');
        if (($revision ?? 0) !== $expected) { return false; }
        $values = ['payload' => $payload, 'revision' => $expected + 1, 'updated_at' => \now()];
        if ($revision === null) {
            DB::table('invoice_drafts')->insert([...$key, ...$values, 'created_at' => \now()]);
        } else { $query->update($values); }

        return true;
    }
}
