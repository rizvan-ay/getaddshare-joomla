<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Plugin\System\Getaddshare\Extension;

use Getaddshare\Component\Getaddshare\Administrator\Service\Locales;
use Getaddshare\Component\Getaddshare\Administrator\Service\Release;
use Getaddshare\Component\Getaddshare\Administrator\Service\SettingsRepository;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

/**
 * Adds the enabled getaddshare widgets to every public HTML page.
 *
 * The widgets are rendered after the page was built so they also work with templates that do not
 * output module positions. Add the tag {getaddshare off} to an article to hide them on that page.
 */
final class Getaddshare extends CMSPlugin implements SubscriberInterface
{
    private const OFF_TAG = '{getaddshare off}';
    private const MODES = ['share', 'follow', 'contact'];
    private const CONTAINER_STYLE = 'display:block;position:fixed;z-index:2147483000;border:0;overflow:hidden;margin:0;background:transparent;color-scheme:normal;max-width:calc(100vw - 24px);';

    public static function getSubscribedEvents(): array
    {
        return ['onAfterRender' => 'injectWidgets'];
    }

    public function injectWidgets(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site') || $app->getDocument()->getType() !== 'html') {
            return;
        }

        $input = $app->getInput();

        if (
            $input->getCmd('option') === 'com_getaddshare'
            || !\in_array($input->getCmd('tmpl', 'index'), ['index', ''], true)
            || $input->getCmd('format', 'html') !== 'html'
        ) {
            return;
        }

        $body = $app->getBody();

        if (!\is_string($body) || ($position = strripos($body, '</body>')) === false) {
            return;
        }

        if (str_contains($body, self::OFF_TAG)) {
            $app->setBody(str_replace(self::OFF_TAG, '', $body));

            return;
        }

        $markup = $this->renderWidgets($app->getLanguage()->getTag(), (string) $input->server->getString('HTTP_ACCEPT_LANGUAGE', ''));

        if ($markup === '') {
            return;
        }

        $app->setBody(substr($body, 0, $position) . $markup . substr($body, $position));
    }

    private function renderWidgets(string $siteTag, string $acceptLanguage): string
    {
        try {
            $settings = SettingsRepository::create()->load();
        } catch (\Throwable) {
            return '';
        }

        $root     = Uri::root();
        $appUrl   = $root . Release::APP_PATH . '/embed/index.html';
        $locale   = Locales::forVisitor($siteTag, $acceptLanguage);
        $endpoint = $root . 'index.php?option=com_getaddshare&task=contact.submit&format=raw';
        $widgets  = '';

        foreach (self::MODES as $mode) {
            $widget = $settings['widgets'][$mode] ?? null;

            if (!\is_array($widget) || empty($widget['enabled']) || empty($widget['attributes']) || !\is_array($widget['attributes'])) {
                continue;
            }

            $attributes         = $widget['attributes'];
            $attributes['mode'] = $mode;
            $attributes['lang'] = $locale;
            $attributes['v']    = Release::VERSION;

            $query  = http_build_query($attributes, '', '&', PHP_QUERY_RFC3986);
            $height = isset($attributes['height']) ? min(2000, max(40, (int) $attributes['height'])) : 96;

            $widgets .= \sprintf(
                '<div class="getaddshare-widget-container" data-getaddshare-contact-endpoint="%s">'
                . '<iframe data-getaddshare-widget="1" data-mode="%s" title="getaddshare %s widget" src="%s?%s" width="100%%" height="%d" '
                . 'loading="eager" referrerpolicy="strict-origin-when-cross-origin" allow="clipboard-write; web-share" style="%s"></iframe></div>',
                htmlspecialchars($endpoint, ENT_QUOTES, 'UTF-8'),
                $mode,
                $mode,
                htmlspecialchars($appUrl, ENT_QUOTES, 'UTF-8'),
                htmlspecialchars($query, ENT_QUOTES, 'UTF-8'),
                $height,
                htmlspecialchars($this->iframeStyle($mode, $attributes, $height), ENT_QUOTES, 'UTF-8')
            );
        }

        if ($widgets === '') {
            return '';
        }

        $script = $root . 'media/com_getaddshare/js/frontend.js?' . rawurlencode(Release::VERSION);

        return $widgets . '<script src="' . htmlspecialchars($script, ENT_QUOTES, 'UTF-8') . '" defer></script>';
    }

    private function iframeStyle(string $mode, array $attributes, int $height): string
    {
        $style = self::CONTAINER_STYLE;

        if ($mode === 'contact') {
            $config    = json_decode((string) ($attributes['contact'] ?? ''), true);
            $hasBubble = !\is_array($config) || !\array_key_exists('bb', $config) || (int) $config['bb'] !== 0;

            return $style . 'width:' . ($hasBubble ? 'min(300px,calc(100vw - 24px))' : '72px') . ';height:72px;bottom:12px;right:12px;';
        }

        $size       = (string) ($attributes['size'] ?? 'medium');
        $buttonSize = $size === 'small' ? 32 : ($size === 'large' ? 48 : 40);
        $position   = (string) ($attributes['desktop-position'] ?? 'right-center');
        $sideDock   = \in_array($position, ['left-center', 'right-center'], true);

        $style .= 'width:' . ($sideDock ? ($buttonSize + 16) . 'px' : 'min(560px,calc(100vw - 40px))') . ';height:' . $height . 'px;';

        if ($position === 'left-center') {
            return $style . 'left:20px;top:50%;transform:translateY(-50%);';
        }

        if ($position === 'right-center') {
            return $style . 'right:20px;top:50%;transform:translateY(-50%);';
        }

        $style .= 'bottom:20px;';

        if ($position === 'bottom-left') {
            return $style . 'left:20px;';
        }

        return $style . ($position === 'bottom-right' ? 'right:20px;' : 'left:50%;transform:translateX(-50%);');
    }
}
