<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Notification;
use Thinkycz\LaravelCore\Models\DatabaseToken;
use Thinkycz\LaravelCore\Notifications\PasswordNewPasswordSettedNotification;
use Thinkycz\LaravelCore\Notifications\PasswordResetNotification;
use Thinkycz\LaravelCore\Support\Typer;

\test('guest can view forgot password page', function (): void {
    $response = $this->get('/forgot-password', $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('component', 'auth/ForgotPassword');
});

\test('unknown email receives the same response', function (): void {
    $response = $this->post('/forgot-password', [
        'email' => 'nobody@example.com',
    ]);

    $response->assertOk();
});

\test('known email receives a link without changing the password', function (): void {
    Notification::fake();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $originalHash = $user->getAuthPassword();

    $response = $this->post('/forgot-password', [
        'email' => $user->getEmail(),
    ], $this->inertiaHeaders());

    $response->assertOk();
    $response->assertJsonPath('component', 'auth/ForgotPassword');
    \assertInertiaFlash($response, 'success', \__('If the account exists, we will send a password reset link.'));

    $user->refresh();

    static::assertSame($originalHash, $user->getAuthPassword());

    Notification::assertSentTo($user, PasswordResetNotification::class);
});

\test('requesting a reset keeps existing database tokens', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    DatabaseToken::inject()
        ->login($user->getTable(), $user);

    $this->assertDatabaseCount('database_tokens', 1);

    $this->post('/forgot-password', [
        'email' => $user->getEmail(),
    ]);

    $this->assertDatabaseCount('database_tokens', 1);
});

\test('legacy password mode cannot replace the broker flow', function (): void {
    Config::set('auth.passwords.users.send_raw_password', true);

    Notification::fake();

    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);
    $originalHash = $user->getAuthPassword();

    $response = $this->post('/forgot-password', [
        'email' => $user->getEmail(),
    ], $this->inertiaHeaders());

    $response->assertOk();
    \assertInertiaFlash($response, 'success', \__('If the account exists, we will send a password reset link.'));

    $user->refresh();

    // Password is NOT regenerated in the broker flow; only a token is sent.
    static::assertSame($originalHash, $user->getAuthPassword());

    Notification::assertSentTo($user, PasswordResetNotification::class);
    Notification::assertNotSentTo($user, PasswordNewPasswordSettedNotification::class);
});
