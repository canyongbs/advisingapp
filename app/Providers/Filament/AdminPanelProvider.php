<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace App\Providers\Filament;

use AdvisingApp\Authorization\Filament\Pages\Auth\EmailFirstLogin;
use AdvisingApp\Theme\Settings\ThemeSettings;
use App\Actions\Filament\PrependNavigationGroupToBreadcrumbs;
use App\Enums\NavigationGroup;
use App\Filament\Clusters\ProfileSettings;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ProductHealth;
use App\Health\Checks\AzureCredentialsExpiringCheck;
use App\Models\HealthCheckResultHistoryItem;
use App\Models\Tenant;
use App\Multitenancy\Http\Middleware\NeedsTenant;
use App\Settings\CollegeBrandingSettings;
use App\Settings\DisplaySettings;
use CanyonGBS\Common\BrowserNotifications\Filament\BrowserNotificationsPlugin;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Actions\ImportAction;
use Filament\Forms\Components\Field;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Infolists\Components\Entry;
use Filament\Navigation\MenuItem;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Asset;
use Filament\Support\Assets\Js;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\Column;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\ViteManifestNotFoundException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Livewire;
use Saade\FilamentFullCalendar\FilamentFullCalendarPlugin;
use ShuvroRoy\FilamentSpatieLaravelHealth\FilamentSpatieLaravelHealthPlugin;
use Spatie\Health\Enums\Status;
use Spatie\Multitenancy\Http\Middleware\EnsureValidTenantSession;

class AdminPanelProvider extends PanelProvider
{
    public function register(): void
    {
        parent::register();

        Field::configureUsing(fn ($field) => $field->translateLabel());
        Entry::configureUsing(fn ($entry) => $entry->translateLabel());
        Column::configureUsing(fn ($column) => $column->translateLabel());
        ExportAction::configureUsing(fn (ExportAction $action): ExportAction => $action->maxRows(100000));
        ImportAction::configureUsing(fn (ImportAction $action): ImportAction => $action->maxRows(100000));
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('/')
            ->login(EmailFirstLogin::class)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->favicon(function () {
                if (! Tenant::checkCurrent()) {
                    return asset('/images/default-favicon-251024.png');
                }

                $themeSettings = app(ThemeSettings::class);
                $favicon = $themeSettings::getSettingsPropertyModel('theme.is_favicon_active')->getFirstMedia('favicon');

                return $themeSettings->is_favicon_active && $favicon ? $favicon->getTemporaryUrl(now()->addMinutes(5)) : asset('/images/default-favicon-251024.png');
            })
            ->assets($this->getAssets())
            ->readOnlyRelationManagersOnResourceViewPagesByDefault(false)
            ->resourceEditPageRedirect('view')
            ->maxContentWidth('full')
            ->breadcrumbs(false)
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\\Filament\\Clusters')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->resources([])
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([])
            ->navigationGroups(NavigationGroup::class)
            ->middleware([
                NeedsTenant::class,
                StartSession::class,
                EnsureValidTenantSession::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->plugins([
                FilamentSpatieLaravelHealthPlugin::make()
                    ->usingPage(ProductHealth::class),
                FilamentFullCalendarPlugin::make()
                    ->timezone(fn () => app(DisplaySettings::class)->getTimezone()),
                BrowserNotificationsPlugin::make()
                    ->prompt(false),
            ])
            ->userMenuItems([
                MenuItem::make()
                    ->label('Profile Settings')
                    ->url(fn (): string => ProfileSettings::getUrl())
                    ->icon('heroicon-s-cog-6-tooth'),
                Action::make('about')
                    ->label('About')
                    ->modalHeading('Advising App® by Canyon GBS')
                    ->modalDescription('Version ' . config('sentry.release'))
                    ->modalContent(fn (): Factory|\Illuminate\Contracts\View\View => view('components.about-modal'))
                    ->modalFooterActions([])
                    ->modalWidth(Width::Small)
                    ->icon('heroicon-s-information-circle'),
                MenuItem::make()
                    ->label('Recent Updates')
                    ->url(function (ThemeSettings $themeSettings): ?string {
                        return $themeSettings->recent_updates_url;
                    })
                    ->icon('heroicon-s-megaphone')
                    ->openUrlInNewTab()
                    ->visible(function (ThemeSettings $themeSettings): bool {
                        return $themeSettings->is_recent_updates_url_enabled && ! empty($themeSettings->recent_updates_url);
                    }),
                MenuItem::make()
                    ->label('Get Support')
                    ->url(function (ThemeSettings $themeSettings): ?string {
                        return $themeSettings->support_url;
                    })
                    ->icon('heroicon-s-lifebuoy')
                    ->openUrlInNewTab()
                    ->visible(function (ThemeSettings $themeSettings): bool {
                        return $themeSettings->is_support_url_enabled && ! empty($themeSettings->support_url);
                    }),
            ])
            ->colors(fn (ThemeSettings $themeSettings): array => Tenant::current()
                ? array_merge(config('default-colors'), $themeSettings->color_overrides)
                : config('default-colors'))
            ->renderHook(
                'panels::head.end',
                fn (ThemeSettings $themeSettings): Factory|\Illuminate\Contracts\View\View|null => (Tenant::current() instanceof Tenant && $themeSettings->url) ? view('filament.layout.theme', ['url' => $themeSettings->url]) : null,
            )
            ->bootUsing(function (Panel $panel): void {
                if (! Tenant::current()) {
                    return;
                }

                $panel->darkMode(app(ThemeSettings::class)->has_dark_mode);
            })
            ->renderHook(
                PanelsRenderHook::TOPBAR_AFTER,
                function (): ?Htmlable {
                    $collegeBrandingSettings = app(CollegeBrandingSettings::class);

                    if (! $collegeBrandingSettings->is_enabled) {
                        return null;
                    }

                    return new HtmlString(Blade::render('<livewire:branding-bar />'));
                },
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_AFTER,
                function (): ?Htmlable {
                    $tenant = Tenant::current();

                    if (! $tenant?->subscription_status?->showsExpirationBanner()) {
                        return null;
                    }

                    return new HtmlString(Blade::render('<livewire:subscription-expired-banner />'));
                },
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_AFTER,
                function (): ?Htmlable {
                    $showBanner = Cache::remember('azure_credentials_expiring', now()->addDay(), function (): bool {
                        $credentialsCheck = HealthCheckResultHistoryItem::where('check_name', app(AzureCredentialsExpiringCheck::class)->getName())
                            ->latest()
                            ->first();

                        if ($credentialsCheck?->status !== Status::warning()->value) {
                            return false;
                        }

                        return true;
                    });

                    return $showBanner ? new HtmlString(Blade::render('<livewire:sso-credentials-expiring-alert />')) : null;
                },
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                function (): ?Htmlable {
                    $page = Livewire::current();

                    assert($page instanceof Page);

                    $breadcrumbs = app(PrependNavigationGroupToBreadcrumbs::class)($page, $page->getBreadcrumbs());

                    if (blank($breadcrumbs)) {
                        return null;
                    }

                    return new HtmlString(Blade::render(
                        '<x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" class="hidden sm:block" />',
                        ['breadcrumbs' => $breadcrumbs],
                    ));
                },
            )
            ->globalSearchResourceOptIn();
    }

    public function boot(): void {}

    /**
     * @return array<Asset>
     */
    protected function getAssets(): array
    {
        try {
            return [
                Js::make('admin', url(Vite::asset('resources/js/admin.js'))),
            ];
        } catch (ViteManifestNotFoundException) {
            // If Vite has not been built yet, do not throw an exception.
            // Vite is not built when linting the application in CI, since
            // Larastan is not actually static and boots the application.
            return [];
        }
    }
}
