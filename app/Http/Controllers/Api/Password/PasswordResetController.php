<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Password;

use App\Enums\GuardEnum;
use App\Models\User;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Thinkycz\LaravelCore\Http\ApiFormRequest;
use Thinkycz\LaravelCore\Routing\AutomaticController;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use Thinkycz\LaravelCore\Validation\AuthValidity;

class PasswordResetController extends AutomaticController
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(ApiFormRequest $request): SymfonyResponse
    {
        $validated = $this->validate($request);

        $this->hit($this->limit());

        $passwordDriver = $validated->parseNullableString('guard') ?? $this->getDefaultPasswordDriver();

        $passwordBroker = Resolver::resolvePasswordBroker($passwordDriver);

        $userProvider = Resolver::resolveEloquentUserProvider($this->getUserProviderForPasswordDriver($passwordDriver));

        $user = Typer::assertNullableInstance($userProvider->retrieveByCredentials([
            'email' => $validated->assertString('email'),
        ]), User::class);

        if ($user instanceof User === false) {
            $request->thrower()
                ->error('email', PasswordBroker::INVALID_USER)
                ->throw();
        }

        $user = DB::transaction(static function () use ($user, $passwordBroker, $validated, $request, $userProvider): User {
            $user = User::query()->whereKey($user->getKey())->where('email', $validated->assertString('email'))->lockForUpdate()->firstOrFail();
            $tokenExists = $passwordBroker->tokenExists($user, $validated->assertString('token'));

            if ($tokenExists === false) {
                $request->thrower()
                    ->error('token', PasswordBroker::INVALID_TOKEN)
                    ->throw();
            }

            $user->update([
                'password' => $validated->assertString('password'),
            ]);

            if ($user->getRememberToken() !== '') {
                $userProvider->updateRememberToken($user, Str::random(60));
            }

            $user->databaseTokens()->getQuery()->delete();

            $passwordBroker->deleteToken($user);

            return $user;
        });

        Resolver::resolveDatabaseTokenGuard($user->getTable())->login($user);

        return $user->meResource()->response();
    }

    /**
     * Validate the incoming request.
     */
    protected function validate(ApiFormRequest $request): Parser
    {
        $authValidity = AuthValidity::inject();

        return $request->builder()
            ->rules([
                'token' => $authValidity->passwordResetToken()->required(),
                'email' => $authValidity->email()->required(),
                'password' => $authValidity->password()->required(),
            ])
            ->guard(GuardEnum::values())
            ->jsonApi()
            ->validate();
    }

    /**
     * Get the default password broker name.
     */
    protected function getDefaultPasswordDriver(): string
    {
        return Config::inject()->assertString('auth.defaults.passwords');
    }

    /**
     * Get the user provider for the given password driver.
     */
    protected function getUserProviderForPasswordDriver(string $passwordDriver): string
    {
        $config = Config::inject();

        $defaultUserProvider = $config->assertString('auth.defaults.provider');

        return $config->assertNullableString('auth.passwords.' . $passwordDriver . '.provider') ?? $defaultUserProvider;
    }
}
