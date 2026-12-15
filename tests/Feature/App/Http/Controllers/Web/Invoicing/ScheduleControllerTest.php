<?php

declare(strict_types=1);

use App\Jobs\InvoiceScheduleJob;
use App\Models\Invoice;
use App\Models\InvoiceEmailDelivery;
use App\Notifications\InvoiceEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Thinkycz\LaravelCore\Support\Typer;

\test('verified recurring invoices run once per date and reminders stop after payment', function (): void {
    Notification::fake();
    Storage::fake('private');
    $this->travelTo(\now()->setDate(2027, 1, 31)->setTime(12, 0));
    $this->get('/recurring-invoices')->assertRedirect('/login');
    $user = UserFactory::new()->createOne();
    $this->be($user, 'users')->post('/invoicing/company', \guestCompanyPayload())->assertRedirect();
    $this->post('/invoices', [
        'customer' => ['name' => 'Buyer', 'street' => 'Example 1', 'city' => 'Praha', 'postal_code' => '11000', 'email' => 'buyer@example.test'],
        'issue' => true, 'issue_date' => '2027-01-01', 'tax_date' => '2027-01-01', 'due_date' => '2027-01-30',
        'items' => [['description' => 'Coffee', 'quantity' => '1.000', 'unit' => 'ks', 'unit_price_without_vat' => '100.00', 'vat_rate' => '21.00']],
    ])->assertRedirect();
    $source = Invoice::query()->sole();
    $this->get('/reminders', $this->inertiaHeaders())->assertJsonPath('props.reminder', true);
    $this->get('/recurring-invoices', $this->inertiaHeaders())->assertJsonPath('props.sources.0.id', $source->getKey());
    $this->post('/recurring-invoices', ['invoice_id' => $source->getKey(), 'mode' => 'reminder', 'frequency' => 'once', 'starts_on' => '2027-01-31', 'offset' => 0])->assertUnprocessable();
    $this->assertDatabaseCount('invoice_schedules', 0);
    foreach (['draft', 'issue', 'email', 'reminder'] as $mode) {
        $this->post('/recurring-invoices', ['invoice_id' => $source->getKey(), 'mode' => $mode, 'frequency' => $mode === 'reminder' ? 'once' : 'monthly',
            'starts_on' => '2027-01-31', 'offset' => 1, 'ends_on' => null, 'message' => 'Please pay {amount}'])->assertRedirect($mode === 'reminder' ? '/reminders' : '/recurring-invoices');
        $id = Typer::assertInt(DB::table('invoice_schedules')->where('mode', $mode)->value('id'));
        $job = new InvoiceScheduleJob($id, '2027-01-31');
        $job->handle();
        $job->handle();
        if ($mode !== 'reminder') {
            $this->assertDatabaseHas('invoice_schedules', ['id' => $id, 'next_on' => '2027-02-28']);
            $this->post('/recurring-invoices/' . $id, ['state' => 'paused'])->assertRedirect();
            $this->assertDatabaseHas('invoice_schedules', ['id' => $id, 'state' => 'paused']);
        }
    }
    $this->assertDatabaseCount('invoices', 4);
    $this->assertDatabaseCount('invoice_schedule_runs', 4);
    $this->assertDatabaseCount('invoice_email_deliveries', 2);
    $this->post('/invoices/' . $source->getKey() . '/mark-paid', ['paid_at' => '2027-01-31'])->assertRedirect();
    $this->get('/reminders', $this->inertiaHeaders())->assertJsonCount(2, 'props.sources')->assertJsonMissing(['number' => $source->getNumber()]);
    $this->post('/recurring-invoices', ['invoice_id' => $source->getKey(), 'mode' => 'reminder', 'frequency' => 'once', 'starts_on' => '2027-01-31', 'offset' => 1])->assertUnprocessable();
    $delivery = InvoiceEmailDelivery::query()->where('invoice_id', $source->getKey())->sole();
    \expect((new InvoiceEmailNotification($delivery->getKey(), true))->shouldSend(null, 'mail'))->toBeFalse();
});
