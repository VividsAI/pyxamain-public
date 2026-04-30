<?php

namespace App\Domains\Entity\Drivers\FalAI\BytedanceV1LiteText;

use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Concerns\Calculate\HasTextToVideo;
use App\Domains\Entity\Contracts\Calculate\WithTextToVideoInterface;
use App\Domains\Entity\Enums\EntityEnum;

class BytedanceV1LiteTextToVideoDriver extends BaseDriver implements WithTextToVideoInterface
{
    use HasTextToVideo;

    public function enum(): EntityEnum
    {
        return EntityEnum::BYTEDANCE_V1_LITE_TEXT_TO_VIDEO;
    }
}

