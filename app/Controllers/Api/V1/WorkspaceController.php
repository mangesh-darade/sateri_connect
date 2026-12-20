<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Models\KeywordModel;
use App\Models\TagModel;
use CodeIgniter\HTTP\ResponseInterface;
use InvalidArgumentException;

/**
 * REST API v1 for the small setup lists of a workspace: customer groups, custom contact fields (attributes),
 * quick replies and keyword auto-replies. Each has a list and an add endpoint. Nothing is deleted through the API.
 */
class WorkspaceController extends BaseV1Controller
{
    /** GET /api/v1/customer-groups */
    public function groups(): ResponseInterface
    {
        $rows = model(TagModel::class)->orderBy('name', 'ASC')->findAll(500);
        $list = [];
        foreach ($rows as $row) {
            $list[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'color' => (string) ($row['color'] ?? '')];
        }

        return $this->respondSuccess(['groups' => $list, 'total' => count($list)], 'Customer groups loaded.');
    }

    /** POST /api/v1/customer-groups  {name, color?} */
    public function createGroup(): ResponseInterface
    {
        $input = $this->getJsonPayload();
        $name  = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 30) {
            return $this->respondError('Group name must be 2 to 30 characters.', 422);
        }
        $tagModel = model(TagModel::class);
        if ($tagModel->where('name', $name)->first() !== null) {
            return $this->respondError('A group with this name already exists.', 422);
        }
        $color = trim((string) ($input['color'] ?? '#6B7280'));
        if ($color !== '' && preg_match('/^#[0-9A-Fa-f]{3,8}$/', $color) !== 1) {
            return $this->respondError('Color must be a hex value like #6B7280.', 422);
        }
        $id = (int) $tagModel->insert(['name' => $name, 'color' => $color !== '' ? $color : '#6B7280']);
        if ($id <= 0) {
            return $this->respondError('Unable to create group.', 422);
        }
        log_activity('create', 'customer_groups', 'Customer group created via API', ['group_id' => $id]);

        return $this->respondSuccess(['id' => $id, 'name' => $name], 'Customer group created.');
    }

    /** GET /api/v1/attributes */
    public function attributes(): ResponseInterface
    {
        $rows = service('contactAttributes')->definitions();

        return $this->respondSuccess(['attributes' => array_values($rows), 'total' => count($rows)], 'Attributes loaded.');
    }

    /** POST /api/v1/attributes  {attr_key, label, type?} */
    public function createAttribute(): ResponseInterface
    {
        try {
            $row = service('contactAttributes')->saveDefinition($this->getJsonPayload(), null);
        } catch (InvalidArgumentException $e) {
            return $this->respondError($e->getMessage(), 422);
        }
        log_activity('create', 'attributes', 'Attribute ' . $row['attr_key'] . ' added via API', ['attribute_id' => (int) $row['id']]);

        return $this->respondSuccess(['attribute' => $row], 'Attribute added.');
    }

    /** GET /api/v1/quick-replies */
    public function quickReplies(): ResponseInterface
    {
        $rows = service('quickReplies')->all();

        return $this->respondSuccess(['quick_replies' => $rows, 'total' => count($rows)], 'Quick replies loaded.');
    }

    /** POST /api/v1/quick-replies  {shortcut, title, message} */
    public function createQuickReply(): ResponseInterface
    {
        try {
            $row = service('quickReplies')->save($this->getJsonPayload(), null, $this->currentUserId());
        } catch (InvalidArgumentException $e) {
            return $this->respondError($e->getMessage(), 422);
        }
        log_activity('create', 'quick_replies', 'Quick reply /' . $row['shortcut'] . ' added via API', ['quick_reply_id' => (int) $row['id']]);

        return $this->respondSuccess(['quick_reply' => $row], 'Quick reply added.');
    }

    /** GET /api/v1/keywords */
    public function keywords(): ResponseInterface
    {
        $rows = model(KeywordModel::class)->orderBy('menu_order', 'ASC')->findAll(500);
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'               => (int) $row['id'],
                'keyword'          => (string) $row['keyword'],
                'match_type'       => (string) $row['match_type'],
                'response_type'    => (string) $row['response_type'],
                'response_content' => (string) ($row['response_content'] ?? ''),
                'is_active'        => (int) $row['is_active'],
            ];
        }

        return $this->respondSuccess(['keywords' => $list, 'total' => count($list)], 'Keywords loaded.');
    }

    /** POST /api/v1/keywords  {keyword, match_type?, response_content, is_active?}  text auto-reply only; inactive unless is_active is true */
    public function createKeyword(): ResponseInterface
    {
        $input     = $this->getJsonPayload();
        $keyword   = trim((string) ($input['keyword'] ?? ''));
        $matchType = strtolower(trim((string) ($input['match_type'] ?? 'contains')));
        $content   = trim((string) ($input['response_content'] ?? ''));
        if ($keyword === '' || mb_strlen($keyword) > 191) {
            return $this->respondError('keyword is required (max 191 characters).', 422);
        }
        if (! in_array($matchType, ['exact', 'contains', 'contains_any', 'starts_with'], true)) {
            return $this->respondError('match_type must be exact, contains or starts_with.', 422);
        }
        if ($content === '') {
            return $this->respondError('response_content is required.', 422);
        }

        $model = model(KeywordModel::class);
        if ($model->where('keyword', $keyword)->where('match_type', $matchType)->first() !== null) {
            return $this->respondError('This keyword already exists with the same match_type.', 422);
        }
        $maxOrder = (int) (db_connect()->table('keywords')->selectMax('menu_order')->get()->getRow()->menu_order ?? 0);
        $id       = $model->insert([
            'keyword'          => $keyword,
            'match_type'       => $matchType,
            'response_type'    => 'text',
            'response_content' => $content,
            'response_payload' => [
                'type'         => 'text',
                'text'         => ['preview_url' => false, 'body' => $content],
                '_provider'    => function_exists('whatsapp_provider') ? whatsapp_provider() : (new \App\Libraries\SettingsService())->getWhatsAppProvider(),
                '_generated'   => false,
            ],
            'parent_id'        => null,
            'menu_order'       => $maxOrder + 1,
            'is_active'        => filter_var($input['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
        ]);
        if (! $id) {
            return $this->respondError('Unable to add the keyword.', 422);
        }
        log_activity('create', 'keywords', 'Keyword added via API', ['keyword_id' => (int) $id]);

        return $this->respondSuccess(['id' => (int) $id, 'keyword' => $keyword], 'Keyword added.');
    }
}
