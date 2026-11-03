<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Models\InstagramAccount;
use Illuminate\Http\JsonResponse;

/**
 * Account mutations.
 *
 * Only the connection toggle is wired: the Composio OAuth flow that actually authorises an account
 * is out of scope, so this flips the local status the UI reads and nothing else.
 */
class InstagramAccountController extends Controller
{
    /**
     * Flip an account between connected and disconnected.
     *
     * The route binding is owner scoped, so another user's account is a 404 before this runs.
     */
    public function connection(InstagramAccount $instagramAccount): JsonResponse
    {
        $connected = $instagramAccount->isConnected();

        $instagramAccount->forceFill([
            'status' => $connected ? 'disconnected' : 'connected',
            'connected_at' => $connected ? null : now(),
            'last_verified_at' => $connected ? $instagramAccount->last_verified_at : now(),
        ])->save();

        return response()->json([
            'data' => InstagramAccountResource::make($instagramAccount->refresh())->resolve(),
        ]);
    }
}
