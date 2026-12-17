<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Administrator\View\Studio;

use Getaddshare\Component\Getaddshare\Administrator\Service\Locales;
use Getaddshare\Component\Getaddshare\Administrator\Service\Release;
use Getaddshare\Component\Getaddshare\Administrator\Service\SettingsRepository;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;

\defined('_JEXEC') or die;

class HtmlView extends BaseHtmlView
{
    public string $studioUrl = '';
    public string $stateJson = '{}';
    public string $recipient = '';
    public string $locale = 'en';
    public bool $pluginEnabled = false;
    public string $pluginUrl = '';

    public function display($tpl = null): void
    {
        $app      = Factory::getApplication();
        $user     = $app->getIdentity();
        $settings = SettingsRepository::create()->load();
        $document = $app->getDocument();

        $this->studioUrl     = Uri::root() . Release::APP_PATH . '/wp-studio/index.html?v=' . rawurlencode(Release::VERSION);
        $this->stateJson     = (string) json_encode($settings['state'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        $this->recipient     = $settings['recipient'];
        $this->locale        = Locales::forAdministrator($app->getLanguage()->getTag());
        $this->pluginEnabled = PluginHelper::isEnabled('system', 'getaddshare');
        $this->pluginUrl     = Route::_('index.php?option=com_plugins&view=plugins&filter[search]=getaddshare', false);

        Text::script('COM_GETADDSHARE_SAVE_SUCCESS');
        Text::script('COM_GETADDSHARE_SAVE_FAILED');

        $document->addScriptOptions('com_getaddshare', [
            'saveUrl' => Route::_('index.php?option=com_getaddshare&task=settings.save&format=json', false),
            'token'   => Session::getFormToken(),
            'locale'  => $this->locale,
            'state'   => json_decode($this->stateJson, true) ?: new \stdClass(),
            'canSave' => $user !== null && $user->authorise('core.admin', 'com_getaddshare'),
        ]);

        $assets = $document->getWebAssetManager();
        $assets->useStyle('com_getaddshare.studio')->useScript('com_getaddshare.studio');

        ToolbarHelper::title(Text::_('COM_GETADDSHARE_TITLE'), 'fa-solid fa-share-nodes');

        if ($user !== null && $user->authorise('core.admin', 'com_getaddshare')) {
            ToolbarHelper::preferences('com_getaddshare');
        }

        parent::display($tpl);
    }
}
