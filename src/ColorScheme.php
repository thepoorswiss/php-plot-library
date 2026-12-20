<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

enum ColorScheme: string
{
    /** Light graph on a white surface. */
    case Light = 'light';
    /** Dark graph on a dark surface. */
    case Dark = 'dark';
    /** Light by default, switches to dark when the visitor's system is in dark mode. */
    case Auto = 'auto';
}
