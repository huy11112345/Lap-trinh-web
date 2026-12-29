<?php

declare(strict_types=1);

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'crm_audit_logs';

    /** @var list<string> */
    protected $fillable = [
        'entity_type',
        'entity_id',
        'action',
        'actor_id',
        'team_code',
        'before_state',
        'after_state',
        'reason',
        'request_id',
        'created_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before_state' => 'array',
            'after_state' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
