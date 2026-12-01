<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationTypes;

use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\CreateOrganizationType;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\EditOrganizationType;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\ListOrganizationTypes;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Pages\ViewOrganizationType;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Schemas\OrganizationTypeForm;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Schemas\OrganizationTypeInfolist;
use AdvisingApp\Organization\Filament\Resources\OrganizationTypes\Tables\OrganizationTypesTable;
use AdvisingApp\Organization\Models\OrganizationType;
use App\Features\OrganizationFeature;
use App\Filament\Clusters\ConstituentManagement;
use App\Filament\Clusters\ConstituentManagementNavigationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * @extends Resource<OrganizationType>
 */
class OrganizationTypeResource extends Resource
{
    protected static ?string $model = OrganizationType::class;

    protected static ?string $navigationLabel = 'Organization Types';

    protected static ?int $navigationSort = 110;

    protected static ?string $cluster = ConstituentManagement::class;

    protected static string | UnitEnum | null $navigationGroup = ConstituentManagementNavigationGroup::Prospects;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return OrganizationFeature::active() && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return OrganizationTypeForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrganizationTypeInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrganizationTypesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganizationTypes::route('/'),
            'create' => CreateOrganizationType::route('/create'),
            'view' => ViewOrganizationType::route('/{record}'),
            'edit' => EditOrganizationType::route('/{record}/edit'),
        ];
    }
}
