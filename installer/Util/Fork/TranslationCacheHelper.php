<?php

/**
 * OrangeHRM is a comprehensive Human Resource Management (HRM) System that captures
 * all the essential functionalities required for any enterprise.
 * Copyright (C) 2006 OrangeHRM Inc., http://www.orangehrm.com
 *
 * OrangeHRM is free software: you can redistribute it and/or modify it under the terms of
 * the GNU General Public License as published by the Free Software Foundation, either
 * version 3 of the License, or (at your option) any later version.
 *
 * OrangeHRM is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with OrangeHRM.
 * If not, see <https://www.gnu.org/licenses/>.
 */

namespace OrangeHRM\Installer\Util\Fork;

use OrangeHRM\Config\Config;
use OrangeHRM\Core\Service\CacheService;
use OrangeHRM\I18N\Service\I18NService;

/**
 * Fork helper: drops the cached translations of a language after a migration changed them.
 */
class TranslationCacheHelper
{
    /**
     * Same as `I18NService::cleanCacheByLangCode()`, without the service container.
     * Skipped if the cache directory does not exist yet (fresh install), so the installer does
     * not create cache directories with the wrong owner.
     *
     * @param string $langCode
     */
    public static function clearTranslationCache(string $langCode): void
    {
        if (!is_dir(Config::get(Config::CACHE_DIR) . DIRECTORY_SEPARATOR . 'orangehrm')) {
            return;
        }
        CacheService::getCache()->clear(I18NService::CORE_I18N_CACHE_KEY_PREFIX . ".$langCode");
    }
}
