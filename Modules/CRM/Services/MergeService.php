<?php

declare(strict_types=1);

namespace Modules\CRM\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\CRM\Exceptions\CrmConflictException;
use Modules\CRM\Models\Activity;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\MergeProposal;
use Modules\CRM\Models\Opportunity;
use Modules\CRM\Models\SalesHandoff;
use Modules\CRM\Support\CrmAccess;

class MergeService
{
    public function __construct(
        private readonly IdempotencyService $idempotency,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Create a preview proposal before any merge can happen (CRM-MF-05 / CRM-RQ-CORE-05).
     * Never deletes or modifies customer records in this step.
     *
     * @return array{proposal: MergeProposal, replayed: bool}
     */
    public function createProposal(
        User $actor,
        Customer $target,
        Customer $duplicate,
        string $idempotencyKey,
        ?array $evidenceSummary = null,
    ): array {
        abort_unless(CrmAccess::canProposeMerge($actor, $target, $duplicate), 403, 'Bạn không có quyền đề xuất hợp nhất hai hồ sơ này.');

        if ($target->id === $duplicate->id) {
            throw new CrmConflictException('Không thể hợp nhất một hồ sơ khách hàng với chính nó.', 'self_merge_not_allowed');
        }

        if ($target->status !== Customer::STATUS_ACTIVE || $duplicate->status !== Customer::STATUS_ACTIVE) {
            throw new CrmConflictException('Chỉ được đề xuất hợp nhất giữa hai hồ sơ khách hàng đang hoạt động (active).', 'customer_not_active');
        }

        return DB::transaction(function () use ($actor, $target, $duplicate, $idempotencyKey, $evidenceSummary): array {
            $payloadCore = [
                'target_customer_id' => $target->id,
                'duplicate_customer_id' => $duplicate->id,
                'target_version' => $target->version,
                'duplicate_version' => $duplicate->version,
            ];
            $payloadHash = $this->idempotency->fingerprint($payloadCore);

            $existing = MergeProposal::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            $replayed = $this->idempotency->resolve(
                $existing,
                $payloadHash,
                fn (MergeProposal $p): ?string => $p->preview_snapshot['_payload_hash'] ?? null
            );

            if ($replayed !== null) {
                return ['proposal' => $replayed, 'replayed' => true];
            }

            $targetOpenOpps = Opportunity::query()
                ->where('customer_id', $target->id)
                ->whereNotIn('stage', ['lost'])
                ->count();
            $dupOpenOpps = Opportunity::query()
                ->where('customer_id', $duplicate->id)
                ->whereNotIn('stage', ['lost'])
                ->count();

            $targetActiveHandoffs = SalesHandoff::query()
                ->where('customer_id', $target->id)
                ->whereIn('status', [SalesHandoff::STATUS_PENDING, SalesHandoff::STATUS_SENT, SalesHandoff::STATUS_CONFIRMED])
                ->count();
            $dupActiveHandoffs = SalesHandoff::query()
                ->where('customer_id', $duplicate->id)
                ->whereIn('status', [SalesHandoff::STATUS_PENDING, SalesHandoff::STATUS_SENT, SalesHandoff::STATUS_CONFIRMED])
                ->count();

            $hasConflict = ($targetOpenOpps > 0 && $dupOpenOpps > 0)
                || ($targetActiveHandoffs > 0 && $dupActiveHandoffs > 0);

            $sameEmail = $target->normalized_email !== null && $target->normalized_email === $duplicate->normalized_email;
            $samePhone = $target->normalized_phone !== null && $target->normalized_phone === $duplicate->normalized_phone;
            $sameCompanyOnly = ! $sameEmail && ! $samePhone
                && $target->company_name !== null
                && mb_strtolower(trim($target->company_name)) === mb_strtolower(trim((string) $duplicate->company_name));

            $referencesToRepoint = [
                'leads' => Lead::query()->where('converted_customer_id', $duplicate->id)->count(),
                'opportunities' => Opportunity::query()->where('customer_id', $duplicate->id)->count(),
                'activities' => Activity::query()->where('customer_id', $duplicate->id)->count(),
                'sales_handoffs' => SalesHandoff::query()->where('customer_id', $duplicate->id)->count(),
            ];

            $previewSnapshot = [
                '_payload_hash' => $payloadHash,
                'target' => $target->only(['id', 'customer_code', 'name', 'company_name', 'email', 'phone', 'address', 'version']),
                'duplicate' => $duplicate->only(['id', 'customer_code', 'name', 'company_name', 'email', 'phone', 'address', 'version']),
                'references_to_repoint' => $referencesToRepoint,
                'conflict_details' => [
                    'target_active_opportunities' => $targetOpenOpps,
                    'duplicate_active_opportunities' => $dupOpenOpps,
                    'target_active_handoffs' => $targetActiveHandoffs,
                    'duplicate_active_handoffs' => $dupActiveHandoffs,
                ],
                'company_only_warning' => $sameCompanyOnly,
            ];

            $proposal = MergeProposal::create([
                'target_customer_id' => $target->id,
                'duplicate_customer_id' => $duplicate->id,
                'idempotency_key' => $idempotencyKey,
                'status' => $hasConflict ? MergeProposal::STATUS_BLOCKED_CONFLICT : MergeProposal::STATUS_PREVIEW,
                'has_conflicting_transactions' => $hasConflict,
                'preview_snapshot' => $previewSnapshot,
                'evidence_summary' => $evidenceSummary ?? [
                    'same_email' => $sameEmail,
                    'same_phone' => $samePhone,
                    'same_company_only' => $sameCompanyOnly,
                ],
                'proposed_by' => $actor->id,
                'target_version_snapshot' => $target->version,
                'duplicate_version_snapshot' => $duplicate->version,
            ]);

            $this->audit->record(
                entityType: 'crm_merge_proposal',
                entityId: $proposal->id,
                action: 'merge_proposed',
                actor: $actor,
                teamCode: $target->team_code,
                beforeState: null,
                afterState: [
                    'target_customer_id' => $target->id,
                    'duplicate_customer_id' => $duplicate->id,
                    'status' => $proposal->status,
                    'has_conflicting_transactions' => $hasConflict,
                    'company_only_warning' => $sameCompanyOnly,
                ],
                reason: $hasConflict
                    ? 'Tạo bản preview hợp nhất (phát hiện giao dịch xung đột — chặn gộp tự động).'
                    : 'Tạo bản preview hợp nhất hồ sơ chờ duyệt.',
            );

            return ['proposal' => $proposal, 'replayed' => false];
        });
    }

    /**
     * Approve and execute customer merge inside a single atomic transaction:
     * - Only Sales Manager / Super Admin (crm.merges.approve) may approve.
     * - Checks optimistic version on both target & duplicate customers.
     * - Repoints leads, opportunities, activities, and sales handoffs to target_customer_id.
     * - Preserves duplicate customer as status='merged' + merged_into_customer_id=target->id (never deletes).
     */
    public function approveAndMerge(User $reviewer, MergeProposal $proposal, string $reason): MergeProposal
    {
        abort_unless(CrmAccess::canApproveMerge($reviewer), 403, 'Chỉ Quản lý kinh doanh hoặc Super Admin được duyệt hợp nhất hồ sơ.');

        return DB::transaction(function () use ($reviewer, $proposal, $reason): MergeProposal {
            $lockedProposal = MergeProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedProposal->status, [MergeProposal::STATUS_PREVIEW, MergeProposal::STATUS_BLOCKED_CONFLICT], true)) {
                throw new CrmConflictException('Đề xuất hợp nhất này đã được xử lý trước đó.', 'proposal_already_processed');
            }

            if ($lockedProposal->has_conflicting_transactions) {
                throw new CrmConflictException(
                    'Hai hồ sơ có giao dịch/cơ hội xung đột đang mở; không được phép hợp nhất tự động.',
                    'conflicting_transactions_blocked'
                );
            }

            // Lock both customers in deterministic ID order to prevent deadlocks.
            $ids = [$lockedProposal->target_customer_id, $lockedProposal->duplicate_customer_id];
            sort($ids);
            $customers = Customer::query()->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

            /** @var Customer $target */
            $target = $customers->get($lockedProposal->target_customer_id);
            /** @var Customer $duplicate */
            $duplicate = $customers->get($lockedProposal->duplicate_customer_id);

            if (! $target || ! $duplicate) {
                throw new CrmConflictException('Không tìm thấy hồ sơ khách hàng nguồn hoặc đích.', 'customer_missing');
            }

            if ($target->status !== Customer::STATUS_ACTIVE || $duplicate->status !== Customer::STATUS_ACTIVE) {
                throw new CrmConflictException('Một trong hai hồ sơ đã bị hợp nhất hoặc lưu trữ.', 'customer_already_merged');
            }

            if (
                (int) $target->version !== (int) $lockedProposal->target_version_snapshot
                || (int) $duplicate->version !== (int) $lockedProposal->duplicate_version_snapshot
            ) {
                throw new CrmConflictException(
                    'Phiên bản hồ sơ đã thay đổi sau khi tạo bản preview; vui lòng tạo lại preview mới.',
                    'version_conflict'
                );
            }

            $beforeTarget = $target->only(['name', 'company_name', 'email', 'phone', 'address', 'status', 'version']);
            $beforeDup = $duplicate->only(['name', 'company_name', 'email', 'phone', 'address', 'status', 'merged_into_customer_id', 'version']);

            // Backfill only missing fields on target from duplicate.
            foreach (['company_name', 'email', 'normalized_email', 'phone', 'normalized_phone', 'address'] as $field) {
                if (($target->{$field} === null || $target->{$field} === '') && $duplicate->{$field} !== null && $duplicate->{$field} !== '') {
                    $target->{$field} = $duplicate->{$field};
                }
            }
            $target->version = (int) $target->version + 1;
            $target->save();

            // Repoint all related records to target customer (preserve full history).
            $repointedLeads = Lead::query()->where('converted_customer_id', $duplicate->id)->update(['converted_customer_id' => $target->id]);
            $repointedOpps = Opportunity::query()->where('customer_id', $duplicate->id)->update(['customer_id' => $target->id]);
            $repointedActs = Activity::query()->where('customer_id', $duplicate->id)->update(['customer_id' => $target->id]);
            $repointedHandoffs = SalesHandoff::query()->where('customer_id', $duplicate->id)->update(['customer_id' => $target->id]);

            // Never delete duplicate row; mark as merged with pointer to target.
            $duplicate->status = Customer::STATUS_MERGED;
            $duplicate->merged_into_customer_id = $target->id;
            $duplicate->version = (int) $duplicate->version + 1;
            $duplicate->save();

            $lockedProposal->status = MergeProposal::STATUS_MERGED;
            $lockedProposal->reviewed_by = $reviewer->id;
            $lockedProposal->review_reason = $reason;
            $lockedProposal->reviewed_at = now();
            $lockedProposal->merged_at = now();
            $lockedProposal->save();

            $this->audit->record(
                entityType: 'crm_merge_proposal',
                entityId: $lockedProposal->id,
                action: 'merge_executed',
                actor: $reviewer,
                teamCode: $target->team_code,
                beforeState: ['target' => $beforeTarget, 'duplicate' => $beforeDup],
                afterState: [
                    'target_id' => $target->id,
                    'target_version' => $target->version,
                    'duplicate_id' => $duplicate->id,
                    'duplicate_status' => $duplicate->status,
                    'merged_into_customer_id' => $duplicate->merged_into_customer_id,
                    'repointed' => [
                        'leads' => $repointedLeads,
                        'opportunities' => $repointedOpps,
                        'activities' => $repointedActs,
                        'sales_handoffs' => $repointedHandoffs,
                    ],
                ],
                reason: $reason,
            );

            return $lockedProposal;
        });
    }

    public function rejectProposal(User $reviewer, MergeProposal $proposal, string $reason): MergeProposal
    {
        abort_unless(CrmAccess::canApproveMerge($reviewer), 403, 'Chỉ Quản lý kinh doanh hoặc Super Admin được từ chối đề xuất hợp nhất.');

        return DB::transaction(function () use ($reviewer, $proposal, $reason): MergeProposal {
            $locked = MergeProposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [MergeProposal::STATUS_PREVIEW, MergeProposal::STATUS_BLOCKED_CONFLICT], true)) {
                throw new CrmConflictException('Đề xuất hợp nhất này đã được xử lý trước đó.', 'proposal_already_processed');
            }

            $oldStatus = $locked->status;
            $locked->status = MergeProposal::STATUS_REJECTED;
            $locked->reviewed_by = $reviewer->id;
            $locked->review_reason = $reason;
            $locked->reviewed_at = now();
            $locked->save();

            $this->audit->record(
                entityType: 'crm_merge_proposal',
                entityId: $locked->id,
                action: 'merge_rejected',
                actor: $reviewer,
                teamCode: $locked->targetCustomer?->team_code,
                beforeState: ['status' => $oldStatus],
                afterState: ['status' => $locked->status],
                reason: $reason,
            );

            return $locked;
        });
    }
}
