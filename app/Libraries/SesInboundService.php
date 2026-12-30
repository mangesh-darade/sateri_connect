<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Email\SesEmailDriver;

/**
 * Amazon SES email receiving for the Inbox: one receipt rule per client sends mail for its reply
 * sub-domain (for example reply.example.com) to the client's SNS topic, which calls /webhooks/ses/{tenant}.
 * Campaigns then use reply+c{campaign id}@<sub-domain> as Reply-To.
 */
class SesInboundService
{
    public const DEFAULT_RULE_SET = 'sateri-inbound';

    protected SettingsService $settings;
    protected SesEmailDriver $ses;

    public function __construct(?SettingsService $settings = null, ?SesEmailDriver $ses = null)
    {
        $this->settings = $settings ?? new SettingsService();
        $this->ses      = $ses ?? new SesEmailDriver($this->settings);
    }

    public function domain(): string
    {
        return strtolower(trim((string) $this->settings->get('email_inbound_domain', '')));
    }

    public function isConnected(): bool
    {
        return $this->domain() !== '' && trim((string) $this->settings->get('email_inbound_rule', '')) !== '';
    }

    /**
     * Reply-To for emails the app sends, or '' when receiving is not set up.
     */
    public function replyAddress(?int $campaignId = null): string
    {
        if (! $this->isConnected()) {
            return '';
        }

        return ($campaignId !== null && $campaignId > 0 ? 'reply+c' . $campaignId : 'reply') . '@' . $this->domain();
    }

    /**
     * Campaign id from a reply address such as reply+c12@reply.example.com.
     */
    public static function campaignIdFromAddress(string $address): ?int
    {
        if (preg_match('/^reply\+c(\d{1,10})@/i', trim($address), $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * Receipt rule ARN for the SNS topic policy, or '' when receiving is not set up.
     */
    public function ruleArn(string $topicArn): string
    {
        $set  = trim((string) $this->settings->get('email_inbound_rule_set', ''));
        $rule = trim((string) $this->settings->get('email_inbound_rule', ''));
        if ($set === '' || $rule === '') {
            return '';
        }
        [, , , $region, $account] = array_pad(explode(':', $topicArn), 6, '');

        return 'arn:aws:ses:' . $region . ':' . $account . ':receipt-rule-set/' . $set . ':receipt-rule/' . $rule;
    }

    /**
     * @param array<string, mixed> $input domain
     *
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>, errors?: array<string, string>}
     */
    public function connect(array $input): array
    {
        $domain = strtolower(trim((string) ($input['domain'] ?? '')));
        $domain = (string) preg_replace('#^https?://#', '', $domain);
        $domain = rtrim($domain, '/.');
        if (preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) !== 1) {
            return $this->fail(422, 'Enter a valid domain such as reply.example.com.', ['domain' => 'Invalid domain']);
        }

        $cfg = $this->settings->getSesConfig();
        if (trim($cfg['access_key']) === '' || trim($cfg['secret_key']) === '') {
            return $this->fail(400, 'Save the Amazon SES Access Key, Secret Key and Region first.');
        }
        $topicArn = trim($cfg['sns_topic_arn']);
        if ($topicArn === '') {
            return $this->fail(422, 'Connect bounce tracking first. Incoming email uses the same Amazon SNS link.');
        }

        // The domain must be this client's own: AWS identities are shared by every client on the account.
        if (! $this->isOwnDomain($domain)) {
            return $this->fail(422, 'Add ' . $domain . ' (or its main domain) in Sender Identities of this account first.', ['domain' => 'Not your domain']);
        }
        if (! $this->isVerified($domain)) {
            return $this->fail(422, 'Verify ' . $domain . ' (or its main domain) in Sender Identities first. Amazon SES only receives mail for verified domains.', ['domain' => 'Not verified']);
        }

        // Hash of the exact tenant key keeps names unique ('a_b' and 'a-b' slug alike).
        $tenantKey = (string) (TenantContext::get() ?? 'default');
        $ruleName  = rtrim(substr('sateri-' . $this->slug($tenantKey), 0, 50), '-') . '-' . substr(sha1($tenantKey), 0, 10);

        // Only one rule set can be active per AWS account and region: add our rule to it.
        $setName = $this->activeRuleSet();
        if ($setName === null) {
            return $this->fail(502, 'Could not read the Amazon SES receipt rules. Check the AWS permissions (ses:DescribeActiveReceiptRuleSet).');
        }
        if ($setName === '') {
            $setName = self::DEFAULT_RULE_SET;
            $created = $this->ses->sesClassicRequest(['Action' => 'CreateReceiptRuleSet', 'RuleSetName' => $setName]);
            if (! $created['ok'] && ! $this->isAlreadyExists($created)) {
                return $this->fail(502, $this->hint($created['error'], 'ses:CreateReceiptRuleSet'));
            }
            $active = $this->ses->sesClassicRequest(['Action' => 'SetActiveReceiptRuleSet', 'RuleSetName' => $setName]);
            if (! $active['ok']) {
                return $this->fail(502, $this->hint($active['error'], 'ses:SetActiveReceiptRuleSet'));
            }
        }

        // Two clients must never receive the same domain: the mail would reach both.
        $rules = $this->rulesOf($setName);
        if ($rules === null) {
            return $this->fail(502, 'Could not read the Amazon SES receipt rules. Check the AWS permissions (ses:DescribeReceiptRuleSet).');
        }
        foreach ($rules as $rule) {
            if (($rule['name'] ?? '') !== $ruleName && in_array($domain, $rule['recipients'], true)) {
                return $this->fail(409, $domain . ' already receives mail for another account. Use a different sub-domain.', ['domain' => 'In use']);
            }
        }

        // The topic must allow this rule to publish before the rule is created.
        [, , , $region, $account] = array_pad(explode(':', $topicArn), 6, '');
        $ruleArn = 'arn:aws:ses:' . $region . ':' . $account . ':receipt-rule-set/' . $setName . ':receipt-rule/' . $ruleName;
        $sets    = array_values(array_filter([trim($cfg['configuration_set']), trim($cfg['marketing_configuration_set'])]));
        $policy  = $this->ses->snsRequest([
            'Action'         => 'SetTopicAttributes',
            'TopicArn'       => $topicArn,
            'AttributeName'  => 'Policy',
            'AttributeValue' => (new SesBounceTrackingService($this->settings, $this->ses))->topicPolicy($topicArn, $sets, $ruleArn),
        ]);
        if (! $policy['ok']) {
            return $this->fail(502, $this->hint($policy['error'], 'sns:SetTopicAttributes'));
        }

        $params = [
            'RuleSetName'                                     => $setName,
            'Rule.Name'                                       => $ruleName,
            'Rule.Enabled'                                    => 'true',
            'Rule.ScanEnabled'                                => 'true',
            'Rule.TlsPolicy'                                  => 'Optional',
            'Rule.Recipients.member.1'                        => $domain,
            'Rule.Actions.member.1.SNSAction.TopicArn'        => $topicArn,
            'Rule.Actions.member.1.SNSAction.Encoding'        => 'Base64',
        ];
        $exists = false;
        foreach ($rules as $rule) {
            if (($rule['name'] ?? '') === $ruleName) {
                $exists = true;
            }
        }
        $res = $this->ses->sesClassicRequest(['Action' => $exists ? 'UpdateReceiptRule' : 'CreateReceiptRule'] + $params);
        if (! $res['ok']) {
            return $this->fail(502, $this->hint($res['error'], $exists ? 'ses:UpdateReceiptRule' : 'ses:CreateReceiptRule'));
        }

        $this->settings->set('email_inbound_domain', $domain, 'email');
        $this->settings->set('email_inbound_rule_set', $setName, 'email');
        $this->settings->set('email_inbound_rule', $ruleName, 'email');

        log_activity('email_inbound_connected', 'emails', 'Email receiving connected for ' . $domain, [
            'domain'   => $domain,
            'rule_set' => $setName,
            'rule'     => $ruleName,
        ]);

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Email receiving is set up. Add the MX record below at your DNS provider, then send a test reply.',
            'data'    => $this->status(),
        ];
    }

    /**
     * @return array{ok: bool, status: int, message: string, data?: array<string, mixed>}
     */
    public function disconnect(): array
    {
        $set    = trim((string) $this->settings->get('email_inbound_rule_set', ''));
        $rule   = trim((string) $this->settings->get('email_inbound_rule', ''));
        $domain = $this->domain();

        if ($set !== '' && $rule !== '') {
            $res = $this->ses->sesClassicRequest(['Action' => 'DeleteReceiptRule', 'RuleSetName' => $set, 'RuleName' => $rule]);
            if (! $res['ok'] && preg_match('/RuleDoesNotExist|RuleSetDoesNotExist|does not exist/i', $res['error']) !== 1) {
                return $this->fail(502, $this->hint($res['error'], 'ses:DeleteReceiptRule'));
            }
        }

        $this->settings->set('email_inbound_domain', '', 'email');
        $this->settings->set('email_inbound_rule_set', '', 'email');
        $this->settings->set('email_inbound_rule', '', 'email');

        log_activity('email_inbound_disconnected', 'emails', 'Email receiving turned off' . ($domain !== '' ? ' for ' . $domain : ''), ['domain' => $domain]);

        return ['ok' => true, 'status' => 200, 'message' => 'Email receiving turned off.', 'data' => $this->status()];
    }

    /**
     * @return array<string, mixed>
     */
    public function status(bool $checkDns = true): array
    {
        $domain  = $this->domain();
        $region  = trim((string) $this->settings->getSesConfig()['region']) ?: 'ap-south-1';
        $mxValue = 'inbound-smtp.' . $region . '.amazonaws.com';
        $mxOk    = false;
        if ($domain !== '' && $checkDns) {
            $records = @dns_get_record($domain, DNS_MX);
            foreach (is_array($records) ? $records : [] as $record) {
                if (strtolower(rtrim((string) ($record['target'] ?? ''), '.')) === $mxValue) {
                    $mxOk = true;
                }
            }
        }

        return [
            'connected'     => $this->isConnected(),
            'domain'        => $domain,
            'reply_address' => $this->replyAddress(),
            'mx_host'       => $domain,
            'mx_value'      => '10 ' . $mxValue,
            'mx_ok'         => $mxOk,
            'mx_checked'    => $domain !== '' && $checkDns,
            'region'        => $region,
            'bounce_ready'  => trim((string) $this->settings->getSesConfig()['sns_topic_arn']) !== '',
        ];
    }

    /**
     * True when the domain or one of its parent domains is a domain identity saved in this client's database.
     */
    protected function isOwnDomain(string $domain): bool
    {
        $candidates = [$domain];
        $parts      = explode('.', $domain);
        while (count($parts) > 2) {
            array_shift($parts);
            $candidates[] = implode('.', $parts);
        }

        $row = model(\App\Models\EmailSenderModel::class)
            ->where('type', 'domain')
            ->where('provider', SesIdentityService::PROVIDER)
            ->whereIn('domain', $candidates)
            ->first();

        return $row !== null;
    }

    protected function isVerified(string $domain): bool
    {
        $candidates = [$domain];
        $parts      = explode('.', $domain);
        while (count($parts) > 2) {
            array_shift($parts);
            $candidates[] = implode('.', $parts);
        }

        foreach ($candidates as $name) {
            $res = $this->ses->apiRequest('GET', '/v2/email/identities/' . rawurlencode($name));
            if ($res['ok'] && ! empty($res['decoded']['VerifiedForSendingStatus'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Name of the active receipt rule set, '' when none is active, null when AWS could not be read.
     */
    protected function activeRuleSet(): ?string
    {
        $res = $this->ses->sesClassicRequest(['Action' => 'DescribeActiveReceiptRuleSet']);
        if (! $res['ok']) {
            return null;
        }
        $result = $this->result($res['decoded'], 'DescribeActiveReceiptRuleSet');

        return trim((string) ($result['Metadata']['Name'] ?? ''));
    }

    /**
     * @return list<array{name: string, recipients: list<string>}>|null
     */
    protected function rulesOf(string $setName): ?array
    {
        $res = $this->ses->sesClassicRequest(['Action' => 'DescribeReceiptRuleSet', 'RuleSetName' => $setName]);
        if (! $res['ok']) {
            return null;
        }
        $result = $this->result($res['decoded'], 'DescribeReceiptRuleSet');

        $rules = [];
        foreach ($this->members($result['Rules'] ?? []) as $rule) {
            $recipients = [];
            foreach ($this->members($rule['Recipients'] ?? []) as $recipient) {
                $recipients[] = strtolower(trim((string) $recipient));
            }
            $rules[] = ['name' => (string) ($rule['Name'] ?? ''), 'recipients' => $recipients];
        }

        return $rules;
    }

    /**
     * JSON answers wrap the result in "{Action}Response"; XML answers lose the root element.
     *
     * @return array<string, mixed>
     */
    protected function result(mixed $decoded, string $action): array
    {
        if (! is_array($decoded)) {
            return [];
        }
        $result = $decoded[$action . 'Response'][$action . 'Result'] ?? $decoded[$action . 'Result'] ?? [];

        return is_array($result) ? $result : [];
    }

    /**
     * A list from either answer shape: [..], {member: [..]} or {member: {..}}.
     *
     * @return list<mixed>
     */
    protected function members(mixed $node): array
    {
        if (! is_array($node) || $node === []) {
            return [];
        }
        if (array_key_exists('member', $node)) {
            $node = $node['member'];
            if (! is_array($node) || ! array_is_list($node)) {
                return [$node];
            }
        }

        return array_is_list($node) ? $node : [$node];
    }

    protected function slug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower($value)), '-') ?: 'default';
    }

    /**
     * @param array{status: int, decoded: mixed, error?: string} $res
     */
    protected function isAlreadyExists(array $res): bool
    {
        $raw = (is_array($res['decoded']) ? json_encode($res['decoded']) : '') . ' ' . ($res['error'] ?? '');

        return preg_match('/AlreadyExists|already exist/i', $raw) === 1;
    }

    protected function hint(string $error, string $action): string
    {
        // The raw AWS text names the IAM user and account: keep it in the log only.
        log_message('error', 'SES inbound {action} failed: {error}', ['action' => $action, 'error' => $error]);

        return preg_match('/not authorized|AccessDenied|AuthorizationError/i', $error) === 1
            ? 'Amazon refused the request. Add the "' . $action . '" permission to the AWS IAM user used for SES.'
            : 'Amazon SES could not complete the request (' . $action . '). Please try again later.';
    }

    /**
     * @param array<string, string> $errors
     *
     * @return array{ok: false, status: int, message: string, errors?: array<string, string>}
     */
    protected function fail(int $status, string $message, array $errors = []): array
    {
        $out = ['ok' => false, 'status' => $status, 'message' => $message];
        if ($errors !== []) {
            $out['errors'] = $errors;
        }

        return $out;
    }
}
