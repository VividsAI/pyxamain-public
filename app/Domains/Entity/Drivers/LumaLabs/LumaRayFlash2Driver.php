<?php

namespace App\Domains\Entity\Drivers\LumaLabs;

use App\Domains\Entity\Enums\EntityEnum;

class LumaRayFlash2Driver extends LumaRay2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY_FLASH2;
    }
}
