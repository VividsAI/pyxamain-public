<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan26\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan26\Wan26ITVDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan26ITV10s1080pDriver extends Wan26ITVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_6_ITV_10S_1080P;
    }
}
