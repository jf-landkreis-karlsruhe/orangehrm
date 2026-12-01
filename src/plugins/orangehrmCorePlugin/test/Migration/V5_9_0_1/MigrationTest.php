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

use Doctrine\DBAL\Connection;
use OrangeHRM\Config\Config;
use OrangeHRM\Core\Authorization\Dao\DataGroupDao;
use OrangeHRM\Entity\DataGroupPermission;
use OrangeHRM\Installer\Migration\V5_9_0_1\Migration;
use OrangeHRM\ORM\Doctrine;
use OrangeHRM\Pim\Api\CustomFieldAPI;
use OrangeHRM\Tests\Util\TestCase;
use OrangeHRM\Tests\Util\TestDataService;
use RuntimeException;

/**
 * Runs the real migration 5.9.0.1 against the test DB, starting from an upstream 5.9 state.
 *
 * @group Core
 * @group Migration
 */
class MigrationTest extends TestCase
{
    public const ROLE_ADMIN = 1;
    public const ROLE_ESS = 2;
    public const ROLE_SUPERVISOR = 3;

    private const AFFECTED_TABLES = [
        'ohrm_module',
        'ohrm_user_role_data_group',
        'ohrm_education',
        'ohrm_skill',
        'ohrm_license',
        'ohrm_emp_termination_reason',
        'ohrm_emp_reporting_method',
        'hs_hr_custom_fields',
        'ohrm_display_field',
        'ohrm_i18n_translate',
    ];

    protected function setUp(): void
    {
        TestDataService::populate(__DIR__ . '/fixtures/MigrationTest.yaml', true);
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
                return MigrationTest::getConnection();
            }
        };
    }

    private function runMigration(): void
    {
        self::createMigration()->up();
        Doctrine::getEntityManager()->clear();
    }

    /**
     * @param string $table
     * @param string $column
     * @return string[]
     */
    private function fetchColumn(string $table, string $column): array
    {
        return self::getConnection()->createQueryBuilder()
            ->select($column)
            ->from($table)
            ->orderBy($column)
            ->executeQuery()
            ->fetchFirstColumn();
    }

    /**
     * @param string $table
     * @param string $column
     * @param string $value
     * @return int
     */
    private function countWhere(string $table, string $column, string $value): int
    {
        return (int)self::getConnection()->createQueryBuilder()
            ->select('COUNT(*)')
            ->from($table)
            ->where("$column = :value")
            ->setParameter('value', $value)
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * @param string[] $dataGroupNames
     * @return array<array<string, mixed>>
     */
    private function fetchPermissions(array $dataGroupNames): array
    {
        return self::getConnection()->createQueryBuilder()
            ->select(
                'dg.name AS data_group',
                'p.user_role_id',
                'p.self',
                'p.can_read',
                'p.can_create',
                'p.can_update',
                'p.can_delete'
            )
            ->from('ohrm_user_role_data_group', 'p')
            ->innerJoin('p', 'ohrm_data_group', 'dg', 'dg.id = p.data_group_id')
            ->where('dg.name IN (:names)')
            ->setParameter('names', $dataGroupNames, Connection::PARAM_STR_ARRAY)
            ->orderBy('p.id')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @return array<string, array<array<string, mixed>>>
     */
    private function snapshotAffectedTables(): array
    {
        $snapshot = [];
        foreach (self::AFFECTED_TABLES as $table) {
            $snapshot[$table] = self::getConnection()->createQueryBuilder()
                ->select('*')
                ->from($table)
                ->executeQuery()
                ->fetchAllAssociative();
            // modified_at changes on every upsert; the value is what matters
            foreach ($snapshot[$table] as &$row) {
                unset($row['modified_at']);
            }
            unset($row);
        }
        return $snapshot;
    }

    public function testVersion(): void
    {
        $this->assertSame('5.9.0.1', self::createMigration()->getVersion());
    }

    public function testDisablesModules(): void
    {
        $this->runMigration();

        $statuses = self::getConnection()->createQueryBuilder()
            ->select('name', 'status')
            ->from('ohrm_module')
            ->executeQuery()
            ->fetchAllKeyValue();

        foreach (Migration::DISABLED_MODULES as $module) {
            $this->assertEquals(0, $statuses[$module], "Module `$module` should be disabled");
        }
        foreach (['core', 'admin', 'pim', 'dashboard', 'directory', 'maintenance', 'mobile'] as $module) {
            $this->assertEquals(1, $statuses[$module], "Module `$module` should stay enabled");
        }
    }

    public function testHidesDashboardWidgetsOfDisabledModules(): void
    {
        $this->runMigration();

        $permissions = $this->fetchPermissions(Migration::DISABLED_WIDGET_DATA_GROUPS);
        $this->assertNotEmpty($permissions);
        foreach ($permissions as $permission) {
            $this->assertEquals(0, $permission['can_read'], $permission['data_group']);
        }
    }

    public function testRevokesHiddenTabPermissions(): void
    {
        $this->runMigration();

        $dataGroups = array_merge(Migration::HIDDEN_TAB_DATA_GROUPS, Migration::HIDDEN_TAB_API_DATA_GROUPS);
        $permissions = $this->fetchPermissions($dataGroups);
        $this->assertCount(
            count($dataGroups),
            array_unique(array_column($permissions, 'data_group')),
            'Every hidden tab data group is part of the fixture'
        );
        foreach ($permissions as $permission) {
            foreach (['can_read', 'can_create', 'can_update', 'can_delete'] as $column) {
                $this->assertEquals(0, $permission[$column], "{$permission['data_group']}.$column");
            }
        }

        $dataGroupDao = new DataGroupDao();
        foreach ([self::ROLE_ADMIN, self::ROLE_ESS, self::ROLE_SUPERVISOR] as $roleId) {
            foreach ([true, false] as $self) {
                /** @var DataGroupPermission[] $rolePermissions */
                $rolePermissions = $dataGroupDao->getDataGroupPermission(
                    Migration::HIDDEN_TAB_DATA_GROUPS,
                    $roleId,
                    $self
                );
                foreach ($rolePermissions as $rolePermission) {
                    $this->assertFalse($rolePermission->canRead());
                    $this->assertFalse($rolePermission->canCreate());
                    $this->assertFalse($rolePermission->canUpdate());
                    $this->assertFalse($rolePermission->canDelete());
                }
            }
        }

        $hiddenTabApis = [
            'OrangeHRM\Pim\Api\EmpEmergencyContactAPI',
            'OrangeHRM\Pim\Api\EmployeeDependentAPI',
            'OrangeHRM\Pim\Api\EmployeeImmigrationRecordAPI',
            'OrangeHRM\Pim\Api\EmployeeSalaryComponentAPI',
            'OrangeHRM\Pim\Api\EmpUsTaxExemptionAPI',
            'OrangeHRM\Pim\Api\EmployeeMembershipAPI',
        ];
        foreach ($hiddenTabApis as $api) {
            $apiPermissions = $dataGroupDao->getApiPermissions($api, ['Admin', 'ESS', 'Supervisor']);
            $this->assertNotEmpty($apiPermissions, $api);
            foreach ($apiPermissions as $apiPermission) {
                $this->assertFalse($apiPermission->canRead(), $api);
                $this->assertFalse($apiPermission->canCreate(), $api);
                $this->assertFalse($apiPermission->canUpdate(), $api);
                $this->assertFalse($apiPermission->canDelete(), $api);
            }
        }
    }

    public function testKeepsPermissionsOfVisibleTabs(): void
    {
        $dataGroups = [
            'personal_information',
            'contact_details',
            'job_details',
            'supervisor',
            'subordinates',
            'qualification_work',
            'qualification_education',
            'qualification_skills',
            'personal_custom_fields',
            'job_custom_fields',
            'apiv2_pim_employee_skill',
            'apiv2_pim_employee_education',
            'apiv2_pim_employee_work_experience',
        ];
        $before = $this->fetchPermissions($dataGroups);
        $this->assertNotEmpty($before);

        $this->runMigration();

        $this->assertSame($before, $this->fetchPermissions($dataGroups));
    }

    public function testLicenseReadOnlyForEssAndSupervisor(): void
    {
        $this->runMigration();

        $permissions = $this->fetchPermissions(Migration::LICENSE_DATA_GROUPS);
        $this->assertNotEmpty($permissions);
        foreach ($permissions as $permission) {
            $label = "{$permission['data_group']} role {$permission['user_role_id']} self {$permission['self']}";
            $this->assertEquals(1, $permission['can_read'], $label);
            $expected = (int)$permission['user_role_id'] === self::ROLE_ADMIN ? 1 : 0;
            $this->assertEquals($expected, $permission['can_create'], $label);
            $this->assertEquals($expected, $permission['can_update'], $label);
            $this->assertEquals($expected, $permission['can_delete'], $label);
        }

        $apiPermissions = (new DataGroupDao())
            ->getApiPermissions('OrangeHRM\Pim\Api\EmployeeLicenseAPI', ['ESS', 'Supervisor']);
        $this->assertNotEmpty($apiPermissions);
        foreach ($apiPermissions as $apiPermission) {
            $this->assertTrue($apiPermission->canRead());
            $this->assertFalse($apiPermission->canCreate());
            $this->assertFalse($apiPermission->canUpdate());
            $this->assertFalse($apiPermission->canDelete());
        }
    }

    public function testCreatesMasterLists(): void
    {
        $this->runMigration();

        $educations = $this->fetchColumn('ohrm_education', 'name');
        foreach (Migration::EDUCATIONS as $name) {
            $this->assertSame(1, $this->countWhere('ohrm_education', 'name', $name), $name);
        }
        $this->assertContains('High School Diploma', $educations);

        foreach (Migration::SKILLS as $name) {
            $this->assertSame(1, $this->countWhere('ohrm_skill', 'name', $name), $name);
        }
        foreach (Migration::LICENSES as $name) {
            $this->assertSame(1, $this->countWhere('ohrm_license', 'name', $name), $name);
        }
        $this->assertSame(1, $this->countWhere('ohrm_emp_termination_reason', 'name', 'Amtswechsel'));

        $this->assertCount(4 + 2, $educations);
        $this->assertCount(8 + 2, $this->fetchColumn('ohrm_skill', 'name'));
        $this->assertCount(3 + 1, $this->fetchColumn('ohrm_license', 'name'));
        $this->assertCount(1 + 10, $this->fetchColumn('ohrm_emp_termination_reason', 'name'));
    }

    public function testKeepsUpstreamTerminationReasons(): void
    {
        $this->runMigration();

        $reasons = self::getConnection()->createQueryBuilder()
            ->select('id', 'name')
            ->from('ohrm_emp_termination_reason')
            ->where('id IN (1, 2)')
            ->orderBy('id')
            ->executeQuery()
            ->fetchAllKeyValue();
        $this->assertEquals([1 => 'Other', 2 => 'Retired'], $reasons);
    }

    public function testDoesNotDuplicateExistingMasterListEntries(): void
    {
        $connection = self::getConnection();
        $connection->insert('ohrm_license', ['name' => 'Juleica']);
        // Comparison follows the column collation (case-insensitive)
        $connection->insert('ohrm_education', ['name' => 'jugendfeuerwehrwart']);
        $connection->insert('ohrm_skill', ['name' => 'Jugendnadel der JF Baden-Württemberg']);
        $connection->insert('ohrm_emp_termination_reason', ['name' => 'Amtswechsel']);

        $this->runMigration();

        $this->assertSame(1, $this->countWhere('ohrm_license', 'name', 'Juleica'));
        $this->assertSame(1, $this->countWhere('ohrm_education', 'name', 'Jugendfeuerwehrwart'));
        $this->assertContains('jugendfeuerwehrwart', $this->fetchColumn('ohrm_education', 'name'));
        $this->assertSame(1, $this->countWhere('ohrm_skill', 'name', 'Jugendnadel der JF Baden-Württemberg'));
        $this->assertSame(1, $this->countWhere('ohrm_emp_termination_reason', 'name', 'Amtswechsel'));
    }

    public function testCreatesCustomFields(): void
    {
        $this->runMigration();

        $fields = self::getConnection()->createQueryBuilder()
            ->select('field_num', 'name', 'type', 'screen', 'extra_data')
            ->from('hs_hr_custom_fields')
            ->orderBy('field_num')
            ->executeQuery()
            ->fetchAllAssociative();

        $this->assertCount(4, $fields);
        $expected = [
            [1, 'Eintritt in die Jugendfeuerwehr', 0, 'personal', null],
            [2, 'Eintritt in die Freiwillige Feuerwehr', 0, 'personal', null],
            [3, 'Dienstgrad', 1, 'personal', Migration::getDienstgradExtraData()],
            [4, 'Einwilligung liegt vor seit', 0, 'job', null],
        ];
        foreach ($expected as $i => [$fieldNum, $name, $type, $screen, $extraData]) {
            $this->assertEquals($fieldNum, $fields[$i]['field_num']);
            $this->assertSame($name, $fields[$i]['name']);
            $this->assertEquals($type, $fields[$i]['type']);
            $this->assertSame($screen, $fields[$i]['screen']);
            $this->assertSame($extraData, $fields[$i]['extra_data']);
        }

        $displayFields = self::getConnection()->createQueryBuilder()
            ->select('name', 'label')
            ->from('ohrm_display_field')
            ->where('display_field_group_id = 16')
            ->andWhere('report_group_id = 3')
            ->orderBy('name')
            ->executeQuery()
            ->fetchAllKeyValue();
        $this->assertSame(
            [
                'hs_hr_employee.custom1' => 'Eintritt in die Jugendfeuerwehr',
                'hs_hr_employee.custom2' => 'Eintritt in die Freiwillige Feuerwehr',
                'hs_hr_employee.custom3' => 'Dienstgrad',
                'hs_hr_employee.custom4' => 'Einwilligung liegt vor seit',
            ],
            $displayFields
        );
    }

    public function testDienstgradExtraData(): void
    {
        $extraData = Migration::getDienstgradExtraData();
        $this->assertSame(
            'Feuerwehrfrau/-mann,Oberfeuerwehrfrau/-mann,Hauptfeuerwehrfrau/-mann,Löschmeister/-in,'
            . 'Oberlöschmeister/-in,Hauptlöschmeister/-in,Brandmeister/-in,Oberbrandmeister/-in,'
            . 'Hauptbrandmeister/-in,Leitende/r Hauptbrandmeister/-in',
            $extraData
        );
        $this->assertSame(221, mb_strlen($extraData));
        $this->assertLessThanOrEqual(
            CustomFieldAPI::PARAM_RULE_EXTRA_DATA_MAX_LENGTH,
            mb_strlen($extraData)
        );
    }

    public function testUsesFreeCustomFieldNumbersAndSkipsExistingField(): void
    {
        $connection = self::getConnection();
        $connection->insert(
            'hs_hr_custom_fields',
            ['field_num' => 1, 'name' => 'Lieblingsfarbe', 'type' => 0, 'screen' => 'contact']
        );
        $connection->insert(
            'hs_hr_custom_fields',
            ['field_num' => 3, 'name' => 'Dienstgrad', 'type' => 0, 'screen' => 'personal']
        );

        $this->runMigration();

        $fields = $connection->createQueryBuilder()
            ->select('field_num', 'name')
            ->from('hs_hr_custom_fields')
            ->orderBy('field_num')
            ->executeQuery()
            ->fetchAllKeyValue();
        $this->assertEquals(
            [
                1 => 'Lieblingsfarbe',
                2 => 'Eintritt in die Jugendfeuerwehr',
                3 => 'Dienstgrad',
                4 => 'Eintritt in die Freiwillige Feuerwehr',
                5 => 'Einwilligung liegt vor seit',
            ],
            $fields
        );
        $this->assertSame(1, $this->countWhere('hs_hr_custom_fields', 'name', 'Dienstgrad'));
    }

    public function testCustomFieldWithSameNameOnOtherScreenIsNotTreatedAsExisting(): void
    {
        self::getConnection()->insert(
            'hs_hr_custom_fields',
            ['field_num' => 1, 'name' => 'Dienstgrad', 'type' => 0, 'screen' => 'job']
        );

        $this->runMigration();

        $this->assertSame(2, $this->countWhere('hs_hr_custom_fields', 'name', 'Dienstgrad'));
    }

    public function testAbortsWhenNotEnoughCustomFieldSlots(): void
    {
        $connection = self::getConnection();
        for ($i = 1; $i <= 7; $i++) {
            $connection->insert(
                'hs_hr_custom_fields',
                ['field_num' => $i, 'name' => "Feld $i", 'type' => 0, 'screen' => 'contact']
            );
        }
        // Already existing, so only 3 more fields are needed
        $connection->insert(
            'hs_hr_custom_fields',
            ['field_num' => 8, 'name' => 'Dienstgrad', 'type' => 1, 'screen' => 'personal']
        );
        $before = $this->snapshotAffectedTables();

        try {
            $this->runMigration();
            $this->fail('Expected RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Migration 5.9.0.1 needs 3 free custom field slots, but only 2 are free (max 10)',
                $e->getMessage()
            );
        }

        $this->assertSame($before, $this->snapshotAffectedTables());
    }

    public function testAbortMessageWithOneFreeSlot(): void
    {
        $connection = self::getConnection();
        for ($i = 1; $i <= 9; $i++) {
            $connection->insert(
                'hs_hr_custom_fields',
                ['field_num' => $i, 'name' => "Feld $i", 'type' => 0, 'screen' => 'contact']
            );
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Migration 5.9.0.1 needs 4 free custom field slots, but only 1 is free (max 10)');
        $this->runMigration();
    }

    public function testKeepsJobCustomFieldPermissions(): void
    {
        $before = $this->fetchPermissions(['job_custom_fields']);

        $this->runMigration();

        $after = $this->fetchPermissions(['job_custom_fields']);
        $this->assertSame($before, $after);
        foreach ($after as $permission) {
            $expected = (int)$permission['user_role_id'] === self::ROLE_ADMIN ? 1 : 0;
            $this->assertEquals($expected, $permission['can_update']);
        }
    }

    public function testCreatesReportingMethods(): void
    {
        $permissionsBefore = self::getConnection()->createQueryBuilder()
            ->select('*')->from('ohrm_user_role_data_group')->executeQuery()->fetchAllAssociative();

        self::createMigration()->up();

        $methods = self::getConnection()->createQueryBuilder()
            ->select('reporting_method_id', 'reporting_method_name')
            ->from('ohrm_emp_reporting_method')
            ->orderBy('reporting_method_id')
            ->executeQuery()
            ->fetchAllKeyValue();
        $this->assertEquals([1 => 'Direct', 2 => 'Indirect', 3 => 'Gemeinde', 4 => 'Arbeitskreis'], $methods);

        // Reporting methods carry no permissions: only the documented permission steps changed rows
        $permissionsAfter = self::getConnection()->createQueryBuilder()
            ->select('*')->from('ohrm_user_role_data_group')->executeQuery()->fetchAllAssociative();
        $this->assertSameSize($permissionsBefore, $permissionsAfter);
    }

    public function testDoesNotDuplicateExistingReportingMethods(): void
    {
        self::getConnection()->insert('ohrm_emp_reporting_method', ['reporting_method_name' => 'Gemeinde']);

        $this->runMigration();

        $this->assertSame(1, $this->countWhere('ohrm_emp_reporting_method', 'reporting_method_name', 'Gemeinde'));
        $this->assertSame(1, $this->countWhere('ohrm_emp_reporting_method', 'reporting_method_name', 'Arbeitskreis'));
    }

    public function testRunTwiceIsIdempotent(): void
    {
        $this->runMigration();
        $afterFirstRun = $this->snapshotAffectedTables();

        $this->runMigration();

        $this->assertSame($afterFirstRun, $this->snapshotAffectedTables());
    }
}
