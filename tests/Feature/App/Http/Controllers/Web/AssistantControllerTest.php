<?php

declare(strict_types=1);

use App\Models\User;
use Database\Factories\UserFactory;
use Thinkycz\LaravelCore\Support\Typer;

\test('authenticated user can view the assistant at its new route', function (): void {
    $user = Typer::assertInstance(UserFactory::new()->createOne(), User::class);

    $this->be($user, 'users')->get('/assistant', $this->inertiaHeaders())
        ->assertOk()->assertJsonPath('component', 'Dashboard');
});
