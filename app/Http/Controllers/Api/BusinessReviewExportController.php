<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessReviewRequest;
use App\Jobs\ExportBusinessReview;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class BusinessReviewExportController extends Controller
{
    public function create(BusinessReviewRequest $r, string $section)
    {
        $format = $r->validate(['format' => 'required|in:xlsx,pdf'])['format'];
        $ticket = (string) Str::uuid();
        $scope = $r->scope();
        Cache::put('brm-owner-'.$ticket, ['user' => $r->user()->id, 'scope' => $scope, 'format' => $format], now()->addMinutes(15));
        ExportBusinessReview::dispatch($ticket, $section, $format, $scope);

        return response()->json(['ticket' => $ticket], 202);
    }

    public function download(BusinessReviewRequest $r, string $ticket)
    {
        $owner = Cache::get('brm-owner-'.$ticket);
        abort_unless($owner && $owner['user'] === $r->user()->id && $owner['scope'] == $r->scope(), 404);
        abort_if(Cache::has('brm-error-'.$ticket), 503, 'Export failed. Please retry.');
        $encoded = Cache::get('brm-file-'.$ticket);
        if (! $encoded) {
            return response()->json(['status' => 'preparing'], 202);
        }
        $format = $owner['format'];

        return response(base64_decode($encoded), 200, ['Content-Disposition' => 'attachment; filename="business-review.'.$format.'"',
            'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
