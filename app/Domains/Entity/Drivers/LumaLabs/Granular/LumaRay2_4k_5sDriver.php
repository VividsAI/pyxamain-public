<?php

namespace App\Domains\Entity\Drivers\LumaLabs\Granular;

use App\Domains\Entity\Drivers\LumaLabs\LumaRay2Driver;
use App\Domains\Entity\Enums\EntityEnum;

class LumaRay2_4k_5sDriver extends LumaRay2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY2_4K_5S;
    }
}
