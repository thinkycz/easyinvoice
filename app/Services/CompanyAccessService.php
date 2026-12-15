<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class CompanyAccessService
{
    /**
     * Browser capability for the anonymous workspace.
     */
    public const string GUEST_COOKIE = 'easyinvoice_workspace';

    /**
     * Fixed lifetime, also enforced by the database lookup.
     */
    private const int GUEST_DAYS = 90;

    /**
     * An authenticated account always takes precedence over this browser's guest workspace.
     */
    public function owner(): User|null
    {
        return User::auth() ?? $this->guest();
    }

    /**
     * Resolve a browser's anonymous owner without authenticating it for account routes.
     */
    public function guest(bool $lock = false): User|null
    {
        $key = Resolver::resolveRequest()->cookie(self::GUEST_COOKIE);
        if (!\is_string($key) || \mb_strlen($key) !== 64) {
            return null;
        }
        $query = User::query()->whereNull('email')->whereNull('password')
            ->where('guest_access_hash', \hash('sha256', $key))->where('guest_expires_at', '>', \now());
        if ($lock) {
            $query->lockForUpdate();
        }

        $user = $query->first();
        if ($user !== null && Carbon::parse($user->guestExpiry())->lte(\now()->addDays(self::GUEST_DAYS - 1))) {
            $until = \now()->addDays(self::GUEST_DAYS);
            if (User::query()->whereKey($user->getKey())->where('guest_access_hash', \hash('sha256', $key))
                ->where('guest_expires_at', $user->guestExpiry())->update(['guest_expires_at' => $until]) === 1) {
                $this->queueCookie($key);
                $user->refresh();
            }
        }

        return $user;
    }

    /**
     * Create an anonymous audit identity when saving a company or working copy.
     */
    public function createGuest(): User
    {
        $key = \bin2hex(\random_bytes(32));
        $owner = new User();
        $owner->forceFill([
            'active_company_id' => null,
            'email' => null,
            'locale' => Resolver::resolveApp()->getLocale(),
            'guest_access_hash' => \hash('sha256', $key),
            'guest_expires_at' => \now()->addDays(self::GUEST_DAYS),
        ])->save();
        $this->queueCookie($key);

        return $owner;
    }

    /**
     * Exchange a single-use recovery code for a new browser credential.
     */
    public function recover(string $code): bool
    {
        $key = \bin2hex(\random_bytes(32));
        $changed = User::query()->whereNull('email')->whereNull('password')
            ->where('guest_recovery_hash', \hash('sha256', $code))
            ->where('guest_expires_at', '>', \now()->subDays(30))
            ->update(['guest_access_hash' => \hash('sha256', $key), 'guest_recovery_hash' => null, 'guest_expires_at' => \now()->addDays(self::GUEST_DAYS)]);
        if ($changed !== 1) { return false; }
        $this->queueCookie($key);

        return true;
    }

    /**
     * Resolve the company for dashboard and onboarding, including first visits.
     */
    public function currentCompany(): Company|null
    {
        $owner = $this->owner();

        return $owner === null ? null : $this->activeForUser($owner);
    }

    /**
     * Resolve the user's active company through explicit membership.
     */
    public function activeForUser(User $user): Company|null
    {
        $activeCompanyId = $user->getActiveCompanyId();

        if ($activeCompanyId === null) {
            return null;
        }

        return Typer::assertNullableInstance(
            $user->companies()->whereKey($activeCompanyId)->first(),
            Company::class,
        );
    }

    /**
     * Resolve the mandatory active company.
     */
    public function mustActiveForUser(User $user): Company
    {
        $company = $this->activeForUser($user);

        if ($company === null) {
            throw new NotFoundHttpException('Active company not found.');
        }

        return $company;
    }

    /**
     * Scope a business query to the active company.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param Builder<TModel> $builder
     *
     * @return Builder<TModel>
     */
    public function scope(Builder $builder, Company $company): Builder
    {
        return $builder->where($builder->qualifyColumn('company_id'), $company->getKey());
    }

    /**
     * Issue a browser-only credential.
     */
    private function queueCookie(string $key): void
    {
        $cookies = Resolver::resolveCookieJar();
        $cookies->queue($cookies->make(
            self::GUEST_COOKIE,
            $key,
            self::GUEST_DAYS * 1440,
            '/',
            null,
            Config::inject()->parseBool('session.secure') || Resolver::resolveRequest()->isSecure(),
            true,
            false,
            'lax',
        ));
    }
}
