<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class InvoicePaymentRefundValidity
{
    /**
     * Base validity.
     */
    public BaseValidity $baseValidity;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->baseValidity = new BaseValidity();
    }

    /**
     * Id validation rules.
     */
    public function id(): Validity
    {
        return $this->baseValidity->id()->exists('invoice_payment_refunds', 'id');
    }

    /**
     * Created at validation rules.
     */
    public function createdAt(): Validity
    {
        return $this->baseValidity->dateTime();
    }

    /**
     * Updated at validation rules.
     */
    public function updatedAt(): Validity
    {
        return $this->baseValidity->dateTime();
    }

    /**
     * Title validation rules.
     */
    public function amount(): Validity { return $this->baseValidity->make()->numeric(999999999999.99, 0.01)->decimal(0, 2); }

    /**
     * Refund-date rules.
     */
    public function refundedOn(): Validity { return $this->baseValidity->date(); }

    /**
     * Required reason rules.
     */
    public function reason(): Validity { return $this->baseValidity->make()->varchar(500, 1); }

    /**
     * Optional reference rules.
     */
    public function reference(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Optional note rules.
     */
    public function note(): Validity { return $this->baseValidity->make()->text(10000); }
}
