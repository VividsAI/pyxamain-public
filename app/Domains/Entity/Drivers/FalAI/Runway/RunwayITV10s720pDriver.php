<?php

namespace App\Domains\Entity\Drivers\FalAI\Runway;

use App\Domains\Entity\Enums\EntityEnum;

class RunwayITV10s720pDriver extends RunwayITVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::RUNWAY_ITV_10S_720P;
    }
}
