<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Libraries\InboxStatus;
use App\Models\ContactModel;
use App\Models\ConversationModel;
use App\Models\InternalNoteModel;
use App\Models\MessageModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * REST API v1 Team Inbox for an AI agent: conversations (WhatsApp, Instagram, Messenger), message history,
 * mark read, assign, change status, internal note, and a reply on Instagram / Messenger. WhatsApp replies use
 * /api/v1/messages/send-text and send-template (24 hour window and consent rules live there).
 * Nothing is deleted through the API.
 */
class InboxController extends BaseV1Controller
{
    /** GET /api/v1/inbox/conversations?status=open&channel=all&unread_only=1&assigned_to=unassigned|id&q=&limit=50&offset=0 */
    public function conversations(): ResponseInterface
    {
        $status     = strtolower(trim((string) ($this->request->getGet('status') ?? 'open')));
        $channel    = strtolower(trim((string) ($this->request->getGet('channel') ?? 'all')));
        $search     = trim((string) ($this->request->getGet('q') ?? ''));
        $assignedTo = (string) ($this->request->getGet('assigned_to') ?? '');
        $limit      = max(1, min(100, (int) ($this->request->getGet('limit') ?? 50)));
        $offset     = max(0, (int) ($this->request->getGet('offset') ?? 0));

        $db      = db_connect();
        $builder = $db->table('conversations cv')
            ->select('cv.id, cv.contact_id, cv.status, cv.unread_count, cv.assigned_to, cv.last_message_at, c.name, c.mobile, c.last_reply_at, c.channel AS contact_channel, m.content AS last_content, m.direction AS last_direction, m.message_type AS last_type')
            ->join('contacts c', 'c.id = cv.contact_id')
            ->join('messages m', 'm.id = cv.last_message_id', 'left');
        if ($db->fieldExists('deleted_at', 'contacts')) {
            $builder->where('c.deleted_at', null);
        }
        InboxStatus::applyStatusFilter($builder, $status);
        if (in_array($channel, ['whatsapp', 'instagram', 'messenger'], true)) {
            $builder->where('c.channel', $channel);
        }
        if ((int) ($this->request->getGet('unread_only') ?? 0) === 1) {
            $builder->where('cv.unread_count >', 0);
        }
        if ($assignedTo === 'unassigned') {
            $builder->where('cv.assigned_to', null);
        } elseif ((int) $assignedTo > 0) {
            $builder->where('cv.assigned_to', (int) $assignedTo);
        }
        if ($search !== '') {
            $builder->groupStart()->like('c.name', $search)->orLike('c.mobile', $search)->groupEnd();
        }
        $rows = $builder->orderBy('cv.last_message_at', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'contact_id'      => (int) $row['contact_id'],
                'name'            => (string) ($row['name'] ?? ''),
                'mobile'          => (string) ($row['mobile'] ?? ''),
                'channel'         => (string) ($row['contact_channel'] ?? 'whatsapp'),
                'status'          => InboxStatus::normalize((string) ($row['status'] ?? 'open')),
                'unread_count'    => (int) ($row['unread_count'] ?? 0),
                'assigned_to'     => $row['assigned_to'] === null ? null : (int) $row['assigned_to'],
                'within_24h'      => contact_within_24h_window(['id' => (int) $row['contact_id'], 'last_reply_at' => $row['last_reply_at'] ?? null], false),
                'last_message_at' => (string) ($row['last_message_at'] ?? ''),
                'last_message'    => mb_substr((string) ($row['last_content'] ?? ''), 0, 200),
                'last_direction'  => (string) ($row['last_direction'] ?? ''),
                'last_type'       => (string) ($row['last_type'] ?? ''),
            ];
        }

        return $this->respondSuccess(['conversations' => $list, 'total' => count($list)], 'Conversations loaded.');
    }

    /** GET /api/v1/inbox/{contact_id}/messages?limit=50&before_id=&after_id=  (reading does not mark anything as read) */
    public function messages(string $contactId): ResponseInterface
    {
        $contact = model(ContactModel::class)->find((int) $contactId);
        if ($contact === null) {
            return $this->respondError('Contact not found.', 404);
        }
        $limit    = max(1, min(100, (int) ($this->request->getGet('limit') ?? 50)));
        $beforeId = (int) ($this->request->getGet('before_id') ?? 0);
        $afterId  = (int) ($this->request->getGet('after_id') ?? 0);

        $model = model(MessageModel::class)->where('contact_id', (int) $contactId);
        if ($afterId > 0) {
            $rows = $model->where('id >', $afterId)->orderBy('id', 'ASC')->findAll($limit);
        } else {
            if ($beforeId > 0) {
                $model->where('id <', $beforeId);
            }
            $rows = array_reverse($model->orderBy('id', 'DESC')->findAll($limit));
        }

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'         => (int) $row['id'],
                'direction'  => (string) $row['direction'],
                'type'       => (string) $row['message_type'],
                'content'    => (string) ($row['content'] ?? ''),
                'media_url'  => (string) ($row['media_url'] ?? ''),
                'status'     => (string) ($row['status'] ?? ''),
                'created_at' => (string) ($row['created_at'] ?? ''),
            ];
        }
        $notes = [];
        foreach (model(InternalNoteModel::class)->getForContact((int) $contactId) as $note) {
            $notes[] = ['id' => (int) $note['id'], 'note' => (string) $note['note'], 'created_at' => (string) ($note['created_at'] ?? '')];
        }

        return $this->respondSuccess([
            'contact'    => ['id' => (int) $contact['id'], 'name' => (string) ($contact['name'] ?? ''), 'mobile' => (string) ($contact['mobile'] ?? ''), 'channel' => (string) ($contact['channel'] ?? 'whatsapp')],
            'within_24h' => contact_within_24h_window($contact, false),
            'messages'   => $list,
            'notes'      => $notes,
        ], 'Messages loaded.');
    }

    /** POST /api/v1/inbox/{contact_id}/{read|assign|status|note|reply} */
    public function act(string $contactId, string $action): ResponseInterface
    {
        $contactId = (int) $contactId;
        $contact   = model(ContactModel::class)->find($contactId);
        if ($contact === null) {
            return $this->respondError('Contact not found.', 404);
        }
        $input = $this->getJsonPayload();

        try {
            return match ($action) {
                'read'   => $this->markRead($contactId),
                'assign' => $this->assign($contactId, $input),
                'status' => $this->setStatus($contactId, $contact, $input),
                'note'   => $this->addNote($contactId, $input),
                'reply'  => $this->reply($contactId, $contact, $input),
                default  => $this->respondError('Unknown action.', 404),
            };
        } catch (Throwable $e) {
            log_message('error', 'Inbox API {action} failed: {msg}', ['action' => $action, 'msg' => $e->getMessage()]);

            return $this->respondError('The inbox action could not finish.', 500);
        }
    }

    private function markRead(int $contactId): ResponseInterface
    {
        $conversation = model(ConversationModel::class)->findByContact($contactId);
        if ($conversation !== null) {
            model(ConversationModel::class)->resetUnread((int) $conversation['id']);
        }
        model(MessageModel::class)->where('contact_id', $contactId)->where('direction', 'inbound')->where('is_read', 0)->set(['is_read' => 1])->update();

        return $this->respondSuccess(['contact_id' => $contactId], 'Marked as read.');
    }

    /** @param array<string, mixed> $input */
    private function assign(int $contactId, array $input): ResponseInterface
    {
        if (! array_key_exists('assigned_to', $input)) {
            return $this->respondError('assigned_to is required: an agent id, or null to unassign.', 422);
        }
        $assignedTo = ($input['assigned_to'] ?? null) === null || $input['assigned_to'] === '' ? null : (int) $input['assigned_to'];
        if ($assignedTo !== null) {
            $agent = model(UserModel::class)->find($assignedTo);
            if ($agent === null || ($agent['status'] ?? '') !== 'active') {
                return $this->respondError('Invalid agent. Use an id from agents_list.', 422);
            }
        }
        model(ContactModel::class)->update($contactId, ['assigned_to' => $assignedTo]);
        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId);
        model(ConversationModel::class)->update((int) $conversation['id'], ['assigned_to' => $assignedTo]);
        log_activity('assign', 'chat', 'Conversation assigned via API', ['contact_id' => $contactId, 'assigned_to' => $assignedTo]);

        return $this->respondSuccess(['contact_id' => $contactId, 'assigned_to' => $assignedTo], 'Assigned.');
    }

    /**
     * @param array<string, mixed> $contact
     * @param array<string, mixed> $input
     */
    private function setStatus(int $contactId, array $contact, array $input): ResponseInterface
    {
        $status = InboxStatus::normalize((string) ($input['status'] ?? ''));
        if (! InboxStatus::isWritable($status)) {
            return $this->respondError('status must be open, pending, resolved, chatbot or intervened.', 422);
        }
        $channel      = strtolower(trim((string) ($contact['channel'] ?? 'whatsapp'))) ?: 'whatsapp';
        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId, $channel);
        $payload      = ['status' => $status];
        $db           = db_connect();
        if ($status === InboxStatus::INTERVENED && $db->fieldExists('intervened_at', 'conversations')) {
            $payload['intervened_at'] = date('Y-m-d H:i:s');
        }
        if ($status === InboxStatus::OPEN && $db->fieldExists('frt_due_at', 'conversations')) {
            $payload['frt_due_at'] = InboxStatus::defaultFrtDueAt();
        }
        model(ConversationModel::class)->update((int) $conversation['id'], $payload);
        log_activity('status', 'chat', 'Conversation ' . $status . ' via API', ['contact_id' => $contactId, 'status' => $status]);
        if ($status === InboxStatus::RESOLVED && $channel === 'whatsapp') {
            (new \App\Libraries\CsatSurvey())->ask($contact, $conversation);
        }

        return $this->respondSuccess(['contact_id' => $contactId, 'status' => $status], 'Conversation updated.');
    }

    /** @param array<string, mixed> $input */
    private function addNote(int $contactId, array $input): ResponseInterface
    {
        $note = trim((string) ($input['note'] ?? ''));
        if ($note === '') {
            return $this->respondError('note is required.', 422);
        }
        $id = model(InternalNoteModel::class)->insert(['contact_id' => $contactId, 'user_id' => $this->currentUserId(), 'note' => $note, 'is_internal' => 1]);
        if (! $id) {
            return $this->respondError('Failed to save the note.', 422);
        }
        log_activity('create', 'contacts', 'Internal note added via API', ['contact_id' => $contactId, 'note_id' => (int) $id]);

        return $this->respondSuccess(['note_id' => (int) $id], 'Note added.');
    }

    /**
     * Free text reply on Instagram or Messenger (inside the 24 hour window).
     *
     * @param array<string, mixed> $contact
     * @param array<string, mixed> $input
     */
    private function reply(int $contactId, array $contact, array $input): ResponseInterface
    {
        $channel = strtolower(trim((string) ($contact['channel'] ?? 'whatsapp'))) ?: 'whatsapp';
        if (! in_array($channel, ['instagram', 'messenger'], true)) {
            return $this->respondError('This is a WhatsApp chat. Use send_text_message or send_template_message with the phone number.', 422);
        }
        $text = trim((string) ($input['text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 2000) {
            return $this->respondError('text is required (up to 2000 characters).', 422);
        }
        if (! contact_within_24h_window($contact, true)) {
            return $this->respondError('Outside the 24-hour messaging window for this channel.', 422);
        }
        $settings = service('settingsService');
        $pageApi  = service('pageMessaging');
        if (! $pageApi->isConfigured()) {
            return $this->respondError('Page messaging is not configured in Settings.', 422);
        }
        if (($channel === 'instagram' && ! $settings->isInstagramInboxEnabled()) || ($channel === 'messenger' && ! $settings->isMessengerInboxEnabled())) {
            return $this->respondError('This inbox is disabled in Settings.', 422);
        }
        $recipientId = trim((string) ($contact['external_id'] ?? ''));
        if ($recipientId === '') {
            return $this->respondError('Contact has no channel recipient id.', 422);
        }

        try {
            // Reply from the Page (or its Instagram account) this conversation came in on.
            $result = (new \App\Libraries\ChannelSender())->pageApiFor($contact)->sendText($recipientId, $text, $channel);
        } catch (Throwable $e) {
            log_message('error', 'API Inbox::reply failed contact={id}: {msg}', ['id' => $contactId, 'msg' => $e->getMessage()]);

            return $this->respondError(\App\Libraries\MetaApiErrorMapper::forUser($e, $channel), 502);
        }
        $externalId = (string) ($result['message_id'] ?? $result['id'] ?? '');

        $conversation = model(ConversationModel::class)->findOrCreateForContact($contactId, $channel);
        $messageId    = model(MessageModel::class)->insert([
            'contact_id'          => $contactId,
            'conversation_id'     => (int) $conversation['id'],
            'channel'             => $channel,
            'direction'           => 'outbound',
            'message_type'        => 'text',
            'external_message_id' => $externalId !== '' ? $externalId : null,
            'content'             => $text,
            'payload'             => $result,
            'status'              => 'sent',
            'is_read'             => 1,
        ]);
        model(ConversationModel::class)->update((int) $conversation['id'], ['last_message_id' => $messageId, 'last_message_at' => date('Y-m-d H:i:s'), 'status' => 'open']);
        model(ContactModel::class)->update($contactId, ['last_message_at' => date('Y-m-d H:i:s')]);
        log_activity('send', 'chat', 'Outbound message sent via API', ['contact_id' => $contactId, 'message_id' => (int) $messageId, 'channel' => $channel]);

        return $this->respondSuccess(['message_id' => (int) $messageId], 'Message sent.');
    }
}
