<?php

namespace App\Http\Controllers\Simedia;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\TemplateResource;
use App\Models\InstagramAccount;
use App\Models\Template;
use App\Support\Provinces;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Accounts page.
 *
 * Only the rows come from the server. Templates are static design definitions the client already
 * carries, so sending them back would be a second source of truth for the same list.
 *
 * Provinces do travel from the server: the setup wizard's picker and the API's validation rule must
 * offer exactly the same list, and `config/regions.php` is where it lives.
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
            'provinces' => Provinces::all(),
            'customTemplates' => TemplateResource::collection(
                Template::query()->where('user_id', $request->user()->id)->orderBy('name')->get()
            )->resolve(),
        ]);
    }
}
