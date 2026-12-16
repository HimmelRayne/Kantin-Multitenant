<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class OperationalReport extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'report_date',
        'total_orders',
        'completed_orders',
        'cancelled_orders',
        'expired_orders',
        'total_revenue',
        'avg_processing_seconds',
        'median_processing_seconds',
        'busiest_hour',
        'hourly_orders',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'total_orders' => 'integer',
            'completed_orders' => 'integer',
            'cancelled_orders' => 'integer',
            'expired_orders' => 'integer',
            'total_revenue' => 'integer',
            'avg_processing_seconds' => 'integer',
            'median_processing_seconds' => 'integer',
            'busiest_hour' => 'integer',
            'hourly_orders' => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
