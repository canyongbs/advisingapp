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

namespace AdvisingApp\Application\Providers;

use AdvisingApp\Application\ApplicationPlugin;
use AdvisingApp\Application\Events\ApplicationSubmissionCreated;
use AdvisingApp\Application\Events\ApplicationSubmissionStateEntered;
use AdvisingApp\Application\Events\ApplicationSubmissionStateExited;
use AdvisingApp\Application\Filament\Forms\ApplicationWorkflowForm;
use AdvisingApp\Application\Listeners\ClearApplicationSubmissionCountCache;
use AdvisingApp\Application\Listeners\NotifySubscribersOfApplicationSubmission;
use AdvisingApp\Application\Listeners\SendApplicationSubmissionAutoReplyEmailToSubmitter;
use AdvisingApp\Application\Listeners\TriggerApplicationSubmissionStageWorkflows;
use AdvisingApp\Application\Models\Application;
use AdvisingApp\Application\Models\ApplicationAuthentication;
use AdvisingApp\Application\Models\ApplicationEmailAutoReply;
use AdvisingApp\Application\Models\ApplicationField;
use AdvisingApp\Application\Models\ApplicationFieldSubmission;
use AdvisingApp\Application\Models\ApplicationStep;
use AdvisingApp\Application\Models\ApplicationSubmission;
use AdvisingApp\Application\Models\ApplicationSubmissionState;
use AdvisingApp\Workflow\Filament\Forms\WorkflowTypeFormRegistry;
use AdvisingApp\Workflow\Models\Workflow;
use Filament\Panel;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class ApplicationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Panel::configureUsing(function (Panel $panel): void {
            if ($panel->getId() !== 'admin') {
                return;
            }

            $panel->plugin(new ApplicationPlugin());
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'application' => Application::class,
            'application_field' => ApplicationField::class,
            'application_submission' => ApplicationSubmission::class,
            'application_email_auto_reply' => ApplicationEmailAutoReply::class,
            'application_step' => ApplicationStep::class,
            'application_authentication' => ApplicationAuthentication::class,
            'application_submission_state' => ApplicationSubmissionState::class,
            'application_field_submission' => ApplicationFieldSubmission::class,
        ]);

        $this->registerEvents();

        // Filament checks the inverse of the nested workflow resource's relationship, so workflows need an `application` relationship.
        Workflow::resolveRelationUsing(
            'application',
            fn (Workflow $workflow): BelongsToMany => $workflow
                ->belongsToMany(Application::class, 'workflow_triggers', 'id', 'related_id', 'workflow_trigger_id', 'id')
                ->wherePivot('related_type', (new Application())->getMorphClass()),
        );

        $this->app->make(WorkflowTypeFormRegistry::class)
            ->register(ApplicationWorkflowForm::class);

        $this->loadRoutesFrom(__DIR__ . '/../../routes/widgets.php');
    }

    public function registerEvents(): void
    {
        Event::listen(
            events: ApplicationSubmissionCreated::class,
            listener: NotifySubscribersOfApplicationSubmission::class
        );

        Event::listen(
            events: ApplicationSubmissionCreated::class,
            listener: SendApplicationSubmissionAutoReplyEmailToSubmitter::class
        );

        Event::listen(
            events: ApplicationSubmissionCreated::class,
            listener: ClearApplicationSubmissionCountCache::class
        );

        Event::listen(
            events: ApplicationSubmissionStateEntered::class,
            listener: [TriggerApplicationSubmissionStageWorkflows::class, 'handleEntered']
        );

        Event::listen(
            events: ApplicationSubmissionStateExited::class,
            listener: [TriggerApplicationSubmissionStageWorkflows::class, 'handleExited']
        );
    }
}
