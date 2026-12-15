<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoicePaymentSourceEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoicePaymentValidity;
use App\Models\InvoicePayment;
use App\Services\InvoicePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;

class InvoicePaymentController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

    /**
     * Record one manual payment.
     */
    public function store(Request $request): RedirectResponse
    {
        $validity = Resolver::resolve(InvoicePaymentValidity::class);
        $validated = $this->validateRequest($request, [
            'submission_id' => ['nullable', 'uuid'], 'amount' => $validity->amount()->required()->toArray(), 'paid_on' => $validity->paidOn()->required()->toArray(),
            'variable_symbol' => $validity->variableSymbol()->nullable()->toArray(),
            'reference' => $validity->reference()->nullable()->toArray(), 'note' => $validity->note()->nullable()->toArray(),
        ]);
        $invoice = $this->scopedInvoice();
        Resolver::resolve(InvoicePaymentService::class)->record(
            $invoice,
            $this->activeCompany(),
            $this->workspaceOwner(),
            $validated->assertString('amount'),
            $validated->assertString('paid_on'),
            InvoicePaymentSourceEnum::MANUAL,
            $validated->assertNullableString('variable_symbol'),
            $validated->assertNullableString('reference'),
            $validated->assertNullableString('note'),
            $validated->assertNullableString('submission_id'),
        );
        Inertia::flash('success', \__('Payment recorded.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }

    /**
     * Reverse one active payment while preserving its audit record.
     */
    public function reverse(Request $request): RedirectResponse
    {
        $validity = Resolver::resolve(InvoicePaymentValidity::class);
        $validated = $this->validateRequest($request, ['reason' => $validity->reversalReason()->required()->toArray()]);
        $invoice = $this->scopedInvoice();
        $payment = InvoicePayment::query()->where('company_id', $this->activeCompany()->getKey())
            ->where('invoice_id', $invoice->getKey())->whereKey(Parser::fromRoute()->mustParseInt('payment'))->firstOrFail();
        Resolver::resolve(InvoicePaymentService::class)->reverse(
            $invoice,
            $payment,
            $this->activeCompany(),
            $this->workspaceOwner(),
            $validated->assertString('reason'),
        );
        Inertia::flash('success', \__('Payment reversed.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }
}
