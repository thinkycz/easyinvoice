<?php

declare(strict_types=1);

namespace App\Http\Validation;

use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class CompanyValidity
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
    public function id(): Validity { return $this->baseValidity->id()->exists('companies', 'id'); }

    /**
     * Legal name rules.
     */
    public function legalName(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Display name rules.
     */
    public function displayName(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Registration-number rules.
     */
    public function registrationNumber(): Validity { return $this->baseValidity->make()->varchar(20); }

    /**
     * VAT-number rules.
     */
    public function vatNumber(): Validity { return $this->baseValidity->make()->varchar(24); }

    /**
     * VAT-payer rules.
     */
    public function isVatPayer(): Validity { return $this->baseValidity->make()->boolean(); }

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
     * Bank-account rules.
     */
    public function bankAccount(): Validity { return $this->baseValidity->make()->varchar(40); }

    /**
     * Bank-code rules.
     */
    public function bankCode(): Validity { return $this->baseValidity->make()->string(4, 4); }

    /**
     * Due-days rules.
     */
    public function dueDays(): Validity { return $this->baseValidity->make()->integer(365, 1); }
}
