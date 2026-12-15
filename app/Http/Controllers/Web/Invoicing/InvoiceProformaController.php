<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Enums\VatRateEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Services\CzechInvoiceRulesService;
use App\Services\InvoicePdfService;
use App\Services\InvoiceProformaService;
use App\Services\InvoicingDataService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceProformaController
{
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Show the proforma creation form.
     */
    public function create(): InertiaResponse
    {
        return $this->form(null);
    }

    /**
     * Store a proforma draft.
     */
    public function store(Request $request): RedirectResponse
    {
        $input = $this->proformaInput($request);
        $this->hit(Limit::perMinute(40)->by('invoiceproforma:' . $request->ip()));
        $proforma = Resolver::resolve(InvoiceProformaService::class)->create(
            $this->activeCompany(),
            $this->workspaceOwner(),
            $input['client'],
            $input['project'],
            $input['issue_date'],
            $input['due_date'],
            $input['notes'],
            $input['items'],
        );
        Inertia::flash('success', \__('Proforma draft created.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $proforma->getKey());
    }

    /**
     * Show the editable proforma draft.
     */
    public function edit(): InertiaResponse
    {
        $proforma = $this->scopedProforma();
        if ($proforma->getStatus() !== InvoiceStatusEnum::DRAFT) {
            throw new ConflictHttpException('Only draft proformas may be edited.');
        }

        return $this->form($proforma);
    }

    /**
     * Update the editable proforma draft.
     */
    public function update(Request $request): RedirectResponse
    {
        $proforma = $this->scopedProforma();
        $input = $this->proformaInput($request);
        Resolver::resolve(InvoiceProformaService::class)->update(
            $proforma,
            $this->activeCompany(),
            $input['client'],
            $input['project'],
            $input['issue_date'],
            $input['due_date'],
            $input['notes'],
            $input['items'],
        );
        Inertia::flash('success', \__('Proforma draft updated.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $proforma->getKey());
    }

    /**
     * Delete an editable proforma draft.
     */
    public function destroy(): RedirectResponse
    {
        $proforma = $this->scopedProforma();
        Resolver::resolve(InvoiceProformaService::class)->delete($proforma, $this->activeCompany());
        Inertia::flash('success', \__('Proforma draft deleted.'));

        return Resolver::resolveRedirector()->to('/invoices');
    }

    /**
     * Issue and snapshot a proforma.
     */
    public function issue(): RedirectResponse
    {
        $proforma = Resolver::resolve(InvoiceProformaService::class)->issue($this->scopedProforma(), $this->activeCompany());
        Resolver::resolve(InvoicePdfService::class)->contents($proforma);
        Inertia::flash('success', \__('Proforma issued.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $proforma->getKey());
    }

    /**
     * Show conversion preview and compliance guidance.
     */
    public function convert(): InertiaResponse
    {
        $proforma = $this->scopedProforma();
        Resolver::resolve(InvoiceProformaService::class)->assertConvertible($proforma, $this->activeCompany());
        $today = Carbon::today('Europe/Prague');

        return Inertia::render('invoices/ProformaConvert', [
            'proforma' => Resolver::resolve(InvoicingDataService::class)->invoice($proforma, true),
            'defaults' => [
                'issue_date' => $today->toDateString(),
                'tax_date' => $today->toDateString(),
                'due_date' => $this->dueDate($proforma, $today)->toDateString(),
            ],
            'is_vat_payer' => $this->activeCompany()->isVatPayer(),
        ]);
    }

    /**
     * Create one editable final-invoice draft.
     */
    public function storeConversion(Request $request): RedirectResponse
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest($request, [
            'issue_date' => $validity->date()->required()->toArray(),
            'tax_date' => $validity->date()->required()->toArray(),
            'due_date' => $validity->date()->required()->toArray(),
        ]);
        $issueDate = $validated->assertString('issue_date');
        $dueDate = $validated->assertString('due_date');
        if (Carbon::parse($dueDate)->lt(Carbon::parse($issueDate))) {
            Thrower::default()->message('due_date', Typer::assertString(\__('Due date must not be before issue date.')))->throw();
        }
        $final = Resolver::resolve(InvoiceProformaService::class)->convert(
            $this->scopedProforma(),
            $this->activeCompany(),
            $this->workspaceOwner(),
            $issueDate,
            $validated->assertString('tax_date'),
            $dueDate,
        );
        Inertia::flash('success', \__('Final invoice draft created.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $final->getKey() . '/edit');
    }

    /**
     * Render a proforma editor.
     */
    protected function form(Invoice|null $proforma): InertiaResponse
    {
        $company = $this->activeCompany();
        $today = Carbon::today('Europe/Prague');

        return Inertia::render('invoices/Form', [
            'invoice' => $proforma === null ? null : Resolver::resolve(InvoicingDataService::class)->invoice($proforma, true),
            'document_type' => InvoiceDocumentTypeEnum::PROFORMA->value,
            'clients' => $this->clientOptions(),
            'projects' => $this->projectOptions(),
            'vat_rates' => $company->isVatPayer() ? VatRateEnum::values() : [VatRateEnum::ZERO->value],
            'is_vat_payer' => $company->isVatPayer(),
            'default_due_days' => $company->getDefaultDueDays(),
            'defaults' => $proforma === null ? [
                'issue_date' => $today->toDateString(),
                'tax_date' => null,
                'due_date' => $today->copy()->addDays($company->getDefaultDueDays())->toDateString(),
            ] : null,
        ]);
    }

    /**
     * Validate a proforma payload and resolve company-owned relations.
     *
     * @return array{client:Client,project:Project|null,issue_date:string,due_date:string,notes:string|null,items:list<array{description:string,quantity:string,unit:string,unit_price_without_vat:string,vat_rate:string}>}
     */
    protected function proformaInput(Request $request): array
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest($request, [
            'client_id' => $validity->clientId()->required()->toArray(),
            'project_id' => $validity->projectId()->nullable()->toArray(),
            'issue_date' => $validity->date()->required()->toArray(),
            'due_date' => $validity->date()->required()->toArray(),
            'notes' => $validity->notes()->nullable()->toArray(),
            'items' => $validity->items()->required()->toArray(),
            'items.*.description' => $validity->description()->required()->toArray(),
            'items.*.quantity' => $validity->quantity()->required()->toArray(),
            'items.*.unit' => $validity->unit()->required()->toArray(),
            'items.*.unit_price_without_vat' => $validity->unitPrice()->required()->toArray(),
            'items.*.vat_rate' => $validity->vatRate()->required()->toArray(),
        ]);
        $company = $this->activeCompany();
        $client = Client::query()->where('company_id', $company->getKey())
            ->whereKey($validated->mustParseInt('client_id'))->whereNull('archived_at')->firstOrFail();
        $projectId = $validated->mustParseNullableInt('project_id');
        $project = $projectId === null ? null : Project::query()->where('company_id', $company->getKey())
            ->where('client_id', $client->getKey())->whereKey($projectId)->firstOrFail();
        $issueDate = $validated->assertString('issue_date');
        $dueDate = $validated->assertString('due_date');
        if (Carbon::parse($dueDate)->lt(Carbon::parse($issueDate))) {
            Thrower::default()->message('due_date', Typer::assertString(\__('Due date must not be before issue date.')))->throw();
        }
        $items = [];
        foreach ($validated->assertArray('items') as $item) {
            $parser = new Parser(Typer::assertArray($item));
            $items[] = [
                'description' => $parser->assertString('description'),
                'quantity' => $parser->assertString('quantity'),
                'unit' => $parser->assertString('unit'),
                'unit_price_without_vat' => $parser->assertString('unit_price_without_vat'),
                'vat_rate' => (new CzechInvoiceRulesService())->rate($company->isVatPayer(), $issueDate, $company->isVatPayer() ? $parser->assertString('vat_rate') : VatRateEnum::ZERO->value, $request->string('tax_classification', $company->isVatPayer() ? 'domestic' : 'non_payer')->toString()),
            ];
        }

        return [
            'client' => $client,
            'project' => $project,
            'issue_date' => $issueDate,
            'due_date' => $dueDate,
            'notes' => $validated->assertNullableString('notes'),
            'items' => $items,
        ];
    }

    /**
     * Resolve one active-company proforma.
     */
    protected function scopedProforma(): Invoice
    {
        $proforma = $this->scopedInvoice('proforma');
        if ($proforma->getDocumentType() !== InvoiceDocumentTypeEnum::PROFORMA) {
            throw new ConflictHttpException('The selected document is not a proforma.');
        }

        return $proforma;
    }

    /**
     * Calculate due-date precedence for conversion.
     */
    protected function dueDate(Invoice $proforma, Carbon $issueDate): Carbon
    {
        $project = $proforma->getProjectId() === null ? null : $proforma->project()->first();
        $client = Typer::assertInstance($proforma->client()->firstOrFail(), Client::class);
        $days = $project instanceof Project && $project->getPaymentDueDays() !== null
            ? $project->getPaymentDueDays()
            : ($client->getPaymentDueDays() ?? $this->activeCompany()->getDefaultDueDays());

        return $issueDate->copy()->addDays($days);
    }

    /**
     * Return active client options.
     *
     * @return array<int, array{id:int,name:string,search:string,payment_due_days:int|null}>
     */
    protected function clientOptions(): array
    {
        return Client::query()->where('company_id', $this->activeCompany()->getKey())->whereNull('archived_at')->orderBy('name')->get()
            ->map(static fn(Client $client): array => [
                'id' => $client->getKey(),
                'name' => $client->getName(), 'search' => \implode(' ', [$client->getRegistrationNumber(), $client->getCity(), $client->getEmail()]),
                'payment_due_days' => $client->getPaymentDueDays(),
            ])->values()->all();
    }

    /**
     * Return active project options.
     *
     * @return array<int, array{id:int,client_id:int,name:string,payment_due_days:int|null}>
     */
    protected function projectOptions(): array
    {
        return Project::query()->where('company_id', $this->activeCompany()->getKey())->where('status', 'active')->orderBy('name')->get()
            ->map(static fn(Project $project): array => [
                'id' => $project->getKey(),
                'client_id' => $project->getClientId(),
                'name' => $project->getName(),
                'payment_due_days' => $project->getPaymentDueDays(),
            ])->values()->all();
    }
}
