<?php

namespace App\Domains\Entity\Drivers\FalAI\Infinitalk\Granular;

use App\Domains\Entity\Drivers\FalAI\Infinitalk\InfinitalkFromAudioDriver;
use App\Domains\Entity\Enums\EntityEnum;

class InfinitalkFromAudio480pDriver extends InfinitalkFromAudioDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::INFINITALK_FROM_AUDIO_480P;
    }
}
