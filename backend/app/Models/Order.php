<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Kolom status, total, dan jejak waktu sengaja tidak fillable:
     * hanya boleh diubah lewat service layer, bukan dari input pelanggan.
     */
    protected $fillable = [
        'tenant_id',
        'table_id',
        'customer_session_id',
        'idempotency_key',
        'type',
    ];

    protected $hidden = [
        'customer_session_id',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'type' => OrderType::class,
            'status' => OrderStatus::class,
            'daily_sequence' => 'integer',
            'total_amount' => 'integer',
            'estimated_minutes' => 'integer',
            'table_linked_at' => 'datetime',
            'paid_at' => 'datetime',
            'cooking_started_at' => 'datetime',
            'ready_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
            'late_reminded_at' => 'datetime',
        ];
    }

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(OrderNotification::class);
    }

    /**
     * Durasi proses (detik) dari pembayaran berhasil sampai SIAP_DIAMBIL.
     */
    public function processingSeconds(): ?int
    {
        if ($this->paid_at === null || $this->ready_at === null) {
            return null;
        }

        return max(0, $this->ready_at->getTimestamp() - $this->paid_at->getTimestamp());
    }

    /**
     * Batas waktu pengingat ke staf: paid_at + (faktor x estimasi), bawaan 1,5x.
     */
    public function lateAt(): ?CarbonInterface
    {
        if ($this->paid_at === null || $this->estimated_minutes === null) {
            return null;
        }

        $factor = (float) config('kantin.late_reminder_factor', 1.5);

        return $this->paid_at->copy()->addSeconds((int) round($this->estimated_minutes * 60 * $factor));
    }

    /**
     * Terlambat = masih dikerjakan dapur (DIBAYAR/DIMASAK) dan sudah melewati lateAt().
     */
    public function isLate(?CarbonInterface $now = null): bool
    {
        if (! in_array($this->status, OrderStatus::active(), true)) {
            return false;
        }

        $lateAt = $this->lateAt();

        return $lateAt !== null && ($now ?? now())->greaterThan($lateAt);
    }

    /**
     * Pesanan tanpa tautan meja diperlakukan sebagai TAKEAWAY (dipanggil lewat layar antrean).
     */
    public function effectiveType(): OrderType
    {
        return $this->table_id === null ? OrderType::TAKEAWAY : $this->type;
    }
}
