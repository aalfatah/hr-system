<?php

namespace App\Enums;

enum HolidayType: string
{
    case NATIONAL = 'NATIONAL';
    case COMPANY = 'COMPANY';
    case COLLECTIVE_LEAVE = 'COLLECTIVE_LEAVE';
}
