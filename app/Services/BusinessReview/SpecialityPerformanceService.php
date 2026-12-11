<?php

namespace App\Services\BusinessReview;

final class SpecialityPerformanceService
{
    public static function rankings(array $rows): array
    {
        $eligible = array_values(array_filter($rows, fn ($r) => $r['dimension'] === 'speciality' && $r['net_revenue'] !== null));
        usort($eligible, fn ($a, $b) => ($b['net_revenue'] <=> $a['net_revenue']) ?: strcmp($a['name'], $b['name']));

        return ['top' => array_slice($eligible, 0, 5), 'bottom' => array_slice(array_reverse($eligible), 0, 5)];
    }
}
