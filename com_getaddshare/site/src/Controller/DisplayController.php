<?php

/**
 * @package     getaddshare
 * @copyright   (C) 2026 getaddshare
 * @license     GNU General Public License version 2 or later
 */

namespace Getaddshare\Component\Getaddshare\Site\Controller;

use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;

\defined('_JEXEC') or die;

/**
 * The component has no public pages. Everything except the contact endpoint answers with 404.
 */
class DisplayController extends BaseController
{
    public function display($cachable = false, $urlparams = []): static
    {
        throw new \RuntimeException(Text::_('JERROR_PAGE_NOT_FOUND'), 404);
    }
}
