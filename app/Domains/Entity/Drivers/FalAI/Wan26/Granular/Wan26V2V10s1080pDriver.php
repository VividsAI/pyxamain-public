<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan26\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan26\Wan26V2VDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan26V2V10s1080pDriver extends Wan26V2VDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_6_V2V_10S_1080P;
    }
}
