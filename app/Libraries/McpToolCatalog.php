<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * The MCP tools of a client workspace and how a tool call is forwarded to its /api/v1 endpoint.
 * Used by the client MCP (Api\V1\McpController, API key) and the platform MCP (PlatformMcp, platform token),
 * so both offer the same tools and every call still goes through ApiAuthFilter (permissions, consent, tenant).
 */
class McpToolCatalog
{
    /** @return array<string, array{0: string, 1: string, 2: string, 3: array<string, mixed>, 4?: list<string>}> name => [method, path, description, properties, required] */
    public function tools(): array
    {
        $str = ['type' => 'string'];
        $int = ['type' => 'integer'];
        $ids = ['type' => 'array', 'items' => $int];
        // ChatGPT passes an attached/generated picture as {download_url, file_id} when the tool declares it in _meta (see toolList).
        $file = ['type' => 'object', 'description' => 'A picture from the chat (ChatGPT file).', 'properties' => ['download_url' => $str, 'file_id' => $str]];

        return [
            'contacts_search'        => ['GET', 'contacts/search', 'Search contacts by name/phone/email.', ['q' => $str, 'page' => $int, 'per_page' => $int], ['q']],
            'contacts_get'           => ['GET', 'contacts/{id}', 'Get one contact by id or phone.', ['id' => $str], ['id']],
            'contacts_upsert'        => ['POST', 'contacts/upsert', 'Create or update a contact by phone (with country code).', ['phone' => $str, 'name' => $str, 'email' => $str, 'tags' => ['type' => 'array', 'items' => $str], 'notes' => $str, 'opt_in' => ['type' => 'boolean'], 'opt_in_source' => $str], ['phone']],
            'templates_list'         => ['GET', 'templates', 'List WhatsApp templates (default status APPROVED).', ['status' => $str, 'category' => $str, 'language' => $str, 'search' => $str]],
            'templates_create'       => ['POST', 'templates', 'Submit a NEW WhatsApp template to Meta for review (starts PENDING). category MARKETING|UTILITY. Use {{1}} placeholders with body_examples. Confirm with the user first.', ['name' => $str, 'category' => $str, 'language' => $str, 'body' => $str, 'header' => $str, 'footer' => $str, 'body_examples' => $str, 'template_buttons' => ['type' => 'array', 'items' => ['type' => 'object']]], ['name', 'category', 'body']],
            'lms_leads'              => ['GET', 'lms/leads', 'Leads of the ElintOm LMS connected to this client (newest first): id, name, source, mobile, email and the other lead fields. Use page, per_page (up to 200) and q (text search).', ['page' => $int, 'per_page' => $int, 'q' => $str]],
            'form_list'              => ['GET', 'forms', 'List the smart (lead) forms with status, design, public link and response count.', []],
            'form_get'               => ['GET', 'forms/{id}', 'One smart form with its fields, dropdown values, design and public link.', ['id' => $int], ['id']],
            'form_create'            => ['POST', 'forms', 'Create a smart (lead) form. fields = [{label, type: name|mobile|email|text|select|textarea|number|url, key, required, placeholder, width: half|full, options: [{key, value}] only for select (key is saved, value is shown)}]; a mobile field is always added. design classic|minimal|dark|gradient. settings {subtitle, button_text, color: #RRGGBB, css: custom CSS of the public page; classes .sf-page .card .form-label .form-control .sf-submit}. status active|paused (default paused: not public until active). Confirm with the user first.', ['name' => $str, 'fields' => ['type' => 'array', 'items' => ['type' => 'object']], 'design' => $str, 'settings' => ['type' => 'object'], 'success_message' => $str, 'status' => $str, 'slug' => $str], ['name', 'fields']],
            'form_responses'         => ['GET', 'forms/{id}/responses', 'Submitted answers of one smart form, newest first. Use page and per_page (up to 100).', ['id' => $int, 'page' => $int, 'per_page' => $int], ['id']],
            'contacts_tags'          => ['GET', 'contacts/tags', 'List tags (audience groups) with contact counts; use ids as tag_ids in campaigns.', []],
            'campaigns_list'         => ['GET', 'campaigns', 'List recent WhatsApp campaigns with status and delivery counts.', []],
            'campaign_status'        => ['GET', 'campaigns/{id}', 'Status and counts (sent/delivered/read/failed/replies) of one campaign.', ['id' => $int], ['id']],
            'campaign_create'        => ['POST', 'campaigns', 'Create a campaign DRAFT from an approved template and an audience (tag_ids, contact_ids or all). Sends nothing.', ['name' => $str, 'template_id' => $int, 'variables' => ['type' => 'object'], 'tag_ids' => $ids, 'contact_ids' => $ids, 'all' => ['type' => 'boolean']], ['name', 'template_id']],
            'campaign_start'         => ['POST', 'campaigns/{id}/start', 'Start a draft campaign NOW (real WhatsApp messages). First call without confirm returns the audience; ask the user, then repeat with confirm=true.', ['id' => $int, 'confirm' => ['type' => 'boolean']], ['id']],
            'campaign_schedule'      => ['POST', 'campaigns/{id}/schedule', 'Schedule a draft campaign ("YYYY-MM-DD HH:MM"). Needs confirm=true after the user agrees.', ['id' => $int, 'scheduled_at' => $str, 'confirm' => ['type' => 'boolean']], ['id', 'scheduled_at']],
            'campaign_pause'         => ['POST', 'campaigns/{id}/pause', 'Pause a running campaign.', ['id' => $int], ['id']],
            'campaign_cancel'        => ['POST', 'campaigns/{id}/cancel', 'Cancel a campaign.', ['id' => $int], ['id']],
            'reports_summary'        => ['GET', 'reports/summary', 'Message totals and campaign delivery/read/fail rates between two dates (default this month).', ['from' => $str, 'to' => $str]],
            'ads_list'               => ['GET', 'ads', 'Ad campaigns with status, spend and chats.', []],
            'ads_create'             => ['POST', 'ads', 'Make an ad DRAFT from a website url: the app AI reads the page and writes the variants and audience. Needs daily_budget. Nothing is sent to Meta. Then show it with ads_summary.', ['url' => $str, 'name' => $str, 'daily_budget' => ['type' => 'number'], 'starts_on' => $str, 'ends_on' => $str, 'language' => $str, 'city' => $str], ['url', 'daily_budget']],
            'ads_summary'            => ['GET', 'ads/{id}/summary', 'Review of an ad draft: creative, audience, daily budget, maximum total and any problems that block launching.', ['id' => $int], ['id']],
            'ads_launch'             => ['POST', 'ads/{id}/launch', 'Launch an ad draft. SPENDS MONEY. First call without confirm returns the summary; show the budget to the user, then repeat with confirm=true.', ['id' => $int, 'confirm' => ['type' => 'boolean']], ['id']],
            'ads_pause'              => ['POST', 'ads/{id}/pause', 'Pause an ad campaign.', ['id' => $int], ['id']],
            'automations_list'       => ['GET', 'automations', 'List workflows (automations) with trigger and on/off state. all=1 includes inactive.', ['all' => ['type' => 'integer']]],
            'automation_schema'      => ['GET', 'automations/schema', 'READ THIS FIRST before building a workflow: the exact flow_graph format (nodes, edges, ports), every action node with its data keys, condition presets, WhatsApp limits and a complete example.', []],
            'agents_list'            => ['GET', 'automations/agents', 'Team members (id, name, role) a workflow can assign a chat to. Use an id as user_id in an assign_agent node.', []],
            'automation_validate'    => ['POST', 'automations/validate', 'Dry run: check a flow_graph and preview the steps without saving. Returns errors and warnings. Use it before automation_create.', ['flow_graph' => ['type' => 'object']], ['flow_graph']],
            'file_upload'            => ['POST', 'files', 'Upload a PDF, JPEG, PNG or MP4 (max 16 MB) from a public https file_url or file_base64 and get a public https link, for a workflow send_media node (media_type document for a PDF).', ['file_url' => $str, 'file_base64' => $str, 'filename' => $str]],
            'file_list'              => ['GET', 'files', 'List the uploaded files with their links, whether a workflow still uses each, and the storage left.', []],
            'file_delete'            => ['POST', 'files/{name}/delete', 'Delete an uploaded file by its name (the 40 character name in its link). Refused while a workflow, campaign or waiting message uses it.', ['name' => ['type' => 'string'], 'force' => ['type' => 'boolean']], ['name']],
            'kb_list'                => ['GET', 'knowledge-base', 'List the AI knowledge base entries (FAQ the AI agent answers from).', []],
            'kb_add'                 => ['POST', 'knowledge-base', 'Add a knowledge base entry: title (for example the customer question) and content (the answer or facts, such as prices). The AI agent uses these when it answers.', ['title' => $str, 'content' => $str, 'is_active' => ['type' => 'boolean']], ['title', 'content']],
            'kb_update'              => ['POST', 'knowledge-base/{id}', 'Change a knowledge base entry (only the fields you send change).', ['id' => $int, 'title' => $str, 'content' => $str, 'is_active' => ['type' => 'boolean']], ['id']],
            'automation_get'         => ['GET', 'automations/{id}', 'One workflow with its trigger, canvas graph (flow_graph) and rules. An old workflow with no saved graph gets one rebuilt from its rules (flow_graph_derived = true), so it can serve as an example.', ['id' => $int], ['id']],
            'automation_create'      => ['POST', 'automations', 'Create a workflow (stays OFF until activated). trigger_type e.g. incoming_message; optional trigger_config object and flow_graph {nodes, edges}. Call automation_schema first for the exact node format and a working example.', ['name' => $str, 'trigger_type' => $str, 'trigger_config' => ['type' => 'object'], 'priority' => $int, 'flow_graph' => ['type' => 'object']], ['name']],
            'automation_update'      => ['POST', 'automations/{id}', 'Change a workflow: name, trigger_type, trigger_config, priority, is_active and/or flow_graph.', ['id' => $int, 'name' => $str, 'trigger_type' => $str, 'trigger_config' => ['type' => 'object'], 'priority' => $int, 'is_active' => ['type' => 'boolean'], 'flow_graph' => ['type' => 'object']], ['id']],
            'automation_duplicate'   => ['POST', 'automations/{id}/duplicate', 'Duplicate a workflow with its rules; the copy stays off.', ['id' => $int], ['id']],
            'automation_toggle'      => ['POST', 'automations/{id}/toggle', 'Switch a workflow on or off.', ['id' => $int], ['id']],
            'automations_trigger'    => ['POST', 'automations/trigger', 'Fire an automation event for a contact (phone or contact_id).', ['event' => $str, 'phone' => $str, 'contact_id' => $int, 'name' => $str, 'data' => ['type' => 'object']], ['event']],
            'social_create_image'    => ['POST', 'social/ai/image', 'Make a picture with the app image AI and add it to the library; returns asset_id. Needs an image AI key in the app.', ['prompt' => $str], ['prompt']],
            'social_publish_image'   => ['POST', 'social/publish', 'ONE call to post ONE library file (photo or video, asset_id) or a public https image_url to the accounts at an exact date and time: when "YYYY-MM-DD HH:MM" (default: in 2 minutes). Use title for the YouTube video title. YouTube needs a video, Instagram a photo or reel. Real post: confirm with the user first.', ['asset_id' => $int, 'image_file' => $file, 'image_url' => $str, 'accounts' => $ids, 'caption' => $str, 'hashtags' => $str, 'when' => $str, 'title' => $str], ['accounts', 'caption']],
            'social_create_plan'     => ['POST', 'social/plans', 'AI writes a multi-day Instagram/Facebook post plan (nothing is posted). Needs category, brief, days, start_date, post_time HH:MM, accounts, tone, language.', ['category' => $str, 'brief' => $str, 'days' => $int, 'start_date' => $str, 'post_time' => $str, 'accounts' => $ids, 'tone' => $str, 'language' => $str], ['category', 'start_date', 'accounts']],
            'social_get_plan'        => ['GET', 'social/plans/{id}', 'Show a plan and its day-by-day items.', ['id' => $int], ['id']],
            'social_plan_image'      => ['POST', 'social/plans/items/{id}/image', 'Make the AI picture for one plan item.', ['id' => $int], ['id']],
            'social_approve_plan'    => ['POST', 'social/plans/{id}/approve', 'Schedule every post of a plan. Real posts: confirm with the user, then pass confirm=true.', ['id' => $int, 'confirm' => ['type' => 'boolean']], ['id']],
            'template_get'           => ['GET', 'templates/{id}', 'One template by id or name: body, variables, status.', ['id' => $str], ['id']],
            'contact_consent'        => ['POST', 'contacts/{id}/consent', 'Record WhatsApp opt-in or opt-out for a contact (id or phone). Only with the real consent of the contact.', ['id' => $str, 'opt_in' => ['type' => 'boolean'], 'source' => $str], ['id', 'opt_in']],
            'send_media_message'     => ['POST', 'messages/send-media', 'Send an image/document/video/audio by public https URL (24h window). Real message: confirm with the user first.', ['to' => $str, 'type' => $str, 'url' => $str, 'caption' => $str, 'filename' => $str], ['to', 'url']],
            'send_template_message'  => ['POST', 'messages/send-template', 'Send an approved WhatsApp template. Sends a real message: confirm with the user first.', ['to' => $str, 'template_name' => $str, 'language' => $str, 'variables' => ['type' => 'array', 'items' => $str], 'header_media_url' => $str], ['to', 'template_name']],
            'send_text_message'      => ['POST', 'messages/send-text', 'Send free-form text (only inside the 24h window). Sends a real message: confirm with the user first.', ['to' => $str, 'text' => $str], ['to', 'text']],
            'inbox_list'             => ['GET', 'messages', 'List recent messages; direction=inbound for incoming only, or filter by phone.', ['phone' => $str, 'direction' => $str, 'after_id' => $int, 'limit' => $int]],
            'message_status'         => ['GET', 'messages/{id}/status', 'Delivery status of a sent message.', ['id' => $str], ['id']],
            'social_list_accounts'   => ['GET', 'social/accounts', 'List connected social accounts with their ids.', []],
            'social_list_library'    => ['GET', 'social/library', 'List photos/videos in the media library.', []],
            'social_list_posts'      => ['GET', 'social/posts', 'List scheduled/published posts between two dates.', ['from' => $str, 'to' => $str]],
            'social_upload_image'    => ['POST', 'social/media', 'Add a picture (JPEG/PNG, max 10 MB) to the library from a public https image_url or image_base64; returns asset_id for social_schedule_media_post.', ['image_file' => $file, 'image_url' => $str, 'image_base64' => $str, 'filename' => $str]],
            'social_schedule_text_post'  => ['POST', 'social/text-post', 'Schedule a text-only post (Facebook, LinkedIn, WhatsApp; not Instagram/YouTube).', ['accounts' => $ids, 'when' => $str, 'caption' => $str, 'hashtags' => $str], ['accounts', 'when', 'caption']],
            'social_schedule_media_post' => ['POST', 'social/schedule', 'Schedule library photo/video posts on accounts (Facebook, Instagram, YouTube...). times are "HH:MM", start_date "YYYY-MM-DD". For a different date or time per file, call this once per file, or use social_publish_image with when. captions = {assetId: {facebook: text, instagram: text, youtube: text, _title: YouTube title}}.', ['assets' => $ids, 'accounts' => $ids, 'start_date' => $str, 'times' => ['type' => 'array', 'items' => $str], 'caption' => $str, 'hashtags' => $str, 'captions' => ['type' => 'object']], ['assets', 'accounts', 'start_date', 'times']],
            'social_reschedule_post' => ['POST', 'social/targets/{target_id}/reschedule', 'Move a scheduled post target to a new time ("YYYY-MM-DD HH:MM").', ['target_id' => $int, 'when' => $str], ['target_id', 'when']],
            'social_cancel_post'     => ['POST', 'social/targets/{target_id}/cancel', 'Cancel a scheduled post target.', ['target_id' => $int], ['target_id']],
            'social_retry_post'      => ['POST', 'social/targets/{target_id}/retry', 'Retry a failed post target.', ['target_id' => $int], ['target_id']],
            'social_delete_post'     => ['POST', 'social/targets/{target_id}/delete', 'Delete a post target from the app (not from the platform).', ['target_id' => $int], ['target_id']],
            'account_info'           => ['GET', 'account', 'Account profile and WhatsApp connection status (provider, phone number, quality rating, messaging limit).', []],
            'wallet_balance'         => ['GET', 'account/wallet', 'WhatsApp wallet balance, currency and state (off, ok, low, empty) of this client.', []],
            'campaign_resume'        => ['POST', 'campaigns/{id}/resume', 'Resume a paused campaign. Sends real messages again: confirm with the user first.', ['id' => $int], ['id']],
            'email_identities_list'  => ['GET', 'email/identities', 'List the email sending identities (domains and senders) with their verification status.', []],
            'email_identity_get'     => ['GET', 'email/identities/{id}', 'One email sending domain with its verification status (id is the domain).', ['id' => $str], ['id']],
            'email_identity_dns'     => ['GET', 'email/identities/{id}/dns-records', 'DNS records to add for an email sending domain (id is the domain).', ['id' => $str], ['id']],
            'email_identity_create'  => ['POST', 'email/identities', 'Start verification of a new email sending domain on Amazon SES. Then read its DNS records with email_identity_dns.', ['domain' => $str, 'email' => $str, 'name' => $str], ['domain']],
            'groups_list'            => ['GET', 'customer-groups', 'List customer groups (tags) with ids.', []],
            'group_create'           => ['POST', 'customer-groups', 'Create a customer group (name 2 to 30 characters, optional hex color).', ['name' => $str, 'color' => $str], ['name']],
            'attributes_list'        => ['GET', 'attributes', 'List the custom contact fields (attributes).', []],
            'attribute_create'       => ['POST', 'attributes', 'Add a custom contact field: attr_key (letters, numbers, _), label, type text|number|date.', ['attr_key' => $str, 'label' => $str, 'type' => $str], ['attr_key', 'label']],
            'quick_replies_list'     => ['GET', 'quick-replies', 'List the inbox quick replies (shortcut snippets).', []],
            'quick_reply_create'     => ['POST', 'quick-replies', 'Add an inbox quick reply: shortcut (typed as /shortcut), title, message.', ['shortcut' => $str, 'title' => $str, 'message' => $str], ['shortcut', 'title', 'message']],
            'keywords_list'          => ['GET', 'keywords', 'List the keyword auto-replies.', []],
            'keyword_create'         => ['POST', 'keywords', 'Add a text keyword auto-reply: keyword, match_type exact|contains|starts_with, response_content, is_active (default false: the keyword stays off until you switch it on).', ['keyword' => $str, 'match_type' => $str, 'response_content' => $str, 'is_active' => ['type' => 'boolean']], ['keyword', 'response_content']],
            'inbox_conversations'    => ['GET', 'inbox/conversations', 'Team Inbox conversations (WhatsApp, Instagram, Messenger) with status, unread count, assigned agent, last message and whether the 24 hour window is open. Filters: status open|pending|resolved|chatbot|intervened|all, channel, unread_only=1, assigned_to=unassigned or agent id, q, limit, offset.', ['status' => $str, 'channel' => $str, 'unread_only' => $int, 'assigned_to' => $str, 'q' => $str, 'limit' => $int, 'offset' => $int]],
            'inbox_messages'         => ['GET', 'inbox/{id}/messages', 'Message history of one conversation (id is the contact_id from inbox_conversations), oldest first, plus internal notes. Reading does not mark it read. Use after_id to get only new messages.', ['id' => $int, 'limit' => $int, 'before_id' => $int, 'after_id' => $int], ['id']],
            'inbox_mark_read'        => ['POST', 'inbox/{id}/read', 'Mark a conversation as read.', ['id' => $int], ['id']],
            'inbox_assign'           => ['POST', 'inbox/{id}/assign', 'Assign a conversation to a team member (assigned_to = id from agents_list) or null to unassign (always send assigned_to).', ['id' => $int, 'assigned_to' => $int], ['id']],
            'inbox_set_status'       => ['POST', 'inbox/{id}/status', 'Change a conversation status: open, pending, resolved, chatbot or intervened. Resolving a WhatsApp chat sends the customer the satisfaction survey, like the app does.', ['id' => $int, 'status' => $str], ['id', 'status']],
            'inbox_add_note'         => ['POST', 'inbox/{id}/note', 'Add a private internal note to a conversation (the customer never sees it).', ['id' => $int, 'note' => $str], ['id', 'note']],
            'inbox_reply'            => ['POST', 'inbox/{id}/reply', 'Reply on an Instagram or Messenger conversation (inside the 24 hour window). Real message. For WhatsApp use send_text_message or send_template_message.', ['id' => $int, 'text' => $str], ['id', 'text']],
            'team_members'           => ['GET', 'team/members', 'Team members (users) of this client that have a phone number: user_id, name, role (super-admin, admin, manager, agent), phone and whether their WhatsApp 24 hour window is open. Use it to send updates to the manager or the assigned agent.', ['role' => $str]],
            'agent_report_save'      => ['POST', 'agent/report', 'Save the report of an agent run in the activity log of this client: summary, answered, handed_over, problems.', ['summary' => $str, 'answered' => $int, 'handed_over' => $int, 'problems' => $str], ['summary']],
            'social_suggest_captions' => ['POST', 'social/ai/captions', 'Generate AI caption suggestions for a topic.', ['topic' => $str, 'platform' => $str, 'tone' => $str, 'language' => $str], ['topic']],
        ];
    }

    /**
     * Only the tools that read (GET). The platform MCP offers these in its read mode.
     *
     * @return array<string, array<int, mixed>>
     */
    public function readTools(): array
    {
        $out = [];
        foreach ($this->tools() as $name => $t) {
            if ($t[0] === 'GET') {
                $out[$name] = $t;
            }
        }

        return $out;
    }

    /**
     * Every tool except the ones that delete. The platform MCP offers these in its update mode.
     *
     * @return array<string, array<int, mixed>>
     */
    public function updateTools(): array
    {
        $out = [];
        foreach ($this->tools() as $name => $t) {
            if (preg_match('/_delete(_|$)/', $name) !== 1) {
                $out[$name] = $t;
            }
        }

        return $out;
    }

    /**
     * Tool list for tools/list. $extra properties are added first to every tool and are required (the platform client argument).
     *
     * @param array<string, array<int, mixed>> $tools
     * @param array<string, mixed>            $extra
     *
     * @return list<array<string, mixed>>
     */
    public function toolList(array $tools, array $extra = []): array
    {
        $out = [];
        foreach ($tools as $name => $t) {
            $properties = $extra + $t[3];
            $schema     = ['type' => 'object', 'properties' => $properties === [] ? (object) [] : $properties];
            $required   = array_merge(array_keys($extra), $t[4] ?? []);
            if ($required !== []) {
                $schema['required'] = $required;
            }
            $tool = [
                'name'        => $name,
                'description' => $t[2],
                'inputSchema' => $schema,
                'annotations' => ['readOnlyHint' => $t[0] === 'GET', 'destructiveHint' => (bool) preg_match('/_(delete|cancel)(_|$)/', $name)],
            ];
            if (isset($t[3]['image_file'])) {
                $tool['_meta'] = ['openai/fileParams' => ['image_file']]; // ChatGPT sends the chat picture as {download_url, file_id}
            }
            $out[] = $tool;
        }

        return $out;
    }

    /**
     * Forward one tool call to its /api/v1 endpoint with the caller's auth headers.
     *
     * @param array<int, mixed>     $tool    one entry of tools()
     * @param array<string, mixed>  $args
     * @param array<string, string> $headers
     *
     * @return array{ok: bool, status: int, body: string}
     */
    public function call(string $name, array $tool, array $args, array $headers, bool $onlyDeclared = false): array
    {
        [$httpMethod, $path] = $tool;
        if (isset($args['image_file']['download_url']) && empty($args['image_url'])) {
            $args['image_url'] = (string) $args['image_file']['download_url'];
        }
        unset($args['image_file']);
        // The platform MCP forwards only the arguments the tool declares, so a caller cannot add other query keys or body fields.
        if ($onlyDeclared) {
            foreach (array_keys($args) as $argName) {
                if (! isset($tool[3][$argName])) {
                    unset($args[$argName]);
                }
            }
        }
        // A path value (id, phone with spaces, template or file name, message id) may only hold these characters, so an
        // encoded "%2e%2e" or "/" can never turn into another API path. Values of only dots are refused too.
        $badValue = false;
        $path     = (string) preg_replace_callback('/\{(\w+)\}/', static function (array $m) use (&$args, &$badValue): string {
            $v = trim((string) ($args[$m[1]] ?? ''));
            unset($args[$m[1]]);
            if (preg_match('/^[A-Za-z0-9_.@+=:() \-]{1,191}$/', $v) !== 1 || trim($v, '.') === '') {
                $badValue = true;
            }

            return rawurlencode($v);
        }, $path);
        if ($badValue) {
            return ['ok' => false, 'status' => 400, 'body' => '{"status":"error","message":"Invalid id or name in the tool arguments."}'];
        }

        try {
            $opts = ['headers' => $headers + ['Accept' => 'application/json'], 'timeout' => 60, 'http_errors' => false];
            if ($httpMethod === 'GET') {
                $url = site_url('api/v1/' . $path) . ($args !== [] ? '?' . http_build_query($args) : '');
            } else {
                $url          = site_url('api/v1/' . $path);
                $opts['json'] = (object) $args;
            }
            $res    = \Config\Services::curlrequest(['baseURI' => ''], null, null, false)->request($httpMethod, $url, $opts);
            $body   = (string) $res->getBody();
            $status = $res->getStatusCode();
        } catch (Throwable $e) {
            log_message('error', 'McpToolCatalog tool ' . $name . ' failed: ' . $e->getMessage());
            $body   = '{"status":"error","message":"The tool could not reach the service."}';
            $status = 502;
        }

        return ['ok' => $status < 400, 'status' => $status, 'body' => $body];
    }
}
