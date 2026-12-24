<?php

namespace Zeiras\Auth;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LogicException;
use Psr\Http\Message\RequestInterface;
use Zeiras\Auth\Errori\AccettazioneRichiesta;
use Zeiras\Auth\Errori\BackofficeNonRisponde;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Errori\GettoneRifiutato;
use Zeiras\Auth\Errori\IndirizzoNonSicuro;

/**
 * Il client delle API /v1 del backoffice (spec S01, «zr-auth»): `ZR_API_URL`, il gettone nell'header, timeout corto.
 * Ogni metodo torna il JSON della risposta (`[]` per un 204). Un errore di /v1 (RFC 9457) diventa ErroreApi, anche un
 * 5xx (un 503 turnstile_non_disponibile resta leggibile: si decide su `codice`, si mostra `detail`); un 401 diventa
 * GettoneRifiutato, che chiude la sessione e rimanda all'ingresso, senza ripetere la chiamata; un backoffice che non
 * risponde, un trasporto che cade (anche dopo lo stato), un 3xx, un 5xx senza un problema JSON o una risposta senza
 * JSON diventano BackofficeNonRisponde. Un redirect non si segue. Un 403 accettazione_richiesta è un ErroreApi particolare
 * (AccettazioneRichiesta): se nessuno lo cattura, la pagina manda la persona ad accettare i documenti legali e poi indietro.
 *
 *     Api::senzaGettone()->post('/v1/accessi', ['email' => $email, 'password' => $password]);
 *     Api::workspace()->tutti('/v1/workspace/membri');
 *
 * condizionale() è la GET che il polling può ripetere a buon mercato: manda `If-None-Match` e un 304 non è un errore.
 */
final class Api
{
    /** Quante pagine scorre al più tutti(): oltre, la lista non finisce, e non è una lista. */
    public const PAGINE = 100;

    /** Gli elementi per pagina di `elenco()` quando la query non dice `limite`: il massimo di /v1. */
    public const LIMITE = 100;

    /** I freni dell'ultima risposta di questa istanza (#1911): `null` prima della prima, o se non ne diceva nessuno. */
    private ?Freni $freni = null;

    private function __construct(private readonly ?string $gettone, private readonly bool $conLaFirma = false, private readonly ?string $ipDelClient = null) {}

    /** I tipi di un'immagine di `immagine()` (#2870). */
    public const IMMAGINI = ['image/webp', 'image/jpeg', 'image/png'];

    /**
     * Il peso massimo di un'immagine di `immagine()`, in byte: sta in memoria, quindi un tetto. Il backoffice dopo la riduzione manda al più 1 MiB per la copertina
     * di una pagina, 512 KB per la foto della persona e 256 KB per il logo (#3360): il tetto è il doppio del più grande, con un margine.
     */
    public const IMMAGINE_MASSIMA = 2 * 1024 * 1024;

    /** I codici di un 401 che non dicono «il gettone non vale»: il client non chiude la sessione, li dà come ErroreApi. */
    private const UNAUTORIZZATI_CHE_NON_SONO_IL_GETTONE = ['cliente_non_riconosciuto', 'secondo_fattore_non_valido', 'invito_non_valido'];

    /** Senza gettone: i metodi che lo fanno nascere (accessi.crea) o che non lo vogliono (utenti.crea). */
    public static function senzaGettone(): self
    {
        return new self(null);
    }

    /**
     * Col gettone dell'accesso: i metodi della persona, gettoni.crea, l'uscita. Un frontend che ha solo il gettone di
     * un workspace chiama i metodi della persona con quello. Senza una sessione aperta: GettoneRifiutato.
     *
     * Col gettone parte anche la firma del client (i quattro header di `firmata()`): le rotte pubbliche la vogliono anche quando la richiesta porta un
     * gettone, per esempio `bookings.pubblico.*` letto da un ospite, che col gettone vede ciò che è riservato a chi ha comprato. Senza la firma lì è
     * 401 `cliente_non_riconosciuto`; le rotte che vogliono solo il gettone la ignorano.
     */
    public static function persona(): self
    {
        return new self(self::gettone('accesso') ?? self::gettone('workspace') ?? throw new GettoneRifiutato, true);
    }

    /**
     * I metodi dello staff di Zeiras (`/v1/staff/*`, #2911), per il frontend dello staff (zr-superadmin). Il backoffice li vuole dal client `superadmin`
     * e a ogni chiamata: la firma dei quattro header parte SEMPRE, anche col gettone (come con `persona()`; `workspace()` non la manda). `$gettone` è quello
     * dello staff, o di enrolment per `staff.totp.*`, che il modulo tiene nella sua sessione lato server (mai in HTML, nei props o in un cookie):
     * non sta nella sessione della persona di zr-auth. Senza gettone: `staff.accessi.crea`, `staff.accessi.verifica.crea` e
     * `staff.inviti.accettazione.crea`.
     */
    public static function staff(?string $gettone = null): self
    {
        if ($gettone === '') {
            throw new InvalidArgumentException('Un gettone dello staff vuoto non è un gettone: null per le chiamate senza.');
        }

        return new self($gettone, true);
    }

    /**
     * Un agente di AI Board (#5552): per il servizio MCP, che chiama il backoffice con la chiave `zg_` dell'agente a nome dell'agente. `$chiave` è quella
     * che l'agente ha presentato al servizio; `$ip` è l'IP vero di chi ha chiamato il servizio (non il suo): il backoffice lo legge dall'header
     * `X-Zeiras-Client-Ip` solo se la richiesta viene dall'indirizzo interno del servizio, e lo confronta con le provenienze consentite della chiave.
     *
     * Non c'è sessione, e non si legge quella della persona: né il gettone, né la firma del browser (una chiave `zg_` non è una persona, e il servizio non
     * ha un browser). Un 401 non chiude niente e non rimanda a nessun ingresso: è un ErroreApi, che il servizio traduce per l'agente. Una chiave
     * vuota o un IP che non è un indirizzo IP (un nome, una lista, un CIDR, un a capo) non partono: InvalidArgumentException.
     */
    public static function agente(string $chiave, string $ip): self
    {
        if ($chiave === '') {
            throw new InvalidArgumentException('Una chiave dell\'agente vuota non è una chiave.');
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException('L\'IP del client dev\'essere un indirizzo IP, IPv4 o IPv6, e uno solo.');
        }

        return new self($chiave, false, $ip);
    }

    /** Col gettone del workspace in cui la persona è entrata (Sessione::entra): i metodi del workspace. */
    public static function workspace(): self
    {
        // Il gettone si legge una volta sola: fra due letture potrebbe scadere.
        $gettone = self::gettone('workspace');

        if ($gettone !== null) {
            return new self($gettone);
        }

        if (! Sessione::aperta()) {
            throw new GettoneRifiutato;
        }

        throw new LogicException('Nessun workspace nella sessione: prima Sessione::entra() coi dati di gettoni.crea.');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    public function get(string $percorso, array $query = []): array
    {
        return $this->chiama(fn (PendingRequest $richiesta) => $richiesta->get($percorso, $query), $percorso);
    }

    /**
     * Una GET condizionale (RFC 9110 §13.1.2): con la `versione` che chi chiama ha avuto (l'`etag` della risposta
     * precedente, com'è: `"abc"` o `W/"abc"`) manda `If-None-Match`; un 304 torna `['stato' => 304, 'etag' => …, 'corpo' => null]`
     * e vuol dire «ciò che hai è ancora valido». Un 200 torna `['stato' => 200, 'etag' => ?string, 'corpo' => il JSON]`.
     * Gli errori sono quelli di get(). Una `versione` che non è un entity-tag non parte: InvalidArgumentException.
     *
     * @param  array<string, mixed>  $query
     * @return array{stato: 200|304, etag: ?string, corpo: ?array<mixed>}
     */
    public function condizionale(string $percorso, ?string $versione = null, array $query = []): array
    {
        if ($versione !== null && ! self::entityTag($versione)) {
            throw new InvalidArgumentException('La versione dev\'essere un entity-tag («"abc"» o «W/"abc"»), com\'è arrivata nell\'etag.');
        }

        $esito = $this->chiama(
            fn (PendingRequest $richiesta) => ($versione === null ? $richiesta : $richiesta->withHeaders(['If-None-Match' => $versione]))
                ->get($percorso, $query),
            $percorso,
            condizionale: true,
            versione: $versione,
        );

        /** @var array{stato: 200|304, etag: ?string, corpo: ?array<mixed>} $esito */
        return $esito;
    }

    /**
     * Un'immagine di /v1 (la foto della persona, `io.foto.file.mostra`, #2870): una GET che torna un file piccolo, in memoria, e non JSON. Come
     * `condizionale()`: con la `versione` che chi chiama ha avuto (l'`etag` della risposta di prima, com'è) manda `If-None-Match`, e un 304 torna
     * `['stato' => 304, 'etag' => …, 'tipo' => null, 'corpo' => null]`. Un 200 torna `['stato' => 200, 'etag' => ?string, 'tipo' => il tipo,
     * 'corpo' => i byte]`; il tipo è uno di `IMMAGINI` e il file non supera `IMMAGINE_MASSIMA` byte, altrimenti `BackofficeNonRisponde`. Gli errori
     * sono quelli di get(): il 404 `foto_assente` è un `ErroreApi`. Il percorso è dentro /v1 senza query.
     *
     * @return array{stato: 200|304, etag: ?string, tipo: ?string, corpo: ?string}
     */
    public function immagine(string $percorso, ?string $versione = null): array
    {
        if ($versione !== null && ! self::entityTag($versione)) {
            throw new InvalidArgumentException('La versione dev\'essere un entity-tag («"abc"» o «W/"abc"»), com\'è arrivata nell\'etag.');
        }

        $esito = $this->controllata(
            fn (PendingRequest $richiesta) => ($versione === null ? $richiesta : $richiesta->withHeaders(['If-None-Match' => $versione]))->get($percorso),
            $percorso,
            true,
            $versione,
            false,
            true,
        );

        if (! is_array($esito)) {
            throw new LogicException('Una chiamata a un\'immagine torna un array.');
        }

        /** @var array{stato: 200|304, etag: ?string, tipo: ?string, corpo: ?string} $esito */
        return $esito;
    }

    /**
     * @param  array<string, mixed>  $corpo
     * @param  array<string, string>  $header
     * @param  array<string, mixed>  $query  `limite` e `cursore` di una ricerca a pagine (`…/ricerca`): il termine resta nel corpo, mai qui
     * @return array<mixed>
     */
    public function post(string $percorso, array $corpo = [], array $header = [], array $query = []): array
    {
        return $this->chiama(fn (PendingRequest $richiesta) => $richiesta->withHeaders($header)->withQueryParameters($query)->post($percorso, $corpo), $percorso);
    }

    /**
     * Un invio `multipart/form-data` con un solo file (la foto della persona, `io.foto.modifica`, #2870; la copertina e il materiale di una vetrina di
     * Bookings): `$campo` è il nome del campo (`file`), `$contenuto` i byte e `$nome` il nome che il browser aveva. Il backoffice rilegge il file e non si
     * fida del nome né del tipo. Gli errori sono quelli di ogni chiamata: il 422 sul pointer `#/file`, il 409 `limite_raggiunto` o `richiesta_in_corso`, il 429, sono un
     * `ErroreApi`.
     *
     * `$campi` sono i campi di testo accanto al file (`titolo`, `visibilita` di una voce del materiale). `$verbo` è `PATCH` (il default: una modifica) o
     * `POST` (una creazione, come `bookings.vetrine.materiale.crea`). Una modifica va come `POST` con `_method=PATCH` nel corpo (il method override di
     * Laravel): PHP riempie `$_FILES` solo per un POST, e un `PATCH` multipart arriva al backoffice senza il file (422 `obbligatorio` su `#/file`);
     * una creazione è già una POST e non porta `_method`. `$chiave` è la `Idempotency-Key` (una nuova per ogni invio voluto dalla persona: un
     * rinvio dello stesso invio la riusa).
     *
     *     Api::persona()->caricaFile('/v1/io/foto', 'file', $contenuto, 'foto.jpg');
     *     Api::workspace()->caricaFile("/v1/bookings/vetrine/{$id}/materiale", 'file', $pdf, 'scheda.pdf', ['titolo' => 'Scheda'], 'POST', $chiave);
     *
     * @param  array<string, scalar>  $campi
     * @return array<mixed>
     *
     * @throws InvalidArgumentException se `$verbo` non è `POST` né `PATCH`
     */
    public function caricaFile(string $percorso, string $campo, string $contenuto, string $nome, array $campi = [], string $verbo = 'PATCH', ?string $chiave = null): array
    {
        if (! in_array($verbo, ['POST', 'PATCH'], true)) {
            throw new InvalidArgumentException('Un caricamento è una POST o una PATCH (con _method).');
        }

        $parti = array_map(strval(...), $campi);

        if ($verbo === 'PATCH') {
            $parti = ['_method' => 'PATCH'] + $parti;
        }

        return $this->chiama(fn (PendingRequest $richiesta) => ($chiave === null ? $richiesta : $richiesta->withHeaders(['Idempotency-Key' => $chiave]))
            ->attach($campo, $contenuto, $nome)->post($percorso, $parti), $percorso);
    }

    /**
     * @param  array<string, mixed>  $corpo
     * @param  array<string, string>  $header
     * @return array<mixed>
     */
    public function patch(string $percorso, array $corpo = [], array $header = []): array
    {
        return $this->chiama(fn (PendingRequest $richiesta) => $richiesta->withHeaders($header)->patch($percorso, $corpo), $percorso);
    }

    /**
     * La query (es. `sposta_in` di crm.fasi.elimina) va nei parametri della richiesta, mai nel percorso, e mai nel corpo: un DELETE di
     * /v1 non ha corpo.
     *
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    public function delete(string $percorso, array $query = []): array
    {
        return $this->chiama(fn (PendingRequest $richiesta) => $richiesta->withQueryParameters($query)->delete($percorso), $percorso);
    }

    /**
     * Una scrittura di cui servono lo stato e gli header (#4552): `$verbo` è `post`, `patch` o `delete`, e `$header` parte anche su un
     * delete (`If-Match`). Torna `stato`, l'`etag` della risposta (la versione per il prossimo `If-Match`), `annullamento` (l'id della
     * scrittura, quando il backoffice la dà annullabile) e il `corpo` (`null` su un 204). Un header assente o di forma strana è `null`.
     * Gli errori sono quelli di ogni chiamata (412 `precondizione_fallita` è un `ErroreApi`).
     *
     *     $r = Api::workspace()->scrivi('delete', "/v1/project/progetti/{$p}/righe/{$id}", header: ['If-Match' => $etag]);
     *
     * @param  'post'|'patch'|'delete'  $verbo
     * @param  array<string, mixed>  $corpo  vuoto su un delete: un DELETE di /v1 non ha corpo
     * @param  array<string, string>  $header
     * @return array{stato: int, etag: ?string, annullamento: ?string, corpo: ?array<mixed>}
     *
     * @throws InvalidArgumentException se `$verbo` non è uno dei tre, o un delete ha un corpo
     */
    public function scrivi(string $verbo, string $percorso, array $corpo = [], array $header = []): array
    {
        if (! in_array($verbo, ['post', 'patch', 'delete'], true) || ($verbo === 'delete' && $corpo !== [])) {
            throw new InvalidArgumentException('Una scrittura è una post, una patch o una delete (senza corpo).');
        }

        $risposta = null;
        $letto = $this->chiama(function (PendingRequest $richiesta) use ($verbo, $percorso, $corpo, $header, &$risposta) {
            return $risposta = $richiesta->withHeaders($header)->{$verbo}($percorso, $corpo);
        }, $percorso);

        $annullamento = trim($risposta->header('Annullamento'));

        return [
            'stato' => $risposta->status(),
            'etag' => self::etag($risposta),
            'annullamento' => preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $annullamento) === 1 ? $annullamento : null,
            'corpo' => $risposta->status() === 204 ? null : $letto,
        ];
    }

    /**
     * Tutti gli elementi di una lista a cursore: chiede le pagine una dopo l'altra, col `successivo` di ognuna, fino a
     * quella che lo ha `null`. Un errore a metà lancia: mai una lista vuota o a metà.
     *
     * @param  array<string, mixed>  $query
     * @return list<mixed>
     */
    public function tutti(string $percorso, array $query = []): array
    {
        $elementi = [];
        $cursore = null;

        for ($pagina = 0; $pagina < self::PAGINE; $pagina++) {
            $risposta = $this->get($percorso, $cursore === null ? $query : [...$query, 'cursore' => $cursore]);

            if (! isset($risposta['data']) || ! is_array($risposta['data']) || ! array_is_list($risposta['data'])
                || ! array_key_exists('successivo', $risposta)) {
                throw new BackofficeNonRisponde("La risposta di GET {$percorso} non è una lista di /v1.");
            }

            array_push($elementi, ...$risposta['data']);
            $cursore = $risposta['successivo'];

            if ($cursore === null) {
                return $elementi;
            }

            if (! is_string($cursore)) {
                throw new BackofficeNonRisponde("Il successivo di GET {$percorso} non è un cursore.");
            }
        }

        throw new BackofficeNonRisponde("GET {$percorso} ha più di ".self::PAGINE.' pagine.');
    }

    /**
     * Una lista a cursore letta a pagine fino a un tetto (#2021): come `tutti()`, ma oltre `$pagine` pagine non lancia. Torna gli
     * elementi letti e il segno `tagliato`, così una pagina li mostra e dice che ce ne sono altri (mai «Zeiras non risponde» per una
     * lista lunga). `limite` è 100, il massimo di /v1, se la query non lo porta; quello della query vale. Un errore a metà, una
     * risposta che non è una lista di /v1 (senza `data` lista o senza `successivo`), un `successivo` che non è testo (o è vuoto) e un
     * cursore già dato (rileggerebbe le stesse pagine fino al tetto, con i doppioni) lanciano `BackofficeNonRisponde`; gli errori di
     * /v1 escono come da `get()` (`ErroreApi`, `GettoneRifiutato`: il 429 di un freno a pagina 37 sale a chi chiama, com'è per
     * `tutti()`). Mai una lista a metà senza il segno.
     *
     * @param  array<string, mixed>  $query
     * @param  positive-int  $pagine  il tetto di pagine; con `limite` 100 sono al più `$pagine` × 100 elementi
     */
    public function elenco(string $percorso, array $query = [], int $pagine = self::PAGINE): Elenco
    {
        if ($pagine < 1) {
            throw new InvalidArgumentException('Il tetto dev\'essere di almeno una pagina.');
        }

        $query['limite'] ??= self::LIMITE;
        $elementi = [];
        $cursore = null;
        $totale = null;
        // Il cursore da cui chi chiama riparte è già dato: se il backoffice lo ripete, si scopre alla prima risposta.
        $visti = isset($query['cursore']) && is_string($query['cursore']) ? [$query['cursore'] => true] : [];

        for ($pagina = 0; $pagina < $pagine; $pagina++) {
            $risposta = $this->get($percorso, $cursore === null ? $query : [...$query, 'cursore' => $cursore]);

            if (! isset($risposta['data']) || ! is_array($risposta['data']) || ! array_is_list($risposta['data'])
                || ! array_key_exists('successivo', $risposta)) {
                throw new BackofficeNonRisponde("La risposta di GET {$percorso} non è una lista di /v1.");
            }

            array_push($elementi, ...$risposta['data']);
            $cursore = $risposta['successivo'];
            // Il `totale` che la risposta ha (un intero ≥ 0), dell'ultima pagina letta; altrimenti nessuno.
            $totale = isset($risposta['totale']) && is_int($risposta['totale']) && $risposta['totale'] >= 0 ? $risposta['totale'] : null;

            if ($cursore === null) {
                return new Elenco($elementi, false, null, $totale);
            }

            if (! is_string($cursore) || $cursore === '') {
                throw new BackofficeNonRisponde("Il successivo di GET {$percorso} non è un cursore.");
            }

            if (isset($visti[$cursore])) {
                throw new BackofficeNonRisponde("Il successivo di GET {$percorso} ripete un cursore già dato.");
            }

            $visti[$cursore] = true;
        }

        return new Elenco($elementi, true, $cursore, $totale);
    }

    /**
     * I freni del backoffice all'ultima risposta di questa istanza, da `RateLimit-Policy` e `RateLimit` (#1911): il residuo per
     * nome di freno, anche dopo un errore (il 429 del freno compreso: si legge nel `catch`). `null` è «nessun freno noto»:
     * prima della prima chiamata, dopo una risposta senza le intestazioni, o se il backoffice non ha risposto.
     */
    public function freni(): ?Freni
    {
        return $this->freni;
    }

    /**
     * Una GET di /v1 passata a flusso, per le risposte che non sono JSON (l'esportazione CSV del CRM, `crm.persone.esportazione.mostra`
     * e `crm.organizzazioni.esportazione.mostra`, #1906): il percorso è dentro /v1 dello stesso host, senza query (la query sta in
     * `$query`), con lo stesso gettone o la stessa firma delle altre chiamate e un redirect non si segue. Gli errori sono quelli di ogni
     * chiamata: `ErroreApi` (il 429 col suo `Retry-After`), `GettoneRifiutato`, `BackofficeNonRisponde`. Il corpo non si legge qui e non
     * sta mai tutto in memoria: lo legge, a blocchi e entro `zr-auth.scarico` secondi, chi usa lo Scaricamento. Un tipo che non è fra
     * `Scaricamento::TIPI` non è un file: `BackofficeNonRisponde`.
     *
     * @param  array<string, mixed>  $query
     */
    public function scarica(string $percorso, array $query = []): Scaricamento
    {
        return $this->scaricamento($percorso, fn (PendingRequest $richiesta) => $richiesta->withOptions($this->aFlusso())->withQueryParameters($query)->get($percorso));
    }

    /**
     * Lo stesso scaricamento a flusso, ma con una POST senza corpo: per un file che il backoffice dà una volta sola (`workspace.esportazioni.scaricamento.crea`,
     * #2015), dove il metodo è una POST perché ha un effetto (consuma lo ZIP). Stesso gettone, stessi errori, stesso `Scaricamento` di `scarica`; il
     * percorso è dentro /v1 senza query, e un 403 `conferma_richiesta` arriva come `ErroreApi` prima del primo byte. `$nome` è il nome del file
     * che resta se il backoffice non ne manda uno che vale (ripulito come ogni nome), per esempio `zeiras-workspace-dati.zip`: senza, quello del tipo.
     * `$corpo` è il corpo JSON, se il metodo ne ha uno (i filtri di `staff.registro.esportazioni.crea`); vuoto, la POST non porta corpo.
     *
     * @param  array<string, mixed>  $corpo
     *
     *     return Api::workspace()->scaricaConPost("/v1/workspace/esportazioni/{$id}/scaricamento")->comeRisposta();
     */
    public function scaricaConPost(string $percorso, ?string $nome = null, array $corpo = []): Scaricamento
    {
        return $this->scaricamento($percorso, fn (PendingRequest $richiesta) => $corpo === []
            ? $richiesta->withOptions($this->aFlusso())->post($percorso)
            : $richiesta->withOptions($this->aFlusso())->post($percorso, $corpo), $nome);
    }

    /** @return array{stream: true, read_timeout: int<1, max>} */
    private function aFlusso(): array
    {
        return ['stream' => true, 'read_timeout' => max(1, (int) config('zr-auth.letture'))];
    }

    /** @param  \Closure(PendingRequest): Response  $invia */
    private function scaricamento(string $percorso, \Closure $invia, ?string $nome = null): Scaricamento
    {
        $risposta = $this->controllata($invia, $percorso, false, null, true);

        if (! $risposta instanceof Response) {
            throw new LogicException('Una chiamata a flusso torna una risposta.');
        }

        if ($risposta->status() !== 200) {
            throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()} a uno scaricamento, non un 200.", riprovaFra: self::riprovaFra($risposta));
        }

        return Scaricamento::da($risposta, $nome);
    }

    /**
     * @param  \Closure(PendingRequest): Response  $invia
     * @return array<mixed>
     */
    private function chiama(\Closure $invia, string $percorso, bool $condizionale = false, ?string $versione = null): array
    {
        $esito = $this->controllata($invia, $percorso, $condizionale, $versione, false);

        return is_array($esito) ? $esito : throw new LogicException('Una chiamata JSON torna un array.');
    }

    /**
     * Il percorso, la spedizione e i controlli che ogni chiamata ha in comune: il freno letto, un 3xx, il gettone rifiutato (401),
     * l'errore di /v1. Con `$flusso` una risposta riuscita torna com'è, col corpo ancora da leggere (`scarica`); con `$immagine` torna il file
     * piccolo (`immagine`); altrimenti il suo JSON.
     *
     * @param  \Closure(PendingRequest): Response  $invia
     * @return array<mixed>|Response
     */
    private function controllata(\Closure $invia, string $percorso, bool $condizionale, ?string $versione, bool $flusso, bool $immagine = false): array|Response
    {
        // Niente resta della chiamata prima: una chiamata che non parte, o un guasto del trasporto, lascia nessun freno noto.
        $this->freni = null;

        // Il gettone va solo al backoffice: un percorso che porta altrove (un indirizzo intero, `//host`) non parte. La query
        // sta in `$query`: in un GET Guzzle sostituirebbe in silenzio quella scritta nel percorso.
        // Uno scaricamento vuole di più: `/v1` o `/v1/…` e nessun segmento `..` (`/v1/../up` resterebbe sullo stesso host, ma fuori da /v1).
        $dentro = ! ($flusso || $immagine) || ($percorso === '/v1' || str_starts_with($percorso, '/v1/')) && ! str_contains($percorso, '/..') && ! str_contains($percorso, '\\');

        if (! str_starts_with($percorso, '/v1') || ! $dentro || str_contains($percorso, '?') || str_contains($percorso, '#')) {
            throw new InvalidArgumentException("Il percorso dev'essere un percorso di /v1 («/v1/…»), senza query: non «{$percorso}».");
        }

        $richiesta = Http::baseUrl(self::indirizzo())
            ->timeout((int) config($flusso ? 'zr-auth.scarico' : 'zr-auth.timeout'))
            ->connectTimeout((int) config('zr-auth.connessione'))
            // Un redirect non si segue (R31): un 307 rimanderebbe il corpo, una password compresa, al Location, e il tetto
            // di tempo varrebbe per ogni salto.
            ->withoutRedirecting()
            ->accept($flusso ? implode(', ', Scaricamento::TIPI) : ($immagine ? implode(', ', self::IMMAGINI) : 'application/json'))
            ->withHeaders(['Accept-Language' => app()->getLocale()]);

        if ($this->gettone !== null) {
            $richiesta = $richiesta->withToken($this->gettone);
        }

        if ($this->ipDelClient !== null) {
            $richiesta = $richiesta->withHeaders(['X-Zeiras-Client-Ip' => $this->ipDelClient]);
        }

        if ($this->gettone === null || $this->conLaFirma) {
            $richiesta = $this->firmata($richiesta);
        }

        try {
            $risposta = $invia($richiesta);
        } catch (HttpClientException $e) {
            // Ogni guasto del trasporto (R30): la connessione che non si apre o che cade, anche dopo lo stato. Con Guzzle 8 un
            // trasferimento che si rompe dopo lo stato di un 4xx o di un 5xx arriva come RequestException, non come
            // ConnectionException.
            throw new BackofficeNonRisponde('Il backoffice non risponde.', previous: $e);
        }

        $this->freni = Freni::daRisposta($risposta);

        // Il 304 di una GET condizionale non è un redirect e non è un errore: la versione di chi chiama è ancora quella buona.
        // Senza una versione mandata nessuno lo ha chiesto, e quel 304 è un backoffice che sbaglia.
        if ($condizionale && $risposta->status() === 304) {
            if ($versione === null) {
                throw new BackofficeNonRisponde('Il backoffice ha risposto 304 a una GET senza condizione.');
            }

            return $immagine
                ? ['stato' => 304, 'etag' => self::etag($risposta), 'tipo' => null, 'corpo' => null]
                : ['stato' => 304, 'etag' => self::etag($risposta), 'corpo' => null];
        }

        // Un redirect non è mai un problema di /v1 (RFC 9457): è nginx o il trasporto, non il backoffice che risponde
        // nella forma giusta. Un 5xx invece può portare un problema leggibile (es. 503 turnstile_non_disponibile, con
        // `codice`, `title` e `detail`): si guarda il corpo prima di arrendersi.
        if ($risposta->redirect()) {
            throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()}.");
        }

        $corpo = self::json($risposta);

        // Un 401 è il gettone che non vale: si chiude la sessione. Non lo è `cliente_non_riconosciuto` di una rotta senza gettone:
        // quello è il frontend configurato male (nome o segreto sbagliati, orologio spostato), e deve vedersi nel log, non
        // rimandare in silenzio all'ingresso (che rimanderebbe qui, e a ogni registrazione). Né lo sono i due 401 dell'ingresso dello staff
        // (#2911): un codice del secondo fattore sbagliato e un invito che non vale sono risposte, non un gettone chiuso.
        if ($risposta->status() === 401 && $this->ipDelClient === null && ! in_array($corpo['codice'] ?? null, self::UNAUTORIZZATI_CHE_NON_SONO_IL_GETTONE, true)) {
            throw new GettoneRifiutato(ErroreApi::daRisposta($risposta, $corpo));
        }

        if ($risposta->failed()) {
            if ($corpo === null) {
                throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()} senza un problema JSON.", riprovaFra: self::riprovaFra($risposta));
            }

            $errore = ErroreApi::daRisposta($risposta, $corpo);

            throw $risposta->status() === 403 && $errore->codice === 'accettazione_richiesta' ? AccettazioneRichiesta::da($errore) : $errore;
        }

        if ($flusso) {
            return $risposta;
        }

        if ($immagine) {
            $tipo = strtolower(trim(explode(';', (string) $risposta->header('Content-Type'))[0]));

            if ($risposta->status() !== 200 || ! in_array($tipo, self::IMMAGINI, true)) {
                throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()} a un'immagine, non un 200 con un tipo che vale.");
            }

            if (strlen($risposta->body()) > self::IMMAGINE_MASSIMA) {
                throw new BackofficeNonRisponde("Il backoffice ha mandato un'immagine oltre i ".self::IMMAGINE_MASSIMA.' byte.');
            }

            return ['stato' => 200, 'etag' => self::etag($risposta), 'tipo' => $tipo, 'corpo' => $risposta->body()];
        }

        if ($condizionale) {
            if ($risposta->status() !== 200 || $corpo === null) {
                throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()} a una GET condizionale, non un 200 con JSON.");
            }

            return ['stato' => 200, 'etag' => self::etag($risposta), 'corpo' => $corpo];
        }

        if ($risposta->status() === 204) {
            return [];
        }

        return $corpo ?? throw new BackofficeNonRisponde("Il backoffice ha risposto {$risposta->status()} senza JSON.", riprovaFra: self::riprovaFra($risposta));
    }

    /** Il `Retry-After` in secondi di un 5xx, come `ErroreApi::riprovaFra`; null per ogni altro stato, se manca o non è un intero. */
    private static function riprovaFra(Response $risposta): ?int
    {
        $riprova = $risposta->header('Retry-After');

        return $risposta->status() >= 500 && ctype_digit($riprova) ? (int) $riprova : null;
    }

    /** L'ETag della risposta, se è un entity-tag; altrimenti `null`: un valore strano non passa a chi chiama. */
    private static function etag(Response $risposta): ?string
    {
        $etag = trim($risposta->header('ETag'));

        return self::entityTag($etag) ? $etag : null;
    }

    /** RFC 9110 §8.8.3: `"` + caratteri visibili senza `"` + `"`, con `W/` davanti se è debole. Niente spazi, CR o LF. */
    private static function entityTag(string $valore): bool
    {
        return preg_match('#^(?:W/)?"[\x21\x23-\x7E]*"\z#', $valore) === 1;
    }

    /** Il corpo, se è JSON: `application/json`, e ogni `application/*+json` (application/problem+json, RFC 9457). */
    private static function json(Response $risposta): ?array
    {
        $tipo = strtolower(trim(explode(';', (string) $risposta->header('Content-Type'))[0]));

        if ($tipo !== 'application/json' && preg_match('#^application/[a-z0-9.!\#$&^_+-]+\+json$#', $tipo) !== 1) {
            return null;
        }

        $corpo = json_decode($risposta->body(), true);

        return is_array($corpo) ? $corpo : null;
    }

    /**
     * Le rotte senza gettone dichiarano l'IP vero della persona con quattro header firmati (#1447): `Zr-Cliente` (il nome di
     * questo frontend, `zr-auth.cliente`), `Zr-Ip` (l'IP che Laravel vede nella richiesta del browser), `Zr-Istante` e
     * `Zr-Firma`, l'HMAC-SHA256 di `zr1`, client, istante, metodo, percorso e IP, uno per riga, col segreto
     * (`zr-auth.segreto`, ZR_BACKOFFICE_SEGRETO). Si firma alla spedizione, col metodo e il percorso veri. Senza il nome, il
     * segreto o una richiesta del browser (un comando artisan o un job in coda: Laravel lega comunque una richiesta, con
     * 127.0.0.1) non si manda niente e il backoffice la conta fra gli anonimi: mai un X-Forwarded-For, che un chiamante
     * qualsiasi può scrivere.
     *
     * Per i `POST` su `/v1/accessi…` (le cinque strade che aprono un accesso) i header diventano sei (#2212): `Zr-Agente` (lo user-agent del browser) e `Zr-Luogo`
     * (`PAESE` o `PAESE;città`, la città con la percent-encoding, dalle intestazioni di Cloudflare `CF-IPCountry` e `CF-IPCity`, che si credono solo se la richiesta viene da un proxy
     * fidato: `request()->isFromTrustedProxy()`, o se `ZR_AUTH_LUOGO_DA_CLOUDFLARE` è acceso). La firma allora è `zr2` e li porta, uno per riga, vuoto se manca; senza nessuno dei due è `zr1` come prima.
     */
    private function firmata(PendingRequest $richiesta): PendingRequest
    {
        $cliente = config('zr-auth.cliente');
        $segreto = config('zr-auth.segreto');
        // Da console la richiesta legata è finta (127.0.0.1): tutti i comandi e i job dividerebbero un secchio. Nei test, che girano
        // in console, la richiesta è quella che il test ha preparato.
        $delBrowser = app()->bound('request') && (! app()->runningInConsole() || app()->runningUnitTests());
        $ip = $delBrowser ? request()->ip() : null;
        $agente = $delBrowser ? self::agenteDelBrowser() : null;
        $luogo = $delBrowser ? self::luogoDelBrowser() : null;

        if (! is_string($cliente) || $cliente === '' || ! is_string($segreto) || $segreto === '' || ! is_string($ip) || $ip === '') {
            return $richiesta;
        }

        return $richiesta->withRequestMiddleware(function (RequestInterface $spedita) use ($cliente, $segreto, $ip, $agente, $luogo): RequestInterface {
            $istante = Carbon::now()->timestamp;
            $percorso = $spedita->getUri()->getPath();
            $metodo = strtoupper($spedita->getMethod());
            // Dove e con che cosa si è entrati lo dicono solo le strade che aprono un accesso (#2212): le altre non ne hanno bisogno e non lo mandano.
            $dellAccesso = $metodo === 'POST' && ($percorso === '/v1/accessi' || str_starts_with($percorso, '/v1/accessi/'));
            $dichiarati = $dellAccesso && ($agente !== null || $luogo !== null);
            $firma = hash_hmac('sha256', ($dichiarati ? 'zr2' : 'zr1')."\n{$cliente}\n{$istante}\n{$metodo}\n{$percorso}\n{$ip}".($dichiarati ? "\n{$agente}\n{$luogo}" : ''), $segreto);

            $spedita = $spedita
                ->withHeader('Zr-Cliente', $cliente)
                ->withHeader('Zr-Ip', $ip)
                ->withHeader('Zr-Istante', (string) $istante)
                ->withHeader('Zr-Firma', $firma);

            if ($dichiarati) {
                $spedita = $agente !== null ? $spedita->withHeader('Zr-Agente', $agente) : $spedita;
                $spedita = $luogo !== null ? $spedita->withHeader('Zr-Luogo', $luogo) : $spedita;
            }

            return $spedita;
        });
    }

    /**
     * Lo user-agent del browser, se è un testo che il backoffice legge (da 1 a 512 caratteri, senza caratteri di controllo): oltre, il backoffice non lo legge e non c'è motivo di mandarlo.
     */
    private static function agenteDelBrowser(): ?string
    {
        $agente = request()->userAgent();

        return is_string($agente) && $agente !== '' && strlen($agente) <= 512 && preg_match('/[\x00-\x1f\x7f]/', $agente) !== 1 ? $agente : null;
    }

    /**
     * Il luogo dalle intestazioni di Cloudflare, `PAESE` o `PAESE;città` (la città con la percent-encoding): solo se la richiesta viene da un proxy fidato o se `zr-auth.luogo_da_cloudflare` è acceso (altrimenti chiunque scriverebbe
     * `CF-IPCountry`), con un paese di due lettere maiuscole e una città di UTF-8 valido fino a 100 caratteri. `XX` e `T1` non dicono un luogo.
     */
    private static function luogoDelBrowser(): ?string
    {
        $richiesta = request();

        if (! $richiesta->isFromTrustedProxy() && config('zr-auth.luogo_da_cloudflare') !== true) {
            return null;
        }

        $paese = $richiesta->headers->get('CF-IPCountry');

        if (! is_string($paese) || preg_match('/^[A-Z]{2}\z/', $paese) !== 1 || in_array($paese, ['XX', 'T1'], true)) {
            return null;
        }

        $citta = $richiesta->headers->get('CF-IPCity');

        if (! is_string($citta) || $citta === '' || ! mb_check_encoding($citta, 'UTF-8') || mb_strlen($citta) > 100 || preg_match('/[\x00-\x1f\x7f]/', $citta) === 1) {
            return $paese;
        }

        return $paese.';'.rawurlencode($citta);
    }

    /** ZR_API_URL, senza la barra finale; un indirizzo che non è https non parte. */
    private static function indirizzo(): string
    {
        $indirizzo = rtrim((string) config('zr-auth.api'), '/');

        if (! str_starts_with(strtolower($indirizzo), 'https://')) {
            throw new IndirizzoNonSicuro($indirizzo);
        }

        return $indirizzo;
    }

    /** Il gettone della sessione, se non è scaduto: `accesso` o `workspace`. */
    private static function gettone(string $quale): ?string
    {
        if (! Sessione::aperta()) {
            return null;
        }

        $stato = session(Sessione::CHIAVE);
        $gettone = $stato['gettoni'][$quale] ?? null;

        return is_string($gettone) && Carbon::parse($stato['scade_il'])->isFuture() ? $gettone : null;
    }
}
