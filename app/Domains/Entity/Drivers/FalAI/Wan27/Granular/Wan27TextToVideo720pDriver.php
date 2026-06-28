<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan27\Wan27TextToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan27TextToVideo720pDriver extends Wan27TextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_TEXT_TO_VIDEO_720P;
    }
}
