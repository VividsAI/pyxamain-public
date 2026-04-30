<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1Pro\Granular;

use App\Domains\Entity\Drivers\FalAI\BytedanceV1ProImageToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1ProItv10s1080pDriver extends BytedanceV1ProImageToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_PRO_ITV_10S_1080P;
    }
}

