<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\InvoiceDocumentTypeEnum;
use App\Enums\InvoiceStatusEnum;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Services\AdvanceTaxComplianceService;
use App\Services\CompanyAccessService;
use App\Services\InvoicePaymentService;
use App\Services\InvoicingDataService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class DashboardController
{
    /**
     * Show the invoicing overview or company onboarding prompt.
     */
    public function __invoke(Request $request): Response
    {
        $company = Resolver::resolve(CompanyAccessService::class)->currentCompany();

        if ($company === null) {
            return Inertia::render('invoicing/Dashboard', ['metrics' => null, 'recent_invoices' => []]);
        }

        $month = $request->query('month');
        $start = \is_string($month) && \preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])$/D', $month) === 1 ? Carbon::parse($month . '-01') : Carbon::today('Europe/Prague')->startOfMonth();
        $id = $company->getKey();
        $currency = $request->query('currency');
        if (!\in_array($currency, ['CZK', 'EUR', 'USD', 'GBP'], true)) { $currency = 'CZK'; }
        $base = Invoice::query()->where('company_id', $id)->where('currency', $currency);
        $search = \mb_substr($request->string('search')->trim()->toString(), 0, 120);
        $matches = [];
        if ($search !== '') {
            $invoiceQuery = Invoice::query()->where('company_id', $id);
            Invoice::scopeSearch($invoiceQuery, $search);
            $clients = Client::query()->where('company_id', $id);
            Client::scopeSearch($clients, $search);
            $projects = Project::query()->where('company_id', $id);
            Project::scopeSearch($projects, $search);
            foreach ($invoiceQuery->limit(10)->get() as $invoice) { $matches[] = ['url' => '/invoices/' . $invoice->getKey(), 'label' => $invoice->getNumber() ?? $invoice->getNotes()]; }
            foreach ($clients->limit(10)->get() as $client) { $matches[] = ['url' => '/clients/' . $client->getKey(), 'label' => $client->getName()]; }
            foreach ($projects->limit(10)->get() as $project) { $matches[] = ['url' => '/projects/' . $project->getKey(), 'label' => $project->getName()]; }
        }
        $first = $start->copy()->subMonths(5)->toDateString();
        $end = $start->copy()->addMonth()->toDateString();
        $sales = (clone $base)->whereIn('document_type', ['invoice', 'credit_note'])->whereIn('status', ['issued', 'paid'])
            ->where('issue_date', '>=', $first)->where('issue_date', '<', $end)->toBase()->selectRaw('SUBSTR(issue_date,1,7) AS period, SUM(total_with_vat) AS total')->groupBy('period')->pluck('total', 'period');
        $cash = [];
        foreach ([['invoice_payments', 'paid_on', 1], ['invoice_payment_refunds', 'refunded_on', -1], ['invoice_payments', 'reversed_at', -1], ['invoice_payment_refunds', 'reversed_at', 1]] as [$table,$column,$sign]){
            $periods = DB::table($table)->where('company_id', $id)->whereIn('invoice_id', (clone $base)->select('id'))
                ->where($column, '>=', $first)->where($column, '<', $end)
                ->selectRaw('SUBSTR(' . $column . ',1,7) AS period, SUM(amount) AS total')->groupBy('period')->get();
            foreach ($periods as $period){
                $key = Typer::assertString($period->period);
                $cash[$key] = ($cash[$key] ?? 0) + $sign * (int) \round(Typer::mustParseFloat($period->total) * 100);
            }
        }
        $latest = DB::table('invoice_email_deliveries')->where('company_id', $id)->groupBy('invoice_id')->selectRaw('MAX(id)');
        $failures = (clone $base)->whereIn('id', DB::table('invoice_email_deliveries')->where('company_id', $id)->whereIn('id', $latest)->where('status', 'failed')->select('invoice_id'))
            ->whereIn('status', ['issued', 'paid'])->orderByDesc('id')->limit(5)->get(['id', 'number']);
        $history = [];
        for ($i = 5; $i >= 0; --$i) {
            $key = $start->copy()->subMonths($i)->format('Y-m');
            $history[] = ['month' => $key, 'issued' => Typer::mustParseFloat($sales->get($key, 0)), 'received' => ($cash[$key] ?? 0) / 100];
        }
        $issued = $sales->get($start->format('Y-m'), 0);
        $outstanding = (clone $base)->where('document_type', InvoiceDocumentTypeEnum::INVOICE->value)->where('status', InvoiceStatusEnum::ISSUED->value);
        $overdue = (clone $outstanding)->whereDate('due_date', '<', Carbon::today('Europe/Prague')->toDateString());
        $openProformas = (clone $base)->where('document_type', InvoiceDocumentTypeEnum::PROFORMA->value)
            ->whereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
        $paymentService = Resolver::resolve(InvoicePaymentService::class);
        $late = $paymentService->balances($overdue);
        $advances = $paymentService->balances($openProformas);
        ['adjusted' => $adjusted,'covered' => $covered] = $paymentService->balanceExpressions();
        $upcoming = (clone $outstanding)->where('due_date', '>=', Carbon::today('Europe/Prague')->toDateString())->whereRaw($adjusted . ' > ' . $covered)->orderBy('due_date')->limit(5)->get()
            ->map(static fn(Invoice $invoice): array => ['id' => $invoice->getKey(), 'number' => $invoice->getNumber(), 'due' => $invoice->getDueDate()?->toDateString()]);
        $recent = (clone $base)->latest('issue_date')->limit(5)->get()
            ->map(fn(Invoice $invoice): array => Resolver::resolve(InvoicingDataService::class)->invoice($invoice))->all();

        return Inertia::render('invoicing/Dashboard', [
            'currency' => $currency, 'history' => $history, 'month' => $start->format('Y-m'), 'last_day' => $start->copy()->endOfMonth()->toDateString(),
            'failed_deliveries' => $failures, 'upcoming' => $upcoming, 'matches' => $matches, 'search' => $search,
            'metrics' => [
                'current_month_issued' => \is_string($issued) ? $issued : \number_format(Typer::mustParseFloat($issued), 2, '.', ''),
                'unpaid' => $paymentService->balances($outstanding)['total'],
                'overdue' => $late['total'], 'overdue_count' => $late['count'],
                'open_proformas' => $advances['total'], 'open_proformas_count' => $advances['count'],
                'advance_tax_compliance_count' => Resolver::resolve(AdvanceTaxComplianceService::class)->issueCount($company),
            ],
            'recent_invoices' => $recent,
        ]);
    }
}
