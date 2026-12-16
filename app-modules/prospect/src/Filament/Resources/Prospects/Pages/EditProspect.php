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

namespace AdvisingApp\Prospect\Filament\Resources\Prospects\Pages;

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\Prospect\Concerns\ProspectHolisticViewPage;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\ConvertToStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Actions\DisassociateStudent;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Pages\Concerns\HasProspectHeader;
use AdvisingApp\Prospect\Filament\Resources\Prospects\ProspectResource;
use AdvisingApp\Prospect\Filament\Resources\Prospects\Schemas\EditProspectForm;
use AdvisingApp\Prospect\Models\Prospect;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;

class EditProspect extends EditRecord
{
    use ProspectHolisticViewPage;
    use HasProspectHeader;

    protected static string $resource = ProspectResource::class;

    // TODO: Automatically set from Filament
    protected static ?string $navigationLabel = 'Edit';

    public function form(Schema $schema): Schema
    {
        return EditProspectForm::configure($schema);
    }

    protected function getHeaderActions(): array
    {
        return [
            ConvertToStudent::make()->visible(fn (Prospect $record): bool => LicenseType::RetentionCrm->isEnabled() && ! $record->isLockedByConversion()),
            DisassociateStudent::make()->visible(fn (Prospect $record): bool => $record->isLockedByConversion()),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }
}
