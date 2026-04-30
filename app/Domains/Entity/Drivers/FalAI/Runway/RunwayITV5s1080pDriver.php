<?php

namespace App\Domains\Entity\Drivers\FalAI\Runway;

use App\Domains\Entity\Enums\EntityEnum;

class RunwayITV5s1080pDriver extends RunwayITVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::RUNWAY_ITV_5S_1080P;
    }
}
