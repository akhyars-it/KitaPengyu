<?php

namespace App\Enums;

enum MemberRole: string
{
    case Admin = 'admin';
    case Housemate = 'housemate';
}
