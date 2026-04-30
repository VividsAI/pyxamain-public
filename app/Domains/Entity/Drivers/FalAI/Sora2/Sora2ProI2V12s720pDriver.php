<?php

namespace App\Domains\Entity\Drivers\FalAI\Sora2;

use App\Domains\Entity\Enums\EntityEnum;

class Sora2ProI2V12s720pDriver extends Sora2ProI2VDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::FAL_SORA2_PRO_I2V_720_12S;
    }
}

