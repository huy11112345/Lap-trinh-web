@extends('layout')

@section('title', 'CRM Bàn giao Sales & Hợp nhất hồ sơ (MF-05) | ERP Core')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('modules.crm.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-500">
                &larr; Phân hệ CRM
            </a>
            <h1 class="mt-1 text-2xl font-bold text-slate-900">Bàn giao Sales &amp; Hợp nhất hồ sơ (CRM-MF-05)</h1>
            <p class="mt-1 text-sm text-slate-600">
                Bàn giao cơ hội sang báo giá có khóa chống trùng (<code>idempotency_key</code>) và đối chiếu/preview trước khi duyệt hợp nhất hồ sơ khách hàng.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('modules.crm.leads.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Lead (MF-01)</a>
            <a href="{{ route('modules.crm.opportunities.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Pipeline (MF-03)</a>
            <a href="{{ route('modules.crm.activities.index') }}" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Hoạt động (MF-04)</a>
            <span class="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white">Bàn giao &amp; Hợp nhất (MF-05)</span>
        </div>
    </div>

    @if (session('status'))
        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
            {{ session('status') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
            <p class="font-semibold">Không thể thực hiện thao tác:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        <strong>Nguyên tắc an toàn (CRM-AC-05 / CRM-RQ-CORE-05):</strong>
        Gửi lại bàn giao cùng <code>idempotency_key</code> không tạo báo giá trùng; khi Sales tắt/chưa kết nối giữ trạng thái <code>pending</code>.
        Hợp nhất hồ sơ bắt buộc có bản <code>preview</code>, kiểm tra <code>version</code> và duyệt bởi Quản lý kinh doanh — tuyệt đối không xóa bản gốc cũ.
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Section 1: Sales Handoff --}}
        <section class="rounded-xl border bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-900">1. Bàn giao cơ hội sang Sales</h2>
            <p class="mt-1 text-xs text-slate-500">Chọn cơ hội trong phạm vi quyền để tạo yêu cầu bàn giao báo giá (<code>crm_sales_handoffs</code>).</p>

            @if ($opportunities->isEmpty())
                <p class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">Chưa có cơ hội nào trong phạm vi hiển thị.</p>
            @else
                <div class="mt-4 space-y-3">
                    @foreach ($opportunities as $opp)
                        <form method="post" action="{{ route('modules.crm.opportunities.handoff', ['opportunity' => $opp->id]) }}"
                              class="rounded-lg border border-slate-200 p-3">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ $handoffIdempotencyKey }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-slate-900">{{ $opp->opportunity_code }} — {{ $opp->title }}</p>
                                    <p class="text-xs text-slate-500">
                                        Giai đoạn: <strong>{{ $opp->stage }}</strong> · Giá trị dự kiến: {{ number_format((float) $opp->expected_value) }} {{ $opp->currency }} · v{{ $opp->version }}
                                    </p>
                                </div>
                                <button type="submit" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-700">
                                    Gửi bàn giao Sales
                                </button>
                            </div>
                            <input type="text" name="note" placeholder="Ghi chú nhu cầu báo giá (tùy chọn)"
                                   class="mt-2 w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                        </form>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Section 2: Merge Proposal Preview --}}
        <section class="rounded-xl border bg-white p-5 shadow-sm">
            <h2 class="text-lg font-semibold text-slate-900">2. Tạo bản Preview Hợp nhất hồ sơ</h2>
            <p class="mt-1 text-xs text-slate-500">Chọn khách hàng giữ lại (đích) và khách hàng nghi trùng để đối chiếu trước khi duyệt.</p>

            @if ($activeCustomers->count() < 2)
                <p class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">Cần tối thiểu 2 hồ sơ khách hàng đang hoạt động (active) để tạo bản preview hợp nhất.</p>
            @else
                <form method="post" action="{{ route('modules.crm.merges.store') }}" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $mergeIdempotencyKey }}">
                    <div>
                        <label class="block text-xs font-medium text-slate-700" for="target_customer_id">Khách hàng gốc giữ lại (Target) *</label>
                        <select id="target_customer_id" name="target_customer_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @foreach ($activeCustomers as $c)
                                <option value="{{ $c->id }}">{{ $c->customer_code }} — {{ $c->name }} ({{ $c->email ?: $c->phone ?: 'chưa có liên hệ' }}) [v{{ $c->version }}]</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700" for="duplicate_customer_id">Khách hàng nghi trùng (Duplicate) *</label>
                        <select id="duplicate_customer_id" name="duplicate_customer_id" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            @foreach ($activeCustomers as $c)
                                <option value="{{ $c->id }}" @if ($loop->index === 1) selected @endif>{{ $c->customer_code }} — {{ $c->name }} ({{ $c->email ?: $c->phone ?: 'chưa có liên hệ' }}) [v{{ $c->version }}]</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700" for="evidence_note">Bằng chứng đối chiếu</label>
                        <input id="evidence_note" name="evidence_note" type="text" placeholder="Ví dụ: Cùng email công ty và cùng người liên hệ"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
                        Tạo bản Preview hợp nhất
                    </button>
                </form>
            @endif
        </section>
    </div>

    {{-- Section 3: Handoff History --}}
    <section class="mt-6 rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Lịch sử bàn giao báo giá sang Sales ({{ $handoffs->count() }})</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">ID</th>
                        <th class="px-3 py-2">Cơ hội / Khách hàng</th>
                        <th class="px-3 py-2">Trạng thái</th>
                        <th class="px-3 py-2">Mã báo giá</th>
                        <th class="px-3 py-2">Ghi chú đối soát</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($handoffs as $h)
                        <tr>
                            <td class="px-3 py-2 font-mono text-xs">#{{ $h->id }}</td>
                            <td class="px-3 py-2">
                                <div class="font-medium text-slate-900">{{ $h->opportunity?->opportunity_code ?? ('OPP#'.$h->opportunity_id) }}</div>
                                <div class="text-xs text-slate-500">{{ $h->customer?->customer_code }} — {{ $h->customer?->name }}</div>
                            </td>
                            <td class="px-3 py-2">
                                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">{{ $h->status }}</span>
                            </td>
                            <td class="px-3 py-2 font-mono text-xs">{{ $h->sales_quote_ref ?? 'Chờ Sales cấp' }}</td>
                            <td class="px-3 py-2 text-xs text-slate-600">{{ $h->error_message }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-4 text-center text-slate-500">Chưa có yêu cầu bàn giao nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Section 4: Merge Proposals --}}
    <section class="mt-6 rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Danh sách đề xuất &amp; duyệt hợp nhất hồ sơ ({{ $proposals->count() }})</h2>
        <div class="mt-3 space-y-4">
            @forelse ($proposals as $p)
                <div class="rounded-lg border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <span class="font-mono text-xs text-slate-500">Proposal #{{ $p->id }}</span>
                            <h3 class="text-sm font-semibold text-slate-900">
                                Giữ lại: {{ $p->targetCustomer?->customer_code }} ({{ $p->targetCustomer?->name }})
                                &larr; Gộp từ: {{ $p->duplicateCustomer?->customer_code }} ({{ $p->duplicateCustomer?->name }})
                            </h3>
                            <p class="mt-1 text-xs text-slate-500">
                                Phiên bản chốt preview: Target v{{ $p->target_version_snapshot }} · Duplicate v{{ $p->duplicate_version_snapshot }}
                                · Tham chiếu chuyển tiếp: {{ json_encode($p->preview_snapshot['references_to_repoint'] ?? []) }}
                            </p>
                        </div>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold
                            @if ($p->status === 'merged') bg-emerald-100 text-emerald-800
                            @elseif ($p->status === 'blocked_conflict') bg-rose-100 text-rose-800
                            @elseif ($p->status === 'rejected') bg-slate-200 text-slate-700
                            @else bg-sky-100 text-sky-800 @endif">
                            {{ $p->status }}
                        </span>
                    </div>

                    @if ($p->has_conflicting_transactions)
                        <p class="mt-2 rounded bg-rose-50 px-3 py-1.5 text-xs text-rose-800">
                            Cảnh báo: Hai hồ sơ có giao dịch/cơ hội xung đột đang mở — hệ thống chặn hợp nhất tự động.
                        </p>
                    @endif

                    @if (in_array($p->status, ['preview', 'blocked_conflict'], true) && $canApproveMerge)
                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @if (! $p->has_conflicting_transactions)
                                <form method="post" action="{{ route('modules.crm.merges.approve', ['proposal' => $p->id]) }}" class="flex gap-2">
                                    @csrf
                                    <input type="text" name="review_reason" required minlength="5" placeholder="Lý do duyệt hợp nhất..."
                                           class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                    <button type="submit" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">Duyệt &amp; Gộp</button>
                                </form>
                            @endif
                            <form method="post" action="{{ route('modules.crm.merges.reject', ['proposal' => $p->id]) }}" class="flex gap-2">
                                @csrf
                                <input type="text" name="review_reason" required minlength="5" placeholder="Lý do từ chối..."
                                       class="flex-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs">
                                <button type="submit" class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-rose-700">Từ chối</button>
                            </form>
                        </div>
                    @elseif ($p->review_reason)
                        <p class="mt-2 text-xs text-slate-600">
                            <strong>Kết quả duyệt:</strong> {{ $p->review_reason }} ({{ $p->reviewer?->name ?? 'N/A' }})
                        </p>
                    @endif
                </div>
            @empty
                <p class="text-sm text-slate-500">Chưa có đề xuất hợp nhất nào.</p>
            @endforelse
        </div>
    </section>

    {{-- Section 5: Audit Logs --}}
    <section class="mt-6 rounded-xl border bg-white p-5 shadow-sm">
        <h2 class="text-lg font-semibold text-slate-900">Nhật ký Audit MF-05 gần nhất ({{ $auditLogs->count() }})</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-left font-semibold uppercase text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Thời gian</th>
                        <th class="px-3 py-2">Hành động</th>
                        <th class="px-3 py-2">Đối tượng</th>
                        <th class="px-3 py-2">Người thao tác</th>
                        <th class="px-3 py-2">Lý do</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($auditLogs as $log)
                        <tr>
                            <td class="px-3 py-2 font-mono">{{ $log->created_at }}</td>
                            <td class="px-3 py-2 font-semibold text-slate-800">{{ $log->action }}</td>
                            <td class="px-3 py-2 font-mono">{{ $log->entity_type }}#{{ $log->entity_id }}</td>
                            <td class="px-3 py-2">{{ $log->actor?->name ?? ('User#'.$log->actor_id) }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $log->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-4 text-center text-slate-500">Chưa có bản ghi audit MF-05 nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
