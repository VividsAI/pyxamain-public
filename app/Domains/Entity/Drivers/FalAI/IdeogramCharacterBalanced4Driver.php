<?php

declare(strict_types=1);

namespace App\Domains\Entity\Drivers\FalAI;

use App\Domains\Entity\BaseDriver;
use App\Domains\Entity\Concerns\Calculate\HasImages;
use App\Domains\Entity\Contracts\Calculate\WithImagesInterface;
use App\Domains\Entity\Enums\EntityEnum;

class IdeogramCharacterBalanced4Driver extends BaseDriver implements WithImagesInterface
{
    use HasImages;

    public function enum(): EntityEnum
    {
        return EntityEnum::IDEOGRAM_CHARACTER_BALANCED_4;
    }
}
