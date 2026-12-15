<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Concerns;

use App\Http\Validation\ClientValidity;
use App\Http\Validation\CompanyValidity;
use App\Services\CzechInvoiceRulesService;
use Illuminate\Http\Request;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

trait PartyInputTrait
{
    use ValidatesWebRequests;

    /**
     * @return array<string, bool|int|string|null>
     */
    protected function supplierAttributes(Request $request): array
    {
        $validity = Resolver::resolve(CompanyValidity::class);
        $validated = $this->validateRequest($request, [
            'document_language' => ['nullable', 'in:cs,sk,en'], 'bic' => ['nullable', 'regex:/^[A-Z]{6}[A-Z0-9]{2}([A-Z0-9]{3})?$/D'],
            'register_entry' => ['required', 'string', 'max:255'],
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

        (new CzechInvoiceRulesService())->identity($validated->assertNullableString('registration_number'), $validated->assertNullableString('vat_number'), $request->string('country_code', 'CZ')->toString());

        return [
            'document_language' => $validated->assertNullableString('document_language') ?? 'cs', 'bic' => $validated->assertNullableString('bic'), 'register_entry' => $validated->assertString('register_entry'),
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
    }

    /**
     * @return array<string, int|string|null>
     */
    protected function customerAttributes(Request $request): array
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

        (new CzechInvoiceRulesService())->identity($validated->assertNullableString('registration_number'), $validated->assertNullableString('vat_number'), $request->string('country_code', 'CZ')->toString());

        return [
            'name' => $validated->assertString('name'), 'registration_number' => $validated->assertNullableString('registration_number'),
            'vat_number' => $validated->assertNullableString('vat_number'), 'street' => $validated->assertString('street'),
            'city' => $validated->assertString('city'), 'postal_code' => $validated->assertString('postal_code'), 'country_code' => 'CZ',
            'email' => $validated->assertNullableString('email'), 'phone' => $validated->assertNullableString('phone'),
            'payment_due_days' => $validated->mustParseNullableInt('payment_due_days'), 'notes' => $validated->assertNullableString('notes'),
        ];
    }
}
