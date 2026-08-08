<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('user can create the first company transactionally', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $response = $this->be($user, 'users')->post('/invoicing/company', [
        'legal_name' => 'Test s.r.o.', 'display_name' => null, 'registration_number' => '12345678', 'vat_number' => 'CZ12345678',
        'is_vat_payer' => true, 'street' => 'Test 1', 'city' => 'Praha', 'postal_code' => '11000', 'email' => 'info@example.test',
        'phone' => null, 'bank_account' => '123456789', 'bank_code' => '2010', 'default_due_days' => 14,
    ]);

    $response->assertRedirect('/dashboard');
    $this->assertDatabaseHas('companies', ['legal_name' => 'Test s.r.o.']);
    $this->assertDatabaseHas('company_user', ['user_id' => $user->getKey()]);
    \expect($user->fresh()?->getActiveCompanyId())->not->toBeNull();
});
