<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BusinessSeeder extends Seeder
{
    public function run(): void
    {
        $samples = [
            [
                'manager_name'  => 'رضا محمدی',
                'phone'         => '09123456789',
                'password'      => '123456',
                'business_name' => 'کافه نمونه',
                'slug'          => 'cafe-nemoone',
                'plan'          => 'basic',
            ],
            [
                'manager_name'  => 'علی ناصری',
                'phone'         => '09901112233',
                'password'      => '123456',
                'business_name' => 'رستوران سنتی بهشت',
                'slug'          => 'behesht-restaurant',
                'plan'          => 'pro',
            ],
            [
                'manager_name'  => 'سارا احمدی',
                'phone'         => '09355556677',
                'password'      => '123456',
                'business_name' => 'فروشگاه پوشاک شیک‌پوش',
                'slug'          => 'shikpoosh-shop',
                'plan'          => 'enterprise',
            ],
        ];

        foreach ($samples as $sample) {
            // جلوگیری از ایجاد رکورد تکراری در صورت اجرای چندباره
            $user = User::firstOrCreate(
                ['phone' => $sample['phone']],
                [
                    'name'     => $sample['manager_name'],
                    'password' => Hash::make($sample['password']),
                ]
            );

            Business::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'name' => $sample['business_name'],
                    'slug' => $sample['slug'],
                    'plan' => $sample['plan'],
                ]
            );
        }
    }
}