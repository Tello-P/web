<?php

namespace App\Enum;

enum ReviewStatus: string
{
    case Published = 'published';
    case Hidden = 'hidden';
}
