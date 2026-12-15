<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Resolver;
use Thinkycz\LaravelCore\Support\Typer;

class WorkspaceDeletionService
{
    /**
     * Caller must hold the owner lock and verify expiry or explicit authorization.
     */
    public function removeLocked(User $owner): void
    {
        $company = Resolver::resolve(CompanyAccessService::class)->activeForUser($owner);
        if (($company === null ? 0 : 1) !== $owner->companies()->count()) { throw new ConflictHttpException('Unexpected membership'); }
        if ($company !== null) {
            $id = Typer::assertInt($company->getKey());
            if (\count($company->users()->lockForUpdate()->get()->all()) !== 1) { throw new ConflictHttpException('Shared company'); }
            foreach (['invoice_advance_tax_corrections', 'invoice_advance_tax_lines', 'invoice_vat_settlement_lines',
                'invoice_advance_tax_documents', 'invoice_advance_allocations', 'invoice_payment_refunds', 'invoice_payments', 'invoice_email_deliveries'] as $table) {
                DB::table($table)->where('company_id', $id)->delete();
            }
            $invoices = DB::table('invoices')->where('company_id', $id);
            DB::table('invoice_items')->whereIn('invoice_id', (clone $invoices)->select('id'))->update(['corrected_invoice_item_id' => null]);
            $invoices->update(['source_proforma_id' => null, 'corrected_invoice_id' => null]);
            $invoices->delete();
            DB::table('projects')->where('company_id', $id)->delete();
            $company->delete();
            $disk = Storage::disk('private');
            $directory = 'invoices/' . $id;
            if ($disk->directoryExists($directory) && !$disk->deleteDirectory($directory)) { throw new RuntimeException('PDF cleanup failed'); }
        }
        if (!$owner->isGuestOwner()){
            $runs = DB::table('agent_runs')->where('user_id', $owner->getKey());
            DB::table('agent_run_events')->whereIn('run_id', $runs->select('id'))->delete();
            $conversations = DB::table('agent_conversations')->where('user_id', $owner->getKey());
            DB::table('agent_conversation_messages')->whereIn('conversation_id', (clone $conversations)->select('id'))->delete();
            DB::table('agent_conversation_messages')->where('user_id', $owner->getKey())->delete();
            $conversations->delete();
            $owner->databaseTokens()->getQuery()->delete();
        }
        $owner->delete();
    }
}
