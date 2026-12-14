<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Le prenotazioni di Bookings nel backoffice finto: le righe che il test mette con `prenotazione()`. Contano per il filtro `non_frequentante` di
 * `crm.persone.elenca` (#2711); `bookings.prenotazioni.elenca` le legge (#2712, nel finto da lì).
 */
trait BookingsPrenotazioni
{
    /** @var list<array{id: string, workspace: string, persona: string, calendario: string, pagina: string, servizio: string, inizio: CarbonImmutable, stato: string, creata: CarbonImmutable}> */
    private array $prenotazioniBookings = [];

    /** @var array<string, string> gli id di calendario e di pagina che il finto dà a un servizio e a un workspace, perché una stessa chiamata dia gli stessi */
    private array $idDiBookings = [];

    /**
     * Una prenotazione di Bookings di un contatto del CRM del finto: `$stato` è `confermata`, `svolta`, `non_presentato` o `annullata`; `$servizio` il nome della
     * voce del catalogo, e `$calendario` l'id di un calendario (senza, ne nasce uno per ogni servizio del workspace). Dura un'ora. Conta come lezione del
     * contatto, per `non_frequentante` di `crm.persone.elenca`, se è confermata o svolta e comincia da 14 giorni fa in poi (una nel futuro compresa).
     *
     * @param  string  $persona  l'id di un contatto del CRM del finto
     */
    public function prenotazione(string $persona, CarbonInterface|string $inizio, string $stato = 'confermata', string $servizio = 'Lezione di prova', ?string $calendario = null): self
    {
        $persona = strtolower($persona);
        $riga = $this->crm['persone'][$persona] ?? throw new InvalidArgumentException('Il contatto non è del finto: nasce con crm.persone.crea.');

        if (! in_array($stato, ['confermata', 'svolta', 'non_presentato', 'annullata'], true)) {
            throw new InvalidArgumentException("Lo stato «{$stato}» di una prenotazione è confermata, svolta, non_presentato o annullata.");
        }

        $workspace = $riga['workspace'];
        $this->prenotazioniBookings[] = [
            'id' => strtolower((string) Str::ulid()),
            'workspace' => $workspace,
            'persona' => $persona,
            'calendario' => $calendario !== null ? strtolower($calendario) : ($this->idDiBookings["calendario|{$workspace}|{$servizio}"] ??= strtolower((string) Str::ulid())),
            'pagina' => $this->idDiBookings["pagina|{$workspace}"] ??= strtolower((string) Str::ulid()),
            'servizio' => $servizio,
            'inizio' => CarbonImmutable::parse($inizio, 'UTC'),
            'stato' => $stato,
            'creata' => now()->toImmutable(),
        ];

        return $this;
    }

    /**
     * bookings.prenotazioni.elenca (PrenotazioniController::elenca, #2712): le prenotazioni messe con `prenotazione()`, del workspace del gettone, in ordine di `inizio` e
     * poi di id, a cursore, nella forma intera (`Prenotazione`) con `persona` letta dal contatto del CRM del finto (`nome` e `email` `null` se anonimizzato). Filtri `pagina`,
     * `calendario` (un id che il finto non ha dato è 404 `non_trovato`), `persona`, `stato`, `dal` e `al`. Con l'app `bookings` spenta (`conBookings` la accende) è 403
     * `app_non_attiva`. Il finto non conosce i proprietari delle pagine né i docenti: ogni ruolo vede tutte le prenotazioni, `docente_id`, `docente_nome` e `docente_membro_id` sono `null` (chiavi sempre presenti), `calendario_nome` è il nome del servizio dato a `prenotazione()`, `posti` 1 e la durata un'ora.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaPrenotazioniBookings(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);

        if (! $this->appAttiva($chi['workspace'], 'bookings')) {
            throw new Problema('app_non_attiva');
        }

        $query = $this->testi->validaQuery(self::query($richiesta), [
            'pagina' => ['sometimes', 'bail', 'string', 'max:64'],
            'calendario' => ['sometimes', 'bail', 'string', 'max:64'],
            'persona' => ['sometimes', 'bail', 'string', 'max:64'],
            'stato' => ['sometimes', 'bail', 'string', Rule::in(['confermata', 'svolta', 'non_presentato', 'annullata'])],
            'dal' => ['sometimes', 'bail', 'string', 'date'],
            'al' => ['sometimes', 'bail', 'string', 'date', 'after:dal'],
        ]);
        $delWorkspace = array_values(array_filter($this->prenotazioniBookings, fn (array $riga) => $riga['workspace'] === $chi['workspace']));

        foreach (['pagina', 'calendario'] as $campo) {
            if (isset($query[$campo]) && ! in_array(strtolower($query[$campo]), array_column($delWorkspace, $campo), true)) {
                throw new Problema('non_trovato');
            }
        }

        $dal = isset($query['dal']) ? CarbonImmutable::parse($query['dal'], 'UTC') : null;
        $al = isset($query['al']) ? CarbonImmutable::parse($query['al'], 'UTC') : null;
        $righe = array_values(array_filter($delWorkspace, fn (array $riga) => (! isset($query['pagina']) || $riga['pagina'] === strtolower($query['pagina']))
            && (! isset($query['calendario']) || $riga['calendario'] === strtolower($query['calendario']))
            && (! isset($query['persona']) || $riga['persona'] === strtolower($query['persona']))
            && (! isset($query['stato']) || $riga['stato'] === $query['stato'])
            && ($dal === null || $riga['inizio'] >= $dal) && ($al === null || $riga['inizio'] < $al)));
        $lista = 'bookings.prenotazioni.elenca:'.md5(json_encode([$chi['workspace'], $query]));

        return $this->paginaCrm($richiesta, $lista, $righe, fn (array $una, array $altra) => [$una['inizio'], $una['id']] <=> [$altra['inizio'], $altra['id']], fn (array $riga) => [
            'id' => $riga['id'], 'calendario_id' => $riga['calendario'], 'calendario_nome' => $riga['servizio'], 'pagina_id' => $riga['pagina'], 'docente_id' => null, 'docente_nome' => null, 'docente_membro_id' => null,
            'acquisto_id' => null, 'consumo_id' => null,
            'inizio' => self::iso($riga['inizio']), 'fine' => self::iso($riga['inizio']->addHour()), 'posti' => 1,
            'persona_id' => $riga['persona'], 'persona' => $this->personaDellaPrenotazioneBookings($riga['persona']),
            'ospite_id' => null, 'collegamento' => 'scelto', 'risposte' => [], 'origine' => 'professionista', 'termini' => null, 'fuso_orario' => 'Europe/Rome',
            'stato' => $riga['stato'], 'annullata_da' => $riga['stato'] === 'annullata' ? 'professionista' : null, 'annullata_da_membro' => null, 'motivo' => null, 'messaggio' => null,
            'cambi' => [], 'creata_il' => self::iso($riga['creata']), 'aggiornata_il' => self::iso($riga['creata']), 'creata_da' => null, 'evento' => null,
            'etag' => '"'.md5($riga['id'].$riga['stato']).'"',
        ]);
    }

    /** @return array{id: string, nome: ?string, email: ?string} il contatto com'è adesso nel CRM del finto: di un anonimizzato `nome` ed `email` sono `null` */
    private function personaDellaPrenotazioneBookings(string $id): array
    {
        $riga = $this->crm['persone'][$id] ?? null;

        if ($riga === null || $riga['anonimizzata_il'] !== null) {
            return ['id' => $id, 'nome' => null, 'email' => null];
        }

        $nome = trim(($riga['nome'] ?? '').' '.($riga['cognome'] ?? ''));

        return ['id' => $id, 'nome' => $nome === '' ? null : $nome, 'email' => $riga['email'][0]['indirizzo'] ?? null];
    }
}
