<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan27\Wan27ImageToVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan27ImageToVideo720pDriver extends Wan27ImageToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_IMAGE_TO_VIDEO_720P;
    }
}
