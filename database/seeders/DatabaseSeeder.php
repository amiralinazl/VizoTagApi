<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $business = Business::create([
            'name'        => 'کافه نمونه',
            'slug'        => 'cafa',
            'description' => 'توضیح کوتاه مجموعه',
            'logo'        => 'logos/logo.jpg',
            'about'       => [
                'title'       => 'درباره ما',
                'description' => 'متن معرفی مجموعه'
            ],
            'contact'     => [
                'phone'    => '09123456789',
                'whatsapp' => '989123456789',
                'address'  => 'آدرس مجموعه'
            ],
            'social'      => [
                'instagram' => 'https://instagram.com/example',
                'telegram'  => 'https://t.me/example',
                'website'   => 'https://example.com'
            ],
            'theme'       => [
                'primary'   => '#1683c7',
                'secondary' => '#36a9e1'
            ],
            'is_active'   => true,
        ]);

        Product::create([
            'business_id' => $business->id,
            'name'        => 'قهوه اسپرسو',
            'description' => 'اسپرسو با کیفیت',
            'price'       => 120000,
            'image'       => 'products/coffee.jpg',
        ]);

        Service::create([
            'business_id' => $business->id,
            'name'        => 'مشاوره',
            'description' => 'مشاوره تخصصی',
            'price'       => 200000,
        ]);
    }
}
