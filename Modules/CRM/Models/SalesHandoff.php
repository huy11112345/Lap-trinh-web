<?php

declare(strict_types=1);

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\CRM\Support\CrmAccess;

class SalesHandoff extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_FAILED = 'failed';

    protected $table = 'crm_sales_handoffs';

    /** @var list<string> */
    protected $fillable = [
        'opportunity_id',
        'customer_id',
        'idempotency_key',
        'payload_version',
        'payload_snapshot',
        'status',
        'sales_quote_ref',
        'error_message',
        'requested_by',
        'sent_at',
        'confirmed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload_version' => 'integer',
            'payload_snapshot' => 'array',
            'sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return CrmAccess::scopeVisible($query, $user, 'requested_by');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'opportunity_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
