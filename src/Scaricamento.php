<?php

namespace Zeiras\Auth;

use Generator;
use Illuminate\Http\Client\Response;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Zeiras\Auth\Errori\BackofficeNonRisponde;

/**
 * Un file che il backoffice manda a flusso (`Api::scarica`, #1906): l'esportazione CSV del CRM. Il corpo non è mai tutto in memoria:
 * `blocchi()` lo legge a pezzi, entro `zr-auth.scarico` secondi, e `comeRisposta()` lo passa al browser a pezzi, con le intestazioni
 * che un file da salvare vuole. Il tipo è uno di `TIPI` (un elenco chiuso: `text/csv`, `application/zip`, `application/pdf`, le immagini `image/png`, `image/jpeg`, `image/gif`, `image/webp` e `application/octet-stream`) e il nome del file è ripulito: mai un
 * percorso, un carattere di controllo, un a capo.
 *
 *     return Api::workspace()->scarica('/v1/crm/persone/esportazione', ['stato' => 'lead'])->comeRisposta();
 */
final class Scaricamento
{
    /** I tipi che si scaricano. Crescere questo elenco è una decisione: ogni tipo è un file che il browser potrebbe eseguire. */
    public const TIPI = ['text/csv', 'application/zip', 'application/pdf', 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'application/octet-stream'];

    /** I tipi che il browser mostra nella pagina (`inLinea()`): le immagini. Un PDF, un CSV, uno ZIP e un `octet-stream` si salvano sempre. */
    public const IMMAGINI = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** Il nome che resta se il backoffice non ne dà uno che vale (per un CSV; vedi `NOMI_PREDEFINITI` per gli altri tipi). */
    public const NOME_PREDEFINITO = 'scaricamento.csv';

    /** Il nome che resta, per tipo, se il backoffice non ne dà uno che vale. */
    public const NOMI_PREDEFINITI = [
        'text/csv' => 'scaricamento.csv', 'application/zip' => 'zeiras-i-miei-dati.zip', 'application/pdf' => 'zeiras-preventivo.pdf',
        'image/png' => 'immagine.png', 'image/jpeg' => 'immagine.jpg', 'image/gif' => 'immagine.gif', 'image/webp' => 'immagine.webp',
        'application/octet-stream' => 'file.bin',
    ];

    /** L'estensione che un nome di file ha sempre, per tipo. */
    private const ESTENSIONI = [
        'text/csv' => 'csv', 'application/zip' => 'zip', 'application/pdf' => 'pdf',
        'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/octet-stream' => 'bin',
    ];

    /**
     * Le estensioni che un `application/octet-stream` non tiene in coda: quelle che il backoffice rifiuta al caricamento (Allegati::ESTENSIONI_RIFIUTATE, script e collegamenti che Windows esegue
     * con un doppio clic): la stessa lista. Il nome può nascere dalla pulizia qui sotto o dal taglio, anche se quello caricato era un altro.
     */
    private const ESTENSIONI_ESEGUIBILI = ['ps1', 'psm1', 'ps1xml', 'psd1', 'vbs', 'vbe', 'js', 'jse', 'wsf', 'wsh', 'wsc', 'sct', 'hta', 'cmd', 'bat', 'lnk', 'url', 'scf', 'inf', 'reg', 'msc', 'scr', 'msi', 'msp', 'mst', 'com', 'cpl', 'chm', 'settingcontent-ms', 'appref-ms'];

    /** Le lettere di un nome di file: il resto diventa un trattino. */
    private const NOME_MASSIMO = 100;

    private function __construct(
        public readonly string $tipo,
        public readonly string $nome,
        private readonly StreamInterface $flusso,
        private readonly int $secondi,
    ) {}

    /**
     * Lo scaricamento di una risposta 200, o BackofficeNonRisponde se il suo tipo non è un file ammesso. `$predefinito` è il nome che resta se
     * il backoffice non ne dà uno che vale (ripulito come ogni nome): senza, quello del tipo (`NOMI_PREDEFINITI`).
     */
    public static function da(Response $risposta, ?string $predefinito = null): self
    {
        $tipo = strtolower(trim(explode(';', (string) $risposta->header('Content-Type'))[0]));

        if (! in_array($tipo, self::TIPI, true)) {
            throw new BackofficeNonRisponde('Il backoffice ha risposto con un tipo che non è un file ammesso ('.implode(', ', self::TIPI).').');
        }

        return new self($tipo, self::nomeDi((string) $risposta->header('Content-Disposition'), $tipo, $predefinito), $risposta->toPsrResponse()->getBody(), max(1, (int) config('zr-auth.scarico')));
    }

    /**
     * Il nome del file da `Content-Disposition`, ripulito: senza cartelle, solo lettere, cifre, punto, trattino e trattino basso, mai
     * più di 100 caratteri, sempre con l'estensione del tipo (`.csv`, `.zip`, `.pdf`; non per un `application/octet-stream`, che tiene il nome della persona). Senza un nome che valga, `$predefinito` (ripulito allo
     * stesso modo) o quello predefinito del tipo.
     */
    public static function nomeDi(string $intestazione, string $tipo = 'text/csv', ?string $predefinito = null): string
    {
        $nome = '';

        if (preg_match('/filename\*?=\s*(?:"([^"]*)"|([^;]*))/i', $intestazione, $parti) === 1) {
            $nome = self::ripulito(($parti[1] ?? '') !== '' ? $parti[1] : trim($parti[2] ?? ''), $tipo);
        }

        if ($nome !== '') {
            return $nome;
        }

        $proprio = $predefinito === null ? '' : self::ripulito($predefinito, $tipo);

        return $proprio !== '' ? $proprio : (self::NOMI_PREDEFINITI[$tipo] ?? self::NOME_PREDEFINITO);
    }

    /** Un nome grezzo ripulito, con l'estensione del tipo; vuoto se non resta niente. */
    private static function ripulito(string $grezzo, string $tipo): string
    {
        $estensione = self::ESTENSIONI[$tipo] ?? 'csv';
        $nome = basename(str_replace('\\', '/', $grezzo));
        $nome = preg_replace('/[\x00-\x1F\x7F]/u', '', $nome) ?? '';
        $nome = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $nome), '.-');
        $nome = substr($nome, 0, self::NOME_MASSIMO);

        if ($nome === '') {
            return '';
        }

        // Un `application/octet-stream` non promette niente sul contenuto: il nome è quello della persona, con la sua estensione. `.bin` si aggiunge solo nel nome predefinito e a un nome che si
        // eseguirebbe: Windows ignora i punti in coda, e il taglio a 100 caratteri può lasciarne uno, o lasciare un'estensione che il nome intero non aveva.
        if ($tipo === 'application/octet-stream') {
            $nome = rtrim($nome, '.-');

            if (! in_array(strtolower(pathinfo($nome, PATHINFO_EXTENSION)), self::ESTENSIONI_ESEGUIBILI, true)) {
                return $nome;
            }

            return substr($nome, 0, self::NOME_MASSIMO - 4).'.bin';
        }

        return preg_match('/\.'.$estensione.'$/i', $nome) === 1 ? $nome : $nome.'.'.$estensione;
    }

    /**
     * Il corpo a pezzi di `$byte`. Oltre `zr-auth.scarico` secondi dall'inizio della lettura, BackofficeNonRisponde; alla fine, o se chi
     * legge si ferma, il flusso si chiude.
     *
     * @return Generator<int, string>
     */
    public function blocchi(int $byte = 8192): Generator
    {
        $inizio = microtime(true);

        try {
            while (true) {
                try {
                    if ($this->flusso->eof()) {
                        return;
                    }

                    if (microtime(true) - $inizio > $this->secondi) {
                        throw new BackofficeNonRisponde("Lo scaricamento ha superato i {$this->secondi} secondi.");
                    }

                    $blocco = $this->flusso->read(max(1, $byte));
                } catch (RuntimeException $e) {
                    // Una lettura che scade o una connessione che cade a metà (Guzzle: TimeoutException, «Unable to read from stream»).
                    throw $e instanceof BackofficeNonRisponde ? $e : new BackofficeNonRisponde('Il backoffice ha interrotto lo scaricamento.', previous: $e);
                }

                if ($blocco !== '') {
                    yield $blocco;
                }
            }
        } finally {
            $this->flusso->close();
        }
    }

    /** Il file si mostra nella pagina (un'immagine) invece di salvarsi: mai un PDF, un CSV, uno ZIP né un `octet-stream`. */
    public function inLinea(): bool
    {
        return in_array($this->tipo, self::IMMAGINI, true);
    }

    /**
     * Le intestazioni che il browser vuole per salvare il file (`attachment`) o, per un'immagine (`inLinea()`), per mostrarlo (`inline`): il tipo con la
     * sua codifica, il nome ripulito, `nosniff` (il browser non indovina un altro tipo) e `no-store` (sono dati personali in blocco).
     *
     * @return array<string, string>
     */
    public function intestazioni(): array
    {
        return [
            'Content-Type' => str_starts_with($this->tipo, 'text/') ? $this->tipo.'; charset=utf-8' : $this->tipo,
            'Content-Disposition' => ($this->inLinea() ? 'inline' : 'attachment').'; filename="'.$this->nome.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ];
    }

    /** Il file passato al browser a pezzi, con `intestazioni()`. */
    public function comeRisposta(): StreamedResponse
    {
        return new StreamedResponse(function () {
            try {
                foreach ($this->blocchi() as $blocco) {
                    echo $blocco;
                }
            } catch (BackofficeNonRisponde $e) {
                // Dopo il primo byte gli header sono partiti: rilanciare farebbe accodare al file la pagina d'errore di Laravel.
                // Il file finisce lì, e l'errore resta nel log.
                report($e);
            }
        }, 200, $this->intestazioni());
    }
}
