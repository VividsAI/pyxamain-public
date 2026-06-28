<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse\Granular;

use App\Domains\Entity\Drivers\FalAI\Happyhorse\HappyhorseImageToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseImageToVideo1080pDriver extends HappyhorseImageToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_IMAGE_TO_VIDEO_1080P;
    }
}
