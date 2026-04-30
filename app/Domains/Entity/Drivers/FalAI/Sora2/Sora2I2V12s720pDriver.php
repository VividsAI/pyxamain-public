<?php

namespace App\Domains\Entity\Drivers\FalAI\Sora2;

use App\Domains\Entity\Enums\EntityEnum;

class Sora2I2V12s720pDriver extends Sora2I2VDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::FAL_SORA2_I2V_720_12S;
    }
}

