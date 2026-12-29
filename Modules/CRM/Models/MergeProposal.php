<?php

declare(strict_types=1);

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CRM\Support\CrmAccess;

class MergeProposal extends Model
{
    public const STATUS_PREVIEW = 'preview';
    public const STATUS_BLOCKED_CONFLICT = 'blocked_conflict';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_MERGED = 'merged';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'crm_merge_proposals';

    /** @var list<string> */
    protected $fillable = [
        'target_customer_id',
        'duplicate_customer_id',
        'idempotency_key',
        'status',
        'has_conflicting_transactions',
        'preview_snapshot',
        'evidence_summary',
        'proposed_by',
        'reviewed_by',
        'review_reason',
        'reviewed_at',
        'merged_at',
        'target_version_snapshot',
        'duplicate_version_snapshot',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'has_conflicting_transactions' => 'boolean',
            'preview_snapshot' => 'array',
            'evidence_summary' => 'array',
            'reviewed_at' => 'datetime',
            'merged_at' => 'datetime',
            'target_version_snapshot' => 'integer',
            'duplicate_version_snapshot' => 'integer',
        ];
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return CrmAccess::scopeVisible($query, $user, 'proposed_by');
    }

    public function targetCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'target_customer_id');
    }

    public function duplicateCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'duplicate_customer_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
