<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        \App\Http\Middleware\ForceBareDomain::class,
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\KeepEmbedMode::class,
            \App\Http\Middleware\EnsureUserNotSuspended::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class.':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's middleware aliases.
     *
     * Aliases may be used instead of class names to conveniently assign middleware to routes and groups.
     *
     * @var array<string, class-string|string>
     */
    protected $middlewareAliases = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'role' => \App\Http\Middleware\RoleMiddleware::class,
        'permission' => \App\Http\Middleware\CheckPermission::class,
        'sap.ui' => \App\Http\Middleware\EnsureSapUi::class,
        'sap.prefer' => \App\Http\Middleware\PreferSapProducts::class,
        'portal.access' => \App\Http\Middleware\EnsurePortalAccess::class,
        'portal.permission' => \App\Http\Middleware\PortalPermission::class,
        'deny.portal.member' => \App\Http\Middleware\DenyPortalMember::class,
        'token.ability' => \App\Http\Middleware\EnsureTokenAbility::class,
        'log.api' => \App\Http\Middleware\LogApiRequest::class,
        'mobile.user' => \App\Http\Middleware\EnsureMobileUser::class,
        'mobile.permission' => \App\Http\Middleware\MobilePermission::class,
        'mobile.idempotent' => \App\Http\Middleware\MobileIdempotency::class,
        'sap.clients' => \App\Http\Middleware\EnsureSapClientsUi::class,
        'sap.clients.prefer' => \App\Http\Middleware\PreferSapClients::class,
        'sap.deals' => \App\Http\Middleware\EnsureSapDealsUi::class,
        'sap.deals.prefer' => \App\Http\Middleware\PreferSapDeals::class,
        'sap.tasks' => \App\Http\Middleware\EnsureSapTasksUi::class,
        'sap.tasks.prefer' => \App\Http\Middleware\PreferSapTasks::class,
        'sap.payables' => \App\Http\Middleware\EnsureSapPayablesUi::class,
        'sap.payables.prefer' => \App\Http\Middleware\PreferSapPayables::class,
        'sap.payments' => \App\Http\Middleware\EnsureSapPaymentsUi::class,
        'sap.payments.prefer' => \App\Http\Middleware\PreferSapPayments::class,
        'sap.quotes' => \App\Http\Middleware\EnsureSapQuotesUi::class,
        'sap.quotes.prefer' => \App\Http\Middleware\PreferSapQuotes::class,
        'sap.orders' => \App\Http\Middleware\EnsureSapOrdersUi::class,
        'sap.receivables' => \App\Http\Middleware\EnsureSapReceivablesUi::class,
        'sap.orders.prefer' => \App\Http\Middleware\PreferSapOrders::class,
        'sap.leads' => \App\Http\Middleware\EnsureSapLeadsUi::class,
        'sap.funnel' => \App\Http\Middleware\EnsureSapFunnelUi::class,
        'sap.funnel.prefer' => \App\Http\Middleware\PreferSapFunnel::class,
        'sap.audiences' => \App\Http\Middleware\EnsureSapAudiencesUi::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'precognitive' => \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        'signed' => \App\Http\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
    ];
}
