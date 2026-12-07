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

namespace AdvisingApp\Application\Filament\Resources\Applications\Actions;

use AdvisingApp\Application\Actions\DuplicateApplication;
use AdvisingApp\Application\Filament\Resources\Applications\ApplicationResource;
use AdvisingApp\Application\Filament\Resources\Applications\Schemas\ApplicationAccessSettingsForm;
use AdvisingApp\Application\Models\Application;
use AdvisingApp\Authorization\Enums\LicenseType;
use Filament\Actions\ReplicateAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class DuplicateApplicationAction
{
    public static function make(): ReplicateAction
    {
        return ReplicateAction::make('Duplicate')
            ->modalHeading('Duplicate Application')
            ->modalDescription('Review the settings for the duplicated application. You can change them later.')
            ->slideOver()
            ->excludeAttributes(['submissions_count'])
            ->mutateRecordDataUsing(function (array $data): array {
                $data['name'] = "Copy - {$data['name']}";

                if (! self::canGenerateProspects()) {
                    $data['should_generate_prospects'] = false;
                }

                return $data;
            })
            ->schema([
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->string()
                    ->maxLength(255)
                    ->unique(
                        table: Application::class,
                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->whereNull('archived_at'),
                    ),
                Group::make()
                    ->schema(fn (Schema $schema): Schema => ApplicationAccessSettingsForm::configure($schema)),
            ])
            ->beforeReplicaSaved(function (Application $replica, array $data): void {
                $replica->name = $data['name'];
                $replica->should_generate_prospects = self::canGenerateProspects() && ((bool) ($data['should_generate_prospects'] ?? false));
                $replica->allow_view_past_submissions = (bool) ($data['allow_view_past_submissions'] ?? false);
                $replica->setAttribute('root_id', null);
                $replica->archived_at = null;
            })
            ->after(function (Application $replica, Application $record): void {
                resolve(DuplicateApplication::class, ['original' => $record, 'replica' => $replica])();
            })
            ->successRedirectUrl(fn (Application $replica): ?string => self::getReplicaUrl($replica));
    }

    /**
     * Duplicating only requires the create permission, so users who cannot open the copy stay on the list.
     */
    private static function getReplicaUrl(Application $replica): ?string
    {
        if (ApplicationResource::canEdit($replica)) {
            return ApplicationResource::getUrl('view', ['record' => $replica, 'tab' => 'edit']);
        }

        if (ApplicationResource::canView($replica)) {
            return ApplicationResource::getUrl('view', ['record' => $replica]);
        }

        return null;
    }

    private static function canGenerateProspects(): bool
    {
        return (bool) auth()->user()?->hasLicense(LicenseType::RecruitmentCrm);
    }
}
