<?php

namespace App\Enum;

enum ProfessorStatus: string
{
    case Pending = 'pending';
    case Published = 'published';
    case Hidden = 'hidden';
    case Rejected = 'rejected';
}
