<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ContactModel;
use App\Models\DealModel;
use App\Models\UserModel;

/**
 * Sales pipeline deals. Services return ['ok', 'status', 'message'] and never throw to the controller.
 */
class Deals
{
    public const MAX_VALUE = 9999999999.99;
    public const BOARD_MAX = 400;

    /** stage key => label, in board order. */
    public const STAGES = [
        'new'       => 'New',
        'contacted' => 'Contacted',
        'qualified' => 'Qualified',
        'proposal'  => 'Proposal',
        'won'       => 'Won',
        'lost'      => 'Lost',
    ];

    /**
     * @param array<string, mixed> $input title, value, stage, assigned_to, contact_mobile
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function save(array $input, ?int $id, ?int $userId): array
    {
        $model = model(DealModel::class);
        $old   = $id !== null ? $model->find($id) : null;
        if ($id !== null && $old === null) {
            return ['ok' => false, 'status' => 404, 'message' => 'Deal not found.'];
        }

        $title = trim(mb_substr((string) ($input['title'] ?? ''), 0, 191));
        if ($title === '') {
            return ['ok' => false, 'status' => 422, 'message' => 'Write the deal name.'];
        }

        $valueText = str_replace(',', '', trim((string) ($input['value'] ?? '0')));
        if ($valueText === '') {
            $valueText = '0';
        }
        if (! is_numeric($valueText) || (float) $valueText < 0 || (float) $valueText > self::MAX_VALUE) {
            return ['ok' => false, 'status' => 422, 'message' => 'Enter the value as a number, 0 or more.'];
        }

        $stage = (string) ($input['stage'] ?? 'new');
        if (! isset(self::STAGES[$stage])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Choose a stage from the list.'];
        }

        $assignedTo = (int) ($input['assigned_to'] ?? 0);
        if ($assignedTo > 0 && model(UserModel::class)->where('status', 'active')->find($assignedTo) === null) {
            return ['ok' => false, 'status' => 422, 'message' => 'The person you chose was not found.'];
        }

        $contactId = null;
        $mobile    = trim((string) ($input['contact_mobile'] ?? ''));
        if ($mobile !== '') {
            $contact = model(ContactModel::class)->findByMobile(normalize_phone($mobile));
            if (! is_array($contact)) {
                return ['ok' => false, 'status' => 422, 'message' => 'No contact has that mobile number.'];
            }
            $contactId = (int) $contact['id'];
        }

        $data = ['title' => $title, 'value' => round((float) $valueText, 2), 'stage' => $stage, 'assigned_to' => $assignedTo > 0 ? $assignedTo : null, 'contact_id' => $contactId];
        if ($id === null) {
            $data['created_by'] = $userId;
            $id                 = (int) $model->insert($data);
        } else {
            $model->update($id, $data);
        }
        $this->scoreIfWon($contactId, $stage, is_array($old) ? (string) $old['stage'] : '');

        return ['ok' => true, 'status' => 200, 'message' => 'Saved.', 'data' => ['id' => $id]];
    }

    /**
     * @return array{ok: bool, status: int, message: string}
     */
    public function move(int $id, string $stage): array
    {
        if (! isset(self::STAGES[$stage])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Choose a stage from the list.'];
        }
        $model = model(DealModel::class);
        $deal  = $model->find($id);
        if (! is_array($deal)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Deal not found.'];
        }
        $model->update($id, ['stage' => $stage]);
        $this->scoreIfWon($deal['contact_id'] !== null ? (int) $deal['contact_id'] : null, $stage, (string) $deal['stage']);

        return ['ok' => true, 'status' => 200, 'message' => 'Moved to ' . self::STAGES[$stage] . '.'];
    }

    public function delete(int $id): bool
    {
        $model = model(DealModel::class);
        if ($model->find($id) === null) {
            return false;
        }
        $model->delete($id);

        return true;
    }

    /**
     * Cards for the board and the count and value of each stage (totals come from SQL, not from the cards).
     * Open stages show every deal; won and lost show the last 30 days.
     *
     * @return array{stages: list<array<string, mixed>>}
     */
    public function board(): array
    {
        $db    = db_connect();
        $since = date('Y-m-d H:i:s', time() - 30 * 86400);

        $totals = [];
        // Same rule as the cards: Won and Lost count only the last 30 days.
        $rows   = $db->table('deals')->select('stage, COUNT(*) AS n, COALESCE(SUM(value), 0) AS total')
            ->groupStart()->whereNotIn('stage', ['won', 'lost'])->orWhere('updated_at >=', $since)->groupEnd()
            ->groupBy('stage')->get()->getResultArray();
        foreach ($rows as $r) {
            $totals[(string) $r['stage']] = ['count' => (int) $r['n'], 'total' => (float) $r['total']];
        }

        $cards = $db->table('deals d')
            ->select('d.id, d.title, d.value, d.stage, d.assigned_to, d.contact_id, c.name AS contact_name, c.mobile AS contact_mobile, u.name AS user_name')
            ->join('contacts c', 'c.id = d.contact_id', 'left')
            ->join('users u', 'u.id = d.assigned_to', 'left')
            ->groupStart()->whereNotIn('d.stage', ['won', 'lost'])->orGroupStart()->whereIn('d.stage', ['won', 'lost'])->where('d.updated_at >=', $since)->groupEnd()->groupEnd()
            ->orderBy('d.updated_at', 'DESC')
            ->limit(self::BOARD_MAX)
            ->get()->getResultArray();

        $byStage = [];
        foreach ($cards as $c) {
            $byStage[(string) $c['stage']][] = [
                'id'             => (int) $c['id'],
                'title'          => (string) $c['title'],
                'value'          => number_format((float) $c['value'], 2, '.', ''),
                'stage'          => (string) $c['stage'],
                'assigned_to'    => (int) $c['assigned_to'],
                'user_name'      => (string) ($c['user_name'] ?? ''),
                'contact_id'     => (int) $c['contact_id'],
                'contact_name'   => (string) ($c['contact_name'] ?? ''),
                'contact_mobile' => (string) ($c['contact_mobile'] ?? ''),
            ];
        }

        $stages = [];
        foreach (self::STAGES as $key => $label) {
            $stages[] = [
                'key'   => $key,
                'label' => $label,
                'count' => $totals[$key]['count'] ?? 0,
                'total' => number_format($totals[$key]['total'] ?? 0, 2, '.', ''),
                'deals' => $byStage[$key] ?? [],
            ];
        }

        return ['stages' => $stages];
    }

    /** A deal that newly becomes Won raises the contact's lead score. */
    private function scoreIfWon(?int $contactId, string $stage, string $oldStage): void
    {
        if ($contactId !== null && $contactId > 0 && $stage === 'won' && $oldStage !== 'won') {
            (new LeadScoring())->add($contactId, 'deal_won');
        }
    }
}
