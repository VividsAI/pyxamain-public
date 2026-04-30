<?php

declare(strict_types=1);

namespace App\Domains\Entity\Drivers\OpenAI\SoraDuration;

use App\Domains\Entity\Drivers\OpenAI\Sora2StoryboardDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Sora2Storyboard25sDriver extends Sora2StoryboardDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::SORA_2_PRO_STORYBOARD_25S;
    }
}
