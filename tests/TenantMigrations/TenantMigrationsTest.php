<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

use AdvisingApp\Alert\Actions\GenerateStudentAlertsView;
use AdvisingApp\Alert\Configurations\LowEarnedCreditPercentageAlertConfiguration;
use AdvisingApp\Alert\Models\AlertConfiguration;
use AdvisingApp\Alert\Presets\AlertPreset;
use AdvisingApp\Campaign\Models\CampaignAction;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Notification\Models\EmailMessage;
use AdvisingApp\Notification\Models\EmailMessageEvent;
use AdvisingApp\Notification\Models\SmsMessage;
use AdvisingApp\Notification\Models\SmsMessageEvent;
use AdvisingApp\StudentDataModel\Models\Enrollment;
use AdvisingApp\StudentDataModel\Models\Term;
use App\Features\ExcludeUnfinishedCourseEnrollmentsFeature;
use App\Settings\LicenseSettings;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;
use function Tests\readLicenseSettingsPayload;
use function Tests\storeLicenseSettingsPayload;

// Add tests for migration files here

// Example migration test, leave commented out for future use as a template/example
//describe('2025_01_01_165527_tmp_data_do_a_thing', function () {
//    it('properly changed the data', function () {
//        isolatedMigration(
//            '2025_01_01_165527_tmp_data_do_a_thing',
//            function () {
//                // Setup data before migration
//
//                // Run the migration
//                $migrate = Artisan::call('migrate', ['--path' => 'app/database/migrations/2025_01_01_165527_tmp_data_do_a_thing.php']);
//                // Confirm migration ran successfully
//                expect($migrate)->toBe(Command::SUCCESS);
//
//                // Add any assertions to verify the migration's effects
//            }
//        );
//    });
//});

test('2026_04_08_145038_rename_campaign_action_id_to_source_morph_on_engagements_table renames column and backfills source_type', function () {
    isolatedMigration(
        '2026_04_08_145038_rename_campaign_action_id_to_source_morph_on_engagements_table',
        function () {
            $action = CampaignAction::factory()->createQuietly();

            // Create a prospect directly to avoid triggering ProspectFactory's
            // afterCreating callback which creates PhoneNumberLookup records
            // (the phone_number_lookups table does not yet exist at this migration point).
            $prospectId = (string) Str::uuid();
            $statusId = (string) Str::uuid();
            DB::table('prospect_statuses')->insertOrIgnore([
                'id' => $statusId,
                'classification' => 'new',
                'name' => 'New',
                'color' => 'primary',
                'sort' => 1,
                'is_system_protected' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $sourceId = (string) Str::uuid();
            DB::table('prospect_sources')->insertOrIgnore([
                'id' => $sourceId,
                'name' => 'Test Source',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('prospects')->insert([
                'id' => $prospectId,
                'status_id' => $statusId,
                'source_id' => $sourceId,
                'first_name' => 'Test',
                'last_name' => 'Prospect',
                'full_name' => 'Test Prospect',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $engagementWithSource = Engagement::factory()->createQuietly([
                'campaign_action_id' => $action->id,
                'recipient_type' => 'prospect',
                'recipient_id' => $prospectId,
            ]);

            $engagementWithoutSource = Engagement::factory()->createQuietly([
                'campaign_action_id' => null,
                'recipient_type' => 'prospect',
                'recipient_id' => $prospectId,
            ]);

            $migrate = Artisan::call('migrate', ['--path' => 'app-modules/engagement/database/migrations/2026_04_08_145038_rename_campaign_action_id_to_source_morph_on_engagements_table.php']);

            expect($migrate)->toBe(Command::SUCCESS);

            $withSource = DB::table('engagements')->where('id', $engagementWithSource->id)->first();

            expect($withSource->source_id)->toBe($action->id); /** @phpstan-ignore-line */
            expect($withSource->source_type)->toBe('campaign_action'); /** @phpstan-ignore-line */
            $withoutSource = DB::table('engagements')->where('id', $engagementWithoutSource->id)->first();

            expect($withoutSource->source_id)->toBeNull(); /** @phpstan-ignore-line */
            expect($withoutSource->source_type)->toBeNull(); /** @phpstan-ignore-line */
        }
    );
});

test('2026_11_18_161629_drop_enrollment_semesters_table moves the audits of copied semesters to terms, deletes the rest and drops the table', function () {
    isolatedMigration(
        '2026_11_18_161629_drop_enrollment_semesters_table',
        function () {
            $term = Term::factory()->create();
            $orphanedSemesterId = (string) Str::uuid();

            foreach ([$term->getKey(), $orphanedSemesterId] as $auditableId) {
                DB::table('audits')->insert([
                    'id' => (string) Str::uuid(),
                    'event' => 'created',
                    'auditable_type' => 'enrollment_semester',
                    'auditable_id' => $auditableId,
                ]);
            }

            expect(Schema::hasTable('enrollment_semesters'))->toBeTrue();

            $migrate = Artisan::call('migrate', [
                '--path' => 'app-modules/student-data-model/database/migrations/2026_11_18_161629_drop_enrollment_semesters_table.php',
            ]);

            expect($migrate)->toBe(Command::SUCCESS)
                ->and(Schema::hasTable('enrollment_semesters'))->toBeFalse();

            assertDatabaseHas('audits', ['auditable_type' => 'term', 'auditable_id' => $term->getKey()]);
            assertDatabaseMissing('audits', ['auditable_id' => $orphanedSemesterId]);
            assertDatabaseMissing('audits', ['auditable_type' => 'enrollment_semester']);
        }
    );
});

test('2026_10_23_212020_remove_enrollment_semester_auto_import_settings removes the auto import settings', function () {
    isolatedMigration(
        '2026_10_23_212020_remove_enrollment_semester_auto_import_settings',
        function () {
            $settings = [
                ['group' => 'student_information_system', 'name' => 'is_enrollment_semester_auto_import_enabled'],
                ['group' => 'student_information_system', 'name' => 'enrollment_semester_auto_import_default_order'],
            ];

            foreach ($settings as $setting) {
                assertDatabaseHas('settings', $setting);
            }

            $migrate = Artisan::call('migrate', [
                '--path' => 'app-modules/student-data-model/database/migrations/2026_10_23_212020_remove_enrollment_semester_auto_import_settings.php',
            ]);

            expect($migrate)->toBe(Command::SUCCESS);

            foreach ($settings as $setting) {
                assertDatabaseMissing('settings', $setting);
            }
        }
    );
});

test('2026_10_29_215004_increase_occurred_at_precision_on_message_events_tables keeps fractional seconds on message event occurred_at', function () {
    isolatedMigration(
        '2026_10_29_215004_increase_occurred_at_precision_on_message_events_tables',
        function () {
            $emailMessage = EmailMessage::factory()->create();
            $smsMessage = SmsMessage::factory()->create();

            // New code writes microseconds before the migration has run; Postgres rounds them away.
            $emailEventBefore = $emailMessage->events()->save(EmailMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));
            $smsEventBefore = $smsMessage->events()->save(SmsMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));

            expect($emailEventBefore->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.000000')
                ->and($smsEventBefore->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.000000');

            $migrate = Artisan::call('migrate', [
                '--path' => 'app-modules/notification/database/migrations/2026_10_29_215004_increase_occurred_at_precision_on_message_events_tables.php',
            ]);

            $emailEventAfter = $emailMessage->events()->save(EmailMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));
            $smsEventAfter = $smsMessage->events()->save(SmsMessageEvent::factory()->make(['occurred_at' => '2026-01-01 10:00:00.123456']));

            expect($migrate)->toBe(Command::SUCCESS)
                ->and($emailEventAfter->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.123456')
                ->and($smsEventAfter->refresh()->occurred_at->format('Y-m-d H:i:s.u'))->toBe('2026-01-01 10:00:00.123456');
        }
    );
});

describe('2026_11_20_202309_add_active_sisid_index_to_enrollments_table', function () {
    it('indexes the active enrollments, including those of imports in progress', function () {
        isolatedMigration(
            '2026_11_20_202309_add_active_sisid_index_to_enrollments_table',
            function () {
                $importTable = 'import_' . Str::uuid() . '_enrollments';

                DB::statement("create table \"{$importTable}\" (like \"enrollments\" including all)");

                $hasIndex = fn (string $table): bool => DB::table('pg_indexes')
                    ->where('tablename', $table)
                    ->where('indexdef', 'like', '%USING btree (sisid) WHERE (deleted_at IS NULL)')
                    ->exists();

                expect($hasIndex('enrollments'))->toBeFalse()
                    ->and($hasIndex($importTable))->toBeFalse();

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_20_202309_add_active_sisid_index_to_enrollments_table.php']);

                expect($migrate)->toBe(Command::SUCCESS)
                    ->and($hasIndex('enrollments'))->toBeTrue()
                    ->and($hasIndex($importTable))->toBeTrue();

                $rollback = Artisan::call('migrate:rollback', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_20_202309_add_active_sisid_index_to_enrollments_table.php']);

                expect($rollback)->toBe(Command::SUCCESS)
                    ->and($hasIndex('enrollments'))->toBeFalse()
                    ->and($hasIndex($importTable))->toBeFalse();
            }
        );
    });

    it('skips the table of an import that completes while it runs', function () {
        isolatedMigration(
            '2026_11_20_202309_add_active_sisid_index_to_enrollments_table',
            function () {
                $importTable = 'import_' . Str::uuid() . '_enrollments';

                DB::statement("create table \"{$importTable}\" (like \"enrollments\" including all)");

                // The import completes just before the index is built on its table, so the table is no longer there.
                $hasCompletedImport = false;

                DB::connection()->beforeExecuting(function (string $query, array $bindings, Connection $connection) use ($importTable, &$hasCompletedImport): void {
                    if ($hasCompletedImport || ! str_contains($query, "CREATE INDEX CONCURRENTLY  ON \"{$importTable}\"")) {
                        return;
                    }

                    $hasCompletedImport = true;

                    $connection->statement("alter table \"{$importTable}\" rename to \"completed_import_enrollments\"");
                });

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_20_202309_add_active_sisid_index_to_enrollments_table.php']);

                expect($hasCompletedImport)->toBeTrue()
                    ->and($migrate)->toBe(Command::SUCCESS)
                    ->and(DB::table('pg_indexes')
                        ->where('tablename', 'enrollments')
                        ->where('indexdef', 'like', '%USING btree (sisid) WHERE (deleted_at IS NULL)')
                        ->exists())->toBeTrue();
            }
        );
    });
});

describe('2026_11_20_212842_create_matched_term_id_function', function () {
    it('rebuilds the `enrollment_terms` view on `matched_term_id()` without changing the terms it matches', function () {
        isolatedMigration(
            '2026_11_20_212842_create_matched_term_id_function',
            function () {
                $createEnrollment = fn (array $attributes): Enrollment => Enrollment::factory()->create([
                    'id' => (string) Str::uuid(),
                    'sis_term_id' => null,
                    'semester_name' => null,
                    ...$attributes,
                ]);

                $sisTerm = Term::factory()->create(['name' => 'FA-20', 'start_date' => '2020-09-01']);
                Term::factory()->withoutSisTermId()->create(['name' => 'fa-20']);
                Term::factory()->withoutSisTermId()->create(['name' => 'Manual Term', 'start_date' => '2020-01-01']);
                Term::factory()->withoutSisTermId()->create(['name' => 'MANUAL TERM', 'start_date' => '2021-01-01']);
                $deletedTerm = Term::factory()->create(['name' => 'SP-21', 'deleted_at' => now()]);

                $createEnrollment(['sis_term_id' => $sisTerm->sis_term_id, 'semester_name' => 'Manual Term']);
                $createEnrollment(['semester_name' => 'FA-20']);
                $createEnrollment(['semester_name' => 'manual term']);
                $createEnrollment(['sis_term_id' => 'unknown', 'semester_name' => 'MANUAL TERM']);
                $createEnrollment(['sis_term_id' => $deletedTerm->sis_term_id, 'semester_name' => 'SP-21']);
                $createEnrollment(['semester_name' => 'Unmatched']);
                $createEnrollment([]);

                $matchedTerms = fn (): array => DB::table('enrollments')
                    ->leftJoin('enrollment_terms', 'enrollment_terms.enrollment_id', '=', 'enrollments.id')
                    ->pluck('enrollment_terms.term_id', 'enrollments.id')
                    ->all();

                $matchedTermsBefore = $matchedTerms();

                expect(array_filter($matchedTermsBefore))->toHaveCount(4);

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_20_212842_create_matched_term_id_function.php']);

                expect($migrate)->toBe(Command::SUCCESS)
                    ->and($matchedTerms())->toBe($matchedTermsBefore)
                    ->and(DB::scalar("select pg_get_viewdef('enrollment_terms')"))->toContain('matched_term_id')
                    // Queries using the function could not scan in parallel otherwise.
                    ->and(DB::scalar("select proparallel from pg_proc where oid = to_regprocedure('matched_term_id(varchar, varchar)')"))->toBe('s');

                $rollback = Artisan::call('migrate:rollback', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_20_212842_create_matched_term_id_function.php']);

                expect($rollback)->toBe(Command::SUCCESS)
                    ->and($matchedTerms())->toBe($matchedTermsBefore)
                    ->and(DB::scalar("select to_regprocedure('matched_term_id(varchar, varchar)')"))->toBeNull();
            }
        );
    });
});

describe('2026_11_30_145212_add_status_to_enrollments_table', function () {
    it('adds the `status` to the enrollments, including those of imports in progress', function () {
        isolatedMigration(
            '2026_11_30_145212_add_status_to_enrollments_table',
            function () {
                $importTable = 'import_' . Str::uuid() . '_enrollments';

                DB::statement("create table \"{$importTable}\" (like \"enrollments\" including all)");

                expect(Schema::hasColumn('enrollments', 'status'))->toBeFalse()
                    ->and(Schema::hasColumn($importTable, 'status'))->toBeFalse();

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_30_145212_add_status_to_enrollments_table.php']);

                expect($migrate)->toBe(Command::SUCCESS)
                    ->and(Schema::hasColumn('enrollments', 'status'))->toBeTrue()
                    ->and(Schema::hasColumn($importTable, 'status'))->toBeTrue();

                $rollback = Artisan::call('migrate:rollback', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_30_145212_add_status_to_enrollments_table.php']);

                expect($rollback)->toBe(Command::SUCCESS)
                    ->and(Schema::hasColumn('enrollments', 'status'))->toBeFalse()
                    ->and(Schema::hasColumn($importTable, 'status'))->toBeFalse();
            }
        );
    });

    it('skips the table of an import that ends while it runs', function () {
        isolatedMigration(
            '2026_11_30_145212_add_status_to_enrollments_table',
            function () {
                $importTable = 'import_' . Str::uuid() . '_enrollments';
                $endedImportTables = [];

                // The import fails, dropping its table, after the table is found but just before it is altered.
                DB::connection()->beforeExecuting(function (string $query, array $bindings, Connection $connection) use (&$importTable, &$endedImportTables): void {
                    if (in_array($importTable, $endedImportTables) || ! str_starts_with($query, 'ALTER TABLE') || ! str_contains($query, "\"{$importTable}\"")) {
                        return;
                    }

                    $endedImportTables[] = $importTable;

                    $connection->statement("drop table \"{$importTable}\"");
                });

                DB::statement("create table \"{$importTable}\" (like \"enrollments\" including all)");

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_30_145212_add_status_to_enrollments_table.php']);

                expect($migrate)->toBe(Command::SUCCESS)
                    ->and($endedImportTables)->toHaveCount(1)
                    ->and(Schema::hasColumn('enrollments', 'status'))->toBeTrue();

                $importTable = 'import_' . Str::uuid() . '_enrollments';

                DB::statement("create table \"{$importTable}\" (like \"enrollments\" including all)");

                $rollback = Artisan::call('migrate:rollback', ['--path' => 'app-modules/student-data-model/database/migrations/2026_11_30_145212_add_status_to_enrollments_table.php']);

                expect($rollback)->toBe(Command::SUCCESS)
                    ->and($endedImportTables)->toHaveCount(2)
                    ->and(Schema::hasColumn('enrollments', 'status'))->toBeFalse();
            }
        );
    });
});

describe('2026_12_08_183810_tmp_activate_exclude_unfinished_course_enrollments_feature', function () {
    it('activates `ExcludeUnfinishedCourseEnrollmentsFeature`, and stops the alerts excluding unfinished enrollments on rollback', function () {
        isolatedMigration(
            '2026_12_08_183810_tmp_activate_exclude_unfinished_course_enrollments_feature',
            function () {
                expect(ExcludeUnfinishedCourseEnrollmentsFeature::active())->toBeFalse();

                $migrate = Artisan::call('migrate', ['--path' => 'app-modules/alert/database/migrations/2026_12_08_183810_tmp_activate_exclude_unfinished_course_enrollments_feature.php']);

                expect($migrate)->toBe(Command::SUCCESS)
                    ->and(ExcludeUnfinishedCourseEnrollmentsFeature::active())->toBeTrue();

                $configuration = LowEarnedCreditPercentageAlertConfiguration::factory()->excludingUnfinishedCourseEnrollments()->create();

                AlertConfiguration::factory()
                    ->state([
                        'preset' => AlertPreset::LowEarnedCreditPercentage,
                        'configuration_id' => $configuration->getKey(),
                        'configuration_type' => $configuration->getMorphClass(),
                    ])
                    ->enabled()
                    ->create();

                app(GenerateStudentAlertsView::class)->execute();

                expect(DB::scalar("select pg_get_viewdef('student_alerts')"))->toContain('CURRENT_DATE');

                $rollback = Artisan::call('migrate:rollback', ['--path' => 'app-modules/alert/database/migrations/2026_12_08_183810_tmp_activate_exclude_unfinished_course_enrollments_feature.php']);

                expect($rollback)->toBe(Command::SUCCESS)
                    ->and(ExcludeUnfinishedCourseEnrollmentsFeature::active())->toBeFalse()
                    ->and(DB::scalar("select pg_get_viewdef('student_alerts')"))->not->toContain('CURRENT_DATE');
            }
        );
    });
});

describe('2026_12_14_153235_tmp_backfill_student_management_addon', function (): void {
    $migrationName = '2026_12_14_153235_tmp_backfill_student_management_addon';
    $path = 'database/migrations/2026_12_14_153235_tmp_backfill_student_management_addon.php';

    it('sets studentManagement from retention seats', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            foreach ([0 => false, 5 => true] as $seats => $expected) {
                storeLicenseSettingsPayload(['addons' => ['onlineForms' => true], 'limits' => ['retentionCrmSeats' => $seats]]);

                expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

                $data = readLicenseSettingsPayload();

                expect($data['addons']['studentManagement'])->toBe($expected)
                    ->and($data['addons']['onlineForms'])->toBeTrue();

                DB::table('migrations')->where('migration', 'like', '%tmp_backfill_student_management_addon')->delete();
            }
        });
    });

    it('reads seats from the original snake_case shape', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload([
                'updated_at' => now()->toIso8601String(),
                'subscription' => ['client_name' => null, 'partner_name' => null, 'start_date' => null, 'end_date' => null],
                'addons' => ['online_forms' => true],
                'limits' => ['retention_crm_seats' => 5],
            ]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['studentManagement'])->toBeTrue()
                ->and(app(LicenseSettings::class)->data->addons->studentManagement)->toBeTrue();
        });
    });

    it('leaves an existing studentManagement value', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['studentManagement' => false], 'limits' => ['retentionCrmSeats' => 5]]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['studentManagement'])->toBeFalse();
        });
    });

    it('leaves an existing snake_case student_management value', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['student_management' => false], 'limits' => ['retention_crm_seats' => 5]]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons'])->toBe(['student_management' => false]);
        });
    });

    it('is a no-op on the second run', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['onlineForms' => true], 'limits' => ['retentionCrmSeats' => 5]]);

            Artisan::call('migrate', ['--path' => $path]);

            $afterFirst = readLicenseSettingsPayload();

            DB::table('migrations')->where('migration', 'like', '%tmp_backfill_student_management_addon')->delete();

            Artisan::call('migrate', ['--path' => $path]);

            expect(readLicenseSettingsPayload())->toBe($afterFirst);
        });
    });

    it('tolerates a payload without addons or limits', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['updatedAt' => now()->toIso8601String()]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['studentManagement'])->toBeFalse();
        });
    });

    it('leaves a null license.data untouched', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            DB::table('settings')
                ->where(['group' => 'license', 'name' => 'data'])
                ->update(['payload' => json_encode(null)]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(DB::table('settings')->where(['group' => 'license', 'name' => 'data'])->value('payload'))->toBe('null');
        });
    });

    it('down removes the key', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['onlineForms' => true], 'limits' => ['retentionCrmSeats' => 5]]);

            Artisan::call('migrate', ['--path' => $path]);

            expect(readLicenseSettingsPayload()['addons'])->toHaveKey('studentManagement');

            expect(Artisan::call('migrate:rollback', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons'])->toBe(['onlineForms' => true]);
        });
    });
});

describe('2026_12_14_210356_tmp_backfill_prospect_management_addon', function (): void {
    $migrationName = '2026_12_14_210356_tmp_backfill_prospect_management_addon';
    $path = 'database/migrations/2026_12_14_210356_tmp_backfill_prospect_management_addon.php';

    it('sets prospectManagement from recruitment seats', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            foreach ([0 => false, 5 => true] as $seats => $expected) {
                storeLicenseSettingsPayload(['addons' => ['onlineForms' => true], 'limits' => ['recruitmentCrmSeats' => $seats]]);

                expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

                $data = readLicenseSettingsPayload();

                expect($data['addons']['prospectManagement'])->toBe($expected)
                    ->and($data['addons']['onlineForms'])->toBeTrue();

                DB::table('migrations')->where('migration', 'like', '%tmp_backfill_prospect_management_addon')->delete();
            }
        });
    });

    it('reads recruitment seats from the original snake_case shape', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload([
                'updated_at' => now()->toIso8601String(),
                'subscription' => ['client_name' => null, 'partner_name' => null, 'start_date' => null, 'end_date' => null],
                'addons' => ['online_forms' => true],
                'limits' => ['recruitment_crm_seats' => 5],
            ]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['prospectManagement'])->toBeTrue()
                ->and(app(LicenseSettings::class)->data->addons->prospectManagement)->toBeTrue();
        });
    });

    it('leaves an existing prospectManagement value', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['prospectManagement' => false], 'limits' => ['recruitmentCrmSeats' => 5]]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['prospectManagement'])->toBeFalse();

            DB::table('migrations')->where('migration', 'like', '%tmp_backfill_prospect_management_addon')->delete();

            storeLicenseSettingsPayload(['addons' => ['prospect_management' => false], 'limits' => ['recruitment_crm_seats' => 5]]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons'])->toBe(['prospect_management' => false]);
        });
    });

    it('keeps studentManagement while adding prospectManagement', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            $rows = [
                ['studentManagement', ['addons' => ['studentManagement' => false], 'limits' => ['recruitmentCrmSeats' => 5]]],
                ['student_management', ['addons' => ['student_management' => false], 'limits' => ['recruitment_crm_seats' => 5]]],
            ];

            foreach ($rows as [$studentKey, $payload]) {
                storeLicenseSettingsPayload($payload);

                expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

                $addons = readLicenseSettingsPayload()['addons'];

                expect($addons[$studentKey])->toBeFalse()
                    ->and($addons)->not->toHaveKey($studentKey === 'student_management' ? 'studentManagement' : 'student_management')
                    ->and($addons['prospectManagement'])->toBeTrue();

                DB::table('migrations')->where('migration', 'like', '%tmp_backfill_prospect_management_addon')->delete();
            }
        });
    });

    it('is a no-op on the second run', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['onlineForms' => true], 'limits' => ['recruitmentCrmSeats' => 5]]);

            Artisan::call('migrate', ['--path' => $path]);

            $afterFirst = readLicenseSettingsPayload();

            DB::table('migrations')->where('migration', 'like', '%tmp_backfill_prospect_management_addon')->delete();

            Artisan::call('migrate', ['--path' => $path]);

            expect(readLicenseSettingsPayload())->toBe($afterFirst);
        });
    });

    it('tolerates a payload without addons or limits', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['updatedAt' => now()->toIso8601String()]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons']['prospectManagement'])->toBeFalse();
        });
    });

    it('leaves a null license.data untouched', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            DB::table('settings')
                ->where(['group' => 'license', 'name' => 'data'])
                ->update(['payload' => json_encode(null)]);

            expect(Artisan::call('migrate', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(DB::table('settings')->where(['group' => 'license', 'name' => 'data'])->value('payload'))->toBe('null');
        });
    });

    it('down removes only prospectManagement', function () use ($migrationName, $path): void {
        isolatedMigration($migrationName, function () use ($path): void {
            storeLicenseSettingsPayload(['addons' => ['onlineForms' => true, 'studentManagement' => true], 'limits' => ['recruitmentCrmSeats' => 5]]);

            Artisan::call('migrate', ['--path' => $path]);

            expect(readLicenseSettingsPayload()['addons'])->toHaveKey('prospectManagement');

            expect(Artisan::call('migrate:rollback', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons'])->toBe(['onlineForms' => true, 'studentManagement' => true]);

            storeLicenseSettingsPayload(['addons' => ['prospect_management' => true, 'student_management' => true, 'online_forms' => true]]);

            Artisan::call('migrate', ['--path' => $path]);

            expect(Artisan::call('migrate:rollback', ['--path' => $path]))->toBe(Command::SUCCESS);

            expect(readLicenseSettingsPayload()['addons'])->toBe(['student_management' => true, 'online_forms' => true]);
        });
    });
});
