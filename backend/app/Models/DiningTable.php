<?php

namespace App\Models;

use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Kelas Meja pada class diagram (tabel "tables").
 */
class DiningTable extends Model
{
    /** @use HasFactory<DiningTableFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'tables';

    protected $fillable = [
        'number',
        'qr_token',
        'is_active',
    ];

    protected $hidden = [
        'qr_token',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public static function generateQrToken(): string
    {
        return Str::random(40);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_id');
    }
}
