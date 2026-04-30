<?php

namespace App\Domains\Entity\Drivers\LumaLabs\Granular;

use App\Domains\Entity\Drivers\LumaLabs\LumaRayFlash2Driver;
use App\Domains\Entity\Enums\EntityEnum;

class LumaRayFlash2_1080p_9sDriver extends LumaRayFlash2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY_FLASH2_1080P_9S;
    }
}
