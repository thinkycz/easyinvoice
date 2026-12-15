<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceStatusEnum;
use App\Enums\VatRateEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceValidity;
use App\Jobs\PurgeGuestJob;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\User;
use App\Services\CompanyAccessService;
use App\Services\FakturoidImportService;
use App\Services\InvoicePdfService;
use App\Services\IsdocService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Parser;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;
use ZipArchive;

class WorkspaceController
{
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Preview contains no file bytes and never creates client or invoice rows.
     */
    public function imports(Request $request): RedirectResponse|Response
    {
        if (!$this->importsEnabled()){throw new NotFoundHttpException(); }
        $company = $this->activeCompany();
        $preview = null;
        if ($request->isMethod('post')){
            $data = $this->validateRequest($request, [
                'contacts' => ['nullable', 'required_without:invoices', 'file', 'max:1024'],
                'invoices' => ['nullable', 'required_without:contacts', 'file', 'max:3072'],
                'originals' => ['nullable', 'array', 'max:10'], 'originals.*' => ['file', 'mimetypes:application/pdf', 'max:1024'],
                'digest' => ['nullable', 'string', 'size:64'],
            ]);
            $this->hit(Limit::perMinute(10)->by('imports:' . $company->getKey()));
            $pdfs = [];
            foreach (Typer::assertArray($request->file('originals', [])) as $file){$pdfs[] = Typer::assertInstance($file, UploadedFile::class); }
            $digest = $data->assertNullableString('digest');
            $preview = Resolver::resolve(FakturoidImportService::class)->process($company, Typer::assertNullableInstance($request->file('contacts'), UploadedFile::class), Typer::assertNullableInstance($request->file('invoices'), UploadedFile::class), $pdfs, $digest);
            if ($digest !== null){return Resolver::resolveRedirector()->to('/invoicing/import'); }
        }
        $batches = DB::table('import_batches')->where('company_id', $company->getKey())->orderByDesc('id')->get()->map(static function (object $row): array {
            $report = Typer::assertArray(\json_decode(Typer::assertString($row->report), true, 512, \JSON_THROW_ON_ERROR));
            unset($report['clients']);

            return ['id' => $row->id, 'created_at' => $row->created_at, 'report' => $report];
        });

        return Inertia::render('invoicing/Import', ['preview' => $preview, 'batches' => $batches]);
    }

    /**
     * Download an uploaded original as an attachment, never render it as a new document.
     */
    public function original(): FileResponse
    {
        if (!$this->importsEnabled()){throw new NotFoundHttpException(); }
        $row = DB::table('historical_invoices')->where('company_id', $this->activeCompany()->getKey())->where('import_batch_id', Parser::fromRoute()->mustParseInt('batch'))->where('number', Resolver::resolveRequest()->query('number'))->whereNotNull('original_pdf')->first();
        if ($row === null){throw new NotFoundHttpException(); }

        return new FileResponse(Typer::assertString(\base64_decode(Typer::assertString($row->original_pdf), true)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="original.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /**
     * Delete one owned import batch.
     */
    public function removeBatch(): RedirectResponse
    {
        if (!$this->importsEnabled()){throw new NotFoundHttpException(); }
        Resolver::resolve(FakturoidImportService::class)->remove($this->activeCompany(), Parser::fromRoute()->mustParseInt('batch'));

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Company-specific invoice series and workspace backup.
     */
    public function editNumbering(): Response
    {
        $id = $this->activeCompany()->getKey();

        return Inertia::render('invoicing/Numbering', [
            'importsEnabled' => $this->importsEnabled(),
            'today' => \now('Europe/Prague')->toDateString(),
            'series' => DB::table('number_series')->where('company_id', $id)->get(),
        ]);
    }

    /**
     * Serialize changes with issuance and preserve the high-water marks.
     */
    public function numbering(Request $request): RedirectResponse
    {
        $company = $this->activeCompany();
        $data = $this->validateRequest($request, [
            'kind' => ['required', 'in:official,proforma,correction'],
            'prefix' => ['nullable', 'string', 'regex:/^[A-Z0-9-]{1,6}$/D'],
            'monthly' => ['required', 'boolean'], 'separator' => ['required', 'boolean'],
            'padding' => ['required', 'integer', 'between:1,7'], 'starting' => ['required', 'integer', 'between:1,9999999'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);
        $this->hit(Limit::perMinute(30)->by('number:' . $company->getKey()));
        DB::transaction(static function () use ($company, $data): void {
            Company::query()->whereKey($company->getKey())->lockForUpdate()->firstOrFail();
            $key = ['company_id' => $company->getKey(), 'kind' => $data->assertString('kind')];
            $row = DB::table('number_series')->where($key)->lockForUpdate()->first();
            $monthly = $data->assertBool('monthly');
            DB::table('number_series')->updateOrInsert($key, [
                'prefix' => $data->assertNullableString('prefix') ?? '', 'monthly' => $monthly, 'separator' => $data->assertBool('separator'),
                'padding' => $data->mustParseInt('padding'), 'starting' => $data->mustParseInt('starting'),
                'first_period' => \mb_substr(\str_replace('-', '', $data->assertString('date')), 0, $monthly ? 6 : 4),
                'counters' => $row->counters ?? '{}',
            ]);
        });

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Reject the entire selection if any requested document is inaccessible.
     */
    public function downloadSelected(Request $request): BinaryFileResponse
    {
        $company = $this->activeCompany();
        $data = $this->validateRequest($request, ['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'integer', 'min:1', 'distinct']]);
        $ids = $data->assertArray('ids');
        $invoices = Invoice::query()->where('company_id', $company->getKey())->whereIn('id', $ids)->whereIn('status', ['issued', 'paid'])->get();
        if ($invoices->count() !== \count($ids)){throw new NotFoundHttpException(); }
        $this->hit(Limit::perMinute(6)->by('selected:' . $company->getKey()));
        $path = Typer::assertString(\tempnam(\sys_get_temp_dir(), 'selected-'));
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true){throw new RuntimeException('Archive unavailable'); }
            $pdf = Resolver::resolve(InvoicePdfService::class);
            foreach ($invoices as $invoice){
                if (!$zip->addFromString('invoice-' . $invoice->getNumber() . '.pdf', $pdf->contents($invoice))){throw new RuntimeException('Could not add PDF'); }
            }
            if (!$zip->close()){throw new RuntimeException('Archive failed'); }

            return Resolver::resolveResponseFactory()->download($path, 'invoices.zip', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
        } catch (Throwable $error){
            unset($zip);
            if (\is_file($path)){\unlink($path); }
            throw $error;
        }
    }

    /**
     * Workspace preferences and reusable services.
     */
    public function preferences(): Response
    {
        $id = $this->activeCompany()->getKey();

        return Inertia::render('invoicing/Preferences', [
            'appearance' => DB::table('company_preferences')->where('company_id', $id)->first(),
            'items' => DB::table('catalog_items')->where('company_id', $id)->orderBy('description')->get(),
            'rates' => VatRateEnum::values(),
        ]);
    }

    /**
     * Keep a bounded, private image alongside the template to snapshot at issue time.
     */
    public function appearance(Request $request): RedirectResponse
    {
        $id = $this->activeCompany()->getKey();
        $data = $this->validateRequest($request, [
            'template' => ['required', 'in:classic,modern,minimal'], 'accent' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'footer' => ['nullable', 'string', 'max:500'], 'instructions' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'mimetypes:image/png,image/jpeg', 'max:200', 'dimensions:max_width=1200,max_height=600'],
        ]);
        $values = ['template' => $data->assertString('template'), 'accent' => $data->assertString('accent'),
            'footer' => $data->assertNullableString('footer'), 'instructions' => $data->assertNullableString('instructions')];
        $this->hit(Limit::perMinute(20)->by('logo:' . $request->ip()));
        $logo = $request->file('logo');
        if ($logo instanceof UploadedFile) {
            $values['logo'] = 'data:' . $logo->getMimeType() . ';base64,' . \base64_encode(Typer::assertString($logo->get()));
        } elseif ($request->boolean('remove_logo')) { $values['logo'] = null; }
        DB::table('company_preferences')->updateOrInsert(['company_id' => $id], $values);

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Add a reusable line.
     */
    public function addItem(Request $request): RedirectResponse
    {
        $company = $this->activeCompany();
        $rules = Resolver::resolve(InvoiceValidity::class);
        $data = $this->validateRequest($request, [
            'description' => ['required', 'string', 'max:255'], 'unit' => $rules->unit()->required()->toArray(),
            'unit_price_without_vat' => $rules->unitPrice()->required()->toArray(), 'vat_rate' => $rules->vatRate()->required()->toArray(),
        ]);
        $this->hit(Limit::perMinute(40)->by('catalog:' . $request->ip()));
        DB::table('catalog_items')->insert(['company_id' => $company->getKey(), 'description' => $data->assertString('description'),
            'unit' => $data->assertString('unit'), 'unit_price_without_vat' => $data->assertString('unit_price_without_vat'),
            'vat_rate' => $company->isVatPayer() ? $data->assertString('vat_rate') : '0.00']);

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Removing an entry leaves earlier invoice lines alone.
     */
    public function removeItem(): RedirectResponse
    {
        if (DB::table('catalog_items')->where('company_id', $this->activeCompany()->getKey())->where('id', Parser::fromRoute()->mustParseInt('item'))->delete() !== 1) {
            throw new NotFoundHttpException();
        }

        return Resolver::resolveRedirector()->back();
    }

    /**
     * Fetch public registry details only on explicit request.
     */
    public function lookup(Request $request): JsonResponse
    {
        $ico = $this->validateRequest($request, ['ico' => ['required', 'string', 'regex:/^[0-9]{8}$/D']])->assertString('ico');
        $this->hit(Limit::perMinute(15)->by('ares:' . $request->ip()));
        try {
            $result = Cache::remember('ares:' . $ico, 86400, static function () use ($ico): array|null {
                $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(4)
                    ->get('https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/' . $ico);
                $name = $response->json('obchodniJmeno');
                if (!$response->successful() || !\is_string($name) || $ico !== $response->json('ico')) { return null; }
                $field = static fn(string $key): string => \is_scalar($value = $response->json('sidlo.' . $key)) ? (string) $value : '';
                $number = $field('cisloDomovni');
                if ($field('cisloOrientacni') !== '') { $number .= '/' . $field('cisloOrientacni') . $field('cisloOrientacniPismeno'); }

                return ['registration_number' => $ico, 'name' => $name, 'city' => $field('nazevObce'), 'postal_code' => $field('psc'),
                    'street' => \mb_trim(($field('nazevUlice') !== '' ? $field('nazevUlice') : $field('nazevCastiObce')) . ' ' . $number)];
            });
        } catch (ConnectionException) { return new JsonResponse([], 503); }

        return new JsonResponse($result, $result === null ? 404 : 200);
    }

    /**
     * Manage a workspace, including recovery from a fresh browser.
     */
    public function edit(): Response
    {
        return Inertia::render('invoicing/Workspace');
    }

    /**
     * Rotate recovery codes without storing plaintext in history or the session.
     */
    public function generate(): JsonResponse
    {
        $this->hit($this->limit());
        $code = \bin2hex(\random_bytes(24));
        DB::transaction(function () use ($code): void {
            $this->lockedGuest()->forceFill(['guest_recovery_hash' => \hash('sha256', $code)])->save();
        });

        return new JsonResponse(['code' => $code], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Consume a single-use credential.
     */
    public function recover(Request $request): JsonResponse
    {
        $data = $this->validateRequest($request, ['code' => ['required', 'string', 'size:48']]);
        $this->hit($this->limit());
        if (User::auth() !== null || !Resolver::resolve(CompanyAccessService::class)->recover($data->assertString('code'))) {
            throw new NotFoundHttpException();
        }
        $request->session()->regenerate();

        return new JsonResponse(['ok' => true]);
    }

    /**
     * Revoke browser access and delete only a private guest workspace.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $this->validateRequest($request, ['confirmed' => ['accepted']]);
        DB::transaction(function (): void {
            (new PurgeGuestJob())->removeLocked($this->lockedGuest());
        });
        Resolver::resolveCookieJar()->expire(CompanyAccessService::GUEST_COOKIE);

        return Resolver::resolveRedirector()->to('/');
    }

    /**
     * Download a validated structured invoice.
     */
    public function isdoc(): FileResponse
    {
        $invoice = $this->scopedInvoice();

        return new FileResponse(Resolver::resolve(IsdocService::class)->export($invoice), 200, [
            'Content-Type' => 'application/x-isdoc', 'Content-Disposition' => 'attachment; filename="invoice-' . $invoice->getNumber() . '.isdoc"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Build an ephemeral private archive with machine-readable records and immutable PDFs.
     */
    public function export(): BinaryFileResponse
    {
        $user = $this->workspaceOwner();
        $this->hit($this->limit());
        $path = Typer::assertString(\tempnam(\sys_get_temp_dir(), 'easyinvoice-'));
        $zip = new ZipArchive();
        try {
            if ($zip->open($path, ZipArchive::OVERWRITE) !== true) { throw new RuntimeException('Archive unavailable'); }
            $zip->addFromString('drafts.json', \json_encode(DB::table('invoice_drafts')->where('user_id', $user->getKey())->get(), \JSON_THROW_ON_ERROR));
            $company = Resolver::resolve(CompanyAccessService::class)->activeForUser($user);
            if ($company !== null) {
                $id = $company->getKey();
                $zip->addFromString('company.json', \json_encode($company, \JSON_THROW_ON_ERROR));
                foreach (['company_preferences', 'catalog_items', 'number_series', 'company_vat_periods', 'accounting_exports', 'import_batches', 'historical_invoices', 'clients', 'projects', 'invoices', 'invoice_items', 'invoice_activities', 'invoice_payments', 'invoice_payment_refunds', 'invoice_advance_allocations', 'invoice_advance_tax_documents', 'invoice_advance_tax_lines', 'invoice_advance_tax_corrections', 'invoice_vat_settlement_lines'] as $table) {
                    $query = DB::table($table);
                    if ($table === 'invoice_items') {
                        $query->whereIn('invoice_id', DB::table('invoices')->where('company_id', $id)->select('id'));
                    } else { $query->where('company_id', $id); }
                    $rows = $query->get();
                    $zip->addFromString($table . '.json', \json_encode($rows, \JSON_THROW_ON_ERROR));
                    if (\in_array($table, ['clients', 'invoices', 'invoice_payments'], true) && $rows->isNotEmpty()) {
                        $csv = \fopen('php://temp', 'w+');
                        if ($csv === false) { throw new RuntimeException('CSV unavailable'); }
                        \fputcsv($csv, \array_keys((array) $rows->first()), ';', '"', '');
                        foreach ($rows as $row) {
                            $values = [];
                            foreach ((array) $row as $value) {
                                $text = \is_scalar($value) ? (string) $value : '';
                                $values[] = \preg_match('/^\\s*[=+@\\-]/', $text) === 1 && !\is_numeric($text) ? '\'' . $text : $text;
                            }
                            \fputcsv($csv, $values, ';', '"', '');
                        }
                        \rewind($csv);
                        $zip->addFromString($table . '.csv', Typer::assertString(\stream_get_contents($csv)));
                        \fclose($csv);
                    }
                }
                $isdoc = Resolver::resolve(IsdocService::class);
                $skipped = [];
                foreach (Invoice::query()->where('company_id', $id)->where(static function (Builder $query): void {
                    $query->whereNotNull('pdf_path')->orWhereIn('status', [InvoiceStatusEnum::ISSUED->value, InvoiceStatusEnum::PAID->value]);
                })->lazyById() as $invoice) {
                    if ($isdoc->supports($invoice)) {
                        $zip->addFromString($invoice->getIssueDate()->format('Y/m/') . $invoice->getNumber() . '.isdoc', $isdoc->export($invoice));
                    } else { $skipped[] = $invoice->getNumber(); }
                    $pdf = Resolver::resolve(InvoicePdfService::class)->generate($invoice);
                    $zip->addFromString($invoice->getIssueDate()->format('Y/m/') . \basename($pdf), Typer::assertString(Storage::disk('private')->get($pdf)));
                }
            }
            $zip->addFromString('isdoc-unsupported.json', \json_encode($skipped ?? [], \JSON_THROW_ON_ERROR));
            if (!$zip->close()) { throw new RuntimeException('Archive failed'); }

            return Resolver::resolveResponseFactory()->download($path, 'easyinvoice.zip', ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend();
        } catch (Throwable $error) {
            \unlink($path);
            throw $error;
        }
    }

    /**
     * Until genuine export fixtures have been verified, keep imports local.
     */
    private function importsEnabled(): bool
    {
        return \in_array(Config::inject()->appEnv(), ['local', 'testing'], true);
    }

    /**
     * Require the current anonymous credential again under lock.
     */
    private function lockedGuest(): User
    {
        if (User::auth() !== null) { throw new NotFoundHttpException(); }

        return Resolver::resolve(CompanyAccessService::class)->guest(true) ?? throw new NotFoundHttpException();
    }
}
