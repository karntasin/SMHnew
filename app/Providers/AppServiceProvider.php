<?php

namespace App\Providers;

use App\Listeners\ForwardDatabaseNotificationToFshhChat;
use App\Models\Menu;
use App\Models\User;
use App\Models\SettingApp;
use Spatie\Permission\Models\Role;
use App\Observers\GlobalActivityLogger;
use App\Support\HospitalLogo;
use App\Support\TlsCaBundle;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Permission;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        AppDbSafetyServiceProvider::enforce();

        TlsCaBundle::apply();
        if ($ca = TlsCaBundle::path()) {
            Http::globalOptions(['verify' => $ca]);
        }

        if ($appUrl = config('app.url')) {
            if ($this->app->runningInConsole()) {
                URL::forceRootUrl($appUrl);
            } else {
                // Keep the browser host (localhost vs LAN IP) and the real subdirectory
                // from SCRIPT_NAME — do not assume trycloudflare is always the 8081 vhost.
                $configuredPath = \App\Support\PublicHost::requestAppPath(request());
                config(['app.asset_url' => null]);
                $root = rtrim(request()->getSchemeAndHttpHost(), '/').$configuredPath;
                URL::forceRootUrl($root);
            }
        }

        // Force HTTPS in production, behind an HTTPS proxy, or on Cloudflare quick tunnel
        $host = strtolower((string) request()->getHost());
        $tunnelHost = \App\Support\PublicHost::isEphemeralTunnelHost($host);
        $namedHost = strtolower((string) (\App\Support\PublicHost::tunnelHostname() ?? ''));
        $namedTunnelHost = $namedHost !== '' && $host === $namedHost;

        if ($this->app->environment('production')
            || request()->header('X-Forwarded-Proto') === 'https'
            || $tunnelHost
            || $namedTunnelHost) {
            URL::forceScheme('https');
        }

        // LAN ใช้ HTTP — อย่าบังคับ Secure cookie จาก .env (TunnelEnv เคยเขียน true ทำให้ POST ได้ 419)
        if (! $this->app->runningInConsole()) {
            config([
                'session.secure' => request()->isSecure()
                    || request()->header('X-Forwarded-Proto') === 'https'
                    || $tunnelHost
                    || $namedTunnelHost,
            ]);

            // trycloudflare hostname เปลี่ยนทุกครั้งที่เปิดอุโมงค์ — อย่าผูก cookie กับโดเมนเก่า
            if ($tunnelHost) {
                config(['session.domain' => null]);
            }
        }

        Gate::before(function ($user, $ability) {
            if ($user?->hasAnyRole(['admin', 'superUser'])) {
                return true;
            }

            return null;
        });

        User::observe(GlobalActivityLogger::class);
        Role::observe(GlobalActivityLogger::class);
        Permission::observe(GlobalActivityLogger::class);
        Menu::observe(GlobalActivityLogger::class);
        SettingApp::observe(GlobalActivityLogger::class);

        Event::listen(NotificationSent::class, ForwardDatabaseNotificationToFshhChat::class);

        View::composer([
            'dashboard.*-pdf',
            'department-data.*-pdf',
            'drug-usage.*-pdf',
            'env.*-pdf',
            'finance.*-pdf',
            'hosxp.*-pdf',
            'ic.*-pdf',
            'im.*-pdf',
            'mra.*-pdf',
            'quality-indicators.*-pdf',
            'settings.*-pdf',
            'settings.manuals.*-pdf',
            'hrd.certificate',
            'docs.*',
        ], function ($view): void {
            $data = $view->getData();
            if (! array_key_exists('hospitalLogoUri', $data) || empty($data['hospitalLogoUri'])) {
                $view->with('hospitalLogoUri', HospitalLogo::dataUri());
            }
            if (! array_key_exists('hospitalName', $data) || empty($data['hospitalName'])) {
                $view->with('hospitalName', config('department_data.hospital_name', 'โรงพยาบาลค่ายสุรสิงหนาท'));
            }
        });
    }
}
