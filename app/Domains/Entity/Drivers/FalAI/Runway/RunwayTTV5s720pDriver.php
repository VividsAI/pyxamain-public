<?php

namespace App\Domains\Entity\Drivers\FalAI\Runway;

use App\Domains\Entity\Enums\EntityEnum;

class RunwayTTV5s720pDriver extends RunwayTTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::RUNWAY_TTV_5S_720P;
    }
}
