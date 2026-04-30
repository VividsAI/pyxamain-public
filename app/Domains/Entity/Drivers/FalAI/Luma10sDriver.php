<?php

namespace App\Domains\Entity\Drivers\FalAI;

use App\Domains\Entity\Enums\EntityEnum;

class Luma10sDriver extends LumaDreamMachineDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_DREAM_MACHINE_10S;
    }
}
