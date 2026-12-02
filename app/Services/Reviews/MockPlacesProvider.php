<?php

namespace App\Services\Reviews;

final class MockPlacesProvider implements PlacesProvider
{
    public function rating(string $placeId): ?array
    {
        $seed = crc32($placeId.date('Y-m-d'));

        return ['rating' => 4.2 + ($seed % 70) / 100, 'count' => 120 + ($seed % 400)];
    }
}
