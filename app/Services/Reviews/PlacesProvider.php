<?php

namespace App\Services\Reviews;

interface PlacesProvider
{
    /** @return array{rating: float, count: int}|null */
    public function rating(string $placeId): ?array;
}
