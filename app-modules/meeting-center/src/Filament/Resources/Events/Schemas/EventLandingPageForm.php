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

namespace AdvisingApp\MeetingCenter\Filament\Resources\Events\Schemas;

use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\StockMedia\Filament\Forms\RichContentPlugins\InsertImagePlugin;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EventLandingPageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Landing Page')
                    ->description('Configure your event landing page with a hero image and description content.')
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('hero_image')
                            ->label('Hero Image')
                            ->disk('s3-public')
                            ->collection('hero_image')
                            ->acceptedFileTypes(Event::HERO_IMAGE_MIME_TYPES)
                            ->maxSize(5120)
                            ->columnSpanFull(),
                        RichEditor::make('description')
                            ->label('Description')
                            ->json()
                            ->fileAttachmentsDisk('s3-public')
                            ->fileAttachmentsVisibility('public')
                            ->resizableImages()
                            ->toolbarButtons([
                                ['bold', 'italic', 'link'],
                                [ToolbarButtonGroup::make('Heading', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])->textualButtons(), 'bulletList', 'orderedList', 'horizontalRule'],
                                ['textColor', 'small'],
                                ['attachFiles'],
                                ['clearFormatting'],
                                ['undo', 'redo'],
                            ])
                            ->plugins([
                                InsertImagePlugin::make(),
                            ])
                            ->extraInputAttributes(['style' => 'min-height: 12rem;'])
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
