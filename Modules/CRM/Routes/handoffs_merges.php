<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\CRM\Http\Controllers\HandoffMergeController;

/*
|--------------------------------------------------------------------------
| CRM Routes — Bàn giao Sales & Hợp nhất hồ sơ (CRM-MF-05)
|--------------------------------------------------------------------------
| Scanner lõi (App\Providers\ModuleServiceProvider) đã bọc ['web', 'module.active:CRM'].
| Nhóm này bổ sung ['auth', 'can:access CRM'] và kiểm tra quyền chi tiết ở Service/Policy.
*/
Route::middleware(['auth', 'can:access CRM'])
    ->prefix('modules/crm')
    ->name('modules.crm.')
    ->group(function (): void {
        Route::get('/handoffs-merges', [HandoffMergeController::class, 'index'])
            ->name('handoffs_merges.index');

        Route::post('/opportunities/{opportunity}/handoff-sales', [HandoffMergeController::class, 'storeHandoff'])
            ->whereNumber('opportunity')
            ->name('opportunities.handoff');

        Route::post('/customers/merge-proposals', [HandoffMergeController::class, 'storeMergeProposal'])
            ->name('merges.store');

        Route::post('/customers/merge-proposals/{proposal}/approve', [HandoffMergeController::class, 'approveMerge'])
            ->whereNumber('proposal')
            ->name('merges.approve');

        Route::post('/customers/merge-proposals/{proposal}/reject', [HandoffMergeController::class, 'rejectMerge'])
            ->whereNumber('proposal')
            ->name('merges.reject');
    });
