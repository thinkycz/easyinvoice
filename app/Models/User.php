<?php

declare(strict_types=1);

namespace App\Models;

use App\Http\Resources\UserResource;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Illuminate\Support\Carbon;
use Laravel\Ai\Models\Conversation;
use Thinkycz\LaravelCore\Models\BaseUser;
use Thinkycz\LaravelCore\Notifications\EmailVerificationNotification;
use Thinkycz\LaravelCore\Notifications\PasswordResetNotification;
use Thinkycz\LaravelCore\Services\EmailBrokerService;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Typer;

class User extends BaseUser implements MustVerifyEmail
{
    /**
     * @inheritDoc
     */
    protected $hidden = ['password', 'remember_token', 'guest_access_hash', 'guest_recovery_hash'];

    /**
     * Explicit mass-assignment allowlist.
     *
     * Overrides the permissive `BaseUser::$guarded = ['id']` so only the
     * columns actually written through `create()`/`update()` are
     * fillable: `email`, `password`, and `locale`. Sensitive attributes
     * such as `email_verified_at` and `remember_token` are set through
     * `forceFill()`/`save()` (bypassing the guard) by their dedicated
     * methods, so they remain intentionally non-fillable here.
     *
     * @var list<string>
     */
    protected $fillable = ['email', 'password', 'locale'];

    /**
     * @inheritDoc
     */
    public function sendPasswordResetNotification(mixed $token): void
    {
        if ($this->isGuestOwner()) { return; }
        $this->notify(PasswordResetNotification::inject(
            $this->getTable(),
            Typer::assertString($token),
            $this->getEmail(),
            \mb_rtrim(Config::inject()->assertString('app.url'), '/') . '/reset-password',
        )->locale($this->preferredLocale()));
    }

    /**
     * @inheritDoc
     */
    public function sendEmailVerificationNotification(): void
    {
        if ($this->isGuestOwner()) { return; }
        $this->notify(EmailVerificationNotification::inject(
            $this->getTable(),
            EmailBrokerService::inject()->store($this->getTable(), $this->getEmail()),
            $this->getEmail(),
            \mb_rtrim(Config::inject()->assertString('app.url'), '/') . '/email/verify',
        )->locale($this->preferredLocale()));
    }

    /**
     * Get the user's AI conversations.
     *
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_id')
            ->orderBy('updated_at', 'desc');
    }

    /**
     * Active company relationship.
     *
     * @return BelongsTo<Company, $this>
     */
    public function activeCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'active_company_id');
    }

    /**
     * Company memberships relationship.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    /**
     * Active company id getter.
     */
    public function getActiveCompanyId(): int|null
    {
        return $this->assertNullableInt('active_company_id');
    }

    /**
     * Expiration is stored as a database timestamp.
     */
    public function guestExpiry(): string|null
    {
        return $this->assertNullableString('guest_expires_at');
    }

    /**
     * Anonymous workspace owners have no login credentials.
     */
    public function isGuestOwner(): bool
    {
        return $this->assertNullableString('email') === null;
    }

    /**
     * Display an audit actor without exposing guest credentials.
     */
    public function auditLabel(): string
    {
        return $this->isGuestOwner() ? Typer::assertString(\__('Guest')) : $this->getEmail();
    }

    /**
     * Email getter.
     */
    public function getEmail(): string
    {
        return $this->assertString('email');
    }

    /**
     * Locale getter.
     */
    public function getLocale(): string
    {
        return $this->assertString('locale');
    }

    /**
     * EmailVerifiedAt getter.
     */
    public function getEmailVerifiedAt(): Carbon|null
    {
        return $this->assertNullableCarbon('email_verified_at');
    }

    /**
     * @inheritDoc
     */
    public function markEmailAsUnverified(): bool
    {
        return $this->forceFill([
            'email_verified_at' => null,
        ])->save();
    }

    /**
     * Me resource.
     */
    public function meResource(): JsonApiResource
    {
        return new UserResource($this);
    }

    /**
     * VND json:api resource.
     */
    public function resource(): JsonApiResource
    {
        return $this->meResource();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active_company_id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
