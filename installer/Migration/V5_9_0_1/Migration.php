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

namespace OrangeHRM\Installer\Migration\V5_9_0_1;

use Doctrine\DBAL\Connection;
use OrangeHRM\Config\Config;
use OrangeHRM\Core\Service\CacheService;
use OrangeHRM\I18N\Service\I18NService;
use OrangeHRM\Installer\Util\Fork\TranslationUpsertHelper;
use OrangeHRM\Installer\Util\V1\AbstractMigration;
use RuntimeException;

/**
 * Fork migration: base configuration of the Personenregister
 * (docs/specs/2026-11-29-grundkonfiguration/spec.md).
 *
 * Every step is idempotent. Admins may change the configuration afterwards in the UI;
 * this migration does not run again.
 */
class Migration extends AbstractMigration
{
    public const VERSION = '5.9.0.1';

    /**
     * Modules switched off like in Admin -> Configuration -> Modules. `attendance` and
     * `recruitmentApply` are switched off as well, because `ModuleNotAvailableSubscriber`
     * blocks by URL prefix.
     */
    public const DISABLED_MODULES = [
        'leave',
        'time',
        'attendance',
        'recruitment',
        'recruitmentApply',
        'performance',
        'claim',
        'buzz',
    ];

    /**
     * Dashboard widgets that the dashboard subscribers hide when their module is switched off.
     */
    public const DISABLED_WIDGET_DATA_GROUPS = [
        'dashboard_leave_widget',
        'dashboard_time_widget',
        'dashboard_buzz_widget',
    ];

    /**
     * Data groups of the hidden PIM tabs (screens and page controllers).
     */
    public const HIDDEN_TAB_DATA_GROUPS = [
        'emergency_contacts',
        'emergency_attachment',
        'emergency_custom_fields',
        'dependents',
        'dependents_attachment',
        'dependents_custom_fields',
        'immigration',
        'immigration_attachment',
        'immigration_custom_fields',
        'salary_details',
        'salary_attachment',
        'salary_custom_fields',
        'tax_exemptions',
        'tax_attachment',
        'tax_custom_fields',
        'membership',
        'membership_attachment',
        'membership_custom_fields',
    ];

    /**
     * API data groups of the hidden PIM tabs (checked by `ApiAuthorizationSubscriber`).
     */
    public const HIDDEN_TAB_API_DATA_GROUPS = [
        'apiv2_pim_employee_emergency_contact',
        'apiv2_pim_employee_dependent',
        'apiv2_pim_employee_immigration',
        'apiv2_pim_employee_salary_component',
        'apiv2_pim_tax_exemptions',
        'apiv2_pim_employee_memberships',
    ];

    /**
     * Licenses (Nachweise) are maintained by admins only.
     */
    public const LICENSE_DATA_GROUPS = [
        'qualification_license',
        'apiv2_pim_employee_license',
    ];

    public const LICENSE_READ_ONLY_ROLES = ['ESS', 'Supervisor'];

    public const EDUCATIONS = [
        'Jugendfeuerwehrwart',
        'Grundlehrgang Jugendarbeit 1',
        'Grundlehrgang Jugendarbeit 2',
        'Sonstiger Lehrgang',
    ];

    public const SKILLS = [
        'Ehrennadel der JF Landkreis Karlsruhe in Silber',
        'Ehrennadel der JF Landkreis Karlsruhe in Gold',
        'Jugendnadel der JF Baden-Württemberg',
        'Floriansplakette der JF Baden-Württemberg',
        'Ehrennadel der JF Baden-Württemberg in Silber',
        'Ehrennadel der JF Baden-Württemberg in Gold',
        'Ehrennadel der Deutschen JF in Silber',
        'Ehrennadel der Deutschen JF in Gold',
    ];

    public const LICENSES = [
        'Juleica',
        'Erweitertes Führungszeugnis',
        'Fortbildung zum Schutz vor sexualisierter Gewalt',
    ];

    public const TERMINATION_REASONS = ['Amtswechsel'];

    public const REPORTING_METHODS = ['Gemeinde', 'Arbeitskreis'];

    /**
     * Ehrenamtliche Angehörige der Gemeindefeuerwehren, VwV Feuerwehrbekleidung BW, Anlage 2.
     */
    public const DIENSTGRADE = [
        'Feuerwehrfrau/-mann',
        'Oberfeuerwehrfrau/-mann',
        'Hauptfeuerwehrfrau/-mann',
        'Löschmeister/-in',
        'Oberlöschmeister/-in',
        'Hauptlöschmeister/-in',
        'Brandmeister/-in',
        'Oberbrandmeister/-in',
        'Hauptbrandmeister/-in',
        'Leitende/r Hauptbrandmeister/-in',
    ];

    public const CUSTOM_FIELD_TYPE_STRING = 0;
    public const CUSTOM_FIELD_TYPE_SELECT = 1;
    public const MAX_CUSTOM_FIELDS = 10;

    /**
     * @var array<array{name: string, screen: string, type: int, extraData: bool}>
     * `extraData` true means the field is the Dienstgrad select list.
     */
    public const CUSTOM_FIELDS = [
        ['name' => 'Eintritt in die Jugendfeuerwehr', 'screen' => 'personal', 'type' => self::CUSTOM_FIELD_TYPE_STRING, 'extraData' => false],
        ['name' => 'Eintritt in die Freiwillige Feuerwehr', 'screen' => 'personal', 'type' => self::CUSTOM_FIELD_TYPE_STRING, 'extraData' => false],
        ['name' => 'Dienstgrad', 'screen' => 'personal', 'type' => self::CUSTOM_FIELD_TYPE_SELECT, 'extraData' => true],
        ['name' => 'Einwilligung liegt vor seit', 'screen' => 'job', 'type' => self::CUSTOM_FIELD_TYPE_STRING, 'extraData' => false],
    ];

    public const CUSTOM_FIELD_DISPLAY_FIELD_GROUP = 'Custom Fields';
    public const PIM_REPORT_GROUP = 'pim';

    public const TRANSLATION_LANGUAGE = 'de';

    private ?TranslationUpsertHelper $translationUpsertHelper = null;

    /**
     * @inheritDoc
     */
    public function up(): void
    {
        // Check first, so that nothing is changed if the custom fields do not fit (AC-BF6)
        $missingCustomFields = $this->getMissingCustomFields();
        $this->assertEnoughFreeCustomFieldSlots(count($missingCustomFields));

        $this->disableModules();
        $this->revokeHiddenTabPermissions();
        $this->makeLicensesReadOnlyForEssAndSupervisor();

        $this->insertNamesIfMissing('ohrm_education', 'name', self::EDUCATIONS);
        $this->insertNamesIfMissing('ohrm_skill', 'name', self::SKILLS);
        $this->insertNamesIfMissing('ohrm_license', 'name', self::LICENSES);
        $this->insertNamesIfMissing('ohrm_emp_termination_reason', 'name', self::TERMINATION_REASONS);
        $this->insertNamesIfMissing('ohrm_emp_reporting_method', 'reporting_method_name', self::REPORTING_METHODS);

        $this->createCustomFields($missingCustomFields);

        $this->getTranslationUpsertHelper()->upsertTranslations(__DIR__, self::TRANSLATION_LANGUAGE);
        $this->clearTranslationCache(self::TRANSLATION_LANGUAGE);
    }

    /**
     * @inheritDoc
     */
    public function getVersion(): string
    {
        return self::VERSION;
    }

    /**
     * @return string comma separated Dienstgrad values as stored in `hs_hr_custom_fields.extra_data`
     */
    public static function getDienstgradExtraData(): string
    {
        return implode(',', self::DIENSTGRADE);
    }

    private function disableModules(): void
    {
        $this->createQueryBuilder()
            ->update('ohrm_module')
            ->set('status', ':status')
            ->where('name IN (:names)')
            ->setParameter('status', 0)
            ->setParameter('names', self::DISABLED_MODULES, Connection::PARAM_STR_ARRAY)
            ->executeStatement();

        $this->updatePermissions(self::DISABLED_WIDGET_DATA_GROUPS, ['can_read' => 0]);
    }

    private function revokeHiddenTabPermissions(): void
    {
        $this->updatePermissions(
            array_merge(self::HIDDEN_TAB_DATA_GROUPS, self::HIDDEN_TAB_API_DATA_GROUPS),
            ['can_read' => 0, 'can_create' => 0, 'can_update' => 0, 'can_delete' => 0]
        );
    }

    private function makeLicensesReadOnlyForEssAndSupervisor(): void
    {
        $this->updatePermissions(
            self::LICENSE_DATA_GROUPS,
            ['can_create' => 0, 'can_update' => 0, 'can_delete' => 0],
            self::LICENSE_READ_ONLY_ROLES
        );
    }

    /**
     * @param string[] $dataGroupNames
     * @param array<string, int> $values column => value
     * @param string[]|null $userRoleNames null for all user roles
     */
    private function updatePermissions(array $dataGroupNames, array $values, ?array $userRoleNames = null): void
    {
        $dataGroupIds = $this->getIdsByNames('ohrm_data_group', $dataGroupNames);
        if (empty($dataGroupIds)) {
            return;
        }

        $q = $this->createQueryBuilder()
            ->update('ohrm_user_role_data_group')
            ->where('data_group_id IN (:dataGroupIds)')
            ->setParameter('dataGroupIds', $dataGroupIds, Connection::PARAM_INT_ARRAY);
        foreach ($values as $column => $value) {
            $q->set($column, ':' . $column)
                ->setParameter($column, $value);
        }

        if ($userRoleNames !== null) {
            $userRoleIds = $this->getIdsByNames('ohrm_user_role', $userRoleNames);
            if (empty($userRoleIds)) {
                return;
            }
            $q->andWhere('user_role_id IN (:userRoleIds)')
                ->setParameter('userRoleIds', $userRoleIds, Connection::PARAM_INT_ARRAY);
        }

        $q->executeStatement();
    }

    /**
     * @param string $table
     * @param string[] $names
     * @return int[]
     */
    private function getIdsByNames(string $table, array $names): array
    {
        $ids = $this->createQueryBuilder()
            ->select('id')
            ->from($table)
            ->where('name IN (:names)')
            ->setParameter('names', $names, Connection::PARAM_STR_ARRAY)
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('intval', $ids);
    }

    /**
     * Inserts each name that does not exist yet. The comparison uses the column collation
     * (case-insensitive). Existing rows are left untouched.
     *
     * @param string $table
     * @param string $nameColumn
     * @param string[] $names
     */
    private function insertNamesIfMissing(string $table, string $nameColumn, array $names): void
    {
        foreach ($names as $name) {
            $exists = $this->createQueryBuilder()
                ->select('COUNT(*)')
                ->from($table)
                ->where("$nameColumn = :name")
                ->setParameter('name', $name)
                ->executeQuery()
                ->fetchOne();
            if ((int)$exists > 0) {
                continue;
            }
            $this->createQueryBuilder()
                ->insert($table)
                ->values([$nameColumn => ':name'])
                ->setParameter('name', $name)
                ->executeStatement();
        }
    }

    /**
     * @return array<array{name: string, screen: string, type: int, extraData: bool}>
     */
    private function getMissingCustomFields(): array
    {
        $missing = [];
        foreach (self::CUSTOM_FIELDS as $customField) {
            $exists = $this->createQueryBuilder()
                ->select('COUNT(*)')
                ->from('hs_hr_custom_fields')
                ->where('name = :name')
                ->andWhere('screen = :screen')
                ->setParameter('name', $customField['name'])
                ->setParameter('screen', $customField['screen'])
                ->executeQuery()
                ->fetchOne();
            if ((int)$exists === 0) {
                $missing[] = $customField;
            }
        }
        return $missing;
    }

    /**
     * @return int[] free field numbers, ascending
     */
    private function getFreeCustomFieldNumbers(): array
    {
        $used = array_map(
            'intval',
            $this->createQueryBuilder()
                ->select('field_num')
                ->from('hs_hr_custom_fields')
                ->executeQuery()
                ->fetchFirstColumn()
        );
        return array_values(array_diff(range(1, self::MAX_CUSTOM_FIELDS), $used));
    }

    /**
     * @param int $needed
     */
    private function assertEnoughFreeCustomFieldSlots(int $needed): void
    {
        $free = count($this->getFreeCustomFieldNumbers());
        if ($needed > $free) {
            throw new RuntimeException(
                sprintf(
                    'Migration %s needs %d free custom field slots, but only %d %s free (max %d)',
                    self::VERSION,
                    $needed,
                    $free,
                    $free === 1 ? 'is' : 'are',
                    self::MAX_CUSTOM_FIELDS
                )
            );
        }
    }

    /**
     * Same result as `CustomFieldDao::saveCustomField()` for a new field.
     *
     * @param array<array{name: string, screen: string, type: int, extraData: bool}> $customFields
     */
    private function createCustomFields(array $customFields): void
    {
        $freeNumbers = $this->getFreeCustomFieldNumbers();
        foreach ($customFields as $customField) {
            $fieldNum = array_shift($freeNumbers);
            $this->createQueryBuilder()
                ->insert('hs_hr_custom_fields')
                ->values([
                    'field_num' => ':fieldNum',
                    'name' => ':name',
                    'type' => ':type',
                    'screen' => ':screen',
                    'extra_data' => ':extraData',
                ])
                ->setParameter('fieldNum', $fieldNum)
                ->setParameter('name', $customField['name'])
                ->setParameter('type', $customField['type'])
                ->setParameter('screen', $customField['screen'])
                ->setParameter('extraData', $customField['extraData'] ? self::getDienstgradExtraData() : null)
                ->executeStatement();
            $this->saveCustomFieldDisplayField($fieldNum, $customField['name']);
        }
    }

    /**
     * Same as `CustomFieldDao::addCustomFieldToDisplayField()`: PIM report column of a custom field.
     *
     * @param int $fieldNum
     * @param string $label
     */
    private function saveCustomFieldDisplayField(int $fieldNum, string $label): void
    {
        $displayFieldGroupId = $this->createQueryBuilder()
            ->select('id')
            ->from('ohrm_display_field_group')
            ->where('name = :name')
            ->setParameter('name', self::CUSTOM_FIELD_DISPLAY_FIELD_GROUP)
            ->executeQuery()
            ->fetchOne();
        $displayFieldGroupId = $displayFieldGroupId === false ? null : (int)$displayFieldGroupId;
        $displayFieldName = 'hs_hr_employee.custom' . $fieldNum;

        $q = $this->createQueryBuilder()
            ->select('display_field_id')
            ->from('ohrm_display_field')
            ->where('name = :name')
            ->setParameter('name', $displayFieldName);
        if ($displayFieldGroupId === null) {
            $q->andWhere('display_field_group_id IS NULL');
        } else {
            $q->andWhere('display_field_group_id = :groupId')
                ->setParameter('groupId', $displayFieldGroupId);
        }
        $displayFieldId = $q->executeQuery()->fetchOne();

        if ($displayFieldId !== false) {
            $this->createQueryBuilder()
                ->update('ohrm_display_field')
                ->set('label', ':label')
                ->where('display_field_id = :id')
                ->setParameter('label', $label)
                ->setParameter('id', $displayFieldId)
                ->executeStatement();
            return;
        }

        $reportGroupId = $this->createQueryBuilder()
            ->select('report_group_id')
            ->from('ohrm_report_group')
            ->where('name = :name')
            ->setParameter('name', self::PIM_REPORT_GROUP)
            ->executeQuery()
            ->fetchOne();
        if ($reportGroupId === false) {
            throw new RuntimeException('Report group `' . self::PIM_REPORT_GROUP . '` not found');
        }

        $this->createQueryBuilder()
            ->insert('ohrm_display_field')
            ->values([
                'report_group_id' => ':reportGroupId',
                'name' => ':name',
                'label' => ':label',
                'field_alias' => ':fieldAlias',
                'is_sortable' => ':sortable',
                'element_type' => ':elementType',
                'element_property' => ':elementProperty',
                'width' => ':width',
                'is_exportable' => ':exportable',
                'is_value_list' => ':valueList',
                'display_field_group_id' => ':groupId',
                'default_value' => ':defaultValue',
                'is_encrypted' => ':encrypted',
                'is_meta' => ':meta',
                'class_name' => ':className',
            ])
            ->setParameter('reportGroupId', (int)$reportGroupId)
            ->setParameter('name', $displayFieldName)
            ->setParameter('label', $label)
            ->setParameter('fieldAlias', 'customField' . $fieldNum)
            ->setParameter('sortable', 0)
            ->setParameter('elementType', 'label')
            ->setParameter('elementProperty', '<xml><getter>customField' . $fieldNum . '</getter></xml>')
            ->setParameter('width', '200')
            ->setParameter('exportable', 1)
            ->setParameter('valueList', 0)
            ->setParameter('groupId', $displayFieldGroupId)
            ->setParameter('defaultValue', '---')
            ->setParameter('encrypted', 0)
            ->setParameter('meta', 0)
            ->setParameter('className', 'OrangeHRM\Core\Report\DisplayField\GenericBasicDisplayField')
            ->executeStatement();
    }

    /**
     * Same as `I18NService::cleanCacheByLangCode()`, without the service container.
     * Skipped if the cache directory does not exist yet (fresh install), so the installer does
     * not create cache directories with the wrong owner.
     *
     * @param string $langCode
     */
    private function clearTranslationCache(string $langCode): void
    {
        if (!is_dir(Config::get(Config::CACHE_DIR) . DIRECTORY_SEPARATOR . 'orangehrm')) {
            return;
        }
        CacheService::getCache()->clear(I18NService::CORE_I18N_CACHE_KEY_PREFIX . ".$langCode");
    }

    /**
     * @return TranslationUpsertHelper
     */
    private function getTranslationUpsertHelper(): TranslationUpsertHelper
    {
        return $this->translationUpsertHelper ??= new TranslationUpsertHelper($this->getConnection());
    }
}
