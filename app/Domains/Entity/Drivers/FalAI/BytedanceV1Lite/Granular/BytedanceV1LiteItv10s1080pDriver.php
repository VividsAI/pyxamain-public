<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1Lite\Granular;

use App\Domains\Entity\Drivers\FalAI\BytedanceV1LiteImageToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1LiteItv10s1080pDriver extends BytedanceV1LiteImageToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_LITE_ITV_10S_1080P;
    }
}
