<?php

namespace App\Enums;

enum SplitMethod: string
{
    case Equal = 'equal';
    case Custom = 'custom';
    case Percentage = 'percentage';
}
