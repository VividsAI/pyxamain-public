<?php

namespace App\Domains\Entity\Drivers\FalAI\Kling3Video\Granular;

use App\Domains\Entity\Drivers\FalAI\Kling3Video\Kling3VideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Kling3VideoStdAudioDriver extends Kling3VideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::KLING_3_VIDEO_STD_AUDIO;
    }
}

