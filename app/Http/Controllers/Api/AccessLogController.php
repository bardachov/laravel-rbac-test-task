<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AccessLogResource;
use App\Models\AccessLog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AccessLogController extends Controller
{
    /**
     * The audit trail, newest first.
     */
    public function index(): AnonymousResourceCollection
    {
        // Polymorphic relations are eager-loaded with one query per model type,
        // so a page costs a fixed number of queries however many rows it has.
        return AccessLogResource::collection(
            AccessLog::query()->with(['subject', 'target', 'actor'])->latest('id')->paginate(),
        );
    }
}
