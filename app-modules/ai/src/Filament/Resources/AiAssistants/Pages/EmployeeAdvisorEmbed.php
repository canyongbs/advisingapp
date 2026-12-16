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

namespace AdvisingApp\Ai\Filament\Resources\AiAssistants\Pages;

use AdvisingApp\Ai\Filament\Resources\AiAssistants\Actions\EmbedSnippetAction;
use AdvisingApp\Ai\Filament\Resources\AiAssistants\AiAssistantResource;
use AdvisingApp\Ai\Models\AiAssistant;
use AdvisingApp\Form\Rules\IsDomain;
use App\Features\EmployeeAdvisorEmbedFeature;
use Filament\Actions\Action;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use UnitEnum;

class EmployeeAdvisorEmbed extends EditRecord
{
    protected static string $resource = AiAssistantResource::class;

    protected static string | UnitEnum | null $navigationGroup = 'Configuration';

    protected static ?string $navigationLabel = 'Embed';

    protected static ?string $title = 'Embed';

    protected static ?string $breadcrumb = 'Embed';

    public static function canAccess(array $parameters = []): bool
    {
        if (! EmployeeAdvisorEmbedFeature::active()) {
            return false;
        }

        $assistant = $parameters['record'] ?? null;

        if ($assistant instanceof AiAssistant && $assistant->is_default) {
            return false;
        }

        return parent::canAccess($parameters);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Embed Advisor')
                    ->schema([
                        Toggle::make('is_embed_enabled')
                            ->label('Enable Embed')
                            ->live(),
                        TagsInput::make('authorized_domains')
                            ->label('Authorized Domains')
                            ->helperText('Only these domains will be allowed to embed this employee advisor.')
                            ->placeholder('example.com')
                            ->visible(fn (Get $get): bool => (bool) $get('is_embed_enabled'))
                            ->nestedRecursiveRules([
                                'string',
                                new IsDomain(),
                            ]),
                    ]),
            ]);
    }

    public function getRedirectUrl(): ?string
    {
        return null;
    }

    /**
     * The snippet is only offered once embedding has been saved as enabled, since it does not
     * work before then.
     *
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        $advisor = $this->getRecord();

        assert($advisor instanceof AiAssistant);

        return [
            EmbedSnippetAction::make($advisor)
                ->visible(fn (): bool => $advisor->is_embed_enabled),
        ];
    }
}
