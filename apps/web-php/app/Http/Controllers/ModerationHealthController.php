<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class ModerationHealthController extends Controller
{
    public function show(): JsonResponse
    {
        $driver = config('services.moderation.driver', 'http');
        if ($driver === 'mock') {
            return response()->json([
                'state' => 'mock',
                'label' => 'AI · Mock',
            ]);
        }

        $baseUrl = rtrim((string) config('services.moderation.url'), '/');
        if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            return response()->json([
                'state' => 'offline',
                'label' => 'AI · Offline',
            ], 503);
        }

        try {
            $response = Http::acceptJson()
                ->timeout(min(2, max(1, (int) config('services.moderation.timeout', 3))))
                ->get($baseUrl.'/health');
        } catch (ConnectionException) {
            return response()->json([
                'state' => 'offline',
                'label' => 'AI · Offline',
            ], 503);
        }

        if (! $response->successful()) {
            return response()->json([
                'state' => 'offline',
                'label' => 'AI · Offline',
            ], 503);
        }

        return response()->json([
            'state' => 'online',
            'label' => 'AI · Online',
        ]);
    }
}
