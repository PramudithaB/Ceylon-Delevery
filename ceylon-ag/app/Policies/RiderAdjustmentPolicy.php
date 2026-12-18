<?php

namespace App\Policies;

use App\Policies\Concerns\AdminOnlyPolicy;

/** Admin-only: riders see their own records through the rider pages, which filter by rider. */
class RiderAdjustmentPolicy
{
    use AdminOnlyPolicy;
}
