<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'event_type' => ['nullable', 'string', 'max:64'],
            'branch' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $q = $this->visibleEvents($request)->with('user:id,name')
            ->orderByDesc('created_at')->orderByDesc('id');

        if ($event = $filters['event_type'] ?? null) {
            $q->where('event', 'like', "%{$event}%");
        }
        if ($branch = $filters['branch'] ?? null) {
            abort_unless($request->user()->canAccessBranch($branch), 403);
            $q->where('branch', $branch);
        }
        if ($from = $filters['from'] ?? null) {
            $q->where('created_at', '>=', $from);
        }
        if ($to = $filters['to'] ?? null) {
            $q->where('created_at', '<', Carbon::parse($to)->addDay()->toDateString());
        }

        $logs = $q->paginate($filters['per_page'] ?? 30, ['id', 'user_id', 'event', 'branch', 'report_date', 'created_at']);

        return response()->json([
            'success' => true,
            'data'    => $logs->items(),
            'meta'    => [
                'total'        => $logs->total(),
                'per_page'     => $logs->perPage(),
                'current_page' => $logs->currentPage(),
                'last_page'    => $logs->lastPage(),
            ],
        ]);
    }

    public function unread(Request $request)
    {
        $count = $this->visibleEvents($request)->where('created_at', '>=', now()->subDay())->count();

        return response()->json(['success' => true, 'data' => ['unread' => $count]]);
    }

    private function visibleEvents(Request $request): Builder
    {
        $user = $request->user();
        $query = AuditLog::query();
        if ($user->restrictsBranches()) {
            $query->where(function (Builder $scope) use ($user) {
                $scope->whereIn('branch', $user->branch_list)
                    ->orWhere(fn (Builder $own) => $own->whereNull('branch')->where('user_id', $user->id));
            });
        }

        return $query;
    }
}
