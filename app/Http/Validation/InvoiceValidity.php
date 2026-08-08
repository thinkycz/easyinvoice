<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Enums\VatRateEnum;
use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class InvoiceValidity
{
    /**
     * Base validity.
     */
    public BaseValidity $baseValidity;

    /**
     * Constructor.
     */
    public function __construct() { $this->baseValidity = new BaseValidity(); }

    /**
     * Id rules.
     */
    public function id(): Validity { return $this->baseValidity->id()->exists('invoices', 'id'); }

    /**
     * Client-id rules.
     */
    public function clientId(): Validity { return $this->baseValidity->id()->exists('clients', 'id'); }

    /**
     * Project-id rules.
     */
    public function projectId(): Validity { return $this->baseValidity->id()->exists('projects', 'id'); }

    /**
     * Date rules.
     */
    public function date(): Validity { return $this->baseValidity->date(); }

    /**
     * Notes rules.
     */
    public function notes(): Validity { return $this->baseValidity->make()->string(5000); }

    /**
     * Items rules.
     */
    public function items(): Validity { return $this->baseValidity->make()->collection(100, 1); }

    /**
     * Description rules.
     */
    public function description(): Validity { return $this->baseValidity->make()->string(2000, 1); }

    /**
     * Quantity rules.
     */
    public function quantity(): Validity { return $this->baseValidity->make()->numeric(1000000, 0.001)->decimal(0, 3); }

    /**
     * Unit rules.
     */
    public function unit(): Validity { return $this->baseValidity->make()->varchar(20, 1); }

    /**
     * Unit-price rules.
     */
    public function unitPrice(): Validity { return $this->baseValidity->make()->numeric(100000000, 0)->decimal(0, 2); }

    /**
     * VAT-rate rules.
     */
    public function vatRate(): Validity { return $this->baseValidity->make()->inString(VatRateEnum::values()); }

    /**
     * Paid-at rules.
     */
    public function paidAt(): Validity { return $this->baseValidity->date(); }

    /**
     * Corrected invoice-item id rules.
     */
    public function correctedInvoiceItemId(): Validity { return $this->baseValidity->id()->exists('invoice_items', 'id'); }

    /**
     * Correction-reason rules.
     */
    public function correctionReason(): Validity { return $this->baseValidity->make()->string(2000, 1); }

    /**
     * Cancellation-reason rules.
     */
    public function cancellationReason(): Validity { return $this->baseValidity->make()->string(2000, 1); }
}
