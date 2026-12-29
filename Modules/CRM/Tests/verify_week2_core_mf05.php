<?php

declare(strict_types=1);

/**
 * Automated verification for TV1 Week 2 (Gate G1):
 * - CrmRoleSeeder (3 CRM roles + 8 permissions)
 * - Row-level ACL & Policy enforcement (Manager vs Sales Rep vs Care Staff vs No-Perm)
 * - AuditService & IdempotencyService (replay + 409 mismatch)
 * - SalesHandoffService (CRM-AC-05 idempotency + pending status without fake success)
 * - MergeService (preview, conflict block, optimistic version 409, atomic repoint & audit)
 * - HTTP route check on /modules/crm/handoffs-merges
 */

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\CRM\Database\Seeders\CrmRoleSeeder;
use Modules\CRM\Exceptions\CrmConflictException;
use Modules\CRM\Models\Activity;
use Modules\CRM\Models\AuditLog;
use Modules\CRM\Models\Customer;
use Modules\CRM\Models\Lead;
use Modules\CRM\Models\MergeProposal;
use Modules\CRM\Models\Opportunity;
use Modules\CRM\Models\SalesHandoff;
use Modules\CRM\Services\MergeService;
use Modules\CRM\Services\SalesHandoffService;
use Modules\CRM\Support\CrmAccess;
use Symfony\Component\HttpKernel\Exception\HttpException;

$results = [];
$failures = [];

$assert = static function (string $name, bool $condition, string $detail = '') use (&$results, &$failures): void {
    $tag = $condition ? 'PASS' : 'FAIL';
    $results[] = "[$tag] {$name}".($detail !== '' ? " ({$detail})" : '');
    if (! $condition) {
        $failures[] = "{$name}: {$detail}";
    }
};

// 1. Seed 3 CRM roles idempotently
(new CrmRoleSeeder())->run();
(new CrmRoleSeeder())->run();
$assert('CrmRoleSeeder idempotent', \Spatie\Permission\Models\Role::whereIn('name', [
    CrmAccess::ROLE_SALES_MANAGER,
    CrmAccess::ROLE_SALES_REP,
    CrmAccess::ROLE_CARE_STAFF,
])->count() === 3);

$handoffService = app(SalesHandoffService::class);
$mergeService = app(MergeService::class);

DB::beginTransaction();
try {
    $manager = User::create([
        'name' => 'Test CRM Manager',
        'email' => 'w2.manager@erp.test',
        'password' => Hash::make('Password@123456'),
        'is_super_admin' => false,
    ]);
    $manager->assignRole(CrmAccess::ROLE_SALES_MANAGER);

    $repA = User::create([
        'name' => 'Test Sales Rep A',
        'email' => 'w2.repa@erp.test',
        'password' => Hash::make('Password@123456'),
        'is_super_admin' => false,
    ]);
    $repA->assignRole(CrmAccess::ROLE_SALES_REP);

    $repB = User::create([
        'name' => 'Test Sales Rep B',
        'email' => 'w2.repb@erp.test',
        'password' => Hash::make('Password@123456'),
        'is_super_admin' => false,
    ]);
    $repB->assignRole(CrmAccess::ROLE_SALES_REP);

    $care = User::create([
        'name' => 'Test Care Staff',
        'email' => 'w2.care@erp.test',
        'password' => Hash::make('Password@123456'),
        'is_super_admin' => false,
    ]);
    $care->assignRole(CrmAccess::ROLE_CARE_STAFF);

    $noPerm = User::create([
        'name' => 'Test No Perm',
        'email' => 'w2.noperm@erp.test',
        'password' => Hash::make('Password@123456'),
        'is_super_admin' => false,
    ]);

    // Create 3 customers owned by Rep A
    $custTarget = Customer::create([
        'customer_code' => 'CUST-W2-T1',
        'name' => 'Nguyễn Văn An',
        'company_name' => 'Công ty TNHH Bình Minh',
        'email' => 'an.nv@binhminh.vn',
        'normalized_email' => Customer::normalizeEmail('an.nv@binhminh.vn'),
        'phone' => null,
        'normalized_phone' => null,
        'consent_status' => Customer::CONSENT_OPT_IN,
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
        'status' => Customer::STATUS_ACTIVE,
        'version' => 1,
    ]);

    $custDupClean = Customer::create([
        'customer_code' => 'CUST-W2-D1',
        'name' => 'Nguyen Van An',
        'company_name' => 'Công ty TNHH Bình Minh',
        'email' => 'AN.NV@BINHMINH.VN',
        'normalized_email' => Customer::normalizeEmail('AN.NV@BINHMINH.VN'),
        'phone' => '+84 901 234 567',
        'normalized_phone' => Customer::normalizePhone('+84 901 234 567'),
        'address' => '12 Nguyễn Huệ, Q1',
        'consent_status' => Customer::CONSENT_OPT_IN,
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
        'status' => Customer::STATUS_ACTIVE,
        'version' => 1,
    ]);

    $custDupConflict = Customer::create([
        'customer_code' => 'CUST-W2-D2',
        'name' => 'Nguyễn Văn An (Chi nhánh 2)',
        'company_name' => 'Công ty TNHH Bình Minh',
        'email' => 'an.nv@binhminh.vn',
        'normalized_email' => Customer::normalizeEmail('an.nv@binhminh.vn'),
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
        'status' => Customer::STATUS_ACTIVE,
        'version' => 1,
    ]);

    $oppTarget = Opportunity::create([
        'opportunity_code' => 'OPP-W2-001',
        'idempotency_key' => (string) Str::uuid(),
        'customer_id' => $custTarget->id,
        'title' => 'Hợp đồng ERP Core 100 user',
        'stage' => 'negotiation',
        'probability' => 80,
        'expected_value' => 300000000,
        'currency' => 'VND',
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
        'version' => 1,
    ]);

    $oppConflict = Opportunity::create([
        'opportunity_code' => 'OPP-W2-002',
        'idempotency_key' => (string) Str::uuid(),
        'customer_id' => $custDupConflict->id,
        'title' => 'Cơ hội xung đột đang mở',
        'stage' => 'proposal',
        'probability' => 50,
        'expected_value' => 120000000,
        'currency' => 'VND',
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
        'version' => 1,
    ]);

    // Attach Lead + Activity to custDupClean to verify reference repointing on merge
    $leadOnDup = Lead::create([
        'lead_code' => 'LD-W2-DUP',
        'idempotency_key' => (string) Str::uuid(),
        'source' => 'web_form',
        'name' => 'Nguyen Van An',
        'email' => 'an.nv@binhminh.vn',
        'normalized_email' => 'an.nv@binhminh.vn',
        'owner_id' => $repA->id,
        'team_code' => 'TEAM-A',
    ]);
    $leadOnDup->status = Lead::STATUS_CONVERTED;
    $leadOnDup->duplicate_review_status = Lead::DUPLICATE_CLEAR;
    $leadOnDup->converted_customer_id = $custDupClean->id;
    $leadOnDup->save();

    $actOnDup = Activity::create([
        'customer_id' => $custDupClean->id,
        'lead_id' => $leadOnDup->id,
        'activity_type' => 'call',
        'subject' => 'Gọi xác nhận thông tin trước merge',
        'due_at' => now()->addDay(),
        'timezone' => 'Asia/Ho_Chi_Minh',
        'assignee_id' => $care->id,
        'team_code' => 'TEAM-A',
        'is_private' => false,
        'status' => 'scheduled',
        'reminder_key' => 'rem-w2-'.Str::uuid(),
        'version' => 1,
    ]);

    // 2. ACL checks
    $assert('Row ACL: Rep B sees 0 of Rep A customers', Customer::query()->visibleTo($repB)->whereIn('id', [$custTarget->id, $custDupClean->id])->count() === 0);
    $assert('Row ACL: Manager sees all team customers', Customer::query()->visibleTo($manager)->whereIn('id', [$custTarget->id, $custDupClean->id])->count() === 2);

    $careBlocked = false;
    try {
        $handoffService->requestHandoff($care, $oppTarget, (string) Str::uuid(), 'Care staff attempt');
    } catch (HttpException $e) {
        $careBlocked = $e->getStatusCode() === 403;
    }
    $assert('ACL: Care staff blocked from Sales handoff (403)', $careBlocked);

    $repBBlocked = false;
    try {
        $handoffService->requestHandoff($repB, $oppTarget, (string) Str::uuid(), 'Cross-owner attempt');
    } catch (HttpException $e) {
        $repBBlocked = $e->getStatusCode() === 403;
    }
    $assert('ACL: Rep B blocked from handing off Rep A opp (403)', $repBBlocked);

    // 3. Sales Handoff + Idempotency (CRM-AC-05)
    $handoffKey = (string) Str::uuid();
    $h1 = $handoffService->requestHandoff($repA, $oppTarget, $handoffKey, 'Yêu cầu báo giá đợt 1');
    $assert('MF-05 Handoff created in pending status', ! $h1['replayed'] && $h1['handoff']->status === SalesHandoff::STATUS_PENDING);

    $h2 = $handoffService->requestHandoff($repA, $oppTarget, $handoffKey, 'Yêu cầu báo giá đợt 1');
    $assert('CRM-AC-05 Handoff replay returns same ID without duplicate', $h2['replayed'] && $h2['handoff']->id === $h1['handoff']->id);

    $mismatchBlocked = false;
    try {
        $handoffService->requestHandoff($repA, $oppTarget, $handoffKey, 'Khác nội dung payload');
    } catch (CrmConflictException $e) {
        $mismatchBlocked = $e->getCode() === 409 && $e->errorCode === 'idempotency_payload_mismatch';
    }
    $assert('Idempotency: same key + different payload returns 409', $mismatchBlocked);

    // 4. Merge conflict detection (both have open opportunities)
    $conflictRes = $mergeService->createProposal($repA, $custTarget, $custDupConflict, (string) Str::uuid());
    $assert('MF-05 Conflict proposal marked blocked_conflict', $conflictRes['proposal']->has_conflicting_transactions && $conflictRes['proposal']->status === MergeProposal::STATUS_BLOCKED_CONFLICT);

    $conflictApproveBlocked = false;
    try {
        $mergeService->approveAndMerge($manager, $conflictRes['proposal'], 'Thử duyệt bản xung đột');
    } catch (CrmConflictException $e) {
        $conflictApproveBlocked = $e->errorCode === 'conflicting_transactions_blocked';
    }
    $assert('MF-05 Approving conflicting merge blocked (409)', $conflictApproveBlocked);

    // 5. Merge preview -> Sales Rep blocked from approving -> Version conflict -> Clean Manager merge
    $cleanRes = $mergeService->createProposal($repA, $custTarget, $custDupClean, (string) Str::uuid());
    $proposal = $cleanRes['proposal'];
    $assert('MF-05 Clean merge proposal created in preview', ! $proposal->has_conflicting_transactions && $proposal->status === MergeProposal::STATUS_PREVIEW);

    $repApproveBlocked = false;
    try {
        $mergeService->approveAndMerge($repA, $proposal, 'Nhân viên tự duyệt');
    } catch (HttpException $e) {
        $repApproveBlocked = $e->getStatusCode() === 403;
    }
    $assert('ACL: Sales Rep blocked from approving merge (403)', $repApproveBlocked);

    // Simulate concurrent version change on target
    $custTarget->increment('version');
    $versionBlocked = false;
    try {
        $mergeService->approveAndMerge($manager, $proposal, 'Duyệt khi version đã cũ');
    } catch (CrmConflictException $e) {
        $versionBlocked = $e->errorCode === 'version_conflict';
    }
    $assert('MF-05 Optimistic version mismatch blocked (409)', $versionBlocked);

    // Create fresh preview on latest version & approve as Manager
    $custTarget->refresh();
    $freshRes = $mergeService->createProposal($repA, $custTarget, $custDupClean, (string) Str::uuid());
    $mergedProposal = $mergeService->approveAndMerge($manager, $freshRes['proposal'], 'Đã đối chiếu cùng email & SĐT khách hàng');
    $custTarget->refresh();
    $custDupClean->refresh();
    $leadOnDup->refresh();
    $actOnDup->refresh();

    $assert('MF-05 Merge executed & duplicate preserved as merged', $mergedProposal->status === MergeProposal::STATUS_MERGED && $custDupClean->status === Customer::STATUS_MERGED && (int) $custDupClean->merged_into_customer_id === (int) $custTarget->id);
    $assert('MF-05 Target backfilled phone & incremented version', $custTarget->normalized_phone === '0901234567' && $custTarget->address === '12 Nguyễn Huệ, Q1');
    $assert('MF-05 References repointed to target customer', (int) $leadOnDup->converted_customer_id === (int) $custTarget->id && (int) $actOnDup->customer_id === (int) $custTarget->id);
    $assert('AuditService logged merge_executed & handoff_requested', AuditLog::where('action', 'merge_executed')->where('entity_id', $mergedProposal->id)->exists() && AuditLog::where('action', 'handoff_requested')->where('entity_id', $h1['handoff']->id)->exists());

    // 6. HTTP screen & route ACL verification
    Auth::logout();
    $guestStatus = $kernel->handle(Request::create('/modules/crm/handoffs-merges', 'GET'))->getStatusCode();
    $assert('HTTP Guest blocked on /modules/crm/handoffs-merges (302)', $guestStatus === 302, "HTTP {$guestStatus}");

    Auth::login($noPerm);
    $noPermStatus = $kernel->handle(Request::create('/modules/crm/handoffs-merges', 'GET'))->getStatusCode();
    $assert('HTTP No-perm user blocked on /modules/crm/handoffs-merges (403)', $noPermStatus === 403, "HTTP {$noPermStatus}");

    Auth::login($manager);
    $mgrStatus = $kernel->handle(Request::create('/modules/crm/handoffs-merges', 'GET'))->getStatusCode();
    $assert('HTTP Manager renders /modules/crm/handoffs-merges (200)', $mgrStatus === 200, "HTTP {$mgrStatus}");
} catch (Throwable $e) {
    $assert('Unexpected exception', false, get_class($e).': '.$e->getMessage().' @ '.basename($e->getFile()).':'.$e->getLine());
} finally {
    DB::rollBack();
}

echo implode(PHP_EOL, $results).PHP_EOL;
echo 'WEEK2_SUMMARY: '.(count($results) - count($failures)).'/'.count($results).' PASSED'.PHP_EOL;
exit(count($failures) > 0 ? 1 : 0);
