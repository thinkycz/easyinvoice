<?php

declare(strict_types=1);

use App\Models\Client;
use App\Models\Company;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('clients are created and read only inside the active company', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();

    $this->be($user, 'users')->post('/clients', [
        'name' => 'Acme s.r.o.', 'registration_number' => '12345678', 'vat_number' => null, 'street' => 'Main 1', 'city' => 'Praha',
        'postal_code' => '11000', 'email' => null, 'phone' => null, 'payment_due_days' => null, 'notes' => null,
    ])->assertRedirect();
    $this->assertDatabaseHas('clients', ['company_id' => $company->getKey(), 'name' => 'Acme s.r.o.']);

    $other = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $foreign = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $other->getKey()]), Client::class);
    $this->be($user, 'users')->get('/clients/' . $foreign->getKey())->assertNotFound();
});
