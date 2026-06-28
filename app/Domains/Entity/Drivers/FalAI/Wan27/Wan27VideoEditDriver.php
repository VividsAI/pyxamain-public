<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27;

use App\Domains\Entity\Enums\EntityEnum;

class Wan27VideoEditDriver extends Wan27TextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_VIDEO_EDIT;
    }
}
