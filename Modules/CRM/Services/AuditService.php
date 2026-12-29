<?php

declare(strict_types=1);

namespace Modules\CRM\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\CRM\Models\AuditLog;

class AuditService
{
    public function record(
        string $entityType,
        int $entityId,
        string $action,
        User $actor,
        ?string $teamCode = null,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?string $reason = null,
        ?string $requestId = null,
    ): AuditLog {
        return AuditLog::create([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'actor_id' => $actor->id,
            'team_code' => $teamCode,
            'before_state' => $beforeState,
            'after_state' => $afterState,
            'reason' => $reason,
            'request_id' => $requestId ?: (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
