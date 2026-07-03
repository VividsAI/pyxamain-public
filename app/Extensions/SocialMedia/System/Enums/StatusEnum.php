<?php

namespace App\Extensions\SocialMedia\System\Enums;

enum StatusEnum: string
{
    case pending = 'pending';

    case draft = 'draft';

    case published = 'published';

    case scheduled = 'scheduled';

    case partial = 'partial';

    case failed = 'failed';
}
