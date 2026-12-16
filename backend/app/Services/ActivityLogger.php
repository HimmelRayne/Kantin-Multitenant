<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pencatat aktivitas pengguna. Kegagalan mencatat tidak boleh menggagalkan request utama.
 */
class ActivityLogger
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $properties  jangan pernah memasukkan password/token
     */
    public function log(string $action, ?User $user = null, ?Model $subject = null, array $properties = []): void
    {
        try {
            ActivityLog::create([
                'user_id' => $user?->getKey(),
                'tenant_id' => $user?->tenant_id,
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'properties' => $properties === [] ? null : $properties,
                'ip_address' => $this->request->ip(),
                'user_agent' => Str::limit((string) $this->request->userAgent(), 250, ''),
            ]);
        } catch (Throwable $e) {
            Log::warning('Gagal mencatat activity log', ['action' => $action, 'error' => $e->getMessage()]);
        }
    }
}
