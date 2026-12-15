<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Settings;

use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Models\User;
use App\Services\WorkspaceDeletionService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;
use Thinkycz\LaravelCore\Validation\AuthValidity;

class SettingsController
{
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * A signed-in owner must explicitly confirm permanent deletion and reauthenticate.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $id = User::mustAuth()->getKey();
        $data = $this->validateRequest($request, ['current_password' => ['required', 'string', 'max:255'], 'confirmed' => ['accepted']]);
        $this->hit(Limit::perMinute(5)->by('close-account:' . $id));
        DB::transaction(static function () use ($id, $data): void {
            $user = User::query()->whereKey($id)->whereNotNull('email')->lockForUpdate()->firstOrFail();
            if (!Resolver::resolveHasher()->check($data->assertString('current_password'), $user->getAuthPassword())){
                Thrower::default()->message('current_password', Typer::assertString(\__('auth.password')))->throw();
            }
            Resolver::resolve(WorkspaceDeletionService::class)->removeLocked($user);
        });
        Resolver::resolveDatabaseTokenGuard('users')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Resolver::resolveRedirector()->to('/');
    }

    /**
     * Show the unified settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/Index');
    }

    /**
     * Update profile details (email, locale).
     */
    public function updateProfile(Request $request): RedirectResponse
    {
        $user = User::mustAuth();
        $authValidity = AuthValidity::inject();

        $validated = $this->validateRequest($request, [
            'email' => $authValidity->email()->unique('users', 'email', $user->getKey())->required()->toArray(),
            'locale' => $authValidity->locale()->required()->toArray(),
        ]);

        $user->update([
            'email' => $validated->assertString('email'),
            'locale' => $validated->assertString('locale'),
        ]);

        Inertia::flash('success', \__('Profile updated.'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Update the user's password.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = User::mustAuth();
        $authValidity = AuthValidity::inject();

        $validated = $this->validateRequest($request, [
            'password' => $authValidity->password()->required()->toArray(),
            'new_password' => $authValidity->password()->required()->toArray(),
        ]);

        $hasher = Resolver::resolveHasher();

        if (!$hasher->check($validated->assertString('password'), $user->getAuthPassword())) {
            Thrower::default()->message('password', Typer::assertString(\__('auth.password')))->throw();
        }

        DB::transaction(function () use ($user, $validated): void {
            $user->update([
                'password' => $validated->assertString('new_password'),
            ]);

            $user->databaseTokens()->getQuery()->delete();
        });

        Inertia::flash('success', \__('Password updated.'));

        return Resolver::resolveRedirector()->back();
    }
}
