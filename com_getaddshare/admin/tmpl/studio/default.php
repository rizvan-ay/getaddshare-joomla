<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

use Joomla\CMS\Language\Text;

\defined('_JEXEC') or die;

/** @var \Getaddshare\Component\Getaddshare\Administrator\View\Studio\HtmlView $this */
?>
<div class="getaddshare-studio" data-getaddshare-module="1">
    <?php if (!$this->pluginEnabled) : ?>
        <div class="alert alert-warning" role="alert">
            <?php echo Text::_('COM_GETADDSHARE_PLUGIN_DISABLED'); ?>
            <a class="alert-link" href="<?php echo $this->escape($this->pluginUrl); ?>"><?php echo Text::_('COM_GETADDSHARE_OPEN_PLUGIN'); ?></a>
        </div>
    <?php endif; ?>

    <p class="lead"><?php echo Text::_('COM_GETADDSHARE_INTRO'); ?></p>

    <div class="row g-3 mb-3">
        <section class="col-lg-7" aria-labelledby="getaddshare-help-title">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 card-title" id="getaddshare-help-title"><?php echo Text::_('COM_GETADDSHARE_HELP_TITLE'); ?></h2>
                    <p><?php echo Text::_('COM_GETADDSHARE_HELP_AUTO'); ?></p>
                    <p><?php echo $this->escape(Text::_('COM_GETADDSHARE_HELP_TAG')); ?></p>
                    <p class="mb-0">
                        <?php echo Text::_('COM_GETADDSHARE_HELP_PLUGIN'); ?>
                        <a href="<?php echo $this->escape($this->pluginUrl); ?>"><?php echo Text::_('COM_GETADDSHARE_OPEN_PLUGIN'); ?></a>
                    </p>
                </div>
            </div>
        </section>

        <section class="col-lg-5" aria-labelledby="getaddshare-recipient-title">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 card-title" id="getaddshare-recipient-title"><?php echo Text::_('COM_GETADDSHARE_CONTACT_TITLE'); ?></h2>
                    <label class="form-label" for="getaddshare-recipient"><?php echo Text::_('COM_GETADDSHARE_CONTACT_RECIPIENT'); ?></label>
                    <input
                        id="getaddshare-recipient"
                        class="form-control"
                        type="email"
                        autocomplete="email"
                        dir="ltr"
                        value="<?php echo $this->escape($this->recipient); ?>"
                        aria-describedby="getaddshare-recipient-help"
                    >
                    <div class="form-text" id="getaddshare-recipient-help"><?php echo Text::_('COM_GETADDSHARE_CONTACT_DESCRIPTION'); ?></div>
                </div>
            </div>
        </section>
    </div>

    <iframe
        class="getaddshare-studio-frame"
        src="<?php echo $this->escape($this->studioUrl); ?>"
        title="<?php echo $this->escape(Text::_('COM_GETADDSHARE_IFRAME_TITLE')); ?>"
        loading="eager"
        referrerpolicy="strict-origin-when-cross-origin"
    ></iframe>
</div>
