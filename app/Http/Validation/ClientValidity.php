<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class ClientValidity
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
    public function id(): Validity { return $this->baseValidity->id()->exists('clients', 'id'); }

    /**
     * Name rules.
     */
    public function name(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Registration-number rules.
     */
    public function registrationNumber(): Validity { return $this->baseValidity->make()->varchar(20); }

    /**
     * VAT-number rules.
     */
    public function vatNumber(): Validity { return $this->baseValidity->make()->varchar(24); }

    /**
     * Street rules.
     */
    public function street(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * City rules.
     */
    public function city(): Validity { return $this->baseValidity->make()->varchar(120); }

    /**
     * Postal-code rules.
     */
    public function postalCode(): Validity { return $this->baseValidity->make()->varchar(16); }

    /**
     * Email rules.
     */
    public function email(): Validity { return $this->baseValidity->make()->varchar(190)->email(); }

    /**
     * Phone rules.
     */
    public function phone(): Validity { return $this->baseValidity->make()->varchar(40); }

    /**
     * Due-days rules.
     */
    public function dueDays(): Validity { return $this->baseValidity->make()->integer(365, 1); }

    /**
     * Notes rules.
     */
    public function notes(): Validity { return $this->baseValidity->make()->string(5000); }
}
