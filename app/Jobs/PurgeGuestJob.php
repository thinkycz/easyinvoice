<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\User;
use App\Services\WorkspaceDeletionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Thinkycz\LaravelCore\Support\Typer;

class PurgeGuestJob implements ShouldQueue
{
    use Queueable;

    /**
     * An empty identifier schedules a sweep.
     */
    public function __construct(private readonly int|null $ownerId = null) {}

    /**
     * Recheck expiry inside the transaction so a recovered workspace always survives.
     */
    public function handle(): void
    {
        if ($this->ownerId === null) {
            foreach (User::query()->whereNull('email')->whereNull('password')->where('guest_expires_at', '<=', \now()->subDays(30))->lazyById() as $user) {
                \dispatch(new self(Typer::assertInt($user->getKey())))->afterCommit();
            }

            return;
        }
        DB::transaction(function (): void {
            $owner = User::query()->whereKey($this->ownerId)->whereNull('email')->whereNull('password')
                ->where('guest_expires_at', '<=', \now()->subDays(30))->lockForUpdate()->first();
            if ($owner !== null) { $this->removeLocked($owner); }
        });
    }

    /**
     * Caller holds the anonymous owner's row lock. Refuse shared or inconsistent memberships.
     */
    public function removeLocked(User $owner): void
    {
        if (!$owner->isGuestOwner()) { throw new RuntimeException('Guest required'); }
        (new WorkspaceDeletionService())->removeLocked($owner);
    }
}
