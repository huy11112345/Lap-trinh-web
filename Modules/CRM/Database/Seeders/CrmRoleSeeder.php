<?php

declare(strict_types=1);

namespace Modules\CRM\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\CRM\Support\CrmAccess;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds the 3 core CRM roles & granular permissions per Modules/CRM/REQUIREMENTS.md (Section 3):
 * - crm.sales_rep      (Nhân viên kinh doanh)
 * - crm.sales_manager  (Quản lý kinh doanh)
 * - crm.care_staff     (Nhân viên chăm sóc)
 */
class CrmRoleSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (CrmAccess::allPermissions() as $permName) {
            Permission::firstOrCreate([
                'name' => $permName,
                'guard_name' => 'web',
            ]);
        }

        $roleMatrix = [
            CrmAccess::ROLE_SALES_MANAGER => [
                CrmAccess::PERM_ACCESS,
                CrmAccess::PERM_LEADS_MANAGE,
                CrmAccess::PERM_LEADS_VIEW_ALL,
                CrmAccess::PERM_OPPORTUNITIES_MANAGE,
                CrmAccess::PERM_ACTIVITIES_MANAGE,
                CrmAccess::PERM_HANDOFFS_CREATE,
                CrmAccess::PERM_MERGES_PROPOSE,
                CrmAccess::PERM_MERGES_APPROVE,
                CrmAccess::PERM_PIPELINE_TEAM_VIEW,
            ],
            CrmAccess::ROLE_SALES_REP => [
                CrmAccess::PERM_ACCESS,
                CrmAccess::PERM_LEADS_MANAGE,
                CrmAccess::PERM_OPPORTUNITIES_MANAGE,
                CrmAccess::PERM_ACTIVITIES_MANAGE,
                CrmAccess::PERM_HANDOFFS_CREATE,
                CrmAccess::PERM_MERGES_PROPOSE,
            ],
            CrmAccess::ROLE_CARE_STAFF => [
                CrmAccess::PERM_ACCESS,
                CrmAccess::PERM_ACTIVITIES_MANAGE,
            ],
        ];

        foreach ($roleMatrix as $roleName => $permissions) {
            $role = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
