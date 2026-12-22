<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/** Corner of the plot where the watermark sits. */
enum WatermarkCorner: string
{
    case TopLeft = 'top_left';
    case TopRight = 'top_right';
    case BottomLeft = 'bottom_left';
    case BottomRight = 'bottom_right';
}
