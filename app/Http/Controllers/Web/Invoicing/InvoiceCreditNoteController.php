<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceCorrectionService;
use App\Services\InvoicePdfService;
use App\Services\InvoicingDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoiceCreditNoteController
{
    use ResolvesInvoicingScopeTrait;
    use ValidatesWebRequests;

    /**
     * Show a corrective-document form initialized from an issued invoice.
     */
    public function create(): InertiaResponse
    {
        $original = $this->scopedInvoice();
        $this->assertCorrectable($original);
        $today = Carbon::today()->toDateString();

        return Inertia::render('invoices/CreditNoteForm', [
            'credit_note' => null,
            'original_invoice' => Resolver::resolve(InvoicingDataService::class)->invoice($original, true),
            'defaults' => ['issue_date' => $today, 'correction_date' => $today],
        ]);
    }

    /**
     * Persist a new corrective-document draft.
     */
    public function store(Request $request): RedirectResponse
    {
        $original = $this->scopedInvoice();
        $input = $this->creditInput($request);
        $credit = Resolver::resolve(InvoiceCorrectionService::class)->create(
            $original,
            $this->activeCompany(),
            User::mustAuth(),
            $input['issue_date'],
            $input['correction_date'],
            $input['correction_reason'],
            $input['items'],
        );
        Inertia::flash('success', \__('Credit note draft created.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $credit->getKey());
    }

    /**
     * Show an editable corrective-document draft.
     */
    public function edit(): InertiaResponse
    {
        $credit = $this->scopedInvoice('creditNote');
        $this->assertEditable($credit);
        $original = $this->original($credit);

        return Inertia::render('invoices/CreditNoteForm', [
            'credit_note' => Resolver::resolve(InvoicingDataService::class)->invoice($credit, true),
            'original_invoice' => Resolver::resolve(InvoicingDataService::class)->invoice($original, true),
            'defaults' => null,
        ]);
    }

    /**
     * Update an editable corrective-document draft.
     */
    public function update(Request $request): RedirectResponse
    {
        $credit = $this->scopedInvoice('creditNote');
        $input = $this->creditInput($request);
        Resolver::resolve(InvoiceCorrectionService::class)->update(
            $credit,
            $this->activeCompany(),
            $input['issue_date'],
            $input['correction_date'],
            $input['correction_reason'],
            $input['items'],
        );
        Inertia::flash('success', \__('Credit note draft updated.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $credit->getKey());
    }

    /**
     * Issue an immutable corrective document.
     */
    public function issue(): RedirectResponse
    {
        $credit = Resolver::resolve(InvoiceCorrectionService::class)->issue(
            $this->scopedInvoice('creditNote'),
            $this->activeCompany(),
        );
        Resolver::resolve(InvoicePdfService::class)->contents($credit);
        Inertia::flash('success', \__('Credit note issued.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $credit->getKey());
    }

    /**
     * Delete a corrective-document draft.
     */
    public function destroy(): RedirectResponse
    {
        $credit = $this->scopedInvoice('creditNote');
        $this->assertEditable($credit);
        $originalId = $this->original($credit)->getKey();
        DB::transaction(static function () use ($credit): void {
            $credit->items()->delete();
            $credit->delete();
        });
        Inertia::flash('success', \__('Credit note draft deleted.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $originalId);
    }

    /**
     * Validate positive corrective entry values.
     *
     * @return array{issue_date:string,correction_date:string,correction_reason:string,items:list<array{corrected_invoice_item_id:int,description:string,quantity:string,unit:string,unit_price_without_vat:string}>}
     */
    protected function creditInput(Request $request): array
    {
        $validity = Resolver::resolve(InvoiceValidity::class);
        $validated = $this->validateRequest($request, [
            'issue_date' => $validity->date()->required()->toArray(),
            'correction_date' => $validity->date()->required()->toArray(),
            'correction_reason' => $validity->correctionReason()->required()->toArray(),
            'items' => $validity->items()->required()->toArray(),
            'items.*.corrected_invoice_item_id' => $validity->correctedInvoiceItemId()->required()->toArray(),
            'items.*.description' => $validity->description()->required()->toArray(),
            'items.*.quantity' => $validity->quantity()->required()->toArray(),
            'items.*.unit' => $validity->unit()->required()->toArray(),
            'items.*.unit_price_without_vat' => $validity->unitPrice()->required()->toArray(),
        ]);
        $items = [];
        foreach ($validated->assertArray('items') as $item) {
            $parser = new Parser(Typer::assertArray($item));
            $items[] = [
                'corrected_invoice_item_id' => $parser->mustParseInt('corrected_invoice_item_id'),
                'description' => $parser->assertString('description'),
                'quantity' => $parser->assertString('quantity'),
                'unit' => $parser->assertString('unit'),
                'unit_price_without_vat' => $parser->assertString('unit_price_without_vat'),
            ];
        }

        return [
            'issue_date' => $validated->assertString('issue_date'),
            'correction_date' => $validated->assertString('correction_date'),
            'correction_reason' => $validated->assertString('correction_reason'),
            'items' => $items,
        ];
    }

    /**
     * Resolve a credit note's company-owned original invoice.
     */
    protected function original(Invoice $credit): Invoice
    {
        return Invoice::query()
            ->where('company_id', $this->activeCompany()->getKey())
            ->whereKey($credit->getCorrectedInvoiceId())
            ->firstOrFail();
    }

    /**
     * Reject non-standard or inactive originals.
     */
    protected function assertCorrectable(Invoice $invoice): void
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::INVOICE ||
            !\in_array($invoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
            throw new ConflictHttpException('Only active issued invoices may be corrected.');
        }
    }

    /**
     * Reject non-credit or immutable documents.
     */
    protected function assertEditable(Invoice $invoice): void
    {
        if ($invoice->getDocumentType() !== InvoiceDocumentTypeEnum::CREDIT_NOTE || $invoice->getStatus() !== InvoiceStatusEnum::DRAFT) {
            throw new ConflictHttpException('Credit note is not an editable draft.');
        }
    }
}
