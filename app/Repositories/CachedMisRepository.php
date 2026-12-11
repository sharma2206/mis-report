<?php

namespace App\Repositories;

use App\Enums\Branch;
use App\Repositories\Contracts\MisRepositoryInterface;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;

/**
 * Caching decorator around MisRepository.
 * Invalidate the full report month when a source day changes.
 */
class CachedMisRepository implements MisRepositoryInterface
{
    private static function ttl(): int
    {
        return (int) config('cache.mis_ttl', 900);
    }

    public function __construct(private MisRepository $inner) {}

    public function getSalesData(Branch $branch, string $date): array
    {
        return $this->remember("sales:{$branch->value}:{$date}", fn() => $this->inner->getSalesData($branch, $date));
    }

    public function getCollectionData(Branch $branch, string $date): array
    {
        return $this->remember("collection:{$branch->value}:{$date}", fn() => $this->inner->getCollectionData($branch, $date));
    }

    public function getDiscountData(Branch $branch, string $date): array
    {
        return $this->remember("discount:{$branch->value}:{$date}", fn() => $this->inner->getDiscountData($branch, $date));
    }

    public function getRefundData(Branch $branch, string $date): array
    {
        return $this->remember("refund:{$branch->value}:{$date}", fn() => $this->inner->getRefundData($branch, $date));
    }

    public function getMriData(Branch $branch, string $date): array
    {
        return $this->remember("mri:{$branch->value}:{$date}", fn() => $this->inner->getMriData($branch, $date));
    }

    public function getPackageAdjustment(Branch $branch, string $date): array
    {
        return $this->remember("pkg:{$branch->value}:{$date}", fn() => $this->inner->getPackageAdjustment($branch, $date));
    }

    public function getVolumeData(Branch $branch, string $date): array
    {
        return $this->remember("vol:{$branch->value}:{$date}", fn() => $this->inner->getVolumeData($branch, $date));
    }

    public function getPreviousMtdReports(Branch $branch, string $date): \Illuminate\Database\Eloquent\Collection
    {
        return $this->remember("mtd_reports:{$branch->value}:{$date}", fn() => $this->inner->getPreviousMtdReports($branch, $date));
    }

    public static function bustFor(string $branch, string $date): void
    {
        Cache::increment(self::monthGenerationKey($branch, $date));
    }

    private function remember(string $key, callable $cb): mixed
    {
        [, $branch, $date] = explode(':', $key, 3);
        $generation = Cache::get(self::monthGenerationKey($branch, $date), 0);
        return Cache::remember('mis:v2:'.TenantContext::id().":{$key}:g{$generation}", self::ttl(), $cb);
    }

    private static function monthGenerationKey(string $branch, string $date): string
    {
        return 'mis:gen:'.TenantContext::id().":{$branch}:".substr($date, 0, 7);
    }
}
