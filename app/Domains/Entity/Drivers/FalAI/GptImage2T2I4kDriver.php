<?php

declare(strict_types=1);

namespace App\Domains\Entity\Drivers\FalAI;

use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Concerns\Calculate\HasImages;
use App\Domains\Entity\Contracts\Calculate\WithImagesInterface;
use App\Domains\Entity\Enums\EntityEnum;

class GptImage2T2I4kDriver extends BaseDriver implements WithImagesInterface
{
    use HasImages;

    public function enum(): EntityEnum
    {
        return EntityEnum::GPT_IMAGE_2_T2I_4K;
    }
}
