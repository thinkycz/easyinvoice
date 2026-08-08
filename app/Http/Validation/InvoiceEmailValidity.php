<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class InvoiceEmailValidity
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
        return $this->baseValidity->id()->exists('invoice_email_deliveries', 'id');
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
    public function recipient(): Validity
    {
        return $this->baseValidity->make()->varchar(190)->email();
    }

    /**
     * Subject validation rules.
     */
    public function subject(): Validity
    {
        return $this->baseValidity->make()->varchar(255, 1);
    }

    /**
     * Message-body validation rules.
     */
    public function body(): Validity
    {
        return $this->baseValidity->make()->text(10000, 1);
    }
}
