<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse\Granular;

use App\Domains\Entity\Drivers\FalAI\Happyhorse\HappyhorseVideoEditDriver;
use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseVideoEdit1080pDriver extends HappyhorseVideoEditDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_VIDEO_EDIT_1080P;
    }
}
