<?php
declare(strict_types=1);

/** Who changed what, when. Every admin write and every account change lands here. */
final class Audit
{
    public function __construct(private Db $db) {}

    public function log(?int $userId, string $action, string $entity, string $entityId, ?array $before, ?array $after): void
    {
        $this->db->insert('audit_log', [
            'user_id' => $userId,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'before_json' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after_json' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
