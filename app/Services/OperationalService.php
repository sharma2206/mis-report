<?php

namespace App\Services;

use App\Enums\Branch;
use App\Repositories\OperationalRepository;

class OperationalService
{
    public function __construct(private OperationalRepository $repo) {}

    public function forDepartments(?array $departments): self
    {
        return new self($this->repo->forDepartments($departments));
    }

    // ─── KPIs + Bed Summary ──────────────────────────────────────────────────

    public function getKpis(string $branch, string $date): array
    {
        $branchEnum = Branch::from($branch);
        $bedCount   = $this->repo->hasBranchTotals() ? $branchEnum->bedCount() : null;
        $data       = $this->repo->getKpis($branch, $date);

        $census = $data['current_ip'];

        return array_merge($data, [
            'bed_count'       => $bedCount,
            'department_scoped' => ! $this->repo->hasBranchTotals(),
            'available_beds'  => $census === null || $bedCount <= 0 ? null : max(0, $bedCount - $census),
            'occupancy_pct'   => $census === null || $bedCount <= 0 ? null : round(($census / $bedCount) * 100, 1),
            'branch_label'    => $branchEnum->label(),
        ]);
    }

    // ─── Bed Occupancy ───────────────────────────────────────────────────────

    public function getBedOccupancy(string $branch, string $date): array
    {
        $data       = $this->repo->getBedOccupancy($branch, $date);
        $kpis       = $this->getKpis($branch, $date);
        $bedCount = $kpis['bed_count'];
        $mtdDischarges = $kpis['mtd_discharges'];

        return array_merge($data, [
            'bed_count'      => $bedCount,
            'occupied'       => $kpis['current_ip'],
            'available'      => $kpis['available_beds'],
            'occupancy_pct'  => $kpis['occupancy_pct'],
            'avg_los'        => $kpis['avg_los'],
            'discharged_today' => $kpis['today_discharges'],
            'mtd_discharges' => $mtdDischarges,
            'mtd_admissions' => $kpis['mtd_admissions'],
            'expected_discharges' => $kpis['current_ip'] === null ? null : $data['expected_discharges'],
            'bed_turnover'   => $bedCount > 0 && $mtdDischarges !== null ? round($mtdDischarges / $bedCount, 2) : null,
        ]);
    }

    // ─── Admissions ──────────────────────────────────────────────────────────

    public function getAdmissionStats(string $branch, string $from, string $to): array
    {
        return $this->repo->getAdmissionStats($branch, $from, $to);
    }

    // ─── Census ──────────────────────────────────────────────────────────────

    public function getCensus(string $branch, string $date): array
    {
        $branchEnum = Branch::from($branch);
        $bedCount   = $this->repo->hasBranchTotals() ? $branchEnum->bedCount() : null;
        $data       = $this->repo->getCensus($branch, $date);
        $kpis       = $this->repo->getKpis($branch, $date);

        return array_merge($data, [
            'total_ip' => $kpis['current_ip'],
            'total_er' => $kpis['current_er'],
            'bed_count' => $bedCount,
        ]);
    }

    // ─── Surgery ─────────────────────────────────────────────────────────────

    public function getSurgeryStats(string $branch, string $date, string $from): array
    {
        $data = $this->repo->getSurgeryStats($branch, $date, $from);

        $today = $data['today'];
        $data['today']['utilization_pct'] = $today['total'] > 0
            ? round(($today['completed'] / $today['total']) * 100, 1) : 0;
        $data['today']['cancel_pct'] = $today['total'] > 0
            ? round(($today['cancelled'] / $today['total']) * 100, 1) : 0;

        $mtd = $data['mtd'];
        $data['mtd']['utilization_pct'] = $mtd['total'] > 0
            ? round(($mtd['completed'] / $mtd['total']) * 100, 1) : 0;

        return $data;
    }

    // ─── Department Ops ──────────────────────────────────────────────────────

    public function getDepartmentOps(string $branch, string $from, string $to): array
    {
        return $this->repo->getDepartmentOps($branch, $from, $to);
    }

    // ─── Doctor Ops ──────────────────────────────────────────────────────────

    public function getDoctorOps(string $branch, string $from, string $to): array
    {
        return $this->repo->getDoctorOps($branch, $from, $to);
    }

    // ─── Alerts ──────────────────────────────────────────────────────────────

    public function getAlerts(string $branch, string $date): array
    {
        $bedCount = $this->repo->hasBranchTotals() ? Branch::from($branch)->bedCount() : 0;
        $alerts   = $this->repo->getAlerts($branch, $date, $bedCount);

        // Sort: critical first, then warning, then info
        $order = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($alerts, fn ($a, $b) => ($order[$a['type']] ?? 9) <=> ($order[$b['type']] ?? 9));

        return $alerts;
    }

    // ─── Analytics ───────────────────────────────────────────────────────────

    public function getAnalyticsTrends(string $branch, string $from, string $to): array
    {
        return $this->repo->getAnalyticsTrends($branch, $from, $to);
    }
}
