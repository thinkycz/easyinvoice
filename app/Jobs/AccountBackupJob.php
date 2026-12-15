<?php

declare(strict_types=1);

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;
use ZipArchive;

class AccountBackupJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Allowlisted tables in restoration order.
     */
    public const array TABLES = ['companies', 'users', 'company_user', 'company_preferences', 'catalog_items', 'number_series', 'company_vat_periods', 'accounting_exports', 'import_batches', 'historical_invoices', 'clients', 'projects', 'invoice_sequences',
        'invoices', 'invoice_items', 'invoice_activities', 'invoice_payments', 'invoice_payment_refunds', 'invoice_advance_allocations', 'invoice_advance_tax_documents',
        'invoice_advance_tax_lines', 'invoice_advance_tax_corrections', 'invoice_vat_settlement_lines', 'invoice_email_deliveries',
        'invoice_drafts', 'invoice_schedules', 'invoice_schedule_runs', 'agent_conversations', 'agent_conversation_messages', 'agent_runs', 'agent_run_events'];

    /**
     * Read secrets at runtime, never from serialized queue payloads.
     */
    public function handle(): void
    {
        $password = Config::inject()->mixed('filesystems.backup_password');
        if (!\is_string($password) || \mb_strlen($password) < 32) { throw new RuntimeException('Backup key missing or too short'); }
        $directory = Resolver::resolveApp()->storagePath('backups');
        Resolver::resolveFilesystem()->ensureDirectoryExists($directory, 0o700);
        $path = $directory . '/accounts-' . \now('UTC')->format('Y-m-d') . '.zip';
        $this->write($path, $password);
        $mirror = Config::inject()->mixed('filesystems.backup_mirror');
        if ($mirror !== null){$this->mirror($path, Typer::assertString($mirror)); }
        Resolver::resolveLogManager()->info('Account backup verified', ['mirrored' => $mirror !== null, 'bytes' => \filesize($path)]);

        foreach (Resolver::resolveFilesystem()->files($directory) as $file) {
            if (\preg_match('/^accounts-\\d{4}-\\d{2}-\\d{2}\\.zip$/D', $file->getFilename()) === 1 && $file->getMTime() < \now()->subDays(30)->getTimestamp()) {
                Resolver::resolveFilesystem()->delete($file->getPathname());
            }
        }
    }

    /**
     * Publish only after verifying a mounted backup volume and the copied ciphertext.
     */
    public function mirror(string $path, string $directory): void
    {
        if (!\str_starts_with($directory, '/') || !\is_file($directory . '/.easyinvoice-backup-volume') || \realpath($directory) === \realpath(\dirname($path))){
            throw new RuntimeException('Backup volume unavailable.');
        }
        $target = $directory . '/' . \basename($path);
        $temp = $target . '.' . \bin2hex(\random_bytes(12));
        try {
            if (!\copy($path, $temp) || !\chmod($temp, 0o600) || !\hash_equals(Typer::assertString(\hash_file('sha256', $path)), Typer::assertString(\hash_file('sha256', $temp))) || !\rename($temp, $target)){
                throw new RuntimeException('Backup mirror verification failed.');
            }
        } finally {
            if (\is_file($temp)){\unlink($temp); }
        }
    }

    /**
     * Export registered accounts only, excluding guest credentials, sessions and pending jobs.
     */
    public function write(string $target, string $password): void
    {
        $zip = new ZipArchive();
        $temp = $target . '.' . \bin2hex(\random_bytes(8));
        if ($zip->open($temp, ZipArchive::CREATE | ZipArchive::EXCL) !== true || !$zip->setPassword($password)) { throw new RuntimeException('Backup unavailable'); }
        try {
            DB::transaction(function () use ($zip): void {
                $users = DB::table('users')->whereNotNull('email')->whereNull('guest_access_hash')->select('id');
                $companies = DB::table('company_user')->whereIn('user_id', $users)->select('company_id');

                $manifest = [];
                foreach (self::TABLES as $table) {
                    $rows = DB::table($table);
                    match ($table) {
                        'users' => $rows->whereIn('id', $users),
                        'companies' => $rows->whereIn('id', $companies),
                        'company_user','invoice_drafts','agent_conversations','agent_conversation_messages','agent_runs' => $rows->whereIn('user_id', $users),
                        'invoice_items' => $rows->whereIn('invoice_id', DB::table('invoices')->whereIn('company_id', $companies)->select('id')),
                        'invoice_schedule_runs' => $rows->whereIn('invoice_schedule_id', DB::table('invoice_schedules')->whereIn('company_id', $companies)->select('id')),
                        'agent_run_events' => $rows->whereIn('run_id', DB::table('agent_runs')->whereIn('user_id', $users)->select('id')),
                        default => $rows->whereIn('company_id', $companies),
                    };
                    $manifest[$table] = 0;
                    $order = \in_array($table, ['company_user', 'company_preferences'], true) ? 'company_id' : 'id';
                    if ($table === 'company_user') { $rows->orderBy('user_id'); }
                    foreach ($rows->orderBy($order)->lazy(250)->chunk(250) as $batch) {
                        $number = ++$manifest[$table];
                        $this->add($zip, $table . '/' . $number . '.json', \json_encode($batch->values()->all(), \JSON_THROW_ON_ERROR));
                    }
                }
                $this->add($zip, 'manifest.json', \json_encode($manifest, \JSON_THROW_ON_ERROR));
                $disk = Storage::disk('private');
                foreach (DB::table('invoices')->whereIn('company_id', $companies)->whereNotNull('pdf_path')->orderBy('id')->lazy() as $row) {
                    $path = Typer::assertString($row->pdf_path);
                    if (!\str_starts_with($path, 'invoices/' . Typer::assertInt($row->company_id) . '/') || \str_contains($path, '..') ||
                        !$zip->addFile($disk->path($path), $path) || !$zip->setEncryptionName($path, ZipArchive::EM_AES_256)) {
                        throw new RuntimeException('Private file backup failed');
                    }
                }
            });
            if (!$zip->close()) { throw new RuntimeException('Backup write failed'); }
            $check = new ZipArchive();
            if ($check->open($temp) !== true || !$check->setPassword($password)) { throw new RuntimeException('Backup reopen failed'); }
            for ($i = 0; $i < $check->numFiles; ++$i) {
                if ($check->getFromIndex($i) === false) { throw new RuntimeException('Backup integrity check failed'); }
            }
            $check->close();
            if (!\rename($temp, $target)) { throw new RuntimeException('Backup publish failed'); }
        } finally {
            unset($zip);
            if (\is_file($temp)) { \unlink($temp); }
        }
    }

    /**
     * Encrypt every logical database part with the archive password.
     */
    private function add(ZipArchive $zip, string $path, string $content): void
    {
        if (!$zip->addFromString($path, $content) || !$zip->setEncryptionName($path, ZipArchive::EM_AES_256)) {
            throw new RuntimeException('Encrypted backup failed');
        }
    }
}
