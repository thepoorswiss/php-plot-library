<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/** What is written at the right end of each line. */
enum EndLabels: string
{
    case None = 'none';
    case Value = 'value';
    case Name = 'name';
    case NameAndValue = 'name_value';
}
