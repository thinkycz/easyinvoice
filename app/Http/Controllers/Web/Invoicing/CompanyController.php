<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\PartyInputTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\InvoicingDataService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class CompanyController
{
    use PartyInputTrait;
    use ThrottlesWebRequests;

    /**
     * Show first-company onboarding or active-company settings.
     */
    public function edit(): Response
    {
        $company = Resolver::resolve(CompanyAccessService::class)->currentCompany();

        return Inertia::render('invoicing/company/Edit', [
            'company' => $company === null ? null : Resolver::resolve(InvoicingDataService::class)->company($company),
        ]);
    }

    /**
     * Create the first company or update the active company.
     */
    public function update(Request $request): RedirectResponse
    {
        $attributes = $this->supplierAttributes($request);
        $effective = $this->validateRequest($request, ['effective_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:' . \now('Europe/Prague')->toDateString()]])->assertNullableString('effective_on') ?? \now('Europe/Prague')->toDateString();
        $this->hit(Limit::perMinute(40)->by('company:' . $request->ip()));
        DB::transaction(static function () use ($attributes, $effective): void {
            $access = Resolver::resolve(CompanyAccessService::class);
            $user = User::auth() ?? $access->guest(true) ?? $access->createGuest();
            $company = $access->activeForUser($user);
            if ($company instanceof Company) {
                $company = Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();
                if ($attributes['is_vat_payer'] !== $company->isVatPayer()){
                    $history = DB::table('company_vat_periods')->where('company_id', $company->getKey());
                    if ((Typer::assertNullableString($history->max('effective_on')) ?? '') > $effective){Thrower::default()->message('effective_on', Typer::assertString(\__('VAT status changed. Review the tax date and contact your accountant.')))->throw(); }
                    if (!$history->exists()){
                        DB::table('company_vat_periods')->insert(['company_id' => $company->getKey(), 'effective_on' => '1900-01-01', 'payer' => $company->isVatPayer()]);
                    }
                    DB::table('company_vat_periods')->updateOrInsert(['company_id' => $company->getKey(), 'effective_on' => $effective], ['payer' => $attributes['is_vat_payer']]);
                }
                $company->update($attributes);

                return;
            }

            $created = Company::query()->create($attributes);
            $created->users()->attach($user->getKey());
            $user->forceFill(['active_company_id' => $created->getKey()])->save();
        });

        Inertia::flash('success', \__('Company saved.'));

        return Resolver::resolveRedirector()->to('/dashboard');
    }
}
