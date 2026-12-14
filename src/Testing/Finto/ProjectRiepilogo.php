<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;

/**
 * Il Riepilogo di Project nel backoffice finto (#4621, zr-project R-39): le regole di App\Project\Riepilogo e di
 * App\Project\RiepilogoDelProgetto. `project.riepilogo.mostra` ha i conti di chi chiama sui progetti del workspace non chiusi, ognuno
 * calcolato su ciò che legge; `project.progetti.riepilogo.mostra` le carte del tipo del progetto, o un oggetto vuoto.
 */
trait ProjectRiepilogo
{
    /** Le righe di «Da fare adesso», al più. */
    private const DA_FARE_DEL_RIEPILOGO = 100;

    /** Quanti giorni dura «la settimana»: oggi e i 6 giorni prima. */
    private const GIORNI_DEL_RIEPILOGO = 7;

    private const PRATICHE_DEL_RIEPILOGO = ['benefici', 'comunicazioni', 'cambiamenti-organizzativi', 'informazioni', 'approvvigionamenti'];

    private const CAMPI_DELLA_SOSTENIBILITA_DEL_RIEPILOGO = ['sostenibilita_obiettivi', 'sostenibilita_misura', 'sostenibilita_chi', 'sostenibilita_ultimo_controllo'];

    /** La regola dei progetti attivi (#4807), una sola: né in Bozza né chiusi. Il Riepilogo e l'elenco dei progetti la usano insieme. */
    private function eAttivoDiProject(array $progetto): bool
    {
        return ($progetto['chiuso_il'] ?? null) === null && ! in_array($this->statoDiProject($progetto), ['bozza', 'chiuso'], true);
    }

    /**
     * Le attività aperte di chi chiama che contano per un numero del Riepilogo (`mie`, `scadono_oggi`, `in_ritardo`), nei soli progetti attivi
     * (#4807): quelle di un progetto in Bozza o chiuso non entrano. Il giorno è quello della persona.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return list<array<string, mixed>>
     */
    private function attivitaDelNumero(array $chi, string $numero): array
    {
        $oggi = now()->toImmutable()->setTimezone($this->persone[$chi['persona']]['fuso_orario'] ?? 'Europe/Rome')->toDateString();
        $attivi = array_column(array_filter($this->progettiDiProject, fn (array $progetto) => $progetto['workspace'] === $chi['workspace'] && $this->eAttivoDiProject($progetto)), 'id');

        return array_values(array_filter($this->mieAttivitaDiProject($chi, ['stato' => 'aperte']), fn (array $voce) => in_array($voce['progetto']['id'], $attivi, true)
            && match ($numero) {
                'scadono_oggi' => $voce['fine'] === $oggi,
                'in_ritardo' => $voce['fine'] !== null && $voce['fine'] < $oggi,
                default => true,
            }));
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraIlRiepilogoDiProject(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $oggi = self::oggiAcquistoCrm();
        $progetti = array_filter($this->progettiDiProject, fn (array $progetto) => $progetto['workspace'] === $chi['workspace']
            && ($progetto['chiuso_il'] ?? null) === null && $this->statoDiProject($progetto) !== 'chiuso');
        ksort($progetti);
        $forme = array_map(fn (array $progetto) => $this->voceProgetto($progetto, $chi), $progetti);

        $fatte = $this->mieAttivitaDiProject($chi, ['stato' => 'fatte', 'fatte_negli_ultimi' => 14]);
        $inizio = CarbonImmutable::parse($oggi, 'UTC')->subDays(self::GIORNI_DEL_RIEPILOGO - 1)->toDateString();
        $inizioPrima = CarbonImmutable::parse($oggi, 'UTC')->subDays(2 * self::GIORNI_DEL_RIEPILOGO - 1)->toDateString();
        $ora = $prima = 0;

        foreach ($fatte as $voce) {
            if ($voce['completata_il'] === null) {
                continue;
            }

            $giorno = CarbonImmutable::parse($voce['completata_il'])->setTimezone(self::CRM_ACQUISTI_FUSO)->toDateString();

            if ($giorno >= $inizio && $giorno <= $oggi) {
                $ora++;
            } elseif ($giorno >= $inizioPrima && $giorno < $inizio) {
                $prima++;
            }
        }

        $scostamenti = array_values(array_filter(array_column($forme, 'slittamento'), fn (mixed $giorni) => $giorni !== null));
        $ritardi = array_values(array_filter($scostamenti, fn (int $giorni) => $giorni > 0));
        // Le voci finite negli Sprint in corso, sommate sui progetti; `null` se nessun progetto ha uno Sprint in corso.
        $vociFinite = null;

        foreach ($progetti as $progetto) {
            $attivi = array_column(array_filter($progetto['tipo'] === 'scrum' ? ($progetto['sprint'] ?? []) : [], fn (array $sprint) => $sprint['stato'] === 'attivo'), 'id');

            if ($attivi !== []) {
                $vociFinite = ($vociFinite ?? 0) + count(array_filter(self::vociVive($progetto), fn (array $voce) => in_array($voce['sprint_id'], $attivi, true)
                    && $voce['padre_id'] === null && $voce['tipo'] !== 'epica' && $voce['stato'] === 'fatto'));
            }
        }

        return [200, ['data' => [
            'progetti_attivi' => count(array_filter($progetti, fn (array $progetto) => $this->statoDiProject($progetto) !== 'bozza')),
            'mie_attivita' => count($this->attivitaDelNumero($chi, 'mie')),
            'scadono_oggi' => count($this->attivitaDelNumero($chi, 'scadono_oggi')),
            'in_ritardo' => count($this->attivitaDelNumero($chi, 'in_ritardo')),
            'da_fare' => $this->daFareDelRiepilogo($chi, $progetti, $forme),
            'settimana' => [
                'attivita_chiuse' => $ora,
                'differenza' => $ora - $prima,
                'ritardo_medio' => $scostamenti === [] ? null : ($ritardi === [] ? 0 : intdiv(2 * array_sum($ritardi) + count($ritardi), 2 * count($ritardi))),
                'ritardo_progetti' => count($ritardi),
                'voci_sprint' => $vociFinite,
            ],
        ]]];
    }

    /**
     * Che cosa tocca a chi chiama, per quando crescente e i senza data in fondo, al più 100.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, array<string, mixed>>  $progetti
     * @param  array<string, array<string, mixed>>  $forme
     * @return list<array<string, mixed>>
     */
    private function daFareDelRiepilogo(array $chi, array $progetti, array $forme): array
    {
        $voce = fn (string $tipo, array $progetto, ?array $riga = null, ?string $richiesta = null, ?int $numero = null, ?string $quando = null) => [
            'tipo' => $tipo,
            'progetto' => ['id' => $progetto['id'], 'nome' => $progetto['nome'], 'tipo' => $progetto['tipo']],
            'riga' => $riga, 'richiesta_id' => $richiesta, 'numero' => $numero, 'quando' => $quando,
        ];
        $uscite = [];

        foreach ($progetti as $id => $progetto) {
            $forma = $forme[$id];
            $scrum = $progetto['tipo'] === 'scrum';
            $propria = in_array('product_owner', $forma['responsabilita'] ?? [], true);

            // Le approvazioni dei gate che toccano a chi chiama; il giorno è quello del gate nel piano.
            if (! $scrum && $forma['posso_decidere']) {
                $calcolo = self::calcoloDelPiano($progetto)['righe'];
                $gate = array_filter($progetto['righe'], fn (array $riga) => $riga['tipo'] === 'gate' && ($riga['gate_stato'] ?? null) === 'richiesto');
                ksort($gate);

                foreach ($gate as $riga) {
                    $uscite[] = $voce('gate_da_decidere', $progetto, ['id' => $riga['id'], 'nome' => $riga['nome']], quando: $calcolo[$riga['id']]['fine'] ?? $calcolo[$riga['id']]['inizio'] ?? null);
                }
            }

            // Le richieste di modifica che chi chiama può decidere, una riga per richiesta.
            if (($forma['richieste_da_decidere'] ?? 0) > 0) {
                $indicata = self::puoDecidereAiGate($progetto, $chi['persona']);
                $autorita = $this->autoritaPerIlCambiamento($progetto, $chi['persona']);
                $inAttesa = array_filter($this->richiesteDiProject, fn (array $r) => $r['progetto'] === $progetto['id'] && $r['stato'] === 'da_decidere'
                    && ($indicata || ($autorita !== null && self::autoritaPuoDecidere($autorita, $r))));
                usort($inAttesa, fn (array $a, array $b) => $a['numero'] <=> $b['numero']);

                foreach ($inAttesa as $r) {
                    $uscite[] = $voce('richiesta_da_decidere', $progetto, richiesta: $r['id'], numero: $r['numero']);
                }
            }

            // «Completa la Scheda»: a chi gestisce un progetto in Bozza a cui manca uno degli otto campi del primo gate.
            if (! $scrum && $this->statoDiProject($progetto) === 'bozza' && ($forma['accesso'] ?? null) === 'gestisce') {
                $nominati = count(array_unique(array_filter(array_column($progetto['nomine'], 'funzione'), fn (string $f) => in_array($f, ['sponsor_responsabile', 'pm_responsabile'], true))));
                $scritta = array_filter(array_map(fn (string $campo) => $progetto[$campo], ['nome', 'obiettivo', 'perche', 'inizio', 'fine_desiderata', 'budget_massimo']), fn (mixed $valore) => ! filled($valore)) === [];

                if ($nominati < 2 || ! $scritta) {
                    $uscite[] = $voce('scheda_da_scrivere', $progetto);
                }
            }

            if (! $scrum || ! $propria) {
                continue;
            }

            // «Sprint Goal da scrivere»: uno Sprint pianificato senza obiettivo; il giorno è l'inizio del primo.
            $senza = array_filter($progetto['sprint'] ?? [], fn (array $sprint) => $sprint['stato'] === 'pianificato' && in_array($sprint['obiettivo'] ?? null, [null, ''], true));
            usort($senza, fn (array $a, array $b) => [$a['inizio'], $a['numero']] <=> [$b['inizio'], $b['numero']]);

            if ($senza !== []) {
                $uscite[] = $voce('sprint_goal_da_scrivere', $progetto, quando: $senza[0]['inizio']);
            }

            // «Backlog rimasto»: il progetto è in chiusura con il Product Backlog non vuoto.
            if ($this->statoDiProject($progetto) === 'in_chiusura' && array_filter(self::vociVive($progetto), fn (array $v) => $v['padre_id'] === null && $v['sprint_id'] === null && $v['tipo'] !== 'epica') !== []) {
                $uscite[] = $voce('backlog_rimasto', $progetto);
            }
        }

        usort($uscite, fn (array $a, array $b) => [$a['quando'] === null, $a['quando'], $a['progetto']['id'], $a['tipo'], $a['riga']['id'] ?? '', $a['richiesta_id'] ?? '']
            <=> [$b['quando'] === null, $b['quando'], $b['progetto']['id'], $b['tipo'], $b['riga']['id'] ?? '', $b['richiesta_id'] ?? '']);

        return array_slice($uscite, 0, self::DA_FARE_DEL_RIEPILOGO);
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraLeCarteDelProgetto(Request $richiesta, string $progetto): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $suo = $this->progettoDelWorkspace($chi['workspace'], $progetto);
        $accesso = $this->accessoAlProgetto($suo, $chi);
        $carte = in_array($accesso, ['gestisce', 'sponsor', 'lettura'], true) ? $this->carteDelProgetto($suo, $accesso) : [];

        // Senza carte `data` è un oggetto vuoto, mai una lista.
        return [200, ['data' => $carte === [] ? (object) [] : $carte]];
    }

    /**
     * @param  array<string, mixed>  $progetto
     * @return array<string, array<string, int>>
     */
    private function carteDelProgetto(array $progetto, string $accesso): array
    {
        $id = $progetto['id'];
        $scritto = fn (mixed $valore) => is_string($valore) ? trim($valore) !== '' : $valore !== null;

        return match ($progetto['tipo']) {
            'uni11648' => ['pratiche' => (function () use ($id, $scritto) {
                $campi = (array) ($this->campiDelMetodoScritti($id)['dati'] ?? []);
                $scritte = array_map(fn (string $tabella) => count($this->righeDellaTabella($id, $tabella)), self::PRATICHE_DEL_RIEPILOGO);
                $scritte[] = count(array_filter(self::CAMPI_DELLA_SOSTENIBILITA_DEL_RIEPILOGO, fn (string $campo) => $scritto($campi[$campo] ?? null)));

                return [
                    'pratiche' => count($scritte),
                    'voci_scritte' => array_sum($scritte),
                    'vuote' => count(array_filter($scritte, fn (int $n) => $n === 0)),
                ];
            })()],
            'pmp' => ['domini' => (function () use ($progetto, $accesso) {
                $stati = array_count_values(array_column($this->taskDeiDomini($progetto, $accesso), 'stato'));

                return [
                    'attivita' => array_sum($stati),
                    'a_posto' => $stati['a_posto'] ?? 0,
                    'da_guardare' => ($stati['da_guardare'] ?? 0) + ($stati['fuori'] ?? 0),
                    'fuori' => $stati['fuori'] ?? 0,
                ];
            })()],
            'prince2' => (function () use ($progetto, $id, $accesso) {
                $tolleranze = $this->voceTolleranze($progetto, $accesso);
                $stati = array_map(fn (array $riga) => $riga['dati']['stato'] ?? null, array_values($this->righeDellaTabella($id, 'prodotti')));

                return [
                    'fasi_di_gestione' => ['fasi' => count($tolleranze['fasi']), 'approvati' => $tolleranze['limiti_approvati'], 'fuori' => $tolleranze['fuori']],
                    'prodotti' => [
                        'prodotti' => count($stati),
                        'accettati' => count(array_filter($stati, fn (?string $stato) => $stato === 'accettato')),
                        'da_approvare' => count(array_filter($stati, fn (?string $stato) => $stato === 'descrizione_da_approvare')),
                    ],
                ];
            })(),
            default => [],
        };
    }
}
