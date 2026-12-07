<?php

namespace App\Enums;

enum TestScenario: string
{
    case ValidModel = 'valid_model';
    case OtherRoute = 'other_route';
    case Incomplete = 'incomplete';
    case OutOfScope = 'out_of_scope';
    case ServiceFailure = 'service_failure';
}
