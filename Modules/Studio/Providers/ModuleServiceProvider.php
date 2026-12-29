<?php

namespace Modules\Studio\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * TEMP WORKAROUND ON GROUP REPO (huy11112345/Lap-trinh-web) ONLY.
 * Upstream Modules/Studio/Providers/ModuleServiceProvider.php currently lacks a class
 * declaration and crashes Laravel boot for all modules.
 * DO NOT PUSH THIS FILE TO THE CLASS REPO (only submit Modules/CRM/ to upstream).
 */
class ModuleServiceProvider extends ServiceProvider
{
}
