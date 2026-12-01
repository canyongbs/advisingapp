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

namespace AdvisingApp\Organization\Filament\Imports;

use AdvisingApp\Organization\Models\Organization;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use AdvisingApp\Organization\Models\OrganizationType;
use AdvisingApp\Organization\Rules\UniqueOrganizationDomain;
use AdvisingApp\Organization\Support\OrganizationDomainsLock;
use Closure;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationImporter extends Importer
{
    protected static ?string $model = Organization::class;

    public static function getColumns(): array
    {
        return [
            ImportColumn::make('name')
                ->label('Name')
                ->exampleHeader('Name')
                ->rules(['required', 'max:255'])
                ->requiredMapping()
                ->example('College Community College'),
            ImportColumn::make('email')
                ->label('Email')
                ->exampleHeader('Email')
                ->rules(['nullable', 'email', 'max:255'])
                ->example('admissions@collegecc.edu'),
            ImportColumn::make('phone_number')
                ->label('Phone Number')
                ->exampleHeader('Phone Number')
                ->rules(['nullable', 'string'])
                ->example('+1 (555) 555-5555'),
            ImportColumn::make('website')
                ->label('Website')
                ->exampleHeader('Website')
                ->rules(['nullable', 'url', 'max:255'])
                ->example('https://www.collegecc.edu'),
            ImportColumn::make('industry')
                ->label('Industry')
                ->exampleHeader('Industry')
                ->relationship(resolveUsing: 'name')
                ->guess(['industry_name'])
                ->fillRecordUsing(function (Organization $record, mixed $state): void {
                    if (blank($state)) {
                        // Only assign the default on create; on update keep the organization's existing industry.
                        if (! $record->exists) {
                            $record->industry()->associate(OrganizationIndustry::query()->where('is_default', true)->first());
                        }

                        return;
                    }

                    $record->industry()->associate(OrganizationIndustry::query()->where('name', $state)->first());
                })
                ->example(fn (): ?string => OrganizationIndustry::query()->value('name')),
            ImportColumn::make('type')
                ->label('Type')
                ->exampleHeader('Type')
                ->relationship(resolveUsing: 'name')
                ->guess(['type_name'])
                ->fillRecordUsing(function (Organization $record, mixed $state): void {
                    if (blank($state)) {
                        // Only assign the default on create; on update keep the organization's existing type.
                        if (! $record->exists) {
                            $record->type()->associate(OrganizationType::query()->where('is_default', true)->first());
                        }

                        return;
                    }

                    $record->type()->associate(OrganizationType::query()->where('name', $state)->first());
                })
                ->example(fn (): ?string => OrganizationType::query()->value('name')),
            ImportColumn::make('description')
                ->label('Description')
                ->exampleHeader('Description')
                ->rules(['nullable', 'string'])
                ->example('A public community college serving the local community.'),
            ImportColumn::make('number_of_employees')
                ->label('Number of Employees')
                ->exampleHeader('Number of Employees')
                ->integer()
                ->rules(['nullable', 'integer', 'min:0'])
                ->example('250'),
            ImportColumn::make('address')
                ->label('Address')
                ->exampleHeader('Address')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('123 College Ave.'),
            ImportColumn::make('city')
                ->label('City')
                ->exampleHeader('City')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('Riverside'),
            ImportColumn::make('state')
                ->label('State')
                ->exampleHeader('State')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('IL'),
            ImportColumn::make('postalcode')
                ->label('Postal Code')
                ->exampleHeader('Postal Code')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('62704'),
            ImportColumn::make('country')
                ->label('Country')
                ->exampleHeader('Country')
                ->rules(['nullable', 'string', 'max:255'])
                ->example('United States'),
            ImportColumn::make('linkedin_url')
                ->label('LinkedIn URL')
                ->exampleHeader('LinkedIn URL')
                ->rules(['nullable', 'url', 'max:255'])
                ->example('https://www.linkedin.com/school/college-community-college'),
            ImportColumn::make('facebook_url')
                ->label('Facebook URL')
                ->exampleHeader('Facebook URL')
                ->rules(['nullable', 'url', 'max:255'])
                ->example('https://www.facebook.com/collegecc'),
            ImportColumn::make('twitter_url')
                ->label('Twitter URL')
                ->exampleHeader('Twitter URL')
                ->rules(['nullable', 'url', 'max:255'])
                ->example('https://twitter.com/collegecc'),
            ImportColumn::make('domains')
                ->label('Domains')
                ->exampleHeader('Domains')
                ->rules(['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                    $domains = collect(preg_split('/[|,]/', (string) $value) ?: [])
                        ->map(fn (string $domain): string => trim($domain))
                        ->filter();

                    $domains->each(function (string $domain) use ($fail): void {
                        if (! preg_match(Organization::DOMAIN_PATTERN, $domain)) {
                            $fail("The domain '{$domain}' is not a valid domain.");
                        }
                    });

                    $domains
                        ->map(fn (string $domain): string => Str::lower($domain))
                        ->duplicates()
                        ->unique()
                        ->each(fn (string $domain) => $fail("The domain '{$domain}' is listed more than once."));
                }])
                ->fillRecordUsing(function (Organization $record, ?string $state): void {
                    $domains = self::parseDomains($state)
                        ->map(fn (string $domain): array => ['domain' => Str::lower($domain)])
                        ->all();

                    // A blank column leaves the organization's existing domains untouched.
                    if (empty($domains)) {
                        return;
                    }

                    $record->domains = $domains;
                })
                ->example('collegecc.edu|college.edu'),
        ];
    }

    public function resolveRecord(): ?Model
    {
        $name = $this->data['name'];

        // Taken before the name lock on every row so all chunk workers acquire the two locks in the same order and cannot deadlock.
        if (filled($this->columnMap['domains'] ?? null)) {
            app(OrganizationDomainsLock::class)->acquire();
        }

        // Serialize concurrent chunk workers importing the same name so the unique index cannot abort a chunk transaction.
        DB::selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [Str::lower(trim((string) $name))]);

        $organization = Organization::query()
            ->where('name', $name)
            ->first();

        return $organization ?? new Organization([
            'name' => $name,
        ]);
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = 'Your organization import has completed and ' . number_format($import->successful_rows) . ' ' . Str::plural('row', $import->successful_rows) . ' imported.';

        if ($failedRowsCount = $import->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount) . ' ' . Str::plural('row', $failedRowsCount) . ' failed to import.';
        }

        return $body;
    }

    public function afterSave(): void
    {
        $record = $this->record;

        assert($record instanceof Organization);

        if ($record->isArchived()) {
            $record->unarchive();
        }
    }

    /**
     * Earlier rows in this chunk share its transaction and other chunks wait on the domains lock, so this also
     * rejects domains claimed earlier in the same import.
     */
    protected function beforeSave(): void
    {
        assert($this->record instanceof Organization);

        // Domain uniqueness only needs enforcing when this row actually sets domains.
        if (! $this->record->isDirty('domains')) {
            return;
        }

        $domains = $this->record->domains ?? [];

        $rule = new UniqueOrganizationDomain($this->record->exists ? $this->record->getKey() : null);

        foreach ($domains as $domain) {
            assert(is_string($domain['domain']));

            $rule->validate('domains', $domain['domain'], function (string $message) use ($domain): never {
                throw new RowImportFailedException("The domain '{$domain['domain']}' is already in use by another organization.");
            });
        }
    }

    /**
     * Split a comma- or pipe-separated list of domains into a trimmed, de-duplicated collection.
     *
     * @return Collection<int, non-falsy-string>
     */
    protected static function parseDomains(mixed $state): Collection
    {
        return collect(preg_split('/[|,]/', (string) $state) ?: [])
            ->map(fn (string $domain): string => trim($domain))
            ->filter()
            ->unique(fn (string $domain): string => Str::lower($domain))
            ->values();
    }
}
