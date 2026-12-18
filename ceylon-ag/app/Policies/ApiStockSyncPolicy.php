<?php

namespace App\Policies;

use App\Policies\Concerns\AdminOnlyPolicy;

/** Admin-only (stock module). */
class ApiStockSyncPolicy
{
    use AdminOnlyPolicy;
}
