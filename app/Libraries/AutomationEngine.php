<?php

namespace App\Libraries;

use App\Models\AutomationModel;
use App\Models\AutomationRuleModel;
use App\Models\ContactModel;
use App\Models\NotificationModel;
use Config\Services;
use RuntimeException;
use Throwable;

/**
 * Rule-based automation engine for WhatsApp platform triggers.
 */
class AutomationEngine
{
    /** HTTP step limits: seconds to wait and bytes of the response that are read. */
    public const HTTP_MAX_TIMEOUT    = 15;
    public const HTTP_MAX_BODY_BYTES = 1048576;

    /** An automation can start another one (tag added, ...). The chain stops at this depth. */
    public const MAX_TRIGGER_DEPTH = 3;

    private static int $depth = 0;

    /** How many automations are running inside each other right now (0 = none). */
    public static function triggerDepth(): int
    {
        return self::$depth;
    }

    protected AutomationModel $automations;
    protected AutomationRuleModel $rules;
    protected ContactModel $contacts;
    protected QueueService $queue;
    protected WhatsAppCloudAPI $api;
    protected ActivityLogger $logger;

    public function __construct(
        ?AutomationModel $automations = null,
        ?AutomationRuleModel $rules = null,
        ?ContactModel $contacts = null,
        ?QueueService $queue = null,
        ?WhatsAppCloudAPI $api = null,
        ?ActivityLogger $logger = null
    ) {
        $this->automations = $automations ?? model(AutomationModel::class);
        $this->rules       = $rules ?? model(AutomationRuleModel::class);
        $this->contacts    = $contacts ?? model(ContactModel::class);
        $this->queue       = $queue ?? new QueueService();
        $this->api         = $api ?? new WhatsAppCloudAPI();
        $this->logger      = $logger ?? new ActivityLogger();
    }

    /**
     * Process all active automations matching a trigger type (including UI aliases).
     *
     * @param array<string, mixed> $context
     *
     * @return array{matched: int, executed: int, errors: list<string>}
     */
    public function processTrigger(string $triggerType, array $context = []): array
    {
        $result = ['matched' => 0, 'executed' => 0, 'errors' => []];
        $types  = $this->triggerAliases($triggerType);

        $automations = $this->automations
            ->where('is_active', 1)
            ->whereIn('trigger_type', $types)
            ->orderBy('priority', 'ASC')
            ->findAll();

        foreach ($automations as $automation) {
            $triggerConfig = $this->decodeJson($automation['trigger_config'] ?? null);
            // flow_graph metadata keys must not filter context
            unset($triggerConfig['_flow'], $triggerConfig['flow_graph']);

            if (! $this->matchesTriggerConfig($triggerConfig, $context)) {
                continue;
            }

            $result['matched']++;

            if ($this->isCatchAllReplyCoolingDown((int) $automation['id'], $types, $triggerConfig, $context)) {
                continue;
            }

            // Isolate context per automation so one flow cannot halt or corrupt another
            $isolatedContext = $context;

            try {
                $this->runAutomation((int) $automation['id'], $isolatedContext);
                $result['executed']++;
            } catch (Throwable $e) {
                $msg = sprintf('Automation #%d failed: %s', $automation['id'], $e->getMessage());
                $result['errors'][] = $msg;
                log_message('error', $msg);
            }
        }

        return $result;
    }

    /**
     * WhatsApp policy: an unfiltered "any incoming message → reply" automation must not
     * answer every message (spam / bot loops). Keyword- or condition-based flows are exempt.
     *
     * @param list<string>          $types
     * @param array<string, mixed>  $triggerConfig
     * @param array<string, mixed>  $context
     */
    protected function isCatchAllReplyCoolingDown(int $automationId, array $types, array $triggerConfig, array $context): bool
    {
        $contactId = (int) ($context['contact_id'] ?? 0);
        $minutes   = (int) config(\Config\WhatsApp::class)->catchAllAutoReplyCooldownMinutes;
        if ($contactId <= 0 || $minutes <= 0 || ! in_array('incoming_message', $types, true)) {
            return false;
        }
        if (trim((string) ($triggerConfig['keyword'] ?? '')) !== '' || trim((string) ($triggerConfig['content'] ?? '')) !== ''
            || ! empty($triggerConfig['conditions'])) {
            return false;
        }

        // If automation has custom flow_graph nodes, it's not a generic unconfigured loop
        $auto = $this->automations->find($automationId);
        if ($auto && ! empty($auto['flow_graph'])) {
            $graph = $this->decodeJson($auto['flow_graph']);
            if (! empty($graph['nodes']) && count($graph['nodes']) > 1) {
                return false;
            }
        }

        $hasCondition = $this->rules
            ->where('automation_id', $automationId)
            ->where('rule_type', 'condition')
            ->countAllResults() > 0;
        if ($hasCondition) {
            return false;
        }

        try {
            $key   = 'wa_autoreply_' . md5((string) db_connect()->getDatabase()) . '_' . $automationId . '_' . $contactId;
            $cache = cache();
            if ($cache->get($key)) {
                return true;
            }
            $cache->save($key, 1, $minutes * 60);
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /**
     * UI trigger names ↔ runtime webhook/cron names.
     *
     * @return list<string>
     */
    public function triggerAliases(string $triggerType): array
    {
        $map = [
            'message_received'   => ['message_received', 'incoming_message'],
            'incoming_message'   => ['message_received', 'incoming_message'],
            'keyword'            => ['keyword', 'keyword_matched'],
            'keyword_matched'    => ['keyword', 'keyword_matched'],
            'birthday'           => ['birthday', 'schedule'],
            'schedule'           => ['birthday', 'schedule'],
            'contact_created'    => ['contact_created'],
            'tag_added'          => ['tag_added'],
            'attribute_updated'  => ['attribute_updated', 'attribute_changed'],
            'attribute_changed'  => ['attribute_updated', 'attribute_changed'],
            'campaign_replied'   => ['campaign_replied'],
            'campaign_sent'      => ['campaign_sent'],
            'shopify_event'      => ['shopify_event', 'shopify'],
            'facebook_lead'      => ['facebook_lead', 'facebooklead'],
            'kylas_event_create' => ['kylas_event_create', 'kylas_create'],
            'kylas_event_update' => ['kylas_event_update', 'kylas_update'],
            'pabbly_event'       => ['pabbly_event', 'pabbly'],
            'incoming_webhook'   => ['incoming_webhook', 'incomingwebhook'],
            'messenger'          => ['messenger'],
            'instagram'          => ['instagram'],
            'commerce_event'     => ['commerce_event', 'commerce'],
            'form_response'      => ['form_response', 'lead_form', 'leadform'],
        ];

        return $map[$triggerType] ?? [$triggerType];
    }

    /**
     * Execute an automation's rule graph starting from the first step.
     *
     * @param array<string, mixed> $context
     */
    public function runAutomation(int $automationId, array $context = []): void
    {
        self::$depth++;
        try {
            $this->runAutomationSteps($automationId, $context);
        } finally {
            self::$depth--;
        }
    }

    protected function runAutomationSteps(int $automationId, array $context): void
    {
        $context['automation_id'] = $automationId;
        $context = $this->enrichContactContext($context);

        $rules = $this->rules
            ->where('automation_id', $automationId)
            ->orderBy('step_order', 'ASC')
            ->findAll();

        if ($rules === []) {
            return;
        }

        $byId   = [];
        $byStep = [];
        foreach ($rules as $rule) {
            $byId[(int) $rule['id']] = $rule;
            $byStep[(int) $rule['step_order']] = $rule;
        }

        $current = $rules[0];
        $guard   = 0;

        while ($current !== null && $guard < 100) {
            $guard++;
            $config = $this->decodeJson($current['config'] ?? null);
            $type   = (string) ($current['rule_type'] ?? 'action');

            if ($type === 'condition') {
                $config['_preset']  = (string) ($current['action_type'] ?? $config['preset'] ?? '');
                $config['_rule_id'] = (int) ($current['id'] ?? 0);
                $passed = $this->evaluateCondition($config, $context);
                $nextRef = $passed
                    ? ($current['next_on_true'] ?? null)
                    : ($current['next_on_false'] ?? null);

                $current = $this->resolveNext($rules, $byId, $byStep, $current, $nextRef);
                continue;
            }

            $actionType = $this->normalizeActionType((string) ($current['action_type'] ?? ''));
            unset($context['_action_failed'], $context['_http_status'], $context['_stop_automation'], $context['_await_reply'], $context['_await_images'], $context['_paused_for_images']);
            try {
                $this->executeAction($actionType, $config, $context);
            } catch (Throwable $ae) {
                $context['_action_failed'] = true;
                log_message('error', 'Action {action} failed in automation #{id}: {msg}', [
                    'action' => $actionType,
                    'id'     => $automationId,
                    'msg'    => $ae->getMessage(),
                ]);
            }

            // Delay (and similar) pause the graph; resume via automation_delayed_jobs.
            if (! empty($context['_stop_automation'])) {
                if (! empty($context['_await_reply'])) {
                    $this->scheduleAwaitReply($automationId, $current, $context);
                } elseif (! empty($context['_await_images'])) {
                    $this->scheduleAwaitImages($automationId, $current, $context);
                } elseif (empty($context['_delay_scheduled']) && ! empty($context['_delayed_until'])) {
                    $this->scheduleDelayedResume(
                        $automationId,
                        $current,
                        $context,
                        (string) $context['_delayed_until']
                    );
                }
                break;
            }

            if (! empty($current['next_on_false']) && ! empty($context['_action_failed'])) {
                $nextRef = $current['next_on_false'];
            } else {
                $nextRef = $current['next_on_true'] ?? null;
            }
            $current = $this->resolveNext($rules, $byId, $byStep, $current, $nextRef);
        }
    }

    /**
     * Resume an automation from a specific rule (used by delayed jobs).
     *
     * @param array<string, mixed> $context
     */
    public function resumeFromRule(int $automationId, ?int $resumeRuleId, array $context = []): void
    {
        $context['automation_id'] = $automationId;
        $context = $this->enrichContactContext($context);

        $rules = $this->rules
            ->where('automation_id', $automationId)
            ->orderBy('step_order', 'ASC')
            ->findAll();

        if ($rules === []) {
            return;
        }

        $byId   = [];
        $byStep = [];
        foreach ($rules as $rule) {
            $byId[(int) $rule['id']] = $rule;
            $byStep[(int) $rule['step_order']] = $rule;
        }

        $current = null;
        if ($resumeRuleId === null && empty($context['_resume_step_order'])) {
            // Terminal delay — do not restart the graph from step 1.
            return;
        }
        if ($resumeRuleId !== null && isset($byId[$resumeRuleId])) {
            $current = $byId[$resumeRuleId];
        } elseif ($resumeRuleId !== null && isset($byStep[$resumeRuleId])) {
            // Legacy jobs may have stored step_order instead of rule id.
            $current = $byStep[$resumeRuleId];
        } elseif (! empty($context['_resume_step_order']) && isset($byStep[(int) $context['_resume_step_order']])) {
            $current = $byStep[(int) $context['_resume_step_order']];
        } else {
            // Fallback: rule IDs may have been regenerated when canvas was saved
            foreach ($rules as $candidate) {
                if (($candidate['action_type'] ?? '') !== 'delay') {
                    $current = $candidate;
                    break;
                }
            }
            if ($current === null && ! empty($rules)) {
                $current = $rules[0];
            }
        }

        $guard = 0;
        while ($current !== null && $guard < 100) {
            $guard++;
            $config = $this->decodeJson($current['config'] ?? null);
            $type   = (string) ($current['rule_type'] ?? 'action');

            if ($type === 'condition') {
                $config['_preset']  = (string) ($current['action_type'] ?? $config['preset'] ?? '');
                $config['_rule_id'] = (int) ($current['id'] ?? 0);
                $passed = $this->evaluateCondition($config, $context);
                $nextRef = $passed
                    ? ($current['next_on_true'] ?? null)
                    : ($current['next_on_false'] ?? null);
                $current = $this->resolveNext($rules, $byId, $byStep, $current, $nextRef);
                continue;
            }

            $actionType = $this->normalizeActionType((string) ($current['action_type'] ?? ''));
            unset($context['_action_failed'], $context['_http_status'], $context['_stop_automation'], $context['_delay_scheduled'], $context['_await_reply'], $context['_await_images'], $context['_paused_for_images']);
            try {
                $this->executeAction($actionType, $config, $context);
            } catch (Throwable $ae) {
                $context['_action_failed'] = true;
                log_message('error', 'Action {action} failed in resumeFromRule #{id}: {msg}', [
                    'action' => $actionType,
                    'id'     => $automationId,
                    'msg'    => $ae->getMessage(),
                ]);
            }

            if (! empty($context['_stop_automation'])) {
                if (! empty($context['_await_reply'])) {
                    $this->scheduleAwaitReply($automationId, $current, $context);
                } elseif (! empty($context['_await_images'])) {
                    $this->scheduleAwaitImages($automationId, $current, $context);
                } elseif (empty($context['_delay_scheduled']) && ! empty($context['_delayed_until'])) {
                    $this->scheduleDelayedResume($automationId, $current, $context, (string) $context['_delayed_until']);
                }
                break;
            }

            if (! empty($current['next_on_false']) && ! empty($context['_action_failed'])) {
                $nextRef = $current['next_on_false'];
            } else {
                $nextRef = $current['next_on_true'] ?? null;
            }
            $current = $this->resolveNext($rules, $byId, $byStep, $current, $nextRef);
        }
    }

    /**
     * @param list<array<string, mixed>>          $rules
     * @param array<int, array<string, mixed>>    $byId
     * @param array<int, array<string, mixed>>    $byStep
     * @param array<string, mixed>                $current
     *
     * @return array<string, mixed>|null
     */
    protected function resolveNext(array $rules, array $byId, array $byStep, array $current, mixed $nextRef): ?array
    {
        if ($nextRef === null || $nextRef === '') {
            if (! empty($this->decodeJson($current['config'] ?? null)['_graph_end'])) {
                return null;
            }

            return $this->nextSequential($rules, $current);
        }

        $ref = (int) $nextRef;
        if (isset($byId[$ref])) {
            return $byId[$ref];
        }
        if (isset($byStep[$ref])) {
            return $byStep[$ref];
        }

        return $this->nextSequential($rules, $current);
    }

    protected function normalizeActionType(string $actionType): string
    {
        return match ($actionType) {
            'webhook' => 'webhook_call',
            'http' => 'http_request',
            'note', 'add_note' => 'add_note',
            'response_message', 'responseMessage', 'responsemessage',
            'cheerio_action', 'action', 'sendtext' => 'send_text',
            'system_initiated', 'systemInitiated', 'systeminitiated' => 'system_initiated',
            'collect_images', 'collectImages', 'collectimages' => 'collect_images',
            'ask_question', 'askQuestion', 'askquestion', 'user_input', 'userInput' => 'ask_question',
            'send_media', 'sendMedia', 'sendmedia' => 'send_media',
            'send_wa_template', 'sendTemplate' => 'send_template',
            'cheerio_addtolabel', 'addtolabel', 'add_to_label' => 'add_tag',
            'cheerio_removefromlabel', 'removefromlabel', 'remove_from_label' => 'remove_tag',
            'cheerio_timedelay', 'timedelay', 'time_delay' => 'delay',
            'cheerio_updateattribute', 'updateattribute' => 'set_attribute',
            'cheerio_assignagent', 'assignagent' => 'assign_agent',
            'send_email', 'sendemail', 'email' => 'send_email',
            'update_chat_status', 'updatechatstatus', 'chat_status' => 'update_chat_status',
            'assign_bot', 'assignbot', 'cheerio_assignchattobot' => 'assign_bot',
            'ai_call', 'aicall', 'voice_call', 'voicecall', 'ai_voice_call' => 'ai_call',
            default => $actionType,
        };
    }

    /**
     * Evaluate IF / ELSE style conditions.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    public function evaluateCondition(array $config, array $context): bool
    {
        $preset = strtolower((string) ($config['_preset'] ?? $config['preset'] ?? $config['type'] ?? ''));
        if ($preset !== '') {
            $config = $this->expandConditionPreset($preset, $config, $context);
        }

        $operator = strtolower((string) ($config['operator'] ?? $config['op'] ?? 'equals'));
        $field    = (string) ($config['field'] ?? '');
        $expected = $config['value'] ?? null;
        $actual   = $this->resolveField($field, $context);

        // has_tag special: field may be empty
        if ($operator === 'has_tag' || $preset === 'has_tag') {
            $tagId = (int) ($config['tag_id'] ?? $expected ?? 0);
            $contactId = (int) ($context['contact_id'] ?? 0);
            if ($contactId <= 0 || $tagId <= 0) {
                return false;
            }
            $count = db_connect()->table('contact_tags')
                ->where(['contact_id' => $contactId, 'tag_id' => $tagId])
                ->countAllResults();

            return $count > 0;
        }

        // A/B split: "true" is branch A. Sticky per contact + node, so a contact re-entering the flow gets the same branch.
        if ($preset === 'ab_split') {
            $percent   = max(1, min(99, (int) (($config['value'] ?? '') !== '' ? $config['value'] : 50)));
            $contactId = (int) ($context['contact_id'] ?? 0);
            if ($contactId <= 0) {
                return random_int(1, 100) <= $percent;
            }
            $seed = $contactId . ':' . (int) ($context['automation_id'] ?? 0) . ':' . (int) ($config['_rule_id'] ?? 0);

            return crc32($seed) % 100 < $percent;
        }

        // Office hours: "true" while Settings > Business hours says the team is working.
        if ($preset === 'business_hours') {
            return (new BusinessHours())->isOpen();
        }

        if ($preset === 'within_window') {
            $contact = $context['contact'] ?? null;
            if (! is_array($contact) && ! empty($context['contact_id'])) {
                $contact = $this->contacts->find((int) $context['contact_id']);
            }
            $last = is_array($contact) ? ($contact['last_reply_at'] ?? null) : ($context['last_reply_at'] ?? null);

            return function_exists('is_within_24h_window') && is_within_24h_window($last);
        }

        return match ($operator) {
            'equals', 'eq', '==' => $this->looseEquals($actual, $expected),
            'not_equals', 'neq', '!=' => ! $this->looseEquals($actual, $expected),
            'contains' => is_string($actual) && is_string($expected)
                && str_contains(mb_strtolower((string) $actual), mb_strtolower((string) $expected)),
            'contains_word' => is_string($actual) && is_string($expected)
                && KeywordMatcher::matches((string) $actual, (string) $expected, 'contains'),
            'not_contains' => is_string($actual) && is_string($expected)
                && ! str_contains(mb_strtolower((string) $actual), mb_strtolower((string) $expected)),
            'starts_with' => is_string($actual) && is_string($expected)
                && str_starts_with(mb_strtolower((string) $actual), mb_strtolower((string) $expected)),
            'gt', '>' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'gte', '>=' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'lt', '<' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'lte', '<=' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'in' => is_array($expected) && in_array($actual, $expected, false),
            'empty' => $actual === null || $actual === '' || $actual === [],
            'not_empty' => ! ($actual === null || $actual === '' || $actual === []),
            'and' => $this->evaluateComposite($config['conditions'] ?? [], $context, true),
            'or' => $this->evaluateComposite($config['conditions'] ?? [], $context, false),
            default => false,
        };
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    protected function expandConditionPreset(string $preset, array $config, array $context): array
    {
        return match ($preset) {
            'message_contains' => [
                'operator' => 'contains_word',
                'field'    => 'content',
                'value'    => $config['value'] ?? '',
            ] + $config,
            'message_equals' => [
                'operator' => 'equals',
                'field'    => 'content',
                'value'    => $config['value'] ?? '',
            ] + $config,
            'caption_contains' => [
                'operator' => 'contains_word',
                'field'    => 'content',
                'value'    => $config['value'] ?? '',
            ] + $config,
            'message_type' => [
                'operator' => 'equals',
                'field'    => 'message_type',
                'value'    => $config['value'] ?? 'text',
            ] + $config,
            'contact_status' => [
                'operator' => 'equals',
                'field'    => 'contact.status',
                'value'    => $config['value'] ?? 'active',
            ] + $config,
            'attribute_condition' => [
                'operator' => strtolower((string) ($config['operator'] ?? 'equals')),
                'field'    => (static function (array $config): string {
                    $attr = trim((string) ($config['attribute'] ?? $config['field'] ?? ''));
                    if ($attr !== '' && ! str_contains($attr, '.')) {
                        return 'contact.' . $attr;
                    }

                    return $attr;
                })($config),
                'value'    => $config['value'] ?? '',
            ] + $config,
            'has_tag', 'within_window', 'business_hours' => $config,
            default => $config,
        };
    }

    /**
     * Execute a single automation action.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    public function executeAction(string $actionType, array $config, array &$context): void
    {
        $contactId = (int) ($context['contact_id'] ?? 0);

        switch ($actionType) {
            case 'send_template':
            case 'system_initiated':
                if ($contactId <= 0) {
                    throw new RuntimeException($actionType . ' requires contact_id in context.');
                }
                $templateName = (string) ($config['template_name'] ?? $config['name'] ?? '');
                $language     = (string) ($config['language'] ?? 'en');
                $components   = is_array($config['components'] ?? null) ? $config['components'] : [];
                $variables    = is_array($config['variables'] ?? null) ? array_filter($config['variables'], static fn ($v) => trim((string) $v) !== '') : [];
                if ($variables !== []) {
                    $values = [];
                    foreach ($variables as $key => $source) {
                        $values[(string) $key] = trim($this->interpolate((string) $source, $context));
                    }
                    $contactRow = is_array($context['contact'] ?? null) ? $context['contact'] : ($this->contacts->find($contactId) ?? []);
                    try {
                        $components = service('campaignService')->templateComponentsForContact($templateName, $language, $values, $contactRow, $components);
                    } catch (RuntimeException $e) {
                        $context['_action_failed'] = true;
                        log_message('warning', 'Workflow template {tpl} skipped for contact {id}: {msg}', ['tpl' => $templateName, 'id' => $contactId, 'msg' => $e->getMessage()]);
                        break;
                    }
                }
                $this->queue->enqueue($contactId, 'template', [
                    'template_name' => $templateName,
                    'language'      => $language,
                    'components'    => $components,
                ], null, (int) ($config['priority'] ?? 3));
                break;

            case 'send_text':
                if ($contactId <= 0) {
                    throw new RuntimeException('send_text requires contact_id in context.');
                }
                if (self::questionOptions($config) !== []) {
                    $this->askQuestion($config, $context);
                    break;
                }
                $text  = $this->interpolate((string) ($config['text'] ?? $config['body'] ?? ''), $context);
                $media = trim($this->interpolate((string) ($config['media_url'] ?? ''), $context));
                if ($media !== '' && preg_match('#^https?://#i', $media)) {
                    $this->queue->enqueue($contactId, 'image', [
                        'link'    => $media,
                        'caption' => $text !== '' ? $text : null,
                    ], null, (int) ($config['priority'] ?? 3));
                    break;
                }
                $this->queue->enqueue($contactId, 'text', [
                    'text' => $text,
                ], null, (int) ($config['priority'] ?? 3));
                break;

            case 'collect_images':
                if ($contactId <= 0) {
                    throw new RuntimeException('collect_images requires contact_id in context.');
                }
                $contact = $this->contacts->find($contactId);
                $fields  = [];
                if (is_array($contact)) {
                    $raw = $contact['custom_fields'] ?? [];
                    if (is_string($raw)) {
                        $decoded = json_decode($raw, true);
                        $fields  = is_array($decoded) ? $decoded : [];
                    } elseif (is_array($raw)) {
                        $fields = $raw;
                    }
                }
                $count  = max(1, (int) ($config['count'] ?? $config['max_images'] ?? 1));
                $prompt = $this->interpolate((string) ($config['prompt'] ?? $config['text'] ?? ''), $context);
                $fields['_await_images'] = [
                    'automation_id' => (int) ($context['automation_id'] ?? 0),
                    'count'         => $count,
                    'collected'     => [],
                    'prompt'        => $prompt,
                    'at'            => date('c'),
                ];
                $this->contacts->update($contactId, ['custom_fields' => $fields]);
                if ($prompt !== '') {
                    $this->queue->enqueue($contactId, 'text', [
                        'text' => $prompt,
                    ], null, (int) ($config['priority'] ?? 3));
                }
                // Pause the flow here: it continues when enough images arrived (handleAwaitedImage) or on timeout.
                $context['_paused_for_images'] = true;
                $context['_await_images']      = true;
                $context['_stop_automation']   = true;
                break;

            case 'delay':
                $seconds = (int) ($config['seconds'] ?? 0);
                if ($seconds <= 0 && isset($config['minutes'])) {
                    $seconds = (int) $config['minutes'] * 60;
                }
                if ($seconds <= 0) {
                    $seconds = (int) ($config['delay'] ?? 60);
                }
                $seconds = max(1, $seconds);
                if ($contactId > 0 && ! empty($config['follow_up'])) {
                    $followUp = is_array($config['follow_up']) ? $config['follow_up'] : [];
                    $type     = (string) ($followUp['message_type'] ?? 'text');
                    $this->queue->enqueue(
                        $contactId,
                        $type,
                        $followUp,
                        null,
                        (int) ($config['priority'] ?? 5),
                        date('Y-m-d H:i:s', time() + $seconds)
                    );
                }
                $context['_delayed_until']   = date('Y-m-d H:i:s', time() + $seconds);
                $context['_stop_automation'] = true;
                break;

            case 'assign_agent':
                if ($contactId > 0) {
                    $agentId = (int) ($config['user_id'] ?? $config['agent_id'] ?? 0);
                    $this->contacts->update($contactId, ['assigned_to' => $agentId ?: null]);
                    db_connect()->table('conversations')
                        ->where('contact_id', $contactId)
                        ->update(['assigned_to' => $agentId ?: null]);
                }
                break;

            case 'ai_call':
                if ($contactId > 0) {
                    $this->aiCall($contactId, $config, $context);
                }
                break;

            case 'assign_bot':
                if ($contactId > 0) {
                    $channel = strtolower((string) ($context['channel'] ?? 'whatsapp')) ?: 'whatsapp';
                    $payload = [
                        'status'      => \App\Libraries\InboxStatus::CHATBOT,
                        'assigned_to' => null,
                    ];
                    if (db_connect()->fieldExists('intervened_at', 'conversations')) {
                        $payload['intervened_at'] = null;
                    }
                    $conv = model(\App\Models\ConversationModel::class)->findOrCreateForContact($contactId, $channel);
                    model(\App\Models\ConversationModel::class)->update((int) $conv['id'], $payload);
                    $this->contacts->update($contactId, ['assigned_to' => null]);
                }
                break;

            case 'update_chat_status':
                if ($contactId > 0) {
                    $status  = \App\Libraries\InboxStatus::normalize((string) ($config['status'] ?? $config['value'] ?? 'open'));
                    if (! \App\Libraries\InboxStatus::isWritable($status)) {
                        $status = \App\Libraries\InboxStatus::OPEN;
                    }
                    $channel = strtolower((string) ($context['channel'] ?? 'whatsapp')) ?: 'whatsapp';
                    $conv    = model(\App\Models\ConversationModel::class)->findOrCreateForContact($contactId, $channel);
                    $payload = ['status' => $status];
                    if ($status === \App\Libraries\InboxStatus::INTERVENED
                        && db_connect()->fieldExists('intervened_at', 'conversations')) {
                        $payload['intervened_at'] = date('Y-m-d H:i:s');
                    }
                    model(\App\Models\ConversationModel::class)->update((int) $conv['id'], $payload);
                }
                break;

            case 'send_email':
                $this->sendContactEmail($config, $context);
                break;

            case 'add_tag':
                $tagId = (int) ($config['tag_id'] ?? 0);
                if ($tagId <= 0) {
                    $tagId = $this->resolveTagId((string) ($config['tag_name'] ?? $config['labelName'] ?? ''));
                }
                $this->syncTag($contactId, $tagId, true);
                break;

            case 'remove_tag':
                $tagId = (int) ($config['tag_id'] ?? 0);
                if ($tagId <= 0) {
                    $tagId = $this->resolveTagId((string) ($config['tag_name'] ?? $config['labelName'] ?? ''));
                }
                $this->syncTag($contactId, $tagId, false);
                break;

            case 'set_attribute':
                if ($contactId <= 0) {
                    break;
                }
                $this->saveContactAttribute(
                    $contactId,
                    trim((string) ($config['attribute'] ?? '')),
                    $this->interpolate((string) ($config['text'] ?? $config['value'] ?? $config['attributeNewValue'] ?? ''), $context),
                    $context
                );
                break;

            case 'set_attributes':
                if ($contactId <= 0) {
                    break;
                }
                foreach ($this->bulkAttributeRows($config) as $row) {
                    $this->saveContactAttribute($contactId, $row['attribute'], $this->interpolate($row['value'], $context), $context);
                }
                break;

            case 'ai_reply':
                if ($contactId <= 0) {
                    break;
                }
                $this->aiReply($contactId, $config, $context);
                break;

            case 'ask_question':
                $this->askQuestion($config, $context);
                break;

            case 'send_media':
                if ($contactId <= 0) {
                    throw new RuntimeException('send_media requires contact_id in context.');
                }
                $mediaType = strtolower((string) ($config['media_type'] ?? 'image'));
                $url       = trim($this->interpolate((string) ($config['media_url'] ?? $config['url'] ?? ''), $context));
                if (! in_array($mediaType, ['image', 'video', 'document'], true) || $url === '') {
                    throw new RuntimeException('Send media needs a media type (image / video / document) and a public media URL.');
                }
                $caption = $this->interpolate((string) ($config['caption'] ?? $config['text'] ?? ''), $context);
                $payload = ['link' => $url, 'caption' => $caption !== '' ? $caption : null];
                if ($mediaType === 'document') {
                    $payload['filename'] = trim((string) ($config['filename'] ?? '')) ?: (basename((string) parse_url($url, PHP_URL_PATH)) ?: 'document');
                }
                $this->queue->enqueue($contactId, $mediaType, $payload, null, (int) ($config['priority'] ?? 3));
                break;

            case 'webhook_call':
            case 'http_request':
                $this->httpRequest($config, $context);
                break;

            case 'add_note':
                if ($contactId > 0) {
                    $note = $this->interpolate((string) ($config['text'] ?? $config['note'] ?? $config['value'] ?? ''), $context);
                    if ($note !== '') {
                        model(\App\Models\InternalNoteModel::class)->skipValidation(true)->insert([
                            'contact_id'  => $contactId,
                            'user_id'     => (int) ($config['user_id'] ?? $context['user_id'] ?? 1) ?: 1,
                            'note'        => $note,
                            'is_internal' => 1,
                        ]);
                    }
                }
                break;

            case 'email_notification':
                $this->sendEmailNotification($config, $context);
                break;

            case 'notify_team':
                $this->notifyTeam($config, $context);
                break;

            case 'create_task':
                if ($contactId > 0) {
                    if (! is_array($context['contact'] ?? null)) {
                        $context['contact'] = $this->contacts->find($contactId) ?? [];
                    }
                    $title = trim($this->interpolate((string) ($config['title'] ?? ''), $context));
                    if ($title === '') {
                        $title = trim('Follow up ' . $this->interpolate('{{contact.name}}', $context));
                    }
                    $minutes  = max(0, (int) ($config['due_days'] ?? 0)) * 1440 + max(0, (int) ($config['due_hours'] ?? 0)) * 60;
                    $assignee = (int) ($config['user_id'] ?? 0);
                    if ($assignee <= 0) {
                        $contact  = $this->contacts->find($contactId);
                        $assignee = (int) ($contact['assigned_to'] ?? 0);
                    }
                    model(\App\Models\ContactTaskModel::class)->insert([
                        'contact_id'  => $contactId,
                        'title'       => mb_substr($title, 0, 191),
                        'due_at'      => date('Y-m-d H:i:s', time() + $minutes * 60),
                        'assigned_to' => $assignee > 0 ? $assignee : null,
                        'status'      => 'open',
                    ]);
                }
                break;

            case 'set_deal_stage':
                if ($contactId > 0) {
                    if (! is_array($context['contact'] ?? null)) {
                        $context['contact'] = $this->contacts->find($contactId) ?? [];
                    }
                    $this->setDealStage($config, $context, $contactId);
                }
                break;

            default:
                // Cheerio / unknown nodes that still carry outbound text should reply
                $fallbackText = trim((string) ($config['text'] ?? $config['message'] ?? $config['body'] ?? ''));
                if ($contactId > 0 && $fallbackText !== '') {
                    $this->queue->enqueue($contactId, 'text', [
                        'text' => $this->interpolate($fallbackText, $context),
                    ], null, (int) ($config['priority'] ?? 3));
                    break;
                }
                log_message('warning', 'Unknown automation action: {type}', ['type' => $actionType]);
        }
    }

    /**
     * Process delayed / scheduled automation follow-ups already in the queue
     * and time-based triggers (e.g. birthday). Returns number of triggers processed.
     */
    public function processPending(): int
    {
        $count = 0;
        $count += $this->processDelayedJobs();
        $count += $this->processAwaitingTimeouts();
        $count += $this->processBirthdayTriggers();

        return $count;
    }

    /**
     * Resume workflows paused on Delay nodes.
     */
    public function processDelayedJobs(): int
    {
        $db = db_connect();
        if (! $db->tableExists('automation_delayed_jobs')) {
            return 0;
        }

        $now  = date('Y-m-d H:i:s');

        // Reclaim jobs stuck in 'processing' status for > 5 minutes (worker crash / timeout)
        $db->table('automation_delayed_jobs')
            ->where('status', 'processing')
            ->where('updated_at <', date('Y-m-d H:i:s', time() - 300))
            ->update(['status' => 'pending', 'updated_at' => $now]);

        $jobs = $db->table('automation_delayed_jobs')
            ->where('status', 'pending')
            ->where('run_at <=', $now)
            ->orderBy('run_at', 'ASC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $count = 0;
        foreach ($jobs as $job) {
            $jobId = (int) $job['id'];
            // Claim atomically — skip if another worker already took it
            $db->table('automation_delayed_jobs')
                ->where('id', $jobId)
                ->where('status', 'pending')
                ->update(['status' => 'processing', 'updated_at' => $now]);
            if ($db->affectedRows() !== 1) {
                continue;
            }

            try {
                $context = $this->decodeJson($job['context_json'] ?? null);
                $context['contact_id'] = (int) ($job['contact_id'] ?? $context['contact_id'] ?? 0);
                unset($context['_stop_automation'], $context['_delayed_until'], $context['_delay_scheduled']);
                $resumeRuleId = isset($job['resume_rule_id']) && $job['resume_rule_id'] !== null && $job['resume_rule_id'] !== ''
                    ? (int) $job['resume_rule_id']
                    : null;
                $this->resumeFromRule((int) $job['automation_id'], $resumeRuleId, $context);
                $db->table('automation_delayed_jobs')->where('id', $jobId)->update([
                    'status'     => 'done',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $count++;
            } catch (Throwable $e) {
                $db->table('automation_delayed_jobs')->where('id', $jobId)->update([
                    'status'     => 'failed',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                log_message('error', 'Delayed automation job #{id} failed: {msg}', [
                    'id'  => $jobId,
                    'msg' => $e->getMessage(),
                ]);
            }
        }

        // Flush outbound message queue immediately so follow-up messages go out in real-time
        if ($count > 0) {
            try {
                $this->queue->processBatch(30);
            } catch (Throwable $qe) {
                log_message('error', 'Post-delay queue flush error: {msg}', ['msg' => $qe->getMessage()]);
            }
        }

        return $count;
    }

    protected function processBirthdayTriggers(): int
    {
        // Time-based birthday trigger for contacts celebrating today
        $today = date('m-d');
        $contacts = db_connect()->table('contacts')
            ->where('status', 'active')
            ->where('deleted_at', null)
            ->where("DATE_FORMAT(birthday, '%m-%d')", $today)
            ->get()
            ->getResultArray();

        $count = 0;
        foreach ($contacts as $contact) {
            $contactId = (int) $contact['id'];
            $cacheKey  = 'automation_birthday_' . $contactId . '_' . date('Y-m-d');

            if (cache()->get($cacheKey)) {
                continue;
            }

            // Persistent dedupe across workers / cache flush
            $already = db_connect()->table('activity_logs')
                ->where('module', 'automations')
                ->where('action', 'birthday')
                ->like('metadata', '"contact_id":' . $contactId, 'both')
                ->where('created_at >=', date('Y-m-d 00:00:00'))
                ->countAllResults();

            if ($already > 0) {
                cache()->save($cacheKey, 1, 86400);
                continue;
            }

            $this->processTrigger('birthday', [
                'contact_id' => $contactId,
                'contact'    => $contact,
            ]);

            $this->logger->log('birthday', 'automations', 'Birthday automation fired', [
                'contact_id' => $contactId,
                'date'       => date('Y-m-d'),
            ]);
            cache()->save($cacheKey, 1, 86400);
            $count++;
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $currentRule Delay rule row
     * @param array<string, mixed> $context
     */
    protected function scheduleDelayedResume(int $automationId, array $currentRule, array $context, string $runAt): void
    {
        $db = db_connect();
        if (! $db->tableExists('automation_delayed_jobs')) {
            return;
        }

        $resumeRuleId = null;
        $rules = $this->rules
            ->where('automation_id', $automationId)
            ->orderBy('step_order', 'ASC')
            ->findAll();
        $byId   = [];
        $byStep = [];
        foreach ($rules as $rule) {
            $byId[(int) $rule['id']] = $rule;
            $byStep[(int) $rule['step_order']] = $rule;
        }
        $resumeStepOrder = null;
        $next = $this->resolveNext($rules, $byId, $byStep, $currentRule, $currentRule['next_on_true'] ?? null);
        if (is_array($next)) {
            $resumeRuleId = (int) $next['id'];
            $resumeStepOrder = (int) ($next['step_order'] ?? 0);
        }

        // Strip non-serializable / control keys
        $ctx = $context;
        if ($resumeStepOrder !== null) {
            $ctx['_resume_step_order'] = $resumeStepOrder;
        }
        unset(
            $ctx['_stop_automation'],
            $ctx['_delayed_until'],
            $ctx['_delay_scheduled'],
            $ctx['_action_failed'],
            $ctx['_paused_for_images'],
            $ctx['_current_rule']
        );

        $db->table('automation_delayed_jobs')->insert([
            'automation_id'  => $automationId,
            'contact_id'     => (int) ($context['contact_id'] ?? 0) ?: null,
            'resume_rule_id' => $resumeRuleId,
            'context_json'   => json_encode($ctx),
            'run_at'         => $runAt,
            'status'         => 'pending',
            'created_at'     => date('Y-m-d H:i:s'),
            'updated_at'     => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Core fields (name, email…) update the contact row; anything else goes into custom_fields.
     * Keeps the running context in sync for later nodes in the same run.
     *
     * @param array<string, mixed> $context
     */
    /**
     * "AI call" node: ask the AI voice agent to phone the contact. Skips (and writes why in a contact note) when the voice
     * agent is off, the contact opted out, has no phone, was already sent in 24 hours or the hourly cap is reached.
     * An optional WhatsApp heads-up ("notice") is sent only when the call was accepted.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function aiCall(int $contactId, array $config, array &$context): void
    {
        try {
            $contact = $this->contacts->find($contactId);
            if (! is_array($contact)) {
                return;
            }
            $source = trim($this->interpolate((string) ($config['source'] ?? ''), $context));
            $res    = (new VoiceAgentLeadService())->callNow($contact, $source !== '' ? $source : 'workflow');

            if ($res['ok']) {
                $notice = trim($this->interpolate((string) ($config['notice'] ?? ''), $context));
                if ($notice !== '') {
                    $this->queue->enqueue($contactId, 'text', ['text' => $notice], null, (int) ($config['priority'] ?? 3));
                }
            } else {
                log_message('notice', 'AI call node skipped for contact #{id}: {msg}', ['id' => $contactId, 'msg' => $res['message']]);
            }

            // A note only when it tells the team something: not for "voice agent is off" (every pass of every flow) or a repeat
            // inside the same 24 hours.
            if (! in_array($res['code'], ['off', 'already', 'archived'], true)) {
                model(\App\Models\InternalNoteModel::class)->skipValidation(true)->insert([
                    'contact_id'  => $contactId,
                    'user_id'     => (int) ($config['user_id'] ?? $context['user_id'] ?? 1) ?: 1,
                    'note'        => ($res['ok'] ? 'AI call requested. ' : 'AI call not requested. ') . $res['message'],
                    'is_internal' => 1,
                ]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'AI call node failed for contact #{id}: {msg}', ['id' => $contactId, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * AI Reply node: Gemini answers the customer's last message. Same safety gate as the global AI bot
     * (opt-out, 24h window, human takeover, cooldown, consecutive cap) plus the WhatsApp consent check.
     * A skipped reply is not a failure: the flow simply moves on.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function aiReply(int $contactId, array $config, array &$context): void
    {
        try {
            $ai = service('aiService');
            if (! $ai->isConfigured()) {
                log_message('notice', 'AI Reply node skipped for contact #{id}: AI is not configured.', ['id' => $contactId]);

                return;
            }
            $contact = $this->contacts->find($contactId);
            if (! is_array($contact)) {
                return;
            }
            $channel      = (string) ($context['channel'] ?? 'whatsapp');
            $conversation = model(\App\Models\ConversationModel::class)->findOrCreateForContact($contactId, $channel);
            $conversation = is_array($conversation) ? $conversation : [];
            $userMessage  = trim((string) ($context['content'] ?? $context['text'] ?? ''));

            $consent = service('whatsAppConsent')->eligibility($contact, \App\Libraries\WhatsAppConsentService::KIND_SESSION);
            if (empty($consent['ok'])) {
                return;
            }
            $gate = $ai->canReply($contact, $conversation, $userMessage);
            if (empty($gate['allowed'])) {
                log_message('notice', 'AI Reply node skipped for contact #{id}: {reason}', ['id' => $contactId, 'reason' => $gate['reason'] ?? '']);

                return;
            }
            $recent = array_reverse(model(\App\Models\MessageModel::class)->where('contact_id', $contactId)->orderBy('id', 'DESC')->findAll(4));
            $reply  = $ai->generateReply($userMessage, $contact, $conversation, $recent, (string) ($config['text'] ?? ''));
            if ($reply === null || trim($reply) === '') {
                return;
            }
            $this->queue->enqueue($contactId, 'text', ['text' => $reply], null, (int) ($config['priority'] ?? 3));
        } catch (\Throwable $e) {
            log_message('error', 'AI Reply node failed for contact #{id}: {msg}', ['id' => $contactId, 'msg' => $e->getMessage()]);
        }
    }

    /**
     * Rows of a bulk "Update attributes" action; rows without an attribute are skipped.
     *
     * @param array<string, mixed> $config
     *
     * @return list<array{attribute: string, value: string}>
     */
    public function bulkAttributeRows(array $config): array
    {
        $rows = [];
        foreach ((array) ($config['attributes'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $attr = trim((string) ($row['attribute'] ?? ''));
            if ($attr !== '') {
                $rows[] = ['attribute' => $attr, 'value' => (string) ($row['value'] ?? $row['text'] ?? '')];
            }
        }

        return $rows;
    }

    protected function saveContactAttribute(int $contactId, string $attr, string $value, array &$context): void
    {
        if ($contactId <= 0 || $attr === '') {
            return;
        }
        if (! isset($context['attributes']) || ! is_array($context['attributes'])) {
            $context['attributes'] = [];
        }
        if (! isset($context['contact']) || ! is_array($context['contact'])) {
            $context['contact'] = [];
        }

        if ($attr !== 'mobile' && preg_match(ContactAttributeService::KEY_PATTERN, $attr)) {
            try {
                $value = service('contactAttributes')->setContactValue($contactId, $attr, $value);
            } catch (\InvalidArgumentException $e) {
                $context['_action_failed'] = true;
                log_message('warning', 'Workflow attribute "{attr}" not saved for contact #{id}: {msg}', ['attr' => $attr, 'id' => $contactId, 'msg' => $e->getMessage()]);

                return;
            }
            $fresh = $this->contacts->find($contactId);
            if (is_array($fresh)) {
                $context['contact']['custom_fields'] = $fresh['custom_fields'] ?? [];
            }
        } elseif ($attr === 'mobile') {
            $this->contacts->update($contactId, [$attr => $value !== '' ? $value : null]);
        } else {
            $contact = $this->contacts->find($contactId);
            $raw     = is_array($contact) ? ($contact['custom_fields'] ?? []) : [];
            $fields  = is_string($raw) ? (json_decode($raw, true) ?: []) : (is_array($raw) ? $raw : []);
            $fields[$attr] = $value;
            $this->contacts->update($contactId, ['custom_fields' => $fields]);
            $context['contact']['custom_fields'] = $fields;
        }

        $context['contact'][$attr]    = $value;
        $context['attributes'][$attr] = $value;
        $context[$attr]               = $value;
    }

    /**
     * Options configured on an Ask question node, keyed by port id (opt_1, opt_2…).
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, string>
     */
    public static function questionOptions(array $config): array
    {
        $raw = $config['options'] ?? [];
        if (is_string($raw)) {
            $raw = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        }
        $options = [];
        foreach ((array) $raw as $label) {
            $label = trim((string) (is_array($label) ? ($label['title'] ?? $label['text'] ?? '') : $label));
            if ($label !== '' && count($options) < 10) {
                $options['opt_' . (count($options) + 1)] = $label;
            }
        }

        // Ask question "free text" has reply_type=text and must not branch.
        // Response message / Send text omit reply_type and use the option list.
        $replyType = array_key_exists('reply_type', $config) ? (string) $config['reply_type'] : '';

        return $replyType === 'text' ? [] : $options;
    }

    /**
     * Send the question (text, up to 3 buttons, or a list of up to 10 options) and pause for the reply.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function askQuestion(array $config, array &$context, string $prefix = ''): void
    {
        $contactId = (int) ($context['contact_id'] ?? 0);
        if ($contactId <= 0) {
            throw new RuntimeException('Ask question requires contact_id in context.');
        }
        $question = trim($this->interpolate((string) ($config['text'] ?? $config['question'] ?? ''), $context));
        if ($question === '') {
            throw new RuntimeException('Ask question node has no question text.');
        }
        // Don't repeat the same sentence when the retry prefix equals the question text.
        $body     = ($prefix !== '' && strcasecmp(trim($prefix), $question) !== 0) ? $prefix . "\n\n" . $question : $question;
        $options  = $this->questionOptions($config);
        $replyType = (string) ($config['reply_type'] ?? '');
        $header   = $this->interactiveImageHeader($config, $context);

        if ($options === []) {
            $this->queue->enqueue($contactId, 'text', ['text' => $body], null, 2);
        } elseif ($replyType === 'list' || count($options) > 3) {
            $rows = [];
            foreach ($options as $id => $label) {
                $rows[] = ['id' => $id, 'title' => mb_substr($label, 0, 24)];
            }
            $this->queue->enqueue($contactId, 'interactive_list', [
                'body'        => $body,
                'button_text' => mb_substr(trim((string) ($config['list_button'] ?? '')) ?: 'Choose', 0, 20),
                'sections'    => [['title' => 'Options', 'rows' => $rows]],
                'header'      => $header,
            ], null, 2);
        } else {
            $buttons = [];
            foreach ($options as $id => $label) {
                $buttons[] = ['id' => $id, 'title' => mb_substr($label, 0, 20)];
            }
            $this->queue->enqueue($contactId, 'interactive_buttons', [
                'body'    => $body,
                'buttons' => $buttons,
                'header'  => $header,
            ], null, 2);
        }

        $context['_await_reply']     = true;
        $context['_stop_automation'] = true;
    }

    /**
     * Optional https image shown above a button or list message.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     *
     * @return array{type: string, image: array{link: string}}|null
     */
    protected function interactiveImageHeader(array $config, array $context): ?array
    {
        $media = trim($this->interpolate((string) ($config['media_url'] ?? ''), $context));
        if ($media === '' || preg_match('#^https?://#i', $media) !== 1) {
            return null;
        }

        return ['type' => 'image', 'image' => ['link' => $media]];
    }

    /**
     * Park the run until the contact replies (or the timeout passes). One open question per contact.
     *
     * @param array<string, mixed> $askRule
     * @param array<string, mixed> $context
     */
    protected function scheduleAwaitReply(int $automationId, array $askRule, array $context): void
    {
        $db        = db_connect();
        $contactId = (int) ($context['contact_id'] ?? 0);
        if ($contactId <= 0 || ! $db->tableExists('automation_delayed_jobs')) {
            return;
        }
        $config  = $this->decodeJson($askRule['config'] ?? null);
        $minutes = min(10080, max(1, (int) ($config['timeout_minutes'] ?? 1440)));
        $now     = date('Y-m-d H:i:s');

        $db->table('automation_delayed_jobs')
            ->where('contact_id', $contactId)
            ->where('status', 'awaiting_reply')
            ->update(['status' => 'cancelled', 'updated_at' => $now]);

        $ctx = $context;
        unset($ctx['_stop_automation'], $ctx['_await_reply'], $ctx['_delayed_until'], $ctx['_delay_scheduled'], $ctx['_action_failed'], $ctx['_current_rule']);

        $db->table('automation_delayed_jobs')->insert([
            'automation_id'  => $automationId,
            'contact_id'     => $contactId,
            'resume_rule_id' => (int) $askRule['id'],
            'context_json'   => json_encode($ctx),
            'run_at'         => date('Y-m-d H:i:s', time() + $minutes * 60),
            'status'         => 'awaiting_reply',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
    }

    /**
     * "Collect images" step: wait for the customer's pictures. The job is closed by handleAwaitedImage
     * (enough images) or by processAwaitingTimeouts.
     *
     * @param array<string, mixed> $collectRule
     * @param array<string, mixed> $context
     */
    protected function scheduleAwaitImages(int $automationId, array $collectRule, array $context): void
    {
        $db        = db_connect();
        $contactId = (int) ($context['contact_id'] ?? 0);
        if ($contactId <= 0 || ! $db->tableExists('automation_delayed_jobs')) {
            return;
        }
        $config  = $this->decodeJson($collectRule['config'] ?? null);
        $minutes = min(10080, max(1, (int) ($config['timeout_minutes'] ?? 1440)));
        $now     = date('Y-m-d H:i:s');

        $db->table('automation_delayed_jobs')
            ->where('contact_id', $contactId)
            ->where('status', 'awaiting_images')
            ->update(['status' => 'cancelled', 'updated_at' => $now]);

        $ctx = $context;
        unset($ctx['_stop_automation'], $ctx['_await_images'], $ctx['_paused_for_images'], $ctx['_delayed_until'], $ctx['_delay_scheduled'], $ctx['_action_failed'], $ctx['_current_rule']);
        $ctx['_images_wanted'] = max(1, (int) ($config['count'] ?? $config['max_images'] ?? 1));
        $ctx['images']         = [];

        $db->table('automation_delayed_jobs')->insert([
            'automation_id'  => $automationId,
            'contact_id'     => $contactId,
            'resume_rule_id' => (int) $collectRule['id'],
            'context_json'   => json_encode($ctx),
            'run_at'         => date('Y-m-d H:i:s', time() + $minutes * 60),
            'status'         => 'awaiting_images',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
    }

    /**
     * Inbound image for a contact whose flow waits at "Collect images". Counts it; when enough images
     * arrived the flow continues with {{images}} and {{image_count}}. Returns true when the image was consumed.
     *
     * @param array{message_id?: int, media_id?: string, media_url?: string} $inbound
     */
    public function handleAwaitedImage(int $contactId, array $inbound): bool
    {
        $db = db_connect();
        if ($contactId <= 0 || ! $db->tableExists('automation_delayed_jobs')) {
            return false;
        }
        $job = $db->table('automation_delayed_jobs')
            ->where('contact_id', $contactId)
            ->where('status', 'awaiting_images')
            ->where('run_at >', date('Y-m-d H:i:s'))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        if (! is_array($job)) {
            return false;
        }

        $jobId = (int) $job['id'];
        $db->table('automation_delayed_jobs')->where('id', $jobId)->where('status', 'awaiting_images')
            ->update(['status' => 'processing', 'updated_at' => date('Y-m-d H:i:s')]);
        if ($db->affectedRows() !== 1) {
            return false;
        }

        try {
            $context = $this->decodeJson($job['context_json'] ?? null);
            $images  = is_array($context['images'] ?? null) ? $context['images'] : [];
            $images[] = array_filter([
                'message_id' => (int) ($inbound['message_id'] ?? 0),
                'media_id'   => (string) ($inbound['media_id'] ?? ''),
                'media_url'  => (string) ($inbound['media_url'] ?? ''),
            ], static fn ($v) => $v !== '' && $v !== 0);
            $context['images']      = $images;
            $context['image_count'] = count($images);
            $wanted = max(1, (int) ($context['_images_wanted'] ?? 1));

            if (count($images) < $wanted) {
                $db->table('automation_delayed_jobs')->where('id', $jobId)->update([
                    'context_json' => json_encode($context),
                    'status'       => 'awaiting_images',
                    'updated_at'   => date('Y-m-d H:i:s'),
                ]);

                return true;
            }

            $db->table('automation_delayed_jobs')->where('id', $jobId)->update(['status' => 'done', 'updated_at' => date('Y-m-d H:i:s')]);
            $this->clearImageMarker($contactId);
            $context['contact_id']    = $contactId;
            $context['automation_id'] = (int) $job['automation_id'];
            $rule = $this->rules->find((int) $job['resume_rule_id']);
            if (is_array($rule)) {
                $this->continueAfter((int) $job['automation_id'], $rule, $rule['next_on_true'] ?? null, $context);
            }
        } catch (Throwable $e) {
            $db->table('automation_delayed_jobs')->where('id', $jobId)->update(['status' => 'failed', 'updated_at' => date('Y-m-d H:i:s')]);
            log_message('error', 'Collect images job #{id} failed: {msg}', ['id' => $jobId, 'msg' => $e->getMessage()]);
        }

        return true;
    }

    /** The old "waiting for images" note kept on the contact's custom fields is removed when the wait ends. */
    protected function clearImageMarker(int $contactId): void
    {
        $contact = $this->contacts->find($contactId);
        if (! is_array($contact)) {
            return;
        }
        $fields = $contact['custom_fields'] ?? [];
        if (is_string($fields)) {
            $fields = json_decode($fields, true);
        }
        if (is_array($fields) && isset($fields['_await_images'])) {
            unset($fields['_await_images']);
            $this->contacts->update($contactId, ['custom_fields' => $fields]);
        }
    }

    /**
     * Inbound message for a contact with an open Ask question: validate, save to the attribute,
     * and continue on the chosen option's branch. Returns true when the message was consumed.
     *
     * @param array{content?: string, reply_id?: string, message_type?: string, message_id?: int} $inbound
     */
    public function handleAwaitedReply(int $contactId, array $inbound): bool
    {
        $db = db_connect();
        if ($contactId <= 0 || ! $db->tableExists('automation_delayed_jobs')) {
            return false;
        }
        $job = $db->table('automation_delayed_jobs')
            ->where('contact_id', $contactId)
            ->where('status', 'awaiting_reply')
            ->where('run_at >', date('Y-m-d H:i:s'))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        $replyId = (string) ($inbound['reply_id'] ?? '');
        if (is_array($job) && $replyId !== '') {
            // A button/list tap that is not an option of the open question (e.g. a later "Response message"
            // waiting for text) may belong to an older, already answered question.
            $openRule = $this->rules->find((int) $job['resume_rule_id']);
            $openOpts = is_array($openRule) ? self::questionOptions($this->decodeJson($openRule['config'] ?? null)) : [];
            if (! isset($openOpts[$replyId]) && ($reopened = $this->reopenAnsweredQuestion($contactId, $replyId)) !== null) {
                $db->table('automation_delayed_jobs')->where('id', (int) $job['id'])->where('status', 'awaiting_reply')
                    ->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
                $job = $reopened;
            }
        } elseif (! is_array($job)) {
            $job = $this->reopenAnsweredQuestion($contactId, $replyId);
            if (! is_array($job)) {
                return false;
            }
        }

        $jobId = (int) $job['id'];

        // If the workflow is disabled or missing, cancel the question lock and allow normal flows
        $auto = $this->automations->find((int) $job['automation_id']);
        if (! $auto || empty($auto['is_active'])) {
            $db->table('automation_delayed_jobs')->where('id', $jobId)->update([
                'status'     => 'cancelled',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            return false;
        }

        // A typed "back" / "menu" / "exit" (or any keyword another workflow listens for) while a question is open
        // is not an answer: drop the question and let the normal keyword workflows handle the message.
        if ($this->isEscapeMessage($job, $inbound)) {
            $db->table('automation_delayed_jobs')->where('id', $jobId)->where('status', 'awaiting_reply')
                ->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);

            return false;
        }

        $db->table('automation_delayed_jobs')->where('id', $jobId)->where('status', 'awaiting_reply')
            ->update(['status' => 'processing', 'updated_at' => date('Y-m-d H:i:s')]);
        if ($db->affectedRows() !== 1) {
            return false;
        }

        $finish = static function (string $status) use ($db, $jobId): void {
            $db->table('automation_delayed_jobs')->where('id', $jobId)->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        };

        try {
            $rule = $this->rules->find((int) $job['resume_rule_id']);
            if (! is_array($rule)) {
                $finish('failed');

                return false;
            }
            $config  = $this->decodeJson($rule['config'] ?? null);
            $context = $this->decodeJson($job['context_json'] ?? null);
            $context['contact_id']    = $contactId;
            $context['automation_id'] = (int) $job['automation_id'];
            $context = $this->enrichContactContext($context);

            $text    = trim((string) ($inbound['content'] ?? ''));
            $options = $this->questionOptions($config);
            $optId   = $options !== [] ? $this->matchOption($options, (string) ($inbound['reply_id'] ?? ''), $text) : null;
            $answer  = $optId !== null ? $options[$optId] : $text;
            $valid   = $options !== [] ? $optId !== null : $this->isValidAnswer($answer, (string) ($config['validation'] ?? 'any'));
            $saveAs  = trim((string) ($config['save_as'] ?? $config['attribute'] ?? ''));
            $typeErr = '';
            if ($valid && $saveAs !== '' && preg_match(ContactAttributeService::KEY_PATTERN, $saveAs)) {
                $typed = service('contactAttributes')->normalizeValue($saveAs, $answer);
                $valid = $typed['ok'];
                $typeErr = $typed['error'];
            }

            if (! $valid) {
                $tries = (int) ($context['_ask_tries'] ?? 0) + 1;
                if ($tries <= max(0, (int) ($config['max_retries'] ?? 1))) {
                    $context['_ask_tries'] = $tries;
                    $retry = trim((string) ($config['retry_text'] ?? ''))
                        ?: ($typeErr !== '' ? $typeErr : ($options !== [] ? 'Please choose one of the options below.' : 'That does not look right. Please try again.'));
                    $this->askQuestion($config, $context, $retry);
                    $finish('done');
                    $this->scheduleAwaitReply((int) $job['automation_id'], $rule, $context);

                    return true;
                }
                $finish('done');
                unset($context['_ask_tries']);
                $context['_ask_invalid'] = true;
                $this->continueAfter((int) $job['automation_id'], $rule, $rule['next_on_false'] ?? null, $context);

                return true;
            }

            unset($context['_ask_tries']);
            $this->saveContactAttribute($contactId, $saveAs, $answer, $context);
            $answer = (string) ($context['attributes'][$saveAs] ?? $answer);
            $context['answer']       = $answer;
            $context['answer_id']    = $optId;
            $finish('done');

            $routes  = is_array($config['routes'] ?? null) ? $config['routes'] : [];
            $nextRef = $optId !== null ? ($routes[$optId] ?? null) : ($rule['next_on_true'] ?? null);
            $this->continueAfter((int) $job['automation_id'], $rule, $nextRef, $context);
        } catch (Throwable $e) {
            $finish('failed');
            log_message('error', 'Ask question reply failed (job #{id}): {msg}', ['id' => $jobId, 'msg' => $e->getMessage()]);
        }

        return true;
    }

    /**
     * Tap on an old button/list message after its question was already answered:
     * reopen the contact's latest answered question (last 24h) when the tapped id is one of its options.
     *
     * @return array<string, mixed>|null the new awaiting_reply job row
     */
    protected function reopenAnsweredQuestion(int $contactId, string $replyId): ?array
    {
        if ($replyId === '') {
            return null;
        }
        $db   = db_connect();
        $last = $db->table('automation_delayed_jobs')
            ->where('contact_id', $contactId)
            ->where('status', 'done')
            ->where('updated_at >', date('Y-m-d H:i:s', time() - 86400))
            ->orderBy('id', 'DESC')
            ->get(1)
            ->getRowArray();
        if (! is_array($last)) {
            return null;
        }
        $rule = $this->rules->find((int) $last['resume_rule_id']);
        if (! is_array($rule) || ! isset($this->questionOptions($this->decodeJson($rule['config'] ?? null))[$replyId])) {
            return null;
        }

        $now = date('Y-m-d H:i:s');
        $db->table('automation_delayed_jobs')->insert([
            'automation_id'  => $last['automation_id'],
            'contact_id'     => $contactId,
            'resume_rule_id' => $last['resume_rule_id'],
            'context_json'   => $last['context_json'],
            'run_at'         => date('Y-m-d H:i:s', time() + 3600),
            'status'         => 'awaiting_reply',
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);

        return $db->table('automation_delayed_jobs')->where('id', (int) $db->insertID())->get(1)->getRowArray() ?: null;
    }

    /**
     * Button / list id first, then the option label or its number ("2").
     *
     * @param array<string, string> $options
     */
    protected function matchOption(array $options, string $replyId, string $text): ?string
    {
        if ($replyId !== '' && isset($options[$replyId])) {
            return $replyId;
        }
        $needle = mb_strtolower(trim($text));
        if ($needle === '') {
            return null;
        }
        foreach ($options as $id => $label) {
            if (mb_strtolower($label) === $needle || mb_strtolower(mb_substr($label, 0, 24)) === $needle) {
                return $id;
            }
        }
        if (ctype_digit($needle) && isset($options['opt_' . (int) $needle])) {
            return 'opt_' . (int) $needle;
        }

        return null;
    }

    /**
     * True when a typed message (not a button/list tap) is not an option of the open question and is either an
     * exit word or matches the keyword trigger of another active workflow.
     *
     * @param array<string, mixed> $job
     * @param array<string, mixed> $inbound
     */
    protected function isEscapeMessage(array $job, array $inbound): bool
    {
        $text = trim((string) ($inbound['content'] ?? ''));
        if ($text === '' || (string) ($inbound['reply_id'] ?? '') !== '') {
            return false;
        }
        $rule    = $this->rules->find((int) ($job['resume_rule_id'] ?? 0));
        $options = is_array($rule) ? self::questionOptions($this->decodeJson($rule['config'] ?? null)) : [];
        if ($options !== [] && $this->matchOption($options, '', $text) !== null) {
            return false; // a real answer
        }
        if (KeywordMatcher::matches($text, 'exit, quit, stop, cancel, end', 'exact')) {
            return true;
        }
        if ($options === []) {
            return false; // free-text questions keep every typed answer
        }
        foreach ($this->automations->where('is_active', 1)->where('id !=', (int) ($job['automation_id'] ?? 0))
            ->whereIn('trigger_type', $this->triggerAliases('incoming_message'))->findAll() as $auto) {
            $cfg = $this->decodeJson($auto['trigger_config'] ?? null);
            $kw  = trim((string) ($cfg['keyword'] ?? ''));
            if ($kw !== '' && KeywordMatcher::matches($text, $kw, (string) ($cfg['match_type'] ?? 'contains'))) {
                return true;
            }
        }

        return false;
    }

    public function isValidAnswer(string $answer, string $validation): bool
    {
        $answer = trim($answer);
        if ($answer === '') {
            return false;
        }

        return match ($validation) {
            'number' => is_numeric(str_replace([',', ' '], '', $answer)),
            'email'  => filter_var($answer, FILTER_VALIDATE_EMAIL) !== false,
            'phone'  => preg_match('/^\+?[0-9][0-9\s\-]{6,18}$/', $answer) === 1,
            default  => true,
        };
    }

    /**
     * Continue the graph after an Ask question on a specific branch. An unconnected branch ends the run.
     *
     * @param array<string, mixed> $fromRule
     * @param array<string, mixed> $context
     */
    protected function continueAfter(int $automationId, array $fromRule, mixed $nextRef, array $context): void
    {
        if ($nextRef === null || $nextRef === '') {
            return;
        }
        $rules  = $this->rules->where('automation_id', $automationId)->orderBy('step_order', 'ASC')->findAll();
        $byId   = [];
        $byStep = [];
        foreach ($rules as $r) {
            $byId[(int) $r['id']]            = $r;
            $byStep[(int) $r['step_order']] = $r;
        }
        $next = $this->resolveNext($rules, $byId, $byStep, $fromRule, $nextRef);
        if (is_array($next)) {
            $this->resumeFromRule($automationId, (int) $next['id'], $context);
        }
    }

    /**
     * Open questions past their timeout continue on the "No reply" branch (or just close).
     */
    public function processAwaitingTimeouts(): int
    {
        $db = db_connect();
        if (! $db->tableExists('automation_delayed_jobs')) {
            return 0;
        }
        $jobs = $db->table('automation_delayed_jobs')
            ->whereIn('status', ['awaiting_reply', 'awaiting_images'])
            ->where('run_at <=', date('Y-m-d H:i:s'))
            ->orderBy('run_at', 'ASC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $count = 0;
        foreach ($jobs as $job) {
            $jobId = (int) $job['id'];
            $db->table('automation_delayed_jobs')->where('id', $jobId)->where('status', $job['status'])
                ->update(['status' => 'processing', 'updated_at' => date('Y-m-d H:i:s')]);
            if ($db->affectedRows() !== 1) {
                continue;
            }
            $status = 'expired';
            try {
                $rule = $this->rules->find((int) $job['resume_rule_id']);
                if (is_array($rule) && ! empty($rule['next_on_false'])) {
                    $context = $this->decodeJson($job['context_json'] ?? null);
                    $context['contact_id'] = (int) $job['contact_id'];
                    $context['_ask_timed_out'] = true;
                    if ($job['status'] === 'awaiting_images') {
                        $context['_images_timed_out'] = true;
                        $this->clearImageMarker((int) $job['contact_id']);
                    }
                    unset($context['_ask_tries']);
                    $this->continueAfter((int) $job['automation_id'], $rule, $rule['next_on_false'], $context);
                }
                $count++;
            } catch (Throwable $e) {
                $status = 'failed';
                log_message('error', 'Ask question timeout job #{id} failed: {msg}', ['id' => $jobId, 'msg' => $e->getMessage()]);
            }
            $db->table('automation_delayed_jobs')->where('id', $jobId)->update(['status' => $status, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return $count;
    }

    /**
     * Send email to contact (or explicit `to`) via EmailProvider.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function sendContactEmail(array $config, array &$context): void
    {
        $to = trim((string) ($config['to'] ?? ''));
        if ($to === '') {
            $contact = $context['contact'] ?? null;
            if (! is_array($contact) && ! empty($context['contact_id'])) {
                $contact = $this->contacts->find((int) $context['contact_id']);
            }
            $to = is_array($contact) ? trim((string) ($contact['email'] ?? '')) : '';
        }
        $to = $this->interpolate($to, $context);
        $subject = $this->interpolate((string) ($config['subject'] ?? 'Message'), $context);
        $body    = $this->interpolate((string) ($config['text'] ?? $config['body'] ?? $config['message'] ?? ''), $context);

        if ($to === '' || $body === '') {
            $context['_action_failed'] = true;
            log_message('warning', 'send_email skipped: missing to/body');

            return;
        }

        $suppressed = (new EmailSuppressionService())->reasonFor($to, true);
        if ($suppressed !== null) {
            log_message('info', 'Automation send_email skipped: {to} is {reason}', ['to' => $to, 'reason' => $suppressed]);

            return;
        }

        $unsubUrl = EmailTracking::unsubscribeUrl(0);
        $isHtml   = $body !== strip_tags($body);
        $body     = EmailTracking::applyMarketingFooter($body, $unsubUrl, $isHtml);

        $result = service('emailProvider')->send($to, $subject, $body, [
            'unsubscribe_url' => $unsubUrl,
            'html'            => $isHtml,
            'purpose'         => \App\Models\EmailSenderModel::PURPOSE_MARKETING,
            'provider'        => (string) ($config['provider'] ?? ''),
        ]);
        if (! ($result['ok'] ?? false)) {
            $context['_action_failed'] = true;
            log_message('error', 'Automation send_email failed: {debug}', ['debug' => $result['message'] ?? 'unknown']);
        }
    }

    /**
     * @param array<string, mixed> $triggerConfig
     * @param array<string, mixed> $context
     */
    protected function matchesTriggerConfig(array $triggerConfig, array $context): bool
    {
        if ($triggerConfig === []) {
            return true;
        }

        $structured = $this->isStructuredTriggerQuery($triggerConfig);

        if (isset($triggerConfig['query']) && is_string($triggerConfig['query']) && trim($triggerConfig['query']) !== '') {
            $parsed = $this->parseQueryString($triggerConfig['query']);
            if ($parsed === null || ! $this->evaluateCondition($parsed, $context)) {
                return false;
            }
        }

        if (isset($triggerConfig['conditions']) && is_array($triggerConfig['conditions'])) {
            $passed = $this->evaluateCondition([
                'operator'   => $triggerConfig['logic'] ?? 'and',
                'conditions' => $triggerConfig['conditions'],
            ], $context);
            if (! $passed) {
                return false;
            }
        }

        if (isset($triggerConfig['field']) || isset($triggerConfig['operator'])) {
            if (! $this->evaluateCondition($triggerConfig, $context)) {
                return false;
            }
        }

        foreach ($triggerConfig as $key => $value) {
            if (in_array($key, [
                'logic', 'conditions', '_flow', 'flow_graph', 'query',
                'label', 'prompt', 'description', 'message', 'help', 'help_text',
                'adName', 'labelName', 'match_type',
            ], true)) {
                continue;
            }
            if ($structured && in_array($key, ['field', 'operator', 'op', 'value'], true)) {
                continue;
            }
            if ($value === null || $value === '') {
                continue;
            }
            if ($key === 'keyword' || $key === 'content') {
                $hay = (string) ($context['content'] ?? $context['text'] ?? $context['keyword'] ?? '');
                if (! KeywordMatcher::matches($hay, (string) $value, (string) ($triggerConfig['match_type'] ?? 'contains'))) {
                    return false;
                }
                continue;
            }
            // Attribute trigger filters are strict: clearing a value must not match "city = Mumbai".
            if (($key === 'attribute' || $key === 'attribute_value') && array_key_exists('attribute_value', $context)) {
                if (! $this->looseEquals(trim((string) ($context[$key] ?? '')), trim((string) $value))) {
                    return false;
                }
                continue;
            }
            if ($key === 'shopify_topic') {
                $actual = (string) ($context['shopify_topic'] ?? $context['event_topic'] ?? $context['topic'] ?? '');
                if ($actual !== '' && ! $this->looseEquals($actual, $value)) {
                    return false;
                }
                continue;
            }
            $actual = $this->resolveField($key, $context);
            // Missing context key = don't filter yet (event not wired / optional)
            if ($actual === null || $actual === '') {
                continue;
            }
            if (! $this->looseEquals($actual, $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A filter written as a condition, a condition list, or a query string.
     *
     * @param array<string, mixed> $triggerConfig
     */
    protected function isStructuredTriggerQuery(array $triggerConfig): bool
    {
        if (isset($triggerConfig['field']) || isset($triggerConfig['operator']) || isset($triggerConfig['op'])) {
            return true;
        }

        return isset($triggerConfig['query']) && is_string($triggerConfig['query']) && trim($triggerConfig['query']) !== '';
    }

    /**
     * "content contains hello" or a JSON object string.
     *
     * @return array<string, mixed>|null
     */
    protected function parseQueryString(string $query): ?array
    {
        $query = trim($query);
        if ($query === '') {
            return null;
        }

        if (str_starts_with($query, '{')) {
            $decoded = json_decode($query, true);

            return is_array($decoded) ? $decoded : null;
        }

        if (preg_match('/^(\S+)\s+(contains|not_contains|equals|not_equals|starts_with|gt|gte|lt|lte|has_tag|empty|not_empty|=|!=|>=|<=|>|<)\s*(.*)$/u', $query, $match) !== 1) {
            return null;
        }

        $operator = match ($match[2]) {
            '='     => 'equals',
            '!='    => 'not_equals',
            '>'     => 'gt',
            '>='    => 'gte',
            '<'     => 'lt',
            '<='    => 'lte',
            default => $match[2],
        };

        return [
            'field'    => $match[1],
            'operator' => $operator,
            'value'    => trim($match[3], " \t\"'"),
        ];
    }

    /**
     * @param list<array<string, mixed>> $conditions
     * @param array<string, mixed>       $context
     */
    protected function evaluateComposite(array $conditions, array $context, bool $requireAll): bool
    {
        if ($conditions === []) {
            return true;
        }

        foreach ($conditions as $condition) {
            $result = $this->evaluateCondition($condition, $context);
            if ($requireAll && ! $result) {
                return false;
            }
            if (! $requireAll && $result) {
                return true;
            }
        }

        return $requireAll;
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function resolveField(string $field, array $context): mixed
    {
        if ($field === '') {
            return null;
        }

        // Friendly aliases from workflow UI
        $aliases = [
            'content' => ['content', 'text', 'message', 'body'],
            'text'    => ['text', 'content', 'message'],
            'message' => ['content', 'text', 'message'],
        ];
        if (isset($aliases[$field])) {
            foreach ($aliases[$field] as $key) {
                if (array_key_exists($key, $context) && $context[$key] !== null && $context[$key] !== '') {
                    return $context[$key];
                }
            }
        }

        if (array_key_exists($field, $context)) {
            return $context[$field];
        }

        // Dot notation: contact.name, message.text, attributes.city
        $parts = explode('.', $field);
        $value = $context;
        foreach ($parts as $i => $part) {
            if (! is_array($value) || ! array_key_exists($part, $value)) {
                // Lazy-load contact row
                if ($part === 'contact' && ! empty($context['contact_id']) && ! isset($context['contact'])) {
                    $contact = $this->contacts->find((int) $context['contact_id']);
                    if (is_array($contact)) {
                        $value = ['contact' => $contact];
                        continue;
                    }
                }

                // contact.customField → look inside custom_fields / attributes
                if ($i > 0 && is_array($value)) {
                    $cf = $value['custom_fields'] ?? null;
                    if (is_string($cf)) {
                        $decoded = json_decode($cf, true);
                        $cf      = is_array($decoded) ? $decoded : null;
                    }
                    if (is_array($cf) && array_key_exists($part, $cf)) {
                        $value = $cf[$part];
                        continue;
                    }
                }

                return null;
            }
            $value = $value[$part];
        }

        return $value;
    }

    protected function looseEquals(mixed $a, mixed $b): bool
    {
        if (is_string($a) && is_string($b)) {
            return mb_strtolower($a) === mb_strtolower($b);
        }

        return $a == $b; // intentional loose comparison for numeric strings
    }

    /**
     * @param list<array<string, mixed>> $rules
     * @param array<string, mixed>       $current
     *
     * @return array<string, mixed>|null
     */
    protected function nextSequential(array $rules, array $current): ?array
    {
        $found = false;
        foreach ($rules as $rule) {
            if ($found) {
                return $rule;
            }
            if ((int) $rule['id'] === (int) $current['id']) {
                $found = true;
            }
        }

        return null;
    }

    protected function syncTag(int $contactId, int $tagId, bool $add): void
    {
        if ($contactId <= 0 || $tagId <= 0) {
            return;
        }

        $db = db_connect();
        if ($add) {
            $exists = $db->table('contact_tags')
                ->where(['contact_id' => $contactId, 'tag_id' => $tagId])
                ->countAllResults();
            if ($exists === 0) {
                $db->table('contact_tags')->insert([
                    'contact_id' => $contactId,
                    'tag_id'     => $tagId,
                ]);
                TagTrigger::fire($contactId, [$tagId], 'automation');
            }
        } else {
            $db->table('contact_tags')
                ->where(['contact_id' => $contactId, 'tag_id' => $tagId])
                ->delete();
        }
    }

    /**
     * Ensure contact + flattened attributes are available for {{placeholders}} / webhook values.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    protected function enrichContactContext(array $context): array
    {
        $contactId = (int) ($context['contact_id'] ?? 0);
        $contact   = $context['contact'] ?? null;

        if (! is_array($contact) && $contactId > 0) {
            $contact = $this->contacts->find($contactId);
        }

        if (! is_array($contact)) {
            return $context;
        }

        $context['contact'] = $contact;
        if ($contactId <= 0 && ! empty($contact['id'])) {
            $context['contact_id'] = (int) $contact['id'];
        }

        $attrs = ContactAttributes::flatten($contact);
        $context['attributes'] = array_merge($attrs, is_array($context['attributes'] ?? null) ? $context['attributes'] : []);

        // Bare attribute keys for Cheerio-style {{name}} / values[] lookups
        foreach ($attrs as $key => $value) {
            if (! array_key_exists($key, $context) || $context[$key] === null || $context[$key] === '') {
                $context[$key] = $value;
            }
        }

        return $context;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function httpRequest(array $config, array &$context): void
    {
        $template = trim((string) ($config['url'] ?? ''));
        $method   = strtoupper((string) ($config['method'] ?? 'POST'));
        if ($template === '') {
            throw new RuntimeException('webhook_call/http_request requires url.');
        }

        // Only the path and query may hold {{placeholders}} (URL-encoded); the host is fixed by the workflow author.
        // https is required unless the setting automation_http_allow_insecure is 1.
        $url = $this->safeHttpUrl($template, $context);
        // A workflow author must not be able to reach the server's own network (loopback, private ranges,
        // cloud metadata) through this node, and the response can be saved into contact attributes.
        $ips = $url !== null ? $this->publicHostIps($url) : null;
        if ($url === null || $ips === null) {
            $context['_action_failed'] = true;
            log_message('warning', 'Automation HTTP blocked: URL is not an allowed public https address ({url}).', ['url' => mb_substr($template, 0, 200)]);

            return;
        }

        $body = $this->buildWebhookBody($config, $context);
        $headers = $this->normalizeWebhookHeaders($config, $context);

        $curlOptions = [
            // Stop a download that grows past the cap, even when the server sends no Content-Length.
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_PROGRESSFUNCTION => static fn ($resource, $dlTotal, $dlNow): int => $dlNow > self::HTTP_MAX_BODY_BYTES ? 1 : 0,
        ];
        // Connect to the address that was just checked, so a DNS answer that changes cannot point at an internal host.
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($ips !== [] && filter_var($host, FILTER_VALIDATE_IP) === false) {
            $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with(strtolower($url), 'https') ? 443 : 80));
            $curlOptions[CURLOPT_RESOLVE] = [$host . ':' . $port . ':' . $ips[0]];
        }

        $client = Services::curlrequest([
            'timeout'         => min(self::HTTP_MAX_TIMEOUT, max(1, (int) ($config['timeout'] ?? self::HTTP_MAX_TIMEOUT))),
            'http_errors'     => false,
            'allow_redirects' => false, // a redirect could point back at an internal address
            'curl'            => $curlOptions,
        ], null, null, false);

        $options = ['headers' => $headers];
        if ($method !== 'GET') {
            $options['json'] = is_array($body) ? $body : ['payload' => $body];
        } else {
            $options['query'] = is_array($body) ? $body : [];
        }

        try {
            $response = $client->request($method, $url, $options);
            $status   = $response->getStatusCode();
            log_message('info', 'Automation HTTP {method} {url} => {status}', [
                'method' => $method,
                'url'    => $url,
                'status' => $status,
            ]);
            $context['_http_status']   = $status;
            $context['_action_failed'] = $status < 200 || $status >= 300;

            if (! empty($config['saveVariables']) || ! empty($config['savedAttributes'])) {
                $this->persistWebhookResponse($config, $context, mb_strcut((string) $response->getBody(), 0, self::HTTP_MAX_BODY_BYTES));
            }
        } catch (Throwable $e) {
            $context['_action_failed'] = true;
            log_message('error', 'Automation HTTP failed: {error}', ['error' => $e->getMessage()]);
        }
    }

    /**
     * http(s) URL whose host resolves only to public addresses. Local development may use localhost.
     */
    protected function isPublicHttpUrl(string $url): bool
    {
        return $this->publicHostIps($url) !== null;
    }

    /**
     * Addresses of the URL's host when every one of them is public (not private, loopback, link-local,
     * reserved or cloud metadata). null = blocked. [] = a development-only local name that is allowed.
     *
     * @return list<string>|null
     */
    protected function publicHostIps(string $url): ?array
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || ! in_array(strtolower((string) $parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if ($host === '') {
            return null;
        }
        $isLocalName = $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal');
        if ($isLocalName) {
            return ENVIRONMENT === 'development' ? [] : null;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : array_values((array) (@gethostbynamel($host) ?: []));
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (ENVIRONMENT === 'development' && in_array($ip, ['127.0.0.1', '::1'], true)) {
                continue;
            }
            // 0.0.0.0 and the 169.254.0.0/16 metadata range are covered by the reserved-range flag.
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        return $ips;
    }

    /**
     * Final URL of an HTTP step, or null when the template is not allowed:
     * no placeholder in the host, no user info, https unless automation_http_allow_insecure = 1.
     * Placeholders in the path and query are URL-encoded.
     *
     * @param array<string, mixed> $context
     */
    protected function safeHttpUrl(string $template, array $context): ?string
    {
        if (preg_match('#^(https?)://([^/?\#]*)(.*)$#is', trim($template), $m) !== 1) {
            return null;
        }
        [$scheme, $authority, $rest] = [strtolower($m[1]), $m[2], $m[3]];
        if ($authority === '' || str_contains($authority, '{{') || str_contains($authority, '@')) {
            return null;
        }
        if ($scheme === 'http' && ! $this->httpInsecureAllowed()) {
            return null;
        }

        $rest = (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/', function (array $match) use ($context): string {
            $value = $this->resolveField($match[1], $context);

            return is_scalar($value) ? rawurlencode((string) $value) : '';
        }, $rest);

        return $scheme . '://' . $authority . $rest;
    }

    protected function httpInsecureAllowed(): bool
    {
        try {
            return (string) service('settingsService')->get('automation_http_allow_insecure', '0') === '1';
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Build JSON body from Cheerio `values` (attribute keys), `mapping`, or explicit `body`.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>|string
     */
    protected function buildWebhookBody(array $config, array $context): array|string
    {
        $values = $config['values'] ?? null;
        if (is_array($values) && $values !== []) {
            $body = [];
            foreach ($values as $entry) {
                if (is_array($entry)) {
                    $key    = trim((string) ($entry['key'] ?? $entry['name'] ?? $entry['param'] ?? ''));
                    $source = (string) ($entry['value'] ?? $entry['source'] ?? $entry['attribute'] ?? $key);
                    if ($key === '') {
                        continue;
                    }
                    $body[$key] = $this->resolveMappedValue($source, $context);
                    continue;
                }

                $key = trim((string) $entry);
                if ($key === '' || str_starts_with($key, '@')) {
                    // Cheerio system tokens like @business_details — skip or leave blank
                    if ($key !== '') {
                        $body[ltrim($key, '@')] = $this->resolveMappedValue($key, $context);
                    }
                    continue;
                }
                $body[$key] = $this->resolveMappedValue($key, $context);
            }

            return $body;
        }

        $mapping = $config['mapping'] ?? $config['param_map'] ?? null;
        if (is_array($mapping) && $mapping !== []) {
            $body = [];
            foreach ($mapping as $key => $source) {
                $key = trim((string) $key);
                if ($key === '') {
                    continue;
                }
                if (is_array($source)) {
                    $source = (string) ($source['value'] ?? $source['source'] ?? $source['attribute'] ?? '');
                }
                $body[$key] = $this->resolveMappedValue((string) $source, $context);
            }

            return $body;
        }

        if (array_key_exists('body', $config)) {
            $body = $config['body'];
            if (is_string($body)) {
                return $this->interpolate($body, $context);
            }
            if (is_array($body)) {
                return $this->interpolateDeep($body, $context);
            }
        }

        // Sensible default: contact attributes + ids (not full runtime context)
        $attrs = is_array($context['attributes'] ?? null) ? $context['attributes'] : [];
        $out   = $attrs;
        if (! empty($context['contact_id'])) {
            $out['contact_id'] = (int) $context['contact_id'];
        }
        if (! empty($context['automation_id'])) {
            $out['automation_id'] = (int) $context['automation_id'];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     *
     * @return array<string, string>
     */
    protected function normalizeWebhookHeaders(array $config, array $context): array
    {
        $headers = [];

        // Cheerio singular header: { key, value }
        $header = $config['header'] ?? null;
        if (is_array($header)) {
            $hk = trim((string) ($header['key'] ?? $header['name'] ?? ''));
            $hv = $this->interpolate((string) ($header['value'] ?? ''), $context);
            if ($hk !== '') {
                $headers[$hk] = $hv;
            }
        }

        $raw = $config['headers'] ?? null;
        if (is_array($raw)) {
            $isList = array_is_list($raw);
            foreach ($raw as $k => $v) {
                if ($isList && is_array($v)) {
                    $hk = trim((string) ($v['key'] ?? $v['name'] ?? ''));
                    $hv = $this->interpolate((string) ($v['value'] ?? ''), $context);
                    if ($hk !== '') {
                        $headers[$hk] = $hv;
                    }
                    continue;
                }
                if (is_string($k) && $k !== '') {
                    $headers[$k] = $this->interpolate(is_scalar($v) ? (string) $v : '', $context);
                }
            }
        }

        if ($headers === []) {
            $headers['Content-Type'] = 'application/json';
        }

        return $headers;
    }

    /**
     * Resolve a mapped value: literal, {{placeholder}}, or attribute key.
     *
     * @param array<string, mixed> $context
     */
    protected function resolveMappedValue(string $source, array $context): mixed
    {
        $source = trim($source);
        if ($source === '') {
            return '';
        }

        if (str_contains($source, '{{')) {
            return $this->interpolate($source, $context);
        }

        // Prefer attributes / contact fields for bare keys (Cheerio values[])
        $resolved = $this->resolveField($source, $context);
        if ($resolved !== null && $resolved !== '') {
            return is_scalar($resolved) ? $resolved : json_encode($resolved);
        }

        $resolved = $this->resolveField('contact.' . $source, $context);
        if ($resolved !== null && $resolved !== '') {
            return is_scalar($resolved) ? $resolved : json_encode($resolved);
        }

        $resolved = $this->resolveField('attributes.' . $source, $context);
        if ($resolved !== null) {
            return is_scalar($resolved) ? $resolved : json_encode($resolved);
        }

        return '';
    }

    /**
     * Optionally store webhook JSON response fields into contact attributes.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function persistWebhookResponse(array $config, array &$context, string $rawBody): void
    {
        $contactId = (int) ($context['contact_id'] ?? 0);
        if ($contactId <= 0 || $rawBody === '') {
            return;
        }

        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            return;
        }

        $saved = $config['savedAttributes'] ?? [];
        if (! is_array($saved) || $saved === []) {
            return;
        }

        $contact = $this->contacts->find($contactId);
        if (! is_array($contact)) {
            return;
        }

        $fields = [];
        $raw    = $contact['custom_fields'] ?? [];
        if (is_string($raw)) {
            $decodedFields = json_decode($raw, true);
            $fields        = is_array($decodedFields) ? $decodedFields : [];
        } elseif (is_array($raw)) {
            $fields = $raw;
        }

        $columns = ['name', 'email', 'country', 'notes', 'status', 'birthday', 'mobile'];
        $columnUpdates = [];

        foreach ($saved as $entry) {
            $attrKey = '';
            $path    = '';
            if (is_string($entry)) {
                $attrKey = trim($entry);
                $path    = $attrKey;
            } elseif (is_array($entry)) {
                $attrKey = trim((string) ($entry['attribute'] ?? $entry['key'] ?? $entry['name'] ?? ''));
                $path    = trim((string) ($entry['path'] ?? $entry['from'] ?? $entry['value'] ?? $attrKey));
            }
            if ($attrKey === '') {
                continue;
            }

            $value = $this->resolveField($path, $decoded);
            if ($value === null) {
                $value = $decoded[$path] ?? null;
            }
            if ($value === null) {
                continue;
            }
            if (! is_scalar($value)) {
                $value = json_encode($value);
            }

            if (in_array($attrKey, $columns, true)) {
                $columnUpdates[$attrKey] = $value;
            } else {
                $fields[$attrKey] = $value;
            }
            $context['attributes'][$attrKey] = $value;
            $context[$attrKey]               = $value;
        }

        $update = $columnUpdates;
        if ($fields !== []) {
            $update['custom_fields'] = $fields;
        }
        if ($update !== []) {
            $this->contacts->update($contactId, $update);
        }
    }

    protected function resolveTagId(string $name): int
    {
        $name = trim($name);
        if ($name === '') {
            return 0;
        }

        $row = db_connect()->table('tags')->where('name', $name)->get()->getRowArray();
        if ($row) {
            return (int) $row['id'];
        }

        // Create missing tag so Cheerio labelName workflows keep working
        db_connect()->table('tags')->insert([
            'name'       => $name,
            'color'      => '#6B7280',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) db_connect()->insertID();
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    /**
     * Send the contact's details to team members on WhatsApp (not to the contact).
     * Each team number is kept as a contact so the normal queue, wallet and delivery checks apply.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function notifyTeam(array $config, array &$context): void
    {
        $numbers = preg_split('/[\s,;]+/', (string) ($config['numbers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($numbers === []) {
            log_message('warning', 'notify_team skipped: no team number set.');

            return;
        }
        $contactId = (int) ($context['contact_id'] ?? 0);
        if (! is_array($context['contact'] ?? null) && $contactId > 0) {
            $context['contact'] = $this->contacts->find($contactId) ?? [];
        }
        $useTemplate = trim((string) ($config['template_name'] ?? '')) !== '';
        $text        = trim($this->interpolate((string) ($config['text'] ?? ''), $context));
        if (! $useTemplate && $text === '') {
            log_message('warning', 'notify_team skipped: no message text.');

            return;
        }

        $digitsList = [];
        foreach ($numbers as $raw) {
            $digitsList[] = preg_replace('/\D+/', '', $raw) ?? '';
        }
        // A team member's own message must not alert the team again (two auto-replies would loop).
        $from = preg_replace('/\D+/', '', (string) ($context['contact']['mobile'] ?? $context['contact']['phone'] ?? '')) ?? '';
        if ($from !== '' && in_array($from, $digitsList, true)) {
            return;
        }

        $done = [];
        foreach ($numbers as $raw) {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (strlen($digits) < 8 || strlen($digits) > 15 || isset($done[$digits]) || count($done) >= 10) {
                continue;
            }
            $done[$digits] = true;
            // One alert per team number and contact every 10 minutes, so repeated messages cannot drain the wallet.
            $capKey = 'notify_team_' . md5((string) TenantContext::get() . '|' . $digits . '|' . $contactId);
            if (cache()->get($capKey) !== null) {
                continue;
            }
            $created = false;
            $team    = $this->contacts->findOrCreateForChannel('whatsapp', $digits, ['name' => 'Team ' . $digits], $created);
            $teamId  = (int) ($team['id'] ?? 0);
            if ($teamId <= 0 || $teamId === $contactId) {
                continue;
            }
            cache()->save($capKey, 1, 600);
            // Only a number this block just created gets the admin's opt-in. An existing contact keeps its own
            // consent (no upgrade, no lifting a pause); STOP is never overridden.
            if ($created) {
                service('whatsAppConsent')->optInIfMissing($team, 'direct_input');
            }

            if ($useTemplate) {
                $teamContext               = $context;
                $teamContext['contact_id'] = $teamId;
                $this->executeAction('send_template', $config, $teamContext);
                continue;
            }
            $this->queue->enqueue($teamId, 'text', ['text' => $text], null, (int) ($config['priority'] ?? 3));
        }
    }

    /**
     * Move the contact's latest deal to a stage, or open a deal there when the contact has none.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $context
     */
    protected function setDealStage(array $config, array $context, int $contactId): void
    {
        $stage = (string) ($config['stage'] ?? '');
        if (! isset(Deals::STAGES[$stage])) {
            log_message('warning', 'set_deal_stage skipped: unknown stage {s}.', ['s' => $stage]);

            return;
        }
        $deals = model(\App\Models\DealModel::class);
        $deal  = $deals->where('contact_id', $contactId)->orderBy('id', 'DESC')->first();
        if ($deal !== null) {
            (new Deals())->move((int) $deal['id'], $stage);

            return;
        }
        $title = trim($this->interpolate((string) ($config['title'] ?? ''), $context));
        if ($title === '') {
            $title = trim($this->interpolate('{{contact.name}}', $context) . ' deal');
        }
        $value = (float) ($config['value'] ?? 0);
        $deals->insert([
            'contact_id' => $contactId,
            'title'      => mb_substr($title, 0, 191),
            'value'      => $value > 0 && $value <= Deals::MAX_VALUE ? $value : 0,
            'stage'      => $stage,
        ]);
    }

    protected function sendEmailNotification(array $config, array $context): void
    {
        $to      = (string) ($config['to'] ?? '');
        $subject = $this->interpolate((string) ($config['subject'] ?? 'Automation notification'), $context);
        $message = $this->interpolate((string) ($config['message'] ?? $config['body'] ?? ''), $context);

        if ($to === '') {
            // Fall back to notifying assigned agent / session user via notifications table
            $userId = (int) ($config['user_id'] ?? $context['user_id'] ?? 0);
            if ($userId > 0) {
                model(NotificationModel::class)->insert([
                    'user_id' => $userId,
                    'title'   => $subject,
                    'message' => $message,
                    'type'    => 'automation',
                    'is_read' => 0,
                ]);
            }

            return;
        }

        if (($suppressed = (new EmailSuppressionService())->reasonFor($to)) !== null) {
            log_message('info', 'Automation email notification skipped: {to} is {reason}', ['to' => $to, 'reason' => $suppressed]);

            return;
        }

        // Contact names and messages come from outside: send them as text, never as HTML.
        $result = service('emailProvider')->send($to, $subject, nl2br(esc($message)), ['html' => true, 'provider' => (string) ($config['provider'] ?? '')]);
        if (! ($result['ok'] ?? false)) {
            log_message('error', 'Automation email failed: {debug}', ['debug' => $result['message'] ?? 'unknown']);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function interpolate(string $text, array $context): string
    {
        return (string) preg_replace_callback('/\{\{\s*([\w.]+)\s*\}\}/', function (array $m) use ($context) {
            $value = $this->resolveField($m[1], $context);

            return is_scalar($value) ? (string) $value : '';
        }, $text);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    protected function interpolateDeep(array $data, array $context): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = $this->interpolate($value, $context);
            } elseif (is_array($value)) {
                $data[$key] = $this->interpolateDeep($value, $context);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    protected function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }
}
