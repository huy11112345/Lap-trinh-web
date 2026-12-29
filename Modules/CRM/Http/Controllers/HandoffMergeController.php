<?php

declare(strict_types=1);

namespace Modules\CRM\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\CRM\Exceptions\CrmConflictException;
use Modules\CRM\Http\Requests\ReviewMergeProposalRequest;
use Modules\CRM\Http\Requests\StoreMergeProposalRequest;
use Modules\CRM\Http\Requests\StoreSalesHandoffRequest;
use Modules\CRM\Models\AuditLog;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\MergeProposal;
use Modules\CRM\Models\Opportunity;
use Modules\CRM\Models\SalesHandoff;
use Modules\CRM\Services\MergeService;
use Modules\CRM\Services\SalesHandoffService;
use Modules\CRM\Support\CrmAccess;

class HandoffMergeController extends Controller
{
    public function __construct(
        private readonly SalesHandoffService $handoffService,
        private readonly MergeService $mergeService,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $customers = Customer::query()
            ->visibleTo($user)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $opportunities = CrmAccess::scopeVisible(Opportunity::query(), $user, 'owner_id')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $handoffs = SalesHandoff::query()
            ->visibleTo($user)
            ->with(['opportunity', 'customer', 'requester'])
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $proposals = MergeProposal::query()
            ->visibleTo($user)
            ->with(['targetCustomer', 'duplicateCustomer', 'proposer', 'reviewer'])
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $auditLogs = AuditLog::query()
            ->whereIn('entity_type', ['crm_sales_handoff', 'crm_merge_proposal'])
            ->when(! CrmAccess::isManager($user), fn ($q) => $q->where('actor_id', $user->id))
            ->with('actor')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('crm::handoffs_merges.index', [
            'customers' => $customers,
            'activeCustomers' => $customers->where('status', Customer::STATUS_ACTIVE)->values(),
            'opportunities' => $opportunities,
            'handoffs' => $handoffs,
            'proposals' => $proposals,
            'auditLogs' => $auditLogs,
            'canApproveMerge' => CrmAccess::canApproveMerge($user),
            'handoffIdempotencyKey' => (string) Str::uuid(),
            'mergeIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function storeHandoff(StoreSalesHandoffRequest $request, int $opportunity): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $opp = CrmAccess::scopeVisible(Opportunity::query(), $user, 'owner_id')->findOrFail($opportunity);
        $validated = $request->validated();

        try {
            $result = $this->handoffService->requestHandoff(
                actor: $user,
                opportunity: $opp,
                idempotencyKey: $validated['idempotency_key'],
                note: $validated['note'] ?? null,
            );
        } catch (CrmConflictException $e) {
            return $this->conflictResponse($request, $e);
        }

        $msg = $result['replayed']
            ? 'Yêu cầu bàn giao trùng khóa idempotency đã trả về bản ghi hiện có (không tạo trùng).'
            : 'Đã ghi nhận yêu cầu bàn giao sang Sales ở trạng thái pending (mã #'.$result['handoff']->id.').';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $result['handoff']->status,
                'replayed' => $result['replayed'],
                'handoff_id' => $result['handoff']->id,
                'message' => $msg,
            ], $result['replayed'] ? 200 : 201);
        }

        return back()->with('status', $msg);
    }

    public function storeMergeProposal(StoreMergeProposalRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $target = Customer::query()->visibleTo($user)->findOrFail((int) $validated['target_customer_id']);
        $duplicate = Customer::query()->visibleTo($user)->findOrFail((int) $validated['duplicate_customer_id']);

        try {
            $result = $this->mergeService->createProposal(
                actor: $user,
                target: $target,
                duplicate: $duplicate,
                idempotencyKey: $validated['idempotency_key'],
                evidenceSummary: ! empty($validated['evidence_note']) ? ['note' => $validated['evidence_note']] : null,
            );
        } catch (CrmConflictException $e) {
            return $this->conflictResponse($request, $e);
        }

        $proposal = $result['proposal'];
        $msg = $result['replayed']
            ? 'Đề xuất hợp nhất trùng khóa idempotency đã trả về bản preview hiện có.'
            : ($proposal->has_conflicting_transactions
                ? 'Đã tạo preview #'.$proposal->id.' (CẢNH BÁO: có giao dịch xung đột — chặn hợp nhất tự động).'
                : 'Đã tạo bản preview hợp nhất #'.$proposal->id.' chờ Quản lý kinh doanh duyệt.');

        if ($request->expectsJson()) {
            return response()->json([
                'proposal_id' => $proposal->id,
                'status' => $proposal->status,
                'has_conflicting_transactions' => $proposal->has_conflicting_transactions,
                'replayed' => $result['replayed'],
                'preview_snapshot' => $proposal->preview_snapshot,
                'message' => $msg,
            ], $result['replayed'] ? 200 : 201);
        }

        return back()->with('status', $msg);
    }

    public function approveMerge(ReviewMergeProposalRequest $request, int $proposal): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $mergeProposal = MergeProposal::query()->findOrFail($proposal);

        try {
            $merged = $this->mergeService->approveAndMerge($user, $mergeProposal, $request->validated()['review_reason']);
        } catch (CrmConflictException $e) {
            return $this->conflictResponse($request, $e);
        }

        $msg = 'Đã duyệt & hợp nhất thành công đề xuất #'.$merged->id.' (toàn bộ tham chiếu đã chuyển sang khách hàng đích, bản cũ giữ ở trạng thái merged).';

        if ($request->expectsJson()) {
            return response()->json([
                'proposal_id' => $merged->id,
                'status' => $merged->status,
                'message' => $msg,
            ]);
        }

        return back()->with('status', $msg);
    }

    public function rejectMerge(ReviewMergeProposalRequest $request, int $proposal): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $mergeProposal = MergeProposal::query()->findOrFail($proposal);

        try {
            $rejected = $this->mergeService->rejectProposal($user, $mergeProposal, $request->validated()['review_reason']);
        } catch (CrmConflictException $e) {
            return $this->conflictResponse($request, $e);
        }

        $msg = 'Đã từ chối đề xuất hợp nhất #'.$rejected->id.' và lưu lý do vào audit log.';

        if ($request->expectsJson()) {
            return response()->json([
                'proposal_id' => $rejected->id,
                'status' => $rejected->status,
                'message' => $msg,
            ]);
        }

        return back()->with('status', $msg);
    }

    private function conflictResponse(Request $request, CrmConflictException $e): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'error_code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], 409);
        }

        return back()->withErrors(['conflict' => $e->getMessage()]);
    }
}
