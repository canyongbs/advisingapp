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

use AdvisingApp\Engagement\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use AdvisingApp\Engagement\Models\EmailTemplate;
use AdvisingApp\StockMedia\Enums\StockMediaProvider;
use AdvisingApp\StockMedia\Settings\StockMediaSettings;
use App\Models\Media;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

beforeEach(function (): void {
    asSuperAdmin();
});

it('keeps the existing attachments of the email template when adding more', function (): void {
    Storage::fake('s3');

    $template = EmailTemplate::factory()->create();

    $existingAttachment = $template->addMedia(UploadedFile::fake()->createWithContent('Orientation Guide.txt', 'guide'))
        ->usingName('Orientation Guide')
        ->toMediaCollection('attachments');

    Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm([
            'attachments' => [
                $existingAttachment->uuid => $existingAttachment->uuid,
                UploadedFile::fake()->createWithContent('Campus Map.txt', 'map'),
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $attachments = $template->refresh()->getMedia('attachments');

    expect($attachments->map(fn (Media $media): string => $media->getDownloadFilename())->all())
        ->toEqualCanonicalizing(['Orientation Guide.txt', 'Campus Map.txt'])
        ->and($attachments->pluck('uuid')->all())->toContain($existingAttachment->uuid);
});

it('updates the subject of the email template', function (): void {
    $template = EmailTemplate::factory()->create(['subject' => null]);

    Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm(['subject' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Welcome aboard']]]]]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(data_get($template->refresh()->subject, 'content.0.content.0.text'))->toBe('Welcome aboard');
});

it('does not allow renaming an email template to a name matching another non-deleted template case-insensitively', function (): void {
    EmailTemplate::factory()->create(['name' => 'Welcome Message']);
    $template = EmailTemplate::factory()->create(['name' => 'Goodbye Message']);

    Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm(['name' => 'welcome message'])
        ->call('save')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('allows saving an email template without changing its name', function (): void {
    $template = EmailTemplate::factory()->create(['name' => 'Welcome Message']);

    Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm(['name' => 'Welcome Message'])
        ->call('save')
        ->assertHasNoFormErrors();
});

it('allows renaming an email template to a name freed up by a soft-deleted template case-insensitively', function (): void {
    EmailTemplate::factory()->create(['name' => 'Welcome Message'])->delete();
    $template = EmailTemplate::factory()->create(['name' => 'Goodbye Message']);

    Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
        ->fillForm(['name' => 'welcome message'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($template->refresh()->name)->toBe('welcome message');
});

describe('inserting images', function (): void {
    it('offers stock images in the content editor only when stock media is configured', function (bool $isStockMediaActive): void {
        app(StockMediaSettings::class)->fill([
            'is_active' => $isStockMediaActive,
            'provider' => StockMediaProvider::Pexels,
            'pexels_api_key' => 'pexels-api-key',
        ])->save();

        $template = EmailTemplate::factory()->create();

        $livewire = Livewire::test(EditEmailTemplate::class, ['record' => $template->getRouteKey()])
            ->mountAction(TestAction::make('attachFiles')->schemaComponent('content')->arguments([
                'editorSelection' => ['type' => 'text', 'anchor' => 1, 'head' => 1],
            ]));

        $isStockMediaActive
            ? $livewire->assertSchemaComponentExists('stockImage')
            : $livewire->assertSchemaComponentDoesNotExist('stockImage');
    })->with([
        'stock media configured' => [true],
        'stock media not configured' => [false],
    ]);
});
