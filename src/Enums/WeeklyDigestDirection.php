<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Enums;

/** Which way a figure should move for the week to count as better. */
enum WeeklyDigestDirection: string
{
    case HigherIsBetter = 'higher';
    case LowerIsBetter = 'lower';
}
