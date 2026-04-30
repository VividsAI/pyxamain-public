<?php

declare(strict_types=1);

namespace App\Domains\Entity\Drivers\OpenAI\SoraDuration;

use App\Domains\Entity\Drivers\OpenAI\Sora2Driver;
use App\Domains\Entity\Enums\EntityEnum;

class Sora210sDriver extends Sora2Driver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::SORA_2_10S;
    }
}
