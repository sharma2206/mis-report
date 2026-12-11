<?php

namespace App\Services\BusinessReview;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class BrmActionService
{
    public const STATUSES = ['Pending', 'In Progress', 'Completed', 'Overdue', 'On Hold', 'Cancelled'];

    public function meetings(array $f)
    {
        return DB::table('brm_meetings as m')->where('m.tenant_id', $f['tenant'])->whereIn('m.branch_id', array_keys($f['branches']))
            ->when($f['dept_restricted'], fn ($q) => $q->whereIn('m.department', $f['departments']));
    }

    public function actions(array $f)
    {
        return $this->meetings($f)->join('brm_actions as a', 'a.meeting_id', '=', 'm.id')
            ->select('a.*', 'm.branch_id', 'm.department', 'm.title as meeting', 'm.meeting_date')
            ->selectRaw("CASE WHEN a.due_date < ? AND a.status IN ('Pending','In Progress') THEN 'Overdue' ELSE a.status END AS display_status", [today()->toDateString()]);
    }

    public function save(array $f, array $data, int $actor, ?int $id, $file): int
    {
        $path = null;
        try {
            return DB::transaction(function () use ($f, $data, $actor, $id, $file, &$path) {
                if ($id) {
                    $existing = $this->actions($f)->where('a.id', $id)->lockForUpdate()->firstOrFail();
                    $record = array_intersect_key($data, array_flip(['title', 'owner_id', 'due_date', 'status']));
                } else {
                    $meeting = $this->meetings($f)->where('m.id', $data['meeting_id'])->firstOrFail();
                    $record = array_intersect_key($data, array_flip(['title', 'owner_id', 'due_date', 'status', 'meeting_id']));
                }
                if (isset($record['owner_id'])) {
                    DB::table('users')->where('tenant_id', $f['tenant'])->where('id', $record['owner_id'])->firstOrFail();
                }
                if ($id) {
                    DB::table('brm_actions')->where('id', $id)->update($record + ['updated_at' => now()]);
                } else {
                    $id = DB::table('brm_actions')->insertGetId($record + ['created_at' => now(), 'updated_at' => now()]);
                }
                $update = DB::table('brm_action_updates')->insertGetId(['action_id' => $id, 'actor_id' => $actor, 'comment' => $data['comment'] ?? null,
                    'changes' => json_encode(['before' => isset($existing) ? array_intersect_key((array) $existing, $record) : null, 'after' => $record]), 'created_at' => now(), 'updated_at' => now()]);
                if ($file) {
                    $path = $file->store('brm/attachments', 'local');
                    if (! $path) {
                        throw new \RuntimeException('Attachment storage failed');
                    }
                    DB::table('brm_attachments')->insert(['update_id' => $update, 'path' => $path, 'name' => $file->getClientOriginalName(), 'created_at' => now(), 'updated_at' => now()]);
                }

                return $id;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }
}
