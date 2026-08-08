<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class InvoicePaymentValidity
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
        return $this->baseValidity->id()->exists('invoice_payments', 'id');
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
     * Payment amount validation rules.
     */
    public function amount(): Validity { return $this->baseValidity->make()->numeric(999999999999.99, 0.01)->decimal(0, 2); }

    /**
     * Payment-date validation rules.
     */
    public function paidOn(): Validity { return $this->baseValidity->date(); }

    /**
     * Variable-symbol validation rules.
     */
    public function variableSymbol(): Validity { return $this->baseValidity->make()->varchar(20); }

    /**
     * External-reference validation rules.
     */
    public function reference(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Payment-note validation rules.
     */
    public function note(): Validity { return $this->baseValidity->make()->text(10000); }

    /**
     * Reversal-reason validation rules.
     */
    public function reversalReason(): Validity { return $this->baseValidity->make()->varchar(500, 1); }
}
