<?php

namespace App\Domains\Entity\Drivers\LumaLabs\Granular;

use App\Domains\Entity\Drivers\LumaLabs\LumaRayFlash2Driver;
use App\Domains\Entity\Enums\EntityEnum;

class LumaRayFlash2_720p_9sDriver extends LumaRayFlash2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY_FLASH2_720P_9S;
    }
}
