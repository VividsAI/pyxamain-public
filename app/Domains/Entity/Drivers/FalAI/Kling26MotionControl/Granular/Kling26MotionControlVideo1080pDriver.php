<?php

namespace App\Domains\Entity\Drivers\FalAI\Kling26MotionControl\Granular;

use App\Domains\Entity\Drivers\FalAI\Kling26MotionControl\Kling26MotionControlDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Kling26MotionControlVideo1080pDriver extends Kling26MotionControlDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::KLING_26_MOTION_CONTROL_VIDEO_1080P;
    }
}
