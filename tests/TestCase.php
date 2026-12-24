<?php

namespace Zeiras\Auth\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Monolog\Handler\TestHandler;
use Orchestra\Testbench\TestCase as Testbench;
use Zeiras\Auth\Api;
use Zeiras\Auth\Http\Middleware\ConGettone;
use Zeiras\Auth\Http\Middleware\SoloDallaPersona;
use Zeiras\Auth\Sessione;
use Zeiras\Auth\ZrAuthServiceProvider;

/**
 * Un frontend finto: zr-auth installato in un'app Laravel, con qualche pagina sua. Il backoffice non c'è: lo fanno le
 * risposte di Http::fake(), e nessuna richiesta esce.
 */
abstract class TestCase extends Testbench
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [ZrAuthServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // Cookie e sessione cifrati, come nel frontend: la chiave nasce nel test, nessuna nel repo (G13).
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('app.url', FRONTEND);
        $app['config']->set('session.driver', 'array');
        // I test del pacchetto non dipendono dal default: quelli che provano il controllo lo accendono o ne leggono la config vera
        // (PersonaComuneTest); gli altri scrivono con la sessione senza portare l'impronta.
        $app['config']->set('zr-auth.persona.controllo', false);
        // La rivalidazione del gettone (#5652) si accende nei suoi test: le altre prove non la conoscono.
        $app['config']->set('zr-auth.rivalida', false);
        // Un log di prova in memoria (Monolog TestHandler): l'avviso dell'avvio si legge qui, e gli altri errori non vanno su disco.
        $app['config']->set('logging.channels.prova', ['driver' => 'monolog', 'handler' => TestHandler::class]);
        $app['config']->set('logging.default', 'prova');
    }

    /** Le pagine del frontend, nel gruppo `web`: zr-auth ci mette la guardia da sé. */
    protected function defineWebRoutes($router): void
    {
        // Ciò che la sessione dice della persona: una pagina che lo mostra non deve mostrare il gettone (T1.1).
        $router->get('pagina', fn () => [
            'utente' => Sessione::utente(),
            'workspace' => Sessione::workspace(),
            'ruolo' => Sessione::ruolo(),
            'accesso' => Sessione::accesso(),
        ]);
        // Una pagina che legge dal backoffice col gettone del workspace (T1.4).
        $router->get('io', fn () => Api::workspace()->get('/v1/io'));
        // L'accesso del frontend, pubblico: apre la sessione coi dati di accessi.crea e, se ci sono, di gettoni.crea.
        $router->post('entra', function (Request $richiesta) {
            Sessione::apri($richiesta->input('accesso'));
            if ($richiesta->has('gettone')) {
                Sessione::entra($richiesta->input('gettone'));
            }

            return ['ok' => true];
        })->withoutMiddleware(ConGettone::class);
        // Una scrittura e la pagina dell'accettazione di zr-home (qui sullo stesso host, per provare che non rimanda a sé stessa).
        $router->post('scrive', fn () => Api::workspace()->post('/v1/x', ['a' => 1]));
        $router->get('legale/accetta', fn () => Api::workspace()->get('/v1/io'));
        $router->get('{lingua}/legale/accetta', fn () => Api::workspace()->get('/v1/io'))->where('lingua', '[a-z]{2}');
        $router->get('pubblica', fn () => 'pubblica')->withoutMiddleware(ConGettone::class);
        // Le scritture del controllo della persona (#2136): la prima conta quante volte gira, «Esci» se lo toglie.
        $router->match(['POST', 'PUT', 'PATCH', 'DELETE'], 'persona/scrive', function () {
            app()->instance('persona.scritture', (app()->bound('persona.scritture') ? app('persona.scritture') : 0) + 1);

            return ['ok' => true];
        });
        $router->post('persona/esci', fn () => ['ok' => true])->withoutMiddleware(SoloDallaPersona::class);
        $router->get('persona/legge', fn () => ['ok' => true]);
        $router->options('persona/opzioni', fn () => ['ok' => true]);
        // Una rotta che scrive e risponde anche a OPTIONS: un POST con `_method=OPTIONS` non deve passare per un OPTIONS.
        $router->match(['POST', 'OPTIONS'], 'persona/mista', fn () => ['ok' => true]);
        // Una pagina pubblica (l'accesso) e una fuori dalla guardia che è un'azione della persona nella sessione (il consenso).
        $router->post('persona/pubblica', fn () => ['ok' => true])->withoutMiddleware(ConGettone::class);
        $router->post('persona/azione', fn () => ['ok' => true])->withoutMiddleware(ConGettone::class)->middleware(SoloDallaPersona::class.':sempre');
    }

    /** Rotte fuori dai gruppi: il controllo di salute (un'eccezione per tutti) e una rotta scoperta. */
    protected function defineRoutes($router): void
    {
        $router->get('up', fn () => 'ok');
        $router->get('fuori', fn () => 'fuori');
    }
}
