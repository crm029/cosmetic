<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
 ->withCommands()
 ->withMiddleware(function (Middleware $middleware): void {
  $middleware->append(App\Http\Middleware\SecurityHeaders::class);
  $middleware->validateCsrfTokens(except: ['integrations/bale/webhook/*']);
  $middleware->alias(['admin'=>App\Http\Middleware\EnsureAdmin::class,'superadmin'=>App\Http\Middleware\EnsureSuperAdmin::class,'customer'=>App\Http\Middleware\EnsureCustomer::class,'permission'=>App\Http\Middleware\EnsurePermission::class]);
  $middleware->redirectGuestsTo(fn()=>route('admin.login'));
 })
 ->withExceptions(function (Exceptions $exceptions): void {})
 ->create();