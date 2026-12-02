<?php

namespace App\Services\Reviews;

use App\Models\IntegrationLog;
use Illuminate\Support\Facades\Http;

/** Google Places API (New): average rating and number of reviews of a place. */
final class GooglePlacesProvider implements PlacesProvider
{
    public function rating(string $placeId): ?array
    {
        $res = Http::withHeaders([
            'X-Goog-Api-Key' => (string) config('oryvo.google_places_key'),
            'X-Goog-FieldMask' => 'rating,userRatingCount',
        ])->timeout(15)->get('https://places.googleapis.com/v1/places/'.urlencode($placeId));
        IntegrationLog::create(['integration' => 'google', 'direction' => 'out', 'event' => 'places.rating', 'success' => $res->successful(), 'http_status' => $res->status()]);
        if (! $res->successful() || $res->json('rating') === null) {
            return null;
        }

        return ['rating' => (float) $res->json('rating'), 'count' => (int) $res->json('userRatingCount')];
    }
}
