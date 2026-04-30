<?php

namespace App\Domains\Entity\Drivers\FalAI\Sora2;

use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Concerns\Calculate\HasTextToVideo;
use App\Domains\Entity\Concerns\Input\HasInputVideo;
use App\Domains\Entity\Contracts\Calculate\WithTextToVideoInterface;
use App\Domains\Entity\Contracts\Input\WithInputVideoInterface;
use App\Domains\Entity\Enums\EntityEnum;

class Sora2ProTTVDriver extends BaseDriver implements WithTextToVideoInterface, WithInputVideoInterface
{
    use HasTextToVideo;
    use HasInputVideo;

    public function enum(): EntityEnum
    {
        return EntityEnum::FAL_SORA2_PRO_TTV_720_4S;
    }
}

