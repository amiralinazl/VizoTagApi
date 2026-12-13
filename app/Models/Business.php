<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;

class Business extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'catalog',
        'slug',
        'tag_code',
        'plan',
        'is_vip',
        'subscription_status',
        'subscription_starts_at',
        'subscription_ends_at',
        'theme',
        'is_public',
        'display_name',
        'headline',
        'description',
        'logo',
        'cover',
        'phone',
        'email',
        'whatsapp',
        'address',
        'latitude',    // اضافه شد
        'longitude',   // اضافه شد
        'neshan_url',  // اضافه شد
        'balad_url',   // اضافه شد
        'instagram',
        'eitaa',
        'rubika',
        'soroush',
        'telegram',
        'linkedin',
        'website',
        'bank_cards',
        'layout',
    ];

    protected $casts = [
        'is_public'              => 'boolean',
        'is_vip'                 => 'boolean',
        'subscription_starts_at' => 'datetime',
        'subscription_ends_at'   => 'datetime',
        'bank_cards'             => 'array',
    ];

    /**
     * تولید خودکار کد سخت‌افزاری یکتا هنگام ایجاد رکورد
     */
    protected static function booted()
    {
        static::creating(function ($business) {
            if (empty($business->tag_code)) {
                do {
                    $code = Str::random(7);
                } while (static::where('tag_code', $code)->exists());

                $business->tag_code = $code;
            }
        });
    }

    /**
     * رابطه با کاربر/مالک
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * رابطه با محصولات
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * رابطه با خدمات
     */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /**
     * رابطه با مشتریان
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * رابطه با سفارش‌ها و فاکتورها
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * رابطه با سوابق اشتراک
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * رابطه با تگ‌های فیزیکی
     */
    public function physicalTags(): HasMany
    {
        return $this->hasMany(PhysicalTag::class);
    }

    /**
     * واکشی رکورد پلن فعال جاری کسب‌وکار از جدول plans
     */
    public function currentPlan(): ?Plan
    {
        // ۱. بررسی اشتراک فعال و معتبر در جدول subscriptions
        $activeSub = $this->subscriptions()
            ->where('status', 'active')
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', Carbon::now());
            })
            ->latest('id')
            ->first();

        if ($activeSub) {
            $plan = Plan::where('slug', $activeSub->plan_id)
                ->orWhere('id', $activeSub->plan_id)
                ->first();

            if ($plan) {
                return $plan;
            }
        }

        // ۲. بازگشت به مقدار ستون plan در جدول businesses در صورت نبود اشتراک زمانی
        if (!empty($this->plan)) {
            $plan = Plan::where('slug', $this->plan)
                ->orWhere('id', $this->plan)
                ->first();

            if ($plan) {
                return $plan;
            }
        }

        // ۳. پلن پیش‌فرض پایه (free یا normal)
        return Plan::where('slug', 'free')->orWhere('slug', 'normal')->first();
    }

    /**
     * سقف مجاز ثبت محصول (0 = نامحدود)
     */
    public function getProductLimit(): int
    {
        $plan = $this->currentPlan();
        return $plan ? (int) $plan->max_products : 10;
    }

    /**
     * سقف مجاز ثبت خدمت (0 = نامحدود)
     */
    public function getServiceLimit(): int
    {
        $plan = $this->currentPlan();
        return $plan ? (int) $plan->max_services : 5;
    }

    /**
     * سقف مجاز ثبت مشتری (0 = نامحدود)
     */
    public function getCustomerLimit(): int
    {
        $plan = $this->currentPlan();
        return $plan ? (int) $plan->max_customers : 50;
    }

    /**
     * بررسی امکان افزودن محصول جدید با در نظر گرفتن شرط نامحدود (0)
     */
    public function canAddProduct(): bool
    {
        $limit = $this->getProductLimit();
        if ($limit <= 0) {
            return true;
        }

        return $this->products()->count() < $limit;
    }

    /**
     * بررسی امکان افزودن خدمت جدید با در نظر گرفتن شرط نامحدود (0)
     */
    public function canAddService(): bool
    {
        $limit = $this->getServiceLimit();
        if ($limit <= 0) {
            return true;
        }

        return $this->services()->count() < $limit;
    }

    /**
     * بررسی امکان افزودن مشتری جدید با در نظر گرفتن شرط نامحدود (0)
     */
    public function canAddCustomer(): bool
    {
        $limit = $this->getCustomerLimit();
        if ($limit <= 0) {
            return true;
        }

        return $this->customers()->count() < $limit;
    }

    /**
     * دریافت یکجای محدودیت‌ها و ظرفیت‌های پلن همراه با وضعیت نامحدود بودن
     */
    public function getPlanLimits(): array
    {
        $prodLimit = $this->getProductLimit();
        $servLimit = $this->getServiceLimit();
        $custLimit = $this->getCustomerLimit();

        return [
            'products' => [
                'max'          => $prodLimit,
                'is_unlimited' => ($prodLimit <= 0),
                'used'         => $this->products()->count(),
                'can_add'      => $this->canAddProduct(),
            ],
            'services' => [
                'max'          => $servLimit,
                'is_unlimited' => ($servLimit <= 0),
                'used'         => $this->services()->count(),
                'can_add'      => $this->canAddService(),
            ],
            'customers' => [
                'max'          => $custLimit,
                'is_unlimited' => ($custLimit <= 0),
                'used'         => $this->customers()->count(),
                'can_add'      => $this->canAddCustomer(),
            ],
            'theme_access' => $this->currentPlan()?->theme_access ?? 'basic',
        ];
    }

    /**
     * دریافت عنوان پلن
     */
    public function getPlanTitle(): string
    {
        $plan = $this->currentPlan();
        return $plan ? $plan->name : 'پلن عادی (رایگان)';
    }

    protected function catalog(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Storage::disk('public')->url($value) : null,
        );
    }

    public function storeOrderSetting()
    {
        return $this->hasOne(\App\Models\StoreOrderSetting::class);
    }
}