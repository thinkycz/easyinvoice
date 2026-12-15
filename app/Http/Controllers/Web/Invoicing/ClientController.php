<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\PartyInputTrait;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Models\Client;
use App\Models\Invoice;
use App\Services\InvoicePaymentService;
use App\Services\InvoicingDataService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class ClientController
{
    use PartyInputTrait;
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;

    /**
     * Number of records per page.
     */
    public const int TAKE = 20;

    /**
     * Show the company-scoped client list.
     */
    public function index(Request $request): Response
    {
        $company = $this->activeCompany();
        $search = Typer::mustParseNullableString($request->query('search'));
        $archived = Typer::mustParseNullableString($request->query('archived')) ?? 'active';
        $query = Client::query()->where('company_id', $company->getKey())->orderBy('name');

        if ($search !== null && $search !== '') {
            Client::scopeSearch($query, $search);
        }

        if ($archived === 'archived') {
            $query->whereNotNull('archived_at');
        } elseif ($archived === 'all') {
        } else {
            $query->whereNull('archived_at');
        }

        $paginator = $query->paginate(self::TAKE)->withQueryString();
        $paginator->through(fn(Client $client): array => Resolver::resolve(InvoicingDataService::class)->client($client));

        return Inertia::render('clients/Index', ['clients' => $paginator, 'filters' => ['search' => $search, 'archived' => $archived]]);
    }

    /**
     * Show the client creation form.
     */
    public function create(): Response
    {
        $this->activeCompany();

        return Inertia::render('clients/Form', ['client' => null]);
    }

    /**
     * Persist a company-scoped client.
     */
    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->customerAttributes($request);
        $this->hit(Limit::perMinute(40)->by('client:' . $request->ip()));
        $client = Client::query()->create(['company_id' => $this->activeCompany()->getKey(), ...$attributes]);
        Inertia::flash('success', \__('Client created.'));

        return Resolver::resolveRedirector()->to('/clients/' . $client->getKey());
    }

    /**
     * Show a company-scoped client.
     */
    public function show(): Response
    {
        $client = $this->scopedClient();
        $query = Invoice::query()->where('company_id', $client->getCompanyId())->where('client_id', $client->getKey());
        $balances = [];
        foreach (['CZK', 'USD', 'GBP', 'EUR'] as $currency) {
            $balance = Resolver::resolve(InvoicePaymentService::class)->balances((clone $query)->where('document_type', 'invoice')->where('status', 'issued')->where('currency', $currency));
            if ($balance['count'] > 0) { $balances[] = $balance['total'] . ' ' . $currency; }
        }

        return Inertia::render('clients/Show', ['client' => Resolver::resolve(InvoicingDataService::class)->client($client), 'balance' => \implode(' · ', $balances),
            'recent' => $query->latest('issue_date')->limit(8)->get()->map(static fn(Invoice $invoice): array => ['id' => $invoice->getKey(), 'number' => $invoice->getNumber(), 'total' => $invoice->getTotalWithVat(), 'currency' => $invoice->getCurrency()])]);
    }

    /**
     * Show the client editing form.
     */
    public function edit(): Response
    {
        return Inertia::render('clients/Form', ['client' => Resolver::resolve(InvoicingDataService::class)->client($this->scopedClient())]);
    }

    /**
     * Update a company-scoped client.
     */
    public function update(Request $request): RedirectResponse
    {
        $client = $this->scopedClient();
        $client->update($this->customerAttributes($request));
        Inertia::flash('success', \__('Client updated.'));

        return Resolver::resolveRedirector()->to('/clients/' . $client->getKey());
    }

    /**
     * Archive a company-scoped client.
     */
    public function archive(): RedirectResponse
    {
        $this->scopedClient()->update(['archived_at' => Carbon::now()]);
        Inertia::flash('success', \__('Client archived.'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Restore a company-scoped client.
     */
    public function restore(): RedirectResponse
    {
        $this->scopedClient()->update(['archived_at' => null]);
        Inertia::flash('success', \__('Client restored.'));

        return Resolver::resolveRedirector()->back();
    }
}
