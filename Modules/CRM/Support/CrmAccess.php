<?php

declare(strict_types=1);

namespace Modules\CRM\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Opportunity;

final class CrmAccess
{
    public const ROLE_SALES_MANAGER = 'crm.sales_manager';
    public const ROLE_SALES_REP = 'crm.sales_rep';
    public const ROLE_CARE_STAFF = 'crm.care_staff';

    public const PERM_ACCESS = 'access CRM';
    public const PERM_LEADS_MANAGE = 'crm.leads.manage';
    public const PERM_LEADS_VIEW_ALL = 'crm.leads.view_all';
    public const PERM_OPPORTUNITIES_MANAGE = 'crm.opportunities.manage';
    public const PERM_ACTIVITIES_MANAGE = 'crm.activities.manage';
    public const PERM_HANDOFFS_CREATE = 'crm.handoffs.create';
    public const PERM_MERGES_PROPOSE = 'crm.merges.propose';
    public const PERM_MERGES_APPROVE = 'crm.merges.approve';
    public const PERM_PIPELINE_TEAM_VIEW = 'crm.pipeline.team_view';

    /** @return list<string> */
    public static function allPermissions(): array
    {
        return [
            self::PERM_ACCESS,
            self::PERM_LEADS_MANAGE,
            self::PERM_LEADS_VIEW_ALL,
            self::PERM_OPPORTUNITIES_MANAGE,
            self::PERM_ACTIVITIES_MANAGE,
            self::PERM_HANDOFFS_CREATE,
            self::PERM_MERGES_PROPOSE,
            self::PERM_MERGES_APPROVE,
            self::PERM_PIPELINE_TEAM_VIEW,
        ];
    }

    public static function isManager(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return (bool) $user->is_super_admin
            || $user->hasRole(self::ROLE_SALES_MANAGER)
            || $user->can(self::PERM_PIPELINE_TEAM_VIEW);
    }

    public static function isSalesRep(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole(self::ROLE_SALES_REP)
            || $user->can(self::PERM_OPPORTUNITIES_MANAGE);
    }

    public static function isCareStaff(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole(self::ROLE_CARE_STAFF)
            || $user->can(self::PERM_ACTIVITIES_MANAGE);
    }

    public static function hasModuleAccess(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return (bool) $user->is_super_admin || $user->can(self::PERM_ACCESS);
    }

    /**
     * Row-level visibility scope:
     * - Super Admin / Sales Manager: sees all records in scope.
     * - Other CRM users: restricted strictly to records they own (prevents IDOR / cross-owner access).
     */
    public static function scopeVisible(Builder $query, ?User $user, string $ownerColumn = 'owner_id'): Builder
    {
        if (! self::hasModuleAccess($user)) {
            return $query->whereRaw('1 = 0');
        }

        if (self::isManager($user)) {
            return $query;
        }

        return $query->where($ownerColumn, $user->id);
    }

    public static function canViewOwnedRecord(?User $user, ?int $ownerId): bool
    {
        if (! self::hasModuleAccess($user)) {
            return false;
        }

        if (self::isManager($user)) {
            return true;
        }

        return $ownerId !== null && (int) $ownerId === (int) $user->id;
    }

    public static function canCreateHandoff(?User $user, Opportunity $opportunity): bool
    {
        if (! self::hasModuleAccess($user)) {
            return false;
        }

        if (self::isManager($user)) {
            return true;
        }

        // Care staff cannot hand off opportunities to Sales.
        if ($user->hasRole(self::ROLE_CARE_STAFF) && ! $user->can(self::PERM_HANDOFFS_CREATE)) {
            return false;
        }

        return (int) $opportunity->owner_id === (int) $user->id;
    }

    public static function canProposeMerge(?User $user, Customer $target, Customer $duplicate): bool
    {
        if (! self::hasModuleAccess($user)) {
            return false;
        }

        if (self::isManager($user)) {
            return true;
        }

        if ($user->hasRole(self::ROLE_CARE_STAFF) && ! $user->can(self::PERM_MERGES_PROPOSE)) {
            return false;
        }

        return (int) $target->owner_id === (int) $user->id
            && (int) $duplicate->owner_id === (int) $user->id;
    }

    public static function canApproveMerge(?User $user): bool
    {
        if (! self::hasModuleAccess($user)) {
            return false;
        }

        return (bool) $user->is_super_admin
            || $user->hasRole(self::ROLE_SALES_MANAGER)
            || $user->can(self::PERM_MERGES_APPROVE);
    }
}
