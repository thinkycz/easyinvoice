<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Services\AdvanceTaxComplianceService;
use App\Services\AdvanceTaxDocumentService;
use App\Services\InvoicingDataService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;

class AdvanceTaxDocumentController
{
    use ResolvesInvoicingScopeTrait;

    /**
     * Number of records per page.
     */
    public const int TAKE = 20;

    /**
     * Show issued documents and actionable compliance cases.
     */
    public function index(): Response
    {
        $company = $this->activeCompany();
        $documents = Invoice::query()->where('company_id', $company->getKey())
            ->whereIn('document_type', [
                InvoiceDocumentTypeEnum::ADVANCE_TAX_DOCUMENT->value,
                InvoiceDocumentTypeEnum::ADVANCE_TAX_CORRECTION->value,
            ])->latest('issue_date')->latest('id')->paginate(self::TAKE);
        $documents->through(static fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice));
        $compliance = Resolver::resolve(AdvanceTaxComplianceService::class);
        $items = $compliance->uncovered($company);
        $deliveryIssues = $compliance->deliveryIssues($company);
        $refundIssues = $compliance->refundIssues($company);

        return Inertia::render('advance-tax-documents/Index', [
            'documents' => $documents, 'compliance_items' => $items, 'delivery_issues' => $deliveryIssues,
            'refund_issues' => $refundIssues,
            'compliance_count' => \count($items) + \count($deliveryIssues) + \count($refundIssues),
        ]);
    }

    /**
     * Explicitly process one eligible historical payment.
     */
    public function store(): RedirectResponse
    {
        $company = $this->activeCompany();
        $proforma = Invoice::query()->where('company_id', $company->getKey())
            ->where('document_type', InvoiceDocumentTypeEnum::PROFORMA->value)
            ->whereKey(Parser::fromRoute()->mustParseInt('proforma'))->firstOrFail();
        $payment = InvoicePayment::query()->where('company_id', $company->getKey())->where('invoice_id', $proforma->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt('payment'))->firstOrFail();
        [$state] = Resolver::resolve(AdvanceTaxComplianceService::class)->eligibility($proforma, $company);
        if ($state !== 'eligible') {
            throw new ConflictHttpException('Historical advance requires manual accounting review.');
        }
        $service = Resolver::resolve(AdvanceTaxDocumentService::class);
        $service->issueForPayment($proforma, $payment, $company, $this->workspaceOwner(), true);
        if ($payment->getReversedAt() !== null) {
            $service->correctForReversal($proforma, $payment, $company, $this->workspaceOwner());
        }
        Inertia::flash('success', \__('Advance tax document generated.'));

        return Resolver::resolveRedirector()->to('/advance-tax-documents');
    }
}
