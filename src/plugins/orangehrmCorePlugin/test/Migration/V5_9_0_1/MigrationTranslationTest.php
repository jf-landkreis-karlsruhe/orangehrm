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

namespace OrangeHRM\Tests\Core\Migration\V5_9_0_1;

use OrangeHRM\Config\Config;
use OrangeHRM\Core\Service\CacheService;
use OrangeHRM\Installer\Util\Fork\TranslationUpsertHelper;
use OrangeHRM\Tests\Util\TestCase;
use OrangeHRM\Tests\Util\TestDataService;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * German terms of the Personenregister (AC-UE).
 *
 * @group Core
 * @group Migration
 */
class MigrationTranslationTest extends TestCase
{
    private const GROUPS = ['general', 'auth', 'pim', 'admin'];

    /**
     * Old terms that must not appear in any effective German text of the groups above.
     */
    private const DENYLIST = [
        'Mitarbeiter',
        'Filiale',
        'Stellenbezeichnung',
        'Organisationseinheit',
        'Fertigkeit',
        'Lizenz',
        'Berufserfahrung',
        'Eintrittsdatum',
        'Ausbildung',
    ];

    /**
     * Keys (group.unitId) whose German text may contain a denylisted term on purpose.
     */
    private const DENYLIST_ALLOWED = [];

    protected function setUp(): void
    {
        TestDataService::populate(__DIR__ . '/fixtures/MigrationTest.yaml', true);
        TestDataService::populate(Config::get(Config::TEST_DIR) . '/phpunit/fixtures/LangString.yaml', true);
    }

    private static function getMigrationDir(): string
    {
        return realpath(__DIR__ . '/../../../../../../installer/Migration');
    }

    /**
     * @return array<string, string> group.unitId => English source
     */
    private static function getLangStrings(): array
    {
        $fixture = Yaml::parseFile(Config::get(Config::TEST_DIR) . '/phpunit/fixtures/LangString.yaml');
        $groups = array_column($fixture['I18NGroup'], 'name', 'id');
        $langStrings = [];
        foreach ($fixture['I18NLangString'] as $langString) {
            $group = $groups[$langString['group_id']] ?? null;
            if (in_array($group, self::GROUPS, true)) {
                $langStrings["$group.{$langString['unitId']}"] = $langString['value'];
            }
        }
        return $langStrings;
    }

    /**
     * @param string $file
     * @return array<string, string> group.unitId => target
     */
    private static function readTranslations(string $file): array
    {
        $translations = [];
        foreach (Yaml::parseFile($file)['translations'] as $translation) {
            $translations["{$translation['group']}.{$translation['unitId']}"] = $translation['target'];
        }
        return $translations;
    }

    /**
     * @return array<string, string>
     */
    private static function getForkTranslations(): array
    {
        return self::readTranslations(self::getMigrationDir() . '/V5_9_0_1/translation/de.yaml');
    }

    /**
     * @return array<string, string> effective German texts: upstream, overwritten by the fork
     */
    private static function getEffectiveTranslations(): array
    {
        return array_merge(
            self::readTranslations(self::getMigrationDir() . '/V5_0_0/translation/de.yaml'),
            self::readTranslations(self::getMigrationDir() . '/V5_1_0/translation/de.yaml'),
            self::getForkTranslations()
        );
    }

    private function getTranslation(string $group, string $unitId, string $langCode): ?string
    {
        $value = MigrationTest::getConnection()->createQueryBuilder()
            ->select('t.value')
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
            ->fetchOne();
        return $value === false ? null : $value;
    }

    private function insertTranslation(string $group, string $unitId, string $langCode, string $value): void
    {
        $connection = MigrationTest::getConnection();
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

    private function countTranslations(): int
    {
        return (int)MigrationTest::getConnection()->createQueryBuilder()
            ->select('COUNT(*)')
            ->from('ohrm_i18n_translate')
            ->executeQuery()
            ->fetchOne();
    }

    public function testOverwritesExistingGermanTranslation(): void
    {
        $this->insertTranslation('general', 'employee', 'de', 'Mitarbeiter');

        MigrationTest::createMigration()->up();

        $this->assertSame('Person', $this->getTranslation('general', 'employee', 'de'));
    }

    public function testInsertsMissingGermanTranslation(): void
    {
        $this->assertNull($this->getTranslation('general', 'location', 'de'));

        MigrationTest::createMigration()->up();

        $this->assertSame('Gemeinde', $this->getTranslation('general', 'location', 'de'));
        $this->assertSame(count(self::getForkTranslations()), $this->countTranslations());
    }

    public function testKeepsOtherLanguages(): void
    {
        $this->insertTranslation('general', 'employee', 'fr', 'Employé');
        $this->insertTranslation('pim', 'license', 'fr', 'Licence');

        MigrationTest::createMigration()->up();

        $this->assertSame('Employé', $this->getTranslation('general', 'employee', 'fr'));
        $this->assertSame('Licence', $this->getTranslation('pim', 'license', 'fr'));
        $this->assertNull($this->getTranslation('general', 'location', 'fr'));
    }

    public function testSecondRunGivesSameResult(): void
    {
        $this->insertTranslation('general', 'employee', 'de', 'Mitarbeiter');
        MigrationTest::createMigration()->up();
        $count = $this->countTranslations();

        MigrationTest::createMigration()->up();

        $this->assertSame($count, $this->countTranslations());
        $this->assertSame('Person', $this->getTranslation('general', 'employee', 'de'));
        $this->assertSame('Nachweis', $this->getTranslation('pim', 'license', 'de'));
    }

    public function testUnknownUnitIdThrows(): void
    {
        $helper = new TranslationUpsertHelper(MigrationTest::getConnection());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('general.this_unit_id_does_not_exist');
        $helper->upsertTranslation('general', 'this_unit_id_does_not_exist', 'Test', $helper->getLanguageId('de'));
    }

    public function testUnknownLanguageThrows(): void
    {
        $helper = new TranslationUpsertHelper(MigrationTest::getConnection());

        $this->expectException(RuntimeException::class);
        $helper->getLanguageId('xx_XX');
    }

    public function testClearsGermanTranslationCache(): void
    {
        $cache = CacheService::getCache();
        foreach (['core.i18n.de.translation', 'core.i18n.fr.translation'] as $key) {
            $item = $cache->getItem($key);
            $item->set(['general.employee' => 'cached']);
            $cache->save($item);
        }
        $this->assertTrue($cache->hasItem('core.i18n.de.translation'));

        MigrationTest::createMigration()->up();

        $this->assertFalse($cache->hasItem('core.i18n.de.translation'));
        $this->assertTrue($cache->hasItem('core.i18n.fr.translation'));
        $cache->deleteItem('core.i18n.fr.translation');
    }

    public function testEveryForkTranslationHasALangString(): void
    {
        $unknown = array_diff_key(self::getForkTranslations(), self::getLangStrings());
        $this->assertSame([], array_keys($unknown), 'Translations without a lang string abort the migration');
    }

    public function testAllLangStringsOfTheGroupsAreTranslated(): void
    {
        $untranslated = array_diff_key(self::getLangStrings(), self::getEffectiveTranslations());
        $this->assertSame([], array_keys($untranslated));
    }

    public function testNoOldTermsInGermanTexts(): void
    {
        $effective = array_intersect_key(self::getEffectiveTranslations(), self::getLangStrings());
        $violations = [];
        foreach ($effective as $key => $target) {
            if (in_array($key, self::DENYLIST_ALLOWED, true)) {
                continue;
            }
            foreach (self::DENYLIST as $term) {
                if (mb_stripos($target, $term) !== false) {
                    $violations[] = "$key: $target";
                }
            }
        }
        $this->assertSame([], $violations);
    }

    /**
     * @dataProvider newTermsDataProvider
     */
    public function testNewTerms(string $key, string $expected): void
    {
        $this->assertSame($expected, self::getEffectiveTranslations()[$key] ?? null);
    }

    public function newTermsDataProvider(): array
    {
        return [
            ['general.employee', 'Person'],
            ['general.employee_name', 'Name der Person'],
            ['general.add_employee', 'Person hinzufügen'],
            ['general.employee_list', 'Personenliste'],
            ['general.job_title', 'Funktion'],
            ['general.sub_unit', 'Gemeinde/Arbeitskreis'],
            ['general.skills', 'Ehrungen'],
            ['pim.license', 'Nachweis'],
            ['admin.licenses', 'Nachweise'],
            ['general.education', 'Lehrgänge'],
            ['pim.work_experience', 'Überörtliche Tätigkeiten'],
            ['general.joined_date', 'Im Amt seit'],
            ['general.location', 'Gemeinde'],
            ['admin.locations', 'Gemeinden'],
        ];
    }

    public function testPlaceholdersArePreserved(): void
    {
        $langStrings = self::getLangStrings();
        $placeholders = static function (string $text): array {
            preg_match_all('/\{[A-Za-z]+[,}]|#/', $text, $matches);
            sort($matches[0]);
            return $matches[0];
        };
        foreach (self::getForkTranslations() as $key => $target) {
            if (!isset($langStrings[$key])) {
                continue;
            }
            $this->assertSame($placeholders($langStrings[$key]), $placeholders($target), $key);
        }
    }
}
