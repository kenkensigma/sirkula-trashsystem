<?php

namespace App\Services;

use App\Models\AuditEvent;

class AuditService
{
    public function record(
        int $bankId,
        ?int $actorId,
        string $entityType,
        int $entityId,
        string $event,
        array $metadata = []
    ): AuditEvent {
        return AuditEvent::create([
            'bank_id' => $bankId,
            'actor_id' => $actorId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'event' => $event,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
