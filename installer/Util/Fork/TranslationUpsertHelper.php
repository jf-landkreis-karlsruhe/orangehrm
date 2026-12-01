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

use DateTime;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use OrangeHRM\Installer\Util\V1\LangStringHelper;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Fork helper: inserts translations, or overwrites existing ones.
 *
 * Reads the same YAML format as {@see \OrangeHRM\Installer\Util\V1\TranslationHelper::addTranslations()}
 * (`translations: [{target, unitId, group}, ...]`). Unlike the upstream helper, which only inserts
 * missing translations, this one also updates the value of an existing translation of the given
 * language. Other languages are never touched.
 *
 * Written translations are flagged as `customized`, so upstream migrations that rebuild a group
 * via {@see LangStringHelper::deleteNonCustomizedLangStrings()} keep them.
 */
class TranslationUpsertHelper
{
    private Connection $connection;
    private ?LangStringHelper $langStringHelper = null;

    /**
     * @var array<string, int>
     */
    private array $groupIds = [];

    /**
     * @param Connection $connection
     */
    public function __construct(Connection $connection)
    {
        $this->connection = $connection;
    }

    /**
     * @param string $directoryPath migration directory containing `translation/<language>.yaml`
     * @param string $language language code, e.g. `de`
     */
    public function upsertTranslations(string $directoryPath, string $language): void
    {
        $this->upsertTranslationsFromFile($directoryPath . '/translation/' . $language . '.yaml', $language);
    }

    /**
     * @param string $filePath
     * @param string $language
     */
    public function upsertTranslationsFromFile(string $filePath, string $language): void
    {
        $yml = Yaml::parseFile($filePath);
        $translations = $yml['translations'] ?? [];
        $languageId = $this->getLanguageId($language);
        foreach ($translations as $translation) {
            $this->upsertTranslation(
                $translation['group'],
                $translation['unitId'],
                $translation['target'],
                $languageId
            );
        }
    }

    /**
     * @param string $groupName
     * @param string $unitId
     * @param string $target
     * @param int $languageId
     */
    public function upsertTranslation(string $groupName, string $unitId, string $target, int $languageId): void
    {
        $langStringId = $this->getLangStringHelper()
            ->getLangStringIdByUnitIdAndGroup($unitId, $this->getGroupId($groupName));
        if ($langStringId === null) {
            throw new RuntimeException(
                "Cannot add a translation to a non existent lang string: $groupName.$unitId"
            );
        }

        $now = new DateTime('now', new DateTimeZone('UTC'));
        $translationId = $this->getTranslationId($langStringId, $languageId);
        if ($translationId === null) {
            $this->createQueryBuilder()
                ->insert('ohrm_i18n_translate')
                ->values([
                    'lang_string_id' => ':langStringId',
                    'language_id' => ':languageId',
                    'value' => ':value',
                    'customized' => ':customized',
                    'modified_at' => ':modifiedAt',
                ])
                ->setParameter('langStringId', $langStringId)
                ->setParameter('languageId', $languageId)
                ->setParameter('value', $target)
                ->setParameter('customized', 1)
                ->setParameter('modifiedAt', $now, Types::DATETIME_MUTABLE)
                ->executeStatement();
            return;
        }

        $this->createQueryBuilder()
            ->update('ohrm_i18n_translate', 'translate')
            ->set('translate.value', ':value')
            ->set('translate.customized', ':customized')
            ->set('translate.modified_at', ':modifiedAt')
            ->where('translate.id = :id')
            ->setParameter('value', $target)
            ->setParameter('customized', 1)
            ->setParameter('modifiedAt', $now, Types::DATETIME_MUTABLE)
            ->setParameter('id', $translationId)
            ->executeStatement();
    }

    /**
     * @param string $langCode
     * @return int
     */
    public function getLanguageId(string $langCode): int
    {
        $languageId = $this->createQueryBuilder()
            ->select('language.id')
            ->from('ohrm_i18n_language', 'language')
            ->where('language.code = :langCode')
            ->setParameter('langCode', $langCode)
            ->executeQuery()
            ->fetchOne();
        if ($languageId === false) {
            throw new RuntimeException("Unknown language: $langCode");
        }
        return (int)$languageId;
    }

    /**
     * @param string $groupName
     * @return int
     */
    private function getGroupId(string $groupName): int
    {
        if (!isset($this->groupIds[$groupName])) {
            $groupId = $this->createQueryBuilder()
                ->select('i18nGroup.id')
                ->from('ohrm_i18n_group', 'i18nGroup')
                ->where('i18nGroup.name = :name')
                ->setParameter('name', $groupName)
                ->executeQuery()
                ->fetchOne();
            if ($groupId === false) {
                throw new RuntimeException("Unknown translation group: $groupName");
            }
            $this->groupIds[$groupName] = (int)$groupId;
        }
        return $this->groupIds[$groupName];
    }

    /**
     * @param int $langStringId
     * @param int $languageId
     * @return int|null
     */
    private function getTranslationId(int $langStringId, int $languageId): ?int
    {
        $translationId = $this->createQueryBuilder()
            ->select('translate.id')
            ->from('ohrm_i18n_translate', 'translate')
            ->where('translate.language_id = :languageId')
            ->andWhere('translate.lang_string_id = :langStringId')
            ->setParameter('languageId', $languageId)
            ->setParameter('langStringId', $langStringId)
            ->executeQuery()
            ->fetchOne();
        return $translationId === false ? null : (int)$translationId;
    }

    /**
     * @return LangStringHelper
     */
    private function getLangStringHelper(): LangStringHelper
    {
        return $this->langStringHelper ??= new LangStringHelper($this->connection);
    }

    /**
     * @return QueryBuilder
     */
    private function createQueryBuilder(): QueryBuilder
    {
        return $this->connection->createQueryBuilder();
    }
}
