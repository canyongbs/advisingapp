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

namespace AdvisingApp\Form\Providers;

use AdvisingApp\Form\Events\FormSubmissionCreated;
use AdvisingApp\Form\FormPlugin;
use AdvisingApp\Form\Listeners\ClearAuthorFormSubmissionCountCache;
use AdvisingApp\Form\Listeners\ClearFormFormSubmissionCountCache;
use AdvisingApp\Form\Listeners\NotifySubscribersOfFormSubmission;
use AdvisingApp\Form\Listeners\SendFormSubmissionAutoReplyEmailToSubmitter;
use AdvisingApp\Form\Listeners\TriggerFormSubmissionWorkflows;
use AdvisingApp\Form\Models\Form;
use AdvisingApp\Form\Models\FormEmailAutoReply;
use AdvisingApp\Form\Models\FormField;
use AdvisingApp\Form\Models\FormFieldSubmission;
use AdvisingApp\Form\Models\FormSubmission;
use AdvisingApp\Workflow\Models\Workflow;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class FormServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() !== 'admin') {
                return;
            }

            $panel->plugin(new FormPlugin());
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'form' => Form::class,
            'form_field' => FormField::class,
            'form_submission' => FormSubmission::class,
            'form_email_auto_reply' => FormEmailAutoReply::class,
            'form_field_submission' => FormFieldSubmission::class,
        ]);

        $this->registerEvents();

        // Filament checks the inverse of the nested workflow resource's relationship, so workflows need a `form` relationship.
        Workflow::resolveRelationUsing(
            'form',
            fn (Workflow $workflow): BelongsToMany => $workflow
                ->belongsToMany(Form::class, 'workflow_triggers', 'id', 'related_id', 'workflow_trigger_id', 'id')
                ->wherePivot('related_type', (new Form())->getMorphClass()),
        );

        $this->loadRoutesFrom(__DIR__ . '/../../routes/widgets.php');
    }

    public function registerEvents(): void
    {
        Event::listen(
            events: FormSubmissionCreated::class,
            listener: NotifySubscribersOfFormSubmission::class,
        );

        Event::listen(
            events: FormSubmissionCreated::class,
            listener: SendFormSubmissionAutoReplyEmailToSubmitter::class,
        );

        Event::listen(
            events: FormSubmissionCreated::class,
            listener: ClearAuthorFormSubmissionCountCache::class,
        );

        Event::listen(
            events: FormSubmissionCreated::class,
            listener: ClearFormFormSubmissionCountCache::class,
        );

        Event::listen(
            events: FormSubmissionCreated::class,
            listener: TriggerFormSubmissionWorkflows::class,
        );
    }
}
