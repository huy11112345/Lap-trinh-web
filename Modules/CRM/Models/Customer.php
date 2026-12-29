<?php

declare(strict_types=1);

namespace Modules\CRM\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\CRM\Support\CrmAccess;

class Customer extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_MERGED = 'merged';
    public const STATUS_ARCHIVED = 'archived';

    public const CONSENT_UNKNOWN = 'unknown';
    public const CONSENT_OPT_IN = 'opt_in';
    public const CONSENT_OPT_OUT = 'opt_out';

    protected $table = 'crm_customers';

    /** @var list<string> */
    protected $fillable = [
        'customer_code',
        'name',
        'company_name',
        'email',
        'normalized_email',
        'phone',
        'normalized_phone',
        'address',
        'consent_status',
        'consent_updated_at',
        'owner_id',
        'team_code',
        'status',
        'merged_into_customer_id',
        'version',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'consent_updated_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        return CrmAccess::scopeVisible($query, $user, 'owner_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_customer_id');
    }

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class, 'customer_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'customer_id');
    }

    public function salesHandoffs(): HasMany
    {
        return $this->hasMany(SalesHandoff::class, 'customer_id');
    }

    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }
        $clean = strtolower(trim($email));

        return $clean !== '' ? $clean : null;
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($digits, '84') && strlen($digits) >= 10) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits !== '' ? $digits : null;
    }
}
