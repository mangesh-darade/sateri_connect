<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\ActivityLogger;
use App\Models\MediaModel;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Local media upload and secure file serving.
 */
class Media extends BaseController
{
    protected string $uploadPath = WRITEPATH . 'uploads/media/';

    public function upload(): ResponseInterface
    {
        if ($denied = $this->requirePermission('chat.send')) {
            return $denied;
        }

        $file = $this->request->getFile('file') ?? $this->request->getFile('media');
        if ($file === null || ! $file->isValid()) {
            return $this->jsonResponse(false, null, 'No valid file uploaded.', [], 422);
        }

        $mime = $file->getMimeType();
        $problem = \App\Libraries\MediaPolicy::check((string) $mime, (int) $file->getSize());
        if ($problem !== null) {
            return $this->jsonResponse(false, null, $problem, [], 422);
        }

        if (! is_dir($this->uploadPath)) {
            mkdir($this->uploadPath, 0755, true);
        }

        $newName = $file->getRandomName();
        try {
            $file->move($this->uploadPath, $newName);
        } catch (Throwable $e) {
            log_message('error', 'Media upload failed: {msg}', ['msg' => $e->getMessage()]);

            return $this->jsonResponse(false, null, 'Upload failed. Please try again.', [], 500);
        }

        $relative = 'uploads/media/' . $newName;
        $fullPath = $this->uploadPath . $newName;

        $waMediaId = null;
        $uploadToCheerio = (string) (
            $this->request->getPost('upload_to_cheerio')
            ?? $this->request->getPost('upload_to_meta')
            ?? '0'
        ) === '1';

        if ($uploadToCheerio) {
            try {
                $result = service('whatsApp')->uploadMedia($fullPath, $mime);
                $waMediaId = $result['id'] ?? null;
            } catch (Throwable $e) {
                log_message('warning', 'External media upload failed: {msg}', ['msg' => $e->getMessage()]);
            }
        }

        $id = model(MediaModel::class)->insert([
            'filename'      => $newName,
            'original_name' => $file->getClientName(),
            'mime_type'     => $mime,
            'size'          => $file->getSize(),
            'path'          => $relative,
            'wa_media_id'   => $waMediaId,
            'url'           => site_url('media/serve/' . $newName),
            'uploaded_by'   => $this->userId(),
        ]);

        if (! $id) {
            return $this->jsonResponse(false, null, 'Failed to save media record.', model(MediaModel::class)->errors(), 500);
        }

        $media = model(MediaModel::class)->find((int) $id);
        (new ActivityLogger())->log('upload', 'media', 'Media uploaded', ['media_id' => $id]);

        return $this->jsonResponse(true, $media, 'File uploaded.');
    }

    /**
     * Public, token-signed download of an uploaded template header sample, so the WhatsApp provider can fetch it.
     * No session: the signed, expiring token is the only credential (see LocalMediaUrl::signedSampleUrl).
     */
    public function sample(string $token = ''): ResponseInterface
    {
        $filename = \App\Libraries\LocalMediaUrl::filenameFromSampleToken($token);
        $path     = $filename !== null ? $this->uploadPath . $filename : '';
        if ($filename === null || ! is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        return $this->response
            ->setHeader('Content-Type', (string) \App\Libraries\LocalMediaUrl::sampleMime($filename))
            ->setHeader('Content-Length', (string) filesize($path))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(file_get_contents($path) ?: '');
    }

    /**
     * Public image used inside email HTML (img src). No session: mail clients fetch it.
     * Only files saved by EmailManager::uploadImage with a random name are served.
     */
    public function emailImage(string $filename = ''): ResponseInterface
    {
        $types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $ext   = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $path  = WRITEPATH . 'uploads/email_images/' . $filename;

        if (preg_match('/^[A-Za-z0-9_]+\.[a-z]+$/', $filename) !== 1 || ! isset($types[$ext]) || ! is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        return $this->response
            ->setHeader('Content-Type', $types[$ext])
            ->setHeader('Content-Length', (string) filesize($path))
            ->setHeader('Cache-Control', 'public, max-age=31536000')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(file_get_contents($path) ?: '');
    }

    /**
     * GET media/public/{file}?exp=<unix>&sig=<hmac>: no login, valid only with the signature made by
     * LocalMediaUrl::signedPublicUrl (one hour). Meta fetches Instagram / Messenger attachments here.
     */
    public function publicFile(string $filename = ''): ResponseInterface
    {
        $filename = basename(rawurldecode($filename));
        $exp      = (int) $this->request->getGet('exp');
        $sig      = (string) $this->request->getGet('sig');
        $path     = $this->uploadPath . $filename;

        if (! \App\Libraries\LocalMediaUrl::publicLinkValid($filename, $exp, $sig) || ! is_file($path)) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        $mime = strtolower((string) (mime_content_type($path) ?: ''));
        if (\App\Libraries\MediaPolicy::check($mime, (int) filesize($path)) !== null) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        return $this->response
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Length', (string) filesize($path))
            ->setHeader('Cache-Control', 'private, no-store')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(file_get_contents($path) ?: '');
    }

    public function serve(string $filename): ResponseInterface
    {
        if ($denied = $this->requirePermission('chat.view')) {
            return $denied;
        }

        $filename = basename($filename);
        $path     = $this->uploadPath . $filename;

        if (! is_file($path)) {
            // Fallback: lookup by DB
            $media = model(MediaModel::class)->where('filename', $filename)->first();
            if ($media === null) {
                return $this->response->setStatusCode(404)->setBody('Not found');
            }
            // The stored path must resolve inside WRITEPATH (no traversal, whatever the DB row says).
            $resolved = realpath(WRITEPATH . ltrim((string) $media['path'], '/\\'));
            $root     = realpath(WRITEPATH);
            if ($resolved === false || $root === false || ! str_starts_with($resolved, $root . DIRECTORY_SEPARATOR) || ! is_file($resolved)) {
                return $this->response->setStatusCode(404)->setBody('Not found');
            }
            $path = $resolved;
            $mime = (string) ($media['mime_type'] ?? 'application/octet-stream');
        } else {
            $media = model(MediaModel::class)->where('filename', $filename)->first();
            $mime  = is_array($media) ? (string) ($media['mime_type'] ?? mime_content_type($path)) : (mime_content_type($path) ?: 'application/octet-stream');
        }

        // Only render known-safe media inline; anything else (HTML, SVG, XML…) downloads so it can't run script on the app origin.
        $mime       = strtolower(trim(explode(';', $mime)[0]));
        $inlineSafe = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif', 'application/pdf', 'text/plain', 'text/csv'], true)
            || str_starts_with($mime, 'audio/')
            || str_starts_with($mime, 'video/');

        $response = $this->response
            ->setHeader('Content-Type', $inlineSafe ? $mime : 'application/octet-stream')
            ->setHeader('Content-Length', (string) filesize($path))
            ->setHeader('Cache-Control', 'private, max-age=86400')
            ->setHeader('X-Content-Type-Options', 'nosniff');

        if (! $inlineSafe) {
            // ?name= gives the original file name (email attachments); the stored extension is kept.
            $downloadName = $filename;
            $asked = trim((string) ($this->request->getGet('name') ?? ''));
            if ($asked !== '') {
                $base = pathinfo($asked, PATHINFO_FILENAME);
                $ext  = pathinfo($filename, PATHINFO_EXTENSION);
                $downloadName = mb_substr($base, 0, 100) . ($ext !== '' ? '.' . $ext : '');
            }
            $response->setHeader('Content-Disposition', 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) . '"');
        }

        return $response->setBody(file_get_contents($path) ?: '');
    }
}
