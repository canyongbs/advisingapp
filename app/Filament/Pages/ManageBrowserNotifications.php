<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\ProfileSettings;
use CanyonGBS\Common\BrowserNotifications\BrowserNotificationsManager;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

class ManageBrowserNotifications extends Page
{
    protected string $view = 'filament.pages.manage-browser-notifications';

    protected static ?string $cluster = ProfileSettings::class;

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?string $title = 'Notifications';

    protected static ?int $navigationSort = 20;

    public static function getNavigationIcon(): string
    {
        return 'heroicon-o-bell';
    }

    public static function canAccess(): bool
    {
        return app(BrowserNotificationsManager::class)->isAvailable(Auth::user());
    }
}