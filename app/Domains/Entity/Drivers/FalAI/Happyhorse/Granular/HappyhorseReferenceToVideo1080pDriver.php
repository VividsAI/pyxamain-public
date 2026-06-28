<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse\Granular;

use App\Domains\Entity\Drivers\FalAI\Happyhorse\HappyhorseReferenceToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseReferenceToVideo1080pDriver extends HappyhorseReferenceToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO_1080P;
    }
}
