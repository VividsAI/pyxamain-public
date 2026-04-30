<?php

namespace App\Domains\Entity\Drivers\FalAI\Kling3Video\Granular;

use App\Domains\Entity\Drivers\FalAI\Kling3Video\Kling3VideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Kling3VideoProNoAudioDriver extends Kling3VideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::KLING_3_VIDEO_PRO_NO_AUDIO;
    }
}

