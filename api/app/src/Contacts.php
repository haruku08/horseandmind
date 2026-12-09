<?php
declare(strict_types=1);

/** One contact per email address; children belong to a contact. */
final class Contacts
{
    private const COLUMNS = ['firstName' => 'first_name', 'lastName' => 'last_name', 'phone' => 'phone', 'street' => 'street', 'zip' => 'zip', 'city' => 'city'];

    public function __construct(private Db $db) {}

    /** Find by email or create; non-empty form values overwrite older ones (like the demo). Returns the id. */
    public function upsert(array $f): int
    {
        // the main address first, then the second address of a contact (owner, 9 Dec 2026)
        $existing = $this->db->one('SELECT * FROM contacts WHERE email = ?', [$f['email']])
            ?? ($f['email'] !== '' ? $this->db->one('SELECT * FROM contacts WHERE email2 = ? ORDER BY id LIMIT 1', [$f['email']]) : null);
        $values = [];
        foreach (self::COLUMNS as $field => $col) {
            if (($f[$field] ?? '') !== '') {
                $values[$col] = $f[$field];
            }
        }
        if ($existing) {
            $changed = array_filter($values, fn ($v, $col) => $existing[$col] !== $v, ARRAY_FILTER_USE_BOTH);
            if ($existing['deleted_at'] !== null) {
                $changed['deleted_at'] = null;
            }
            $this->db->update('contacts', (int) $existing['id'], $changed);
            return (int) $existing['id'];
        }
        return $this->db->insert('contacts', $values + ['email' => $f['email'], 'source' => $f['source'] ?? '']);
    }

    /**
     * Same name (case-insensitive) under the same contact = same child.
     * @param list<array{name:string,age:?int,notes:string}> $children
     * @return list<array{id:int,age:?int}>
     */
    public function upsertChildren(int $contactId, array $children, string $today): array
    {
        $year = (int) substr($today, 0, 4);
        $out = [];
        foreach ($children as $c) {
            $found = null;
            foreach ($this->db->all('SELECT * FROM children WHERE contact_id = ?', [$contactId]) as $row) {
                if (mb_strtolower($row['name']) === mb_strtolower($c['name'])) {
                    $found = $row;
                    break;
                }
            }
            $values = [];
            if ($c['age'] !== null) {
                $values['birth_year'] = $year - $c['age']; // approximate: the form asks for the age
            }
            if ($c['notes'] !== '') {
                $values['notes'] = $c['notes'];
            }
            if ($found) {
                $this->db->update('children', (int) $found['id'], $values);
                $id = (int) $found['id'];
            } else {
                $id = $this->db->insert('children', $values + ['contact_id' => $contactId, 'name' => $c['name']]);
            }
            if (!in_array($id, array_column($out, 'id'), true)) {
                $out[] = ['id' => $id, 'age' => $c['age']];
            }
        }
        return $out;
    }

    /** Record consents the form carried (agb, privacy, newsletter). */
    public function recordConsents(int $contactId, array $details, string $source, string $ipHash): void
    {
        foreach (['agb', 'privacy', 'newsletter'] as $type) {
            if (($details[$type] ?? false) === true) {
                $this->db->insert('consents', ['contact_id' => $contactId, 'type' => $type, 'given_at' => Db::now(), 'source' => $source, 'ip_hash' => $ipHash]);
            }
        }
    }
}
