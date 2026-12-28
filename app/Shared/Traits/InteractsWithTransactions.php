<?php

namespace App\Shared\Traits;

use Illuminate\Support\Facades\DB;

trait InteractsWithTransactions
{
    protected function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }
}
