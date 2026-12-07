<?php

namespace App\Enums;

enum PredictionStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
}
