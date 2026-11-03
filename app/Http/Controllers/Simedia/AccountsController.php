<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Models\InstagramAccount;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Accounts page.
 *
 * Only the rows come from the server. Templates are static design definitions the client already
 * carries, so sending them back would be a second source of truth for the same list.
 */
class AccountsController extends Controller
{
    public function index(Request $request): Response
    {
        $accounts = InstagramAccount::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('id')
            ->get();

        return Inertia::render('accounts', [
            'accounts' => AccountRowResource::collection($accounts)->resolve(),
        ]);
    }
}
