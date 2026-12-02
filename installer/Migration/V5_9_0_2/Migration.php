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

namespace OrangeHRM\Installer\Migration\V5_9_0_2;

use OrangeHRM\Installer\Util\Fork\TranslationCacheHelper;
use OrangeHRM\Installer\Util\Fork\TranslationUpsertHelper;
use OrangeHRM\Installer\Util\V1\AbstractMigration;

/**
 * Fork migration: German labels of the education fields
 * (docs/specs/2026-12-01-unused-fields/spec.md).
 *
 * `general.level` becomes "Lehrgang", `pim.institute` holds the name of a "Sonstiger Lehrgang".
 * Idempotent; existing German translations are overwritten, other languages are not touched.
 */
class Migration extends AbstractMigration
{
    public const VERSION = '5.9.0.2';

    public const TRANSLATION_LANGUAGE = 'de';

    /**
     * @inheritDoc
     */
    public function up(): void
    {
        (new TranslationUpsertHelper($this->getConnection()))
            ->upsertTranslations(__DIR__, self::TRANSLATION_LANGUAGE);
        TranslationCacheHelper::clearTranslationCache(self::TRANSLATION_LANGUAGE);
    }

    /**
     * @inheritDoc
     */
    public function getVersion(): string
    {
        return self::VERSION;
    }
}
