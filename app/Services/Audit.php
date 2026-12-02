<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

final class Audit
{
    public static function log(OperationContext $ctx, string $action, ?Model $subject = null, ?string $reason = null, array $data = []): AuditLog
    {
        if ($ctx->authorizedBy) {
            $data['authorized_by_staff_id'] = $ctx->authorizedBy->staff_member_id;
        }

        return AuditLog::create([
            'company_id' => $ctx->company->id,
            'actor_type' => $ctx->actorType(),
            'actor_id' => $ctx->actorId(),
            'location_id' => $ctx->location?->id,
            'device_id' => $ctx->device?->id,
            'staff_member_id' => $ctx->staff?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'reason' => $reason,
            'data' => $data ?: null,
            'ip' => $ctx->ip,
        ]);
    }

    public static function system(?int $companyId, string $action, ?Model $subject = null, array $data = []): AuditLog
    {
        return AuditLog::create([
            'company_id' => $companyId,
            'actor_type' => 'system',
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'data' => $data ?: null,
        ]);
    }
}
