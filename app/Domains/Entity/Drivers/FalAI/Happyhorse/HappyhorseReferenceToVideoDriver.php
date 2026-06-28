<?php

namespace App\Domains\Entity\Drivers\FalAI\Happyhorse;

use App\Domains\Entity\Enums\EntityEnum;

class HappyhorseReferenceToVideoDriver extends HappyhorseTextToVideoDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::HAPPYHORSE_REFERENCE_TO_VIDEO;
    }
}
