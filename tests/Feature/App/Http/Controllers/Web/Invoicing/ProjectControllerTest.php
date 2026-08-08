<?php

declare(strict_types=1);

use App\Models\Client;
use App\Models\Company;
use App\Models\User;
use Database\Factories\ClientFactory;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('project client must belong to the active company', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $company = Typer::assertInstance(CompanyFactory::new()->createOne(), Company::class);
    $company->users()->attach($user->getKey());
    $user->forceFill(['active_company_id' => $company->getKey()])->save();
    $client = Typer::assertInstance(ClientFactory::new()->createOne(['company_id' => $company->getKey()]), Client::class);

    $this->be($user, 'users')->post('/projects', [
        'client_id' => $client->getKey(), 'name' => 'Website', 'project_number' => null, 'contract_number' => null,
        'hourly_rate' => '1500.00', 'payment_due_days' => 10, 'status' => 'active', 'notes' => null,
    ])->assertRedirect();
    $this->assertDatabaseHas('projects', ['company_id' => $company->getKey(), 'client_id' => $client->getKey(), 'name' => 'Website']);
});
