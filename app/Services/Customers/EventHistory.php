<?php

namespace App\Services\Customers;

use App\Models\Company;
use App\Models\CustomerEvent;
use App\Models\Location;
use Illuminate\Database\Eloquent\Model;

/** OVYLY Core shared event history: every interaction is recorded the same way. */
final class EventHistory
{
    public static function record(Company $company, ?int $userId, string $type, ?Location $location = null, ?Model $subject = null, ?int $amount = null, array $data = []): CustomerEvent
    {
        return CustomerEvent::create([
            'company_id' => $company->id,
            'user_id' => $userId,
            'location_id' => $location?->id,
            'type' => $type,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'amount' => $amount,
            'data' => $data ?: null,
            'occurred_at' => now(),
        ]);
    }
}
