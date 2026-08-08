<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\ClientValidity;
use App\Models\Client;
use App\Services\InvoicingDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class ClientController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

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

        $paginator = $query->paginate(20)->withQueryString();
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
        $client = Client::query()->create(['company_id' => $this->activeCompany()->getKey(), ...$this->attributes($request)]);
        Inertia::flash('success', \__('Client created.'));

        return Resolver::resolveRedirector()->to('/clients/' . $client->getKey());
    }

    /**
     * Show a company-scoped client.
     */
    public function show(): Response
    {
        return Inertia::render('clients/Show', ['client' => Resolver::resolve(InvoicingDataService::class)->client($this->scopedClient())]);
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
        $client->update($this->attributes($request));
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

    /**
     * @return array<string, int|string|null>
     */
    protected function attributes(Request $request): array
    {
        $validity = Resolver::resolve(ClientValidity::class);
        $validated = $this->validateRequest($request, [
            'name' => $validity->name()->required()->toArray(),
            'registration_number' => $validity->registrationNumber()->nullable()->toArray(),
            'vat_number' => $validity->vatNumber()->nullable()->toArray(),
            'street' => $validity->street()->required()->toArray(),
            'city' => $validity->city()->required()->toArray(),
            'postal_code' => $validity->postalCode()->required()->toArray(),
            'email' => $validity->email()->nullable()->toArray(),
            'phone' => $validity->phone()->nullable()->toArray(),
            'payment_due_days' => $validity->dueDays()->nullable()->toArray(),
            'notes' => $validity->notes()->nullable()->toArray(),
        ]);

        return [
            'name' => $validated->assertString('name'), 'registration_number' => $validated->assertNullableString('registration_number'),
            'vat_number' => $validated->assertNullableString('vat_number'), 'street' => $validated->assertString('street'),
            'city' => $validated->assertString('city'), 'postal_code' => $validated->assertString('postal_code'), 'country_code' => 'CZ',
            'email' => $validated->assertNullableString('email'), 'phone' => $validated->assertNullableString('phone'),
            'payment_due_days' => $validated->mustParseNullableInt('payment_due_days'), 'notes' => $validated->assertNullableString('notes'),
        ];
    }
}
