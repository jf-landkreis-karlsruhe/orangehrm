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

namespace OrangeHRM\Tests\Core\Migration;

use OrangeHRM\Config\Config;
use OrangeHRM\Installer\Migration\V5_9_0_2\Migration;
use OrangeHRM\Installer\Util\AppSetupUtility;
use OrangeHRM\Installer\Util\V1\AbstractMigration;
use OrangeHRM\Tests\Util\TestCase;

/**
 * Guards the fork rules for `AppSetupUtility::MIGRATIONS_MAP` (see AGENTS.md, "Syncing with upstream").
 *
 * @group Core
 * @group Migration
 */
class MigrationMapTest extends TestCase
{
    private function getLastMapKey(): string
    {
        $keys = array_keys(AppSetupUtility::MIGRATIONS_MAP);
        return (string)end($keys);
    }

    private function getLastMigrationClass(): string
    {
        $classes = AppSetupUtility::MIGRATIONS_MAP[$this->getLastMapKey()];
        if (is_array($classes)) {
            $classes = end($classes);
        }
        return $classes;
    }

    public function testLastMigrationIsUnusedFieldsLabels(): void
    {
        $this->assertSame('5.9.0.2', $this->getLastMapKey());
        $this->assertSame(Migration::class, $this->getLastMigrationClass());
    }

    public function testProductVersionMatchesLastMigration(): void
    {
        $migrationClass = $this->getLastMigrationClass();
        $migration = new $migrationClass();
        $this->assertInstanceOf(AbstractMigration::class, $migration);

        $this->assertSame($this->getLastMapKey(), Config::PRODUCT_VERSION);
        $this->assertSame(Config::PRODUCT_VERSION, $migration->getVersion());
    }

    public function testForkMigrationsComeAfterTheirUpstreamBase(): void
    {
        $keys = array_keys(AppSetupUtility::MIGRATIONS_MAP);
        $this->assertGreaterThan(array_search('5.9', $keys, true), array_search('5.9.0.1', $keys, true));
        $this->assertGreaterThan(array_search('5.9.0.1', $keys, true), array_search('5.9.0.2', $keys, true));
    }

    public function testUpgradeFromGrundkonfigurationRunsOnlyUnusedFieldsLabels(): void
    {
        $this->assertSame(['5.9.0.2'], (new AppSetupUtility())->getVersionsInRange('5.9.0.1', null, false));
    }
}
