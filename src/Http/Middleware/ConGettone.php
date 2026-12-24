<?php

namespace Zeiras\Auth\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Errori\GettoneRifiutato;
use Zeiras\Auth\Ritorno;
use Zeiras\Auth\Sessione;

/**
 * La guardia di zr-auth: ogni rotta dei gruppi `web` e `api` vuole una sessione con un gettone che non è scaduto
 * (ZrAuthServiceProvider la mette nei gruppi da sé). Senza, una pagina rimanda all'ingresso e ricorda dove voleva andare
 * (un GET di navigazione, non un'immagine né un fetch: la sua pagina, con la query se è corta; una scrittura: la pagina da cui è partita, dal Referer, Ritorno::dalReferer); una visita di Inertia
 * riceve 409 con `X-Inertia-Location`; una richiesta JSON 401 con `ingresso`, lo stesso indirizzo, perché il client segua la persona all'ingresso.
 */
final class ConGettone
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $richiesta, Closure $next): Response
    {
        if (! Sessione::aperta()) {
            if ($richiesta->hasSession() && $richiesta->session()->has(Sessione::CHIAVE)) {
                // Un gettone scaduto: esce dalla sessione, come all'uscita.
                Sessione::chiudi();
            }

            return self::versoLIngresso($richiesta);
        }

        self::rivalida();

        return $next($richiesta);
    }

    /**
     * L'accesso della sessione è ancora aperto? (#5652) Una richiesta non si serve da una sessione il cui gettone è stato chiuso (l'uscita da un altro
     * modulo): si chiede al backoffice, a ogni richiesta e senza cache, `accessi.corrente.mostra`, con un timeout corto suo (`zr-auth.rivalida_timeout`,
     * un secondo: un backoffice lento non deve tenere due processi del pool per ogni pagina). Un 401 è GettoneRifiutato: chiude la sessione e rimanda
     * all'ingresso, come per ogni altra chiamata (`render`).
     *
     * Il resto è fail-open, ed è lecito solo perché ogni dato passa comunque da /v1 col gettone: un backoffice che non risponde, un 5xx, un 403
     * (`accettazione_richiesta`: i documenti da accettare) o un 429 non sono una revoca, e la pagina procede; la prima chiamata /v1 con un gettone
     * revocato dà 401 e chiude la sessione. Un 403 o un 429 non si scrivono nel log (a ogni pagina sarebbe una riga); gli altri errori sì.
     * Solo per la sessione di una persona: il gettone dell'ospite, del cliente e dello staff è ristretto e non legge questo metodo.
     */
    private static function rivalida(): void
    {
        if (! config('zr-auth.rivalida', true)) {
            if (app()->environment('testing')) {
                return;
            }

            // Un interruttore che spegne un controllo di sicurezza non vale fuori dalle prove (zr-pm-ac 24/12): si ignora, e il log lo dice una volta all'ora.
            self::avvisaInterruttoreIgnorato();
        }

        $stato = session(Sessione::CHIAVE);

        if (! is_array($stato) || isset($stato['ospite']) || isset($stato['cliente']) || isset($stato['staff'])) {
            return;
        }

        $tetto = max(1, (int) config('zr-auth.rivalida_timeout', 1));
        $prima = [config('zr-auth.timeout'), config('zr-auth.connessione')];
        config(['zr-auth.timeout' => $tetto, 'zr-auth.connessione' => $tetto]);

        try {
            Api::persona()->get('/v1/accessi/corrente');
        } catch (GettoneRifiutato $rifiutato) {
            throw $rifiutato;
        } catch (ErroreApi $errore) {
            if (! in_array($errore->stato, [403, 429], true)) {
                report(new RuntimeException('Rivalidazione del gettone non riuscita: '.$errore->getMessage()));
            }
        } catch (Throwable $errore) {
            report(new RuntimeException('Rivalidazione del gettone non riuscita: '.$errore->getMessage()));
        } finally {
            config(['zr-auth.timeout' => $prima[0], 'zr-auth.connessione' => $prima[1]]);
        }
    }

    private static function avvisaInterruttoreIgnorato(): void
    {
        try {
            $nuovo = Cache::add('zr-auth:rivalida-spenta-ignorata', 1, 3600);
        } catch (Throwable) {
            $nuovo = true;
        }

        if ($nuovo) {
            Log::warning('ZR_AUTH_RIVALIDA spenta fuori da APP_ENV=testing: ignorata, la sessione si rivalida a ogni richiesta.');
        }
    }

    /** La risposta che manda all'ingresso (`zr-auth.ingresso`): la usa anche GettoneRifiutato. */
    public static function versoLIngresso(Request $richiesta): Response
    {
        $ingresso = (string) config('zr-auth.ingresso');
        $inertia = $richiesta->header('X-Inertia') !== null;

        if (! $inertia && $richiesta->expectsJson()) {
            return new JsonResponse(['message' => 'Unauthenticated.', 'ingresso' => $ingresso], 401);
        }

        // La pagina chiesta si ricorda da un GET (l'indirizzo della richiesta) e da una scrittura (POST, PUT, PATCH, DELETE) solo dal
        // Referer, a condizioni strette (Ritorno::dalReferer, #2043). Mai redirect()->guest(): ricorderebbe il Referer di
        // qualunque metodo, la pagina di un altro sito, dove la persona tornerebbe dopo l'accesso. HEAD non ricorda niente. Il
        // ritorno lo legge Sessione::ritorno(), con un GET: la scrittura non si ripete.
        if ($richiesta->hasSession()) {
            if ($richiesta->isMethod('GET')) {
                // Un GET che non è una navigazione (un'immagine, un fetch) non ricorda niente, e non cancella il ritorno già ricordato: #2985.
                if (! Ritorno::eUnaNavigazione($richiesta)) {
                    return redirect()->to($ingresso);
                }

                // La pagina con la query se è corta, altrimenti il solo percorso (Ritorno::dallaRichiesta): la sessione di chi non è entrato resta piccola.
                $dovEri = Ritorno::dallaRichiesta($richiesta);
                $dovEri !== null ? $richiesta->session()->put('url.intended', $dovEri) : $richiesta->session()->forget('url.intended');
            } elseif (in_array($richiesta->getRealMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && Ritorno::eUnaNavigazione($richiesta)) {
                // Una scrittura di fondo (un fetch di autosalvataggio, `Sec-Fetch-Dest: empty`) non ricorda e non cancella: un form (`document`) e una visita di Inertia sì.
                $dovEri = Ritorno::dalReferer($richiesta, $richiesta->route('workspace'));
                // Un ritorno ricordato prima non vale per questa scrittura.
                $dovEri !== null ? $richiesta->session()->put('url.intended', $dovEri) : $richiesta->session()->forget('url.intended');
            }
        }

        return $inertia ? new Response('', 409, ['X-Inertia-Location' => $ingresso]) : redirect()->to($ingresso);
    }
}
