<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse\Granular;

use App\Domains\Entity\Drivers\FalAI\Happyhorse\HappyhorseTextToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseTextToVideo720pDriver extends HappyhorseTextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_TEXT_TO_VIDEO_720P;
    }
}
