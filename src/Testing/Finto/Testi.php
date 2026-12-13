<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Zeiras\Auth\Sessione;

/**
 * I testi del backoffice finto (D20): le copie byte per byte di lang/ del backoffice, in resources/lang/, lette da un
 * traduttore e da una fabbrica di validatori suoi, staccati da quelli del frontend. Le stesse regole e gli stessi testi
 * danno gli stessi `errors`. La lingua di una richiesta si sceglie come App\Lingue, e il corpo di un errore si scrive come
 * RendeProblemi.
 */
final class Testi
{
    /** Le lingue di Zeiras (config/lingue.php del backoffice): quelle che parla, la predefinita e il ripiego. */
    public const LINGUE = Sessione::LINGUE;

    private const PREDEFINITA = 'it';

    private const RIPIEGO = 'en';

    /** La pagina di un codice d'errore: il `type` di un problema. */
    private const ERRORI = 'https://docs.zeiras.com/v1/errori/';

    /** I campi estranei che un errore elenca, al più (Corpo::ESTRANEI). */
    private const ESTRANEI = 10;

    /** I campi che TrimStrings di Laravel non tocca. */
    private const NON_SI_TAGLIANO = ['current_password', 'password', 'password_confirmation'];

    private readonly Translator $traduttore;

    private readonly Factory $validatori;

    /** @var array<string, string> la regola che una closure di validazione ha detto di aver violato, per attributo */
    private array $dichiarate = [];

    public function __construct()
    {
        $this->traduttore = new Translator(new FileLoader(new Filesystem, dirname(__DIR__, 3).'/resources/lang'), self::PREDEFINITA);
        // Un testo che una lingua non ha esce nel ripiego (fallback_locale del backoffice): in spagnolo, i messaggi della
        // validazione.
        $this->traduttore->setFallback(self::RIPIEGO);
        $this->validatori = new Factory($this->traduttore);
        // I nomi dei campi in parole nei testi (#1623), come ValidatoreConNomi nel backoffice.
        $this->validatori->resolver(fn ($traduttore, array $dati, array $regole, array $messaggi, array $attributi) => new ValidatoreConNomi($traduttore, $dati, $regole, $messaggi, $attributi));
    }

    /** Il nome di un campo in parole, nella lingua di adesso (NomiDeiCampi del backoffice). */
    public function nome(string $attributo): string
    {
        return NomiDeiCampi::di($attributo, $this->traduttore);
    }

    /** Una closure di validazione dice la regola che rifiuta (RegoleDichiarate::rifiuta del backoffice). */
    public function dichiara(string $attributo, string $regola): void
    {
        $this->dichiarate[$attributo] = $regola;
    }

    /** La lingua dei testi di adesso (quella impostata da usa()). */
    public function lingua(): string
    {
        return $this->traduttore->getLocale();
    }

    /** Da qui i testi sono in questa lingua: quella di Accept-Language, o della persona del gettone. */
    public function usa(string $lingua): void
    {
        $this->traduttore->setLocale($lingua);
    }

    /**
     * La lingua che una richiesta chiede con Accept-Language (App\Lingue::dellaRichiesta): la prima, nell'ordine di
     * preferenza, fra quelle di Zeiras; una lingua con q=0 mai; `*` vale la prima che l'header non nomina. Senza l'header
     * la predefinita; con un header che non ne chiede nessuna, il ripiego.
     */
    public static function dellaRichiesta(?string $acceptLanguage): string
    {
        $voci = [];
        foreach (AcceptHeader::fromString($acceptLanguage)->all() as $voce) {
            $voci[] = ['lingua' => strtolower(explode('-', $voce->getValue())[0]), 'q' => $voce->getQuality()];
        }

        if ($voci === []) {
            return self::PREDEFINITA;
        }

        $nominate = array_column($voci, 'lingua');

        foreach ($voci as ['lingua' => $lingua, 'q' => $q]) {
            if ($q <= 0) {
                continue;
            }

            if ($lingua !== '*') {
                if (in_array($lingua, self::LINGUE, true)) {
                    return $lingua;
                }

                continue;
            }

            $nonNominate = array_values(array_diff([self::PREDEFINITA, ...self::LINGUE], $nominate));

            if ($nonNominate !== []) {
                return $nonNominate[0];
            }
        }

        return self::RIPIEGO;
    }

    /**
     * Valida il corpo come il backoffice: prima TrimStrings (salvo le password) e ConvertEmptyStringsToNull, che lì girano
     * anche sui corpi JSON, poi le regole. Un valore rifiutato è dati_non_validi, col primo messaggio di ogni campo e il
     * suo pointer.
     *
     * @param  array<mixed>  $corpo
     * @param  array<string, mixed>  $regole
     * @return array<string, mixed> i valori validati
     */
    public function valida(array $corpo, array $regole): array
    {
        return $this->validaDati($corpo, $regole, fn (array $segmenti) => ['pointer' => self::puntatore($segmenti)]);
    }

    /**
     * Come valida(), ma dentro i campi-oggetto di `$oggetti` un campo che non è dichiarato è un errore sul suo pointer
     * (`validation.prohibited`, `#/azienda/colore`), come Corpo::soloCorpo() del backoffice; fuori da quegli oggetti un campo
     * in più si ignora. Gli errori dei campi vengono prima, quelli degli estranei dopo.
     *
     * @param  array<mixed>  $corpo
     * @param  array<string, mixed>  $regole  le regole di Laravel, con le chiavi a punti solo per i campi degli oggetti
     * @param  array<string, list<string>>  $oggetti  per ogni campo-oggetto, i nomi dei campi che ammette
     * @return array<string, mixed> i valori validati
     */
    public function validaConOggetti(array $corpo, array $regole, array $oggetti): array
    {
        $corpo = self::pulisci($corpo);
        $validatore = $this->validatori->make($corpo, $regole);
        $errori = $this->errori($validatore);

        foreach ($oggetti as $campo => $ammessi) {
            $valore = $corpo[$campo] ?? null;

            if (! is_array($valore) || $validatore->errors()->has($campo)) {
                continue;
            }

            $estranei = [];
            self::estranei($valore, array_fill_keys($ammessi, []), [$campo], $estranei);

            foreach ($estranei as $percorso) {
                $errori[] = ['detail' => (string) $this->traduttore->get('validation.prohibited', ['attribute' => $this->nome(implode('.', $percorso))]), 'regola' => Regola::CAMPO_ESTRANEO, 'pointer' => self::puntatore($percorso)];
            }
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $validatore->validated();
    }

    /**
     * Valida il corpo di una scrittura come Corpo::valida() del backoffice: le regole di valida(), e un campo che le
     * regole non nominano è un errore sul suo pointer (`validation.prohibited`), al più ESTRANEI, dopo quelli dei campi.
     *
     * @param  array<mixed>  $corpo
     * @param  array<string, mixed>  $regole  senza chiavi a punti: sono i soli campi ammessi
     * @return array<string, mixed> i valori validati
     */
    public function validaStretta(array $corpo, array $regole): array
    {
        $validatore = $this->validatori->make(self::pulisci($corpo), $regole);
        $errori = [];

        foreach ($validatore->errors()->messages() as $chiave => $messaggi) {
            $errori[] = ['detail' => $messaggi[0], 'regola' => Regola::dellaValidazione($validatore, (string) $chiave, $this->dichiarate), 'pointer' => self::puntatore(explode('.', (string) $chiave))];
        }

        $sbagliati = array_map('strval', array_keys($validatore->errors()->messages()));

        foreach (array_slice(array_values(array_diff(array_map('strval', array_keys($corpo)), array_keys($regole), $sbagliati)), 0, self::ESTRANEI) as $estraneo) {
            $errori[] = ['detail' => (string) $this->traduttore->get('validation.prohibited', ['attribute' => $this->nome($estraneo)]), 'regola' => Regola::CAMPO_ESTRANEO, 'pointer' => self::puntatore([$estraneo])];
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $validatore->validated();
    }

    /**
     * Valida il corpo di una scrittura con campi annidati come Corpo::valida() del backoffice: le regole dei campi in cima si
     * guardano prima, quelle dei loro elementi (`utente.nome`) dopo e solo per i campi giusti; un campo che le regole non
     * nominano, a qualunque livello, è un errore sul suo pointer (`validation.prohibited`), al più ESTRANEI, dopo gli altri.
     *
     * @param  array<mixed>  $corpo
     * @param  array<string, mixed>  $regole  le regole di Laravel, con le chiavi a punti: sono i soli campi ammessi, a ogni livello
     * @return array<string, mixed> i valori validati
     */
    public function validaCorpo(array $corpo, array $regole): array
    {
        $corpo = self::pulisci($corpo);
        $campi = $this->validatori->make($corpo, array_filter($regole, fn (string|int $chiave) => ! str_contains((string) $chiave, '.'), ARRAY_FILTER_USE_KEY));
        $sbagliati = array_map('strval', array_keys($campi->errors()->messages()));
        $elementi = array_filter($regole, fn (string|int $chiave) => str_contains((string) $chiave, '.') && ! in_array(explode('.', (string) $chiave, 2)[0], $sbagliati, true), ARRAY_FILTER_USE_KEY);
        $errori = $this->errori($campi);

        if ($elementi !== []) {
            $errori = [...$errori, ...$this->errori($this->validatori->make($corpo, $elementi))];
        }

        // Dentro un campo sbagliato non si cercano gli estranei: l'errore è già sul campo.
        $ammessi = array_replace(self::albero(array_map('strval', array_keys($regole))), array_fill_keys($sbagliati, []));
        $estranei = [];
        self::estranei($corpo, $ammessi, [], $estranei);

        foreach ($estranei as $percorso) {
            $errori[] = ['detail' => (string) $this->traduttore->get('validation.prohibited', ['attribute' => $this->nome(implode('.', $percorso))]), 'regola' => Regola::CAMPO_ESTRANEO, 'pointer' => self::puntatore($percorso)];
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $campi->validated();
    }

    /**
     * Valida la query come il backoffice in una GET, che non ha corpo: con le stesse pulizie di valida(), e un valore
     * rifiutato è dati_non_validi col primo messaggio di ogni parametro e il suo nome nell'indirizzo (`filtro[stato]`).
     *
     * @param  array<mixed>  $query
     * @param  array<string, mixed>  $regole
     * @return array<string, mixed> i valori validati
     */
    public function validaQuery(array $query, array $regole): array
    {
        return $this->validaDati($query, $regole, fn (array $segmenti) => ['parameter' => array_shift($segmenti).implode('', array_map(
            fn (string $segmento) => '['.$segmento.']',
            $segmenti,
        ))]);
    }

    /**
     * Un testo di lang/ nella lingua di adesso, come __() nel backoffice.
     *
     * @param  array<string, string>  $sostituzioni
     */
    public function testo(string $chiave, array $sostituzioni = []): string
    {
        return (string) $this->traduttore->get($chiave, $sostituzioni);
    }

    /**
     * Il `detail` di un codice; per `verifica_non_riuscita` quello della sua operazione, per `limite_raggiunto` quello del suo
     * limite col numero del tetto (#3958), se la lingua ne ha uno (RendeProblemi).
     */
    private function detail(Problema $problema): string
    {
        $codice = $problema->codice;
        $variante = $problema->verifica ?? $problema->limite;

        if ($variante !== null && $this->traduttore->has("errori.{$codice}.varianti.{$variante}")) {
            $tetto = $problema->limite !== null ? ($problema->tetto ?? $problema->estensioni['limite'] ?? null) : null;

            return $this->testo("errori.{$codice}.varianti.{$variante}", is_int($tetto) ? ['tetto' => $this->nelTesto($problema->limite, $tetto)] : []);
        }

        return $this->testo("errori.{$codice}.detail");
    }

    /** Il numero che il `detail` di un limite dice: il tetto, o i megabyte se il tetto è in byte (Limite::nelTesto). */
    private function nelTesto(?string $limite, int $tetto): int
    {
        return in_array($limite, ['peso_file_per_workspace', 'peso_scritto_per_workspace'], true) ? intdiv($tetto, 1024 * 1024) : $tetto;
    }

    /**
     * Il corpo di un errore di /v1 (RendeProblemi): type, title, status, detail, codice, e `errors` per dati_non_validi.
     * Il detail di troppe_richieste dice i secondi di Retry-After (D19).
     *
     * @return array<string, mixed>
     */
    public function problema(Problema $problema): array
    {
        $codice = $problema->codice;
        $secondi = (int) ($problema->header['Retry-After'] ?? 0);

        $corpo = [
            'type' => self::ERRORI.$codice,
            'title' => $this->testo("errori.{$codice}.title"),
            'status' => $problema->stato(),
            'detail' => in_array($codice, ['troppe_richieste', 'troppi_codici_invito'], true)
                ? $this->traduttore->choice("errori.{$codice}.detail", $secondi, ['secondi' => $secondi])
                : $this->detail($problema),
            'codice' => $codice,
        ] + $problema->estensioni;

        if ($problema->errori !== []) {
            $corpo['errors'] = $problema->errori;
        }

        return $corpo;
    }

    /**
     * Le pulizie, le regole e, per ogni valore rifiutato, il primo messaggio e dove sta.
     *
     * @param  array<mixed>  $dati
     * @param  array<string, mixed>  $regole
     * @param  Closure(list<string>): array<string, string>  $dove  il campo dell'errore che dice dove sta il valore
     * @return array<string, mixed>
     */
    private function validaDati(array $dati, array $regole, Closure $dove): array
    {
        $validatore = $this->validatori->make(self::pulisci($dati), $regole);

        if (! $validatore->fails()) {
            return $validatore->validated();
        }

        $errori = [];
        foreach ($validatore->errors()->messages() as $chiave => $messaggi) {
            $errori[] = ['detail' => $messaggi[0], 'regola' => Regola::dellaValidazione($validatore, (string) $chiave, $this->dichiarate), ...$dove(explode('.', $chiave))];
        }

        throw new Problema('dati_non_validi', $errori);
    }

    /**
     * TrimStrings e ConvertEmptyStringsToNull di Laravel: le chiavi sono a punti, e solo le password in cima non si
     * tagliano. È il corpo come lo legge il backoffice, anche fuori dalla validazione (la risposta del widget Turnstile).
     *
     * @param  array<mixed>  $dati
     * @return array<mixed>
     */
    public static function pulisci(array $dati, string $prefisso = ''): array
    {
        foreach ($dati as $chiave => $valore) {
            if (is_array($valore)) {
                $dati[$chiave] = self::pulisci($valore, $prefisso.$chiave.'.');

                continue;
            }

            if (is_string($valore) && ! in_array($prefisso.$chiave, self::NON_SI_TAGLIANO, true)) {
                $valore = Str::trim($valore);
            }

            $dati[$chiave] = $valore === '' ? null : $valore;
        }

        return $dati;
    }

    /**
     * Un errore per valore rifiutato, col primo messaggio delle sue regole e il suo pointer.
     *
     * @return list<array{detail: string, regola: string, pointer: string}>
     */
    private function errori(Validator $validatore): array
    {
        $errori = [];

        foreach ($validatore->errors()->messages() as $chiave => $messaggi) {
            $errori[] = ['detail' => $messaggi[0], 'regola' => Regola::dellaValidazione($validatore, (string) $chiave, $this->dichiarate), 'pointer' => self::puntatore(explode('.', (string) $chiave))];
        }

        return $errori;
    }

    /**
     * I campi ammessi come albero delle chiavi delle regole (Corpo::albero): `liste.*.nome` è `['liste' => ['*' => ['nome' => []]]]`.
     *
     * @param  list<string>  $chiavi
     * @return array<string, mixed>
     */
    private static function albero(array $chiavi): array
    {
        $figli = [];

        foreach ($chiavi as $chiave) {
            $segmenti = explode('.', $chiave, 2);
            $figli[$segmenti[0]] = [...($figli[$segmenti[0]] ?? []), ...array_slice($segmenti, 1)];
        }

        return array_map(self::albero(...), $figli);
    }

    /**
     * I percorsi dei campi che l'albero non ammette, nell'ordine del corpo, al più ESTRANEI (Corpo::estranei).
     *
     * @param  array<array-key, mixed>  $valore
     * @param  array<string, mixed>  $ammessi
     * @param  list<string>  $percorso
     * @param  list<list<string>>  $estranei
     */
    private static function estranei(array $valore, array $ammessi, array $percorso, array &$estranei): void
    {
        foreach ($valore as $chiave => $figlio) {
            if (count($estranei) === self::ESTRANEI) {
                return;
            }

            $chiave = (string) $chiave;
            $sotto = $ammessi[$chiave] ?? $ammessi['*'] ?? null;

            if (! is_array($sotto)) {
                $estranei[] = [...$percorso, $chiave];
            } elseif ($sotto !== [] && is_array($figlio)) {
                self::estranei($figlio, $sotto, [...$percorso, $chiave], $estranei);
            }
        }
    }

    /**
     * Il pointer di un valore del corpo (ErroreDiCampo::pointer): ogni segmento come in RFC 6901, poi codificato per un
     * frammento di URI.
     *
     * @param  list<string>  $segmenti
     */
    private static function puntatore(array $segmenti): string
    {
        // Senza segmenti è il corpo intero, `#`: `#/` sarebbe il campo con la chiave vuota.
        if ($segmenti === []) {
            return '#';
        }

        return '#/'.implode('/', array_map(fn (string $segmento) => rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $segmento)), $segmenti));
    }
}
