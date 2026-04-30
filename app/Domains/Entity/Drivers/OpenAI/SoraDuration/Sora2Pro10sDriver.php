<?php

declare(strict_types=1);

namespace App\Domains\Entity\Drivers\OpenAI\SoraDuration;

use App\Domains\Entity\Drivers\OpenAI\Sora2ProDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Sora2Pro10sDriver extends Sora2ProDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::SORA_2_PRO_10S;
    }
}
