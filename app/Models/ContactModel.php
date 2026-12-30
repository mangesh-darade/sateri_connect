<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

class ContactModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'contacts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'channel',
        'external_id',
        'name',
        'mobile',
        'country',
        'email',
        'notes',
        'status',
        'last_message_at',
        'last_reply_at',
        'assigned_to',
        'birthday',
        'custom_fields',
        'archived_at',
        'wa_opt_in',
        'wa_opt_in_at',
        'wa_opt_in_source',
        'wa_opted_out_at',
        'wa_suppressed_until',
        'wa_suppress_reason',
        'wa_consent_requested_at',
        'lead_score',
        'lead_scored_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';
    protected $deletedField  = 'deleted_at';

    protected $validationRules = [
        'name'        => 'permit_empty|max_length[150]',
        'channel'     => 'permit_empty|in_list[whatsapp,instagram,messenger,email]',
        'external_id' => 'permit_empty|max_length[191]',
        'mobile'      => 'permit_empty|max_length[30]',
        'email'       => 'permit_empty|valid_email|max_length[191]',
        'status'      => 'permit_empty|in_list[active,inactive,blocked]',
    ];

    protected $validationMessages   = [];
    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    protected $beforeInsert = ['applyAttributeDefaults', 'encodeCustomFields', 'traceApiInsert'];
    protected $beforeUpdate = ['traceApiUpdate', 'encodeCustomFields'];
    protected $afterInsert  = ['pushToElintOm', 'callWithVoiceAgent'];
    protected $afterUpdate  = ['pushToElintOm'];
    protected $afterFind    = ['decodeCustomFields'];

    /** Bulk syncs set this: one HTTP push per contact would make a few thousand rows take minutes (pushAll() sends them in batches). */
    public bool $skipElintOmPush = false;

    /** Set by the contacts API when the API key has Customer Sync switched off: no lead is pushed to ElintOm (voice agent is not affected). */
    public bool $skipLeadPush = false;

    /** Set when a contact is created by a system (store signup, checkout): it must not be phoned by the AI voice agent as a "new contact". */
    public bool $skipVoiceAgent = false;

    /**
     * API usage log: remember what an API call changes on a contact (old value and new value of each field).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function traceApiUpdate(array $data): array
    {
        if (! \App\Models\ApiRequestLogModel::$capture) {
            return $data;
        }
        foreach ((array) ($data['id'] ?? []) as $id) {
            $old = $id ? $this->builder()->where('id', (int) $id)->get()->getRowArray() : null;
            if (! is_array($old)) {
                continue;
            }
            $new = (array) ($data['data'] ?? []);
            $oldCustom = json_decode((string) ($old['custom_fields'] ?? ''), true);
            foreach ((array) ($new['custom_fields'] ?? []) as $key => $value) {
                $new['cf.' . $key] = $value;
                $old['cf.' . $key] = is_array($oldCustom) ? ($oldCustom[$key] ?? '') : '';
            }
            unset($new['custom_fields']);
            \App\Models\ApiRequestLogModel::recordChanges($old, $new);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function traceApiInsert(array $data): array
    {
        $new = (array) ($data['data'] ?? []);
        unset($new['custom_fields']);
        \App\Models\ApiRequestLogModel::recordChanges([], $new);

        return $data;
    }

    /**
     * Create/update the matching lead in ElintOm (only when ElintOm is configured).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function pushToElintOm(array $data): array
    {
        if ($this->skipElintOmPush || $this->skipLeadPush) {
            return $data;
        }
        $ids = $data['id'] ?? [];
        foreach ((array) $ids as $id) {
            if (! $id) {
                continue;
            }
            $row = $this->builder()->select('name, mobile, email, custom_fields, archived_at')->where('id', (int) $id)->get()->getRowArray();
            if ($row) {
                (new \App\Libraries\ElintOmLeadPushService())->push($row);
            }
        }

        return $data;
    }

    /**
     * New contacts go to the AI voice agent, which calls them (only when switched on in Settings → AI Voice Agent).
     * Bulk syncs set skipElintOmPush, so imports/syncs do not trigger calls.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function callWithVoiceAgent(array $data): array
    {
        if ($this->skipElintOmPush || $this->skipVoiceAgent) {
            return $data;
        }
        $service = new \App\Libraries\VoiceAgentLeadService();
        if (! $service->isActive()) {
            return $data;
        }
        foreach ((array) ($data['id'] ?? []) as $id) {
            if (! $id) {
                continue;
            }
            $row = $this->builder()->select('id, name, mobile, email, channel, archived_at')->where('id', (int) $id)->get()->getRowArray();
            if ($row && ($row['channel'] ?? 'whatsapp') === 'whatsapp') {
                $service->push($row);
            }
        }

        return $data;
    }

    /**
     * New contacts get the default value of each defined attribute (Settings → Attributes).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function applyAttributeDefaults(array $data): array
    {
        if (! isset($data['data']) || ! is_array($data['data'])) {
            return $data;
        }
        $fields = $data['data']['custom_fields'] ?? [];
        if (is_string($fields)) {
            $fields = json_decode($fields, true);
        }
        $fields   = is_array($fields) ? $fields : [];
        $withDefs = service('contactAttributes')->withDefaults($fields);
        if ($withDefs !== $fields) {
            $data['data']['custom_fields'] = $withDefs;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function encodeCustomFields(array $data): array
    {
        if (isset($data['data']['custom_fields']) && is_array($data['data']['custom_fields'])) {
            $data['data']['custom_fields'] = json_encode($data['data']['custom_fields']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function decodeCustomFields(array $data): array
    {
        if (! isset($data['data'])) {
            return $data;
        }

        if ($data['singleton'] ?? false) {
            if (isset($data['data']['custom_fields']) && is_string($data['data']['custom_fields'])) {
                $decoded = json_decode($data['data']['custom_fields'], true);
                $data['data']['custom_fields'] = is_array($decoded) ? $decoded : [];
            }

            return $data;
        }

        foreach ($data['data'] as &$row) {
            if (isset($row['custom_fields']) && is_string($row['custom_fields'])) {
                $decoded = json_decode($row['custom_fields'], true);
                $row['custom_fields'] = is_array($decoded) ? $decoded : [];
            }
        }
        unset($row);

        return $data;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByMobile(string $mobile, bool $withDeleted = false): ?array
    {
        $normalized = preg_replace('/\D+/', '', $mobile) ?? $mobile;

        $builder = $this->groupStart()
            ->where('mobile', $mobile)
            ->orWhere('mobile', $normalized)
            ->groupEnd()
            ->where('channel', 'whatsapp');

        if ($withDeleted) {
            $builder->withDeleted();
        }

        $row = $builder->first();

        return is_array($row) ? $row : null;
    }

    /**
     * Find contact by channel + external identity (WA id / IGSID / PSID).
     *
     * @return array<string, mixed>|null
     */
    public function findByChannelExternalId(string $channel, string $externalId, bool $withDeleted = false): ?array
    {
        $channel    = strtolower(trim($channel));
        $externalId = trim($externalId);
        if ($channel === '' || $externalId === '') {
            return null;
        }

        $builder = $this->where('channel', $channel)
            ->where('external_id', $externalId);

        if ($withDeleted) {
            $builder->withDeleted();
        }

        $row = $builder->first();

        return is_array($row) ? $row : null;
    }

    /**
     * Clear the soft-delete flag so a previously removed contact becomes visible again.
     */
    public function restoreContact(int $id): bool
    {
        return $this->db->table($this->table)
            ->where('id', $id)
            ->update([
                $this->deletedField => null,
                $this->updatedField => date('Y-m-d H:i:s'),
            ]);
    }

    /**
     * Upsert contact for any inbox channel.
     *
     * Soft-deleted rows still hold the unique (channel, external_id) key, so they are
     * matched and revived instead of inserted again.
     *
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    public function findOrCreateForChannel(string $channel, string $externalId, array $extra = [], ?bool &$wasCreated = null): array
    {
        $channel    = strtolower(trim($channel)) ?: 'whatsapp';
        $externalId = trim($externalId);
        $wasCreated = false;

        // Meta webhooks identify WhatsApp users by digits only; an API caller may send "+91...".
        // Use digits as the identity and still match older rows saved with a leading "+".
        $plusVariant = null;
        if ($channel === 'whatsapp' && $externalId !== '') {
            $digits = preg_replace('/\D+/', '', $externalId) ?? '';
            if ($digits !== '') {
                $externalId  = $digits;
                $plusVariant = '+' . $digits;
            }
        }

        // Legacy/manually added rows have no external_id, so mobile is the only way to reach them.
        $byMobile = $channel === 'whatsapp' && $externalId !== '';

        $existing = $this->findByChannelExternalId($channel, $externalId);
        if ($existing === null && $plusVariant !== null) {
            $existing = $this->findByChannelExternalId($channel, $plusVariant);
        }
        if ($existing === null && $byMobile) {
            $existing = $this->findByMobile($externalId);
        }
        // Only fall back to soft-deleted rows once no live contact matches.
        if ($existing === null) {
            $existing = $this->findByChannelExternalId($channel, $externalId, true);
        }
        if ($existing === null && $byMobile) {
            $existing = $this->findByMobile($externalId, true);
        }

        if ($existing !== null) {
            $contactId = (int) $existing['id'];
            $revived   = ! empty($existing[$this->deletedField]);

            if ($revived) {
                $this->restoreContact($contactId);
                $existing[$this->deletedField] = null;
            }

            $updates = [];
            if (! empty($extra['name']) && empty($existing['name'])) {
                $updates['name'] = $extra['name'];
            }
            if (empty($existing['channel'])) {
                $updates['channel'] = $channel;
            }
            if (empty($existing['external_id']) && $externalId !== '') {
                // Another row (even a soft-deleted one) may already own this identity; the
                // unique key (channel, external_id) would reject the update.
                $owner = $this->findByChannelExternalId($channel, $externalId, true);
                if ($owner === null || (int) $owner['id'] === $contactId) {
                    $updates['external_id'] = $externalId;
                }
            }
            if ($channel === 'whatsapp' && empty($existing['mobile'])) {
                $updates['mobile'] = $extra['mobile'] ?? $externalId;
            }
            if ($revived && ($existing['status'] ?? '') !== 'active') {
                $updates['status'] = 'active';
            }

            if ($updates !== []) {
                $this->update($contactId, $updates);
                $existing = array_merge($existing, $updates);
            }

            return $existing;
        }

        $row = array_merge([
            'channel'     => $channel,
            'external_id' => $externalId,
            'mobile'      => $channel === 'whatsapp' ? $externalId : ($extra['mobile'] ?? null),
            'name'        => $extra['name'] ?? null,
            'status'      => 'active',
        ], $extra);

        if (empty($row['country']) && ! empty($row['mobile'])) {
            try {
                $matchedCountry = model(\App\Models\CountryModel::class)->detectFromFullPhone($row['mobile']);
                if ($matchedCountry) {
                    $row['country'] = $matchedCountry['name'];
                }
            } catch (\Throwable $e) {
                // Ignore if countries table or model not loaded
            }
        }

        $id         = (int) $this->insert($row);
        $wasCreated = true;
        $created    = $this->find($id);

        return is_array($created) ? $created : array_merge($row, ['id' => $id]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $term, int $limit = 50, int $offset = 0): array
    {
        $builder = $this->builder();

        if ($term !== '') {
            $builder->groupStart()
                ->like('name', $term)
                ->orLike('mobile', $term)
                ->orLike('email', $term)
                ->orLike('notes', $term)
                ->groupEnd();
        }

        return $builder
            ->where('deleted_at', null)
            ->orderBy('name', 'ASC')
            ->limit($limit, $offset)
            ->get()
            ->getResultArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getWithTags(int $contactId): ?array
    {
        $contact = $this->find($contactId);

        if (! is_array($contact)) {
            return null;
        }

        $tags = $this->db->table('contact_tags')
            ->select('tags.*')
            ->join('tags', 'tags.id = contact_tags.tag_id')
            ->where('contact_tags.contact_id', $contactId)
            ->get()
            ->getResultArray();

        $contact['tags'] = $tags;

        return $contact;
    }

    /**
     * @param list<int> $tagIds
     */
    /**
     * Makes the contact's tags exactly $tagIds.
     *
     * @return list<int> the tags the contact did not have before (for the tag_added trigger)
     */
    public function syncTags(int $contactId, array $tagIds): array
    {
        $before = array_map('intval', array_column(
            $this->db->table('contact_tags')->select('tag_id')->where('contact_id', $contactId)->get()->getResultArray(),
            'tag_id'
        ));
        $this->db->table('contact_tags')->where('contact_id', $contactId)->delete();

        if ($tagIds === []) {
            return [];
        }

        $rows = [];
        foreach (array_unique($tagIds) as $tagId) {
            $rows[] = [
                'contact_id' => $contactId,
                'tag_id'     => (int) $tagId,
            ];
        }

        $this->db->table('contact_tags')->insertBatch($rows);

        return array_values(array_diff(array_map('intval', array_unique($tagIds)), $before));
    }
}
