<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1LiteText;

use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1LiteTtv10s1080pDriver extends BytedanceV1LiteTextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_LITE_TTV_10S_1080P;
    }
}
