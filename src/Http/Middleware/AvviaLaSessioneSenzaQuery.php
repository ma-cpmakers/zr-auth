<?php

namespace Zeiras\Auth\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Zeiras\Auth\Ritorno;
use Zeiras\Auth\Sessione;

/**
 * StartSession di Laravel, con `_previous.url` che per chi non è entrato è il percorso, con la query solo se è corta. Laravel scrive `_previous.url =
 * fullUrl()` a ogni GET, dopo la risposta: un GET anonimo con una query di 8 KB, o con un percorso di 8 KB, lasciava in Redis
 * una sessione di 25 KB per due ore, e Redis è uno per tutta Zeiras (256 MB, noeviction). Per chi non ha una sessione aperta si
 * scrive Ritorno::dallaRichiesta (percorso con la query se percorso e query stanno in 512 byte, altrimenti il solo percorso), o niente se non vale. Il ricevitore
 * dell'ingresso ha sempre il solo percorso: il suo `?codice=&state=` è già consumato e non deve restare nella sessione di chi è appena entrato. Per chi è
 * entrato non cambia niente: le sue sessioni sono poche e `back()` le serve.
 *
 * ZrAuthServiceProvider mette questa classe nel gruppo `web` al posto di StartSession: il suo posto nell'ordine dei middleware
 * resta quello (la lista delle priorità riconosce la classe madre).
 */
class AvviaLaSessioneSenzaQuery extends StartSession
{
    /** @param  Session  $session */
    protected function storeCurrentUrl(Request $request, $session)
    {
        $rotta = $request->route();
        $ricevitore = $rotta instanceof Route && $rotta->getName() === 'zr-auth.ricevitore';

        if (! $ricevitore && Sessione::aperta()) {
            parent::storeCurrentUrl($request, $session);

            return;
        }

        if ($request->isMethod('GET') && $rotta instanceof Route && ! $request->ajax() && Ritorno::eUnaNavigazione($request) && ! $request->prefetch() && ! $request->isPrecognitive()) {
            $percorso = Ritorno::dallaRichiesta($request, ! $ricevitore);
            if ($percorso !== null) {
                $session->setPreviousUrl($percorso);
            }
        }
    }
}
