<?php

namespace App\Services\BusinessReview;

final class BranchPerformanceService
{
    public static function branches(array $scope, array $comparison, callable $calculate): array
    {
        $rows = [];
        foreach ($scope['branches'] as $id => $name) {
            $onlyBranch = ['branches' => [$id => $name]];
            $rows[] = ['dimension' => 'branch', 'branch_id' => $id, 'name' => $name]
                + $calculate(array_replace($scope, $onlyBranch), array_replace($comparison, $onlyBranch));
        }

        return $rows;
    }
}
