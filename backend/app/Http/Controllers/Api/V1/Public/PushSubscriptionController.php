<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Menyimpan langganan Web Push browser pelanggan (tanpa akun, terikat ke ID sesi).
 */
class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->merge(['customer_session' => (string) $request->header('X-Customer-Session')]);

        $validator = validator($request->all(), [
            'customer_session' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{16,64}$/'],
            'endpoint' => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);

        // Endpoint hanya boleh ke layanan push browser, agar server tidak dipakai mengirim request ke alamat sembarang.
        $validator->after(function (Validator $v) use ($request) {
            $host = Str::lower((string) parse_url((string) $request->input('endpoint'), PHP_URL_HOST));
            $allowed = collect(config('kantin.push.allowed_hosts'))
                ->contains(fn (string $suffix) => $host === $suffix || Str::endsWith($host, '.'.$suffix));
            if ($host === '' || ! $allowed) {
                $v->errors()->add('endpoint', 'Endpoint push tidak dikenal.');
            }
        });

        $data = $validator->validate();

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'customer_session_id' => $data['customer_session'],
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            ],
        );

        return response()->json(['data' => ['subscribed' => true]], $subscription->wasRecentlyCreated ? 201 : 200);
    }
}
