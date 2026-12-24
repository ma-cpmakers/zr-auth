<?php

return [

    // Le API del backoffice di Zeiras. Solo https: sulla porta 80 il server risponde 301, e un 301 trasforma un POST in
    // un GET. Un indirizzo in http:// non parte (IndirizzoNonSicuro).
    'api' => env('ZR_API_URL', 'https://api.zeiras.com'),

    // Il client registrato (#1447): il nome di questo frontend (`home`, `board`) e il segreto con cui firma l'IP vero della
    // persona nelle rotte senza gettone (Api::firmata). Il segreto lo genera e lo deposita chi gestisce il server, uno per
    // frontend, e il backoffice ha lo stesso in ZR_CLIENTE_<NOME>_SEGRETO. Senza uno dei due non si firma niente, e il backoffice
    // conta le richieste fra gli anonimi.
    'cliente' => env('ZR_AUTH_CLIENTE'),
    'segreto' => env('ZR_BACKOFFICE_SEGRETO'),
    // Il luogo dell'accesso (#2212): `Zr-Luogo` parte dalle intestazioni di Cloudflare (`CF-IPCountry`, `CF-IPCity`) solo se la richiesta viene da un proxy fidato di Laravel
    // (`trustProxies`). Un frontend che non lo usa (l'IP viene da nginx con `real_ip_header CF-Connecting-IP`) lo accende qui, e solo se nginx tiene fuori chi non è Cloudflare:
    // altrimenti chiunque scriverebbe il proprio luogo. Senza la variabile non parte nessun luogo.
    'luogo_da_cloudflare' => (bool) env('ZR_AUTH_LUOGO_DA_CLOUDFLARE', false),

    // Quanto si aspetta il backoffice, in secondi: il pool PHP-FPM del server è uno per tutti i siti, e una pagina che
    // aspetta tiene fermo un processo, più quello del backoffice.
    'timeout' => 5,
    'connessione' => 2,

    // Il tempo massimo di uno scaricamento (`Api::scarica`, un file a flusso come l'esportazione CSV del CRM): il tempo che una pagina
    // aspetta il primo byte, e quello in cui `Scaricamento::blocchi()` legge il resto. Oltre, BackofficeNonRisponde.
    'scarico' => 60,

    // Quanto si aspetta ogni lettura di un file a flusso, in secondi. Con `stream` Guzzle non usa curl: `timeout` vale per ogni lettura e
    // `connessione` non vale, quindi questo limite breve vale anche per la connessione e per ogni pausa del backoffice.
    'letture' => 10,

    // La pagina d'accesso. Senza sessione, col gettone scaduto o con un gettone che il backoffice non accetta più, la
    // guardia rimanda qui (ConGettone).
    'ingresso' => env('ZR_AUTH_INGRESSO', 'https://app.zeiras.com/accedi'),

    // La pagina dell'accettazione dei documenti legali (zr-home, #1699). Un 403 `accettazione_richiesta` che nessuno cattura manda la
    // persona qui, con `?ritorno=<la pagina da cui è partita>`; accettato, zr-home la rimanda indietro.
    'accettazione' => env('ZR_AUTH_ACCETTAZIONE', 'https://app.zeiras.com/legale/accetta'),

    // L'ingresso nei moduli (Ingresso::verso e il ricevitore). `home` è zr-home, a cui il modulo manda la persona
    // (`/ingresso`, solo https); `app` è il codice dell'app del modulo nel catalogo (pm, …); `ricevitore` è il percorso
    // dove zr-home rimanda col codice: lo stesso che chi gestisce il backoffice mette in ZR_RITORNO_<CODICE>; `dopo` dove si
    // va se la guardia non ricordava una pagina; `errore` la pagina per ogni ritorno che non vale (senza, la pagina d'accesso).
    'home' => env('ZR_HOME_URL', 'https://app.zeiras.com'),
    'app' => env('ZR_APP'),
    'ricevitore' => '/ingresso/ritorno',

    // La casa di zr-superadmin (admin.zeiras.com): l'`Origin` del POST che consegna il codice di un «Accedi come» al ricevitore (#3386).
    'admin' => env('ZR_ADMIN_URL', 'https://admin.zeiras.com'),
    'dopo' => '/',
    'errore' => env('ZR_AUTH_ERRORE'),

    // Gli eventi del backoffice (Eventi\EventoDelBackoffice). Il modulo che li riceve sceglie il `percorso` (POST, es.
    // '/webhook/backoffice'): senza, zr-auth non registra nessuna rotta. Il `segreto` è `whsec_` più da 24 a 64 byte in
    // base64, lo stesso che chi gestisce il backoffice ha in configurazione per l'app; `tolleranza` è lo scarto ammesso fra
    // l'istante dell'evento e l'ora del modulo, nei due versi; `doppioni` quanto si ricorda
    // un `webhook-id` già visto (mai meno del doppio di `tolleranza`: una firma vale fino a `tolleranza` secondi dopo un
    // istante che può stare `tolleranza` secondi nel futuro).
    'eventi' => [
        'percorso' => null,
        'segreto' => env('ZR_EVENTI_SEGRETO'),
        'tolleranza' => 300,
        'doppioni' => 300,
    ],

    // La sessione chiusa (SessioneChiusa, #2044): per quanti secondi, dopo un ingresso, un cambio di workspace o un'uscita, la sessione
    // di prima si ricorda come chiusa. Quanto la richiesta più lunga che può essere ancora in volo (il timeout di PHP-FPM, quello
    // di Cloudflare): oltre, una risposta tardiva non è più un rischio. Più lungo non serve: un browser che non ha ricevuto la
    // risposta dell'ingresso resta con l'id chiuso, perde il cookie a ogni risposta e non può entrare finché il segno vale.
    'sessione_chiusa_secondi' => 300,

    // Il ritorno dopo una scrittura a sessione scaduta (Ritorno::dalReferer, #2043): i parametri della query del Referer che non entrano
    // nell'indirizzo di ritorno, perché sono testo cercato e finirebbero nella sessione e nel Location.
    'ritorno' => [
        'senza_query' => ['q', 'scelta'],
    ],

    // Le identità di prova (#2157, #2241): la riga di log «scartata la risposta tardiva» porta `prova: true` se la persona della sessione che
    // si chiude, o quella che la richiesta fa entrare, è un'identità di prova, `false` altrimenti. Lo è se l'email comincia per uno dei
    // prefissi di `email_prefissi`, o è per intero una di `email` (gli account condivisi senza «+»; in `.env`, `ZR_AUTH_PROVA_EMAIL`, indirizzi
    // separati da virgole; vuoto di default: nessun indirizzo sta nel repo). Senza distinguere le maiuscole né gli spazi ai bordi. Né
    // l'email né altro di personale esce: serve a separare le prove degli agenti dai casi veri.
    'prova' => [
        'email_prefissi' => ['uat+', 'uat-'],
        'email' => array_values(array_filter(array_map('trim', explode(',', (string) env('ZR_AUTH_PROVA_EMAIL', ''))), fn (string $email) => $email !== '')),
    ],

    // «Resta poi Salva» (SoloDallaPersona, #2136, #2146): `zr-auth.persona.controllo` è acceso di default. Ogni scrittura (non GET, HEAD, OPTIONS) deve
    // portare in `X-Zr-Persona` l'impronta della persona della sessione (Persona::impronta()), o è 409 `persona_diversa`. L'`.env` serve
    // solo a spegnerlo, con ZR_AUTH_PERSONA_CONTROLLO=false (anche 0 e off): un modulo che ha ancora la sua copia lo spegne PRIMA di
    // aggiornare, finché non passa a questa. Spento, il pacchetto lo scrive nel log (un avviso, al più uno all'ora per cache).
    // Una riga vuota (`ZR_AUTH_PERSONA_CONTROLLO=`) o un valore che non si legge non lo spengono.
    'persona' => [
        // Si spegne solo con un valore falso che si legge (false, 0, off, no): una riga vuota o un refuso lo lasciano acceso.
        'controllo' => filter_var(in_array(env('ZR_AUTH_PERSONA_CONTROLLO'), [null, ''], true) ? true : env('ZR_AUTH_PERSONA_CONTROLLO'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
    ],

    // La rivalidazione del gettone a ogni richiesta (#5652): la guardia chiede al backoffice (accessi.corrente.mostra) se l'accesso della sessione è ancora
    // aperto, senza cache, e una sessione il cui accesso è chiuso (l'uscita da un altro modulo) si chiude e rimanda all'ingresso: mai una pagina resa da un
    // gettone revocato. Acceso di default; `ZR_AUTH_RIVALIDA=off` (o `0`, mai `false`: PHPUnit lo passa vuoto, e vuoto è acceso) solo con APP_ENV=testing (altrove è ignorato e il log avvisa), per le prove di un modulo che non lo vuole (la sua Http::fake non lo conosce).
    'rivalida' => filter_var(in_array(env('ZR_AUTH_RIVALIDA'), [null, ''], true) ? true : env('ZR_AUTH_RIVALIDA'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Il tetto, in secondi (timeout e connessione), della sola chiamata di rivalidazione: un backoffice lento non deve tenere due processi del pool per ogni pagina.
    'rivalida_timeout' => 1,
];
