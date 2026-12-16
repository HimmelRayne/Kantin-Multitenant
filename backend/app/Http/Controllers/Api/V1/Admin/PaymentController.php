<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminPaymentResource;
use App\Models\Payment;
use App\Payments\PaymentGatewayManager;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Status pembayaran untuk pengelola (route dibatasi role:PENGELOLA).
 */
class PaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'tenant_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tz = config('kantin.timezone');
        $date = $data['date'] ?? now($tz)->toDateString();
        $from = \Illuminate\Support\Carbon::parse($date, $tz)->startOfDay()->utc();

        $payments = Payment::query()
            ->with(['order', 'tenant'])
            ->whereBetween('created_at', [$from, $from->copy()->addDay()])
            ->when($data['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($data['tenant_id'] ?? null, fn ($q, $tenant) => $q->where('tenant_id', $tenant))
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return AdminPaymentResource::collection($payments);
    }

    /**
     * Sinkronkan satu transaksi dengan penyedia (mis. bila webhook terlambat).
     */
    public function check(Payment $payment, PaymentService $service, PaymentGatewayManager $gateways): AdminPaymentResource
    {
        if ($payment->status === PaymentStatus::PENDING) {
            $payment = $service->apply($payment, $gateways->driver($payment->provider)->fetchStatus($payment, $payment->tenant));
        }

        return new AdminPaymentResource($payment->load(['order', 'tenant']));
    }
}
