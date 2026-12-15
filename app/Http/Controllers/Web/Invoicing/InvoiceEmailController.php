<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Invoicing;

use App\Enums\InvoiceEmailStatusEnum;
use App\Enums\InvoiceStatusEnum;
use App\Http\Controllers\Web\Concerns\ResolvesInvoicingScopeTrait;
use App\Http\Controllers\Web\Concerns\ThrottlesWebRequests;
use App\Http\Controllers\Web\Concerns\ValidatesWebRequests;
use App\Http\Validation\InvoiceEmailValidity;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Models\User;
use App\Notifications\InvoiceEmailNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Thinkycz\LaravelCore\Support\Resolver;

class InvoiceEmailController
{
    use ResolvesInvoicingScopeTrait;
    use ThrottlesWebRequests;
    use ValidatesWebRequests;

    /**
     * Queue one editable email for an immutable invoice.
     */
    public function store(Request $request): RedirectResponse
    {
        $invoice = $this->scopedInvoice();

        $validity = Resolver::resolve(InvoiceEmailValidity::class);
        $validated = $this->validateRequest($request, [
            'recipient' => $validity->recipient()->required()->toArray(),
            'subject' => $validity->subject()->required()->toArray(),
            'body' => $validity->body()->required()->toArray(),
        ]);
        if (User::mustAuth()->getEmailVerifiedAt() === null) {
            return Resolver::resolveRedirector()->to('/verify-email');
        }
        $company = $this->activeCompany();
        $delivery = DB::transaction(function () use ($company, $invoice, $validated): InvoiceEmailDelivery {
            $lockedInvoice = Invoice::query()->where('company_id', $company->getKey())->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();
            if (!\in_array($lockedInvoice->getStatus(), [InvoiceStatusEnum::ISSUED, InvoiceStatusEnum::PAID], true)) {
                throw new ConflictHttpException('Only issued or paid invoices may be emailed.');
            }
            $this->hit(Limit::perMinute(10)->by('invoice-email:' . User::mustAuth()->getKey()));
            $delivery = InvoiceEmailDelivery::query()->create([
                'company_id' => $company->getKey(),
                'invoice_id' => $lockedInvoice->getKey(),
                'sent_by_user_id' => User::mustAuth()->getKey(),
                'recipient' => $validated->assertString('recipient'),
                'reply_to' => $company->getEmail(),
                'subject' => $validated->assertString('subject'),
                'body' => $validated->assertString('body'),
                'status' => InvoiceEmailStatusEnum::QUEUED->value,
                'queued_at' => Carbon::now(),
            ]);
            $notifiable = (new AnonymousNotifiable())->route('mail', $delivery->getRecipient());
            Resolver::resolveNotificationFactory()->send($notifiable, new InvoiceEmailNotification($delivery->getKey()));

            return $delivery;
        });

        Inertia::flash('success', \__('Invoice email queued.'));

        return Resolver::resolveRedirector()->to('/invoices/' . $delivery->getInvoiceId());
    }
}
