<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $report = $this->resource;
        unset($report['measures']);

        return $report;
    }
}
