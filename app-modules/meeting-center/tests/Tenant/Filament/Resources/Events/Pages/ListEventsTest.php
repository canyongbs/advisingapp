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

use AdvisingApp\Authorization\Enums\LicenseType;
use AdvisingApp\MeetingCenter\Enums\EmailAutoReplyDeliveryPreference;
use AdvisingApp\MeetingCenter\Filament\Resources\Events\EventResource;
use AdvisingApp\MeetingCenter\Filament\Resources\Events\Pages\ListEvents;
use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\MeetingCenter\Models\EventAttendee;
use AdvisingApp\MeetingCenter\Models\EventRegistrationForm;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormSubmission;
use App\Models\User;
use App\Settings\LicenseSettings;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Tests\asSuperAdmin;
use function Tests\referencedFieldIds;

$listEventsTestUser = function (): User {
    $settings = app(LicenseSettings::class);
    $settings->data->addons->eventManagement = true;
    $settings->save();

    return User::factory()->licensed(LicenseType::cases())->create();
};

it('the duplicate action is gated by the create permission', function () use ($listEventsTestUser): void {
    $user = $listEventsTestUser();
    $user->givePermissionTo('event.view-any');

    actingAs($user);

    $event = Event::factory()->create(['starts_at' => now()->addWeek()]);

    Livewire::test(ListEvents::class)
        ->removeTableFilter('pastEvents')
        ->assertTableActionHidden('Duplicate', $event);

    $user->givePermissionTo('event.create');

    Livewire::test(ListEvents::class)
        ->removeTableFilter('pastEvents')
        ->assertTableActionVisible('Duplicate', $event);
});

it('only opens the duplicated event when the user can access it', function (array $permissions, ?string $tab) use ($listEventsTestUser): void {
    $user = $listEventsTestUser();
    $user->givePermissionTo('event.view-any', 'event.create', ...$permissions);

    actingAs($user);

    $event = Event::factory()->create(['starts_at' => now()->addWeek()]);

    $component = Livewire::test(ListEvents::class)
        ->callAction(TestAction::make('Duplicate')->table($event))
        ->assertHasNoFormErrors();

    $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();

    match ($tab) {
        null => $component->assertNoRedirect(),
        '' => $component->assertRedirect(EventResource::getUrl('view', ['record' => $duplicatedEvent])),
        default => $component->assertRedirect(EventResource::getUrl('view', ['record' => $duplicatedEvent, 'tab' => $tab])),
    };
})->with([
    'without view or update permissions' => [[], null],
    'with the view permission' => [['event.*.view'], ''],
    'with the update permission' => [['event.*.update'], 'details'],
]);

it('can duplicate a event its registration form its steps and its fields', function (): void {
    asSuperAdmin();

    // Given that we have an event
    $event = Event::factory()->create();

    expect(Event::count())->toBe(1);
    expect(EventRegistrationForm::count())->toBe(1);

    // And we duplicate it
    Livewire::test(ListEvents::class)
        ->assertStatus(200)
        ->removeTableFilter('pastEvents')
        ->callTableAction('Duplicate', $event);

    // The event, registration form, along with all of its content, should be duplicated
    expect(Event::count())->toBe(2);
    expect(EventRegistrationForm::count())->toBe(2);

    $duplicatedEvent = Event::where('id', '<>', $event->id)->first();

    expect($duplicatedEvent->title)->toBe("Copy - {$event->title}");
    expect($duplicatedEvent->eventRegistrationForm->fields->count())->toBe($event->eventRegistrationForm->fields->count());
    expect($duplicatedEvent->eventRegistrationForm->steps->count())->toBe($event->eventRegistrationForm->steps->count());
});

it('does not allow duplicating an event to a title matching another non-deleted event case-insensitively', function (): void {
    asSuperAdmin();

    Event::factory()->create(['title' => 'Existing Event']);
    $event = Event::factory()->create(['title' => 'Some Event']);

    Livewire::test(ListEvents::class)
        ->assertStatus(200)
        ->removeTableFilter('pastEvents')
        ->callTableAction('Duplicate', $event, data: ['title' => 'existing event'])
        ->assertHasTableActionErrors(['title' => 'unique']);
});

it('allows duplicating an event to a title freed up by a soft-deleted event', function (): void {
    asSuperAdmin();

    $deletedEvent = Event::factory()->create(['title' => 'Reusable Title']);
    $deletedEvent->delete();

    $event = Event::factory()->create(['title' => 'Some Event']);

    Livewire::test(ListEvents::class)
        ->assertStatus(200)
        ->removeTableFilter('pastEvents')
        ->callTableAction('Duplicate', $event, data: ['title' => 'reusable title'])
        ->assertHasNoTableActionErrors();

    expect(Event::query()->where('title', 'reusable title')->exists())->toBeTrue();
});

it('will not duplicate event registration form submissions if they exist', function (): void {
    asSuperAdmin();

    // Given that we have an event with registration form submissions
    $event = Event::factory()->create();

    $submissionCount = $event->eventRegistrationForm->submissions()->count();

    // And we duplicate it
    Livewire::test(ListEvents::class)
        ->assertStatus(200)
        ->removeTableFilter('pastEvents')
        ->callTableAction('Duplicate', $event);

    // The event registration form submissions should not be duplicated
    expect(EventRegistrationFormSubmission::count())->toBe($submissionCount);

    $duplicatedEvent = Event::where('id', '<>', $event->id)->first();

    expect($duplicatedEvent->eventRegistrationForm->submissions()->count())->toBe(0);
});

it('gives a duplicated event registration form its own version tree rather than sharing the original', function (): void {
    asSuperAdmin();

    $event = Event::factory()->create();

    Livewire::test(ListEvents::class)
        ->assertStatus(200)
        ->removeTableFilter('pastEvents')
        ->callTableAction('Duplicate', $event);

    $duplicatedForm = Event::where('id', '<>', $event->id)->first()->eventRegistrationForm;

    // The duplicated form must root to itself, not the original event's version tree.
    expect($duplicatedForm->root_id)->toBe($duplicatedForm->id);
    expect($duplicatedForm->root_id)->not->toBe($event->eventRegistrationForm->root_id);
    expect($duplicatedForm->archived_at)->toBeNull();
});

it('archive bulk action archives all selected events', function (): void {
    asSuperAdmin();

    $eventWithAttendees = Event::factory()->create(['starts_at' => now()->addWeek()]);
    EventAttendee::factory()->create(['event_id' => $eventWithAttendees->id]);

    $eventWithoutAttendees = Event::factory()->create(['starts_at' => now()->addWeek()]);
    $eventWithoutAttendees->attendees()->delete();

    $records = collect([$eventWithAttendees, $eventWithoutAttendees]);

    Livewire::test(ListEvents::class)
        ->removeTableFilter('pastEvents')
        ->selectTableRecords($records->pluck('id')->all())
        ->callAction(TestAction::make('archive')->table()->bulk())
        ->assertNotified();

    expect($eventWithAttendees->fresh()->archived_at)->not->toBeNull();
    expect($eventWithoutAttendees->fresh()->archived_at)->not->toBeNull();
});

describe('duplication', function (): void {
    beforeEach(function (): void {
        asSuperAdmin();
    });

    it('leaves the original registration form steps fields submissions and attendees untouched', function (): void {
        $event = Event::factory()->create();
        $originalForm = $event->eventRegistrationForm;

        $originalFieldIds = $originalForm->fields()->pluck('id')->all();
        $originalStepIds = $originalForm->steps()->pluck('id')->all();
        $originalSubmissionIds = $originalForm->submissions()->pluck('id')->all();
        $originalAttendeeCount = $event->attendees()->count();

        expect($originalSubmissionIds)->not->toBeEmpty();

        Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->callAction(TestAction::make('Duplicate')->table($event))
            ->assertHasNoFormErrors();

        $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();
        $duplicatedForm = $duplicatedEvent->eventRegistrationForm;

        expect($originalForm->fields()->pluck('id')->all())->toEqualCanonicalizing($originalFieldIds)
            ->and($originalForm->steps()->pluck('id')->all())->toEqualCanonicalizing($originalStepIds)
            ->and($originalForm->submissions()->pluck('id')->all())->toEqualCanonicalizing($originalSubmissionIds)
            ->and($event->attendees()->count())->toBe($originalAttendeeCount)
            ->and($duplicatedForm->fields()->count())->toBe(count($originalFieldIds))
            ->and($duplicatedForm->fields()->whereIn('id', $originalFieldIds)->exists())->toBeFalse()
            ->and($duplicatedForm->steps()->count())->toBe(count($originalStepIds))
            ->and($duplicatedForm->submissions()->count())->toBe(0)
            ->and($duplicatedEvent->attendees()->count())->toBe(0);
    });

    it('points the duplicated registration form content at its own fields', function (): void {
        $event = Event::factory()->create();

        Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->callAction(TestAction::make('Duplicate')->table($event))
            ->assertHasNoFormErrors();

        $duplicatedForm = Event::query()->whereKeyNot($event->getKey())->firstOrFail()->eventRegistrationForm;

        $duplicatedFieldIds = collect([$duplicatedForm->content, ...$duplicatedForm->steps()->pluck('content')])
            ->flatMap(referencedFieldIds(...))
            ->all();

        expect($duplicatedFieldIds)
            ->not->toBeEmpty()
            ->toEqualCanonicalizing($duplicatedForm->fields()->pluck('id')->all());
    });

    it('copies the description images and hero image to the duplicated event', function (): void {
        Storage::fake('s3-public');

        $event = Event::factory()->create();

        $descriptionImage = $event->addMedia(UploadedFile::fake()->image('description.png'))->toMediaCollection('description', 's3-public');
        $event->update(['description' => ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => $descriptionImage->uuid]]]]]);

        $heroImage = $event->addMedia(UploadedFile::fake()->image('hero.png'))->toMediaCollection('hero_image');

        Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->callAction(TestAction::make('Duplicate')->table($event))
            ->assertHasNoFormErrors();

        $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();

        $duplicatedDescriptionImage = $duplicatedEvent->getFirstMedia('description');
        $duplicatedHeroImage = $duplicatedEvent->getFirstMedia('hero_image');

        expect($duplicatedDescriptionImage)->not->toBeNull()
            ->and($duplicatedDescriptionImage->uuid)->not->toBe($descriptionImage->uuid)
            ->and(json_encode($duplicatedEvent->description))->toContain($duplicatedDescriptionImage->uuid)->not->toContain($descriptionImage->uuid)
            ->and($duplicatedHeroImage)->not->toBeNull()
            ->and($duplicatedHeroImage->uuid)->not->toBe($heroImage->uuid)
            ->and($event->refresh()->getMedia('description')->pluck('uuid')->all())->toBe([$descriptionImage->uuid])
            ->and(json_encode($event->description))->toContain($descriptionImage->uuid)
            ->and($event->getMedia('hero_image')->pluck('uuid')->all())->toBe([$heroImage->uuid]);

        Storage::disk('s3-public')->assertExists($duplicatedDescriptionImage->getPathRelativeToRoot());
        Storage::disk('s3-public')->assertExists($duplicatedHeroImage->getPathRelativeToRoot());
    });

    it('copies the email auto reply to the duplicated event', function (): void {
        $event = Event::factory()->create();

        $subject = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Thanks for registering']]]]];
        $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'We look forward to seeing you.']]]]];

        $emailAutoReply = $event->eventRegistrationForm->emailAutoReply()->firstOrFail();
        $emailAutoReply->update([
            'is_enabled' => true,
            'delivery_preference' => EmailAutoReplyDeliveryPreference::WhenInvited,
            'subject' => $subject,
            'body' => $body,
        ]);

        Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->callAction(TestAction::make('Duplicate')->table($event))
            ->assertHasNoFormErrors();

        $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();
        $duplicatedEmailAutoReply = $duplicatedEvent->eventRegistrationForm->emailAutoReply()->firstOrFail();

        expect($duplicatedEvent->eventRegistrationForm->emailAutoReply()->count())->toBe(1)
            ->and($duplicatedEmailAutoReply->getKey())->not->toBe($emailAutoReply->getKey())
            ->and($duplicatedEmailAutoReply->is_enabled)->toBeTrue()
            ->and($duplicatedEmailAutoReply->delivery_preference)->toBe(EmailAutoReplyDeliveryPreference::WhenInvited)
            ->and($duplicatedEmailAutoReply->subject)->toEqual($subject)
            ->and($duplicatedEmailAutoReply->body)->toEqual($body)
            ->and($emailAutoReply->refresh()->form_id)->toBe($event->eventRegistrationForm->getKey());
    });

    it('copies the email auto reply body images to the duplicated event', function (): void {
        Storage::fake('s3-public');

        $event = Event::factory()->create();

        $emailAutoReply = $event->eventRegistrationForm->emailAutoReply()->firstOrFail();
        $image = $emailAutoReply->addMedia(UploadedFile::fake()->image('logo.png'))->toMediaCollection('body', 's3-public');
        $emailAutoReply->update([
            'body' => ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['id' => $image->uuid]]]],
        ]);

        Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->callAction(TestAction::make('Duplicate')->table($event))
            ->assertHasNoFormErrors();

        $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();
        $duplicatedEmailAutoReply = $duplicatedEvent->eventRegistrationForm->emailAutoReply()->firstOrFail();
        $duplicatedImage = $duplicatedEmailAutoReply->getFirstMedia('body');

        expect($duplicatedImage)->not->toBeNull()
            ->and($duplicatedImage->uuid)->not->toBe($image->uuid)
            ->and(json_encode($duplicatedEmailAutoReply->body))->toContain($duplicatedImage->uuid)->not->toContain($image->uuid)
            ->and($emailAutoReply->refresh()->getMedia('body')->pluck('uuid')->all())->toBe([$image->uuid])
            ->and(json_encode($emailAutoReply->body))->toContain($image->uuid);

        Storage::disk('s3-public')->assertExists($duplicatedImage->getPathRelativeToRoot());
    });

    it('opens the details tab of the duplicated event', function (): void {
        $event = Event::factory()->create();

        $component = Livewire::test(ListEvents::class)
            ->removeTableFilter('pastEvents')
            ->assertActionDoesNotExist(TestAction::make('view')->table($event))
            ->callAction(TestAction::make('Duplicate')->table($event));

        $duplicatedEvent = Event::query()->whereKeyNot($event->getKey())->firstOrFail();

        $component->assertRedirect(EventResource::getUrl('view', ['record' => $duplicatedEvent, 'tab' => 'details']));
    });
});
