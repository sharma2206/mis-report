<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;

trait HasIbrPayerScope
{
    public function scopeForIbrPayers(Builder $query, bool $ibr): Builder
    {
        $payer = "UPPER(TRIM(COALESCE(payer_name, '')))";
        $match = "($payer = ? OR $payer LIKE ?)";

        return $query->whereRaw($ibr ? $match : "NOT $match", ['IBR TARIFF', 'PPPL-%']);
    }
}
