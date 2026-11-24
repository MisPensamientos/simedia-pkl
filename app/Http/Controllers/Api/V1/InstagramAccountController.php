<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\Publishing\ComposioException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CompleteInstagramAccountRequest;
use App\Http\Requests\Api\V1\ReconnectInstagramAccountRequest;
use App\Http\Requests\Api\V1\StoreInstagramAccountRequest;
use App\Http\Requests\Api\V1\UpdateAccountSetupRequest;
use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Models\InstagramAccount;
use App\Services\Composio\InstagramAccountLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Account connection through Composio.
 *
 * A provider refusal is a 422 with an `instagram_connection` field error: the operator can act on
 * it, and the message is the provider's own, already stripped of the API key.
 *
 * `connection` remains as the local flip it always was. It is what the demo data uses and what the
 * UI falls back to when the provider is not configured on this server.
 */
class InstagramAccountController extends Controller
{
    public function __construct(private readonly InstagramAccountLifecycleService $lifecycle) {}

    /**
     * Start a Connect Link session. No account row exists until the session is completed.
     *
     * The callback is built here, never taken from the client: it is where the provider sends the
     * browser after authorising, and a URL the caller chose would be a redirect target an attacker
     * picked. Without it the browser ends on the provider's own "you can close this window" page
     * and the connection is never completed.
     */
    public function store(StoreInstagramAccountRequest $request): JsonResponse
    {
        try {
            $result = $this->lifecycle->connect($request->user(), $this->callbackUrl());
        } catch (ComposioException $exception) {
            throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
        }

        return response()->json(['data' => $result], 201);
    }

    /**
     * Where the provider returns the browser.
     *
     * Composio appends `connected_account_id` to this URL itself, which is what the accounts page
     * reads on arrival, so the callback carries no placeholder of its own.
     */
    private function callbackUrl(): string
    {
        return route('simedia.accounts');
    }

    /**
     * Finish a session and store the identity the provider reports.
     */
    public function complete(CompleteInstagramAccountRequest $request): JsonResponse
    {
        try {
            $account = $this->lifecycle->completeConnection(
                $request->user(),
                (string) $request->validated('connected_account_id'),
            );
        } catch (ComposioException $exception) {
            // A provider that is still finishing is retryable, and the page uses the status to know
            // it should try the same reference again instead of asking for a new link.
            if ($exception->statusCode === 409) {
                return response()->json(['message' => $exception->getMessage()], 409);
            }

            throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
        }

        return InstagramAccountResource::make($account)->response()->setStatusCode(200);
    }

    public function verify(InstagramAccount $instagramAccount): JsonResponse
    {
        try {
            $account = $this->lifecycle->verify($instagramAccount);
        } catch (ComposioException $exception) {
            if ($exception->isRateLimited()) {
                return response()->json([
                    'message' => 'Composio is rate limiting verification. Try again shortly.',
                ], 429);
            }

            throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
        }

        return InstagramAccountResource::make($account)->response()->setStatusCode(200);
    }

    /**
     * Start a fresh link session for an existing row.
     *
     * The callback is built here for the same reason as `store`: a client-chosen redirect target is
     * an open redirect, and without one the browser never comes back.
     */
    public function reconnect(ReconnectInstagramAccountRequest $request, InstagramAccount $instagramAccount): JsonResponse
    {
        try {
            $result = $this->lifecycle->reconnect(
                $instagramAccount,
                $request->user(),
                $this->callbackUrl(),
            );
        } catch (ComposioException $exception) {
            throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
        }

        return response()->json([
            'data' => [
                'account' => InstagramAccountResource::make($result['account'])->resolve(),
                'redirect_url' => $result['redirect_url'],
                'expires_at' => $result['expires_at'],
            ],
        ]);
    }

    /**
     * Save the province and template the setup wizard collected.
     *
     * Both columns are ordinary account fields, but they are written here rather than accepted by
     * `fill()`: the wizard is the only writer, and a superseded duplicate is history that must not
     * be edited back into use.
     */
    public function updateSetup(UpdateAccountSetupRequest $request, InstagramAccount $instagramAccount): JsonResponse
    {
        abort_if($instagramAccount->isSuperseded(), 409, 'This account was replaced by a newer connection.');

        $validated = $request->validated();

        $instagramAccount->forceFill([
            'location' => $validated['location'],
            'template_id' => $validated['template_id'],
        ])->save();

        return AccountRowResource::make($instagramAccount->fresh())
            ->response()
            ->setStatusCode(200);
    }

    /**
     * Drop the connection (`?revoke=1` revokes at the provider), or permanently remove a
     * disconnected account and its Composio session when `?purge=1` is passed.
     */
    public function destroy(Request $request, InstagramAccount $instagramAccount): JsonResponse
    {
        if ($request->boolean('purge')) {
            abort_if($instagramAccount->isConnected(), 409, 'Disconnect the account before deleting it.');

            try {
                $result = $this->lifecycle->purge($instagramAccount);
            } catch (ComposioException $exception) {
                throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
            }

            return response()->json(['data' => $result], 200);
        }

        try {
            $account = $this->lifecycle->disconnect(
                $instagramAccount,
                revoke: $request->boolean('revoke'),
                delete: $request->boolean('delete'),
            );
        } catch (ComposioException $exception) {
            throw ValidationException::withMessages(['instagram_connection' => $exception->getMessage()]);
        }

        return InstagramAccountResource::make($account)->response()->setStatusCode(200);
    }

    /**
     * Flip an account between connected and disconnected, locally.
     *
     * The route binding is owner scoped, so another user's account is a 404 before this runs.
     */
    public function connection(InstagramAccount $instagramAccount): JsonResponse
    {
        $connected = $instagramAccount->isConnected();

        $instagramAccount->forceFill([
            'status' => $connected ? InstagramAccount::STATUS_DISCONNECTED : InstagramAccount::STATUS_CONNECTED,
            'connected_at' => $connected ? null : now(),
            'last_verified_at' => $connected ? $instagramAccount->last_verified_at : now(),
        ])->save();

        return response()->json([
            'data' => InstagramAccountResource::make($instagramAccount->refresh())->resolve(),
        ]);
    }
}
