<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

\pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Architecture', 'Feature', 'Unit');

/**
 * Assert that the response carries an Inertia flash message
 * (success or error) under the given key.
 *
 * Works for both redirect responses (via the Inertia re-flash
 * mechanism) and 200 OK Inertia render responses (via the
 * `flash` prop the HandleInertiaRequests middleware injects).
 */
function assertInertiaFlash(TestResponse $response, string $key, mixed $message): void
{
    try {
        $response->assertInertiaFlash($key, $message);

        return;
    } catch (Throwable) {
        // Fall through to the props check for 200 OK render responses.
    }

    $flashed = $response->json('props.flash.' . $key);

    \expect($flashed)->toBe($message);
}

/**
 * @return array<string, bool|int|string|null>
 */
function guestCompanyPayload(): array
{
    return [
        'legal_name' => 'Test s.r.o.', 'display_name' => null, 'register_entry' => 'MS Praha, C 123', 'registration_number' => '27074358', 'vat_number' => 'CZ27074358',
        'is_vat_payer' => true, 'street' => 'Test 1', 'city' => 'Praha', 'postal_code' => '11000', 'email' => 'info@example.test',
        'phone' => null, 'bank_account' => '123456789', 'bank_code' => '2010', 'default_due_days' => 14,
    ];
}
