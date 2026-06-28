<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse;

use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseVideoEditDriver extends HappyhorseTextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_VIDEO_EDIT;
    }
}
