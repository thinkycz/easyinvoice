<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\InvoicePaymentService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Thinkycz\LaravelCore\Support\Resolver;

class InvoiceLookupTool implements Tool
{
    /**
     * Describe the limited read scope.
     */
    public function description(): string
    {
        return 'Find up to ten matching customers, catalog items, or invoice balances and payment history by name or invoice number. Read only.';
    }

    /**
     * @inheritDoc
     */
    public function schema(JsonSchema $schema): array
    {
        return ['type' => $schema->string()->enum(['clients', 'catalog', 'invoices'])->required(), 'search' => $schema->string()->required()];
    }

    /**
     * Never accept a company identifier from the model.
     */
    public function handle(Request $request): string
    {
        $company = Resolver::resolve(CompanyAccessService::class)->activeForUser(User::mustAuth());
        $search = $request['search'] ?? null;
        $type = $request['type'] ?? null;
        if ($company === null || !\is_string($search)) { return '[]'; }
        $search = \mb_substr($search, 0, 100);
        $id = $company->getKey();
        if ($type === 'clients') {
            $query = Client::query()->where('company_id', $id)->whereNull('archived_at');
            Client::scopeSearch($query, $search);

            return \json_encode($query->limit(10)->get()->map(static fn(Client $client): array => ['id' => $client->getKey(), 'name' => $client->getName()]), \JSON_THROW_ON_ERROR);
        }
        if ($type === 'catalog') {
            return \json_encode(DB::table('catalog_items')->where('company_id', $id)->where('description', 'like', '%' . $search . '%')->limit(10)
                ->get(['description', 'unit', 'unit_price_without_vat', 'vat_rate']), \JSON_THROW_ON_ERROR);
        }
        if ($type !== 'invoices') { return '[]'; }
        $data = [];
        foreach (Invoice::query()->where('company_id', $id)->whereIn('status', ['issued', 'paid'])->whereIn('document_type', ['invoice', 'proforma'])
            ->where('number', 'like', '%' . $search . '%')->latest('issue_date')->limit(10)->get() as $invoice) {
            $data[] = ['number' => $invoice->getNumber(), 'currency' => $invoice->getCurrency(), 'due' => $invoice->getDueDate()?->toDateString(),
                'balance' => Resolver::resolve(InvoicePaymentService::class)->summary($invoice),
                'payments' => DB::table('invoice_payments')->where('company_id', $id)->where('invoice_id', $invoice->getKey())->whereNull('reversed_at')
                    ->latest('paid_on')->limit(10)->get(['paid_on', 'amount'])];
        }

        return \json_encode($data, \JSON_THROW_ON_ERROR);
    }
}
