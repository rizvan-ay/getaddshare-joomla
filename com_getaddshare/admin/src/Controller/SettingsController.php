<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Administrator\Controller;

use Getaddshare\Component\Getaddshare\Administrator\Service\SettingsRepository;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Session\Session;

\defined('_JEXEC') or die;

/**
 * JSON endpoint used by the Widget Studio to save its configuration.
 */
class SettingsController extends BaseController
{
    public function save(): void
    {
        if (strtoupper((string) $this->input->server->getString('REQUEST_METHOD')) !== 'POST') {
            $this->respond(['success' => false, 'error' => 'Invalid request'], 405);

            return;
        }

        if (!Session::checkToken('post')) {
            $this->respond(['success' => false, 'error' => 'Invalid token'], 403);

            return;
        }

        $user = $this->app->getIdentity();

        if ($user === null || !$user->authorise('core.admin', 'com_getaddshare')) {
            $this->respond(['success' => false, 'error' => 'Forbidden'], 403);

            return;
        }

        $stateJson   = $this->input->post->get('state', '', 'raw');
        $widgetsJson = $this->input->post->get('widgets', '', 'raw');
        $recipient   = $this->input->post->get('recipient', '', 'raw');

        if (!\is_string($stateJson) || !\is_string($widgetsJson) || !\is_string($recipient)) {
            $this->respond(['success' => false, 'error' => 'Invalid request'], 400);

            return;
        }

        $recipient = trim($recipient);

        if (
            \strlen($stateJson) > 100000
            || \strlen($widgetsJson) > 50000
            || ($recipient !== '' && !filter_var($recipient, FILTER_VALIDATE_EMAIL))
        ) {
            $this->respond(['success' => false, 'error' => 'Invalid configuration'], 400);

            return;
        }

        $state   = json_decode($stateJson, true);
        $widgets = json_decode($widgetsJson, true);

        if (
            !\is_array($state)
            || !\is_array($widgets)
            || (($widgets['contact']['enabled'] ?? false) === true && $recipient === '')
        ) {
            $this->respond(['success' => false, 'error' => 'Invalid configuration'], 400);

            return;
        }

        try {
            SettingsRepository::create()->save($state, $widgets, $recipient);
            $this->clearPageCache();
        } catch (\Throwable) {
            $this->respond(['success' => false, 'error' => 'Unable to save settings'], 500);

            return;
        }

        $this->respond(['success' => true]);
    }

    /**
     * Cached pages would otherwise keep showing the previous widget configuration.
     */
    private function clearPageCache(): void
    {
        try {
            Factory::getContainer()
                ->get(CacheControllerFactoryInterface::class)
                ->createCacheController('callback', ['defaultgroup' => 'page'])
                ->clean();
        } catch (\Throwable) {
            // The configuration is already saved; a failed cache purge must not fail the request.
        }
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
