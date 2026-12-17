<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Administrator\Service;

\defined('_JEXEC') or die;

/**
 * Single source of the release number used for cache busting of the widget assets.
 * Keep it identical to the version in the extension manifests.
 */
final class Release
{
    public const VERSION = '1.0.3';
    public const APP_PATH = 'media/com_getaddshare/app';
}
