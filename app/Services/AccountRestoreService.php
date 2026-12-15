<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\AccountBackupJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Thinkycz\LaravelCore\Support\Config;
use Thinkycz\LaravelCore\Support\Typer;
use Throwable;
use ZipArchive;

class AccountRestoreService
{
    /**
     * Restore only into a clean, migrated environment with the same account schema.
     */
    public function restore(string $archive, string $key): void
    {
        if (!Config::inject()->appEnvIs(['testing', 'local']) || \mb_strlen($key) < 32){throw new RuntimeException('An isolated recovery environment and backup key are required.'); }
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::RDONLY) !== true){throw new RuntimeException('Cannot open snapshot.'); }
        $disk = Storage::disk('private');
        $written = [];
        try {
            if (!$zip->setPassword($key)){throw new RuntimeException('Cannot unlock snapshot.'); }
            $manifest = $this->read($zip, 'manifest.json');
            if (\array_keys($manifest) !== AccountBackupJob::TABLES){throw new RuntimeException('Snapshot schema mismatch.'); }
            DB::transaction(function () use ($manifest, $zip, $disk, &$written): void {
                foreach (AccountBackupJob::TABLES as $table){
                    if (DB::table($table)->exists()){throw new RuntimeException('Destination database must be empty.'); }
                }
                foreach (AccountBackupJob::TABLES as $table){
                    $count = Typer::assertInt($manifest[$table]);
                    if ($count < 0 || $count > $zip->numFiles){throw new RuntimeException('Invalid batch count.'); }
                    for ($i = 1; $i <= $count; ++$i){
                        foreach ($this->read($zip, $table . '/' . $i . '.json') as $data){
                            $row = Typer::assertArray($data);
                            DB::table($table)->insert($row);
                            if ($table !== 'invoices' || ($row['pdf_path'] ?? null) === null){continue; }
                            $path = Typer::assertString($row['pdf_path']);
                            if (!\str_starts_with($path, 'invoices/' . Typer::assertInt($row['company_id']) . '/') || \preg_match('~^invoices/[0-9]+/[0-9]{4}/[0-9]{2}/[a-zA-Z0-9_-]+\\.pdf$~D', $path) !== 1 || $disk->exists($path)){
                                throw new RuntimeException('Unexpected or occupied PDF path.');
                            }
                            $bytes = $zip->getFromName($path);
                            if ($bytes === false || !\str_starts_with($bytes, '%PDF-')){throw new RuntimeException('Missing or invalid PDF.'); }
                            $written[] = $path;
                            if ($disk->put($path, $bytes) === false || $bytes !== $disk->get($path)){throw new RuntimeException('PDF restore failed.'); }
                        }
                    }
                }
            });
        } catch (Throwable $error){
            foreach ($written as $path){$disk->delete($path); }
            throw $error;
        } finally {$zip->close(); }
    }

    /**
     * @return array<array-key,mixed>
     */
    private function read(ZipArchive $zip, string $path): array
    {
        $contents = $zip->getFromName($path);
        if ($contents === false){throw new RuntimeException('Snapshot decryption or integrity check failed.'); }

        return Typer::assertArray(\json_decode($contents, true, 512, \JSON_THROW_ON_ERROR));
    }
}
