<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

trait HasLatestReportVersion
{
    public function scopeLatestReportVersion(Builder $query): Builder
    {
        $table = $this->getTable();
        $key = static::REPORT_VERSION_KEY;

        return $query->whereNotExists(function (QueryBuilder $newer) use ($table, $key) {
            $newer->from($table.' as newer_version')->select('newer_version.id')
                ->whereColumn('newer_version.tenant_id', $table.'.tenant_id')
                ->whereColumn('newer_version.branch', $table.'.branch')
                ->whereColumn('newer_version.'.$key, $table.'.'.$key)
                ->whereColumn('newer_version.id', '>', $table.'.id')
                ->whereNull('newer_version.deleted_at');
        });
    }
}
