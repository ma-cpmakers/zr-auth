<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Le chiavi di servizio del workspace nel backoffice finto (#1851): i quattro metodi `chiavi.*` — elenca, crea, elimina (revoca) e rotazione.crea — con le regole, la
 * forma e l'ordine di `ChiaviController` e di `Chiavi` del backoffice. Solo il proprietario e l'amministratore (403 `permesso_negato`); la chiave di un altro workspace, o
 * revocata, è 404. La chiave `zk_…` in chiaro esce una volta sola, dalla 201 di `crea` e di `rotazione.crea`: la ripetizione con la stessa Idempotency-Key la rida' com'è
 * adesso, senza il segreto, e 404 se nel frattempo è stata revocata. Eliminare è archiviare: da lì la chiave è 404 e non è più nell'elenco. Un workspace ha al più 5 chiavi vive;
 * una persona ne crea al più 5 al minuto. L'API del workspace è sempre aperta (`api_non_attiva` è di staff e il finto non lo chiude).
 */
trait Chiavi
{
    /** Gli ambiti di una chiave (Chiave::AMBITI del backoffice), nell'ordine del contratto. */
    private const CHIAVI_AMBITI = [
        'crm:lettura', 'crm.catalogo:lettura', 'crm.catalogo:scrittura', 'board:lettura', 'crm.persone:lettura', 'crm.persone:scrittura', 'crm.organizzazioni:scrittura',
        'crm.trattative:scrittura', 'crm.acquisti:lettura', 'crm.acquisti:scrittura', 'crm.pagamenti:lettura', 'crm.pagamenti:scrittura', 'crm.note:lettura', 'crm.note:scrittura',
        'crm.attivita:lettura', 'crm.attivita:scrittura', 'crm.campi:lettura', 'crm.campi:scrittura', 'crm.mercati:scrittura', 'crm.abbonamenti:scrittura', 'crm.pipeline:scrittura',
        'board.todo:scrittura', 'board.schede:scrittura', 'board.assegnatari:scrittura',
    ];

    /** Gli ambiti che intestano la chiave a chi la crea (Chiave::AMBITI_DI_PERSONA): la ruota solo lei. */
    private const CHIAVI_AMBITI_DI_PERSONA = ['board.todo:scrittura'];

    /** Quante chiavi vive ha al più un workspace (zeiras.chiavi.per_workspace). */
    private const CHIAVI_PER_WORKSPACE = 5;

    /** Al più quanti giorni dura una chiave (zeiras.chiavi.scadenza_massima_giorni). */
    private const CHIAVI_GIORNI_MASSIMI = 365;

    /** Per quante ore la chiave vecchia vale ancora dopo una rotazione (zeiras.chiavi.sovrapposizione_ore). */
    private const CHIAVI_ORE_DI_ROTAZIONE = 24;

    /** Quante chiavi nuove al minuto per persona (zeiras.chiavi.creazioni_per_persona_al_minuto). */
    private const CHIAVI_CREAZIONI_AL_MINUTO = 5;

    /** La versione dei termini d'uso dell'API che chi crea una chiave accetta (zeiras.chiavi.termini_versione). */
    private const CHIAVI_TERMINI_VERSIONE = '2026-12';

    /** @var array<string, array<string, mixed>> id => chiave di servizio (le revocate non ci sono più) */
    private array $chiaviDiServizio = [];

    /**
     * Una chiave di servizio già nata nel workspace, per i test di chi legge l'elenco: creata da `$persona` (la proprietaria se manca), con la chiave in chiaro nella
     * risposta. Non passa dal freno né dal tetto delle cinque: è un dato di partenza.
     *
     * @param  array<string, mixed>  $workspace
     * @param  list<string>  $ambiti
     * @param  array<string, mixed>|null  $persona
     * @return array<string, mixed> la voce come la dà `chiavi.elenca`, più `chiave`
     */
    public function conChiave(array $workspace, string $nome, array $ambiti = ['crm:lettura'], ?CarbonImmutable $scade = null, ?array $persona = null): array
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        if ($ambiti === [] || array_diff($ambiti, self::CHIAVI_AMBITI) !== []) {
            throw new InvalidArgumentException('Gli ambiti di una chiave sono quelli del contratto, almeno uno.');
        }

        $creatore = $persona['id'] ?? array_search('proprietario', $this->membri[$id], true);
        $chiave = $this->emettiChiaveDiServizio($id, (string) $creatore, $nome, array_values($ambiti), ($scade ?? now()->toImmutable()->addDays(30))->utc()->startOfMillisecond());

        return $this->voceChiaveDiServizio($chiave) + ['chiave' => $chiave['in_chiaro']];
    }

    /**
     * chiavi.elenca: le chiavi non revocate del workspace, attive e scadute, dalla più recente, a cursore. Mai il segreto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaChiaviDiServizio(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $voci = array_values(array_filter($this->chiaviDiServizio, fn (array $chiave) => $chiave['workspace'] === $chi['workspace']));

        return $this->pagina(
            $richiesta,
            'chiavi.elenca',
            'id',
            array_map(fn (array $chiave) => $this->voceChiaveDiServizio($chiave), $voci),
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->chiaviDiServizio[$id]) ? [$id] : null,
            true,
        );
    }

    /**
     * chiavi.crea: 201 con la chiave `zk_…` in chiaro, una volta sola. Il nome, gli ambiti, la scadenza (nel futuro, al più fra 365 giorni) e i termini accettati sono
     * obbligatori; oltre cinque chiavi vive è 409 `limite_raggiunto`; oltre cinque nuove al minuto per persona 429 `troppe_richieste`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaChiaveDiServizio(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'chiavi.crea', $chi, ['corpo' => $corpo], function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [
                'nome' => ['bail', 'required', 'string', 'min:1', 'max:80', new NomeScritto],
                'ambiti' => ['bail', 'required', 'array', 'min:1', 'max:'.count(self::CHIAVI_AMBITI)],
                'ambiti.*' => ['bail', 'string', 'in:'.implode(',', self::CHIAVI_AMBITI), 'distinct'],
                'scade_il' => ['bail', 'required', 'string', $this->regolaDellaScadenzaDellaChiave()],
                'termini' => ['bail', 'required', function (string $attributo, mixed $valore, Closure $fail) {
                    if ($valore !== true) {
                        $this->testi->dichiara($attributo, 'valore_non_ammesso');
                        $fail('validation.accepted')->translate(['attribute' => $this->testi->nome($attributo)]);
                    }
                }],
            ]);

            $this->frenaLaCreazioneDiChiavi($chi['persona']);

            $chiave = $this->emettiChiaveDiServizio($chi['workspace'], $chi['persona'], $campi['nome'], array_values($campi['ambiti']), $this->scadenzaDellaChiave($campi['scade_il']) ?? now()->toImmutable());

            return [201, ['data' => $this->voceChiaveDiServizio($chiave) + ['chiave' => $chiave['in_chiaro']]], ['Location' => "/v1/chiavi/{$chiave['id']}"]];
        });
    }

    /**
     * chiavi.elimina: 204. Revoca la chiave archiviandola: da lì è 404 e non è più nell'elenco.
     *
     * @return array{int, null}
     */
    private function revocaChiaveDiServizio(Request $richiesta, string $chiave): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $trovata = $this->chiaveDiServizio($chi['workspace'], $chiave);

        unset($this->chiaviDiServizio[$trovata['id']]);

        return [204, null];
    }

    /**
     * chiavi.rotazione.crea: una chiave nuova (in chiaro, una volta sola) con lo stesso nome, gli stessi ambiti e la stessa durata, e la vecchia che vale ancora 24 ore, e mai
     * oltre la sua scadenza. Una già ruotata è 409 `chiave_gia_in_rotazione`; quella di una persona (`board.todo:scrittura`) la ruota solo chi l'ha creata.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function ruotaChiaveDiServizio(Request $richiesta, string $chiave, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $nota = $this->chiaveDiServizio($chi['workspace'], $chiave);

        return $this->conIdempotenza($richiesta, 'chiavi.rotazione.crea', $chi, ['chiave' => $nota['id'], 'corpo' => $corpo], function () use ($chi, $nota, $corpo) {
            $this->testi->validaCorpo($corpo, []);

            if (array_intersect(self::CHIAVI_AMBITI_DI_PERSONA, $nota['ambiti']) !== [] && $nota['creata_da'] !== $chi['persona']) {
                throw new Problema('permesso_negato');
            }

            $this->frenaLaCreazioneDiChiavi($chi['persona']);

            if ($nota['sostituita_il'] !== null) {
                throw new Problema('chiave_gia_in_rotazione');
            }

            $adesso = now()->toImmutable()->startOfMillisecond();
            $durata = max(60, $nota['creata_il']->diffInSeconds($nota['scade_il']));
            $scade = $adesso->addSeconds((int) $durata)->min($adesso->addDays(self::CHIAVI_GIORNI_MASSIMI));
            $nuova = $this->emettiChiaveDiServizio($chi['workspace'], $chi['persona'], $nota['nome'], $nota['ambiti'], $scade, $nota['id']);

            $this->chiaviDiServizio[$nota['id']]['sostituita_il'] = $adesso;
            $this->chiaviDiServizio[$nota['id']]['scade_il'] = $nota['scade_il']->min($adesso->addHours(self::CHIAVI_ORE_DI_ROTAZIONE));

            return [201, ['data' => $this->voceChiaveDiServizio($nuova) + ['chiave' => $nuova['in_chiaro']]], ['Location' => "/v1/chiavi/{$nuova['id']}"]];
        });
    }

    /**
     * La ripetizione con la stessa Idempotency-Key di una creazione o di una rotazione: la chiave com'è adesso, senza il segreto; revocata nel frattempo, 404.
     *
     * @param  array{stato: int, dati: array<string, mixed>, header: array<string, string>}  $ricordata
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function ripetiChiaveDiServizio(array $ricordata): array
    {
        $chiave = $this->chiaviDiServizio[$ricordata['dati']['data']['id'] ?? ''] ?? throw new Problema('non_trovato');

        return [$ricordata['stato'], ['data' => $this->voceChiaveDiServizio($chiave)], $ricordata['header']];
    }

    /**
     * Emette una chiave `zk_` + 48 caratteri casuali: il finto tiene il chiaro (per la 201), mai nelle letture. Il tetto è quello di Chiavi::emetti: cinque vive (la
     * sostituita non conta), dieci valide in tutto.
     *
     * @param  list<string>  $ambiti
     * @return array<string, mixed>
     */
    private function emettiChiaveDiServizio(string $workspace, string $creatore, string $nome, array $ambiti, CarbonImmutable $scade, ?string $sostituisce = null): array
    {
        $adesso = now()->toImmutable()->startOfMillisecond();
        $delWorkspace = array_filter($this->chiaviDiServizio, fn (array $chiave) => $chiave['workspace'] === $workspace && $chiave['scade_il'] > $adesso);
        $vive = array_filter($delWorkspace, fn (array $chiave) => $chiave['sostituita_il'] === null && $chiave['id'] !== $sostituisce);

        if (count($vive) >= self::CHIAVI_PER_WORKSPACE || count($delWorkspace) >= 2 * self::CHIAVI_PER_WORKSPACE) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::CHIAVI_PER_WORKSPACE], limite: 'chiavi_per_workspace');
        }

        $id = self::id();
        $inChiaro = 'zk_'.Str::random(48);
        $this->chiaviDiServizio[$id] = [
            'id' => $id, 'workspace' => $workspace, 'creata_da' => $creatore, 'nome' => $nome, 'prefisso' => substr($inChiaro, 0, 7), 'in_chiaro' => $inChiaro,
            'ambiti' => $ambiti, 'scade_il' => $scade, 'creata_il' => $adesso, 'ultimo_uso_il' => null, 'sostituita_il' => null,
            'termini_versione' => self::CHIAVI_TERMINI_VERSIONE, 'termini_accettati_il' => $adesso,
        ];

        return $this->chiaviDiServizio[$id];
    }

    /** Il freno di chiavi.crea e chiavi.rotazione.crea: cinque chiavi nuove al minuto per persona, in qualunque workspace (Chiavi::frenaLaCreazione). */
    private function frenaLaCreazioneDiChiavi(string $persona): void
    {
        $nome = 'freni:chiavi:persona:'.$persona;

        if ($this->freni->tooManyAttempts($nome, self::CHIAVI_CREAZIONI_AL_MINUTO)) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) max(1, $this->freni->availableIn($nome))]);
        }

        $this->freni->hit($nome, 60);
    }

    /** La scadenza di una chiave come la vuole Chiavi::scadenzaValida: ISO 8601 UTC con la `Z`, nel futuro e al più fra 365 giorni; null se no. */
    private function scadenzaDellaChiave(mixed $testo): ?CarbonImmutable
    {
        if (! is_string($testo) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$/', $testo) !== 1) {
            return null;
        }

        try {
            $scade = CarbonImmutable::parse($testo)->utc()->startOfMillisecond();
        } catch (\Throwable) {
            return null;
        }

        $adesso = now()->toImmutable();

        return $scade > $adesso && $scade <= $adesso->addDays(self::CHIAVI_GIORNI_MASSIMI) ? $scade : null;
    }

    private function regolaDellaScadenzaDellaChiave(): Closure
    {
        return function (string $attributo, mixed $valore, Closure $fail) {
            if ($this->scadenzaDellaChiave($valore) === null) {
                $this->testi->dichiara($attributo, 'formato');
                $fail('validation.date_format')->translate(['attribute' => $this->testi->nome($attributo), 'format' => 'ISO 8601 UTC']);
            }
        };
    }

    /** @return array<string, mixed> */
    private function chiaveDiServizio(string $workspace, string $id): array
    {
        $chiave = $this->chiaviDiServizio[strtolower($id)] ?? null;

        if ($chiave === null || $chiave['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $chiave;
    }

    /**
     * La forma di `Chiave` (Forme::chiave): mai il chiaro, mai l'impronta.
     *
     * @param  array<string, mixed>  $chiave
     * @return array<string, mixed>
     */
    private function voceChiaveDiServizio(array $chiave): array
    {
        return [
            'id' => $chiave['id'],
            'nome' => $chiave['nome'],
            'prefisso' => $chiave['prefisso'],
            'ambiti' => $chiave['ambiti'],
            'stato' => $chiave['scade_il'] > now() ? 'attiva' : 'scaduta',
            'scade_il' => self::iso($chiave['scade_il']),
            'creata_il' => self::iso($chiave['creata_il']),
            'ultimo_uso_il' => $chiave['ultimo_uso_il'] === null ? null : self::iso($chiave['ultimo_uso_il']),
            'sostituita_il' => $chiave['sostituita_il'] === null ? null : self::iso($chiave['sostituita_il']),
            'termini_versione' => $chiave['termini_versione'],
            'termini_accettati_il' => self::iso($chiave['termini_accettati_il']),
        ];
    }
}
