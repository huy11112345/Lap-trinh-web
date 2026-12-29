<?php

declare(strict_types=1);

namespace Modules\CRM\Services;

use App\Models\User;
use App\Services\ModuleRegistry;
use Illuminate\Support\Facades\DB;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Opportunity;
use Modules\CRM\Models\SalesHandoff;
use Modules\CRM\Support\CrmAccess;

class SalesHandoffService
{
    public function __construct(
        private readonly IdempotencyService $idempotency,
        private readonly AuditService $audit,
        private readonly ModuleRegistry $modules,
    ) {
    }

    /**
     * Request handing off a verified opportunity to Sales (CRM-MF-05 / CRM-AC-05).
     * Never fakes Sales acceptance: when Sales is disabled or quotation endpoint is unavailable,
     * persists status = pending with an explicit trace message for reconciliation.
     *
     * @return array{handoff: SalesHandoff, replayed: bool}
     */
    public function requestHandoff(
        User $actor,
        Opportunity $opportunity,
        string $idempotencyKey,
        ?string $note = null,
    ): array {
        abort_unless(CrmAccess::canCreateHandoff($actor, $opportunity), 403, 'Bạn không có quyền bàn giao cơ hội này sang Sales.');

        return DB::transaction(function () use ($actor, $opportunity, $idempotencyKey, $note): array {
            $customer = $this->resolveActiveCustomer($opportunity->customer_id);

            $businessPayload = [
                'opportunity_id' => $opportunity->id,
                'opportunity_code' => $opportunity->opportunity_code,
                'opportunity_version' => $opportunity->version,
                'customer_id' => $customer->id,
                'customer_code' => $customer->customer_code,
                'customer_name' => $customer->name,
                'title' => $opportunity->title,
                'stage' => $opportunity->stage,
                'expected_value' => (string) $opportunity->expected_value,
                'currency' => $opportunity->currency,
                'note' => trim((string) $note),
            ];

            $payloadHash = $this->idempotency->fingerprint($businessPayload);

            $existing = SalesHandoff::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $replayed = $this->idempotency->resolve(
                $existing,
                $payloadHash,
                fn (SalesHandoff $h): ?string => $h->payload_snapshot['_payload_hash'] ?? null
            );

            if ($replayed !== null) {
                return ['handoff' => $replayed, 'replayed' => true];
            }

            $salesEnabled = $this->isSalesModuleEnabled();
            $statusMessage = $salesEnabled
                ? 'Yêu cầu bàn giao đã ghi nhận ở trạng thái pending chờ phân hệ Sales tiếp nhận và cấp mã báo giá.'
                : 'Phân hệ Sales đang tắt; yêu cầu bàn giao được giữ ở trạng thái pending để đối soát khi Sales hoạt động lại.';

            $snapshot = [...$businessPayload, '_payload_hash' => $payloadHash];

            $handoff = SalesHandoff::create([
                'opportunity_id' => $opportunity->id,
                'customer_id' => $customer->id,
                'idempotency_key' => $idempotencyKey,
                'payload_version' => $opportunity->version,
                'payload_snapshot' => $snapshot,
                'status' => SalesHandoff::STATUS_PENDING,
                'sales_quote_ref' => null,
                'error_message' => $statusMessage,
                'requested_by' => $actor->id,
                'sent_at' => $salesEnabled ? now() : null,
                'confirmed_at' => null,
            ]);

            $this->audit->record(
                entityType: 'crm_sales_handoff',
                entityId: $handoff->id,
                action: 'handoff_requested',
                actor: $actor,
                teamCode: $opportunity->team_code,
                beforeState: null,
                afterState: [
                    'opportunity_id' => $opportunity->id,
                    'customer_id' => $customer->id,
                    'status' => $handoff->status,
                    'sales_enabled' => $salesEnabled,
                ],
                reason: $note ?: $statusMessage,
            );

            return ['handoff' => $handoff, 'replayed' => false];
        });
    }

    private function resolveActiveCustomer(int $customerId): Customer
    {
        $customer = Customer::query()->findOrFail($customerId);
        $hops = 0;
        while ($customer->merged_into_customer_id !== null && $hops < 5) {
            $customer = Customer::query()->findOrFail($customer->merged_into_customer_id);
            $hops++;
        }

        return $customer;
    }

    private function isSalesModuleEnabled(): bool
    {
        foreach ($this->modules->all() as $module) {
            if (($module['code'] ?? '') === 'Sales') {
                return (bool) ($module['enabled'] ?? false);
            }
        }

        return false;
    }
}
