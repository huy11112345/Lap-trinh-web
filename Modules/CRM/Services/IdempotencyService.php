<?php

declare(strict_types=1);

namespace Modules\CRM\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\CRM\Exceptions\CrmConflictException;

/**
 * Shared idempotency helper for CRM write operations (CRM-AC-01, CRM-AC-02, CRM-AC-05).
 * - Same idempotency_key + same payload hash => returns existing record cleanly (no duplicate effect).
 * - Same idempotency_key + different payload hash => throws 409 CrmConflictException.
 */
class IdempotencyService
{
    public function fingerprint(array $payload): string
    {
        $normalized = $this->canonicalize($payload);

        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * @template TModel of Model
     * @param TModel|null $existing
     * @param callable(TModel): ?string $storedHashExtractor
     * @return TModel|null
     */
    public function resolve(?Model $existing, string $incomingHash, callable $storedHashExtractor): ?Model
    {
        if ($existing === null) {
            return null;
        }

        $storedHash = $storedHashExtractor($existing);
        if ($storedHash !== null && ! hash_equals($storedHash, $incomingHash)) {
            throw new CrmConflictException(
                'Khóa chống gửi lặp (idempotency_key) đã được sử dụng với dữ liệu khác.',
                'idempotency_payload_mismatch'
            );
        }

        return $existing;
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn ($item) => $this->canonicalize($item), $value);
        }

        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->canonicalize($v);
        }

        return $value;
    }
}
