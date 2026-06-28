<?php

namespace App\Domains\Entity\Drivers\FalAI\GeminiOmni\Granular;

use App\Domains\Entity\Drivers\FalAI\GeminiOmni\GeminiOmniVideoDriver;
use App\Domains\Entity\Enums\EntityEnum;

class GeminiOmniVideo10s1080pDriver extends GeminiOmniVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::GEMINI_OMNI_VIDEO_10S_1080P;
    }
}
