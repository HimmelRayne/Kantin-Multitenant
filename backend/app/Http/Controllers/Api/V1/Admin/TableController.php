<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\TableRequest;
use App\Http\Resources\TableResource;
use App\Models\DiningTable;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Kelola meja & QR meja (khusus pengelola). QR berisi URL web pelanggan /meja/{qr_token}.
 */
class TableController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(): AnonymousResourceCollection
    {
        return TableResource::collection(DiningTable::query()->orderBy('number')->get())
            ->additional(['meta' => ['catalog_url' => config('kantin.customer_url')]]);
    }

    public function store(TableRequest $request): JsonResponse
    {
        $table = DiningTable::create([
            ...$request->validated(),
            'qr_token' => DiningTable::generateQrToken(),
        ])->refresh();

        $this->activity->log('table.created', $request->user(), $table, ['number' => $table->number]);

        return (new TableResource($table))->response()->setStatusCode(201);
    }

    public function update(TableRequest $request, DiningTable $table): TableResource
    {
        $table->fill($request->validated())->save();
        $this->activity->log('table.updated', $request->user(), $table, ['number' => $table->number]);

        return new TableResource($table);
    }

    /**
     * Ganti token QR (mis. QR lama rusak/tersebar). QR lama langsung tidak berlaku.
     */
    public function regenerate(Request $request, DiningTable $table): TableResource
    {
        $table->forceFill(['qr_token' => DiningTable::generateQrToken()])->save();
        $this->activity->log('table.qr_regenerated', $request->user(), $table, ['number' => $table->number]);

        return new TableResource($table);
    }
}
