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
            if (is_string($key) && preg_match('/token|secret|password|authorization|api_?key/i', $key) === 1) {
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
        $data  = json_decode($json, true);
        $items = is_array($data) && ($data['type'] ?? '') === 'workflows' && is_array($data['workflows'] ?? null) ? $data['workflows'] : [];
        if ($items === [] || count($items) > self::MAX_WORKFLOWS) {
            return ['ok' => false, 'status' => 422, 'message' => 'This is not a workflow export file.'];
        }

        $graphs = new WorkflowGraph();
        $ready  = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['name'] ?? null) || ! is_string($item['trigger_type'] ?? null)
                || trim($item['name']) === '' || preg_match('/^[a-z0-9_]{1,100}$/', $item['trigger_type']) !== 1) {
                return ['ok' => false, 'status' => 422, 'message' => 'A workflow in the file has no valid name or trigger.'];
            }
            $name  = mb_substr(trim($item['name']), 0, 191);
            $graph = is_array($item['flow_graph'] ?? null) && ! empty($item['flow_graph']['nodes']) ? $item['flow_graph'] : null;
            try {
                if ($graph !== null) {
                    $problems = $graphs->validate($graph);
                    if ($problems !== []) {
                        return ['ok' => false, 'status' => 422, 'message' => $name . ': ' . implode(' ', $problems)];
                    }
                    $rules = $graphs->toRules($graph);
                } else {
                    $rules = is_array($item['rules'] ?? null) ? $item['rules'] : [];
                }
            } catch (Throwable $e) {
                log_message('error', 'WorkflowExchange::import graph: {msg}', ['msg' => $e->getMessage()]);

                return ['ok' => false, 'status' => 422, 'message' => $name . ': the workflow design could not be read.'];
            }
            $ready[] = [
                'row'   => [
                    'name'           => $name,
                    'trigger_type'   => $item['trigger_type'],
                    'trigger_config' => is_array($item['trigger_config'] ?? null) ? $item['trigger_config'] : null,
                    'flow_graph'     => $graph,
                    'is_active'      => 0,
                    'priority'       => is_numeric($item['priority'] ?? null) ? (int) $item['priority'] : 10,
                    'created_by'     => $createdBy,
                ],
                'rules' => $rules,
            ];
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
                $order = 0;
                foreach ($workflow['rules'] as $rule) {
                    if (! is_array($rule)) {
                        continue;
                    }
                    model(AutomationRuleModel::class)->insert([
                        'automation_id' => (int) $id,
                        'step_order'    => (int) ($rule['step_order'] ?? $order),
                        'rule_type'     => ($rule['rule_type'] ?? '') === 'condition' ? 'condition' : 'action',
                        'action_type'   => is_string($rule['action_type'] ?? null) ? $rule['action_type'] : null,
                        'config'        => is_array($rule['config'] ?? null) ? $rule['config'] : [],
                        'next_on_true'  => is_numeric($rule['next_on_true'] ?? null) ? (int) $rule['next_on_true'] : null,
                        'next_on_false' => is_numeric($rule['next_on_false'] ?? null) ? (int) $rule['next_on_false'] : null,
                    ]);
                    $order++;
                }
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
}
