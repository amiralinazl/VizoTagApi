<?php

namespace App\Console\Commands;

use App\Models\Business;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessQueuedSubscriptions extends Command
{
    protected $signature = 'subscriptions:process-queued';
    protected $description = 'فعال‌سازی خودکار پلن‌های رزرو شده پس از انقضای پلن قبلی';

    public function handle(): int
    {
        $now = Carbon::now();

        // پیدا کردن اشتراک‌های فعالی که منقضی شده‌اند
        $expiredSubs = Subscription::where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->get();

        foreach ($expiredSubs as $expiredSub) {
            DB::transaction(function () use ($expiredSub, $now) {
                // ۱. تغییر وضعیت اشتراک قبلی به expired
                $expiredSub->update(['status' => 'expired']);

                // ۲. بررسی وجود اشتراک در صف انتظار برای همین کسب‌وکار
                $nextSub = Subscription::where('business_id', $expiredSub->business_id)
                    ->whereIn('status', ['queued', 'reserved'])
                    ->oldest('id')
                    ->first();

                if ($nextSub) {
                    $durationDays = 30;
                    $nextSub->update([
                        'status'     => 'active',
                        'started_at' => $now,
                        'expires_at' => $now->copy()->addDays($durationDays),
                    ]);

                    // تغییر پلن جاری بیزینس
                    Business::where('id', $expiredSub->business_id)->update([
                        'plan' => $nextSub->plan_id,
                    ]);

                    Log::info("Queued subscription #{$nextSub->id} activated for business #{$expiredSub->business_id}");
                }
            });
        }

        $this->info('بررسی و فعال‌سازی اشتراک‌های رزرو شده با موفقیت انجام شد.');
        return Command::SUCCESS;
    }
}