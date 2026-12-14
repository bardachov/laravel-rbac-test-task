<?php

namespace App\Enums;

enum AccessAction: string
{
    case Granted = 'granted';
    case Revoked = 'revoked';
}
