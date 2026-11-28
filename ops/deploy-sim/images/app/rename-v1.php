<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/sim/items', function (): JsonResponse {
    $id = DB::table('sim_items')->insertGetId([
        'tenant_id' => random_int(1, 3),
        'title' => 'item-'.bin2hex(random_bytes(4)),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return response()->json(['code' => 'v1', 'label' => DB::table('sim_items')->where('id', $id)->value('title')]);
});
