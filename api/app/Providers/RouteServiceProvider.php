<?php

namespace App\Providers;

use App\Actions\Feedback;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(config('auth.api_por_minuto'))->by($request->user()?->id ?: $request->ip());
        });

        // Login (app, site e painel): 10 tentativas/min por IP+e-mail (#160), ajustável por LOGIN_POR_MINUTO (só a E2E sobe).
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(config('auth.login_por_minuto'))
                ->by('login|'.self::chaveTentativa($request))
                ->response(fn (Request $request, array $headers) => self::respostaThrottle($request, $headers, 'login'));
        });

        // Recuperação de senha (site e API): cada tentativa pode disparar um e-mail,
        // então o limite é menor que o do login.
        RateLimiter::for('recuperacao-senha', function (Request $request) {
            return Limit::perMinute(5)
                ->by('recuperacao-senha|'.self::chaveTentativa($request))
                ->response(fn (Request $request, array $headers) => self::respostaThrottle($request, $headers, 'email'));
        });

        // Autoinscrição de testadores do novo app: público e dispara e-mail, então
        // o limite é por IP (trocar o e-mail não renova a cota).
        RateLimiter::for('testadores', function (Request $request) {
            $resposta = fn (Request $request, array $headers) => self::respostaThrottle($request, $headers, 'email');

            return [
                Limit::perMinute(5)->by('testadores-minuto|'.$request->ip())->response($resposta),
                Limit::perHour(20)->by('testadores-hora|'.$request->ip())->response($resposta),
            ];
        });

        // Autocadastro do lojista (app e site): público e dispara e-mail. Por IP, mas com cota própria
        // (não divide a dos testadores) e folga para vários balconistas atrás do mesmo IP da loja.
        RateLimiter::for('cadastros', function (Request $request) {
            $resposta = fn (Request $request, array $headers) => self::respostaThrottle($request, $headers, 'email');

            return [
                Limit::perMinute(10)->by('cadastros-minuto|'.$request->ip())->response($resposta),
                Limit::perHour(30)->by('cadastros-hora|'.$request->ip())->response($resposta),
            ];
        });
    }

    private static function chaveTentativa(Request $request): string
    {
        return Str::lower(trim((string) $request->input('email'))).'|'.$request->ip();
    }

    private static function respostaThrottle(Request $request, array $headers, string $campo)
    {
        $mensagem = 'Muitas tentativas. Aguarde um minuto e tente novamente.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $mensagem], 429, $headers);
        }

        Feedback::create($mensagem, 'error');

        return redirect()->back()
            ->withInput($request->except('senha'))
            ->withErrors([$campo => $mensagem])
            ->withHeaders($headers);
    }
}
