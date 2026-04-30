<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan26\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan26\Wan26TTVDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan26TTV10s1080pDriver extends Wan26TTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_6_TTV_10S_1080P;
    }
}
