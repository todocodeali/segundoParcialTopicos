<?php

namespace App\Enums;

enum TrainingSource: string
{
    case UciMat = 'uci-mat';
    case UciPor = 'uci-por';
    case Manual = 'manual';
}
