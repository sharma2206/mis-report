<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\HospitalBranch;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BusinessReviewUserSeeder extends Seeder
{
    private const ACCOUNTS = [
        'finance' => 'finance_manager',
        'operations' => 'operations_manager',
        'viewer' => 'read_only_user',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::ACCOUNTS as $account => $slug) {
                $prefix = 'BRM_'.strtoupper($account);
                $password = env($prefix.'_PASSWORD');
                if ($password === null || $password === '') {
                    continue;
                }
                $email = env($prefix.'_EMAIL', $account.'@example.test');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !is_string($password) || strlen($password) < 14) {
                    throw new RuntimeException("Set a valid {$prefix}_EMAIL and a {$prefix}_PASSWORD of at least 14 characters.");
                }
                $tenant = Tenant::where('slug', env('DEVELOPMENT_TENANT_SLUG', 'default'))->lockForUpdate()->firstOrFail();
                $existing = User::where('email', $email)->get();
                if ($existing->isNotEmpty()) {
                    if ($existing->count() !== 1 || (int)$existing->first()->tenant_id !== (int)$tenant->id ||
                        !$existing->first()->roles()->where('slug', $slug)->whereNull('roles.tenant_id')->exists()) {
                        throw new RuntimeException("Choose an unused {$prefix}_EMAIL. The configured address already belongs to another account or role.");
                    }
                    continue;
                }
                $role = Role::whereNull('tenant_id')->where('is_system', true)->where('is_active', true)->where('slug', $slug)->firstOrFail();
                $branch = HospitalBranch::withoutGlobalScopes()->where('tenant_id',$tenant->id)->where('is_active',true)
                    ->where('key',env('BRM_DEFAULT_BRANCH','oragadam'))->firstOrFail();
                $code = env('BRM_DEFAULT_DEPARTMENT');
                $department = $code ? Department::where('tenant_id',$tenant->id)->where('is_active',true)->where('code',$code)
                    ->where(fn($q)=>$q->where('branch_id',$branch->id)->orWhereNull('branch_id'))->orderByDesc('branch_id')->firstOrFail() : null;
                $user = User::create(['tenant_id'=>$tenant->id,'name'=>$role->name,'email'=>$email,'password'=>$password,
                    'role'=>'rbac','branch'=>$branch->key,'department'=>$department?->code,'is_active'=>true,'password_changed_at'=>now()]);
                $user->roles()->attach($role->id,['assigned_at'=>now()]);
                $user->userBranches()->create(['branch_id'=>$branch->id,'branch'=>$branch->key]);
                if ($department) {
                    $user->userDepartments()->create(['department_id'=>$department->id,'department'=>$department->code]);
                }
                $user->clearPermissionCache();
            }
        });
    }
}
