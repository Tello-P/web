<?php

namespace App\Enum;

enum CatalogStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
}
