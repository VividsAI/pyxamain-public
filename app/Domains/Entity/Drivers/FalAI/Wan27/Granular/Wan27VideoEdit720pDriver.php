<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan27\Wan27VideoEditDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan27VideoEdit720pDriver extends Wan27VideoEditDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_VIDEO_EDIT_720P;
    }
}
