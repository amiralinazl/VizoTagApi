<?php

namespace App\Http\Controllers\Api\Dashboard;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerController extends Controller
{
    /**
     * لیست مشتریان همراه با فیلترها و آمار بهینه
     */
    public function index(Request $request): JsonResponse
    {
        $business = $request->user()->business;

        if (!$business) {
            return response()->json(['success' => false, 'message' => 'کسب‌وکار یافت نشد.'], 404);
        }

        // کوئری پایه برای دریافت لیست فیلتر شده
        $query = $business->customers()->latest();

        // اعمال فیلتر جستجو
        $query->when($request->filled('search'), function ($q) use ($request) {
            $search = $request->query('search');
            $q->where(function ($sub) use ($search) {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        });

        // اعمال فیلتر دسته‌بندی
        $query->when($request->filled('category'), function ($q) use ($request) {
            $q->where('category', $request->query('category'));
        });

        // صفحه‌بندی به جای بارگذاری همه رکوردها در حافظه
        $perPage = min($request->query('per_page', 15), 100);
        $customers = $query->paginate($perPage);

        // محاسبه تمامی آمارها در قالب یک کوئری واحد و سبک
        $stats = $business->customers()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COUNT(CASE WHEN category = 'ثابت' THEN 1 END) as regular")
            ->selectRaw("COUNT(CASE WHEN category = 'وفادار' THEN 1 END) as loyal")
            ->selectRaw("COUNT(CASE WHEN category = 'رهگذر' THEN 1 END) as passerby")
            ->first();

        return response()->json([
            'success' => true,
            'data'    => CustomerResource::collection($customers),
            'stats'   => [
                'total'    => (int) ($stats->total ?? 0),
                'regular'  => (int) ($stats->regular ?? 0),
                'loyal'    => (int) ($stats->loyal ?? 0),
                'passerby' => (int) ($stats->passerby ?? 0),
            ],
            'meta'    => [
                'limit'        => $business->getCustomerLimit(),
                'current_page' => $customers->currentPage(),
                'last_page'    => $customers->lastPage(),
                'total_items'  => $customers->total(),
            ]
        ], 200);
    }

    /**
     * ثبت مشتری جدید با بررسی سقف پلن فعال
     * POST /api/dashboard/customers
     */
    public function store(StoreCustomerRequest $request): JsonResponse
    {
        try {
            $business = $request->user()->business;

            if (!$business) {
                return response()->json([
                    'success' => false,
                    'message' => 'کسب‌وکار یافت نشد.'
                ], 404);
            }

            $limit = (int) $business->getCustomerLimit();
            $isUnlimited = ($limit <= 0);

            if (!$isUnlimited && $business->customers()->count() >= $limit) {
                return response()->json([
                    'success'       => false,
                    'message'       => "ظرفیت باشگاه مشتریان شما ({$limit} نفر) تکمیل شده است. لطفاً جهت افزایش ظرفیت، پلن خود را ارتقا دهید.",
                    'limit_reached' => true,
                    'limit'         => $limit,
                    'current_count' => $business->customers()->count(),
                ], 403);
            }

            $payload = $this->mapCustomerPayload($request->validated());
            $customer = $business->customers()->create($payload);

            return response()->json([
                'success' => true,
                'message' => 'مشتری با موفقیت ثبت شد.',
                'data'    => new CustomerResource($customer),
            ], 201);

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Customer Store Error: ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine());

            return response()->json([
                'success' => false,
                'message' => 'خطا در ثبت اطلاعات مشتری: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * ویرایش مشتری
     */
    public function update(UpdateCustomerRequest $request, $id): JsonResponse
    {
        $business = $request->user()->business;
        $customer = $business?->customers()->find($id);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'مشتری مورد نظر یافت نشد.'
            ], 404);
        }

        $payload = $this->mapCustomerPayload($request->validated());
        $customer->update($payload);

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات مشتری با موفقیت به‌روزرسانی شد.',
            'data'    => new CustomerResource($customer),
        ], 200);
    }

    /**
     * حذف مشتری
     */
    public function destroy(Request $request, $id): JsonResponse
    {
        $business = $request->user()->business;
        $customer = $business?->customers()->find($id);

        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'مشتری مورد نظر یافت نشد.'
            ], 404);
        }

        $customer->delete();

        return response()->json([
            'success' => true,
            'message' => 'مشتری با موفقیت حذف شد.',
        ], 200);
    }

    /**
     * نگاشت کلیدهای camelCase ورودی به snake_case دیتابیس
     */
    private function mapCustomerPayload(array $validated): array
    {
        $fieldMap = [
            'birthDay'   => 'birth_day',
            'birthMonth' => 'birth_month',
            'birthYear'  => 'birth_year',
        ];

        $data = [];
        foreach ($validated as $key => $value) {
            $dbKey = $fieldMap[$key] ?? $key;
            $data[$dbKey] = $value;
        }

        return $data;
    }
}