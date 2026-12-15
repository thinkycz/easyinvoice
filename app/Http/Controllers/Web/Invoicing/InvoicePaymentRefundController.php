<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoicePaymentRefundValidity;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentRefund;
use App\Services\InvoicePaymentRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;

class InvoicePaymentRefundController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

    /**
     * Record one completed refund.
     */
    public function store(Request $request): RedirectResponse
    {
        [$proforma, $payment] = $this->scopedProformaPayment();
        $validity = Resolver::resolve(InvoicePaymentRefundValidity::class);
        $validated = $this->validateRequest($request, [
            'amount' => $validity->amount()->required()->toArray(),
            'refunded_on' => $validity->refundedOn()->required()
                ->afterOrEqual($payment->getPaidOn()->toDateString())->beforeOrEqual(Carbon::today('Europe/Prague')->toDateString())->toArray(),
            'reason' => $validity->reason()->required()->toArray(),
            'reference' => $validity->reference()->nullable()->toArray(),
            'note' => $validity->note()->nullable()->toArray(),
        ]);
        Resolver::resolve(InvoicePaymentRefundService::class)->record(
            $proforma,
            $payment,
            $this->activeCompany(),
            $this->workspaceOwner(),
            $validated->assertString('amount'),
            $validated->assertString('refunded_on'),
            $validated->assertString('reason'),
            $validated->assertNullableString('reference'),
            $validated->assertNullableString('note'),
        );
        Inertia::flash('success', \__('Refund recorded.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $proforma->getKey());
    }

    /**
     * Reverse one erroneous refund record.
     */
    public function reverse(Request $request): RedirectResponse
    {
        $validity = Resolver::resolve(InvoicePaymentRefundValidity::class);
        $validated = $this->validateRequest($request, ['reason' => $validity->reason()->required()->toArray()]);
        [$proforma, $payment] = $this->scopedProformaPayment();
        $refund = InvoicePaymentRefund::query()->where('company_id', $this->activeCompany()->getKey())
            ->where('invoice_id', $proforma->getKey())->where('invoice_payment_id', $payment->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt('refund'))->firstOrFail();
        Resolver::resolve(InvoicePaymentRefundService::class)->reverse(
            $proforma,
            $payment,
            $refund,
            $this->activeCompany(),
            $this->workspaceOwner(),
            $validated->assertString('reason'),
        );
        Inertia::flash('success', \__('Refund reversed.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $proforma->getKey());
    }

    /**
     * Resolve one active-company proforma and nested payment.
     *
     * @return array{0:Invoice,1:InvoicePayment}
     */
    protected function scopedProformaPayment(): array
    {
        $company = $this->activeCompany();
        $proforma = Invoice::query()->where('company_id', $company->getKey())
            ->whereKey(Parser::fromRoute()->mustParseInt('proforma'))->firstOrFail();
        $payment = InvoicePayment::query()->where('company_id', $company->getKey())
            ->where('invoice_id', $proforma->getKey())->whereKey(Parser::fromRoute()->mustParseInt('payment'))->firstOrFail();

        return [$proforma, $payment];
    }
}
