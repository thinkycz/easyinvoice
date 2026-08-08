<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AdvanceTaxComplianceService;
use App\Services\CompanyAccessService;
use App\Services\InvoicePaymentService;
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
        $outstanding = (clone $base)->where('document_type', InvoiceDocumentTypeEnum::INVOICE->value)->where('status', InvoiceStatusEnum::ISSUED->value);
        $overdue = (clone $outstanding)->whereDate('due_date', '<', Carbon::today());
        $openProformas = (clone $base)->where('document_type', InvoiceDocumentTypeEnum::PROFORMA->value)
            ->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
        $paymentService = Resolver::resolve(InvoicePaymentService::class);
        $recent = (clone $base)->latest('issue_date')->limit(5)->get()
            ->map(fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice))->all();

        return Inertia::render('invoicing/Dashboard', [
            'metrics' => [
                'current_month_issued' => (string) (clone $base)
                    ->where(static function ($query): void {
                        $query->where(static function ($standard): void {
                            $standard->where('document_type', InvoiceDocumentTypeEnum::INVOICE->value)
                                ->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
                        })->orWhere(static function ($credit): void {
                            $credit->where('document_type', InvoiceDocumentTypeEnum::CREDIT_NOTE->value)
                                ->where('status', InvoiceStatusEnum::ISSUED->value);
                        });
                    })->whereDate('issue_date', '>=', $start)->sum('total_with_vat'),
                'unpaid' => $paymentService->outstandingTotal(clone $outstanding),
                'overdue' => $paymentService->outstandingTotal(clone $overdue),
                'overdue_count' => $overdue->get()->filter(static fn(Invoice $invoice): bool => Resolver::resolve(InvoicePaymentService::class)->summary($invoice)['amount_due'] !== '0.00')->count(),
                'open_proformas' => $paymentService->outstandingTotal(clone $openProformas),
                'open_proformas_count' => $openProformas->get()
                    ->filter(static fn(Invoice $invoice): bool => Resolver::resolve(InvoicePaymentService::class)->summary($invoice)['amount_due'] !== '0.00')
                    ->count(),
                'advance_tax_compliance_count' => Resolver::resolve(AdvanceTaxComplianceService::class)->issueCount($company),
            ],
            'recent_invoices' => $recent,
        ]);
    }
}
