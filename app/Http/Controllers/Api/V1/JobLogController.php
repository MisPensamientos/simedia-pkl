<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\JobLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobLogController extends Controller
{
    public function destroy(Request $request): JsonResponse
    {
        $deleted = JobLog::query()
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['data' => ['deleted' => $deleted]]);
    }
}
