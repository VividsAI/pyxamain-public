<?php

namespace App\Domains\Entity\Drivers\FalAI\Sora2;

use App\Domains\Entity\Enums\EntityEnum;

class Sora2ProTTV12s1080pDriver extends Sora2ProTTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::FAL_SORA2_PRO_TTV_1080_12S;
    }
}

