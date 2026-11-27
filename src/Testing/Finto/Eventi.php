<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\Request;
use InvalidArgumentException;
use LogicException;

/**
 * Gli eventi del workspace nel backoffice finto (#2853): `eventi.elenca` e `eventi.ultimo.mostra`, con la forma dello schema
 * Evento (Forme::evento), l'ordine di `sequence`, i 30 giorni dall'istante dell'evento e il 410 `cursore_scaduto` di EventiController.
 *
 * Il finto non modella gli eventi che le scritture lasciano nel backoffice vero: ogni workspace ha la sua nascita
 * (`com.zeiras.workspace.creato`, `sequence` 1) e gli altri li mette il test con registraEvento(). Il `sequence` è per workspace e
 * cresce di uno, senza buchi.
 */
trait Eventi
{
    /** Per quanti giorni dall'istante dell'evento eventi.elenca lo legge (EventiController::GIORNI). */
    private const EVENTI_GIORNI = 30;

    /** Al più quanti tipi in `tipo` (EventiRequest::TIPI_AL_MASSIMO). */
    private const EVENTI_TIPI_AL_MASSIMO = 20;

    /** Un tipo di evento (EventiRequest::TIPO): `com.zeiras.` e poi parole minuscole separate da punti. */
    private const EVENTI_TIPO = '/^(?=.{1,120}\z)com\.zeiras(\.[a-z0-9]+){1,10}\z/';

    /** Gli istanti di `da` e `a` (EventiRequest::ISTANTI): con o senza i millisecondi, sempre in UTC. */
    private const EVENTI_ISTANTI = ['Y-m-d\TH:i:s\Z', 'Y-m-d\TH:i:s.v\Z'];

    /** Le cifre del `sequence` (Evento::CIFRE). */
    private const EVENTI_CIFRE = 12;

    /** @var array<string, list<array<string, mixed>>> gli eventi di ogni workspace, in ordine di `sequence` */
    private array $eventiDelWorkspace = [];

    /**
     * Un evento nel log del workspace, come lo scrive il backoffice con una scrittura: il `sequence` è il successivo, l'istante
     * è adesso se il test non lo dice (e si legge per 30 giorni da lì), l'`id` è un ULID nuovo. `$autore` è l'id di una persona
     * del finto o null, `$causa` l'operationId che l'ha prodotto o null.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array<string, mixed>  $data  il `data` dell'evento: un oggetto anche se vuoto
     * @return array<string, mixed> l'evento, come lo dà eventi.elenca
     */
    public function registraEvento(array $workspace, string $tipo, string $subject, array $data = [], ?CarbonImmutable $istante = null, ?string $autore = null, ?string $causa = null): array
    {
        if ($autore !== null && ! isset($this->persone[$autore])) {
            throw new InvalidArgumentException('La persona non è del finto: nasce con persona().');
        }

        $evento = $this->scriviEvento($this->workspaceDelFinto($workspace), $tipo, $subject, $data, $istante, $autore, $causa);

        // Come lo legge chi chiama la lista: gli oggetti JSON sono array, e un `data` vuoto è [].
        return json_decode(json_encode($evento, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /** La nascita di un workspace (Workspace::booted del backoffice): il primo evento, con l'id e l'istante in `data`. */
    private function nascitaDelWorkspace(string $workspace, string $proprietario): void
    {
        $adesso = now()->toImmutable()->startOfMillisecond();
        $this->workspaceCreatoIl[$workspace] = $adesso;

        $this->scriviEvento($workspace, 'com.zeiras.workspace.creato', '/v1/workspace', ['id' => $workspace, 'aggiornata_il' => self::iso($adesso)], $adesso, $proprietario, 'io.workspace.crea');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scriviEvento(string $workspace, string $tipo, string $subject, array $data, ?CarbonImmutable $istante, ?string $autore, ?string $causa): array
    {
        // L'ordine delle chiavi è quello di Forme::evento; `data` resta un oggetto anche se è vuoto (in JSON un array vuoto è una lista).
        $evento = [
            'specversion' => '1.0',
            'id' => self::id(),
            'source' => 'https://api.zeiras.com/workspace/'.$workspace,
            'type' => $tipo,
            'subject' => $subject,
            'time' => self::iso($istante ?? now()->toImmutable()->startOfMillisecond()),
            'sequence' => str_pad((string) (count($this->eventiDelWorkspace[$workspace] ?? []) + 1), self::EVENTI_CIFRE, '0', STR_PAD_LEFT),
            'autore' => $autore,
            // Il finto non ha gettoni per esecuzione: come il backoffice per ogni altra scrittura, `null` (#4477).
            'agente' => null,
            'causa' => $causa,
            'datacontenttype' => 'application/json',
            'data' => (object) $data,
        ];

        $this->eventiDelWorkspace[$workspace][] = $evento;

        return $evento;
    }

    /**
     * eventi.elenca (EventiController::elenca): gli eventi del workspace del gettone in ordine di `sequence`, per i 30 giorni dall'istante
     * dell'evento. `dopo` (da 1 a 12 cifre, anche senza gli zeri davanti) parte dall'evento dopo; non va col `cursore` (422 `dopo`).
     * Il punto di chi chiama vale se l'evento subito dopo è nei 30 giorni o se è l'ultimo; oltre l'ultimo, o con l'evento dopo più
     * vecchio, è 410 `cursore_scaduto`, dopo i 422 sui parametri.
     *
     * In più, facoltativi (#2731): `tipo` (da uno a 20 tipi separati da virgola), `autore` (un ULID), `da` e `a` (istanti ISO 8601 UTC,
     * estremi compresi: `a` senza i millisecondi vale fino alla fine di quel secondo) restringono la lista, tutti insieme (AND); `ordine`
     * (`sequence`, di partenza, o `recenti`) la dà dal più recente, e `recenti` non va con `dopo` (422 `dopo`). Il cursore è legato ai
     * filtri e all'ordine: uno preso con altri non vale (422 `cursore`).
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaEventi(Request $richiesta): array
    {
        $workspace = $this->delWorkspace($richiesta);
        $query = self::query($richiesta);
        $lista = $this->listaDegliEventi($query);

        return $this->pagina(
            $richiesta, $lista, 'sequence',
            fn () => $this->eventiDaLeggere($workspace, self::query($richiesta), $lista),
            fn (array $evento) => [$evento['sequence']],
            fn (string $sequence) => [$sequence],
            dalPiuRecente: ($query['ordine'] ?? null) === 'recenti',
            regole: ['dopo' => ['bail', 'sometimes', 'string', function (string $attributo, mixed $valore, Closure $fail) {
                // \z e non $: il $ di PCRE accetta anche un a capo in fondo.
                if (! is_string($valore) || preg_match('/^[0-9]{1,'.self::EVENTI_CIFRE.'}\z/', $valore) !== 1) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.sequenza')->translate();
                }
            }, 'prohibits:cursore', function (string $attributo, mixed $valore, Closure $fail) use ($query) {
                if (($query['ordine'] ?? null) === 'recenti') {
                    $this->testi->dichiara($attributo, 'campo_vietato');
                    $fail('validation.prohibited')->translate(['attribute' => $this->testi->nome($attributo)]);
                }
            }],
                'tipo' => ['bail', 'sometimes', 'string', function (string $attributo, mixed $valore, Closure $fail) {
                    $tipi = self::tipiDegliEventi($valore);

                    if (count($tipi) > self::EVENTI_TIPI_AL_MASSIMO) {
                        $this->testi->dichiara($attributo, 'fuori_intervallo');
                        $fail('validation.max.array')->translate(['attribute' => $this->testi->nome($attributo), 'max' => self::EVENTI_TIPI_AL_MASSIMO]);
                    } elseif (array_filter($tipi, fn (string $tipo) => preg_match(self::EVENTI_TIPO, $tipo) !== 1) !== []) {
                        $this->testi->dichiara($attributo, 'formato');
                        $fail('validation.regex')->translate(['attribute' => $this->testi->nome($attributo)]);
                    } elseif (count($tipi) !== count(array_unique($tipi))) {
                        $this->testi->dichiara($attributo, 'duplicato');
                        $fail('validation.distinct')->translate(['attribute' => $this->testi->nome($attributo)]);
                    }
                }],
                'autore' => ['bail', 'sometimes', 'string', 'ulid'],
                'da' => ['bail', 'sometimes', 'string', 'date_format:'.implode(',', self::EVENTI_ISTANTI)],
                'a' => ['bail', 'sometimes', 'string', 'date_format:'.implode(',', self::EVENTI_ISTANTI), function (string $attributo, mixed $valore, Closure $fail) use ($query) {
                    $inizio = is_string($query['da'] ?? null) ? self::istanteDegliEventi($query['da']) : null;
                    $fine = is_string($valore) ? self::istanteDegliEventi($valore) : null;

                    if ($inizio !== null && $fine !== null && $fine < $inizio) {
                        $this->testi->dichiara($attributo, 'fuori_intervallo');
                        $fail('validation.after_or_equal')->translate(['attribute' => $this->testi->nome($attributo), 'date' => 'da']);
                    }
                }],
                'ordine' => ['bail', 'sometimes', 'string', 'in:sequence,recenti'],
            ],
        );
    }

    /**
     * La lista del cursore (EventiRequest::lista): senza filtri e ordine è quella di sempre; con filtri o con `recenti` porta anche la
     * loro impronta, perché un cursore preso con altri non vale. Gira prima della validazione: un valore che non va non la ferma.
     *
     * @param  array<string, mixed>  $query
     */
    private function listaDegliEventi(array $query): string
    {
        $tipi = self::tipiDegliEventi($query['tipo'] ?? null);
        sort($tipi);
        $filtri = [
            $tipi,
            is_string($query['autore'] ?? null) ? strtolower($query['autore']) : null,
            is_string($query['da'] ?? null) ? $query['da'] : null,
            is_string($query['a'] ?? null) ? $query['a'] : null,
            ($query['ordine'] ?? null) === 'recenti' ? 'recenti' : null,
        ];

        return $filtri === [[], null, null, null, null] ? 'eventi.elenca' : 'eventi.elenca:'.substr(hash('sha256', json_encode($filtri, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
    }

    /**
     * Gli eventi da cui parte la pagina, e il 410 se il punto è scaduto. Con un cursore la pagina taglia da sé; con `dopo` qui. Il punto lo
     * giudica l'evento subito dopo, con o senza filtri; dal più recente non c'è un punto da giudicare e la lista è quella dei 30 giorni.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function eventiDaLeggere(string $workspace, array $query, string $lista): array
    {
        $eventi = $this->eventiDelWorkspace[$workspace] ?? [];
        $soglia = self::iso(now()->toImmutable()->subDays(self::EVENTI_GIORNI));
        // Un parametro vuoto non arriva qui: per la validazione è null, e `dopo=` è 422 come nel backoffice.
        $dopoDato = isset($query['dopo']) ? (int) $query['dopo'] : null;
        $cursore = isset($query['cursore']) ? (int) $this->leggiCursore($lista, 'sequence', $query['cursore']) : null;
        $punto = $dopoDato ?? $cursore;
        $recenti = ($query['ordine'] ?? null) === 'recenti';

        // Dal più vecchio evento dei 30 giorni in poi, anche se uno dopo di lui avesse un istante più vecchio (il numero comanda).
        $dei30Giorni = [];
        foreach ($eventi as $indice => $evento) {
            if ($evento['time'] >= $soglia) {
                $dei30Giorni = array_slice($eventi, $indice);
                break;
            }
        }

        if ($recenti) {
            return $this->filtraEventi($dei30Giorni, $query);
        }

        if ($punto === null) {
            return $this->filtraEventi($dei30Giorni, $query);
        }

        $dopo = array_values(array_filter($eventi, fn (array $evento) => (int) $evento['sequence'] > $punto));

        // I numeri non hanno buchi: il primo evento dopo il punto, se c'è, è quello subito dopo (senza filtri).
        if ($dopo === [] ? $punto > count($eventi) : $dopo[0]['time'] < $soglia) {
            throw new Problema('cursore_scaduto');
        }

        return $this->filtraEventi($dopoDato !== null ? $dopo : $eventi, $query);
    }

    /**
     * Gli eventi che passano i filtri `tipo`, `autore`, `da` e `a`, tutti insieme.
     *
     * @param  list<array<string, mixed>>  $eventi
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function filtraEventi(array $eventi, array $query): array
    {
        $tipi = self::tipiDegliEventi($query['tipo'] ?? null);
        $autore = is_string($query['autore'] ?? null) ? strtolower($query['autore']) : null;
        $da = is_string($query['da'] ?? null) ? self::istanteDegliEventi($query['da']) : null;
        $a = is_string($query['a'] ?? null) ? self::istanteDegliEventi($query['a']) : null;
        // Senza i millisecondi `a` vale fino alla fine di quel secondo.
        $a = $a !== null && ! str_contains((string) $query['a'], '.') ? $a->setMicrosecond(999000) : $a;
        $da = $da === null ? null : self::iso($da);
        $a = $a === null ? null : self::iso($a);

        return array_values(array_filter($eventi, fn (array $evento) => ($tipi === [] || in_array($evento['type'], $tipi, true))
            && ($autore === null || strtolower((string) $evento['autore']) === $autore)
            && ($da === null || $evento['time'] >= $da)
            && ($a === null || $evento['time'] <= $a)));
    }

    /**
     * @return list<string> i tipi separati da virgola, tali e quali: un elemento vuoto o con uno spazio non è un tipo
     */
    private static function tipiDegliEventi(mixed $valore): array
    {
        return is_string($valore) && $valore !== '' ? explode(',', $valore) : [];
    }

    private static function istanteDegliEventi(string $testo): ?CarbonImmutable
    {
        foreach (self::EVENTI_ISTANTI as $formato) {
            $istante = DateTimeImmutable::createFromFormat('!'.$formato, $testo, new DateTimeZone('UTC'));

            if ($istante !== false && $istante->format($formato) === $testo) {
                return CarbonImmutable::instance($istante);
            }
        }

        return null;
    }

    /**
     * eventi.ultimo.mostra (UltimoEventoController::mostra): l'ultimo evento del workspace del gettone, anche oltre i 30 giorni.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraUltimoEvento(Request $richiesta): array
    {
        $eventi = $this->eventiDelWorkspace[$this->delWorkspace($richiesta)] ?? [];

        return [200, ['data' => $eventi[array_key_last($eventi)] ?? throw new LogicException('Un workspace senza eventi: ogni workspace ha almeno la sua nascita.')]];
    }
}
