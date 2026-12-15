<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Concerns;

use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Services\CompanyAccessService;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;

trait ResolvesInvoicingScopeTrait
{
    /**
     * Resolve the current account or anonymous invoicing actor.
     */
    protected function workspaceOwner(): User
    {
        return Resolver::resolve(CompanyAccessService::class)->owner() ?? throw new NotFoundHttpException();
    }

    /**
     * Resolve the active company through membership.
     */
    protected function activeCompany(): Company
    {
        return Resolver::resolve(CompanyAccessService::class)->mustActiveForUser($this->workspaceOwner());
    }

    /**
     * Resolve a company-owned client or fail without leaking its existence.
     */
    protected function scopedClient(string $parameter = 'client'): Client
    {
        return Client::query()
            ->where('company_id', $this->activeCompany()->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt($parameter))
            ->firstOrFail();
    }

    /**
     * Resolve a company-owned project or fail without leaking its existence.
     */
    protected function scopedProject(string $parameter = 'project'): Project
    {
        return Project::query()
            ->where('company_id', $this->activeCompany()->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt($parameter))
            ->firstOrFail();
    }

    /**
     * Resolve a company-owned invoice or fail without leaking its existence.
     */
    protected function scopedInvoice(string $parameter = 'invoice'): Invoice
    {
        return Invoice::query()
            ->where('company_id', $this->activeCompany()->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt($parameter))
            ->firstOrFail();
    }
}
