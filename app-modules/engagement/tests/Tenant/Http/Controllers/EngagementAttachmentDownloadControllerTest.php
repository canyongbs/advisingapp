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

use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Engagement\Models\EngagementBatch;
use App\Features\EmailAttachmentsFeature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\freezeTime;
use function Pest\Laravel\get;
use function Tests\asSuperAdmin;

$createEngagementWithAttachment = function (): array {
    $engagement = Engagement::factory()->email()->forStudent()->create();

    $attachment = $engagement->addMedia(UploadedFile::fake()->createWithContent('upload.pdf', 'report'))
        ->usingName('Quarterly Report')
        ->usingFileName('a1b2c3.pdf')
        ->toMediaCollection('attachments');

    return [$engagement, $attachment];
};

beforeEach(function (): void {
    Storage::fake('s3');
});

it('redirects to a short-lived temporary url that downloads the file under its uploaded name', function () use ($createEngagementWithAttachment): void {
    EmailAttachmentsFeature::activate();

    $captured = [];

    Storage::disk('s3')->buildTemporaryUrlsUsing(function (string $path, DateTimeInterface $expiration, array $options) use (&$captured): string {
        $captured = [
            'path' => $path,
            'expiration' => $expiration,
            'disposition' => $options['ResponseContentDisposition'] ?? null,
        ];

        return "https://s3.test/{$path}";
    });

    asSuperAdmin();

    [$engagement, $attachment] = $createEngagementWithAttachment();

    freezeTime();

    get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment]))
        ->assertRedirect("https://s3.test/{$attachment->getPathRelativeToRoot()}");

    expect($captured['disposition'])->toBe('attachment; filename="Quarterly Report.pdf"')
        ->and($captured['expiration']->getTimestamp())->toBe(now()->addMinute()->getTimestamp());
});

it('downloads an attachment shared from the engagement batch', function (): void {
    EmailAttachmentsFeature::activate();

    Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path): string => "https://s3.test/{$path}");

    asSuperAdmin();

    $engagementBatch = EngagementBatch::factory()->create();

    $attachment = $engagementBatch->addMedia(UploadedFile::fake()->createWithContent('upload.pdf', 'report'))
        ->toMediaCollection('attachments');

    $engagement = Engagement::factory()->email()->forStudent()->for($engagementBatch)->create();

    get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment]))
        ->assertRedirect("https://s3.test/{$attachment->getPathRelativeToRoot()}");
});

it('does not download a file that is not one of the engagement attachments', function () use ($createEngagementWithAttachment): void {
    EmailAttachmentsFeature::activate();

    Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path): string => "https://s3.test/{$path}");

    asSuperAdmin();

    [$engagement] = $createEngagementWithAttachment();
    [, $otherAttachment] = $createEngagementWithAttachment();

    $inlineImage = $engagement->addMedia(UploadedFile::fake()->image('inline.png'))->toMediaCollection('body');

    get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $otherAttachment]))
        ->assertNotFound();

    get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $inlineImage]))
        ->assertNotFound();
});

it('does not download attachments while the feature is inactive', function () use ($createEngagementWithAttachment): void {
    EmailAttachmentsFeature::deactivate();

    Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path): string => "https://s3.test/{$path}");

    asSuperAdmin();

    [$engagement, $attachment] = $createEngagementWithAttachment();

    get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment]))
        ->assertNotFound();
});

describe('authorization', function () use ($createEngagementWithAttachment): void {
    beforeEach(function (): void {
        EmailAttachmentsFeature::activate();

        Storage::disk('s3')->buildTemporaryUrlsUsing(fn (string $path): string => "https://s3.test/{$path}");
    });

    it('denies the download without the engagement view permission', function () use ($createEngagementWithAttachment): void {
        [$engagement, $attachment] = $createEngagementWithAttachment();

        actingAs(user(
            licenses: $engagement->recipient::getLicenseType(),
            permissions: ['engagement.view-any'],
        ));

        get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment]))
            ->assertForbidden();
    });

    it('allows the download with the engagement view permission', function () use ($createEngagementWithAttachment): void {
        [$engagement, $attachment] = $createEngagementWithAttachment();

        actingAs(user(
            licenses: $engagement->recipient::getLicenseType(),
            permissions: ['engagement.view-any', 'engagement.*.view'],
        ));

        get(route('engagement-attachment-download', ['engagement' => $engagement, 'media' => $attachment]))
            ->assertRedirect();
    });
});
