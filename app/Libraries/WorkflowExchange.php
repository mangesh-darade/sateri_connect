<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\AutomationModel;
use App\Models\AutomationRuleModel;
use Throwable;

/**
 * Export workflows to a JSON file and import them back (same or another client).
 */
class WorkflowExchange
{
    private const MAX_WORKFLOWS = 100;
    private const SECRET_KEYS   = '/token|secret|password|authorization|api_?key/i';

    /**
     * @param list<int> $ids empty = all workflows
     *
     * @return array<string, mixed>
     */
    public function export(array $ids = []): array
    {
        $model = model(AutomationModel::class);
        if ($ids !== []) {
            $model->whereIn('id', $ids);
        }

        $list = [];
        foreach ($model->orderBy('id', 'ASC')->findAll(self::MAX_WORKFLOWS) as $row) {
            $rules = [];
            foreach (model(AutomationRuleModel::class)->where('automation_id', (int) $row['id'])->orderBy('step_order', 'ASC')->findAll() as $rule) {
                $config = $rule['config'] ?? [];
                if (is_string($config)) {
                    $config = json_decode($config, true);
                }
                $rules[] = [
                    'step_order'    => (int) ($rule['step_order'] ?? 0),
                    'rule_type'     => (string) ($rule['rule_type'] ?? 'action'),
                    'action_type'   => $rule['action_type'] ?? null,
                    'config'        => is_array($config) ? $config : [],
                    'next_on_true'  => $rule['next_on_true'] ?? null,
                    'next_on_false' => $rule['next_on_false'] ?? null,
                ];
            }
            $list[] = self::withoutSecrets([
                'name'           => (string) $row['name'],
                'channel'        => (string) ($row['channel'] ?? 'whatsapp'),
                'trigger_type'   => (string) $row['trigger_type'],
                'trigger_config' => is_array($row['trigger_config'] ?? null) ? $row['trigger_config'] : null,
                'priority'       => (int) ($row['priority'] ?? 10),
                'flow_graph'     => is_array($row['flow_graph'] ?? null) ? $row['flow_graph'] : null,
                'rules'          => $rules,
            ]);
        }

        return ['type' => 'workflows', 'workflows' => $list];
    }

    /**
     * Passwords and tokens never leave in an export file.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function withoutSecrets(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1) {
                $data[$key] = '';
            } elseif (is_array($value)) {
                $data[$key] = self::withoutSecrets($value);
            }
        }

        return $data;
    }

    /**
     * Every imported workflow starts OFF. Nothing is saved when one of them is invalid.
     *
     * @return array{ok:bool,status:int,message:string,data?:array{ids:list<int>}}
     */
    public function import(string $json, ?int $createdBy): array
    {
        $items = $this->readItems($json);
        if ($items === [] || count($items) > self::MAX_WORKFLOWS) {
            return ['ok' => false, 'status' => 422, 'message' => 'This is not a workflow export file.'];
        }

        $ready = [];
        foreach ($items as $item) {
            $prepared = $this->prepare($item);
            if (is_string($prepared)) {
                return ['ok' => false, 'status' => 422, 'message' => $prepared];
            }
            $prepared['row']['is_active']  = 0;
            $prepared['row']['created_by'] = $createdBy;
            $ready[] = $prepared;
        }

        $db  = db_connect();
        $ids = [];
        try {
            $db->transBegin();
            foreach ($ready as $workflow) {
                $id = model(AutomationModel::class)->insert($workflow['row']);
                if (! $id) {
                    throw new \RuntimeException('workflow insert failed');
                }
                $this->insertRules((int) $id, $workflow['rules']);
                $ids[] = (int) $id;
            }
            if (! $db->transStatus()) {
                throw new \RuntimeException('transaction failed');
            }
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'WorkflowExchange::import save: {msg}', ['msg' => $e->getMessage()]);

            return ['ok' => false, 'status' => 500, 'message' => 'Could not import the file. Try again.'];
        }

        return ['ok' => true, 'status' => 200, 'message' => count($ids) . ' workflow(s) imported. They stay off until you turn them on.', 'data' => ['ids' => $ids]];
    }

    /**
     * Replace one saved workflow with the pasted JSON. It stays on or off as it was.
     *
     * @return array{ok:bool,status:int,message:string}
     */
    public function update(int $id, string $json): array
    {
        $current = model(AutomationModel::class)->find($id);
        if (! is_array($current)) {
            return ['ok' => false, 'status' => 404, 'message' => 'Workflow not found.'];
        }

        $items = $this->readItems($json);
        if (count($items) !== 1 || ! is_array($items[0])) {
            return ['ok' => false, 'status' => 422, 'message' => 'Paste the JSON of one workflow.'];
        }

        $item = self::keepSecrets($items[0], $current);
        $prepared = $this->prepare($item);
        if (is_string($prepared)) {
            return ['ok' => false, 'status' => 422, 'message' => $prepared];
        }

        // Updating from JSON keeps the workflow in its own list (WhatsApp or Email).
        unset($prepared['row']['channel']);

        $db = db_connect();
        try {
            $db->transBegin();
            if (! model(AutomationModel::class)->update($id, $prepared['row'])) {
                throw new \RuntimeException('workflow update failed');
            }
            model(AutomationRuleModel::class)->where('automation_id', $id)->delete();
            $this->insertRules($id, $prepared['rules']);
            if (! $db->transStatus()) {
                throw new \RuntimeException('transaction failed');
            }
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'WorkflowExchange::update: {msg}', ['msg' => $e->getMessage()]);

            return ['ok' => false, 'status' => 500, 'message' => 'Could not update the workflow. Try again.'];
        }

        return ['ok' => true, 'status' => 200, 'message' => 'Workflow updated from JSON.'];
    }

    /**
     * Accepts an export file or the JSON of a single workflow.
     *
     * @return array<int, mixed>
     */
    public function readItems(string $json): array
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return [];
        }
        if (($data['type'] ?? '') === 'workflows') {
            return is_array($data['workflows'] ?? null) ? array_values($data['workflows']) : [];
        }

        return isset($data['trigger_type']) ? [$data] : [];
    }

    /**
     * Exported files have empty passwords and tokens: keep the saved ones.
     *
     * @param array<string, mixed> $item
     * @param array<string, mixed> $current
     *
     * @return array<string, mixed>
     */
    public static function keepSecrets(array $item, array $current): array
    {
        if (is_array($item['trigger_config'] ?? null) && is_array($current['trigger_config'] ?? null)) {
            $item['trigger_config'] = self::fillSecrets($item['trigger_config'], $current['trigger_config']);
        }

        $saved = [];
        foreach ($current['flow_graph']['nodes'] ?? [] as $node) {
            if (is_array($node) && isset($node['id'], $node['data']) && is_array($node['data'])) {
                $saved[(string) $node['id']] = $node['data'];
            }
        }
        foreach ($item['flow_graph']['nodes'] ?? [] as $key => $node) {
            if (is_array($node) && isset($node['id'], $node['data'], $saved[(string) $node['id']]) && is_array($node['data'])) {
                $item['flow_graph']['nodes'][$key]['data'] = self::fillSecrets($node['data'], $saved[(string) $node['id']]);
            }
        }

        return $item;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<array-key, mixed> $saved
     *
     * @return array<array-key, mixed>
     */
    private static function fillSecrets(array $data, array $saved): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value) && is_array($saved[$key] ?? null)) {
                $data[$key] = self::fillSecrets($value, $saved[$key]);
            } elseif ($value === '' && is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1 && isset($saved[$key])) {
                $data[$key] = $saved[$key];
            }
        }

        return $data;
    }

    /**
     * @return array{row:array<string, mixed>,rules:array<int, mixed>}|string the string is the error message
     */
    private function prepare(mixed $item): array|string
    {
        if (! is_array($item) || ! is_string($item['name'] ?? null) || ! is_string($item['trigger_type'] ?? null)
            || trim($item['name']) === '' || preg_match('/^[a-z0-9_]{1,100}$/', $item['trigger_type']) !== 1) {
            return 'A workflow in the JSON has no valid name or trigger.';
        }
        $name  = mb_substr(trim($item['name']), 0, 191);
        $graph = is_array($item['flow_graph'] ?? null) && ! empty($item['flow_graph']['nodes']) ? $item['flow_graph'] : null;
        try {
            if ($graph !== null) {
                $graphs   = new WorkflowGraph();
                $problems = $graphs->validate($graph);
                if ($problems !== []) {
                    return $name . ': ' . implode(' ', $problems);
                }
                $rules = $graphs->toRules($graph);
            } else {
                $rules = is_array($item['rules'] ?? null) ? $item['rules'] : [];
            }
        } catch (Throwable $e) {
            log_message('error', 'WorkflowExchange::prepare graph: {msg}', ['msg' => $e->getMessage()]);

            return $name . ': the workflow design could not be read.';
        }

        return [
            'row'   => [
                'name'           => $name,
                'channel'        => ($item['channel'] ?? 'whatsapp') === 'email' ? 'email' : 'whatsapp',
                'trigger_type'   => $item['trigger_type'],
                'trigger_config' => is_array($item['trigger_config'] ?? null) ? $item['trigger_config'] : null,
                'flow_graph'     => $graph,
                'priority'       => is_numeric($item['priority'] ?? null) ? (int) $item['priority'] : 10,
            ],
            'rules' => $rules,
        ];
    }

    /**
     * @param array<int, mixed> $rules
     */
    private function insertRules(int $automationId, array $rules): void
    {
        $order = 0;
        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            model(AutomationRuleModel::class)->insert([
                'automation_id' => $automationId,
                'step_order'    => (int) ($rule['step_order'] ?? $order),
                'rule_type'     => ($rule['rule_type'] ?? '') === 'condition' ? 'condition' : 'action',
                'action_type'   => is_string($rule['action_type'] ?? null) ? $rule['action_type'] : null,
                'config'        => is_array($rule['config'] ?? null) ? $rule['config'] : [],
                'next_on_true'  => is_numeric($rule['next_on_true'] ?? null) ? (int) $rule['next_on_true'] : null,
                'next_on_false' => is_numeric($rule['next_on_false'] ?? null) ? (int) $rule['next_on_false'] : null,
            ]);
            $order++;
        }
    }
}
