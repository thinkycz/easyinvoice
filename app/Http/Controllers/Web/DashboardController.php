<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\InvoicingDataService;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;

class DashboardController
{
    /**
     * Show the invoicing overview or company onboarding prompt.
     */
    public function __invoke(): Response
    {
        $company = Resolver::resolve(CompanyAccessService::class)->activeForUser(User::mustAuth());

        if ($company === null) {
            return Inertia::render('invoicing/Dashboard', ['metrics' => null, 'recent_invoices' => []]);
        }

        $start = Carbon::today()->startOfMonth();
        $base = Invoice::query()->where('company_id', $company->getKey());
        $recent = (clone $base)->latest('issue_date')->limit(5)->get()
            ->map(fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice))->all();

        return Inertia::render('invoicing/Dashboard', [
            'metrics' => [
                'current_month_issued' => (string) (clone $base)->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value])->whereDate('issue_date', '>=', $start)->sum('total_with_vat'),
                'unpaid' => (string) (clone $base)->where('status', InvoiceStatusEnum::ISSUED->value)->sum('total_with_vat'),
                'overdue' => (string) (clone $base)->where('status', InvoiceStatusEnum::ISSUED->value)->whereDate('due_date', '<', Carbon::today())->sum('total_with_vat'),
                'overdue_count' => (clone $base)->where('status', InvoiceStatusEnum::ISSUED->value)->whereDate('due_date', '<', Carbon::today())->count(),
            ],
            'recent_invoices' => $recent,
        ]);
    }
}
