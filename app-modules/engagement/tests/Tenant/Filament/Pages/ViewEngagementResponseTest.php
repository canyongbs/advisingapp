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

use AdvisingApp\Engagement\Filament\Pages\ViewEngagementResponse;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Engagement\Models\EngagementResponse;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Features\EmailAttachmentsFeature;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\get;
use function Tests\asSuperAdmin;
use function Tests\setUnifiedInboxEnabled;

it('requires the unified inbox feature addon to access', function (): void {
    asSuperAdmin();

    $engagementResponse = EngagementResponse::factory()->create();

    setUnifiedInboxEnabled(false);

    get(ViewEngagementResponse::getUrl([$engagementResponse]))->assertForbidden();

    setUnifiedInboxEnabled(true);

    get(ViewEngagementResponse::getUrl([$engagementResponse]))->assertOk();
});

describe('reply attachments', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();
        setUnifiedInboxEnabled(true);
        Queue::fake();
        Storage::fake('s3');
    });

    it('attaches the uploaded files to the email reply', function (): void {
        EmailAttachmentsFeature::activate();

        $student = Student::factory()->create();

        $engagementResponse = EngagementResponse::factory()
            ->email()
            ->for($student, 'sender')
            ->create();

        Livewire::test(ViewEngagementResponse::class, [
            'record' => $engagementResponse,
        ])
            ->fillForm([
                'attachments' => [
                    UploadedFile::fake()->createWithContent('Orientation Guide.pdf', 'guide'),
                ],
            ], 'replyForm')
            ->call('reply')
            ->assertHasNoFormErrors(form: 'replyForm');

        $engagement = Engagement::query()->whereMorphedTo('recipient', $student)->sole();

        expect($engagement->getAttachments()->map(fn (Media $media): string => $media->getDownloadFilename())->all())
            ->toBe(['Orientation Guide.pdf']);
    });

    it('hides the attachments for a text message reply', function (): void {
        EmailAttachmentsFeature::activate();

        $engagementResponse = EngagementResponse::factory()
            ->sms()
            ->for(Student::factory(), 'sender')
            ->create();

        Livewire::test(ViewEngagementResponse::class, [
            'record' => $engagementResponse,
        ])
            ->assertSchemaComponentHidden('attachments', 'replyForm');
    });

    it('hides the attachments while the feature is inactive', function (): void {
        EmailAttachmentsFeature::deactivate();

        $engagementResponse = EngagementResponse::factory()
            ->email()
            ->for(Student::factory(), 'sender')
            ->create();

        Livewire::test(ViewEngagementResponse::class, [
            'record' => $engagementResponse,
        ])
            ->assertSchemaComponentHidden('attachments', 'replyForm');
    });
});
