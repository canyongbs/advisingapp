<?php

namespace AdvisingApp\Organization\Filament\Resources\OrganizationIndustries;

use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\CreateOrganizationIndustry;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\EditOrganizationIndustry;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\ListOrganizationIndustries;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Pages\ViewOrganizationIndustry;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Schemas\OrganizationIndustryForm;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Schemas\OrganizationIndustryInfolist;
use AdvisingApp\Organization\Filament\Resources\OrganizationIndustries\Tables\OrganizationIndustriesTable;
use AdvisingApp\Organization\Models\OrganizationIndustry;
use App\Features\OrganizationFeature;
use App\Filament\Clusters\ConstituentManagement;
use App\Filament\Clusters\ConstituentManagementNavigationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use UnitEnum;

/**
 * @extends Resource<OrganizationIndustry>
 */
class OrganizationIndustryResource extends Resource
{
    protected static ?string $model = OrganizationIndustry::class;

    protected static ?string $navigationLabel = 'Organization Industries';

    protected static ?int $navigationSort = 120;

    protected static ?string $cluster = ConstituentManagement::class;

    protected static string | UnitEnum | null $navigationGroup = ConstituentManagementNavigationGroup::Prospects;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return OrganizationFeature::active() && parent::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return OrganizationIndustryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrganizationIndustryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrganizationIndustriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrganizationIndustries::route('/'),
            'create' => CreateOrganizationIndustry::route('/create'),
            'view' => ViewOrganizationIndustry::route('/{record}'),
            'edit' => EditOrganizationIndustry::route('/{record}/edit'),
        ];
    }
}
