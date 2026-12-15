<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Client;
use App\Models\Company;
use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Thinkycz\LaravelCore\Support\Thrower;
use Thinkycz\LaravelCore\Support\Typer;

class FakturoidImportService
{
    /** Re-parse the same files at confirmation and reject changed conflicts.
     * @param list<UploadedFile> $pdfs
     *
     * @return array<string,mixed>
     */
    public function process(Company $company, UploadedFile|null $csv, UploadedFile|null $xml, array $pdfs, string|null $confirmation): array
    {
        $contacts = $csv === null ? [] : $this->contacts(Typer::assertString($csv->get()));
        $history = $xml === null ? [] : $this->invoices(Typer::assertString($xml->get()));
        $files = [];
        foreach ($pdfs as $file){
            $number = \pathinfo($file->getClientOriginalName(), \PATHINFO_FILENAME);
            if (isset($files[$number])){$this->invalid(); }
            $files[$number] = \base64_encode(Typer::assertString($file->get()));
        }
        if ($contacts === [] && $history === []){$this->invalid(); }

        return DB::transaction(function () use ($company, $contacts, $history, $files, $confirmation): array {
            $id = $company->getKey();
            Company::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $originals = $files;
            $accepted = $records = $issues = $names = $numbers = $sources = [];
            foreach (Client::query()->where('company_id', $id)->get() as $client){
                $names[$this->key($client->getRegistrationNumber(), $client->getName(), $client->getStreet(), $client->getCity())] = true;
            }
            foreach ($contacts as $person){
                $key = $this->key($person['registration_number'], $person['name'], $person['street'], $person['city']);
                if (isset($names[$key])){$issues[] = ['duplicate', $person['name']];

                    continue; }
                $names[$key] = true;
                $accepted[] = $person;
            }
            foreach (DB::table('historical_invoices')->where('company_id', $id)->get(['number', 'source_id']) as $row){
                $numbers[\mb_strtoupper(Typer::assertString($row->number))] = true;
                $sources[Typer::assertString($row->source_id)] = true;
            }
            foreach (DB::table('invoices')->where('company_id', $id)->whereNotNull('number')->pluck('number') as $number){$numbers[\mb_strtoupper(Typer::assertString($number))] = true; }
            $next = null;
            foreach ($history as $doc){
                $number = $doc['number'];
                $source = $doc['source_id'];
                $pdf = $files[$number] ?? null;
                unset($files[$number]);
                if (isset($numbers[\mb_strtoupper($number)]) || isset($sources[$source])){$issues[] = ['duplicate', $number];

                    continue; }
                if (!\in_array($doc['type'], ['', 'invoice', 'regular', 'proforma', 'correction', 'credit_note'], true)){$issues[] = ['unsupported', $number];

                    continue; }
                $numbers[\mb_strtoupper($number)] = $sources[$source] = true;
                $records[] = [...$doc, 'pdf' => $pdf !== null];
                if ($pdf === null){$issues[] = ['missing', $number]; }
                if (\in_array($doc['type'], ['', 'invoice', 'regular'], true) && \preg_match('/^([A-Z-]{0,6})(\\d{4})(-?)(\\d{1,7})$/D', $number, $parts) === 1 && $parts[2] === \mb_substr($doc['issued_on'], 0, 4)){
                    $candidate = $parts[1] . $parts[2] . $parts[3] . \mb_str_pad((string) ((int) $parts[4] + 1), \mb_strlen($parts[4]), '0', \STR_PAD_LEFT);
                    if ($next === null || \strnatcmp($candidate, $next) > 0){$next = $candidate; }
                }
            }
            foreach (\array_keys($files) as $name){$issues[] = ['unmatched', $name]; }
            $report = ['contacts' => \array_column($accepted, 'name'), 'invoices' => $records, 'issues' => $issues, 'next' => $next];
            $hash = \hash('sha256', \serialize([$id, $report, $accepted, $originals]));
            if ($confirmation === null){return [...$report, 'digest' => $hash]; }
            if (!\hash_equals($hash, $confirmation) || ($records === [] && $accepted === [])){$this->invalid(); }
            $clients = [];
            foreach ($accepted as $person){
                $client = Client::query()->create(['company_id' => $id, ...$person, 'registration_number' => $person['registration_number'] === '' ? null : $person['registration_number'], 'vat_number' => $person['vat_number'] === '' ? null : $person['vat_number']]);
                $clients[$client->getKey()] = \hash('sha256', $client->refresh()->toJson());
            }
            $batch = DB::table('import_batches')->insertGetId(['company_id' => $id, 'report' => \json_encode([...$report, 'clients' => $clients], \JSON_THROW_ON_ERROR), 'created_at' => \now()]);
            foreach ($records as $record){
                $bytes = $originals[Typer::assertString($record['number'])] ?? null;
                DB::table('historical_invoices')->insert(['company_id' => $id, 'import_batch_id' => $batch, 'number' => $record['number'], 'source_id' => $record['source_id'], 'payload' => \json_encode($record, \JSON_THROW_ON_ERROR), 'original_pdf' => $bytes]);
            }

            return $report;
        });
    }

    /**
     * Do not delete contacts that have subsequently been edited or used.
     */
    public function remove(Company $company, int $batch): void
    {
        DB::transaction(function () use ($company, $batch): void {
            $id = $company->getKey();
            Company::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            $query = DB::table('import_batches')->where('company_id', $id)->where('id', $batch);
            $row = $query->lockForUpdate()->first() ?? throw new NotFoundHttpException();
            $report = Typer::assertArray(\json_decode(Typer::assertString($row->report), true, 512, \JSON_THROW_ON_ERROR));
            foreach (Typer::assertArray($report['clients']) as $key => $hash){
                $client = Client::query()->where('company_id', $id)->whereKey($key)->lockForUpdate()->first();
                if ($client === null || $hash !== \hash('sha256', $client->toJson())){continue; }
                foreach (['invoices', 'projects'] as $table){
                    if (DB::table($table)->where('company_id', $id)->where('client_id', $key)->exists()){continue 2; }
                }
                $client->delete();
            }
            $query->delete();
        });
    }

    /**
     * Deterministic address fallback for contacts without an IČO.
     */
    private function key(string|null $ico, string $name, string $street, string $city): string
    {
        return $ico !== null && $ico !== '' ? 'id:' . $ico : \mb_strtolower($name . '|' . $street . '|' . $city);
    }

    /**
     * @return list<array<string,string>>
     */
    private function contacts(string $bytes): array
    {
        $stream = \fopen('php://temp', 'w+');
        if ($stream === false || !\mb_check_encoding($bytes, 'UTF-8')){$this->invalid(); }
        \fwrite($stream, $bytes);
        \rewind($stream);
        $sep = \str_contains((string) \strtok($bytes, "\n"), ';') ? ';' : ',';
        $headers = \fgetcsv($stream, 0, $sep, '"', '');
        if ($headers === false){$this->invalid(); }
        $keys = \array_map(static fn(string|null $v): string => Str::slug($v ?? '', '_'), $headers);
        $contacts = [];
        while (($values = \fgetcsv($stream, 0, $sep, '"', '')) !== false){
            if ($values === [null]){continue; }
            if (\count($values) !== \count($keys) || \count($contacts) >= 2000){$this->invalid(); }
            $row = \array_combine($keys, \array_map(static fn(string|null $v): string => \mb_trim($v ?? ''), $values));
            $contact = ['name' => $row['name'] ?? $row['nazev'] ?? $row['jmeno'] ?? '', 'street' => $row['street'] ?? $row['ulice'] ?? '', 'city' => $row['city'] ?? $row['mesto'] ?? '', 'postal_code' => $row['zip'] ?? $row['psc'] ?? '', 'country_code' => \mb_strtoupper($row['country'] ?? $row['zeme'] ?? 'CZ'), 'registration_number' => $row['registration_no'] ?? $row['ico'] ?? '', 'vat_number' => $row['vat_no'] ?? $row['dic'] ?? '', 'email' => $row['email'] ?? $row['e_mail'] ?? '', 'phone' => $row['phone'] ?? $row['telefon'] ?? ''];
            foreach (['name' => 255, 'street' => 255, 'city' => 120, 'postal_code' => 16, 'registration_number' => 20, 'vat_number' => 24, 'email' => 255, 'phone' => 40] as $field => $max){
                if ($max < \mb_strlen($contact[$field])){$this->invalid(); }
            }
            if ($contact['name'] === '' || $contact['country_code'] !== 'CZ' || ($contact['email'] !== '' && \filter_var($contact['email'], \FILTER_VALIDATE_EMAIL) === false)){$this->invalid(); }
            $contacts[] = $contact;
        }
        \fclose($stream);

        return $contacts;
    }

    /** Only direct children of an invoice are fields. Never resolve external references.
     * @return list<array<string,string>>
     */
    private function invoices(string $bytes): array
    {
        if (\preg_match('/<!DOCTYPE|<!ENTITY|\\x00/i', $bytes) === 1 || !\mb_check_encoding($bytes, 'UTF-8')){$this->invalid(); }
        $xml = new DOMDocument();
        if ($bytes === '' || !$xml->loadXML($bytes, \LIBXML_NONET | \LIBXML_NOERROR | \LIBXML_NOWARNING) || $xml->doctype !== null){$this->invalid(); }
        $history = [];
        foreach ($xml->getElementsByTagName('invoice') as $node){
            $data = [];
            foreach ($node->childNodes as $child){
                if ($child instanceof DOMElement){$data[\str_replace('-', '_', $child->localName ?? '')] = \mb_trim($child->textContent); }
            }
            $number = $data['number'] ?? '';
            $date = $data['issued_on'] ?? $data['issue_date'] ?? '';
            $currency = $data['currency'] ?? '';
            $source = $data['id'] ?? $node->getAttribute('id');
            if (\preg_match('/^[a-zA-Z0-9._-]{1,64}$/D', $number) !== 1 || \preg_match('/^[A-Z]{3}$/D', $currency) !== 1 || \preg_match('/^(\\d{4})-(\\d{2})-(\\d{2})$/D', $date, $m) !== 1 || !\checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || \mb_strlen($source) > 100 || \count($history) >= 2000){$this->invalid(); }
            $history[] = ['number' => $number, 'source_id' => $source === '' ? 'number:' . $number : $source, 'issued_on' => $date, 'currency' => $currency, 'type' => $data['document_type'] ?? $data['invoice_type'] ?? '', 'client' => $data['client_name'] ?? $data['subject_name'] ?? '', 'tax_date' => $data['taxable_fulfillment_due'] ?? '', 'due_on' => $data['due_on'] ?? '', 'paid_on' => $data['paid_on'] ?? '', 'paid_amount' => $data['paid_amount'] ?? '', 'total' => $data['total'] ?? '', 'status' => $data['status'] ?? ''];
        }
        if ($history === []){$this->invalid(); }

        return $history;
    }

    /**
     * Fail closed on ambiguous or changed input.
     */
    private function invalid(): never
    {
        Thrower::default()->message('files', Typer::assertString(\__('Check the export format and preview the files again.')))->throw();
    }
}
