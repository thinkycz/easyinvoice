<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Validation\AuthValidity;

class ForgotPasswordController
{
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Show the forgot password page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/ForgotPassword');
    }

    /**
     * Request a throttled reset link with a uniform response for all valid addresses.
     */
    public function store(Request $request): Response
    {
        $authValidity = AuthValidity::inject();

        $validated = $this->validateRequest($request, [
            'email' => $authValidity->email()->required()->toArray(),
        ]);

        $this->hit($this->limit());
        Resolver::resolvePasswordBroker('users')->sendResetLink(['email' => $validated->assertString('email')]);
        Inertia::flash('success', \__('If the account exists, we will send a password reset link.'));

        return Inertia::render('auth/ForgotPassword');
    }
}
