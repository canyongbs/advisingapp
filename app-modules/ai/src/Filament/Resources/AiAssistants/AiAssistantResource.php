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

namespace AdvisingApp\Ai\Filament\Resources\AiAssistants;

use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\CreateAiAssistant;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\EditAiAssistant;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\EditAiAssistantLinks;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\EmployeeAdvisorEmbed;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\ListAiAssistants;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\ManageAiAssistantAdditionalKnowledge;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\ManageEmployeeAdvisorCategories;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\ManageEmployeeAdvisorQuestions;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages\PreviewEmployeeAdvisor;
use AdvisingApp\Ai\Models\AiAssistant;
use App\Enums\NavigationGroup;
use Filament\Pages\Page;
use Filament\Resources\Resource;
use UnitEnum;

class AiAssistantResource extends Resource
{
    protected static ?string $model = AiAssistant::class;

    protected static string | UnitEnum | null $navigationGroup = NavigationGroup::Chatbots;

    protected static ?string $navigationLabel = 'Employee Advisors';

    protected static ?string $modelLabel = 'Employee Advisor';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'employee-advisors';

    public static function getPages(): array
    {
        return [
            'index' => ListAiAssistants::route('/'),
            'create' => CreateAiAssistant::route('/create'),
            'edit' => EditAiAssistant::route('/{record}/edit'),
            'manage-additional-knowledge' => ManageAiAssistantAdditionalKnowledge::route('/{record}/additional-knowledge'),
            'edit-websites' => EditAiAssistantLinks::route('/{record}/websites'),
            'manage-categories' => ManageEmployeeAdvisorCategories::route('/{record}/categories'),
            'manage-questions' => ManageEmployeeAdvisorQuestions::route('/{record}/questions'),
            'preview' => PreviewEmployeeAdvisor::route('/{record}/preview'),
            'embed' => EmployeeAdvisorEmbed::route('/{record}/embed'),
        ];
    }

    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([
            EditAiAssistant::class,
            ManageEmployeeAdvisorCategories::class,
            ManageEmployeeAdvisorQuestions::class,
            ManageAiAssistantAdditionalKnowledge::class,
            EditAiAssistantLinks::class,
            PreviewEmployeeAdvisor::class,
            EmployeeAdvisorEmbed::class,
        ]);
    }
}
