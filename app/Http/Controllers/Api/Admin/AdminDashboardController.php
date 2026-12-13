<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PhysicalTag;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminDashboardController extends Controller
{
    /**
     * ۱. ورود به پنل ادمین
     * POST /api/admin/login
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'username' => 'nullable|string',
            'phone'    => 'nullable|string',
            'password' => 'required|string',
        ]);

        $loginInput = $request->input('username') ?? $request->input('phone');

        if (!$loginInput) {
            return response()->json([
                'success' => false,
                'message' => 'نام کاربری یا شماره موبایل الزامی است.',
            ], 422);
        }

        $user = User::where(function ($query) use ($loginInput) {
            $query->where('phone', $loginInput)
                ->orWhere('name', $loginInput);
        })->first();

        if (!$user || !Hash::check($request->input('password'), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'نام کاربری یا رمز عبور اشتباه است.',
            ], 401);
        }

        if ($user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'دسترسی غیرمجاز: حساب کاربری شما سطح مدیر کل ندارد.',
            ], 403);
        }

        $token = $user->createToken('admin-token', ['admin'])->plainTextToken;

        return response()->json([
            'success' => true,
            'token'   => $token,
            'admin'   => [
                'id'    => $user->id,
                'name'  => $user->name,
                'role'  => $user->role,
            ],
        ], 200);
    }

    /**
     * ۲. لیست کاربران و کسب‌وکارها به همراه tag_code
     * GET /api/admin/businesses
     */
    public function getBusinesses(Request $request): JsonResponse
    {
        $businesses = Business::with('user')
            ->latest('id')
            ->get()
            ->map(function ($biz) {
                return [
                    'id'          => $biz->id,
                    'user_id'     => $biz->user_id,
                    'name'        => $biz->name ?? $biz->display_name,
                    'slug'        => $biz->slug,
                    'phone'       => $biz->user ? $biz->user->phone : ($biz->phone ?? '---'),
                    'tag_code'    => $biz->tag_code ?? '---',
                    'plan'        => $biz->plan ?? 'normal',
                    'is_vip'      => (bool) ($biz->is_vip || $biz->plan === 'special'),
                    'created_at'  => $biz->created_at ? $biz->created_at->format('Y/m/d') : '---',
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $businesses,
        ], 200);
    }

    /**
     * ۳. دریافت لیست پلن‌های فعال برای دراپ‌داون ادمین
     * GET /api/admin/plans
     */
    public function getActivePlans(): JsonResponse
    {
        $plans = Plan::where('is_active', true)
            ->select('id', 'name', 'slug', 'base_price as price', 'theme_access')
            ->orderBy('base_price', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'plans' => $plans
            ]
        ], 200);
    }

    /**
     * ۴. ثبت‌نام دستی کاربر و کسب‌وکار به همراه تخصیص tag_code
     * POST /api/admin/users
     */
    public function createUser(Request $request): JsonResponse
    {
        $request->validate([
            'full_name' => 'required|string|max:190',
            'phone'     => 'required|string|regex:/^09[0-9]{9}$/|unique:users,phone',
            'username'  => 'required|string|max:190',
            'password'  => 'required|string|min:6',
            'plan_id'   => 'nullable|string',
        ], [
            'phone.required' => 'شماره موبایل الزامی است.',
            'phone.unique'   => 'این شماره موبایل قبلاً در سیستم ثبت شده است.',
            'phone.regex'    => 'فرمت شماره موبایل نامعتبر است.',
            'password.min'   => 'رمز عبور باید حداقل ۶ کاراکتر باشد.',
        ]);

        $planInput = $request->input('plan_id', 'normal');
        $plan = Plan::where('id', $planInput)->orWhere('slug', $planInput)->first();
        $planSlug = $plan ? $plan->slug : 'normal';

        return DB::transaction(function () use ($request, $planSlug, $plan) {
            $user = User::create([
                'name'        => $request->input('full_name'),
                'phone'       => $request->input('phone'),
                'password'    => Hash::make($request->input('password')),
                'role'        => 'user',
                'is_verified' => true,
            ]);

            $baseSlug = preg_replace('/\s+/u', '-', trim($request->input('username')));
            $baseSlug = preg_replace('/[^\p{L}\p{N}\-_]+/u', '', $baseSlug);
            if (empty($baseSlug)) {
                $baseSlug = 'user-' . $user->id;
            }

            $uniqueSlug = $baseSlug;
            $counter = 1;
            while (Business::where('slug', $uniqueSlug)->exists()) {
                $uniqueSlug = "{$baseSlug}-{$counter}";
                $counter++;
            }

            do {
                $tagCode = Str::random(6);
            } while (Business::where('tag_code', $tagCode)->exists());

            $business = Business::create([
                'user_id'      => $user->id,
                'name'         => $request->input('full_name'),
                'display_name' => $request->input('full_name'),
                'slug'         => $uniqueSlug,
                'tag_code'     => $tagCode,
                'plan'         => $planSlug,
                'is_vip'       => in_array($planSlug, ['vip', 'special', 'enterprise']),
                'is_public'    => true,
                'theme'        => 'classic_dark',
            ]);

            if (Schema::hasTable('physical_tags')) {
                PhysicalTag::firstOrCreate(
                    ['tag_code' => $tagCode],
                    [
                        'business_id'  => $business->id,
                        'status'       => 'active',
                        'batch_number' => 'MANUAL-ADMIN',
                        'activated_at' => Carbon::now(),
                    ]
                );
            }

            $durationDays = $plan ? ($plan->duration_days ?: 30) : 30;
            Subscription::create([
                'business_id' => $business->id,
                'plan_id'     => $planSlug,
                'started_at'  => Carbon::now(),
                'expires_at'  => Carbon::now()->addDays($durationDays),
                'status'      => 'active',
            ]);

            return response()->json([
                'success' => true,
                'message' => 'کاربر و کسب‌وکار با موفقیت ایجاد شدند.',
                'data'    => [
                    'user_id'     => $user->id,
                    'business_id' => $business->id,
                    'name'        => $business->name,
                    'slug'        => $business->slug,
                    'phone'       => $user->phone,
                    'tag_code'    => $business->tag_code,
                    'link'        => 'https://vizotag.ir/link/' . $business->tag_code,
                    'profile_url' => 'https://vizotag.ir/profile/' . $business->slug,
                    'plan'        => $business->plan,
                ],
            ], 201);
        });
    }

    /**
     * ۵. ویرایش مشخصات و تغییر پلن کسب‌وکار توسط ادمین
     * PUT /api/admin/businesses/{id}
     */
    public function updateBusiness(Request $request, $id): JsonResponse
    {
        $business = Business::with('user')->find($id);

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار مورد نظر یافت نشد.',
            ], 404);
        }

        $user = $business->user;

        $request->validate([
            'full_name' => 'required|string|max:190',
            'username'  => 'required|string|max:100|unique:businesses,slug,' . $business->id,
            'phone'     => 'required|string|regex:/^09[0-9]{9}$/|unique:users,phone,' . ($user ? $user->id : 'NULL'),
            'tag_code'  => 'nullable|string|max:50',
            'plan_id'   => 'nullable',
            'is_vip'    => 'boolean',
            'password'  => 'nullable|string|min:6',
        ], [
            'full_name.required' => 'نام الزامی است.',
            'username.required'  => 'نام کاربری (اسلاگ) الزامی است.',
            'username.unique'    => 'این نام کاربری (اسلاگ) قبلاً ثبت شده است.',
            'phone.required'     => 'شماره موبایل الزامی است.',
            'phone.regex'        => 'فرمت شماره موبایل نامعتبر است.',
            'phone.unique'       => 'این شماره موبایل قبلاً برای کاربر دیگری ثبت شده است.',
            'password.min'       => 'رمز عبور باید حداقل ۶ کاراکتر باشد.',
        ]);

        return DB::transaction(function () use ($request, $business, $user) {
            $baseSlug = preg_replace('/\s+/u', '-', trim($request->input('username')));
            $cleanSlug = preg_replace('/[^\p{L}\p{N}\-_]+/u', '', $baseSlug);

            $businessUpdate = [
                'name'         => $request->input('full_name'),
                'display_name' => $request->input('full_name'),
                'slug'         => !empty($cleanSlug) ? $cleanSlug : $request->input('username'),
                'is_vip'       => $request->boolean('is_vip'),
            ];

            if ($request->has('tag_code')) {
                $businessUpdate['tag_code'] = $request->input('tag_code');
            }

            // تخصیص و تمدید پلن در صورت انتخاب شدن
            $planInput = $request->input('plan_id');
            if ($planInput) {
                $plan = Plan::where('id', $planInput)->orWhere('slug', $planInput)->first();
                $planSlug = $plan ? $plan->slug : (string) $planInput;
                $durationDays = $plan ? ($plan->duration_days ?: 30) : 30;

                Subscription::where('business_id', $business->id)
                    ->where('status', 'active')
                    ->update(['status' => 'cancelled']);

                Subscription::create([
                    'business_id' => $business->id,
                    'plan_id'     => $planSlug,
                    'started_at'  => Carbon::now(),
                    'expires_at'  => Carbon::now()->addDays($durationDays),
                    'status'      => 'active',
                ]);

                $businessUpdate['plan'] = $planSlug;
            }

            $business->update($businessUpdate);

            if (Schema::hasTable('physical_tags') && $request->filled('tag_code')) {
                PhysicalTag::updateOrCreate(
                    ['tag_code' => $request->input('tag_code')],
                    [
                        'business_id'  => $business->id,
                        'status'       => 'active',
                        'activated_at' => Carbon::now(),
                    ]
                );
            }

            if ($user) {
                $userData = [
                    'name'  => $request->input('full_name'),
                    'phone' => $request->input('phone'),
                ];

                if ($request->filled('password')) {
                    $userData['password'] = Hash::make($request->input('password'));
                }

                $user->update($userData);
            }

            return response()->json([
                'success' => true,
                'message' => 'اطلاعات و وضعیت پلن کاربر با موفقیت به‌روزرسانی شد.',
                'data'    => [
                    'business' => [
                        'id'      => $business->id,
                        'name'    => $business->name,
                        'slug'    => $business->slug,
                        'plan_id' => $planInput ?? $business->plan,
                        'is_vip'  => (bool) $business->is_vip,
                    ]
                ],
            ], 200);
        });
    }

    /**
     * ۶. لغو و حذف اشتراک فعال کاربر (Reset to Free Plan)
     * DELETE /api/admin/businesses/{id}/subscription
     */
    public function resetSubscription($id): JsonResponse
    {
        $business = Business::find($id);

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار مورد نظر یافت نشد.',
            ], 404);
        }

        Subscription::where('business_id', $business->id)
            ->whereIn('status', ['active', 'queued'])
            ->update([
                'status'     => 'cancelled',
                'expires_at' => Carbon::now(),
            ]);

        $business->update([
            'plan'   => 'free',
            'is_vip' => false,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'اشتراک ویژه کاربر لغو شد و به پلن پایه بازگشت.',
        ], 200);
    }

    /**
     * ۷. ورود مستقیم ادمین به پنل کاربر (Impersonate / Login As User)
     * POST /api/admin/impersonate/{business_id}
     */
    public function impersonate($businessId): JsonResponse
    {
        $business = Business::with('user')->find($businessId);

        if (!$business || !$business->user) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار یا کاربر مرتبط با آن یافت نشد.',
            ], 404);
        }

        $user = $business->user;
        $token = $user->createToken('admin_impersonate_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'توکن دسترسی کاربر صادر شد.',
            'data'    => [
                'token'    => $token,
                'user'     => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'phone' => $user->phone,
                ],
                'business' => [
                    'id'    => $business->id,
                    'name'  => $business->name,
                    'slug'  => $business->slug,
                    'theme' => $business->theme ?? 'classic_dark',
                ],
            ],
        ], 200);
    }

    /**
     * ۸. تولید انبوه تگ‌های فیزیکی برای چاپ و رایت (QR / NFC)
     * POST /api/admin/tags/generate-batch
     */
    public function generateTagsBatch(Request $request): JsonResponse
    {
        $request->validate([
            'count'        => 'required|integer|min:1|max:500',
            'batch_number' => 'nullable|string|max:50',
        ]);

        $count = $request->input('count');
        $batchNumber = $request->input('batch_number', 'BATCH-' . date('Ymd-His'));
        $tags = [];

        return DB::transaction(function () use ($count, $batchNumber, &$tags) {
            for ($i = 0; $i < $count; $i++) {
                do {
                    $tagCode = Str::random(7);
                } while (PhysicalTag::where('tag_code', $tagCode)->exists());

                $activationCode = strtoupper(Str::random(6));

                $tag = PhysicalTag::create([
                    'tag_code'        => $tagCode,
                    'activation_code' => $activationCode,
                    'status'          => 'unassigned',
                    'batch_number'    => $batchNumber,
                ]);

                $tags[] = [
                    'tag_code'        => $tag->tag_code,
                    'activation_code' => $tag->activation_code,
                    'qr_url'          => 'https://vizotag.ir/link/' . $tag->tag_code,
                ];
            }

            return response()->json([
                'success'      => true,
                'message'      => "تعداد {$count} کارت با موفقیت تولید شد.",
                'batch_number' => $batchNumber,
                'data'         => $tags,
            ], 201);
        });
    }

    /**
     * ۹. دریافت لیست تمام تگ‌های فیزیکی (NFC / QR)
     * GET /api/admin/tags
     */
    public function getPhysicalTags(Request $request): JsonResponse
    {
        $query = PhysicalTag::with('business')->latest('id');

        if ($request->filled('batch_number')) {
            $query->where('batch_number', $request->input('batch_number'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $tags = $query->paginate(50);

        $mappedData = $tags->map(function ($tag) {
            return [
                'id'              => $tag->id,
                'tag_code'        => $tag->tag_code,
                'activation_code' => $tag->activation_code,
                'qr_url'          => 'https://vizotag.ir/link/' . $tag->tag_code,
                'status'          => $tag->status,
                'batch_number'    => $tag->batch_number,
                'activated_at'    => $tag->activated_at ? $tag->activated_at->format('Y-m-d H:i:s') : null,
                'business'        => $tag->business ? [
                    'id'   => $tag->business->id,
                    'name' => $tag->business->name,
                    'slug' => $tag->business->slug,
                ] : null,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $mappedData,
            'meta'    => [
                'current_page' => $tags->currentPage(),
                'last_page'    => $tags->lastPage(),
                'per_page'     => $tags->perPage(),
                'total'        => $tags->total(),
            ]
        ], 200);
    }

    /**
     * ۱۰. دریافت آمار مالی و تاریخچه خریدهای یک مشتری
     * GET /api/admin/customers/{business_id}/analytics
     */
    public function customerAnalytics($business_id): JsonResponse
    {
        $business = Business::find($business_id);

        if (!$business) {
            return response()->json([
                'success' => false,
                'message' => 'کسب‌وکار مورد نظر یافت نشد.'
            ], 404);
        }

        $query = Subscription::where('business_id', $business_id);

        if (Schema::hasColumn('subscriptions', 'status')) {
            $query->whereIn('status', ['paid', 'active', 'completed']);
        }

        $purchases = $query->latest()->get();

        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfYear  = $now->copy()->startOfYear();

        $spentThisMonth = (int) $purchases->where('created_at', '>=', $startOfMonth)->sum('amount');
        $spentThisYear  = (int) $purchases->where('created_at', '>=', $startOfYear)->sum('amount');
        $spentTotal     = (int) $purchases->sum('amount');

        $plansHistory = $purchases->map(function ($item) {
            $date = function_exists('verta')
                ? verta($item->created_at)->format('Y/m/d')
                : $item->created_at->format('Y/m/d');

            return [
                'plan_name' => $item->plan_name ?? ($item->plan->name ?? ($item->title ?? 'پلن خریداری‌شده')),
                'date'      => $date,
                'amount'    => (int) ($item->amount ?? 0),
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => [
                'spent_this_month' => $spentThisMonth,
                'spent_this_year'  => $spentThisYear,
                'spent_total'      => $spentTotal,
                'plans_history'    => $plansHistory->values()->all(),
            ]
        ], 200);
    }
}