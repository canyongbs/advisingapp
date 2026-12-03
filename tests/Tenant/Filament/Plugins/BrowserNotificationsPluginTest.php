<?php

use App\Models\User;
use CanyonGBS\Common\BrowserNotifications\BrowserNotificationsManager;
use CanyonGBS\Common\BrowserNotifications\Filament\BrowserNotificationsPlugin;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    config()->set('webpush.vapid.subject', 'mailto:test@example.com');
    config()->set('webpush.vapid.public_key', 'test-public-key');
    config()->set('webpush.vapid.private_key', 'test-private-key');
});

it('registers browser notifications on the admin panel', function (): void {
    expect(Filament::getPanel('admin')->getPlugin('browser-notifications'))
        ->toBeInstanceOf(BrowserNotificationsPlugin::class);
});

it('uses the Advising App favicon for desktop notifications', function (): void {
    expect(app(BrowserNotificationsManager::class)->resolveIcon())
        ->toEndWith('/images/default-favicon-251024.png');
});

it('does not show the browser notification prompt', function (): void {
    actingAs(User::factory()->create());

    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    expect(FilamentView::renderHook(PanelsRenderHook::BODY_END)->toHtml())
        ->not->toContain('x-data="browserNotificationsPrompt"');
});
