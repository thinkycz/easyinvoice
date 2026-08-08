<?php

declare(strict_types=1);

namespace App\Http\Validation;

use App\Enums\ProjectStatusEnum;
use Thinkycz\LaravelCore\Validation\BaseValidity;
use Thinkycz\LaravelCore\Validation\Validity;

class ProjectValidity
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
    public function id(): Validity { return $this->baseValidity->id()->exists('projects', 'id'); }

    /**
     * Client-id rules.
     */
    public function clientId(): Validity { return $this->baseValidity->id()->exists('clients', 'id'); }

    /**
     * Name rules.
     */
    public function name(): Validity { return $this->baseValidity->make()->varchar(190); }

    /**
     * Project-number rules.
     */
    public function projectNumber(): Validity { return $this->baseValidity->make()->varchar(50); }

    /**
     * Contract-number rules.
     */
    public function contractNumber(): Validity { return $this->baseValidity->make()->varchar(50); }

    /**
     * Hourly-rate rules.
     */
    public function hourlyRate(): Validity { return $this->baseValidity->make()->numeric(9999999999.99, 0)->decimal(0, 2); }

    /**
     * Due-days rules.
     */
    public function dueDays(): Validity { return $this->baseValidity->make()->integer(365, 1); }

    /**
     * Status rules.
     */
    public function status(): Validity { return $this->baseValidity->make()->inString(ProjectStatusEnum::values()); }

    /**
     * Notes rules.
     */
    public function notes(): Validity { return $this->baseValidity->make()->string(5000); }
}
