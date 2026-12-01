<?php

namespace AdvisingApp\Organization\Filament\Exports;

use AdvisingApp\Organization\Models\Organization;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Collection;

class OrganizationExporter extends Exporter
{
    protected static ?string $model = Organization::class;

    /**
     * @return array<ExportFormat>
     */
    public function getFormats(): array
    {
        // The importer only accepts CSV, so exports must be re-importable.
        return [
            ExportFormat::Csv,
        ];
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')
                ->label('Name'),
            ExportColumn::make('email')
                ->label('Email'),
            ExportColumn::make('phone_number')
                ->label('Phone Number'),
            ExportColumn::make('website')
                ->label('Website'),
            ExportColumn::make('industry.name')
                ->label('Industry'),
            ExportColumn::make('type.name')
                ->label('Type'),
            ExportColumn::make('description')
                ->label('Description'),
            ExportColumn::make('number_of_employees')
                ->label('Number of Employees'),
            ExportColumn::make('address')
                ->label('Address'),
            ExportColumn::make('city')
                ->label('City'),
            ExportColumn::make('state')
                ->label('State'),
            ExportColumn::make('postalcode')
                ->label('Postal Code'),
            ExportColumn::make('country')
                ->label('Country'),
            ExportColumn::make('linkedin_url')
                ->label('LinkedIn URL'),
            ExportColumn::make('facebook_url')
                ->label('Facebook URL'),
            ExportColumn::make('twitter_url')
                ->label('Twitter URL'),
        ];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your organization export has completed and ' . number_format($export->successful_rows) . ' ' . str('row')->plural($export->successful_rows) . ' exported.';

        if ($failedRowsCount = $export->getFailedRowsCount()) {
            $body .= ' ' . number_format($failedRowsCount) . ' ' . str('row')->plural($failedRowsCount) . ' failed to export.';
        }

        return $body;
    }
}
