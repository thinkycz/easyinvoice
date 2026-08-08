<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class InvoicingDataService
{
    /**
     * @return array<string, bool|int|string|null>
     */
    public function company(Company $company): array
    {
        return [
            'id' => $company->getKey(), 'legal_name' => $company->getLegalName(), 'display_name' => $company->getDisplayName(),
            'registration_number' => $company->getRegistrationNumber(), 'vat_number' => $company->getVatNumber(),
            'is_vat_payer' => $company->isVatPayer(), 'street' => $company->getStreet(), 'city' => $company->getCity(),
            'postal_code' => $company->getPostalCode(), 'country_code' => $company->getCountryCode(), 'email' => $company->getEmail(),
            'phone' => $company->getPhone(), 'bank_account' => $company->getBankAccount(), 'bank_code' => $company->getBankCode(),
            'default_due_days' => $company->getDefaultDueDays(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function client(Client $client): array
    {
        return [
            'id' => $client->getKey(), 'name' => $client->getName(), 'registration_number' => $client->getRegistrationNumber(),
            'vat_number' => $client->getVatNumber(), 'street' => $client->getStreet(), 'city' => $client->getCity(),
            'postal_code' => $client->getPostalCode(), 'country_code' => $client->getCountryCode(), 'email' => $client->getEmail(),
            'phone' => $client->getPhone(), 'payment_due_days' => $client->getPaymentDueDays(), 'notes' => $client->getNotes(),
            'archived_at' => $client->getArchivedAt()?->toJSON(),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public function project(Project $project): array
    {
        $client = Typer::assertInstance($project->client()->firstOrFail(), Client::class);

        return [
            'id' => $project->getKey(), 'client_id' => $project->getClientId(), 'client_name' => $client->getName(),
            'name' => $project->getName(), 'project_number' => $project->getProjectNumber(), 'contract_number' => $project->getContractNumber(),
            'hourly_rate' => $project->getHourlyRate(), 'payment_due_days' => $project->getPaymentDueDays(),
            'status' => $project->getStatus()->value, 'notes' => $project->getNotes(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function invoice(Invoice $invoice, bool $withItems = false): array
    {
        $client = Typer::assertInstance($invoice->client()->firstOrFail(), Client::class);
        $project = $invoice->getProjectId() === null ? null : Typer::assertInstance($invoice->project()->first(), Project::class);
        $data = [
            'id' => $invoice->getKey(), 'client_id' => $invoice->getClientId(), 'client_name' => $client->getName(),
            'project_id' => $invoice->getProjectId(), 'project_name' => $project?->getName(), 'number' => $invoice->getNumber(),
            'variable_symbol' => $invoice->getVariableSymbol(), 'issue_date' => $invoice->getIssueDate()->toDateString(),
            'tax_date' => $invoice->getTaxDate()->toDateString(), 'due_date' => $invoice->getDueDate()->toDateString(),
            'currency' => $invoice->getCurrency(), 'notes' => $invoice->getNotes(), 'total_without_vat' => $invoice->getTotalWithoutVat(),
            'total_vat' => $invoice->getTotalVat(), 'total_with_vat' => $invoice->getTotalWithVat(), 'status' => $invoice->getStatus()->value,
            'issued_at' => $invoice->getIssuedAt()?->toJSON(), 'paid_at' => $invoice->getPaidAt()?->toDateString(),
            'overdue' => $invoice->getStatus()->value === 'issued' && $invoice->getDueDate()->lt(Carbon::today()),
            'payment_summary' => Resolver::resolve(InvoicePaymentService::class)->summary($invoice),
        ];

        if ($withItems) {
            $data['items'] = $invoice->items()->get()->map(static fn(InvoiceItem $item): array => [
                'id' => $item->getKey(), 'description' => $item->getDescription(), 'quantity' => $item->getQuantity(), 'unit' => $item->getUnit(),
                'unit_price_without_vat' => $item->getUnitPriceWithoutVat(), 'vat_rate' => $item->getVatRateSnapshot(),
                'total_without_vat' => $item->getTotalWithoutVat(), 'total_vat' => $item->getTotalVat(), 'total_with_vat' => $item->getTotalWithVat(),
            ])->all();
            $data['payments'] = Resolver::resolve(InvoicePaymentService::class)->history($invoice);
        }

        return $data;
    }
}
