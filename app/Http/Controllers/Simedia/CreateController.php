<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Models\InstagramAccount;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Create page.
 *
 * It only needs the accounts to publish from: templates, news, and reference posts are still client
 * definitions, and sending them back would be a second source of truth for lists the client owns.
 */
class CreateController extends Controller
{
    public function index(Request $request): Response
    {
        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'connected')
            ->orderBy('id')
            ->get();

        return Inertia::render('create', [
            'accounts' => InstagramAccountResource::collection($accounts)->resolve(),
        ]);
    }
}
