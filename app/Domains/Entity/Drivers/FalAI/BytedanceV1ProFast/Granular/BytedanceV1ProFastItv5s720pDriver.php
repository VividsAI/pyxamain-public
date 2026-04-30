<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1ProFast\Granular;

use App\Domains\Entity\Drivers\FalAI\BytedanceV1ProFastImageToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1ProFastItv5s720pDriver extends BytedanceV1ProFastImageToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_PRO_FAST_ITV_5S_720P;
    }
}
