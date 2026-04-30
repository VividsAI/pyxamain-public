<?php

namespace App\Domains\Entity\Drivers\LumaLabs\Granular;

use App\Domains\Entity\Drivers\LumaLabs\LumaRay2Driver;
use App\Domains\Entity\Enums\EntityEnum;

class LumaRay2_720p_9sDriver extends LumaRay2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY2_720P_9S;
    }
}
