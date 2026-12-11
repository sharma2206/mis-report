<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BusinessReviewRequest as Request;
use App\Services\BusinessReview\BrmActionService;
use App\Services\BusinessReview\TargetAchievementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class BusinessReviewWorkflowController extends Controller
{
    private function location(Request $r, array $f): array
    {
        $id = (int) $r->input('branch_id');
        abort_unless(isset($f['branches'][$id]), 403);
        $department = $r->input('department') ?? '';
        abort_if($f['dept_restricted'] && ! in_array($department, $f['departments'], true), 403);

        return ['tenant_id' => $f['tenant'], 'branch_id' => $id, 'department' => $department];
    }

    public function target(Request $r)
    {
        $f = $r->scope();
        $v = $r->validate(['month' => 'required|date_format:Y-m-01', 'value' => 'required|numeric|min:0|max:99999999999999|decimal:0,4', 'metric' => ['required', Rule::in(TargetAchievementService::METRICS)],
            'proration' => 'required|in:calendar_days,full_month', 'speciality' => 'nullable|string|max:100']);
        $month = CarbonImmutable::parse($v['month']);
        $start = $month->month < 4 ? $month->year - 1 : $month->year;
        $key = $this->location($r, $f) + ['month' => $v['month'], 'metric' => $v['metric'], 'speciality' => $v['speciality'] ?? ''];

        return DB::transaction(function () use ($r, $v, $key, $start) {
            DB::table('branches')->where('id', $key['branch_id'])->lockForUpdate()->first();
            $version = 1 + (int) DB::table('brm_targets')->where($key)->max('version');
            $id = DB::table('brm_targets')->insertGetId($key + ['financial_year' => $start.'-'.($start + 1), 'version' => $version, 'value' => $v['value'], 'proration' => $v['proration'],
                'status' => 'Pending', 'created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->targetEvent($id, $r->user()->id, 'Pending');

            return response()->json(['id' => $id], 201);
        });
    }

    private function targetEvent($id, $actor, $status): void
    {
        DB::table('brm_target_history')->insert(['target_id' => $id, 'actor_id' => $actor, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function approveTarget(Request $r, int $id, TargetAchievementService $service)
    {
        $status = $r->validate(['status' => 'required|in:Approved,Rejected'])['status'];

        return DB::transaction(function () use ($r, $id, $status, $service) {
            $row = $service->history($r->scope())->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_if($row->status !== 'Pending', 409, 'Revision already reviewed.');
            DB::table('brm_targets')->where('id', $id)->update(['status' => $status, 'approved_by' => $r->user()->id, 'updated_at' => now()]);
            $this->targetEvent($id, $r->user()->id, $status);

            return ['status' => $status];
        });
    }

    public function meeting(Request $r)
    {
        $values = $r->validate(['title' => 'required|string|max:255', 'meeting_date' => 'required|date_format:Y-m-d']);
        $id = DB::table('brm_meetings')->insertGetId($this->location($r, $r->scope()) + $values + ['created_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['id' => $id], 201);
    }

    public function saveAction(Request $r, BrmActionService $s, ?int $id = null)
    {
        $required = $id ? 'sometimes' : 'required';
        $v = $r->validate(['meeting_id' => [$required, 'integer'], 'title' => [$required, 'string', 'max:255'], 'owner_id' => [$required, 'integer'],
            'status' => [$required, Rule::in(BrmActionService::STATUSES)], 'due_date' => [$required, 'date_format:Y-m-d'],
            'comment' => 'nullable|string|max:5000', 'attachment' => 'nullable|file|mimes:pdf,png,jpg,jpeg,xlsx,csv|max:10240']);

        return response()->json(['id' => $s->save($r->scope(), $v, $r->user()->id, $id, $r->file('attachment'))], $id ? 200 : 201);
    }

    public function actions(Request $r, BrmActionService $s)
    {
        $f = $r->scope();
        $query = $s->actions($f)->join('users as owner', 'owner.id', '=', 'a.owner_id')->addSelect('owner.name as owner')
            ->whereBetween('m.meeting_date', [$f['from'], $f['to']])
            ->when($r->input('owner_id'), fn ($q, $v) => $q->where('a.owner_id', $v));
        $summary = (clone $query)->select('m.branch_id', 'owner.id as owner_id', 'owner.name as owner')
            ->selectRaw('COUNT(*) as actions')->groupBy('m.branch_id', 'owner.id', 'owner.name')->get()
            ->map(fn ($row) => ['branch' => $f['branches'][$row->branch_id], 'owner' => $row->owner, 'actions' => $row->actions]);

        return ['rows' => $query->orderBy('a.due_date')->paginate($r->perPage()), 'summary' => $summary, 'meetings' => $s->meetings($f)->whereBetween('m.meeting_date', [$f['from'], $f['to']])->orderByDesc('meeting_date')->get(),
            'branches' => $f['branches'], 'statuses' => BrmActionService::STATUSES];
    }

    public function history(Request $r, int $id, BrmActionService $s)
    {
        $s->actions($r->scope())->where('a.id', $id)->firstOrFail();
        $updates = DB::table('brm_action_updates')->where('action_id', $id)->orderByDesc('id')->paginate($r->perPage());
        $files = DB::table('brm_attachments')->whereIn('update_id', $updates->pluck('id'))->get(['id', 'name', 'update_id']);

        return ['updates' => $updates, 'attachments' => $files];
    }

    public function attachment(Request $r, int $id, BrmActionService $s)
    {
        $file = $s->actions($r->scope())->join('brm_action_updates as u', 'u.action_id', '=', 'a.id')
            ->join('brm_attachments as f','f.update_id','=','u.id')->where('f.id',$id)->select('f.path','f.name')->firstOrFail();

        return Storage::disk('local')->download($file->path,$file->name);
    }
}
