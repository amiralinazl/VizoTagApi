<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'settings';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getInt(string $key, int $default = 0): int
    {
        $val = static::where('key', $key)->value('value');
        return $val !== null ? (int) $val : $default;
    }

    public static function setVal(string $key, mixed $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value]
        );
    }
}