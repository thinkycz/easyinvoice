<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thinkycz\LaravelCore\Support\Typer;

class CompanyAccessService
{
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
}
