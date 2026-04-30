<?php

namespace App\Domains\Entity\Drivers\FalAI\Sora2;

use App\Domains\Entity\Enums\EntityEnum;

class Sora2TTV12s720pDriver extends Sora2TTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::FAL_SORA2_TTV_720_12S;
    }
}

