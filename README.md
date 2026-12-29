# zr-auth

Il pacchetto dei frontend di Zeiras (`zr-home`, `zr-board`, …): la sessione col **gettone** del backoffice, il client
delle API `/v1` di `zr-backoffice` (`https://api.zeiras.com`), la guardia sulle rotte e il suo test, e un backoffice
finto per i test. **Nessun database**: un frontend non ha tabelle sue, e ogni dato lo chiede alle API col gettone.

Lo scrive l'agente `zr-backoffice`: è l'altra metà del suo contratto (`openapi/v1.yaml`, la documentazione su
`docs.zeiras.com`).

**Repo pubblico di proposito**: i frontend lo installano da Composer senza credenziali. Quindi qui dentro **nessun
segreto, mai**, e nessun indirizzo interno. La guardia è `.github/nessun-segreto.sh`: la lancia la CI a ogni push, su ogni
ramo, e a ogni pull request; si lancia anche in locale dalla radice del repo, ed esce 1 dicendo file, riga e nome della
variabile, o la forma trovata (mai il valore); esce 2, e lo dice, quando non ha letto tutto (fuori da un repo git, git che
fallisce, un file che non si apre o che si apre e non si legge, come un sottomodulo). Le sue prove, un repo git temporaneo
per caso, sono `.github/prova-nessun-segreto.sh`, e le lancia la CI. La CI vede un segreto quando è già pubblicato: prima
di un push, la guardia si lancia in locale.

### Cosa vede la guardia, e cosa no

Un nome è segreto se contiene SECRET, KEY, TOKEN, PASSWORD, PASSWD, PWD, SEGRETO, SEGRETI, CHIAVE, CHIAVI, GETTONE,
GETTONI, WEBHOOK, DSN, CREDENTIAL o CREDENZIAL, o PASS come parola intera del nome (`DB_PASS` sì, `BYPASS` e `PASSO` no),
in maiuscolo o in minuscolo; fra virgolette può avere anche `-` e `.` (`X-Api-Key`, `zr-auth.chiave`). La guardia legge i
file che git conosce, e vede:

- un file sensibile, dal nome: `.env` e `.env.*`, `*.key`, `*.pem`, `*.p12`, `*.pfx`, `*.jks`, `*.keystore`, `*.ppk`,
  `auth.json`, e un archivio (`*.zip`, `*.tar`, `*.gz`, `*.tgz`, `*.bz2`, `*.xz`, `*.7z`, `*.rar`, `*.jar`, `*.phar`),
  che non sa leggere;
- una chiave privata (`BEGIN … PRIVATE KEY`, PEM e OpenSSH, o una chiave PuTTY), in qualunque file di testo;
- nel PHP, un valore di riserva per un nome segreto: `env('…', valore)`, `env('…') ?: valore`, `env('…') ?? valore`, lo
  stesso con `getenv()` e `Env::get()`, e `$_ENV['…']` o `$_SERVER['…']` seguiti da `?:` o `??`;
- nella configurazione di PHPUnit, un valore non vuoto per un nome segreto (`<env>`, `<server>`, `<var>`, `<const>`,
  `<ini>`);
- in ogni file di testo, un valore per un nome segreto scritto:
  - come in un `.env` o in una riga di comando, `NOME=valore` senza spazi intorno all'uguale;
  - in un file YAML, `NOME: valore` a inizio riga, anche con la chiave fra virgolette o uno spazio prima dei due punti
    (anche `key:`: la chiave di `actions/cache` si scrive come un'espressione sola, `${{ steps.x.outputs.chiave }}`);
  - con la chiave fra virgolette, come in un JSON (`"nome": "valore"`) o in un array PHP (`'nome' => 'valore'`), e in
    `config('nome', 'valore')`, `Config::set()`, `define()` e `->withHeader()`, anche col valore a capo;
  - con la chiave senza virgolette e il valore fra virgolette, come negli argomenti con nome del PHP e negli oggetti JS
    (`nome: 'valore'`);
- in ogni file di testo, dalla forma e senza un nome accanto: un gettone di Zeiras (`zr_` e 48 lettere o cifre), un
  webhook di Slack, un gettone dopo `Bearer` (almeno 8 segni, con una cifra o un `_`), un indirizzo interno (la rete 10/8,
  il loopback che non è `127.0.0.1`, i nomi ssh dei server, i domini interni di Management Academy).

Passano i segnaposto, ma solo come valore intero: vuoto, `""`, `''`, `<valore>`, `$VAR`, `${VAR}`, `${{ secrets.X }}`,
`{{ x }}`, `…`, `...`, `null`, `~`, anche fra virgolette. Dopo un segnaposto la riga finisce o viene uno spazio (in YAML,
un commento); dopo il vuoto, la riga finisce o viene un commento (uno spazio e `#`); e passa la virgoletta, o il backtick,
che apriva l'assegnazione (`"NOME=$VAR"`, `` `NOME=` ``). Tutto il resto è il valore: `~…`, `...…`, `null-…`, `null,…`,
`''…`, `" …`, `".…`, un backtick, `#…`, `)…`, `,…`, uno spazio e un testo, `$` seguito da minuscole, `{…}` scattano.

Non vede:

- un file con un carattere NUL (un file binario), e quello che c'è dentro un archivio (che però scatta dal nome);
- un valore con uno spazio prima dell'uguale (`NOME = valore`), quindi un'assegnazione nel codice (`$password = '…'`);
- con la chiave fra virgolette, un valore che non è fra virgolette (una costante, una variabile, un numero), un valore
  costruito che comincia con un segnaposto (`''.'…'`), e la stessa coppia in una chiamata diversa da `config()`,
  `Config::set()`, `define()` e `->withHeader()` (`Arr::set($a, 'nome', '…')`);
- `NOME: valore` senza virgolette fuori da un file YAML, e in un YAML se non sta a inizio riga (`{nome: valore}`);
- `nome: 'valore'` dopo un `$`, un `->`, un `::`, un `.` o una virgoletta (una variabile, una proprietà, una stringa);
- le traduzioni (`resources/lang/`) con la chiave fra virgolette: le loro chiavi sono i nomi dei messaggi
  (`current_password`), e sono le copie di quelle del backoffice;
- un segreto senza un nome segreto accanto e senza una delle forme di sopra (un gettone di un altro servizio), un
  `Bearer` con meno di 8 segni o di sole lettere, un indirizzo di un'altra rete privata (192.168/16, 172.16/12);
- la storia di git: solo i file di adesso. In locale legge i file come sono sul disco, non come sono nell'indice; nella
  CI sono la stessa cosa.

## Installazione

Da GitHub, a un tag (le versioni sono semver; prima della 1.0 un minore nuovo può rompere):

```json
"repositories": [{"type": "vcs", "url": "https://github.com/ma-cpmakers/zr-auth"}],
"require": {"zeiras/zr-auth": "^0.10"}
```

Un minore esce quando il backoffice ha i suoi metodi. La 0.3 porta le letture (`io.mostra`, `io.workspace.elenca`,
`app.elenca`, `workspace.membri.elenca`) e lo `slug` del workspace: il backoffice le ha da quando le loro righe sono in
`https://docs.zeiras.com/v1/novita`, che esce col deploy. Con la 0.2 il finto non le conosce, e lancia
`RichiestaSconosciuta`. La 0.4 porta la registrazione (`utenti.crea`) con Turnstile, e i testi dei suoi due codici
nuovi, `turnstile_non_valido` e `turnstile_non_disponibile`. La 0.5 porta `Sessione::ritorno()`, il ritorno dopo l'ingresso solo da un
GET e dallo stesso sito; un 3xx del backoffice, che non si segue, diventa `BackofficeNonRisponde`; nel finto `pm` è
`disponibile`, e ci sono i testi dei due codici nuovi, `app_non_attiva` e `app_in_arrivo`. La 0.6 porta l'ingresso nei moduli
dal lato del modulo (`Ingresso::verso()` e il ricevitore, sotto), e ha il finto di password e ingressi. La 0.6.1 porta nel
finto le lingue (`lingue.elenca`), la persona (`io.modifica`, `io.password.modifica`) e il workspace (`workspace.modifica`,
i membri e gli inviti, con `ultimoInvito()`); un testo cambia: `verifica_non_riuscita` dice anche gli inviti. La 0.10 porta
nel finto l'accesso con un provider (`accessi.provider.elenca`, `accessi.provider.autorizzazioni.crea`,
`accessi.provider.crea`); il client non cambia, perché sono tre chiamate di `Api::senzaGettone()` (sotto).

| Variabile | Default | Cosa |
|---|---|---|
| `ZR_API_URL` | `https://api.zeiras.com` | le API del backoffice; solo `https://` (sulla porta 80 il server risponde 301, e un 301 trasforma un POST in GET) |
| `ZR_AUTH_INGRESSO` | `https://app.zeiras.com/accedi` | la pagina d'accesso, dove la guardia rimanda chi non ha una sessione |
| `ZR_HOME_URL` | `https://app.zeiras.com` | zr-home, a cui il modulo manda la persona (`/ingresso`); solo `https://` |
| `ZR_APP` | — | il codice dell'app del modulo nel catalogo (`pm`, …): obbligatorio per `Ingresso::verso()` e `Ingresso::versoCliente()` |
| `ZR_AUTH_ERRORE` | la pagina d'accesso | la pagina per ogni ritorno che non vale (config `zr-auth.errore`) |

Nella config pubblicata (`zr-auth-config`) altre due chiavi: `ricevitore` (`/ingresso/ritorno`) e `dopo` (`/`, dove si va
se la guardia non ricordava una pagina).

La sessione del frontend sta **lato server** (Redis, con un TTL): con `SESSION_DRIVER=cookie` zr-auth si rifiuta di
salvare il gettone (`SessioneNelBrowser`).

## La sessione col gettone

```php
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Sessione;

// L'accesso (la pagina pubblica del frontend): accessi.crea, senza gettone.
try {
    $accesso = Api::senzaGettone()->post('/v1/accessi', ['email' => $email, 'password' => $password]);
} catch (ErroreApi $e) {
    // $e->codice: credenziali_non_valide, troppe_richieste (con $e->riprovaFra), dati_non_validi ($e->errori)
    return back()->withErrors(['accesso' => $e->dettaglio]);
}
Sessione::apri($accesso['data']);            // il gettone dell'accesso; l'id della sessione è nuovo

// L'ingresso in un workspace: gettoni.crea, col gettone dell'accesso.
$gettone = Api::persona()->post('/v1/gettoni', ['workspace_id' => $id]);
Sessione::entra($gettone['data']);           // da qui Api::workspace() manda il gettone di quel workspace

// Il link di Bookings (accessi.link.crea): la risposta ha una di due forme. Con un account è AccessoDalLink (come Accesso, più `prenotazione_id`) e si apre
// con Sessione::apri(); per un contatto del CRM senza account è OspiteDalLink — {gettone: testo, scade_il, prenotazione_id}, nessun accesso né persona —
// e si apre con Sessione::apriOspite(). Lo si riconosce da `is_array($data['gettone'])`.
Sessione::apriOspite($data);   // utente(), accesso(), workspace() e ruolo() sono null; ospite() dà ['prenotazione_id' => …]; il backoffice lo lascia solo sulla sua prenotazione e sull'uscita

Sessione::lascia();     // dopo workspace.uscita.crea, se non c'è un altro workspace: toglie workspace, ruolo e gettone del workspace e tiene l'accesso; senza sessione non fa niente
Sessione::utente();     // la persona (lo schema Utente), mai il gettone
Sessione::workspace();  // {id, nome, slug}; null prima di entra()
Sessione::ruolo();      // proprietario, amministratore, membro od ospite (solo visualizzazione)
Sessione::aggiorna($io);  // $io = i `data` di io.mostra che la pagina ha già letto (non una chiamata in più); lingua, nome ed email (con `email_verificata_il` se la sessione lo tiene), se diversi (true se ha cambiato); il resto resta

// L'uscita: accessi.corrente.elimina chiude l'accesso da cui discende il gettone della sessione, e ogni gettone che ne
// discende, senza l'id dell'accesso: vale anche per una sessione aperta solo col gettone di un workspace. La sessione si
// chiude comunque, anche se il backoffice non risponde.
try {
    Api::persona()->delete('/v1/accessi/corrente');
} finally {
    Sessione::chiudi();
}

// «Esci ovunque» (accessi.altri.elimina): chiude ogni altro accesso aperto della persona e tiene quello della sessione; 204
// anche se non ce n'erano.
Api::persona()->delete('/v1/accessi/altri');

// «Dove hai fatto l'accesso» (accessi.elenca): gli accessi aperti della persona, dal più recente, a pagine; `provider` è come è nato
// (`password` o il provider; `null` per uno di prima) e `corrente` dice quello della sessione.
Api::persona()->get('/v1/accessi');

// «Cambia email» (io.email.cambio.crea, io.email.cambio.verifica.crea): vuole una conferma recente (accessi.conferma.crea). Prima si dà il
// nuovo indirizzo (202, il codice parte solo se è libero), poi il codice arrivato lì; il vecchio indirizzo riceve un avviso e gli altri accessi restano.
Api::persona()->post('/v1/io/email/cambio', ['email' => $nuova]);
Api::persona()->post('/v1/io/email/cambio/verifica', ['codice' => $codice]);

// «Esporta i miei dati» (io.esportazioni.crea, .mostra, .archivio.mostra, GDPR art. 20): vuole la conferma recente, anche per scaricare (403 `conferma_richiesta`, il file non si consuma: la pagina chiede la password e riprova). La richiesta (202) si
// segue con lo stato (`in_preparazione`, `pronta`, `scaduta`, `fallita`); la mail porta alla pagina `?esportazione=<id>`, che scarica lo ZIP una
// volta sola entro 7 giorni (un secondo scaricamento è 404, come un id mai esistito). Al più 3 richieste in 24 ore. Nel finto lo stato resta
// `in_preparazione` finché il test non chiama `$finto->preparaLeEsportazioni($email)` (o `fallisciLeEsportazioni`), e l'archivio è uno ZIP vuoto.
Api::persona()->post('/v1/io/esportazioni');
Api::persona()->get("/v1/io/esportazioni/{$id}");
Api::persona()->get("/v1/io/esportazioni/{$id}/archivio");

// L'esportazione dei dati di un workspace (workspace.esportazioni.crea, .mostra, .scaricamento.crea, #2015): per il proprietario e l'amministratore del
// workspace del gettone, con la conferma recente (403 `conferma_richiesta`, anche per scaricare: il file non si consuma). Una sola in preparazione
// per workspace (409 `limite_raggiunto`, `limite` 1), al più 3 in 24 ore (429, le fallite non contano) e al più 10 fallite in 24 ore (429 uguale). Lo ZIP si scarica
// una volta sola entro 7 giorni con un POST (il secondo è 404, come un id mai esistito o di un altro workspace). La risposta porta `dimensione` (i byte, quando è
// pronta) e, per una `fallita`, `errore` (`non_riuscita` o `troppo_grande`) e, con `troppo_grande`, `limite` (`byte` e `secondi`). Nel finto lo stato resta
// `in_preparazione` finché il test non chiama `$finto->preparaLeEsportazioniDelWorkspace($idDelWorkspace)` (o `fallisciLeEsportazioniDelWorkspace($idDelWorkspace,
// 'troppo_grande')`), e lo ZIP è vuoto (22 byte).
Api::workspace()->post('/v1/workspace/esportazioni');
Api::workspace()->get("/v1/workspace/esportazioni/{$id}");
// Lo ZIP è una risposta a flusso, non JSON: si scarica con scaricaConPost (vedi «Scaricare un file»), mai con post().
return Api::workspace()->scaricaConPost("/v1/workspace/esportazioni/{$id}/scaricamento")->comeRisposta();

// «Conferma che sei tu» (accessi.conferma.crea): la password di nuovo, e per dieci minuti l'accesso è confermato. I metodi che la
// chiederanno (cambio email, esportazione, eliminazione dell'account) rispondono 403 conferma_richiesta senza di lei.
$confermato = Api::persona()->post('/v1/accessi/conferma', ['password' => $password])['data']['confermato_fino'];
```

`Sessione::aggiorna()` non chiama il backoffice: riceve i `data` di `io.mostra` che la pagina ha già letto (la cornice di zr-core
li legge a ogni pagina, con `Api::workspace()`), così non c'è una seconda lettura per pagina. I guasti di quella lettura sono
della pagina: `BackofficeNonRisponde` ed `ErroreApi` si possono prendere per non rompere la pagina e lasciare la lingua com'è;
`GettoneRifiutato` mai, perché è lui a chiudere la sessione (un 401 è un gettone revocato, non un guasto).

Una pagina che vuole il workspace guarda prima `Sessione::workspace()`: senza, la persona è entrata ma non ha ancora
scelto un workspace, e `Api::workspace()` lancia `LogicException`.

Il gettone non esce mai dalla sessione: nessun metodo lo restituisce. Non va nell'HTML, nelle props di Inertia, né in
un cookie (spec S01, prova 8).

## Il blocco della sessione: una richiesta lenta non rimette la sessione di prima

Laravel carica la sessione all'inizio di una richiesta e la riscrive alla fine. Se una scheda ha una richiesta lenta in corso e
un'altra scheda esce o cambia workspace, la lenta, finendo dopo, rimette la sessione di prima. Il rimedio è il blocco della
sessione di Laravel (`Route::block`): zr-auth lo mette sul suo ricevitore e dà ai moduli una riga sola per le loro rotte.

```php
Route::post('esci', EsciController::class)->bloccaSessione();                  // chiama Sessione::chiudi()
Route::post('workspace/{id}/entra', EntraController::class)->bloccaSessione(); // chiama Sessione::entra()
Route::get('report', ReportController::class)->bloccaSessione();               // una rotta lenta, che riscrive la sessione a fine corsa
```

- **Cosa fa.** `->bloccaSessione()` è un `block(10, 3)` (`Sessione::BLOCCO_TENUTA`, `Sessione::BLOCCO_ATTESA`): la richiesta tiene il
  lock della sessione fino a 10 secondi e ne aspetta un altro per al più **3 secondi**. Un processo PHP che aspetta manca a tutti
  i siti del server (il pool è uno solo): per questo l'attesa è corta.
- **Dove lo mette zr-auth.** Sul ricevitore del codice (`zr-auth.ricevitore`). Le rotte dei moduli lo mettono i moduli: quelle
  che chiamano `Sessione::apri()`, `Sessione::entra()`, `Sessione::lascia()` o `Sessione::chiudi()` **e** le loro rotte lente. Non va su tutto: due
  pagine della stessa persona caricate insieme si metterebbero in fila.
- **Oltre l'attesa** la risposta è **503** con `Retry-After: 1`, mai un 500 e mai «prosegui senza il blocco» (riaprirebbe la
  gara). Il corpo non dice di chi è il blocco. Vale solo per una rotta con il blocco: il timeout di un altro lock del modulo
  resta com'è.
- **Chi aspetta dietro un ingresso.** `Sessione::apri()`, `Sessione::entra()` e `Sessione::lascia()` rigenerano l'id della sessione. Una richiesta di
  un'altra scheda che aspettava il lock dell'id di prima riparte, dopo l'attesa, da una sessione vuota: risponde come a una
  persona non entrata e può rimandare il cookie con l'id di prima. Il blocco evita che la sessione di prima torni, non che
  quella richiesta sia inutile: la pagina dopo un ingresso si ricarica dalla scheda in cui si è entrati.
- **Dove sta il lock.** In `session.block_store` (`SESSION_BLOCK_STORE`), cioè nello store di cache del modulo se non lo
  cambi; deve poter fare i lock (Redis, database, file, array nei test). Il lock è perso se lo store lo butta: il rischio è la
  gara di prima, non un errore.

### La sessione chiusa: da v0.12.31 vale per ogni pagina (#2044)

`->bloccaSessione()` protegge solo le rotte che lo dichiarano; una pagina qualunque (la richiesta rimandata di Inertia) no.
Da v0.12.31 zr-auth chiude anche quella strada, **senza nulla da fare nei moduli**: `Sessione::apri()`, `entra()`, `lascia()` e `chiudi()`
segnano la sessione di prima come chiusa, e una risposta tardiva che la riscrive non rimette nel browser né il suo cookie né
quello del gettone CSRF (`XSRF-TOKEN`): al browser resta quello di chi è entrato dopo.

- **Cosa cambia da fuori.** Una risposta tardiva di una sessione chiusa arriva senza `Set-Cookie` di sessione e senza
  `XSRF-TOKEN`, e la sessione che ha riscritto è distrutta. Il browser tiene il cookie della persona entrata dopo.
- **Dove sta il segno.** Nello store di `session.block_store` (quello del modulo se non lo cambi), per
  `zr-auth.sessione_chiusa_secondi` (300): quanto la richiesta più lunga che può essere ancora in volo. L'id non ci sta in chiaro
  (sha256). Una sessione anonima non lascia nessun segno.
- **Cache giù.** Se lo store non risponde in **lettura**, la risposta di **ogni** pagina del gruppo `web` (anche anonima, come il ricevitore dell'ingresso) è **503** con `Retry-After: 1` e senza cookie (il lato
  prudente è rifiutare); se non risponde in **scrittura**, l'ingresso, il cambio di workspace o l'uscita **falliscono** e la
  sessione resta com'era. Una cache svuotata perde i segni: per i secondi di una risposta in volo torna il comportamento di prima.
- **Un limite noto.** Se la risposta di un ingresso va persa, il browser resta con l'id chiuso fino alla scadenza del segno
  (`sessione_chiusa_secondi`): ogni risposta toglie i cookie e il modulo di login dà 419 finché non scade. L'ingresso da una
  sessione anonima non segna niente: una richiesta anonima lenta che finisce dopo l'ingresso rimette il cookie anonimo (come prima di v0.12.31).
  Lo store del blocco deve essere condiviso fra i processi (non `array`), o la protezione si spegne in silenzio.
- **Il log.** Una risposta scartata scrive un `Log::info` («zr-auth: scartata la risposta tardiva di una sessione chiusa») col
  metodo, il disegno della rotta e `prova` (da #2157), mai l'id né i valori, nel log di default del modulo (`storage/logs/laravel-*.log`;
  non Slack). `prova` è un booleano, vero se è un'identità di prova la persona della sessione che si chiude (com'era a inizio richiesta) **o**
  quella che la richiesta fa entrare (da #2241: sulle rotte d'ingresso la sessione di partenza è anonima). Lo è chi ha l'email che comincia
  per uno dei prefissi di `zr-auth.prova.email_prefissi` (default `uat+` e `uat-`) o uguale, per intero, a uno degli indirizzi di
  `zr-auth.prova.email` (gli account condivisi senza «+»; in `.env` `ZR_AUTH_PROVA_EMAIL`, indirizzi separati da virgole; vuoto di default),
  senza distinguere le maiuscole né gli spazi ai bordi: serve a contare a parte le prove a due persone degli agenti. Né email, né id, né
  workspace nel contesto.
- **Dove sta il middleware.** `SessioneChiusa` è il primo del gruppo `web`, fuori da StartSession; `RicordaLIdDellaSessione`
  viene dopo. Un modulo che riordina i middleware del gruppo `web` deve tenere il primo al suo posto.
- **Cosa provare** in un modulo: una richiesta lenta della persona A in volo, entra B dallo stesso browser, la risposta di A
  arriva → il browser resta B.

### Dopo un ingresso, il gettone CSRF è nuovo: cosa diventa un invio vecchio (CS.1, CS.2, CS.4-CS.6, #2044)

`Sessione::apri()`, `entra()`, `lascia()` e `chiudi()` rinnovano l'id della sessione **e** il gettone CSRF (`regenerate()` di Laravel lo
rinnova sempre, anche senza distruggere la sessione vecchia; `invalidate()` + `regenerateToken()` in `chiudi()`). Il test
`apri(), entra(), lascia() e chiudi() rinnovano il gettone CSRF` lo tiene fermo: se un ingresso lasciasse il gettone di prima, è rosso.

**Il 419 non è la difesa.** Con Laravel 13 (`PreventRequestForgery`) un invio con `Sec-Fetch-Site: same-origin` passa **senza guardare il
gettone**: un browser moderno non dà 419 a un modulo preso prima dell'ingresso, né col `_token` nel corpo né con `X-CSRF-TOKEN`. Il 419 resta per i
browser che non mandano quell'header (Safari prima della 16.4) e per le richieste che non sono dello stesso sito. Quando il gettone si
controlla, Laravel accetta anche `X-XSRF-TOKEN`, letto dal cookie `XSRF-TOKEN`, che è del browser e non della scheda. Quindi la scheda di
Anna, premendo «Salva» dopo l'ingresso di Bruno, manda un invio valido di Bruno: a chiuderlo è «Resta poi Salva» (la sezione che segue: 409),
non un gettone nuovo.

- **Cosa diventa un 419 su una visita Inertia** (letto nel codice dei tre moduli il 17/10, non provato in un browser): il pacchetto non
  lo gestisce, e non ha Inertia. Senza una gestione del modulo il client mostra la pagina 419 di Laravel in una finestra.
  **zr-home**: con `app.debug` spento e una richiesta che non chiede JSON risponde con la sua pagina d'errore 419, che offre «ricarica» con
  l'indirizzo di provenienza (`PagineErrore`); non ricarica da sola. **zr-crm** (`bootstrap/app.php`): se lo slug del workspace della sessione
  è diverso da quello della pagina, risponde 409 con `X-Inertia-Location` verso l'ingresso di zr-home e si torna alla pagina di partenza; con
  la sessione dello stesso workspace resta il 419 di Laravel, e da una richiesta JSON i giri si fermano sul 419. **zr-board** non ha una
  gestione sua: tiene la pagina di Laravel (le sue `onHttpException` stanno su ricariche GET, che un 419 non lo prendono). È una scelta del
  modulo; il pacchetto non la cambia.
- **Da quale versione**: il gettone nuovo all'ingresso c'è da sempre (`regenerate(true)` dalla v0.2.0); la sessione chiusa, da v0.12.31;
  «Resta poi Salva», da v0.12.41.
- **Cosa provare** in un modulo: «Resta poi Salva» (Anna lascia una scheda con modifiche non salvate, entra Bruno, Anna preme «Salva»:
  409 e nessuna scrittura nel profilo di Bruno), e cosa vede la persona davanti a un 419 di una visita Inertia (un browser senza
  `Sec-Fetch-Site`, o un invio da un altro sito).

## La stessa persona: «Resta poi Salva» (da v0.12.41, #2136; acceso di default da #2146; sessione senza impronta = 409 da v0.12.58, #2201)

Il cookie di sessione è uno per browser. Se A lascia una scheda aperta e B entra da un'altra, una scrittura dalla scheda di A parte
col gettone di B, e i dati di A finiscono sotto il nome di B. La difesa è una sola, qui: ogni scrittura dice di chi è la pagina che
la manda, e il server lo confronta con la persona della sessione prima della rotta, senza chiamare il backoffice.

- `Persona::impronta()` è l'impronta della persona della sessione: 32 cifre esadecimali, un HMAC dell'id con la chiave dell'app. Né
  l'id né l'email escono; la stessa persona ha sempre la stessa impronta, quindi rientrare non fa perdere il lavoro di una scheda
  aperta. `null` senza sessione, o con la sessione aperta e `utente.id` assente, vuoto o non stringa. La pagina la riceve nelle props e la manda in `X-Zr-Persona` (`Persona::INTESTAZIONE`) su ogni
  richiesta che non legge.
- `SoloDallaPersona` entra da sé nei gruppi `web` e `api`, subito dopo la guardia, e **gira di default**: `zr-auth.persona.controllo`
  è **acceso di default** (#2146), senza nessuna riga nell'`.env` e anche con la config pubblicata prima di v0.12.41, così un server
  nuovo o un ripristino non lascia la difesa spenta senza che nessuno lo veda. L'`.env` serve solo a spegnerlo:
  `ZR_AUTH_PERSONA_CONTROLLO=false` (anche `0` e `off`). **Spento, il pacchetto lo scrive nel log** (un avviso con il nome della
  variabile, mai un dato della persona o della richiesta; al più uno all'ora per cache). ⚠️ Un modulo che ha ancora la sua copia
  e non è passato a questa **spegne il controllo PRIMA di aggiornare** a questa versione (`ZR_AUTH_PERSONA_CONTROLLO=false`), o le
  sue scritture sono 409; lo riaccende quando passa alla comune. Acceso, una scrittura (non GET, HEAD, OPTIONS) con l'impronta
  diversa, vuota o assente è **409 `{"errore":"persona_diversa"}`**: la rotta non gira, nessuna chiamata al backoffice, e il corpo
  non porta né l'impronta, né l'email, né l'id di nessuno. Un'intestazione ripetuta vale per tutte; il confronto è a tempo costante.
  Un **modulo HTML nativo** (`<form method="post">`, per uno scaricamento che il browser salva man mano che arriva: nessuna intestazione) porta
  la stessa impronta nel campo `_zr_persona` del corpo (`Persona::CAMPO`): vale **solo se l'intestazione manca**, solo come stringa, e mai dalla
  query; con l'intestazione presente, anche vuota, vale lei. Senza né l'una né l'altro è 409 come prima. Il CSRF resta quello di Laravel (`@csrf`).
  Senza sessione passa: la strada è quella della guardia. Con la sessione aperta e l'impronta che manca (`utente.id` assente, vuoto o
  non stringa) è 409 `persona_diversa` anche sulle rotte `:sempre`: non c'è una persona da confrontare (#2201).
- **«Esci» è esente**: chiudere la sessione è il lato sicuro, anche da una scheda rimasta su un'altra persona.
  `Route::post('esci', …)->withoutMiddleware(SoloDallaPersona::class)`.

Cosa fare della risposta lo decide il frontend: il 409 è JSON e non porta una destinazione (la pagina da cui parte la scrittura è
cosa sua), quindi **non è** il 409 di Inertia con `X-Inertia-Location` che manda all'ingresso: una visita di Inertia lo riceve come
risposta non valida (evento `invalid`), e il frontend ricarica la pagina, che si apre come chi è nella sessione; il client HTTP lo
riconosce da `errore === 'persona_diversa'`. Un modulo HTML intero non può portare l'intestazione: col controllo acceso quella
scrittura è sempre 409, e va fatta con una visita di Inertia o col client HTTP. Cambiare `APP_KEY` cambia tutte le impronte: le
schede aperte prendono il 409 una volta, e si ricaricano.

Il controllo riguarda le **rotte con la guardia**. Una pagina pubblica (`withoutMiddleware(ConGettone::class)`: l'accesso, la
registrazione) è la strada di chi entra, e un'altra persona deve poter entrare anche con una sessione aperta: non ha il 409. Una
rotta fuori dalla guardia che è un'azione della persona della sessione (il consenso ai documenti legali, l'ingresso da un link,
«Accetta l'invito») lo vuole con `->middleware(SoloDallaPersona::class.':sempre')`. Il metodo è quello vero della richiesta: un
POST con `_method=OPTIONS` non passa per un OPTIONS. Non è una difesa dal cambio di workspace: l'impronta è della persona, e la
scheda rimasta su un altro workspace della stessa persona la ferma il modulo con l'indirizzo (`w/{workspace}`), come oggi.

### Come passa ciascun modulo alla comune

Ognuno tiene la sua copia finché non passa, **con `ZR_AUTH_PERSONA_CONTROLLO=false` nell'`.env` e nel `phpunit.xml`/`.env.testing`** (acceso di default, le scritture dei suoi test senza `X-Zr-Persona` sarebbero 409), in una PR a sé, **col test delle due persone rifatto** (A apre la scheda, B entra, la
scheda di A scrive: 409 e niente scritto):

- **zr-home** (#2047, `PersonaDellaPagina`): la pagina smette di portare l'email (`Persona`, `encodeURIComponent`) e porta
  `Persona::impronta()` in `X-Zr-Persona`; si toglie il middleware e il confronto con l'email della sessione. Il rimando alla
  pagina e il dato flash `altra_persona` restano suoi, e le rotte di `ANCHE_FUORI_DALLA_GUARDIA` (consenso legale, link, invito)
  passano a `->middleware(SoloDallaPersona::class.':sempre')`. Le rotte della cornice di zr-core hanno il loro (`Persona`, email):
  è un altro lavoro di zr-core.
- **zr-board** (#2049, `StessaSessione`, `X-Board-Sessione`): il segno dei gettoni, che cambia a ogni ingresso, diventa l'impronta
  della persona, che cambia solo con un'altra persona (non più a ogni ingresso: il cambio di workspace lo ferma `NelWorkspace`, con
  l'indirizzo). Si toglie `StessaSessione::INTESTAZIONE` e il confronto; `CAMBIATA`
  (l'intestazione del rifiuto) e il ritorno alla pagina di prima restano suoi.
- **zr-crm** (#2048, `StessaPersona`, l'impronta dentro la versione di Inertia): l'impronta esce dalla versione e va in
  `X-Zr-Persona` su ogni richiesta che non legge (visite di Inertia e client HTTP, `app.tsx`); si toglie `StessaPersona::handle`
  e l'impronta di `HandleInertiaRequests::version`. L'export, un GET, non è coperto dalla comune: resta suo.

Il test del frontend, con le due persone:

```php
config(['zr-auth.persona.controllo' => true]);
apriSessione();                    // A
$diA = Persona::impronta();
// B entra nello stesso browser: Sessione::apri() con un'altra persona
$this->postJson('/scheda', [], [Persona::INTESTAZIONE => $diA])->assertStatus(409)->assertExactJson(['errore' => 'persona_diversa']);
```

## L'accesso con un provider (Google, LinkedIn, Facebook)

Tre metodi senza gettone, e nessun codice nuovo nel client: la pagina d'ingresso chiama `Api::senzaGettone()`.

```php
// 1. Quali bottoni mostrare: i provider accesi. Dice solo lo slug (google, linkedin-openid, facebook); il nome e il
//    bottone sono della pagina. Quando Zeiras ne accende uno, compare qui da solo.
$provider = Api::senzaGettone()->get('/v1/accessi/provider')['data'];            // [['provider' => 'google'], …]

// 2. La partenza: l'indirizzo a cui mandare la persona. Lo `stato` si lega al browser (un cookie di sessione) prima di
//    mandarla: al ritorno si controlla che sia lo stesso, PRIMA di chiamare il passo 3.
$partenza = Api::senzaGettone()->post("/v1/accessi/provider/{$slug}/autorizzazioni")['data'];   // url, stato, scade_il
session()->put('provider.stato', $partenza['stato']);
return redirect()->away($partenza['url']);

// 3. L'arrivo: il provider rimanda la persona a https://app.zeiras.com/auth/<provider>/callback con `code` e `state`.
//    Se lo `state` non è quello della sessione, la pagina non chiama nulla. Altrimenti:
try {
    $accesso = Api::senzaGettone()->post("/v1/accessi/provider/{$slug}", [
        'codice' => $request->query('code'),
        'stato' => $request->query('state'),
        'termini_accettati' => $request->boolean('termini'),     // solo se la persona è nuova
        // 'invito' => $codice,                                  // se la persona arriva da un invito (workspace.inviti.crea)
    ]);
} catch (ErroreApi $e) {
    // verifica_non_riuscita (ogni rifiuto: ripartire dal passo 2), registrazione_non_aperta, dati_non_validi su
    // #/termini_accettati (la persona nuova deve accettarli), servizio_non_disponibile (il provider non risponde),
    // non_trovato (provider spento), troppe_richieste
}
Sessione::apri($accesso['data']);                                 // come dopo accessi.crea: un accesso, senza workspace
$workspace = $accesso['data']['workspace_id'];                   // l'id del workspace dell'invito; null senza invito
```

Lo `stato` vale 10 minuti e una volta sola, anche se l'arrivo non riesce. Un'email che il provider non garantisce non
entra (`email_del_provider_non_verificata`), tranne con Facebook, che non la garantisce mai (#1587): per un'identità non ancora
collegata il passo 3 risponde `202` con `data.sospeso` e `data.scade_il` (nessun gettone) e alla casella dell'email parte un codice di
6 cifre. La pagina lo chiede alla persona e chiama `POST /v1/accessi/provider/facebook/conferme` con `{sospeso, codice}`, che risponde
come il passo 3 (`201`, accesso e gettone); `termini_accettati` e `invito` si mandano al passo 3 e il sospeso li ricorda. Chi ha già
l'identità Facebook collegata entra subito, senza codice. Nel finto il codice si legge con `$finto->ultimoCodice($email)`. Una persona che ha già un account con quell'email lo collega (e se l'email era da verificare diventa verificata, e la
sua vecchia password non vale più); una nuova nasce con l'email verificata, se la registrazione la ammette. Con un
`invito` la persona entra anche nel workspace dell'invito, e la risposta dice quale con `workspace_id` (sempre presente,
`null` senza invito; mai l'ultimo workspace della persona): il gettone resta quello dell'accesso, senza workspace, e quello
del workspace si chiede con `gettoni.crea`.

## Il client delle API

`Api::senzaGettone()`, `Api::persona()` (il gettone dell'accesso; se il frontend ha solo quello di un workspace, quello) e
`Api::workspace()` (il gettone del workspace) danno `get`, `post`, `patch`, `delete` e `tutti`: tornano il JSON della
risposta (`[]` per un 204). `tutti($percorso)` scorre le pagine di una lista a cursore (`successivo`), fino a 100.
`tutti()` lancia `BackofficeNonRisponde` se la lista supera le 100 pagine. Per una pagina che mostra una lista lunga c'è
`elenco($percorso, $query = [], $pagine = 100)`: legge a pagine da `limite` 100 (o quello della query) fino al tetto e torna un
`Elenco` con `elementi`, `tagliato` (la lista continuava oltre il tetto: la pagina dice «Mostrati i primi N elementi» invece
di «Zeiras non risponde») e `successivo` (il cursore da cui riprendere). Lancia ancora su un errore a metà, su una risposta
che non è una lista di /v1, su un `successivo` che non è testo o è vuoto e su un cursore già dato (anche quello da cui si
riparte): sono `BackofficeNonRisponde`. Gli errori di /v1 escono come da `get()` (`ErroreApi`, `GettoneRifiutato`): il 429 di
un freno a pagina 37 sale a chi chiama, com'è per `tutti()`. Il conto da mostrare è `count($elenco->elementi)`, non una costante:
con `limite` 25 il taglio arriva a 2.500.

- Ogni chiamata porta `Authorization: Bearer <gettone>`, `Accept: application/json` e `Accept-Language` = la lingua
  dell'app: senza gettone i testi degli errori arrivano in quella lingua. Timeout 5 secondi, connessione 2.
- `scrivi($verbo, $percorso, $corpo = [], $header = [])` è la scrittura (`post`, `patch`, `delete`) di cui servono gli header:
  torna `['stato' => int, 'etag' => ?string, 'annullamento' => ?string, 'corpo' => ?array]` (`corpo` `null` su un 204). Gli
  `$header` partono anche su un `delete` (`If-Match`), che non ha corpo. L'`etag` è la versione per il prossimo `If-Match`.
- `condizionale($percorso, $versione = null, $query = [])` è la GET del polling: manda `If-None-Match` con la `versione`
  (l'`etag` della risposta precedente, com'è) e torna `['stato' => 200|304, 'etag' => ?string, 'corpo' => ?array]`.
  Un 304 non è un errore: `corpo` è `null` e quello che hai è ancora valido. Gli errori sono quelli di `get()`; una
  `versione` che non è un entity-tag (`"abc"`, `W/"abc"`) lancia `InvalidArgumentException` senza chiamare.

  ```php
  // zr-board: il polling di una board. Il Redis di Zeiras è uno solo e senza evizione: poco, e sempre con un TTL
  $ultimo = Cache::get("board.$id");                       // ['etag' => …, 'corpo' => …] o null
  $r = Api::workspace()->condizionale("/v1/board/board/$id", $ultimo['etag'] ?? null);

  if ($r['stato'] === 200) {
      Cache::put("board.$id", $r, 300);                    // con un TTL, sempre
      $ultimo = $r;
  }

  return $ultimo['corpo'];                                 // 304: si serve ciò che si aveva
  ```

- `freni()` dice il residuo dei freni dopo l'**ultima** chiamata di quell'istanza, letto da `RateLimit-Policy` e `RateLimit`
  (draft IETF httpapi-ratelimit-headers): `?Freni`, con `freno($nome)` e `tutti()`; ogni `Freno` ha `nome`, la quota `q` e la
  finestra `w` in secondi della politica, il residuo `r` e i secondi `t` al ripristino (un valore che la risposta non dice è
  `null`). `null` vuol dire **nessun freno noto** (prima della prima chiamata, dopo una risposta senza le intestazioni o un
  backoffice che non risponde), mai residuo zero. Si legge anche dopo un errore: il `429` del freno porta il residuo. Un
  elemento che il client non legge si ignora, senza lanciare. Oggi le mandano le importazioni del CRM (#1894).

  ```php
  // zr-crm: prima del primo pezzo di «Importa», il freno regge il file?
  $api = Api::workspace();
  $api->post('/v1/crm/persone/importazioni', ['prova' => true, 'righe' => $primoPezzo]);
  $residuo = $api->freni()?->freno('scrittura_persona')?->r;   // null: non si sa
  ```

- **L'IP vero della persona (client registrato).** Le rotte senza gettone (`accessi.crea`, `utenti.crea`, le verifiche
  dell'email, il recupero della password, lo scambio dell'ingresso e i tre metodi dei provider) hanno i loro freni per IP: se il
  frontend non dice chi chiama, il backoffice vede il suo server (`127.0.0.1`) e tutte le persone di Zeiras dividono lo stesso
  secchio. Per dirlo, il frontend ha un nome e un segreto: `ZR_AUTH_CLIENTE` (`home`, `board`) e `ZR_BACKOFFICE_SEGRETO`, uno
  per frontend, che chi gestisce il server genera e che il backoffice ha uguale in `ZR_CLIENTE_<NOME>_SEGRETO`. Con i due, ogni
  chiamata senza gettone porta quattro header firmati (`Zr-Cliente`, `Zr-Ip`, `Zr-Istante`, `Zr-Firma`: l'HMAC-SHA256 di `zr1`,
  client, istante, metodo, percorso e IP, valida 30 secondi); senza uno dei due, o da un comando artisan o da un job in coda (Laravel lega lì una richiesta finta, `127.0.0.1`), non parte niente
  e la richiesta conta fra le anonime. Una firma che non torna è `401` `cliente_non_riconosciuto`, e il client lo lancia come `ErroreApi`
  (finisce nel log, senza il segreto), non come `GettoneRifiutato`: un frontend configurato male si vede, non rimanda in silenzio all'ingresso.
  Sui `POST` di `/v1/accessi…` (le strade che aprono un accesso: password, provider, codice, link) il client manda anche `Zr-Agente` (lo user-agent del browser, se è un testo da 1 a 512
  caratteri senza caratteri di controllo) e `Zr-Luogo` (`PAESE` o `PAESE;città`, la città con la percent-encoding, dalle intestazioni di Cloudflare `CF-IPCountry` e `CF-IPCity`), e la
  firma diventa `zr2`: gli stessi campi di `zr1` più, uno per riga, lo user-agent e il luogo (vuoto se manca). Le intestazioni di Cloudflare si credono **solo** se la richiesta viene da un
  proxy fidato (`trustProxies` sugli indirizzi di Cloudflare: `request()->isFromTrustedProxy()`) o se `ZR_AUTH_LUOGO_DA_CLOUDFLARE=true` (`zr-auth.luogo_da_cloudflare`, spento di default: per il frontend che prende l'IP da nginx con `real_ip_header CF-Connecting-IP` e non ha `trustProxies`; si accende solo se nginx tiene fuori chi non è Cloudflare, o chiunque scriverebbe il proprio luogo); senza, `Zr-Luogo` non parte. Senza nessuno dei due la firma è `zr1` come prima. Il backoffice
  ne ricava, per ogni accesso, `dispositivo` (browser e sistema ridotti: `Chrome 120`, `macOS`), `luogo` (`{citta, paese}`) e `ultimo_uso_il`, e li dà in `accessi.elenca`; non tiene
  né l'IP né lo user-agent intero. Il finto fa lo stesso (`accessi.elenca` ha le tre chiavi, `null` se non note).
  **Anche `Api::persona()` firma** (da v0.12.170): le rotte pubbliche vogliono la firma anche quando la richiesta porta un gettone. È il caso di
  `bookings.pubblico.*` letto con la sessione di un ospite, che col gettone vede il materiale e gli orari riservati a chi ha comprato: si chiama
  `Api::persona()->get('/v1/bookings/pubblico/…')`, senza altro. Le rotte che vogliono solo il gettone ignorano la firma. `Api::workspace()` non firma:
  non va usato su una rotta pubblica. Il finto, su una rotta pubblica che ha, rifiuta una richiesta con un gettone e senza firma; `bookings.pubblico.*`
  il finto non li ha.
  ⚠️ L'IP firmato è `request()->ip()` di Laravel: giusto solo se il frontend si fida dei soli proxy che lo precedono
  (Cloudflare, con `trustProxies` sui suoi indirizzi o `real_ip_header CF-Connecting-IP` in nginx). Con `trustProxies('*')` l'IP è
  quello che il browser scrive in `X-Forwarded-For`, e chi attacca sceglie il suo secchio; senza nessuna fiducia è l'IP del proxy,
  e molte persone dividono un secchio. Nei test, il finto riconosce il client `BackofficeFinto::CLIENTE` col segreto
  `BackofficeFinto::SEGRETO_DEL_CLIENTE` (`ZR_AUTH_CLIENTE=finto`, `ZR_BACKOFFICE_SEGRETO=<quello>`), e `ipVisti()` dice gli IP
  che il client ha dichiarato con una firma valida, per provare che passa quello della persona.
- Il percorso è sempre di `/v1` (`'/v1/io'`): un indirizzo intero non parte, perché il gettone va solo al backoffice.
- Un errore di `/v1` (RFC 9457, `application/problem+json`) diventa `ErroreApi`: si decide su `$e->codice`, e
  `$e->dettaglio` si mostra.
- Un **401** (gettone scaduto o revocato) diventa `GettoneRifiutato`: zr-auth chiude la sessione e rimanda all'ingresso,
  senza ripetere la chiamata.
- Un **403 `accettazione_richiesta`** (#1699: la persona non ha accettato la versione in vigore di un documento legale, e il
  backoffice le apre solo `legale.*`, `io.mostra` e l'uscita) è un `AccettazioneRichiesta`, un `ErroreApi` come gli altri: chi
  lo cattura lo legge da `$e->codice` e `$e->estensioni['mancanti']`. Se **nessuno lo cattura**, zr-auth manda la persona a
  `zr-auth.accettazione` (`ZR_AUTH_ACCETTAZIONE`, default `https://app.zeiras.com/legale/accetta`) con `?ritorno=<la pagina da
  cui è partita>`: l'indirizzo della richiesta se è una GET in https e di non più di 2000 caratteri, altrimenti la radice del
  frontend. Accettato, zr-home la rimanda lì (il filtro del `ritorno` è suo). Una richiesta JSON riceve `403`
  `{"codice":"accettazione_richiesta","mancanti":[…]}`, una visita di Inertia `409` con `X-Inertia-Location`; la sessione resta
  aperta e niente va nel log. La pagina dell'accettazione stessa non rimanda a sé stessa (stesso host e percorso, anche con la
  lingua davanti): risponde il `403` JSON. Ogni altro `403` è un `ErroreApi` che resta com'è.
- Un backoffice che non risponde, un trasporto che cade (anche dopo lo stato), un 3xx, un 5xx o una risposta senza JSON
  diventano `BackofficeNonRisponde`: mai una lista vuota, e mai un'eccezione del client HTTP che esce. Quando il client
  HTTP ha lanciato, la sua eccezione sta in `getPrevious()`: una `ConnectionException` se il trasporto è caduto prima
  dello stato o dopo un 2xx o un 3xx; dopo un 4xx o un 5xx, la `RequestException` che Laravel fa dalla risposta
  troncata, che porta quello stato e non il guasto. Un 3xx, un 5xx o una risposta senza JSON arrivati per intero non
  hanno un `getPrevious()`.
- Un redirect non si segue: un 307 rimanderebbe il corpo, una password compresa, al `Location`.

### Scaricare un file: `Api::scarica` e `Api::scaricaConPost`

Le risposte di `/v1` sono JSON, salvo l'esportazione CSV del CRM (`crm.persone.esportazione.mostra`, `crm.organizzazioni.esportazione.mostra`) e gli ZIP
delle esportazioni dei dati. `scarica` è la GET che le passa a flusso: stesso gettone, stessa firma, stessi errori delle altre chiamate (`ErroreApi`,
col `riprovaFra` di un 429; `GettoneRifiutato`; `BackofficeNonRisponde`), e restituisce uno `Scaricamento`. `scaricaConPost` è la stessa cosa con una
POST senza corpo, per il file che il backoffice dà una volta sola e il cui metodo è una POST perché consuma (`workspace.esportazioni.scaricamento.crea`):
nessuna query, stesso percorso dentro `/v1`, stessi errori (un 403 `conferma_richiesta` arriva prima del primo byte, e il file non si consuma).

```php
return Api::workspace()->scarica('/v1/crm/persone/esportazione', ['stato' => 'lead'])->comeRisposta();
return Api::workspace()->scaricaConPost("/v1/workspace/esportazioni/{$id}/scaricamento", 'zeiras-workspace-dati.zip')->comeRisposta();
```

Il secondo argomento di `scaricaConPost` è il nome del file che resta se il backoffice non ne manda uno che vale (ripulito come ogni nome: senza
cartelle, caratteri di controllo né a capo); senza, quello del tipo (`Scaricamento::NOMI_PREDEFINITI`, per uno ZIP `zeiras-i-miei-dati.zip`).

- Il backoffice tiene un tetto alle esportazioni che scorrono nello stesso momento (1 per persona, 2 per workspace, 2 su tutta l'istanza): oltre,
  `429` `troppe_richieste` con `riprovaFra`. Nei test `BackofficeFinto::attiva()->occupaEsportazioni()` lo simula; ruolo, app e filtri vengono prima.
- Il percorso sta dentro `/v1` (`/v1/…`, mai un segmento `..`), senza query (la query è il secondo argomento) e un redirect non si segue.
- Il corpo non sta mai tutto in memoria: `blocchi()` lo legge a pezzi, `comeRisposta()` lo passa al browser a pezzi. Il tempo massimo è
  `zr-auth.scarico` (60 secondi) e ogni lettura non aspetta più di `zr-auth.letture` (10 secondi): oltre, o se la connessione cade a
  metà, `BackofficeNonRisponde`. `comeRisposta()` non rilancia un errore dopo il primo byte (accoderebbe la pagina d'errore al file): lo
  scrive nel log e il file finisce lì, troncato.
- Il tipo è uno di `Scaricamento::TIPI` (oggi `text/csv`, `application/zip`, `application/pdf`, le immagini `image/png`, `image/jpeg`, `image/gif`, `image/webp` e
  `application/octet-stream`); un `text/html`, un SVG, un JSON o una risposta senza tipo non sono un file. Un'immagine si mostra nella pagina (`inLinea()` è vero,
  `Content-Disposition: inline`, per la copertina e il materiale di una vetrina di Bookings); un PDF, un CSV, uno ZIP e un `octet-stream` si salvano sempre (`attachment`).
- Il nome del file è ripulito (niente cartelle, caratteri di controllo, a capo; con l'estensione del tipo: `.csv`, `.zip`, `.pdf`, `.png`, `.jpg`, `.gif`, `.webp`; un `octet-stream`, come i file che una persona ha caricato, tiene il suo nome e la sua estensione, e `.bin` resta nel nome predefinito `file.bin` e si aggiunge a un nome che finisce con un'estensione che il backoffice rifiuta al caricamento),
  e `comeRisposta()` aggiunge `X-Content-Type-Options: nosniff` e `Cache-Control: no-store`.

### Caricare un file: `Api::caricaFile`

Un invio `multipart/form-data` con un solo file: la foto della persona (`io.foto.modifica`), la copertina e il materiale di una vetrina di Bookings.

```php
Api::persona()->caricaFile('/v1/io/foto', 'file', $byte, 'foto.jpg');                                              // una modifica (PATCH)
Api::workspace()->caricaFile("/v1/bookings/vetrine/{$id}/copertina", 'file', $byte, 'copertina.webp');             // una modifica
Api::workspace()->caricaFile("/v1/bookings/vetrine/{$id}/materiale", 'file', $pdf, 'scheda.pdf',
    ['titolo' => 'Scheda', 'visibilita' => 'prenotati'], 'POST', $chiave);                                          // una creazione, coi campi di testo
```

- `$campi` sono i campi di testo accanto al file. `$verbo` è `PATCH` (il default: va come `POST` con `_method=PATCH`, perché PHP riempie `$_FILES` solo per un POST) o `POST`
  (una creazione: niente `_method`); un altro verbo è `InvalidArgumentException`.
- `$chiave` è la `Idempotency-Key`: una nuova per ogni invio voluto dalla persona, la stessa per un suo rinvio.
- Gli errori sono quelli di ogni chiamata: un 422 sul pointer `#/file`, un 409 `limite_raggiunto` o `richiesta_in_corso`, un 429, arrivano come `ErroreApi`.
- Il finto (`BackofficeFinto`) risponde ai due metodi con il CSV dei suoi contatti e delle sue aziende, a proprietario e amministratore.

## Un agente di AI Board: `Api::agente()` (da #5552, F2b)

Per il servizio MCP di AI Board, che chiama il backoffice a nome di un agente: `Api::agente($chiave, $ip)`. `$chiave` è la chiave `zg_` che l'agente ha presentato al servizio; `$ip`
è l'IP vero di chi ha chiamato il servizio, che parte nell'header `X-Zeiras-Client-Ip`: il backoffice lo legge solo se la richiesta viene dall'indirizzo interno del servizio, e lo confronta con
le provenienze consentite della chiave (`403` `provenienza_non_consentita`). Nessuna sessione e nessuna firma del browser: né il gettone della persona né `Zr-Firma`.

```php
Api::agente($chiave, $ipDelClient)->get('/v1/aiboard/agente');
```

- Un `401` (chiave revocata, scaduta, sconosciuta) è un `ErroreApi`, non `GettoneRifiutato`: non c'è una sessione da chiudere né un ingresso a cui rimandare; la traduzione per l'agente la fa il servizio.
- Un `429` porta il `Retry-After` (i freni sono per chiave e per IP) e un `403` `ambito_non_consentito` dice che il metodo non è di quelli dell'agente.
- Una chiave vuota o un IP che non è un indirizzo (un nome, una lista, un CIDR, un a capo) non partono: `InvalidArgumentException`.

## Lo staff di Zeiras: `Api::staff()` (da #2911, F1)

Per il frontend dello staff (zr-superadmin), che chiama i quattordici metodi `staff.*` di `/v1/staff/*`. Il backoffice li vuole dal client `superadmin` e a **ogni**
chiamata: la firma dei quattro header (`Zr-Cliente`, `Zr-Ip`, `Zr-Istante`, `Zr-Firma`, come sopra; `zr1`) parte sempre, anche col gettone.

- Le variabili le legge zr-auth dall'ambiente del modulo: `ZR_AUTH_CLIENTE=superadmin` (`zr-auth.cliente`), `ZR_BACKOFFICE_SEGRETO` (`zr-auth.segreto`, il segreto del client
  `superadmin`: lo mette zr-devops nel `.env`) e `ZR_API_URL`, che resta `https://api.zeiras.com`.
- `Api::staff()` senza gettone: `staff.accessi.crea`, `staff.accessi.verifica.crea`, `staff.inviti.accettazione.crea`. `Api::staff($gettone)` col gettone dello staff, o di
  enrolment per `staff.totp.*`. Il gettone lo tiene il modulo nella sua sessione lato server (mai in HTML, nei props o in un cookie): non sta nella sessione della persona di
  zr-auth. Un gettone vuoto è `InvalidArgumentException`.
- Gli errori: `gettone_assente` e `gettone_non_valido` sono `GettoneRifiutato` (il modulo rifà l'ingresso dello staff); `secondo_fattore_non_valido` e `invito_non_valido`
  (401 anch'essi) sono `ErroreApi`: un codice sbagliato non chiude niente. `cliente_non_riconosciuto` resta `ErroreApi`: è il modulo configurato male.
- La persona dello staff rigenera i propri codici di recupero (`staff.totp.codici-di-recupero.crea`, #3443) con `Api::staff($gettone)->post('/v1/staff/totp/codici-di-recupero', ['codice' => $codice])`: `201` con dieci codici nuovi, in chiaro una volta sola; un codice sbagliato o l'ultimo passo già usato è `401` `secondo_fattore_non_valido` (`ErroreApi`; conta su un freno suo, cinque tentativi in un'ora per gettone, poi `429` `troppe_richieste` anche per il codice giusto: non su quello dell'accesso); per ogni riga dello staff che non è di prova (login normale, #3445) è `404` `non_trovato`. Il finto accetta il codice `000000`, a un passo di 30 secondi di distanza dall'ultimo usato.
- L'esportazione del registro (`staff.registro.esportazioni.crea`, CSV) è `Api::staff($gettone)->scaricaConPost('/v1/staff/registro/esportazioni', corpo: [...filtri])`.
- Il finto (`BackofficeFinto`) ha tutti i quattordici metodi, con le regole che un controller dello staff deve rispettare: lo stesso primo passo per chiunque (R16), i
  freni (5 primi passi per email e 20 per IP in 15 minuti, 5 codici per sfida, 10 per persona in 24 ore, 5 tentativi per invito, 5 codici di enrolment), il TOTP `000000`
  (`BackofficeFinto::CODICE_TOTP_DELLO_STAFF`) che vale per **un passo di 30 secondi alla volta** (`Carbon::setTestNow` per andare avanti), i dieci codici di recupero una volta
  sola, il gettone dello staff (8 ore, 30 minuti senza chiamate) e quello di enrolment (15 minuti, solo `staff.totp.*`), i ruoli (403), il perimetro `solo_uat` (404 fuori da
  `uat+…@castroandpartners.com`), l'ultimo superadmin e il registro. Il test prepara le persone con `staffDi($persona, $ruolo, $conTotp, $soloUat)`, prende l'invito con
  `ultimoInvitoDelloStaff($email)` o `invitoDelloStaff($staff)` e i codici di recupero con `codiciDiRecuperoDelloStaff($staff)`; `registroDelloStaff()` dice le righe scritte.
  `fallisciLoStaff($operazione, $codice)` fa rispondere la prossima chiamata di un metodo `staff.*`, superata la guardia, con un errore del catalogo, una volta: per i rami
  che il finto non raggiunge da solo (`ultimo_superadmin` si produce solo con due richieste in gara; `servizio_non_disponibile`). Non modella la catena di hash del registro,
  la posta, l'avviso ai superadmin, i freni di 600 richieste l'ora per gettone e di 30 esportazioni l'ora, né il controllo del client: il finto accetta il solo nome `finto`
  (`ZR_AUTH_CLIENTE`) da qualunque IP, mentre il backoffice vero vuole `superadmin` e uno `Zr-Ip` della VPN: un modulo configurato male lo scopre in produzione.
  Il gettone che il backoffice rifiuta con 401 (`gettone_assente`, `gettone_non_valido`) è `GettoneRifiutato`: **il modulo dello staff lo cattura lui**, perché il rendering di
  default chiude la sessione della persona e rimanda al suo ingresso; un gettone del tipo sbagliato è invece un 403 `permesso_negato` (`ErroreApi`).

### Lo staff entra con il login normale di Zeiras (da #3445)

Admin (zr-superadmin) non ha più password né codice a due fattori propri: la persona entra da zr-home come per ogni modulo, e la lista è chiusa e la tiene il backoffice.

- **La partenza**: `Ingresso::versoStaff()` (302 a `ZR_HOME_URL/ingresso/staff` con `app=admin`, `state` e `sfida`; `ZR_APP` dev'essere `admin`, altrimenti `LogicException`). Il ritorno è lo
  stesso ricevitore degli altri ingressi (`/ingresso/ritorno`): scambia il codice di `ingressi.staff.crea` col verificatore e apre la sessione dello staff. Lo scambio lo firma il client
  `superadmin` e nessun altro (`ZR_AUTH_CLIENTE=superadmin`): un altro client, un verificatore sbagliato o una riga tolta fra il codice e lo scambio sono la stessa pagina d'errore.
- **La sessione**: `Sessione::entraStaff()` la apre da una sessione vuota; `Sessione::staff()` dà `gettone`, `scade_il`, `inattivita_scade_il`, `id`, `nome`, `cognome`, `email` e `ruolo`
  (lo schema `StaffAccesso`), o `null` per ogni altra sessione. Il gettone è **dello staff**: `Api::persona()` e `Api::workspace()` non lo mandano mai, `Api::staff(Sessione::staff()['gettone'])` sì.
  `Sessione::utente()`, `workspace()` e `ruolo()` sono `null`.
- **Il finto**: `ritorno('admin', $indirizzo)` per il ritorno di admin (senza, `ingressi.staff.crea` è 503); `staffDaiDomini(['lucianocastro.com'], 'supporto')` per chi entra la prima volta dal
  dominio (per default nessuno); `ingressoDelloStaff($staff|$email)` dà il gettone di una persona dello staff senza fare il giro. Il vecchio ingresso (`staff.accessi.crea` e `.verifica.crea`,
  `staff.inviti.accettazione.crea`, `staff.totp.*`) vale solo per le persone di prova (`staffDi(..., soloUat: true)`): per ogni altra riga il secondo fattore, l'invito e l'enrolment sono 404
  e il primo passo dà una sfida inventata. `staff.crea` non manda l'invito (un account che non c'è è 404), e le persone dello staff non portano più `totp_confermato` né `totp_confermato_il`.

## L'ingresso da zr-home: la partenza e il ricevitore

Un modulo non ha una pagina di accesso sua: la persona entra da zr-home e torna con un codice monouso. zr-auth fa le due
metà del modulo. Il protocollo (codice con PKCE, S256) lo fanno `ingressi.crea` (zr-home) e `ingressi.scambio.crea` (il
ricevitore); il modulo non lo scrive.

```php
// La partenza: una pagina del modulo (pubblica o no) che manda la persona a entrare nel workspace, per slug.
Route::get('entra/{workspace}', fn (string $workspace) => Ingresso::verso($workspace))->withoutMiddleware(ConGettone::class);
```

`Ingresso::verso($slug)` risponde 302 a `ZR_HOME_URL/ingresso?app=<ZR_APP>&workspace=<slug>&state=<state>&sfida=<sfida>`.
`state` (43 caratteri) e verificatore (64, `[A-Za-z0-9._~-]`) nascono lì e stanno **solo** nella sessione del modulo;
`sfida` è `base64url(SHA-256(verificatore))`, 43 caratteri. Il verificatore non esce mai: né nell'indirizzo, né in un
header, né in un log. La risposta ha `Cache-Control: no-store` e `Referrer-Policy: no-referrer`. Una partenza nuova prende
il posto della precedente.

Il ricevitore è la rotta `GET /ingresso/ritorno` (config `zr-auth.ricevitore`), che zr-auth registra da sé, **senza la
guardia**: è il valore che chi gestisce il backoffice mette in `ZR_RITORNO_<CODICE>` (`https://<modulo>/ingresso/ritorno`).
Riceve `codice` (43 caratteri `[A-Za-z0-9_-]`) e `state` (al più 512, `[A-Za-z0-9._~-]`):

- è un GET e basta (gli altri metodi sono 405) e solo dallo stesso sito: un `Sec-Fetch-Site` diverso da `same-site`,
  `same-origin` o `none`, o un `Origin` che non è né il modulo né zr-home, non apre la sessione né tocca la partenza della
  persona;
- lo `state` deve essere quello della partenza (`hash_equals`) e vale una volta; `state` e verificatore escono dalla
  sessione a ogni ritorno che li tocca, anche se lo scambio fallisce;
- **un ritorno rifiutato brucia il codice.** Per ogni motivo del rifiuto (altro sito, `state` assente, diverso o fuori forma,
  nessuna partenza in sessione) il ricevitore, se il `codice` ha la forma giusta, fa uno scambio a vuoto
  (`ingressi.scambio.crea`) con un verificatore casuale di 64 caratteri: il backoffice lo tratta come «verificatore
  sbagliato» e consuma il codice, così chi ha mandato la persona qui con una sua sfida (e ha il suo verificatore) non
  può scambiarlo se l'indirizzo trapela, nei 60 secondi in cui varrebbe. Un `codice` che non ha la forma non parte nemmeno
  verso il backoffice; un 429, un 5xx o il trasporto che cade nello scambio a vuoto non cambiano la risposta alla persona
  (la stessa pagina d'errore, gli stessi header) e non sono mai `BackofficeNonRisponde`;
- lo scambio (`ingressi.scambio.crea`) dà il gettone del workspace: la sessione si apre con `Sessione::entra()` e la
  persona torna a `Sessione::ritorno(url(config('zr-auth.dopo')))`: la pagina che la guardia ricordava, se è del modulo,
  senza `codice` né `state`; mai un indirizzo che viene dalla richiesta;
- ogni ritorno che non vale (stato diverso, codice rifiutato `verifica_non_riuscita`, freno `429`, forma sbagliata) va alla
  **stessa** pagina d'errore (`ZR_AUTH_ERRORE`, senza: la pagina d'accesso), che a chi arriva da fuori non dice il perché;
- un guasto del backoffice (5xx, trasporto che cade, risposta senza la forma di un gettone) è `BackofficeNonRisponde`:
  mai una sessione a metà.

### Il cliente che non è in nessun workspace: `Ingresso::versoCliente()` (da #3324)

Chi prenota su Bookings non è membro di nessun workspace: entra con l'accesso standard di Zeiras e torna al modulo con una
sessione sua. La partenza non ha argomenti, e il modulo non scrive né PKCE né scambio:

```php
Route::get('entra', fn () => Ingresso::versoCliente())->withoutMiddleware(ConGettone::class);
```

`Ingresso::versoCliente()` risponde 302 a `ZR_HOME_URL/ingresso/cliente?app=<ZR_APP>&state=<state>&sfida=<sfida>`: gli stessi
`state`, verificatore e `sfida` di `verso()`, con le stesse intestazioni, e niente altro nell'indirizzo. La scelta che il
modulo ha davanti (la sala, la pagina) non passa di qui. zr-home chiama `ingressi.clienti.crea` e rimanda al ricevitore di
sopra, lo stesso `GET /ingresso/ritorno`: il ricevitore scambia il codice e apre la sessione con `Sessione::entraCliente()`.

- `Sessione::utente()` è la persona; `Sessione::workspace()` e `Sessione::ruolo()` sono `null`, `Sessione::accesso()` anche.
- Il gettone è quello **ristretto** del cliente e sta dove sta quello dell'accesso: `Api::persona()` lo manda, e il backoffice
  lo accetta solo sui metodi del cliente (`io.*` della persona, le sue prenotazioni, l'uscita). `Api::workspace()` non c'è.
  L'uscita (`accessi.corrente.elimina`) chiude solo quel gettone, non l'accesso di zr-home.
- Il gettone che torna dev'essere quello della partenza: una partenza del cliente con il codice di un workspace, o una
  partenza in un workspace con il codice di un cliente, non apre niente e va alla pagina d'errore.
- `ConGettone` lascia passare la sessione del cliente: non la rimanda a un workspace.

Nei test: `BackofficeFinto::attiva()->ritorno('bookings', 'https://<modulo>/ingresso/ritorno')`, una persona,
`Ingresso::versoCliente()`, poi `ingressi.clienti.crea` del finto con la `sfida` della partenza e un GET al `ritorno` che dà.
Un esempio per intero: `tests/Feature/IngressoClienteTest.php`.

Il ricevitore non ha la guardia, e il test del frontend lo nomina fra le rotte pubbliche:

```php
expect(Rotte::senzaGuardia(['GET ingresso/ritorno']))->toBe([]);
```

**Il codice di un «Accedi come» (#3386).** Non viaggia mai in un indirizzo: la pagina di zr-superadmin lo consegna con un **POST** auto-inviato (corpo form `codice`) allo
stesso percorso del ricevitore (`zr-auth.ricevitore.assistenza`). Lo scambio vuole una richiesta del browser dello stesso sito: `Sec-Fetch-Site: same-site` e `Origin` quello di
zr-superadmin (`ZR_ADMIN_URL`, default `https://admin.zeiras.com`), senza barra finale: `Origin: null` e `Origin` assente non valgono (#3410). La pagina di zr-superadmin che consegna il
codice deve avere `Referrer-Policy: origin` (non `no-referrer`: il browser manderebbe `Origin: null`); una pagina senza quella policy non entra più. Un altro sito o una
navigazione diretta non aprono niente e il codice si brucia (un client fuori dal browser le intestazioni le scrive come vuole: contro un codice trapelato valgono «mai in un indirizzo», i 60 secondi e il monouso). Senza CSRF (arriva da un altro sito per costruzione). La risposta è un `303` a un indirizzo pulito, con `no-store` e
`no-referrer`. Un GET col codice e senza `state` non scambia niente e brucia il codice. Il modulo non fa niente: la rotta la registra zr-auth con il ricevitore (con `'ricevitore' => null` non c'è), e
`Rotte::senzaGuardia()` non la elenca, quindi il test del frontend non cambia. L'ingresso parte sempre da una sessione vuota (#3394): il gettone vero della stessa persona non resta accanto a quello di assistenza.

Un frontend che l'ingresso lo fa altrove (zr-home, che lo *dà* ai moduli e non lo riceve) mette `'ricevitore' => null` nella
config pubblicata: zr-auth non registra nessuna rotta, `Rotte::senzaGuardia()` non nomina `GET ingresso/ritorno`, e il
pacchetto si avvia anche senza `ZR_APP` (che serve solo a `Ingresso::verso()`).

Nei test del modulo il giro intero si fa col finto, senza un `Http::fake` per lo scambio:
`BackofficeFinto::attiva()->ritorno('pm', 'https://<modulo>/ingresso/ritorno')`, un workspace con `attivaApp($workspace, 'pm')`,
`Ingresso::verso()`, poi `ingressi.crea` del finto con la `sfida` della partenza (è ciò che fa zr-home) e un GET al `ritorno`
che dà, con `codice` e `state`. Un esempio per intero: `tests/Feature/IngressoTest.php` di questo repo.

## «Accedi come»: l'ingresso di assistenza (da #2914, F4)

Lo staff entra nell'app di una persona per assisterla: `staff.utenti.impersonificazioni.crea` (lo chiama il modulo dello staff con `Api::staff($gettone)`) dà un codice monouso
di 60 secondi e il `ritorno` dell'app; il browser dello staff va a `ritorno?codice=…`. Il ricevitore di questo modulo lo riconosce da una cosa sola: **non c'è `state`**. Lo
scambia con `ingressi.scambio.crea` **senza `verificatore`** (il codice nasce dallo staff e il modulo non ha un verificatore da cui partire: la legatura è al client firmato
dell'app) e apre la sessione del workspace dell'assistenza, come un ingresso qualunque. Il gettone è di assistenza: vale al più quattro ore, si ferma dopo trenta minuti senza
chiamate (401 `gettone_non_valido`, che il modulo gestisce come ogni gettone che non vale) e apre meno di quel che aprirebbe la persona: ogni metodo che non marca `x-assistenza`
è 403 `azione_non_consentita_in_assistenza` (il supporto è di sola lettura). Un codice ordinario senza `state` non apre niente e si consuma; uno con uno state sbagliato, o da
un altro sito, anche.

Il modulo che mostra la fascia «stai assistendo…» la legge con `Api::persona()->get('/v1/accessi/corrente')`: `impersonificazione` è `null` per ogni altro gettone, e per
l'assistenza `{id, scade_il, sola_lettura, utente: {nome, cognome, email}}` (la persona assistita, mai chi la assiste). Il «Termina» è `Api::persona()->delete('/v1/accessi/corrente')`
(204): chiude l'assistenza e il suo accesso, e la sessione del modulo si chiude come dopo ogni uscita. Il finto ha i tre metodi (`staff.utenti.impersonificazioni.crea`,
`staff.impersonificazioni.elimina`, `accessi.corrente.mostra`), lo scambio senza verificatore per il solo client dell'app, i metodi che l'assistenza apre, i trenta minuti e la
riga nel registro dello staff a ogni chiamata ammessa (`registroDelloStaff()`, con `impersonificazione_id`); la persona assistita non vede l'assistenza in `accessi.elenca`.
Non ha il comando che chiude le assistenze ferme: un gettone fermo da trenta minuti è 401 e basta.

## La guardia, e il suo test

`ConGettone` entra da sé nei gruppi `web` e `api`: senza una sessione col gettone, una pagina rimanda all'ingresso; una
visita di Inertia riceve 409 con `X-Inertia-Location`; una richiesta JSON 401. Un GET di navigazione ricorda la pagina chiesta
(`url.intended`, l'indirizzo della richiesta); un'immagine o un fetch bloccati (`Sec-Fetch-Dest` diverso da `document`, salvo una visita di Inertia; senza l'intestazione, un `Accept` che non chiede HTML) rimandano all'ingresso e non ricordano niente, così dopo l'accesso non si torna al file di una foto (`Ritorno::eUnaNavigazione`); una scrittura (POST, PUT, PATCH, DELETE) ricorda solo la pagina da cui è partita,
dal `Referer` a condizioni strette (sotto, «Il ritorno dopo una scrittura»); HEAD non ricorda niente.

### Il gettone si ricontrolla a ogni richiesta, e un secondo login chiude il primo (#5652)

«Esci» da un modulo chiude l'accesso nel backoffice, e con lui ogni gettone che ne discende. Una pagina di un altro modulo, però, si
rendeva comunque dalla sua sessione finché non chiamava `/v1`. Da questa versione, **senza nulla da fare nei moduli**:

- `ConGettone` chiede al backoffice `accessi.corrente.mostra` a **ogni** richiesta (nessuna cache, una chiamata per richiesta) per la sessione di una
  persona. Un 401 è `GettoneRifiutato`: la sessione si chiude e la persona va all'ingresso (pagina 302, Inertia 409, JSON 401), mai la pagina resa. Un
  backoffice che non risponde, o un altro errore, non è una revoca: la pagina procede (l'errore va nel log, senza il corpo) e le sue chiamate falliscono da sole.
  L'ospite, il cliente e lo staff non si controllano: il loro gettone è ristretto e non legge quel metodo.
- `Sessione::apri()` con una sessione di persona già aperta chiude **prima** l'accesso che sostituisce (`accessi.corrente.elimina` col gettone di prima).
  Senza, il secondo login lasciava vivo il primo accesso e i gettoni dei suoi moduli (24/12: tre login con password in quattro minuti, e Bookings ancora
  dentro dopo l'uscita dal CRM). Un errore di quella chiusura non ferma il login nuovo.
- `ZR_AUTH_RIVALIDA=off` (o `0`; **non** `false`: nel `<env>` di `phpunit.xml` PHPUnit passa `false` come stringa vuota, e vuoto vuol dire acceso) spegne il controllo a ogni richiesta, **solo** con `APP_ENV=testing` (in ogni altro ambiente è ignorato e il log avvisa una volta all'ora), e **solo** per le prove di un modulo la cui `Http::fake` stretta non lo conosce: il backoffice
  finto di zr-auth risponde già a `accessi.corrente.mostra`. In produzione resta acceso.
- La rivalidazione ha un tetto di tempo suo, `zr-auth.rivalida_timeout` (un secondo, timeout e connessione), e non blocca: un backoffice che non risponde, un 5xx, un 403 (`accettazione_richiesta`) o un 429 non sono una revoca e la pagina procede (un 403 e un 429 non scrivono nel log, gli altri errori sì); è lecito solo perché ogni dato passa da `/v1` col gettone, e la prima chiamata con un gettone revocato dà 401 e chiude la sessione.

Dopo l'accesso si torna lì con `Sessione::ritorno()`, **al posto di `redirect()->intended()`**, che manderebbe la persona
a qualunque indirizzo ci sia in `url.intended`, anche di un altro sito:

```php
// Dopo Sessione::apri() (ed entra()): la pagina ricordata, se ha lo schema, l'host e la porta di questa richiesta; se no
// (un altro host, «//altro.host/», http:// al posto di https://, nessun ritorno) la pagina predefinita del modulo.
// Il ritorno esce dalla sessione: vale una volta.
return redirect(Sessione::ritorno(route('bacheca')));
```

Una pagina pubblica (l'accesso, la registrazione) se la toglie, e il test del frontend la nomina:

```php
Route::get('accedi', …)->withoutMiddleware(ConGettone::class);

// tests/Feature/RotteTest.php del frontend (spec S01, prova 11)
expect(Rotte::senzaGuardia(['GET accedi', 'POST accedi']))->toBe([]);
```

`GET up` è già un'eccezione. E per la prova 8: `Zeiras\Auth\Testing\Gettone::assenteDa($this->get('/dashboard'))`.


### La sessione di chi non è entrato resta piccola (da v0.12.104, corretta in v0.12.105, zr-pm 25/10)

Un GET anonimo con una query lunga scriveva in Redis una sessione di ~25 KB per due ore: la guardia ricordava `fullUrl()` in
`url.intended` e StartSession di Laravel aggiunge `_previous.url` a ogni GET. Redis è uno per tutta Zeiras (256 MB, `noeviction`):
~10.000 richieste fermavano tutti i siti. Ora:

- `url.intended` di un GET è **l'indirizzo della richiesta, con la query solo se percorso e query insieme stanno in 512 byte**
  (`Ritorno::TETTO_PERCORSO_E_QUERY`); oltre, **il solo percorso** (`Ritorno::dallaRichiesta`). La 0.12.104 toglieva la query
  sempre e rompeva il ritorno di `/ingresso?state=&sfida=` dei moduli e dei collegamenti delle email (`?esportazione=<id>`):
  la 0.12.105 li ripristina. Un percorso più lungo di 300 byte, con byte di controllo, spazi, barre rovesciate, `//` o `.`/`..`
  non si ricorda (e cancella un ritorno ricordato prima): dopo l'accesso si va alla pagina predefinita. Il ritorno è quello di
  `fullUrl()`: senza la barra finale (`https://app.zeiras.com`, non `…/`).
- `StartSession` di Laravel scrive `_previous.url = fullUrl()` a ogni GET: zr-auth lo sostituisce **da sé nel gruppo `web`**, nello
  stesso posto, con una sottoclasse (`AvviaLaSessioneSenzaQuery`). Per chi non ha una sessione aperta `_previous.url` segue la
  stessa regola di `url.intended`, o non si scrive se il percorso non vale; il ricevitore dell'ingresso ha sempre il solo
  percorso, perché il suo `?codice=&state=` non resta nella sessione di chi è appena entrato. Il frontend non aggiunge niente (se ha
  già una sua `StartSession` nel gruppo, zr-auth non la tocca). Chi è entrato non cambia.

### Il ritorno dopo una scrittura (da v0.12.42, #2043)

Una scrittura (POST, PUT, PATCH, DELETE) che trova la sessione scaduta non perde la pagina da cui è partita: la guardia ricorda,
al posto dell'indirizzo della richiesta, la pagina dal `Referer`, a condizioni strette (`Ritorno::dalReferer`). Si tiene il solo
percorso con la query, rimesso sull'origine della richiesta, e solo se il `Referer` ha **la stessa origine** (schema, host e porta,
senza utente) e il percorso sta sotto `/w/<slug>/` del workspace della richiesta (il parametro di rotta `{workspace}`). Ogni altro
`Referer` — un altro sito, un altro workspace, `//`, una barra rovesciata, un percorso che risale (`..`, anche codificato), un
carattere di controllo, più di 2000 caratteri — non ricorda niente, e dopo l'accesso si va alla pagina predefinita; un ritorno
ricordato prima non vale per questa scrittura. I parametri di `zr-auth.ritorno.senza_query` (`q`, `scelta`: testo cercato) non
entrano nel ritorno. HEAD non ricorda niente; una richiesta JSON senza Inertia resta 401.

Si torna con un GET, con `Sessione::ritorno()` (un 302: mai un 307 o 308, che rimanderebbero il corpo): la scrittura
**non si ripete** e ciò che la persona aveva scritto non si tiene. Della query si tolgono le coppie dei parametri di `senza_query` e il resto
resta com'era (chiavi, ordine, doppioni, parentesi), con i byte fuori dall'alfabeto di una query percent-codificati.

Chi risponde prima della guardia non ne riceve niente da sé: in zr-crm `NelWorkspace` risponde a sessione assente prima di
`ConGettone`, quindi la guardia ricorda il `Referer` solo dopo un `GettoneRifiutato` e per `POST w/{workspace}/esci`. La copia di
zr-crm (`NelWorkspace::dovEri`, usata anche dal 419 e da `StessaPersona`) si **sostituisce** con `Ritorno::dalReferer($richiesta,
$slug)` in quei punti, in una PR a sé; zr-board, che risponde prima della guardia e non ricorda le scritture, può fare lo stesso.
Con la guardia, «Esci» da una pagina con la sessione scaduta ricorda la pagina dove si è premuto: dopo l'accesso si torna lì. Per un
GET la guardia ricorda ancora l'indirizzo com'è (la query compresa).

## Gli eventi del backoffice: il ricevitore

Il backoffice consegna ogni evento di un workspace al modulo che ha l'app attiva: un `POST` firmato con Standard Webhooks,
su un indirizzo che chi gestisce il backoffice ha in configurazione. zr-auth ne è il ricevitore: verifica la firma, scarta
i doppioni e dà l'evento al modulo come evento di Laravel. **È opt-in**: senza `zr-auth.eventi.percorso` il pacchetto non
registra nessuna rotta.

```php
// config/zr-auth.php del modulo
'eventi' => [
    'percorso' => '/webhook/backoffice',   // POST; senza, nessuna rotta
    'segreto' => env('ZR_EVENTI_SEGRETO'), // whsec_ e da 24 a 64 byte in base64: lo stesso dell'.env del backoffice
    'tolleranza' => 300,                   // secondi di scarto fra l'evento e l'ora del modulo, nei due versi
    'doppioni' => 300,                     // quanto si ricorda un webhook-id già visto
],
```

```php
use Illuminate\Contracts\Queue\ShouldQueue;
use Zeiras\Auth\Eventi\EventoDelBackoffice;

final class RiceviEvento implements ShouldQueue
{
    public function handle(EventoDelBackoffice $evento): void
    {
        // $evento->id, ->type, ->subject, ->sequence (la stringa di 12 cifre), ->data (array), ->time, ->corpo (tutto il JSON)
    }
}
```

La rotta si chiama `zr-auth.eventi`, risponde solo a `POST`, sta nel gruppo `api` (nessun CSRF, nessuna sessione) e **non ha
la guardia del gettone**: chi chiama è il backoffice, e la firma fa da guardia. Il test del frontend la nomina fra le
pubbliche: `Rotte::senzaGuardia(['POST webhook/backoffice'])`.

**Cosa fa il ricevitore.** Tutto sul corpo come è arrivato, mai ricodificato: la firma è l'HMAC-SHA256 di
`webhook-id.webhook-timestamp.corpo`, confrontata a tempo costante con ogni firma `v1,…` dell'header; un'altra versione non
conta. Un istante a più di `tolleranza` secondi, nei due versi, non vale. Ogni rifiuto per la firma, l'istante o gli header
mancanti è lo stesso `401` (`{"status":401}` come `application/problem+json`, senza un motivo). Un corpo firmato bene che
non è un evento (un oggetto con `id` e `type` stringhe e `data` oggetto) è un `400` e non brucia l'id. Un evento verificato
è un `204` senza corpo.

**I doveri di chi riceve.**

- **La firma prima di tutto.** Niente si fa su un evento che non l'ha: lo fa il ricevitore, e il modulo non legge mai il corpo
  da un'altra strada.
- **Il `204` subito, il lavoro dopo.** La rotta risponde quando gli ascoltatori sincroni hanno finito, e il backoffice aspetta
  poco: l'ascoltatore va in coda (`ShouldQueue`) e fa il lavoro lì. Se un ascoltatore sincrono lancia, la rotta risponde
  `5xx`, il pacchetto toglie il marcatore del doppione e il backoffice riprova: l'evento non si perde per un guasto del modulo.
- **I doppioni.** Lo stesso `webhook-id` entro `doppioni` secondi è un `204` senza passare l'evento di nuovo (`Cache::add`
  sulla cache del modulo, con un tempo: mai una chiave senza). Il tempo non è mai meno del doppio di `tolleranza`, perché
  una firma vale fino a `tolleranza` secondi dopo un istante che può stare `tolleranza` secondi nel futuro. La cache del
  modulo dev'essere una vera (Redis, database): con `array` o `null` i doppioni non si ricordano. Oltre quel tempo, o con un
  altro `webhook-id`, l'ascoltatore deve reggere un evento già trattato: lo riconosce da `sequence`.
- **L'ordine e i buchi.** Gli eventi di un workspace hanno un `sequence` che cresce, ma arrivano in qualunque ordine e
  qualcuno può mancare. Il modulo tiene l'ultimo `sequence` trattato per workspace, non applica un evento più vecchio e, se
  vede un buco, rilegge.
- **Il recupero.** Si rilegge col gettone del workspace: `GET /v1/eventi?dopo=<ultimo sequence trattato>` (`eventi.elenca`),
  a pagine. Se risponde `410` `cursore_scaduto` (l'evento dopo è più vecchio di 30 giorni, o `dopo` sta oltre l'ultimo), il
  modulo rilegge tutto ciò che gli serve dal suo stato e riparte da `eventi.ultimo.mostra`.
- **Un tipo mai visto, un id sconosciuto.** Un `type` nuovo arriva invariato, e un `eliminata` di un id che il modulo non ha
  non è un errore: il pacchetto non guarda mai se l'id esiste, e l'ascoltatore lo ignora.
- **Nei log, niente.** Il pacchetto non scrive mai nei log il corpo, il segreto o l'header della firma, e l'ascoltatore del
  modulo nemmeno: l'evento dice quale risorsa è cambiata, e i dati personali si rileggono col gettone.

**Come si prova.** `BackofficeFinto::consegna($tipo, $subject, $data = [], $timestamp = null)` fa la consegna come il
backoffice: dà `intestazioni` (`webhook-id`, `webhook-timestamp`, `webhook-signature`) e `corpo`, firmati col segreto di
`zr-auth.eventi.segreto`. Il test la manda alla rotta e prova il suo ascoltatore (vedi «Il backoffice finto»); senza un segreto
in configurazione (`ZR_EVENTI_SEGRETO`) il metodo lancia una `LogicException`.

## Il backoffice finto, per i test

`Zeiras\Auth\Testing\BackofficeFinto` risponde alle chiamate di `/v1` come il backoffice, senza rete e senza database: le
forme del contratto, i codici d'errore del catalogo, i testi del backoffice (it, en, es: le copie di `resources/lang/`) e
i suoi freni. Con lui un frontend prova nella sua CI la registrazione, l'ingresso, l'uscita, la verifica dell'email, il
recupero della password e l'ingresso nei moduli.

```php
use Zeiras\Auth\Testing\BackofficeFinto;

$finto = BackofficeFinto::attiva();
$password = 'una password lunga e sicura';
$anna = $finto->persona('anna@example.com', $password);                     // la persona, come la dà il backoffice
$studio = $finto->workspace('Studio Anna', $anna);                          // {id, nome, slug}: Anna è la proprietaria
$finto->membro($studio, $finto->persona('bruno@example.com', '…', nome: 'Bruno'), 'membro');

$this->post('/accedi', ['email' => 'anna@example.com', 'password' => $password]);
```

- `persona($email, $password, $nome = 'Anna', $lingua = 'it', $verificata = true)`. Con `verificata: false` l'email è da
  verificare, e alla persona parte il primo codice, come alla registrazione. `ultimoCodice($email)` fa da casella di
  posta: l'ultimo codice partito per quell'email, `null` se nessuno; un codice nuovo è sempre diverso da quello prima.
- Fa `utenti.crea`, `accessi.crea`, `accessi.corrente.elimina`, `accessi.altri.elimina`, `accessi.conferma.crea`, `accessi.elenca`, `io.email.cambio.crea`, `io.email.cambio.verifica.crea`, `io.esportazioni.crea`, `io.esportazioni.mostra`, `io.esportazioni.archivio.mostra`, `accessi.elimina`, `accessi.provider.elenca`,
  `accessi.provider.autorizzazioni.crea`, `accessi.provider.crea`, `gettoni.crea`, `io.email.codice.crea`, `io.email.verifica.crea`,
  `io.notifiche.lettura.modifica`, `io.notifiche.letture.crea`, `password.recupero.crea`, `password.reimpostazione.crea`, `ingressi.crea`, `ingressi.clienti.crea`, `ingressi.scambio.crea`, `app.modifica`,
  `io.modifica`, `io.elimina`, `io.password.modifica`, `workspace.modifica`, `workspace.membri.modifica`, `workspace.membri.elimina`, `workspace.uscita.crea`,
  `workspace.inviti.crea`, `workspace.inviti.elimina`, `workspace.inviti.reinvio.crea` e `inviti.accettazione.crea`, e le letture: `io.mostra`,
  `io.workspace.elenca`, `io.aziende.elenca`, `io.notifiche.elenca`, `lingue.elenca`, `app.elenca`, `workspace.membri.elenca`, `workspace.inviti.elenca` e `workspace.contenuti.mostra`. Fa anche
  `io.workspace.crea`, `io.workspace.elimina` e `io.workspace.eliminazione.elimina` (vedi «Il workspace»). Una chiamata
  di `/v1` che non conosce lancia `RichiestaSconosciuta`: il finto non inventa una risposta che il backoffice non darebbe.
- **I provider.** Spenti di norma, come in produzione senza credenziali: `provider('google', 'linkedin-openid', 'facebook')`
  ne accende. Ciò che il provider risponde al `codice` del ritorno lo dice il test:
  `identitaDelProvider('google', 'un-codice', 'anna@example.com', nome: 'Anna Rossi')` (con `verificata: false` l'email non
  è garantita e l'accesso non riesce con `422` `email_del_provider_non_verificata`, uguale con e senza un account; un codice che il test non ha detto lo rifiuta il provider, `422`);
  `guastaProvider('google')` lo fa non rispondere (`503`). La partenza dà un indirizzo con `client_id=finto-<slug>`; il
  resto dell'indirizzo, lo `stato` di 10 minuti usa-e-getta e la sfida PKCE sono quelli del backoffice. Una persona nuova
  vuole `termini_accettati`; con Google e LinkedIn nasce anche a registrazione chiusa (dal backoffice del 10/10, #1554), con
  Facebook solo se la registrazione la ammette (`consenti()`).
- **I luoghi.** `luoghi.suggerimenti.crea` e `luoghi.dettaglio.crea` (#2517) suggeriscono un indirizzo e rendono il luogo scelto nella forma dell'indirizzo del CRM. Google Places finto non chiama nessuno: di
  norma conosce due luoghi («Via Roma 12, Milano», `precisione` `indirizzo`, e «Milano», `citta`), e `luoghiDiGoogle([['id' => …, 'descrizione' => …, 'indirizzo' => [le dieci chiavi]]])` dice quali conosce;
  i suggerimenti sono quelli la cui descrizione ha ogni parola del `testo` (al più cinque, `paese` li restringe). Una compilazione è una `sessione` (un ULID che genera chi chiama): il dettaglio la chiude,
  e un suggerimento o un dettaglio con una sessione chiusa o mai vista è `422` su `#/sessione`; un `id` sconosciuto è `404` `non_trovato`. I tetti sono quelli del backoffice: 15 suggerimenti per sessione, 15 sessioni
  al giorno per persona e 30 per workspace, 250 richieste a Google in tutto, `429` `troppe_richieste` con `Retry-After`. `spegniGoogleLuoghi()` toglie la chiave: `503` `servizio_non_disponibile`, senza consumare
  nessun tetto.
- **Il VIES.** `crm.profili-fatturazione.verifica-vies.crea` verifica la partita IVA UE di un profilo. Il VIES finto non chiama nessuno: di norma
  ogni numero è `non_valida`, `viesValide(['IT01234567897' => ['nome' => 'Rossi Srl', 'indirizzo' => "Via Roma 1\n20121 Milano"]])` dice quali
  riconosce (e la `proposta` che dà, mai scritta sul profilo; `[]` per un paese che non dà nome e indirizzo), e `guastaVies()` lo fa non
  rispondere: `da_verificare`, con il profilo salvato comunque. I nuovi tentativi in background e il freno della verifica non ci sono. Cambiare
  `paese` o `partita_iva` di un profilo, o l'oblio del contatto, riporta l'esito a `non_verificata`.
- **Le schede.** Il finto non modella board né liste: `scheda($workspace, $titolo, $board)` fa nascere una scheda con il minimo che
  le attese guardano, e `segnaScheda($scheda, 'completata'|'archiviata')` la completa o la archivia. Ogni board ha una lista sola
  (`lista_id` `lista-di-prova`): la scheda nasce in fondo con la sua `posizione` (1024, 2048, …), e `board.schede.spostamento.crea`
  la mette in `cima`, in `fondo` o dopo `dopo_scheda_id`, a metà fra i vicini; quando fra due non c'è più spazio i vicini si
  rinumerano come nel backoffice, e la scheda spostata e quelle rinumerate sono in `board.schede.elenca` con `cambiate_dopo`. Con
  quelle rispondono `board.schede.mostra`, `board.schede.completamento.crea`, `board.schede.completamento.elimina`,
  `board.schede.collegamenti.elenca`, `board.schede.collegamenti.crea` e `board.schede.collegamenti.elimina` (col gettone di un
  workspace con l'app `pm`). `collegamenti.elimina` toglie l'attesa anche verso una scheda archiviata; è `409` `scheda_archiviata` solo
  se è archiviata la scheda del percorso. Rispondono anche `board.schede.crm.elenca`, `board.schede.crm.crea` e
  `board.schede.crm.elimina` (#2419): i collegamenti di una scheda a un contatto, un'azienda o un'opportunità del CRM del finto
  (`tipo` `crm.persona`, `crm.organizzazione` o `crm.trattativa`, e l'`id` del record). L'elenco dà `titolo`, `contesto` e `motivo`
  letti oggi dal CRM del finto; un contatto anonimizzato resta in lista con `titolo` e `contesto` a `null` e il `motivo`, e con l'app
  `crm` spenta restano tutti con il motivo `non_leggibile` (il finto non ha i gettoni nati da un client della base: lì il backoffice
  lascia leggibili i contatti). Il doppione è `409` `record_gia_collegato`, il cinquantunesimo `409` `limite_raggiunto` con
  `limite` 50, un id che non c'è nel workspace `422` su `#/id`.
  Il collegamento porta `ruolo` (`approvatore` o `null`, #2791): `approvatore` solo per un contatto (`crm.persona`) su una scheda di tipo `gate`,
  al più uno (`409` `approvatore_gia_indicato`), altrimenti `422` su `#/ruolo`. **Il Gate** (#2791): una scheda nata con `scheda($workspace, $titolo, tipo: 'gate')`
  porta `esito` (`in_preparazione` finché non si chiede; le altre schede `null`), `approvatore` (`{persona_id, titolo}`, letto oggi dal CRM del finto) e
  `decisione` in ogni lettura. Rispondono `board.schede.gate.richiesta.crea` (`in_approvazione`, con `richiesto_il` e `richiesto_da`; `409`
  `scheda_non_gate`, `gate_gia_richiesto`, `gate_deciso`, `gate_senza_approvatore`) e `board.schede.gate.decisione.crea` (`approvato`, `con_prescrizioni`
  o `respinto` con `motivo` e `prescrizioni`, che nascono come schede della board; `409` `gate_non_richiesto` e `approvatore_non_disponibile`). `board.schede.gate.annullamento.crea` (#3206, senza corpo) annulla la richiesta aperta e riporta il Gate allo stato di prima, con la decisione di prima, senza registrare un rifiuto: risponde `200` con il solo `esito`; `409` `gate_non_richiesto` se il Gate non è `in_approvazione`.
  Con la richiesta aperta e l'approvatore disponibile, `board.schede.crm.crea` (con `ruolo` `approvatore`) e `board.schede.crm.elimina` (del collegamento dell'approvatore) rispondono 409 `gate_in_approvazione`; se il contatto non c'è più (archiviato o anonimizzato) il collegamento si toglie e si sostituisce. Il cambio di `tipo` della scheda con la richiesta aperta il finto non lo vincola.
  `board.schede.spostamento.crea` risponde con `avvisi: []`: il finto ha una lista sola per board e non salta mai un Gate.
- **Gli sprint.** `sprint($workspace, $board, $nome, 'pianificato'|'attivo'|'chiuso', $inizio, $durataSettimane, $obiettivo, $velocita, $unita)`
  (#2664) fa nascere uno sprint di una board con il metodo `scrum` (una board per volta ha al più uno sprint attivo e uno
  pianificato), e `scheda(…, sprint: $sprint['id'])` mette una scheda in uno sprint non chiuso della sua board. Rispondono
  `board.sprint.elenca` (`GET /v1/board/sprint?board_id=`: l'attivo, il pianificato, poi i chiusi dal più recente, a cursore, con
  `meta.velocita_media` e la sua unità), `board.sprint.crea` (`POST /v1/board/sprint` con `board_id` nel corpo, `Idempotency-Key`),
  `board.sprint.modifica`, `board.sprint.avvio.crea` e `board.sprint.chiusura.crea` (sotto `/v1/board/sprint/{sprint}`), col gettone di un
  workspace con l'app `pm`. Una board che non è Scrum è `409` `board_senza_metodo`, una chiusa o nel cestino (a chi scrive)
  `409` `board_chiusa`; un secondo sprint pianificato è `409` `limite_raggiunto`, un avvio con uno attivo `409` `sprint_attivo`,
  `inizio` o `durata_settimane` cambiati su un attivo `409` `sprint_attivo`, uno sprint chiuso `409` `sprint_chiuso`, un avvio
  di uno non pianificato `409` `sprint_non_pianificato`, una chiusura di uno non attivo `409` `sprint_non_attivo`. La chiusura nomina
  ogni scheda aperta dello sprint con la sua destinazione (`backlog` o `sprint_dopo`; `422` su `#/schede`, `#/schede/N/id` o
  `#/schede/N/destinazione`), sposta le schede e registra la velocità: i punti delle completate se almeno una li ha, altrimenti il loro
  numero. Le schede portano `sprint_id` e `nello_sprint_dal`; il finto non ha `board.schede.modifica`, quindi lo sprint di una scheda lo
  cambia solo la chiusura. Il finto non tiene il registro dei movimenti e non emette gli eventi. Uno sprint chiuso congela `pianificate`, `completate` e `non_completate` (#2980: la chiusura del finto li calcola; `sprint()` li prende da `$velocita` e dal nuovo `$nonCompletate`), e `board.sprint.schede-non-completate.elenca` elenca le schede non finite con la loro `destinazione` (il finto le congela alla chiusura; `nonCompletate($sprint, [['scheda' => id, 'destinazione' => 'backlog']])` le semina per uno sprint nato chiuso; `409` `sprint_non_chiuso` se non è chiuso). `board.sprint.mostra` (#2976) dà lo sprint con la forma di una riga dell'elenco, `404` se è di un altro workspace o non c'è. `board.sprint.andamento.mostra` (#2665) dà la serie
  che il test semina con `andamento($sprint, $giorni, 'punti'|'schede')` (i cinque interi cumulativi di ogni giorno, come li dà il backoffice), vuota in `schede` senza
  semina: il finto non la calcola.
- **La pianificazione e il flusso di Scrumban.** `board.board.pianificazione.crea` (`POST /v1/board/board/{board}/pianificazione`, #2666) risponde
  `201` con le schede che il test semina con `pianificazione($board, [['id' => …, 'lista_id' => …, 'posizione' => …]])` (le consuma: senza, o dopo, `409`
  `nessuna_pianificazione`); `board.board.flusso.mostra` (`GET /v1/board/board/{board}/flusso?da=&a=`) dà il flusso seminato con
  `flusso($board, ['lead_time' => …, 'throughput' => …, 'cumulativo' => …, 'senza_storia' => …])`, o quello vuoto del periodo (`da` e `a` come nel backoffice:
  al più 90 giorni, per default gli ultimi 30, `422` sul parametro `da` o `a`), con l'`ETag` ma senza il `304`. Una board che non è Scrumban è `409`
  `board_senza_metodo`. Il finto non ha le liste: `ruolo` e `soglia` non ci sono, e `scheda(…, orizzonte: '3_mesi'|'6_mesi'|'1_anno')` dà l'`orizzonte` che le
  letture portano.
- **La retrospettiva, i voti e `trasformata_in`.** `board.sprint.retrospettiva.crea` (`POST /v1/board/sprint/{sprint}/retrospettiva`, #2667) fa nascere, su uno sprint
  `chiuso` di `sprint()`, la board della retrospettiva (senza metodo, nella cartella della board dello sprint) con tre liste nella lingua della richiesta, la terza col
  ruolo `azioni`: `201` con la board intera e `retrospettiva_di`, `Location`, e lo sprint porta `retrospettiva_board_id`. Un campo nel corpo è `422`; `409` `sprint_non_chiuso`,
  `retrospettiva_esistente`, `board_chiusa`. Il finto non ha board.board.mostra né board.liste.*, non applica i tetti e non ha la lista come risorsa: le schede della
  retrospettiva le semina il test con `scheda($workspace, 'Titolo', $idDellaBoardDellaRetrospettiva)`. `board.schede.voti.elenca|crea|elimina` (`/v1/board/schede/{scheda}/voti`)
  votano quelle schede: un voto per persona (`409` `voto_gia_dato`), `201` col voto e `200` col voto tolto, la scheda intera con `voti` aggiornato e un'`aggiornata_il` nuova;
  una scheda di un'altra board è `409` `scheda_non_di_retrospettiva`, una archiviata `409` `scheda_archiviata`. `scheda(…, dallaScheda: $azione['id'])` dà alla scheda nuova
  `dalla_scheda_id`, e l'azione dice in `trasformata_in` gli id delle figlie non archiviate, nell'ordine di nascita; il finto non ha `board.schede.crea`, quindi la figlia si semina.
- **Il widget di `accessi.crea`.** Come nel backoffice (`ZR_ACCESSI_TURNSTILE`, spento di default) il sesto tentativo di un'email in un
  minuto è `429` `troppe_richieste`. `accendiGradinoAccessi()` accende il gradino: dal sesto al trentesimo tentativo serve `turnstile`
  (con `accendiTurnstile()`; senza è `422` `turnstile_non_valido`) e il `429` viene oltre il trentesimo. La coppia (email, IP firmato)
  è `429` al sesto in ogni caso.
- **Le notifiche.** `io.notifiche.elenca`, `io.notifiche.lettura.modifica` e `io.notifiche.letture.crea` rispondono come il backoffice,
  col gettone di un workspace (quello dell'accesso è `403` `gettone_senza_workspace`), e `notifiche_non_lette` di `io.mostra` conta le
  non lette della persona in quel workspace. Il finto non ha gli eventi che le generano: le semina il test con
  `notifica($workspace, $persona, $tipo, creataIl: …, lettaIl: …, autore: …, risorsaNome: …)`, che dà la notifica come la dà l'elenco, con
  `autore` (`{nome}` di chi ha fatto, a oggi, finché è membra del workspace, altrimenti `null`), `risorsa_nome` e `per_me` (sempre `null`, come
  nel backoffice di oggi: il destinatario diretto non si conosce ancora). L'app la dà il tipo
  (`pm` per `com.zeiras.board.*`, altrimenti `null`): un'altra è un errore del test. La lettura in blocco segna al più 5000 per chiamata.
- **Le preferenze di notifica** (#2732, #2733). `io.notifiche.preferenze.mostra` e `.modifica` rispondono come il backoffice, con qualunque gettone della persona
  (con o senza workspace): ogni tipo del catalogo con il suo `modulo`, il `canale` scelto (`app` se non ha scelto) e i `canali` che il tipo ha davvero (`email` solo
  per le assegnazioni e le menzioni). `modifica` è tutto o niente. «Non voglio più questa email», `notifiche.disiscrizione.crea` e `.verifica.crea`, è senza gettone e
  porta il token nel corpo: il finto non manda email, quindi il test lo chiede con `$finto->tokenDiDisiscrizione($persona['id'], $tipo)`. Spegne solo l'email (il canale
  `email` torna `app`), è `204` anche ripetuta, e un token che non è del finto è `422` su `#/token`.
- **Le aziende.** `io.aziende.elenca` dà le aziende dei workspace di cui la persona è membro (con ogni suo gettone, anche
  quello dell'accesso), una volta sola ciascuna, in ordine di nome e poi di id, a pagine col solo id. Un'azienda nasce con
  il workspace e prende il suo nome di allora (`workspace()` e `io.workspace.crea` senza `azienda_id`): una rinomina del
  workspace non la cambia, come nel backoffice. `aziende.modifica` cambia il nome e i dati dell'azienda (`partita_iva`, `settore`, `persone`, `sito`; JSON Merge Patch, `null` toglie un dato e non il nome) a chi è proprietario o amministratore di almeno uno dei suoi workspace, con ogni suo gettone: conta il ruolo più alto, un membro semplice è `403` `permesso_negato`, un'azienda altrui o inesistente `404` prima del corpo, un corpo senza campi `422` sul corpo intero (`#`), e oltre 20 modifiche in un'ora per persona `429` con `Retry-After` (conta anche un corpo che non cambia niente).
- **La persona.** `lingue.elenca` dà le lingue di Zeiras (`it`, `en`, `es`) col nome scritto in ognuna, a ogni gettone.
  `io.modifica` cambia nome, lingua e fuso orario sotto `utente` (JSON Merge Patch) con ogni gettone della persona, anche quello
  dell'accesso, di chi non ha ancora un workspace (nella risposta `workspace`, `ruolo` e `notifiche_non_lette` sono `null`): un campo sbagliato o di un'altra
  risposta è `422` sul suo pointer e non ne lascia salvato nessuno; la lingua nuova vale dalla chiamata dopo.
  `io.password.modifica` è `204`: vale la password nuova, e i gettoni degli altri accessi della persona non valgono più
  (`401`), quelli dell'accesso che chiama sì; la password attuale sbagliata è `422` su `#/password_attuale`, e dopo cinque
  errori in un'ora `429`.
- **Il workspace.** `workspace.modifica` (`{"nome"}`, 1-255 caratteri senza spazi ai bordi) è del proprietario e
  dell'amministratore, `403` `permesso_negato` a un membro prima del corpo; lo slug non cambia, e la risposta è un elemento
  di `io.workspace.elenca`, che da `eliminazione_il` (la data in cui il workspace si archivia, `null` senza un'eliminazione
  programmata). `workspace.elimina` (del solo proprietario) la programma fra 30 giorni (`202`, `409`
  `ultimo_workspace` se è l'ultimo workspace vivo della persona): da quel momento il workspace sparisce subito (#2600, #2601) — i
  suoi gettoni, di tutti i membri, sono `401` `gettone_non_valido`, `gettoni.crea` non lo riapre (`422` su `#/workspace_id`),
  `io.workspace.elenca` e `aziende.workspace.elenca` non lo elencano — e il finto non archivia alla scadenza. Chi ne era proprietario
  o amministratore lo ritrova con `aziende.workspace.elenca?eliminati=true` (`eliminazione_il` ed `eliminato_da`, l'id della persona che
  l'ha chiesto) e lo ripristina con `io.workspace.eliminazione.elimina` (`DELETE /v1/io/workspace/{workspace}/eliminazione`, col gettone
  della persona: `204`, `404` per ogni altro caso, `422` a un corpo con campi). `workspace.eliminazione.elimina` è deprecato: dopo
  l'eliminazione il gettone del workspace non vale più, e il finto lo risponde com'è di fatto, `401`. Ogni workspace degli elenchi
  porta `eliminato_da`, `membri`, `entrato_il` e `uscita_negata` (`null`, o il codice del `409` che darebbe `io.workspace.elimina`:
  `proprieta_da_trasferire`, `ultimo_workspace`, `unico_amministratore`). `io.workspace.elimina` (`DELETE /v1/io/workspace/{workspace}`)
  fa lasciare un workspace con qualunque gettone della persona (`204`, `404` se non è suo o è in eliminazione, `422` a un corpo con
  campi, poi `409` con il suo ostacolo; il finto non scrive la notifica ai responsabili). `workspace.contenuti.mostra` (proprietario e
  amministratori) dà `cartelle`, `board` e `schede` con l'app `pm` attiva, un `data` vuoto senza. `workspace.membri.modifica` (`{"ruolo"}`, `amministratore` o `membro`) e
  `workspace.membri.elimina` rispondono nell'ordine del backoffice: il ruolo di chi chiama `403`, il membro `404`, il corpo
  `422`, il proprietario `409` `proprietario_intoccabile`, e un amministratore che tocca un amministratore, o ne fa uno, `403`.
  `io.modifica` accetta anche `utente.formato_data` (`gg/mm/aaaa`, `mm/gg/aaaa`, `aaaa-mm-gg`) e `utente.inizio_settimana` (`lunedi`, `domenica`, `sabato`): `null` li azzera, un valore fuori elenco è `422` `valore_non_ammesso` sul loro pointer, e `io.mostra` li dà sempre (`null` finché non scelti). Togliere un membro toglie i suoi gettoni **di quel workspace** (`401`, anche se rientra); quello dell'accesso e gli altri
  workspace restano. `workspace.uscita.crea` (`204`, senza corpo) fa uscire chi chiama allo stesso modo, anche col gettone con cui
  chiama; il gettone dell'accesso è `403` `gettone_senza_workspace`, un campo `422`, il proprietario `409` `proprietario_intoccabile`.
  Ogni membro (`workspace.membri.elenca`, `.modifica` e le due accettazioni) porta `entrato_il`: l'istante in cui la
  persona è entrata in quel workspace (`workspace()`, `membro()` o un'accettazione), ISO 8601 UTC coi millisecondi; una
  persona che è in due workspace ha due istanti, e cambiare il ruolo non lo cambia.
- **La nascita di un workspace.** `io.workspace.crea` (`{"nome"}`, 1-255 caratteri; `azienda_id` facoltativo) vale con
  ogni gettone della persona, anche quello dell'accesso, e risponde `201` con il workspace e il ruolo `proprietario` (senza
  `Location`: il contratto ha il solo `Link`). Il workspace compare in `io.workspace.elenca`, `gettoni.crea` ne dà il
  gettone, e `app.elenca` non ha app `attivo`. Un `nome` sbagliato è `422` su `#/nome` e non conta nel freno; un campo in
  più nel corpo si ignora; un'`azienda_id` che non è della persona è `404`; dieci workspace all'ora per persona, poi `429`
  con `Retry-After`. Con `Idempotency-Key` la stessa chiave dà la stessa risposta senza un secondo workspace, con qualunque
  gettone della persona.
  `membri` (facoltativo, al più 20, `{persona, ruolo}` con `amministratore` o `membro`) invita nel workspace nuovo chi è già
  membro di un workspace della stessa azienda: ognuno riceve un invito da accettare (`ultimoInvito()` legge il codice), mai un
  ingresso diretto. Una persona di un'altra azienda, una che non c'è e chi crea sono lo stesso `422` `valore_non_ammesso` su
  `#/membri/N/persona`; senza `azienda_id` `membri` è `422` `campo_vietato`; un campo di un membro che non è `persona` o
  `ruolo` è `422` `campo_estraneo`.
- **Elimina account.** `io.elimina` (`DELETE /v1/io`, senza corpo) vale con ogni gettone della persona e vuole la conferma
  recente (`accessi.conferma.crea`, senza `403` `conferma_richiesta`). Una proprietaria è `409` `proprieta_da_trasferire`, con
  `workspace_da_trasferire` (id e nome) accanto al codice. Altrimenti `202` con `richiesta_il` e `anonimizzazione_il`, trenta
  giorni dopo: gli accessi si chiudono (ogni gettone è `401`) e un nuovo accesso (`accessi.crea`, `accessi.provider.crea`)
  toglie la richiesta, con `eliminazione_annullata: true` nella risposta, solo allora. Il finto non anonimizza al trentesimo
  giorno. Cinque richieste all'ora per persona, poi `429` con `Retry-After`.
- **Gli inviti.** `workspace.inviti.crea` (`{"email", "ruolo"}`) è `201` con l'invito (`id`, `email`, `ruolo`, `reinvii`, `scade_il`,
  `creato_il`) e la `Location`, uguale per un'email con un account e per una senza, e **mai con il codice**: il codice è
  nella mail, e il test lo legge da `ultimoInvito($email)`, la casella di posta degli inviti (l'ultimo partito, `null` se
  nessuno; non è il codice di `ultimoCodice()`). Un amministratore invita solo `membro` (`403`), il proprietario non si
  invita (`422` su `#/ruolo`), chi è già membro è `409` `gia_membro`, un invito vivo per la stessa email `409`
  `invito_esistente` (uno scaduto si rifà), 50 tra membri e inviti vivi `409` `limite_raggiunto` (e un invito accettato in un workspace con 50 membri, lo stesso); oltre 5 inviti in un'ora verso la
  stessa email, o 50 dal workspace, `429` con `Retry-After`. Un invito vale 7 giorni. Con `Idempotency-Key` la stessa chiave
  e lo stesso corpo danno la stessa risposta per 24 ore, senza un secondo invito (con un altro corpo `422`
  `chiave_idempotenza_riusata`). `workspace.inviti.elenca` dà i vivi dal più recente, a cursore; `workspace.inviti.elimina`
  è `204` e poi `404`, e il codice non vale più (l'invito a un amministratore lo revoca il proprietario).
  `workspace.inviti.reinvio.crea` (senza corpo) è `202` con l'invito: `reinvii` più uno, la scadenza rinnovata di 7 giorni e un
  codice nuovo in `ultimoInvito($email)` che sostituisce il vecchio; il quarto reinvio è `409` `limite_raggiunto` con `limite` 3,
  un invito scaduto, revocato o di un altro workspace `404`, e l'amministratore non reinvia un invito a un amministratore (`403`).
  `inviti.accettazione.crea` (`{"codice"}`, col gettone dell'accesso: `403` `gettone_con_workspace` a uno di un workspace)
  è `201` nella forma di un membro se l'email dell'invito è la persona del gettone ed è verificata; ogni altro caso è la
  stessa `422` `verifica_non_riuscita`, e chi è già membro `409`. `utenti.crea` accetta `invito`: con un invito vivo per
  quell'email la registrazione si apre anche se è chiusa e senza Turnstile, la persona nasce con l'email verificata (nessun
  codice in `ultimoCodice()`) ed entra nel workspace; un invito che non vale è la stessa `422`. Per un'email che ha già un
  account l'invito non si accetta: lo accetta la persona, con `inviti.accettazione.crea`.
- **La password.** `password.recupero.crea` è `202` con la sola email, uguale per un'email con un account e per una senza;
  il codice di 6 cifre parte solo a un account, e si legge da `ultimoCodice($email)` (l'ultimo partito, di verifica o di
  recupero). Un codice di recupero vale 10 minuti e 5 tentativi, e non è il codice di verifica dell'email: l'uno non fa
  l'altro. `password.reimpostazione.crea` è `204`: la password nuova vale, la vecchia no, e ogni accesso della persona si
  chiude coi suoi gettoni (`401` `gettone_non_valido`); ogni altro esito è la stessa `422` `verifica_non_riuscita`. Una
  password che non va è `422` su `#/password` e non consuma il codice. Turnstile, acceso o guasto, vale per il recupero come
  per `utenti.crea`; il freno è di 5 richieste al minuto per email in tutti e due i metodi.
- **Le app.** Un'app `disponibile` del catalogo (oggi `pm` e `crm`) è `attivo` in un workspace dopo `app.modifica`
  (`{"stato": "attivo"}`, del proprietario o dell'amministratore) o, nel test, dopo `attivaApp($workspace, 'pm')`;
  `app.elenca` lo dice. Un membro è `403` `permesso_negato`, un'app `in_arrivo` `409` `app_in_arrivo`.
- **Gli assistenti.** `assistenti.attivazioni.modifica` (`PATCH /v1/assistenti/attivazioni/{agente}`, #5880) cambia i soli campi mandati,
  come JSON Merge Patch: `stato` (`attivo`, `spento`, `sospeso`) e `slack` (`messaggi_diretti` si fonde, `canali_permessi` si sostituisce:
  fino a 50 id `C…` o `G…` in maiuscole e cifre, senza ripetizioni); `assistenti.attivazioni.elenca` ne riporta l'effetto. Nell'ordine del
  backoffice: il ruolo (membro e ospite `403` `permesso_negato`), l'agente del catalogo (`404`), il corpo (`422` `dati_non_validi` col
  `pointer`, e `#` se non c'è nessun campo), poi la sospensione. Il finto non ha le chiavi degli assistenti (`nessuna_chiave`). Per provare
  il ramo della sospensione dello staff, nel test, `sospendiAssistenteDalloStaff($workspace, 'zed')`: `attivo` o `spento` è allora `409`
  `sospeso_dallo_staff` e non scrive niente (nemmeno lo Slack mandato insieme), `sospeso` non cambia chi l'ha messa, e lo Slack si cambia lo stesso.
- **Il CRM.** I 52 metodi `crm.*` del contratto rispondono come il backoffice, in memoria e per workspace: aziende, contatti,
  trattative (e il loro riepilogo per fase), pipeline e fasi, attività, note, impostazioni, utilizzo, le cronologie, le ricerche (il termine nel corpo), gli
  spostamenti, le eliminazioni (da lì `404`), le importazioni (con `prova`, `simili` dei contatti e `Location` sul `201`), la loro lettura e il loro
  annullamento entro 24 ore (`409` `annullamento_scaduto` oltre), e l'anonimizzazione. I **doppioni** (`crm.persone.doppioni.elenca`, per telefono o per nome) e l'**unione** di due contatti (`crm.persone.unioni.crea`, `.mostra` e
  `.annullamento.crea`, #2752): `scelte` per i campi in conflitto, `versioni` con l'`ETag` di ognuno (`412` se cambiato), `unito_in` nel contatto che si è
  unito, le righe `unita` e `unione_annullata` nella cronologia, annullabile 7 giorni; il finto dice solo i `blocchi` delle scadenze, dei preventivi, degli acquisti, delle rate e delle `schede_collegate`: non ha quelli di Bookings (`link_prenotazione`, `prenotazioni`) né i profili di fatturazione e gli indirizzi di spedizione. Le **sezioni** e i **campi** (`crm.sezioni.elenca`,
  `crea`, `modifica` ed `elimina`, `crm.campi.elenca` e `modifica`, dalla v0.12.30) partono dal catalogo degli standard del backoffice
  (persona 24 campi in 6 sezioni, organizzazione 17 in 4, trattativa 11 in 2; «Principali» è fissa), con un nome `{it, en, es}`, la
  visibilità, la sezione e il posto: un campo `indispensabile` non si nasconde e non lascia «Principali» (`422` `campo_indispensabile`),
  «Principali» non si cambia (`409` `sezione_di_sistema`) e una sezione con campi non si elimina (`409` `sezione_non_vuota`).
  Un campo «tuo» si elimina con `crm.campi.elimina` (`204`; uno standard o di `sistema` è `409` `campo_di_sistema`): esce dall'elenco e
  dai suoi valori (scriverlo è `422` `non_trovato`), `crm.campi.elenca?archiviati=true` lo dà per 30 giorni, con `archiviato_il` e
  `ripristinabile_fino`, e `crm.campi.modifica {archiviato: false}` lo ripristina in fondo alla sua sezione, coi suoi valori; dopo i 30
  giorni è `404`. `Campo` porta sempre `archiviato_il` e `ripristinabile_fino` (`null` per un campo vivo).
  La **personalizzazione** (`crm.personalizzazione.mostra`, `crm.personalizzazione.installazione.crea`, `crm.personalizzazioni.elenca` e
  `mostra`, `crm.funzioni.elenca` e `modifica`, `crm.vocabolario.elenca` e `modifica`, `crm.primi-passi.elenca` e `modifica`) parte dal
  pack «generico» del backoffice (l'unico pubblicato, copia in `resources/crm`): tutte le funzioni accese tranne `documenti` e `beni`, i 78
  testi in italiano, inglese e spagnolo (nella lingua della persona del gettone), la barra e i primi passi che seguono le funzioni accese. Non
  c'è cascata (`409` `funzione_vincolata`), «fatto» di un passo e `dati_presenti` di una funzione si leggono dai dati del CRM del finto, la
  rinomina di un testo è tutto o niente, e l'installazione è una sola per workspace (`409` `pacchetto_gia_installato`) e solo su un CRM
  senza dati (`409` `personalizzazione_con_dati`). Il finto non tiene lo storico e non emette `com.zeiras.crm.installazione.creata`.
  I **valori** dei campi «tuoi» di un contatto (`crm.persone.mostra`, `crea` e `modifica`, dalla v0.12.37) sono in `campi`: `{}` senza
  valori, ogni tipo con la sua forma, `null` toglie (Merge Patch), uno standard o una chiave che non c'è è `422` `campo_estraneo`,
  e la cronologia dice `campi.<chiave>` (dopo l'oblio il solo nome, senza `prima` e `dopo`); un membro di un altro workspace è
  `valore_non_ammesso`, una `scelta_multipla` vuota `422`; l'elenco e la ricerca non li hanno. Aziende e trattative con #2126 e #2127;
  il finto non emette l'evento.
  `crm` è `disponibile` per
  ogni workspace, come in produzione dal 12/10: si attiva con `app.modifica` o con `attivaApp($workspace, 'crm')`. Prima il
  ruolo (`403` `permesso_negato`), poi l'app (`403` `app_non_attiva`), poi l'id del percorso (`404`, anche di un altro
  workspace), poi il corpo (`422` sul pointer coi testi del backoffice). Gli elenchi hanno i filtri, `ordina`, `totale` e il
  cursore, che vale solo per la stessa lista, lo stesso ordine e gli stessi filtri. `crm.persone.elenca` porta `filtri_disponibili` e il filtro
  `non_frequentante` (#2711): Bookings nel finto è «in arrivo» e `filtri_disponibili` è `[]` (con `non_frequentante=true` il `422`), finché il test
  non la apre con `conBookings($workspace)`; allora `prenotazione($idDelContatto, $inizio, $stato = 'confermata', $servizio = 'Lezione di prova')` dà al contatto una prenotazione, e
  conta (confermata o svolta, da 14 giorni fa in poi, una nel futuro compresa) per togliere il contatto dai non frequentanti. Il freno delle importazioni è quello del
  backoffice (le chiamate di una persona, 300 all'ora, e le righe all'ora, in prova e in scrittura, per persona e per
  workspace: `429` `troppe_richieste` col `freno` che ha fermato), con `RateLimit-Policy` e `RateLimit` su ogni risposta
  dopo il ruolo e l'app, errori e risposta ricordata compresi. Il finto **non** imita: gli altri freni del CRM
  (creazioni, ricerca per email, anonimizzazione); `ETag`, `If-None-Match` e
  `If-Match` (`304` e `412`); la risposta ricordata di un'importazione (con `Idempotency-Key` il finto ripete la risposta intera,
  anche in prova); l'ordine dei nomi nella collation di MySQL oltre a maiuscole e accenti; i tetti di contatti, aziende e
  trattative in `crea` e `modifica` (il finto guarda quelli di contatti e aziende solo nelle importazioni, e quelli di
  pipeline, fasi, attività e note dove li guarda il backoffice); il valore del cursore cifrato (il finto lo firma ma non
  lo cifra: con `ordina=nome` il nome si legge nel cursore, nel backoffice no); gli eventi del CRM (compreso `com.zeiras.crm.campo.modificato`) e lo storico.
- **L'ingresso nei moduli.** `ritorno($app, $indirizzo)` dice dove `pm` riceve il codice (nel backoffice
  `ZR_RITORNO_PM`); senza, `ingressi.crea` è `503` `servizio_non_disponibile`, e con `''` si toglie. `ingressi.crea`
  (`{"app", "sfida"}`, gettone di un workspace, app attiva: `403` `app_non_attiva` altrimenti) dà `{codice, ritorno,
  scade_il}` con il ritorno detto dal test e mai uno del corpo (un campo `ritorno` è `422`). `ingressi.scambio.crea`
  (`{"codice", "verificatore"}`, senza gettone) dà il gettone del workspace: il codice vale una volta e 60 secondi, la
  `sfida` è `base64url(SHA-256(verificatore))`, un verificatore sbagliato consuma il codice, ogni fallimento è la stessa
  `422` `verifica_non_riuscita`, e il freno è di 5 richieste al minuto per codice.
  `ingressi.clienti.crea` (`{"app", "sfida"}`, #3304) è l'ingresso di un cliente senza workspace, col gettone dell'accesso (`403` `gettone_con_workspace` a quello
  di un workspace): `app` dev'essere un'app con uno spazio per i clienti (oggi `bookings`, altrimenti `422` sul campo), il ritorno è quello detto da `ritorno()` (https e
  senza `#`, altrimenti `503` `servizio_non_disponibile`), e lo scambio dà un gettone RISTRETTO, senza workspace (`workspace` e `ruolo` `null`): apre solo i metodi del cliente
  (`io.mostra`, `io.modifica`), ogni altro è `403` `permesso_negato`.
- **Le consegne.** `consegna($tipo, $subject, $data = [], $timestamp = null)` fa la consegna di un evento a un modulo, come
  la fa il backoffice: `['intestazioni' => [...], 'corpo' => '...']`, con i tre header di Standard Webhooks e il corpo nella
  forma di un evento del backoffice. L'`id` è un ULID nuovo a ogni chiamata, `sequence` cresce di uno a 12 cifre, e la firma
  è quella del ricevitore col segreto di `zr-auth.eventi.segreto`. Vedi «Gli eventi del backoffice: il ricevitore».
- **Gli eventi di un workspace** (#2853). `eventi.elenca` (`GET /v1/eventi`) e `eventi.ultimo.mostra` (`GET /v1/eventi/ultimo`)
  rispondono col gettone di un workspace (qualunque ruolo; senza gettone `401`, con quello dell'accesso `403`
  `gettone_senza_workspace`) dal log del workspace. Il finto non modella gli eventi che le scritture lasciano nel
  backoffice: ogni workspace nasce con `com.zeiras.workspace.creato` (`sequence` `000000000001`), gli altri li mette il test con
  `registraEvento($workspace, $tipo, $subject, $data = [], $istante = null, $autore = null, $causa = null)`, che dà l'evento
  com'è in lista. Il `sequence` è per workspace, cresce di uno e ha 12 cifre. La lista è in ordine di `sequence` e dà gli
  eventi degli ultimi 30 giorni dal loro `time` (l'istante dato al test, adesso se manca); `dopo` (da 1 a 12 cifre, anche
  senza gli zeri davanti) parte dall'evento dopo, `limite` e `cursore` impaginano, `dopo` insieme al `cursore` è `422` su
  `dopo`. Se l'evento subito dopo `dopo` (o dopo il cursore) ha più di 30 giorni, o `dopo` sta oltre l'ultimo, è `410`
  `cursore_scaduto`; `dopo` uguale all'ultimo dà la lista vuota. `eventi.ultimo.mostra` dà l'ultimo anche se vecchio.
- **L'uscita da un'azienda** (#2740). `io.aziende.uscita.crea` (`POST /v1/io/aziende/{azienda}/uscita`, senza corpo) fa lasciare
  alla persona del gettone (qualunque suo gettone) tutti i workspace vivi di quell'azienda: `204`, e i suoi gettoni di quei
  workspace smettono di valere (quello dell'accesso resta). Nell'ordine del backoffice: corpo con campi `422`, azienda in cui
  non ha nessun workspace vivo (o che non c'è) `404`, poi un solo `409` per gravità, con i workspace coinvolti `[{id, nome}]`
  accanto: `proprieta_da_trasferire` (`workspace_da_trasferire`), `ultimo_workspace` (`workspace_da_lasciare`),
  `unico_amministratore` (`workspace_senza_amministratore`). Un workspace con l'eliminazione programmata non è vivo.
  `io.aziende.elenca` porta per ogni azienda `uscita_negata` (il codice del `409`, o `null`) e `uscita_negata_workspace` (la
  stessa lista, `[]` se può uscire); `aziende.mostra` e `aziende.modifica` non li portano.
- La registrazione è chiusa come nel backoffice: ogni `utenti.crea` è `403` `registrazione_non_aperta`, finché il test
  non dà la lista dei consentiti con `consenti('bruno@altro.it', '@example.com')` (un'email intera o un dominio, per
  uguaglianza) o la apre a tutti con `apri()`, che vale solo con Turnstile acceso, come il backoffice che si apre solo
  col segreto. Una registrazione riuscita è `202` con l'email, la stessa risposta per un'email che ha già un account,
  che non cambia; la persona nuova nasce con l'email da verificare, e il suo primo codice è in `ultimoCodice()`. Al
  posto di Have I Been Pwned, il finto dà per trapelata una password sola, `BackofficeFinto::PASSWORD_TRAPELATA`: `422`
  `dati_non_validi` su `#/password`.
- Turnstile è spento, come nel backoffice senza il segreto: la risposta non si controlla, ma si valida come la dichiara
  il contratto, e una che non è una stringa o supera 2048 caratteri è `422` `dati_non_validi` su `#/turnstile`.
  `accendiTurnstile()` lo accende: una registrazione vuole `turnstile` uguale a `BackofficeFinto::TURNSTILE_VALIDO`,
  `XXXX.DUMMY.TOKEN.XXXX` (la risposta che danno i tasti di prova di Cloudflare), e senza o con un altro valore è `422`
  `turnstile_non_valido`, prima della lista. `guastaTurnstile()` fa il Cloudflare che non risponde: una risposta ben
  formata è `503` `turnstile_non_disponibile`. La registrazione aperta come in produzione è `apri()` con
  `accendiTurnstile()`.
- Via `Api` il `503` `turnstile_non_disponibile` arriva come `BackofficeNonRisponde`, come ogni 5xx: la pagina non lo
  distingue da un backoffice che non risponde, e chiede alla persona di rifare il controllo e riprovare fra poco.
- In produzione una risposta del widget vale una volta: Cloudflare respinge la seconda (`422` `turnstile_non_valido`), e
  dopo ogni invio, riuscito o no, la pagina rifà il controllo. Il finto, come i tasti di prova di Cloudflare, accetta
  `TURNSTILE_VALIDO` ogni volta: una risposta usata due volte, nei test, passa.
- `workspace($nome, $proprietaria)` dà il workspace con lo slug del backoffice: il nome in slug, al più 40 caratteri, poi
  un trattino e sei caratteri casuali (`studio-anna-k3x9q2`). `membro($workspace, $persona, $ruolo)` mette una persona in
  un workspace, o le cambia il ruolo: `io.mostra` lo rilegge a ogni chiamata.
- Le liste sono quelle del backoffice: in ordine di nome (maiuscole e accenti non contano) e poi di `id`, le app in
  ordine di codice (`pm` disponibile o attiva, le altre `in_arrivo`); a pagine con `limite` (da 1 a 100, 50 se manca) e `cursore`, il `successivo`
  della pagina prima, firmato per quella lista. `app.elenca` e `workspace.membri.elenca` vogliono il gettone di un
  workspace: al gettone dell'accesso rispondono `403` `gettone_senza_workspace`.
- Acceso il finto, alle API risponde solo lui: niente altri `Http::fake` che rispondano a `api.zeiras.com`, né un
  `Http::fake()` senza indirizzo, che risponderebbe a tutto. Le chiamate verso altri indirizzi restano agli altri fake.
- Il tempo è `now()`, e un test lo sposta con `travel()`: i gettoni valgono 12 ore dall'accesso, un codice 10 minuti, un
  freno fino alla fine della sua finestra.
- I freni sono quelli del backoffice: 5 richieste al minuto per email in `utenti.crea`, `accessi.crea` (un accesso
  riuscito azzera il conto), `io.email.codice.crea` e `io.email.verifica.crea`, poi `429` con `Retry-After`; fra un codice e l'altro 60
  secondi, al più 5 codici in un'ora e 10 in un giorno; un codice vale 5 tentativi, e una persona ha 10 codici sbagliati
  al giorno; `gettoni.crea` dà al più 60 gettoni in un'ora a una persona, e un gettone fa al più 600 chiamate al minuto.
- Il finto non fa i tetti di Zeiras che una CI di frontend non incontra: 30 codici all'ora per persona in `ingressi.crea`, 50
  gettoni vivi per persona in `gettoni.crea` e `ingressi.scambio.crea`, il tetto di memoria delle `Idempotency-Key`.
- Che risponda come il contratto lo prova la CI del backoffice: ogni sua risposta passa la validazione del contratto vero,
  e le copie dei testi sono uguali byte per byte a quelle del backoffice.
