<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\SelfHealingSchema;
use CodeIgniter\Model;

class TemplateModel extends Model
{
    use SelfHealingSchema;

    protected $table            = 'templates';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = true;
    protected $deletedField     = 'deleted_at';
    protected $protectFields    = true;
    protected $allowedFields    = [
        'waba_id',
        'meta_id',
        'name',
        'language',
        'category',
        'template_type',
        'status',
        'rejected_reason',
        'header_type',
        'header_content',
        'body',
        'footer',
        'buttons',
        'variables',
        'raw_payload',
        'synced_at',
        'deleted_at',
        'deleted_key',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    protected $validationRules = [
        'name'          => 'required|max_length[191]',
        'language'      => 'permit_empty|max_length[20]',
        'template_type' => 'permit_empty|in_list[default,carousel]',
        'status'        => 'permit_empty|max_length[50]',
    ];

    protected $validationMessages   = [];
    protected $skipValidation       = false;
    protected $cleanValidationRules = true;

    protected $beforeInsert = ['encodeJsonFields'];
    protected $beforeUpdate = ['encodeJsonFields'];
    protected $afterFind    = ['decodeJsonFields'];

    /**
     * Where a template is still used: campaigns, workflows, keyword replies and sequences.
     * Empty list = safe to delete.
     *
     * @param array<string, mixed> $template
     *
     * @return list<string>
     */
    public function usageOf(array $template): array
    {
        $id   = (int) ($template['id'] ?? 0);
        $name = (string) ($template['name'] ?? '');
        $used = [];

        try {
            if ($this->db->tableExists('campaigns')) {
                foreach ($this->db->table('campaigns')->select('name')->where('template_id', $id)->limit(3)->get()->getResultArray() as $row) {
                    $used[] = 'Campaign "' . $row['name'] . '"';
                }
            }

            if ($this->db->tableExists('automations')) {
                $flow = $this->db->table('automations')->select('name')->groupStart()
                    ->like('flow_graph', '"template_name":' . json_encode($name))
                    ->orLike('flow_graph', '"templateName":' . json_encode($name))
                    ->orLike('flow_graph', '"template_name": ' . json_encode($name))
                    ->groupEnd()->limit(3)->get()->getResultArray();
                foreach ($flow as $row) {
                    $used[] = 'Workflow "' . $row['name'] . '"';
                }
            }

            if ($this->db->tableExists('keywords')) {
                $keywords = $this->db->table('keywords')->select('keyword')
                    ->like('response_type', 'template')
                    ->like('response_payload', json_encode($name))
                    ->limit(3)->get()->getResultArray();
                foreach ($keywords as $row) {
                    $used[] = 'Keyword reply "' . $row['keyword'] . '"';
                }
            }

            if ($this->db->tableExists('sequence_steps') && $this->db->table('sequence_steps')->where('template_name', $name)->countAllResults() > 0) {
                $used[] = 'Sequence step';
            }
        } catch (\Throwable $e) {
            log_message('error', 'Template usage check failed: {msg}', ['msg' => $e->getMessage()]);
            // Cannot prove it is unused, so do not allow the delete.
            $used[] = 'Usage could not be checked';
        }

        return $used;
    }

    /**
     * A normal delete is always a soft delete here, so the name is freed too.
     *
     * @param int|string|list<int|string>|null $id
     */
    public function delete($id = null, bool $purge = false)
    {
        if ($purge || ! is_scalar($id)) {
            return parent::delete($id, $purge);
        }

        return $this->softDelete((int) $id);
    }

    /**
     * Soft delete that also frees the name: deleted_key = id makes the unique keys ignore this row.
     */
    public function softDelete(int $id): bool
    {
        return (bool) $this->update($id, [
            'deleted_at'  => date('Y-m-d H:i:s'),
            'deleted_key' => $id,
        ]);
    }

    /**
     * Brings a deleted template back. False when a live template already uses the same name
     * (the unique key refuses it).
     */
    public function restoreTemplate(int $id): bool
    {
        try {
            $this->builder()->where('id', $id)->update([
                'deleted_at'  => null,
                'deleted_key' => 0,
            ]);

            return $this->db->affectedRows() > 0;
        } catch (\Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate entry') !== false) {
                return false;
            }
            log_message('error', 'Template restore failed: {msg}', ['msg' => $e->getMessage()]);

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function encodeJsonFields(array $data): array
    {
        foreach (['buttons', 'variables', 'raw_payload'] as $field) {
            if (isset($data['data'][$field]) && is_array($data['data'][$field])) {
                $data['data'][$field] = json_encode($data['data'][$field]);
            }
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function decodeJsonFields(array $data): array
    {
        if (! isset($data['data'])) {
            return $data;
        }

        $decodeRow = static function (array &$row): void {
            foreach (['buttons', 'variables', 'raw_payload'] as $field) {
                if (isset($row[$field]) && is_string($row[$field])) {
                    $decoded = json_decode($row[$field], true);
                    $row[$field] = is_array($decoded) ? $decoded : null;
                }
            }
        };

        if ($data['singleton'] ?? false) {
            $decodeRow($data['data']);

            return $data;
        }

        foreach ($data['data'] as &$row) {
            $decodeRow($row);
        }
        unset($row);

        return $data;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByMetaId(string $metaId): ?array
    {
        $row = $this->where('meta_id', $metaId)->first();

        return is_array($row) ? $row : null;
    }

    /**
     * Unique mapping for sync: waba_id + template_id (meta_id).
     *
     * @return array<string, mixed>|null
     */
    public function findByWabaAndMetaId(string $wabaId, string $metaId): ?array
    {
        if ($metaId === '') {
            return null;
        }

        $builder = $this->where('meta_id', $metaId);
        if ($wabaId !== '' && $this->db->fieldExists('waba_id', $this->table)) {
            $builder->groupStart()
                ->where('waba_id', $wabaId)
                ->orWhere('waba_id', null)
                ->orWhere('waba_id', '')
                ->groupEnd();
        }

        $row = $builder->first();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByWabaNameLanguage(string $wabaId, string $name, string $language): ?array
    {
        $builder = $this->where('name', $name)->where('language', $language);
        if ($wabaId !== '' && $this->db->fieldExists('waba_id', $this->table)) {
            $builder->groupStart()
                ->where('waba_id', $wabaId)
                ->orWhere('waba_id', null)
                ->orWhere('waba_id', '')
                ->groupEnd();
        }

        $row = $builder->first();

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getApproved(?string $wabaId = null): array
    {
        $builder = $this->whereIn('status', ['APPROVED', 'approved']);
        if ($wabaId !== null && $wabaId !== '' && $this->db->fieldExists('waba_id', $this->table)) {
            $builder->groupStart()
                ->where('waba_id', $wabaId)
                ->orWhere('waba_id', null)
                ->orWhere('waba_id', '')
                ->groupEnd();
        }

        return $builder->orderBy('name', 'ASC')->findAll();
    }

    /**
     * @return array{APPROVED: int, PENDING: int, REJECTED: int, DISABLED: int, OTHER: int}
     */
    public function countByStatus(?string $wabaId = null): array
    {
        $counts = [
            'APPROVED' => 0,
            'PENDING'  => 0,
            'REJECTED' => 0,
            'DISABLED' => 0,
            'OTHER'    => 0,
        ];

        $builder = $this->builder();
        $builder->where('deleted_at', null);
        if ($wabaId !== null && $wabaId !== '' && $this->db->fieldExists('waba_id', $this->table)) {
            // Strict: only this WABA (do not mix in legacy rows from a previous account).
            $builder->where('waba_id', $wabaId);
        }

        $rows = $builder->select('status')->get()->getResultArray();
        foreach ($rows as $row) {
            $status = strtoupper(trim((string) ($row['status'] ?? '')));
            if ($status === 'APPROVED') {
                $counts['APPROVED']++;
            } elseif (in_array($status, ['PENDING', 'IN_REVIEW', 'INREVIEW', 'IN_PROGRESS', 'INPROGRESS'], true)) {
                $counts['PENDING']++;
            } elseif ($status === 'REJECTED') {
                $counts['REJECTED']++;
            } elseif (in_array($status, ['DISABLED', 'DELETED', 'PAUSED'], true)) {
                $counts['DISABLED']++;
            } else {
                $counts['OTHER']++;
            }
        }

        return $counts;
    }

    /**
     * After a full provider sync, disable local templates for this WABA that the
     * provider did not return. Prevents stale rows (and bad waba_id backfills)
     * from appearing as active for the current account.
     *
     * @param list<string> $seenKeys Keys of "name|language" returned by the provider
     *
     * @return int Number of templates marked DISABLED
     */
    public function disableMissingFromSync(array $seenKeys, ?string $wabaId = null): int
    {
        $seen = [];
        foreach ($seenKeys as $key) {
            $seen[(string) $key] = true;
        }

        if ($seen === []) {
            return 0;
        }

        $builder = $this->builder();
        $builder->where('deleted_at', null);
        if ($wabaId !== null && $wabaId !== '' && $this->db->fieldExists('waba_id', $this->table)) {
            $builder->where('waba_id', $wabaId);
        }

        // Only touch rows that are still "active-ish" — leave already DISABLED alone
        // unless they belong to this WABA and were wrongly associated.
        $rows = $builder->get()->getResultArray();
        $disabled = 0;

        foreach ($rows as $row) {
            $status = strtoupper(trim((string) ($row['status'] ?? '')));
            $key = strtolower(trim((string) ($row['name'] ?? ''))) . '|' . strtolower(trim((string) ($row['language'] ?? '')));
            if ($key === '|' || isset($seen[$key])) {
                continue;
            }

            if ($status === 'DISABLED') {
                continue;
            }

            if ($this->update((int) $row['id'], ['status' => 'DISABLED'])) {
                $disabled++;
            }
        }

        return $disabled;
    }
}
