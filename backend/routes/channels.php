<?php

use App\Broadcasting\TenantChannel;
use Illuminate\Support\Facades\Broadcast;

/*
| Kanal privat. Otorisasi lewat POST /api/broadcasting/auth dengan Bearer token
| (didaftarkan di bootstrap/app.php -> withBroadcasting).
| Kanal publik (order.{token}, queue-board, tenant-load) tidak perlu otorisasi.
*/
Broadcast::channel('tenant.{tenantId}', TenantChannel::class);
