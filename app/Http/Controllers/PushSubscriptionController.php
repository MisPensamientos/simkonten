<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePushSubscriptionRequest;
use App\Models\PushSubscription;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        Gate::authorize('create', PushSubscription::class);

        $endpoint = $request->validated('endpoint');
        $endpointHash = hash('sha256', $endpoint);
        $existing = PushSubscription::query()->where('endpoint_hash', $endpointHash)->first();
        $wasExisting = $existing !== null;

        if ($existing && $existing->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Subscription browser ini sudah terdaftar untuk akun lain.',
            ], 409);
        }

        try {
            $subscription = $this->saveSubscription($request, $existing, $endpoint, $endpointHash);
        } catch (QueryException $exception) {
            if (! $this->isUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            // Subscription lain dapat tersimpan di antara lookup dan insert.
            // Selalu muat ulang dan verifikasi pemilik sebelum reuse.
            $subscription = PushSubscription::query()->where('endpoint_hash', $endpointHash)->first();

            if (! $subscription) {
                throw $exception;
            }

            if ($subscription->user_id !== $request->user()->id) {
                return response()->json([
                    'message' => 'Subscription browser ini sudah terdaftar untuk akun lain.',
                ], 409);
            }

            $subscription = $this->saveSubscription($request, $subscription, $endpoint, $endpointHash);
            $wasExisting = true;
        }

        return response()->json([
            'id' => $subscription->id,
            'message' => 'Subscription browser berhasil disimpan.',
        ], $wasExisting ? 200 : 201);
    }

    public function destroy(Request $request, PushSubscription $pushSubscription): JsonResponse
    {
        Gate::authorize('delete', $pushSubscription);

        $pushSubscription->delete();

        return response()->json(status: 204);
    }

    private function saveSubscription(
        StorePushSubscriptionRequest $request,
        ?PushSubscription $subscription,
        string $endpoint,
        string $endpointHash,
    ): PushSubscription {
        $subscription ??= new PushSubscription([
            'user_id' => $request->user()->id,
            'endpoint_hash' => $endpointHash,
        ]);

        $subscription->fill([
            'endpoint' => $endpoint,
            'public_key' => $request->validated('keys.p256dh'),
            'auth_token' => $request->validated('keys.auth'),
            'content_encoding' => $request->validated('content_encoding') ?: 'aes128gcm',
        ]);
        $subscription->save();

        return $subscription;
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23000'
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
