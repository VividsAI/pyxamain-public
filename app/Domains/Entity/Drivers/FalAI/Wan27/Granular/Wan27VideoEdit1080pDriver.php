<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan27\Wan27VideoEditDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan27VideoEdit1080pDriver extends Wan27VideoEditDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_VIDEO_EDIT_1080P;
    }
}
