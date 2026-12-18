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

namespace AdvisingApp\MeetingCenter\Http\Controllers;

use AdvisingApp\Form\Actions\CreateEngagementFilesFromEducatableUploads;
use AdvisingApp\Form\Actions\GenerateSubmissibleValidation;
use AdvisingApp\Form\Actions\ProcessSubmissionField;
use AdvisingApp\IntegrationGoogleRecaptcha\Settings\GoogleRecaptchaSettings;
use AdvisingApp\MeetingCenter\Actions\GenerateEventRegistrationFormKitSchema;
use AdvisingApp\MeetingCenter\Enums\EventAttendeeStatus;
use AdvisingApp\MeetingCenter\Models\Event;
use AdvisingApp\MeetingCenter\Models\EventAttendee;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormAuthentication;
use AdvisingApp\MeetingCenter\Models\EventRegistrationFormSubmission;
use AdvisingApp\MeetingCenter\Models\Scopes\Requested;
use AdvisingApp\MeetingCenter\Notifications\AuthenticateEventRegistrationFormNotification;
use App\Http\Controllers\Controller;
use App\Rules\ValidAuthenticationCode;
use App\Support\AuthenticationCodeRateLimiter;
use Exception;
use Filament\Support\Colors\Color;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EventRegistrationWidgetController extends Controller
{
    public function assets(Request $request, Event $event): JsonResponse
    {
        // Read the Vite manifest to determine the correct asset paths
        $manifestPath = public_path('storage/widgets/event-registration/.vite/manifest.json');
        /** @var array<string, array{file: string, name: string, src: string, isEntry: bool}> $manifest */
        $manifest = json_decode(File::get($manifestPath), true, 512, JSON_THROW_ON_ERROR);

        $widgetEntry = $manifest['src/widget.js'];

        return response()->json([
            'asset_url' => route('widgets.event-registration.asset'),
            'entry' => route('widgets.event-registration.api.entry', ['event' => $event]),
            'js' => route('widgets.event-registration.asset', ['file' => $widgetEntry['file']]),
        ]);
    }

    public function asset(Request $request, string $file): StreamedResponse
    {
        $path = "widgets/event-registration/{$file}";

        $disk = Storage::disk('public');

        abort_if(! $disk->exists($path), 404, 'File not found.');

        $mimeType = $disk->mimeType($path);

        $stream = $disk->readStream($path);

        abort_if(is_null($stream), 404, 'File not found.');

        return response()->streamDownload(
            function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            $file,
            ['Content-Type' => $mimeType]
        );
    }

    public function view(GenerateEventRegistrationFormKitSchema $generateSchema, Event $event): JsonResponse
    {
        $form = $event->eventRegistrationForm;

        return response()->json(
            [
                'name' => $form->event->title,
                'description' => null, // Description is shown on the landing page, not needed in the registration form widget
                'is_authenticated' => true,
                'authentication_url' => URL::signedRoute(
                    name: 'widgets.event-registration.api.request-authentication',
                    parameters: ['event' => $event],
                ),
                'recaptcha_enabled' => $form->recaptcha_enabled,
                ...($form->recaptcha_enabled ? [
                    'recaptcha_site_key' => app(GoogleRecaptchaSettings::class)->site_key,
                ] : []),
                'schema' => $generateSchema($form),
                'primary_color' => collect(Color::all()[$form->primary_color ?? 'blue'])
                    ->map(Color::convertToRgb(...))
                    ->map(fn (string $value): string => (string) str($value)->after('rgb(')->before(')'))
                    ->all(),
                'rounding' => $form->rounding,
            ],
        );
    }

    public function requestAuthentication(Request $request, AuthenticationCodeRateLimiter $rateLimiter, Event $event): JsonResponse
    {
        $form = $event->eventRegistrationForm;

        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $attendee = EventAttendee::firstOrNew(
            [
                'email' => $data['email'],
                'event_id' => $form->event_id,
            ],
        );

        if ($attendee->exists && $attendee->isArchived()) {
            $attendee->unarchive();
        }

        if (empty($attendee->status)) {
            $attendee->status = EventAttendeeStatus::Pending;
        }

        // TODO: When an EventAttendee is created, we should try and match it to an entity, perhaps in an observer.
        $attendee->save();

        $scope = 'event:' . $form->event_id;

        $rateLimiter->ensureCanRequestCode($attendee, $scope);

        EventRegistrationFormAuthentication::query()
            ->where('event_attendee_id', $attendee->getKey())
            ->where('form_id', $form->getKey())
            ->delete();

        $code = random_int(100000, 999999);

        $authentication = new EventRegistrationFormAuthentication();
        $authentication->author()->associate($attendee);
        $authentication->submissible()->associate($form);
        $authentication->code = Hash::make($code);
        $authentication->save();

        Notification::route('mail', $attendee->email)->notify(new AuthenticateEventRegistrationFormNotification($authentication, $code));

        $rateLimiter->recordCodeRequest($attendee, $scope);

        return response()->json([
            'message' => "We've sent an authentication code to {$attendee->email}.",
            'authentication_url' => URL::signedRoute(
                name: 'widgets.event-registration.api.authenticate',
                parameters: [
                    'event' => $event,
                    'authentication' => $authentication,
                ],
            ),
        ]);
    }

    public function authenticate(Request $request, Event $event, EventRegistrationFormAuthentication $authentication): JsonResponse
    {
        if ($authentication->isExpired()) {
            return response()->json([
                'is_expired' => true,
            ]);
        }

        $request->validate([
            'code' => ['required', 'integer', 'digits:6', new ValidAuthenticationCode($authentication)],
        ]);

        return response()->json([
            'submission_url' => URL::signedRoute(
                name: 'widgets.event-registration.api.submit',
                parameters: [
                    'authentication' => $authentication,
                    'event' => $authentication->submissible->event,
                ],
            ),
            'is_attendance_question_required' => $this->isAttendanceQuestionRequired($authentication->author),
        ]);
    }

    public function store(
        Request $request,
        GenerateSubmissibleValidation $generateValidation,
        ProcessSubmissionField $processSubmissionField,
        CreateEngagementFilesFromEducatableUploads $createEngagementFilesFromEducatableUploads,
        Event $event,
    ): JsonResponse {
        try {
            DB::beginTransaction();

            $form = $event->eventRegistrationForm;

            $authentication = $request->query('authentication');

            if (filled($authentication)) {
                $authentication = EventRegistrationFormAuthentication::findOrFail($authentication);
            }

            /** @var ?EventRegistrationFormAuthentication $authentication */
            if (
                ($authentication?->isExpired() ?? true)
            ) {
                abort(Response::HTTP_UNAUTHORIZED);
            }

            $isAttendanceQuestionRequired = $this->isAttendanceQuestionRequired($authentication->author);

            $attending = $isAttendanceQuestionRequired ? $request->get('attending') : 'yes';

            $validator = Validator::make(
                $request->all(),
                [
                    ...$isAttendanceQuestionRequired ? ['attending' => ['required', 'in:yes,no']] : [],
                    ...$attending === 'yes' ? $generateValidation($form) : [],
                ]
            );

            if ($validator->fails()) {
                return response()->json(
                    [
                        'errors' => (object) $validator->errors(),
                    ],
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }

            /** @var ?EventRegistrationFormSubmission $submission */
            $submission = $form->submissions()
                ->tap(new Requested())
                ->where('event_attendee_id', $authentication->author->getKey())
                ->first();

            $submission ??= $form->submissions()->make();

            $submission->author()->associate($authentication->author);

            $authentication->delete();

            $submission->submitted_at = now();

            $submission->attendee_status = $attending === 'yes' ? EventAttendeeStatus::Attending : EventAttendeeStatus::NotAttending;

            $submission->save();

            $authentication->author->update(['status' => $attending === 'yes' ? EventAttendeeStatus::Attending : EventAttendeeStatus::NotAttending]);

            $data = $validator->validated();

            if ($attending === 'yes') {
                unset($data['recaptcha-token'], $data['attending']);

                if ($form->is_wizard) {
                    foreach ($form->steps as $step) {
                        if (! array_key_exists($step->label, $data)) {
                            continue;
                        }

                        $stepFields = $step->fields()->pluck('type', 'id')->all();

                        foreach ($data[$step->label] ?? [] as $fieldId => $response) {
                            $processSubmissionField(
                                $submission,
                                $fieldId,
                                $response,
                                $stepFields,
                            );
                        }
                    }
                } else {
                    $formFields = $form->fields()->pluck('type', 'id')->all();

                    foreach ($data as $fieldId => $response) {
                        $processSubmissionField(
                            $submission,
                            $fieldId,
                            $response,
                            $formFields,
                        );
                    }
                }

                $createEngagementFilesFromEducatableUploads($submission);

                $submission->save();
            }

            DB::commit();
        } catch (Exception $exception) {
            // TODO: Tag and report this exception. Send the tag to the frontend as a reference.

            DB::rollBack();

            throw $exception;
        }

        return response()->json(
            [
                'message' => 'Event registration submitted successfully.',
            ]
        );
    }

    /**
     * Only attendees registering for the first time through the public link skip the attendance
     * question and are registered as attending. Anyone who was invited, or has already responded,
     * is asked, so they can still decline or change their answer.
     */
    private function isAttendanceQuestionRequired(EventAttendee $attendee): bool
    {
        return ($attendee->status !== EventAttendeeStatus::Pending) || $attendee->hasPendingInvitation();
    }
}
