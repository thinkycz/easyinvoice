<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Models\User;
use App\Services\InvoiceCancellationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Thinkycz\LaravelCore\Support\Resolver;

class InvoiceCancellationController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

    /**
     * Internally cancel an eligible issued invoice.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRequest($request, [
            'reason' => Resolver::resolve(InvoiceValidity::class)->cancellationReason()->required()->toArray(),
        ]);
        $invoice = $this->scopedInvoice();
        Resolver::resolve(InvoiceCancellationService::class)->cancel(
            $invoice,
            $this->activeCompany(),
            User::mustAuth(),
            $validated->assertString('reason'),
        );
        Inertia::flash('success', \__('Invoice cancelled.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $invoice->getKey());
    }
}
