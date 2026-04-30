<?php

namespace App\Domains\Entity\Drivers\LumaLabs;

use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Concerns\Calculate\HasTextToVideo;
use App\Domains\Entity\Concerns\Input\HasInputVideo;
use App\Domains\Entity\Contracts\Calculate\WithTextToVideoInterface;
use App\Domains\Entity\Contracts\Input\WithInputVideoInterface;
use App\Domains\Entity\Enums\EntityEnum;

class LumaRay2Driver extends BaseDriver implements WithTextToVideoInterface, WithInputVideoInterface
{
    use HasTextToVideo;
    use HasInputVideo;

    public function enum(): EntityEnum
    {
        return EntityEnum::LUMA_RAY2;
    }
}
