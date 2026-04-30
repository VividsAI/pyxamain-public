<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1ProText;

use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1ProTtv5s1080pDriver extends BytedanceV1ProTextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_PRO_TTV_5S_1080P;
    }
}
