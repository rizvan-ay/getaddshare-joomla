<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Site\Controller;

use Getaddshare\Component\Getaddshare\Administrator\Service\SettingsRepository;
use Getaddshare\Component\Getaddshare\Administrator\Service\TransientStore;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Uri\Uri;
use Joomla\String\StringHelper;

\defined('_JEXEC') or die;

/**
 * Public contact form endpoint for anonymous visitors.
 *
 * A Joomla form token cannot be used here because it breaks on cached pages. Requests are
 * protected by a same-origin check, a honeypot, a minimum fill time, an optional captcha and
 * per-IP rate limiting.
 */
class ContactController extends BaseController
{
    private const MAX_UPLOAD_BYTES = 5242880;
    private const ALLOWED_UPLOADS = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'pdf'  => 'application/pdf',
        'txt'  => 'text/plain',
    ];
    private const RESERVED_FIELDS = ['_hp', '_t', '_page', '_consent', '_cap', '_capa'];

    public function submit(): void
    {
        if (strtoupper((string) $this->input->server->getString('REQUEST_METHOD')) !== 'POST') {
            $this->respond(['ok' => false, 'error' => 'Invalid request'], 405);

            return;
        }

        if (!$this->isSameOrigin()) {
            $this->respond(['ok' => false, 'error' => 'Invalid origin'], 403);

            return;
        }

        $request = $this->input->post->get('getaddshare', [], 'array');
        $kind    = \is_string($request['kind'] ?? null) ? $request['kind'] : '';
        $fields  = \is_array($request['fields'] ?? null) ? $request['fields'] : [];

        $settings = SettingsRepository::create()->load();
        $contact  = $settings['widgets']['contact'];

        if (($contact['enabled'] ?? false) !== true) {
            $this->respond(['ok' => false, 'error' => 'Contact form disabled'], 404);

            return;
        }

        $config = json_decode((string) ($contact['attributes']['contact'] ?? ''), true);
        $config = \is_array($config) ? $config : [];
        $store  = TransientStore::create();

        if ($kind === 'captcha') {
            $this->issueCaptcha($store, !empty($config['ca']));

            return;
        }

        if ($kind !== 'submit') {
            $this->respond(['ok' => false, 'error' => 'Invalid request'], 400);

            return;
        }

        $this->handleSubmission($settings['recipient'], $fields, $config, $store);
    }

    private function issueCaptcha(TransientStore $store, bool $enabled): void
    {
        if (!$enabled) {
            $this->respond(['ok' => true, 'q' => '', 't' => '']);

            return;
        }

        $first  = random_int(2, 12);
        $second = random_int(2, 9);
        $token  = bin2hex(random_bytes(16));
        $store->put('captcha_' . hash('sha256', $token), (string) ($first + $second), 600);

        $this->respond(['ok' => true, 'q' => $first . ' + ' . $second, 't' => $token]);
    }

    private function handleSubmission(string $recipient, array $fields, array $config, TransientStore $store): void
    {
        $started = (int) ($fields['_t'] ?? 0);

        if ($started < 1200 || $started > 7200000 || !empty($fields['_hp'])) {
            $this->respond(['ok' => false, 'error' => 'Invalid submission'], 400);

            return;
        }

        if (!empty($config['ce']) && ($fields['_consent'] ?? '') !== '1') {
            $this->respond(['ok' => false, 'error' => 'Consent required'], 400);

            return;
        }

        if (!empty($config['ca'])) {
            $token    = \is_string($fields['_cap'] ?? null) ? $fields['_cap'] : '';
            $answer   = \is_string($fields['_capa'] ?? null) ? trim($fields['_capa']) : '';
            $expected = $token !== '' ? $store->take('captcha_' . hash('sha256', $token)) : null;

            if ($expected === null || !hash_equals($expected, $answer)) {
                $this->respond(['ok' => false, 'error' => 'Captcha invalid'], 403);

                return;
            }
        }

        $ip = (string) $this->input->server->getString('REMOTE_ADDR', 'unknown');

        if (!$store->add('rate_' . hash('sha256', $ip), '1', 15)) {
            $this->respond(['ok' => false, 'error' => 'Please wait before sending another message.'], 429);

            return;
        }

        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->respond(['ok' => false, 'error' => 'Recipient is not configured'], 503);

            return;
        }

        $lines = [];

        foreach ($fields as $key => $value) {
            $key = (string) $key;

            if (
                \in_array($key, self::RESERVED_FIELDS, true)
                || !preg_match('/^[A-Za-z0-9_]+(?:\[\])?$/', $key)
                || !\is_string($value)
            ) {
                continue;
            }

            $text = $this->cleanText($value);

            if ($text !== '') {
                $lines[] = $this->fieldLabel($key, $config) . ': ' . $text;
            }
        }

        if (\is_string($fields['_page'] ?? null)) {
            $page = filter_var(trim($fields['_page']), FILTER_VALIDATE_URL);

            if ($page && preg_match('#^https?://#i', $page)) {
                $lines[] = Text::_('COM_GETADDSHARE_MAIL_PAGE') . ': ' . $page;
            }
        }

        $attachments = $this->collectUploads();

        if ($attachments === null) {
            $this->respond(['ok' => false, 'error' => 'File upload rejected'], 400);

            return;
        }

        if ($lines === [] && $attachments === []) {
            $this->respond(['ok' => false, 'error' => 'Empty submission'], 400);

            return;
        }

        $siteName = $this->cleanText((string) $this->app->get('sitename', ''));

        try {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($recipient);
            $mailer->setSubject(Text::sprintf('COM_GETADDSHARE_MAIL_SUBJECT', $siteName));
            $mailer->setBody(implode("\n\n", $lines));
            $mailer->isHtml(false);

            foreach ($attachments as $attachment) {
                $mailer->addAttachment($attachment['path'], $attachment['name'], 'base64', $attachment['type']);
            }

            $sent = $mailer->Send();
        } catch (\Throwable) {
            $sent = false;
        }

        if ($sent !== true) {
            $this->respond(['ok' => false, 'error' => 'Mail delivery failed'], 500);

            return;
        }

        $this->respond(['ok' => true]);
    }

    /**
     * @return array<int, array{path: string, name: string, type: string}>|null Null when an upload is rejected.
     */
    private function collectUploads(): ?array
    {
        $files   = $this->input->files->get('getaddshare', [], 'array');
        $uploads = \is_array($files) ? ($files['uploads'] ?? null) : null;

        if (!\is_array($uploads)) {
            return [];
        }

        $collected = [];

        foreach ($uploads as $upload) {
            if (!\is_array($upload)) {
                return null;
            }

            $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);

            if ($error === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $path = (string) ($upload['tmp_name'] ?? '');
            $size = (int) ($upload['size'] ?? 0);
            $name = (string) ($upload['name'] ?? '');
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($name));
            $ext  = strtolower(pathinfo((string) $safe, PATHINFO_EXTENSION));

            if (
                $error !== UPLOAD_ERR_OK
                || $size < 1
                || $size > self::MAX_UPLOAD_BYTES
                || !is_uploaded_file($path)
                || !isset(self::ALLOWED_UPLOADS[$ext])
                || $this->detectMime($path) !== self::ALLOWED_UPLOADS[$ext]
            ) {
                return null;
            }

            $collected[] = ['path' => $path, 'name' => (string) $safe, 'type' => self::ALLOWED_UPLOADS[$ext]];
        }

        return $collected;
    }

    private function detectMime(string $path): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        return \is_string($mime) ? $mime : '';
    }

    private function fieldLabel(string $key, array $config): string
    {
        $plain = preg_replace('/\[\]$/', '', $key);

        foreach (\is_array($config['f'] ?? null) ? $config['f'] : [] as $field) {
            if (!\is_array($field) || empty($field['i']) || empty($field['l'])) {
                continue;
            }

            $id    = (string) $field['i'];
            $label = $this->cleanText((string) $field['l']);

            if ($plain === $id) {
                return $label;
            }

            if (str_starts_with($plain, $id . '_')) {
                return $label . ' / ' . $this->cleanText(substr($plain, \strlen($id) + 1));
            }
        }

        return $plain;
    }

    private function cleanText(string $text): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/\p{Cc}/u', '', $text) ?? '';

        return trim(StringHelper::substr($text, 0, 20000));
    }

    private function isSameOrigin(): bool
    {
        $origin = (string) $this->input->server->getString('HTTP_ORIGIN', '');

        if ($origin === '') {
            $referer = (string) $this->input->server->getString('HTTP_REFERER', '');
            $origin  = $referer !== '' ? $this->originOf($referer) : '';
        }

        $host = (string) $this->input->server->getString('HTTP_HOST', '');

        if ($origin === '' || $host === '') {
            return false;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) $this->input->server->getString('HTTP_X_FORWARDED_PROTO', ''))[0]));
        $https          = strtolower((string) $this->input->server->getString('HTTPS', ''));
        $serverPort     = (int) $this->input->server->getInt('SERVER_PORT', 0);
        $scheme         = \in_array($forwardedProto, ['http', 'https'], true)
            ? $forwardedProto
            : (($https !== '' && $https !== 'off') || $serverPort === 443 ? 'https' : 'http');

        if (($https === '' || $https === 'off') && $serverPort !== 80 && $serverPort !== 443 && !\in_array($forwardedProto, ['http', 'https'], true)) {
            $scheme = strtolower(Uri::getInstance()->getScheme());
        }

        $requestOrigin = $this->originOf($scheme . '://' . $host);
        $origin        = $this->originOf($origin);

        return $requestOrigin !== '' && $origin !== '' && hash_equals($requestOrigin, $origin);
    }

    private function originOf(string $url): string
    {
        $parts = parse_url($url);

        if (!\is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $scheme = strtolower($parts['scheme']);
        $port   = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme . '://' . strtolower($parts['host']) . ':' . $port;
    }

    private function respond(array $payload, int $status = 200): void
    {
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store, private', true);
        $this->app->setHeader('status', (string) $status, true);
        $this->app->sendHeaders();

        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $this->app->close();
    }
}
