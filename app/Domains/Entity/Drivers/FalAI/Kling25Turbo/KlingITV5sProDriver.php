<?php

namespace App\Domains\Entity\Drivers\FalAI\Kling25Turbo;

use App\Domains\Entity\Enums\EntityEnum;

class KlingITV5sProDriver extends Kling25TurboProITVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::KLING_2_5_TURBO_PRO_ITV_5S_PRO;
    }
}
