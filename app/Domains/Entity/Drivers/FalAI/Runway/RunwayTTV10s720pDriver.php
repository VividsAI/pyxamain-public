<?php

namespace App\Domains\Entity\Drivers\FalAI\Runway;

use App\Domains\Entity\Enums\EntityEnum;

class RunwayTTV10s720pDriver extends RunwayTTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::RUNWAY_TTV_10S_720P;
    }
}
