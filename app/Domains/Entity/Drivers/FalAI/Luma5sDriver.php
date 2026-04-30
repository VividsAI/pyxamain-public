<?php

namespace App\Domains\Entity\Drivers\FalAI;

use App\Domains\Entity\Enums\EntityEnum;

class Luma5sDriver extends LumaDreamMachineDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_DREAM_MACHINE_5S;
    }
}
