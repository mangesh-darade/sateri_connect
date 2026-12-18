<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\NotificationModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Live notification poll + mark-read for header bell / browser alerts.
 */
class Notifications extends BaseController
{
    public function poll(): ResponseInterface
    {
        $uid = $this->userId();
        if ($uid === null || $uid <= 0) {
            return $this->jsonResponse(false, null, 'Unauthorized.', [], 401);
        }

        // Lightweight background heartbeat: process any due delayed automation jobs
        try {
            (new \App\Libraries\AutomationEngine())->processDelayedJobs();
        } catch (\Throwable) {
            // non-blocking
        }

        $sinceId = max(0, (int) ($this->request->getGet('since_id') ?? 0));
        $limit   = max(1, min(30, (int) ($this->request->getGet('limit') ?? 12)));

        $model  = model(NotificationModel::class);
        $unread = $model->enrichForUi($model->getUnreadForUser($uid, $limit));
        $count  = $model->countUnreadForUser($uid);

        // Team Inbox badge = chats with unread messages (not the notification count).
        $unreadChats = 0;
        if (function_exists('can') && can('chat.view')) {
            try {
                $unreadChats = (int) db_connect()->table('conversations cv')
                    ->join('contacts c', 'c.id = cv.contact_id')
                    ->where('cv.unread_count >', 0)
                    ->where('c.deleted_at', null)
                    ->countAllResults();
            } catch (\Throwable) {
                $unreadChats = 0;
            }
        }

        $fresh = [];
        if ($sinceId > 0) {
            $fresh = $model->enrichForUi(
                model(NotificationModel::class)
                    ->where('user_id', $uid)
                    ->where('id >', $sinceId)
                    ->orderBy('id', 'ASC')
                    ->findAll(20)
            );
        }

        $maxId = 0;
        foreach ($unread as $row) {
            $maxId = max($maxId, (int) ($row['id'] ?? 0));
        }
        foreach ($fresh as $row) {
            $maxId = max($maxId, (int) ($row['id'] ?? 0));
        }

        return $this->jsonResponse(true, [
            'unread_count' => $count,
            'unread_chats' => $unreadChats,
            'items'        => $unread,
            'fresh'        => $fresh,
            'max_id'       => $maxId,
            'server_time'  => date('Y-m-d H:i:s'),
            'poll_hint_ms' => 2500,
        ]);
    }

    public function markRead(int $id): ResponseInterface
    {
        $uid = $this->userId();
        if ($uid === null || $uid <= 0) {
            return $this->jsonResponse(false, null, 'Unauthorized.', [], 401);
        }

        $ok = model(NotificationModel::class)->markAsRead($id, $uid);

        return $this->jsonResponse($ok, null, $ok ? 'Marked read.' : 'Not found.');
    }

    public function markAllRead(): ResponseInterface
    {
        $uid = $this->userId();
        if ($uid === null || $uid <= 0) {
            return $this->jsonResponse(false, null, 'Unauthorized.', [], 401);
        }

        model(NotificationModel::class)->markAllAsRead($uid);

        return $this->jsonResponse(true, null, 'All marked read.');
    }
}
