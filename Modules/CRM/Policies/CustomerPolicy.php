<?php

declare(strict_types=1);

namespace Modules\CRM\Policies;

use App\Models\User;
use Modules\CRM\Models\Customer;
use Modules\CRM\Support\CrmAccess;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return CrmAccess::hasModuleAccess($user);
    }

    public function view(User $user, Customer $customer): bool
    {
        return CrmAccess::canViewOwnedRecord($user, $customer->owner_id);
    }

    public function update(User $user, Customer $customer): bool
    {
        if (CrmAccess::isManager($user)) {
            return true;
        }

        if ($user->hasRole(CrmAccess::ROLE_CARE_STAFF)) {
            return false;
        }

        return CrmAccess::canViewOwnedRecord($user, $customer->owner_id);
    }

    public function proposeMerge(User $user, Customer $target, Customer $duplicate): bool
    {
        return CrmAccess::canProposeMerge($user, $target, $duplicate);
    }

    public function approveMerge(User $user): bool
    {
        return CrmAccess::canApproveMerge($user);
    }
}
