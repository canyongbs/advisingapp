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

namespace AdvisingApp\BasicNeeds\Filament\Actions;

use AdvisingApp\Engagement\Actions\CreateEngagement;
use AdvisingApp\Engagement\DataTransferObjects\EngagementCreationData;
use AdvisingApp\Engagement\Models\Engagement;
use AdvisingApp\Notification\Enums\NotificationChannel;
use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\Prospect\Models\ProspectEmailAddress;
use AdvisingApp\StockMedia\Filament\Forms\RichContentPlugins\InsertImagePlugin;
use AdvisingApp\StudentDataModel\Models\Scopes\WithoutArchivedStudents;
use AdvisingApp\StudentDataModel\Models\Student;
use AdvisingApp\StudentDataModel\Models\StudentEmailAddress;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\RichEditor\ToolbarButtonGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SendEmailAction
{
    public static function make(string $view): Action
    {
        return Action::make('send_email')
            ->label('Send Email')
            ->icon('heroicon-m-chat-bubble-bottom-center-text')
            ->slideOver()
            ->modalHeading('Send Message')
            ->model(Engagement::class)
            ->authorize(fn () => Auth::user()->can('create', Engagement::class))
            ->steps(fn (): array => self::getSteps($view))
            ->action(fn (array $data, Schema $schema, Page $livewire, Action $action) => self::handleAction($data, $schema, $livewire, $action))
            ->modalSubmitActionLabel('Send')
            ->modalCloseButton(false)
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false);
    }

    public static function getDefaultName(): ?string
    {
        return 'engage';
    }

    /**
     * @return array<Step>
     */
    protected static function getSteps(string $view): array
    {
        return [
            self::getContactInformationStep($view),
            self::getContentStep($view),
            self::getSignatureStep(),
            self::getSendLaterStep(),
        ];
    }

    protected static function getContactInformationStep(string $view): Step
    {
        return Step::make('Recipient Details')
            ->schema([
                Section::make()
                    ->label('Recipient Info')
                    ->schema([
                        ToggleButtons::make('recipient_type')
                            ->label('Recipient Type')
                            ->options([
                                'student' => 'Student',
                                'prospect' => 'Prospect',
                            ])
                            ->inline()
                            ->live()
                            ->afterStateUpdated(fn (Set $set): mixed => $set('recipient_id', null))
                            ->required(),
                        Select::make('recipient_id')
                            ->label('Recipient')
                            ->searchable()
                            ->hidden(fn (Get $get): bool => ! filled($get('recipient_type')))
                            ->options(fn (Get $get): array => self::getRecipientOptions($get))
                            ->getSearchResultsUsing(fn (string $search, Get $get): array => self::getRecipientSearchResults($search, $get))
                            ->getOptionLabelUsing(fn (string $value, Get $get): string => self::getRecipientOptionLabel($value, $get))
                            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                if (! self::resolveRecipient($get('recipient_type'), $value)) {
                                    $fail('The selected recipient is not available.');
                                }
                            })
                            ->afterStateUpdated(function (Get $get, Set $set, Component $livewire) use ($view): void {
                                $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

                                self::updateBodyAndRouteId($get, $set, $record, $view);
                            })
                            ->live()
                            ->required(),
                    ]),

                Grid::make(1)
                    ->schema(fn (Get $get): array => self::getRecipientRouteIdSchema($get))
                    ->hidden(fn (Get $get): bool => ! filled($get('recipient_type'))),
            ]);
    }

    protected static function getContentStep(string $view): Step
    {
        return Step::make('Message Details')
            ->schema(function (Get $get) use ($view): array {
                $educatable = self::resolveRecipient($get('recipient_type'), $get('recipient_id'));

                return [
                    RichEditor::make('subject')
                        ->label('Subject')
                        ->toolbarButtons([])
                        ->json()
                        ->required()
                        ->placeholder('Enter the email subject here...')
                        ->columnSpanFull(),
                    RichEditor::make('body')
                        ->fileAttachmentsDisk('s3-public')
                        ->label('Body')
                        ->toolbarButtons([
                            ['bold', 'italic', 'link'],
                            [ToolbarButtonGroup::make('Heading', ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])->textualButtons(), 'bulletList', 'orderedList', 'horizontalRule'],
                            ['textColor', 'small'],
                            ['attachFiles', 'mergeTags'],
                            ['clearFormatting'],
                            ['undo', 'redo'],
                        ])
                        ->plugins([
                            InsertImagePlugin::make(),
                        ])
                        ->activePanel('mergeTags')
                        ->resizableImages()
                        ->json()
                        ->default(function (Component $livewire) use ($educatable, $view) {
                            $record = method_exists($livewire, 'getRecord') ? $livewire->getRecord() : null;

                            return view($view, [
                                'recipient' => $educatable,
                                'record' => $record,
                            ])->render();
                        })
                        ->required()
                        ->columnSpanFull(),
                ];
            });
    }

    protected static function getSignatureStep(): Step
    {
        return Step::make('Email Signature')
            ->schema([
                Toggle::make('is_signature_enabled')
                    ->label('Include Signature')
                    ->helperText('You may configure your email signature in Profile Settings by selecting your avatar in the upper right portion of the screen.')
                    ->live(),
                RichEditor::make('signature')
                    ->toolbarButtons([['bold', 'italic', 'strike', 'underline', 'small', 'textColor', 'link', 'attachFiles']])
                    ->plugins([
                        InsertImagePlugin::make(),
                    ])
                    ->extraInputAttributes(['style' => 'min-height: 12rem;'])
                    ->json()
                    ->required(fn (Get $get): mixed => $get('is_signature_enabled'))
                    ->fileAttachmentsDisk('s3-public')
                    ->visible(fn (Get $get): mixed => $get('is_signature_enabled'))
                    ->default(Auth::user()->signature)
                    ->saveRelationshipsUsing(null),
            ])
            ->visible(Auth::user()->is_signature_enabled);
    }

    protected static function getSendLaterStep(): Step
    {
        return Step::make('Delivery Details')
            ->schema([
                Toggle::make('send_later')
                    ->reactive()
                    ->helperText('By default, this message will send as soon as it is created unless you schedule it to send later.'),
                DateTimePicker::make('scheduled_at')
                    ->required()
                    ->visible(fn (Get $get): mixed => $get('send_later')),
            ]);
    }

    /**
     * @param array<mixed, mixed> $data
     */
    protected static function handleAction(array $data, Schema $schema, Page $livewire, Action $action): void
    {
        $recipient = self::resolveRecipient($data['recipient_type'], $data['recipient_id']);

        if (! $recipient) {
            Notification::make()
                ->title('The selected recipient is not available.')
                ->danger()
                ->send();

            $action->halt();

            return;
        }

        $data['subject'] ??= ['type' => 'doc', 'content' => []];
        $data['subject']['content'] = [
            ...($data['subject']['content'] ?? []),
        ];
        $data['body'] ??= ['type' => 'doc', 'content' => []];
        $data['body']['content'] = [
            ...($data['body']['content'] ?? []),
            ...($data['signature']['content'] ?? []),
        ];

        $channel = NotificationChannel::parse(NotificationChannel::Email->value);

        $recipientRoute = $recipient->emailAddresses()->find($data['recipient_route_id'] ?? null)?->address;

        app(CreateEngagement::class)->execute(new EngagementCreationData(
            user: auth()->user(),
            recipient: $recipient,
            channel: $channel,
            subject: $data['subject'] ?? null,
            body: $data['body'] ?? null,
            scheduledAt: ($data['send_later'] ?? false) ? Carbon::parse($data['scheduled_at'] ?? null) : null,
            recipientRoute: $recipientRoute,
            schema: $schema,
        ));

        $livewire->dispatch('engagement-sent');
    }

    protected static function resolveRecipient(?string $type, ?string $id): Student|Prospect|null
    {
        return match ($type) {
            'student' => Student::query()->tap(new WithoutArchivedStudents())->find($id),
            'prospect' => Prospect::query()->find($id),
            default => null,
        };
    }

    /**
     * @return array<string, string>
     */
    protected static function getRecipientOptions(Get $get): array
    {
        $recipientType = $get('recipient_type');

        if ($recipientType === 'student') {
            return Student::query()
                ->tap(new WithoutArchivedStudents())
                ->with('primaryEmailAddress')
                ->whereHas('primaryEmailAddress', fn ($query) => $query->whereDoesntHave('bounced'))
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Student $student): array => [$student->sisid => self::formatStudentLabel($student)])
                ->toArray();
        }

        if ($recipientType === 'prospect') {
            return Prospect::query()
                ->with('primaryEmailAddress')
                ->whereHas('primaryEmailAddress', fn ($query) => $query->whereDoesntHave('bounced'))
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Prospect $prospect): array => [$prospect->id => self::formatProspectLabel($prospect)])
                ->toArray();
        }

        return [];
    }

    /**
     * @return array<string, string>
     */
    protected static function getRecipientSearchResults(string $search, Get $get): array
    {
        $recipientType = $get('recipient_type');

        if ($recipientType === 'student') {
            return Student::query()
                ->tap(new WithoutArchivedStudents())
                ->with('primaryEmailAddress')
                ->when($search, function (Builder $query) use ($search): void {
                    // Grouped so the archived and bounced filters apply to every search
                    // branch, rather than binding only to the first one.
                    $query->where(fn (Builder $query) => $query
                        ->where(new Expression('lower(full_name)'), 'like', "%{$search}%")
                        ->orWhere(new Expression('lower(sisid)'), 'like', "%{$search}%")
                        ->orWhereHas('primaryEmailAddress', fn (Builder $query) => $query->where(new Expression('lower(address)'), 'like', "%{$search}%")));
                })
                ->whereHas('primaryEmailAddress', fn ($query) => $query->whereDoesntHave('bounced'))
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Student $student): array => [$student->sisid => self::formatStudentLabel($student)])
                ->toArray();
        }

        if ($recipientType === 'prospect') {
            return Prospect::query()
                ->with('primaryEmailAddress')
                ->when($search, function (Builder $query) use ($search): void {
                    // Grouped so the bounced filter applies to every search branch, rather
                    // than binding only to the first one, matching the student branch above.
                    $query->where(fn (Builder $query) => $query
                        ->where(new Expression('lower(full_name)'), 'like', "%{$search}%")
                        ->orWhereHas('primaryEmailAddress', fn (Builder $query) => $query->where(new Expression('lower(address)'), 'like', "%{$search}%")));
                })
                ->whereHas('primaryEmailAddress', fn ($query) => $query->whereDoesntHave('bounced'))
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Prospect $prospect): array => [$prospect->id => self::formatProspectLabel($prospect)])
                ->toArray();
        }

        return [];
    }

    protected static function getRecipientOptionLabel(string $value, Get $get): string
    {
        $recipientType = $get('recipient_type');

        if ($recipientType === 'student') {
            $student = Student::query()->tap(new WithoutArchivedStudents())->find($value);

            return $student ? self::formatStudentLabel($student) : '';
        }

        if ($recipientType === 'prospect') {
            $prospect = Prospect::query()->find($value);

            return $prospect ? self::formatProspectLabel($prospect) : '';
        }

        return '';
    }

    protected static function formatStudentLabel(Student $student): string
    {
        return "{$student->display_name} (Student) - {$student->primaryEmailAddress?->address} - {$student->sisid}";
    }

    protected static function formatProspectLabel(Prospect $prospect): string
    {
        return "{$prospect->display_name} (Prospect) - {$prospect->primaryEmailAddress?->address}";
    }

    protected static function updateBodyAndRouteId(Get $get, Set $set, mixed $record, string $view): void
    {
        $educatable = self::resolveRecipient($get('recipient_type'), $get('recipient_id'));

        $defaultBody = view($view, [
            'recipient' => $educatable,
            'record' => $record,
        ])->render();

        $set('body', $defaultBody);

        $set('recipient_route_id', $educatable?->primaryEmailAddress?->getKey() ?? $educatable?->emailAddresses()->first()?->getKey());
    }

    /**
     * @return array<mixed>
     */
    protected static function getRecipientRouteIdSchema(Get $get): array
    {
        $educatable = self::resolveRecipient($get('recipient_type'), $get('recipient_id'));

        return [
            Select::make('recipient_route_id')
                ->label('Email address')
                ->options(function () use ($educatable) {
                    return $educatable?->emailAddresses
                        ->mapWithKeys(fn (StudentEmailAddress|ProspectEmailAddress $emailAddress): array => [
                            $emailAddress->getKey() => $emailAddress->address . (filled($emailAddress->type) ? " ({$emailAddress->type})" : ''),
                        ])
                        ->all() ?? [];
                })
                ->disabled(blank($educatable))
                ->required(),
        ];
    }
}
