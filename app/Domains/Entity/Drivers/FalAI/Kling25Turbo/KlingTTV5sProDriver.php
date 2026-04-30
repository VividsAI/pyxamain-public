<?php

namespace App\Domains\Entity\Drivers\FalAI\Kling25Turbo;

use App\Domains\Entity\Enums\EntityEnum;

class KlingTTV5sProDriver extends Kling25TurboProTTVDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::KLING_2_5_TURBO_PRO_TTV_5S_PRO;
    }
}
