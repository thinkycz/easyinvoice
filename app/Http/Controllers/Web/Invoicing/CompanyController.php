<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\CompanyValidity;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\InvoicingDataService;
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
    use ValidatesWebRequests;

    /**
     * Show first-company onboarding or active-company settings.
     */
    public function edit(): Response
    {
        $company = Resolver::resolve(CompanyAccessService::class)->activeForUser(User::mustAuth());

        return Inertia::render('invoicing/company/Edit', [
            'company' => $company === null ? null : Resolver::resolve(InvoicingDataService::class)->company($company),
        ]);
    }

    /**
     * Create the first company or update the active company.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = User::mustAuth();
        $validity = Resolver::resolve(CompanyValidity::class);
        $validated = $this->validateRequest($request, [
            'legal_name' => $validity->legalName()->required()->toArray(),
            'display_name' => $validity->displayName()->nullable()->toArray(),
            'registration_number' => $validity->registrationNumber()->required()->toArray(),
            'vat_number' => $validity->vatNumber()->nullable()->toArray(),
            'is_vat_payer' => $validity->isVatPayer()->required()->toArray(),
            'street' => $validity->street()->required()->toArray(),
            'city' => $validity->city()->required()->toArray(),
            'postal_code' => $validity->postalCode()->required()->toArray(),
            'email' => $validity->email()->required()->toArray(),
            'phone' => $validity->phone()->nullable()->toArray(),
            'bank_account' => $validity->bankAccount()->required()->toArray(),
            'bank_code' => $validity->bankCode()->required()->toArray(),
            'default_due_days' => $validity->dueDays()->required()->toArray(),
        ]);

        if ($validated->assertBool('is_vat_payer') && $validated->assertNullableString('vat_number') === null) {
            Thrower::default()->message('vat_number', Typer::assertString(\__('VAT number is required for VAT payers.')))->throw();
        }

        $attributes = [
            'legal_name' => $validated->assertString('legal_name'),
            'display_name' => $validated->assertNullableString('display_name'),
            'registration_number' => $validated->assertString('registration_number'),
            'vat_number' => $validated->assertNullableString('vat_number'),
            'is_vat_payer' => $validated->assertBool('is_vat_payer'),
            'street' => $validated->assertString('street'),
            'city' => $validated->assertString('city'),
            'postal_code' => $validated->assertString('postal_code'),
            'country_code' => 'CZ',
            'email' => $validated->assertString('email'),
            'phone' => $validated->assertNullableString('phone'),
            'bank_account' => $validated->assertString('bank_account'),
            'bank_code' => $validated->assertString('bank_code'),
            'default_due_days' => $validated->mustParseInt('default_due_days'),
        ];
        $company = Resolver::resolve(CompanyAccessService::class)->activeForUser($user);

        DB::transaction(static function () use ($user, $company, $attributes): void {
            if ($company instanceof Company) {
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
