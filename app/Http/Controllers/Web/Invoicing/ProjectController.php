<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\ProjectStatusEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\ProjectValidity;
use App\Models\Client;
use App\Models\Project;
use App\Services\InvoicingDataService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class ProjectController
{
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Number of records per page.
     */
    public const int TAKE = 20;

    /**
     * Show the company-scoped project list.
     */
    public function index(Request $request): Response
    {
        $search = Typer::mustParseNullableString($request->query('search'));
        $status = Typer::mustParseNullableString($request->query('status'));
        $query = Project::query()->where('company_id', $this->activeCompany()->getKey())->orderBy('name');
        if ($search !== null && $search !== '') { Project::scopeSearch($query, $search); }
        if ($status !== null && $status !== '') { $query->where('status', $status); }
        $paginator = $query->paginate(self::TAKE)->withQueryString();
        $paginator->through(fn(Project $project): array => Resolver::resolve(InvoicingDataService::class)->project($project));

        return Inertia::render('projects/Index', ['projects' => $paginator, 'filters' => ['search' => $search, 'status' => $status], 'statuses' => ProjectStatusEnum::values()]);
    }

    /**
     * Show the project creation form.
     */
    public function create(): Response
    {
        return Inertia::render('projects/Form', ['project' => null, 'clients' => $this->clientOptions(), 'statuses' => ProjectStatusEnum::values()]);
    }

    /**
     * Persist a company-scoped project.
     */
    public function store(Request $request): RedirectResponse
    {
        $attributes = $this->attributes($request);
        $this->hit(Limit::perMinute(40)->by('project:' . $request->ip()));
        $project = Project::query()->create(['company_id' => $this->activeCompany()->getKey(), ...$attributes]);
        Inertia::flash('success', \__('Project created.'));

        return Resolver::resolveRedirector()->to('/projects/' . $project->getKey());
    }

    /**
     * Show a company-scoped project.
     */
    public function show(): Response
    {
        return Inertia::render('projects/Show', ['project' => Resolver::resolve(InvoicingDataService::class)->project($this->scopedProject())]);
    }

    /**
     * Show the project editing form.
     */
    public function edit(): Response
    {
        return Inertia::render('projects/Form', ['project' => Resolver::resolve(InvoicingDataService::class)->project($this->scopedProject()), 'clients' => $this->clientOptions(), 'statuses' => ProjectStatusEnum::values()]);
    }

    /**
     * Update a company-scoped project.
     */
    public function update(Request $request): RedirectResponse
    {
        $project = $this->scopedProject();
        $project->update($this->attributes($request));
        Inertia::flash('success', \__('Project updated.'));

        return Resolver::resolveRedirector()->to('/projects/' . $project->getKey());
    }

    /**
     * @return array<string, int|string|null>
     */
    protected function attributes(Request $request): array
    {
        $validity = Resolver::resolve(ProjectValidity::class);
        $validated = $this->validateRequest($request, [
            'client_id' => $validity->clientId()->required()->toArray(), 'name' => $validity->name()->required()->toArray(),
            'project_number' => $validity->projectNumber()->nullable()->toArray(), 'contract_number' => $validity->contractNumber()->nullable()->toArray(),
            'hourly_rate' => $validity->hourlyRate()->nullable()->toArray(), 'payment_due_days' => $validity->dueDays()->nullable()->toArray(),
            'status' => $validity->status()->required()->toArray(), 'notes' => $validity->notes()->nullable()->toArray(),
        ]);
        $clientId = $validated->mustParseInt('client_id');
        Client::query()->where('company_id', $this->activeCompany()->getKey())->whereKey($clientId)->firstOrFail();

        return [
            'client_id' => $clientId, 'name' => $validated->assertString('name'),
            'project_number' => $validated->assertNullableString('project_number'), 'contract_number' => $validated->assertNullableString('contract_number'),
            'hourly_rate' => $validated->assertNullableString('hourly_rate'), 'payment_due_days' => $validated->mustParseNullableInt('payment_due_days'),
            'status' => $validated->assertString('status'), 'notes' => $validated->assertNullableString('notes'),
        ];
    }

    /**
     * @return array<int, array{id:int,name:string}>
     */
    protected function clientOptions(): array
    {
        return Client::query()->where('company_id', $this->activeCompany()->getKey())->whereNull('archived_at')->orderBy('name')->get()
            ->map(static fn(Client $client): array => ['id' => $client->getKey(), 'name' => $client->getName()])->values()->all();
    }
}
