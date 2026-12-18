<?php

namespace App\Policies;

use App\Policies\Concerns\AdminOnlyPolicy;

/** Admin-only. */
class WarehousePolicy
{
    use AdminOnlyPolicy;
}
