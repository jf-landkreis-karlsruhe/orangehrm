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

namespace OrangeHRM\Tests\Core\Migration\V5_9_0_2;

use Doctrine\DBAL\Connection;
use OrangeHRM\Config\Config;
use OrangeHRM\Core\Service\CacheService;
use OrangeHRM\Installer\Migration\V5_9_0_2\Migration;
use OrangeHRM\ORM\Doctrine;
use OrangeHRM\Tests\Util\TestCase;
use OrangeHRM\Tests\Util\TestDataService;
use Symfony\Component\Yaml\Yaml;

/**
 * German labels of the education fields (docs/specs/2026-12-01-unused-fields/spec.md, AC-MG6).
 *
 * @group Core
 * @group Migration
 */
class MigrationTranslationTest extends TestCase
{
    private const LEVEL = 'Lehrgang';
    private const INSTITUTE = 'Bezeichnung (bei Sonstiger Lehrgang)';

    protected function setUp(): void
    {
        TestDataService::populate(__DIR__ . '/fixtures/MigrationTranslationTest.yaml', true);
        TestDataService::populate(Config::get(Config::TEST_DIR) . '/phpunit/fixtures/LangString.yaml', true);
    }

    public static function getConnection(): Connection
    {
        return Doctrine::getEntityManager()->getConnection();
    }

    public static function createMigration(): Migration
    {
        return new class () extends Migration {
            protected function getConnection(): Connection
            {
                return MigrationTranslationTest::getConnection();
            }
        };
    }

    /**
     * @return array{value: string, customized: int}|null
     */
    private function getTranslationRow(string $group, string $unitId, string $langCode): ?array
    {
        $row = self::getConnection()->createQueryBuilder()
            ->select('t.value', 't.customized')
            ->from('ohrm_i18n_translate', 't')
            ->innerJoin('t', 'ohrm_i18n_lang_string', 'ls', 'ls.id = t.lang_string_id')
            ->innerJoin('ls', 'ohrm_i18n_group', 'g', 'g.id = ls.group_id')
            ->innerJoin('t', 'ohrm_i18n_language', 'l', 'l.id = t.language_id')
            ->where('g.name = :group')
            ->andWhere('ls.unit_id = :unitId')
            ->andWhere('l.code = :langCode')
            ->setParameter('group', $group)
            ->setParameter('unitId', $unitId)
            ->setParameter('langCode', $langCode)
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : ['value' => $row['value'], 'customized' => (int)$row['customized']];
    }

    private function getTranslation(string $group, string $unitId, string $langCode): ?string
    {
        $row = $this->getTranslationRow($group, $unitId, $langCode);
        return $row === null ? null : $row['value'];
    }

    private function insertTranslation(string $group, string $unitId, string $langCode, string $value): void
    {
        $connection = self::getConnection();
        $langStringId = $connection->createQueryBuilder()
            ->select('ls.id')
            ->from('ohrm_i18n_lang_string', 'ls')
            ->innerJoin('ls', 'ohrm_i18n_group', 'g', 'g.id = ls.group_id')
            ->where('g.name = :group')
            ->andWhere('ls.unit_id = :unitId')
            ->setParameter('group', $group)
            ->setParameter('unitId', $unitId)
            ->executeQuery()
            ->fetchOne();
        $languageId = $connection->createQueryBuilder()
            ->select('id')
            ->from('ohrm_i18n_language')
            ->where('code = :code')
            ->setParameter('code', $langCode)
            ->executeQuery()
            ->fetchOne();
        $connection->insert('ohrm_i18n_translate', [
            'lang_string_id' => $langStringId,
            'language_id' => $languageId,
            'value' => $value,
            'customized' => 0,
        ]);
    }

    private function countTranslations(?string $langCode = null): int
    {
        $q = self::getConnection()->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('ohrm_i18n_translate', 't');
        if ($langCode !== null) {
            $q->innerJoin('t', 'ohrm_i18n_language', 'l', 'l.id = t.language_id')
                ->where('l.code = :langCode')
                ->setParameter('langCode', $langCode);
        }
        return (int)$q->executeQuery()->fetchOne();
    }

    public function testSetsBothTranslations(): void
    {
        $this->assertNull($this->getTranslation('general', 'level', 'de'));
        $this->assertNull($this->getTranslation('pim', 'institute', 'de'));

        self::createMigration()->up();

        $this->assertSame(
            ['value' => self::LEVEL, 'customized' => 1],
            $this->getTranslationRow('general', 'level', 'de')
        );
        $this->assertSame(
            ['value' => self::INSTITUTE, 'customized' => 1],
            $this->getTranslationRow('pim', 'institute', 'de')
        );
        $this->assertSame(2, $this->countTranslations());
    }

    public function testOverwritesExistingGermanTranslation(): void
    {
        $this->insertTranslation('general', 'level', 'de', 'Bildungsgrad');
        $this->insertTranslation('pim', 'institute', 'de', 'Institut');

        self::createMigration()->up();

        $this->assertSame(self::LEVEL, $this->getTranslation('general', 'level', 'de'));
        $this->assertSame(self::INSTITUTE, $this->getTranslation('pim', 'institute', 'de'));
        $this->assertSame(2, $this->countTranslations());
    }

    public function testSecondRunCreatesNoDuplicates(): void
    {
        $this->insertTranslation('general', 'level', 'de', 'Bildungsgrad');
        self::createMigration()->up();
        $count = $this->countTranslations();

        self::createMigration()->up();

        $this->assertSame($count, $this->countTranslations());
        $this->assertSame(self::LEVEL, $this->getTranslation('general', 'level', 'de'));
        $this->assertSame(self::INSTITUTE, $this->getTranslation('pim', 'institute', 'de'));
    }

    public function testKeepsOtherLanguages(): void
    {
        $this->insertTranslation('general', 'level', 'fr', 'Niveau');
        $this->insertTranslation('pim', 'institute', 'fr', 'Institut');

        self::createMigration()->up();

        $this->assertSame('Niveau', $this->getTranslation('general', 'level', 'fr'));
        $this->assertSame('Institut', $this->getTranslation('pim', 'institute', 'fr'));
        $this->assertSame(2, $this->countTranslations('fr'));
        $this->assertSame(0, $this->countTranslations('en_US'));
    }

    public function testClearsGermanTranslationCache(): void
    {
        $cache = CacheService::getCache();
        foreach (['core.i18n.de.translation', 'core.i18n.fr.translation'] as $key) {
            $item = $cache->getItem($key);
            $item->set(['general.level' => 'cached']);
            $cache->save($item);
        }
        $this->assertTrue($cache->hasItem('core.i18n.de.translation'));

        self::createMigration()->up();

        $this->assertFalse($cache->hasItem('core.i18n.de.translation'));
        $this->assertTrue($cache->hasItem('core.i18n.fr.translation'));
        $cache->deleteItem('core.i18n.fr.translation');
    }

    public function testTranslationFileHasExactlyTwoEntries(): void
    {
        $file = realpath(__DIR__ . '/../../../../../../installer/Migration/V5_9_0_2/translation/de.yaml');
        $this->assertSame(
            [
                ['target' => self::LEVEL, 'unitId' => 'level', 'group' => 'general'],
                ['target' => self::INSTITUTE, 'unitId' => 'institute', 'group' => 'pim'],
            ],
            Yaml::parseFile($file)['translations']
        );
    }

    public function testVersion(): void
    {
        $this->assertSame('5.9.0.2', (new Migration())->getVersion());
    }
}
