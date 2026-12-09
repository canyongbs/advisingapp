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

namespace App\Filament\Forms\Components;

use AdvisingApp\Prospect\Models\Prospect;
use AdvisingApp\StudentDataModel\Models\Scopes\WithoutArchivedStudents;
use AdvisingApp\StudentDataModel\Models\Student;
use App\Models\Authenticatable;
use App\Models\Scopes\ExcludeConvertedProspects;
use Closure;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\MorphToSelect\Type;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Concerns\HasLabel;
use Filament\Schemas\Components\Concerns\HasName;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class EducatableSelect extends Component
{
    use HasLabel;
    use HasName;

    protected bool | Closure $isRequired = false;

    protected string $view = 'filament-schemas::components.grid';

    protected bool $isExcludingConvertedProspects = false;

    protected ?Closure $modifyKeySelectUsing = null;

    final public function __construct(string $name)
    {
        $this->name($name);
    }

    public function excludeConvertedProspects(bool $isExcludingConvertedProspects = true): void
    {
        $this->isExcludingConvertedProspects = $isExcludingConvertedProspects;
    }

    public static function make(string $name, bool $isExcludingConvertedProspects = true, ?Closure $modifyKeySelectUsing = null): EducatableSelect | MorphToSelect
    {
        if (auth()->user()->hasLicense([Student::getLicenseType(), Prospect::getLicenseType()])) {
            $morphToSelect = MorphToSelect::make($name)
                ->searchable()
                ->types(fn (?Model $record, MorphToSelect $component): array => [
                    static::getStudentType($component->getRelationship()->getForeignKeyName(), $record),
                    static::getProspectType($component->getRelationship()->getForeignKeyName(), $isExcludingConvertedProspects, $record),
                ]);

            $morphToSelect->modifyKeySelectUsing(function (Select $select, ?Model $record, MorphToSelect $component) use ($modifyKeySelectUsing): Select {
                $relationship = $component->getRelationship();

                $select->rule(static::studentKeyRule($relationship->getForeignKeyName(), $record, $relationship->getMorphType()));

                return $modifyKeySelectUsing
                    ? ($component->evaluate($modifyKeySelectUsing, ['select' => $select]) ?? $select)
                    : $select;
            });

            return $morphToSelect;
        }

        $static = app(static::class, ['name' => $name]);
        $static->configure();

        $static->excludeConvertedProspects($isExcludingConvertedProspects);
        $static->modifyKeySelectUsing = $modifyKeySelectUsing;

        return $static;
    }

    /**
     * @param  ?string  $typeColumnName
     */
    public static function studentKeyRule(?string $keyColumnName, ?Model $record, ?string $typeColumnName = null): Closure
    {
        return fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $keyColumnName, $record, $typeColumnName): void {
            if (filled($typeColumnName) && $get($typeColumnName) !== (new Student())->getMorphClass()) {
                return;
            }

            if (filled($keyColumnName) && $record instanceof Model && (string) $record->{$keyColumnName} === (string) $value) {
                return;
            }

            if (! Student::query()->tap(new WithoutArchivedStudents())->whereKey($value)->exists()) {
                $fail('The selected student is not available.');
            }
        };
    }

    public static function getStudentType(?string $keyColumnName, ?Model $record): Type
    {
        return Type::make(Student::class)
            ->titleAttribute(Student::displayNameKey())
            ->modifyOptionsQueryUsing(function (Builder $query) use ($keyColumnName, $record): void {
                // Filament runs this closure when resolving the label of the selected value as
                // well as when building the options, so an already-selected archived student
                // must stay resolvable or their name disappears from the record they are on.
                $query->where(fn (Builder $query) => $query
                    ->tap(new WithoutArchivedStudents())
                    ->when(
                        filled($keyColumnName) && $record instanceof Model,
                        fn (Builder $query) => $query->orWhere($query->getModel()->getQualifiedKeyName(), $record->{$keyColumnName}),
                    ));
            });
    }

    public static function getProspectType(string $keyColumnName, bool $isExcludingConvertedProspects = true, ?Model $record = null): Type
    {
        $prospectType = Type::make(Prospect::class)
            ->titleAttribute(Prospect::displayNameKey());

        if ($isExcludingConvertedProspects) {
            $prospectType->modifyOptionsQueryUsing(function (Builder $query) use ($keyColumnName, $record): void {
                $query->where(function (Builder $query) use ($keyColumnName, $record): void {
                    $query->tap(new ExcludeConvertedProspects());

                    if ($record) {
                        $query->orWhere('id', $record->{$keyColumnName});
                    }
                });
            });
        }

        return $prospectType;
    }

    public function getChildComponents(?string $key = null): array
    {
        /** @var Authenticatable $user */
        $user = auth()->user();

        $relationship = $this->getRelationship();

        $type = match (true) {
            $user->hasLicense(Student::getLicenseType()) => static::getStudentType(
                $relationship->getForeignKeyName(),
                $this->getRecord()
            ),
            $user->hasLicense(Prospect::getLicenseType()) => static::getProspectType(
                $relationship->getForeignKeyName(),
                $this->isExcludingConvertedProspects,
                $this->getRecord()
            ),
            default => null,
        };

        if (! $type) {
            return [];
        }

        $keySelect = Select::make($relationship->getForeignKeyName())
            ->label($this->getLabel())
            ->options($type->getOptionsUsing)
            ->getSearchResultsUsing($type->getSearchResultsUsing)
            ->getOptionLabelUsing($type->getOptionLabelUsing)
            ->required($this->isRequired())
            ->searchable()
            ->afterStateUpdated(function (): void {
                $this->callAfterStateUpdatedForChildComponent();
            });

        if ($type->getModel() === Student::class) {
            $keySelect->rule(static::studentKeyRule($relationship->getForeignKeyName(), $this->getRecord()));
        }

        if ($this->modifyKeySelectUsing) {
            $keySelect = ($this->modifyKeySelectUsing)($keySelect) ?? $keySelect;
        }

        return [
            Hidden::make($relationship->getMorphType())
                ->dehydrateStateUsing(fn (): string => $type->getAlias()),
            $keySelect,
        ];
    }

    public function required(bool | Closure $condition = true): static
    {
        $this->isRequired = $condition;

        return $this;
    }

    /**
     * @return MorphTo<Model, Model>
     */
    public function getRelationship(): MorphTo
    {
        return $this->getModelInstance()->{$this->getName()}();
    }

    public function isRequired(): bool
    {
        return (bool) $this->evaluate($this->isRequired);
    }

    public function isHidden(): bool
    {
        if (parent::isHidden()) {
            return true;
        }

        if (! $this->isRequired()) {
            return false;
        }

        return ! auth()->user()->hasAnyLicense([Student::getLicenseType(), Prospect::getLicenseType()]);
    }

    public function callAfterStateUpdatedForChildComponent(bool $shouldBubbleToParents = true): static
    {
        return parent::callAfterStateUpdated($shouldBubbleToParents);
    }

    public function callAfterStateUpdated(bool $shouldBubbleToParents = true): static
    {
        if ($shouldBubbleToParents) {
            $this->getContainer()->getParentComponent()?->callAfterStateUpdated();
        }

        return $this;
    }
}
