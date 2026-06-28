<?php

namespace App\Domains\Entity\Drivers\FalAI\Wan27\Granular;

use App\Domains\Entity\Drivers\FalAI\Wan27\Wan27R2VDriver;
use App\Domains\Entity\Enums\EntityEnum;

class Wan27R2V720pDriver extends Wan27R2VDriver
{
    public function enum(): EntityEnum
    {
        return EntityEnum::WAN_2_7_R2V_720P;
    }
}
