<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * «Porta in Project» del backoffice finto (#4611, R-40, spec 08): project.passaggi.*. Qui ci sono l'elenco delle board che si possono portare, l'anteprima,
 * il passaggio, la sua lettura e il suo annullamento; il legame di una board con un progetto sta in `$passaggiDiProject`, un'entrata per passaggio.
 *
 * Il finto porta una board semplice come Scrum: schede senza epiche, madri né Sprint, che diventano voci del backlog. Le board che il finto non modella
 * (un tipo con un piano, una scheda in uno Sprint, un'epica o una sottoattività) sono un errore del test, non una risposta inventata. Le liste, i commenti,
 * i file, i legami e il CRM delle schede non ci sono (i conteggi valgono 0); `portata_in_progetto` di board e schede resta `null`.
 */
trait ProjectPassaggi
{
    /** @var array<string, array<string, mixed>> i passaggi del finto, per id */
    private array $passaggiDiProject = [];

    /**
     * project.passaggi.board.elenca (PassaggiController::boardElenca): le board del workspace di ogni stato, per nome e poi per id, col primo motivo per cui
     * una non si porta: retrospettiva, gia_portata, cestino, edilizia, chiusa, sprint_attivo.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaBoardPortabili(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $voci = [];

        foreach ($this->boards as $board) {
            if ($board['workspace'] !== $chi['workspace']) {
                continue;
            }

            $cartella = $this->cartelle[$board['cartella']] ?? null;
            $voci[] = [
                'id' => $board['id'], 'nome' => $board['nome'], 'area' => ['id' => $board['cartella'], 'nome' => $cartella['nome'] ?? ''], 'metodo' => $board['metodo'] ?? 'kanban',
                'schede_n' => $this->schedeDellaBoard($board['id']), 'aggiornata_il' => self::iso($board['aggiornata_il']), 'motivo' => $this->motivoDiUnaBoardPortabile($board, $cartella),
            ];
        }

        return $this->pagina($richiesta, 'project.passaggi.board.elenca', 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->boards[$id]) ? self::perNomeEId($this->boards[$id]) : null);
    }

    /**
     * Il primo motivo che vale (App\Project\PortabilitaDelleBoard::motivi), o null se la board si porta.
     *
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>|null  $cartella
     */
    private function motivoDiUnaBoardPortabile(array $board, ?array $cartella): ?string
    {
        $retrospettiva = array_filter($this->sprint, fn (array $sprint) => ($sprint['retrospettiva_board'] ?? null) === $board['id']) !== [];
        $portata = array_filter($this->passaggiDiProject, fn (array $passaggio) => $passaggio['board_id'] === $board['id'] && $passaggio['annullato_il'] === null
            && isset($this->progettiDiProject[$passaggio['progetto_id']])) !== [];
        $conSprintAttivo = array_filter($this->sprint, fn (array $sprint) => $sprint['board'] === $board['id'] && $sprint['stato'] === 'attivo') !== [];

        return match (true) {
            $retrospettiva => 'retrospettiva',
            $portata => 'gia_portata',
            $board['stato'] === 'cestino' => 'cestino',
            ($cartella['settore'] ?? null) === 'edilizia' => 'edilizia',
            $board['stato'] === 'chiusa' => 'chiusa',
            $conSprintAttivo => 'sprint_attivo',
            default => null,
        };
    }

    /** Le voci di un progetto, al più (Voci::TETTO). */
    private const VOCI_DI_UN_PASSAGGIO = 2000;

    /**
     * project.passaggi.anteprima.crea (PassaggiController::anteprimaCrea): cosa diventa la board, senza scrivere niente. Gli stessi rifiuti di `crea`.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function anteprimaDelPassaggio(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $campi = $this->testi->validaCorpo($corpo, $this->regoleDelPassaggio());
        $piano = $this->pianoDelPassaggio($chi, $campi);
        $this->tettoDeiProgettiDelPassaggio($chi['workspace']);

        return [200, ['data' => $this->anteprimaDi($piano)]];
    }

    /**
     * project.passaggi.crea (PassaggiController::crea): il progetto Scrum, il legame e la chiusura della board, o niente. Prima i rifiuti dell'anteprima, poi
     * la versione della board che il client ha letto.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaPassaggio(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);

        return $this->conIdempotenza($richiesta, 'project.passaggi.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, [...$this->regoleDelPassaggio(), 'versione_board' => ['bail', 'required', 'string', 'max:64']]);
            $piano = $this->pianoDelPassaggio($chi, $campi);

            if (! hash_equals($this->versioneDellaBoardDelPassaggio($piano['board']), $campi['versione_board'])) {
                throw new Problema('board_cambiata');
            }

            $this->tettoDeiProgettiDelPassaggio($chi['workspace']);
            $anteprima = $this->anteprimaDi($piano);
            $ora = now()->toImmutable()->startOfMillisecond();
            $progetto = $this->progettoDelPassaggio($piano, $chi, $ora);
            $this->salvaProgetto($progetto, $chi);
            $this->nomiDeiProgetti[$progetto['id']] = $progetto['nome'];

            $id = self::id();
            $this->passaggiDiProject[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'board_id' => $piano['board']['id'], 'progetto_id' => $progetto['id'], 'tipo' => 'scrum', 'fatto_da' => $chi['persona'],
                'creata_il' => $ora, 'annullato_il' => null, 'board_chiuse' => [['board_id' => $piano['board']['id'], 'stato_di_prima' => 'attiva']], 'sprint' => [],
                'riepilogo' => [...$anteprima['si_porta'], 'inizio' => $anteprima['resta']['inizio'], 'resta' => $anteprima['resta']],
            ];
            $this->boards[$piano['board']['id']]['stato'] = 'chiusa';
            $this->boards[$piano['board']['id']]['chiusa_il'] = $ora;
            $this->boards[$piano['board']['id']]['aggiornata_il'] = $ora;

            return [201, ['data' => $this->formaDelPassaggio($this->passaggiDiProject[$id])], ['Location' => "/v1/project/passaggi/{$id}"]];
        });
    }

    /**
     * project.passaggi.mostra (PassaggiController::mostra): lo legge chi gestisce il progetto; con il progetto annullato o eliminato, il proprietario e gli
     * amministratori.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraPassaggio(Request $richiesta, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $passaggio = $this->passaggioDelWorkspace($chi['workspace'], $id);
        $this->soloChiGestisceIlPassaggio($passaggio, $chi);

        return [200, ['data' => $this->formaDelPassaggio($passaggio)]];
    }

    /**
     * project.passaggi.annullamento.crea (PassaggiController::annullamentoCrea): il progetto esce dall'API, la board torna attiva se lo era; lo fa chi ha
     * fatto il passaggio o chi gestisce il progetto, e solo finché nessuno ha scritto nel progetto.
     *
     * @param  array<array-key, mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function annullaPassaggio(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->passaggioDelWorkspace($chi['workspace'], $id);

        return $this->conIdempotenza($richiesta, 'project.passaggi.annullamento.crea:'.strtolower($id), $chi, $corpo, function () use ($chi, $corpo, $id) {
            $passaggio = $this->passaggioDelWorkspace($chi['workspace'], $id);

            if ($passaggio['fatto_da'] !== $chi['persona']) {
                $this->soloChiGestisceIlPassaggio($passaggio, $chi);
            }

            if ($passaggio['annullato_il'] !== null) {
                throw new Problema('passaggio_annullato');
            }

            if ($this->scrittoDopoIlPassaggio($passaggio)) {
                throw new Problema('progetto_modificato');
            }

            $ora = now()->toImmutable()->startOfMillisecond();

            foreach ($passaggio['board_chiuse'] as $chiusa) {
                if ($chiusa['stato_di_prima'] === 'attiva' && ($this->boards[$chiusa['board_id']]['stato'] ?? null) === 'chiusa') {
                    $this->boards[$chiusa['board_id']]['stato'] = 'attiva';
                    $this->boards[$chiusa['board_id']]['chiusa_il'] = null;
                    $this->boards[$chiusa['board_id']]['aggiornata_il'] = $ora;
                }
            }

            unset($this->progettiDiProject[$passaggio['progetto_id']]);
            $this->passaggiDiProject[$passaggio['id']]['annullato_il'] = $ora;
            $this->passaggiDiProject[$passaggio['id']]['annullato_da'] = $chi['persona'];

            return [200, ['data' => $this->formaDelPassaggio($this->passaggiDiProject[$passaggio['id']])], []];
        });
    }

    /**
     * Il corpo di `anteprima.crea` e di `crea`: le stesse scelte, così un client manda a `crea` ciò che ha mandato all'anteprima.
     *
     * @return array<string, mixed>
     */
    private function regoleDelPassaggio(): array
    {
        return [
            'board_id' => ['bail', 'required', 'string', 'max:64'],
            'tipo' => ['bail', 'required', 'string', Rule::in(self::TIPI_DI_PROGETTO)],
            'scelte' => ['bail', 'nullable', 'array'],
            'scelte.liste_come' => ['bail', 'nullable', 'string', Rule::in(['fasi', 'stati'])],
            'scelte.product_owner' => ['bail', 'nullable', 'string', 'max:64'],
            'scelte.non_developer' => ['bail', 'nullable', 'array', 'list', 'max:200'],
            'scelte.non_developer.*' => ['bail', 'string', 'max:64'],
            'scelte.liste_retrospettiva' => ['bail', 'nullable', 'array', 'list', 'max:200'],
            'scelte.liste_retrospettiva.*.lista_id' => ['bail', 'required', 'string', 'max:64'],
            'scelte.liste_retrospettiva.*.come' => ['bail', 'nullable', 'string', Rule::in(['bene', 'migliorare', 'azioni', 'gruppo'])],
            'scelte.liste_stati' => ['bail', 'nullable', 'array', 'list', 'max:200'],
            'scelte.liste_stati.*.lista_id' => ['bail', 'required', 'string', 'max:64'],
            'scelte.liste_stati.*.stato' => ['bail', 'nullable', 'string', Rule::in(['da_fare', 'in_corso', 'in_revisione', 'fatto'])],
        ];
    }

    /**
     * Il piano di una board per un tipo, o il rifiuto che `crea` darebbe: la board (404 se non è del workspace), poi la retrospettiva da sola (409
     * `board_non_portabile`), il tipo che il metodo non ammette (422 su `#/tipo`), i motivi per cui non si porta (409), le scelte (422) e il tetto delle voci.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<string, mixed>  $campi
     * @return array<string, mixed>
     */
    private function pianoDelPassaggio(array $chi, array $campi): array
    {
        $board = $this->boards[strtolower($campi['board_id'])] ?? null;

        if ($board === null || $board['workspace'] !== $chi['workspace']) {
            throw new Problema('non_trovato');
        }

        $motivo = $this->motivoDiUnaBoardPortabile($board, $this->cartelle[$board['cartella']] ?? null);

        if ($motivo === 'retrospettiva') {
            throw new Problema('board_non_portabile', estensioni: ['motivo' => $motivo]);
        }

        $ammessi = match ($board['metodo'] ?? 'kanban') {
            'scrum' => ['scrum'],
            'scrumban' => ['scrum', 'piano', 'uni11648', 'pmp', 'prince2'],
            default => ['piano', 'uni11648', 'pmp', 'prince2'],
        };

        if (! in_array($campi['tipo'], $ammessi, true)) {
            throw $this->erroreCrm('tipo', 'validation.in', 'valore_non_ammesso', ['attribute' => 'tipo']);
        }

        match ($motivo) {
            'gia_portata' => throw new Problema('board_gia_portata'),
            'chiusa' => throw new Problema('board_chiusa'),
            'sprint_attivo' => throw new Problema('sprint_attivo'),
            'cestino', 'edilizia' => throw new Problema('board_non_portabile', estensioni: ['motivo' => $motivo]),
            default => null,
        };

        if ($campi['tipo'] !== 'scrum') {
            throw new LogicException('Il finto porta in Project solo una board come Scrum: un progetto con un piano (piano, uni11648, pmp, prince2) non è modellato.');
        }

        $vive = array_filter($this->schede, fn (array $scheda) => $scheda['board'] === $board['id'] && $scheda['archiviata_il'] === null);

        foreach ($vive as $scheda) {
            if (($scheda['tipo'] ?? null) === 'epica' || ($scheda['padre_id'] ?? null) !== null || ($scheda['epica_id'] ?? null) !== null || ($scheda['sprint_id'] ?? null) !== null) {
                throw new LogicException('Il finto porta in Project solo una board semplice: una scheda con un\'epica, una madre o uno Sprint non è modellata.');
            }
        }

        usort($vive, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);
        $voci = array_values(array_filter($vive, fn (array $scheda) => $scheda['completata_il'] === null));
        $restano = array_values(array_filter($vive, fn (array $scheda) => $scheda['completata_il'] !== null));

        if (count($voci) > self::VOCI_DI_UN_PASSAGGIO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::VOCI_DI_UN_PASSAGGIO], limite: 'voci_per_progetto');
        }

        $archiviate = count(array_filter($this->schede, fn (array $scheda) => $scheda['board'] === $board['id'] && $scheda['archiviata_il'] !== null));
        $piano = ['board' => $board, 'chi' => $chi, 'voci' => $voci, 'restano' => $restano, 'archiviate' => $archiviate, 'scelte' => []];
        $piano['scelte'] = $this->scelteDelPassaggio($piano, $campi['scelte'] ?? []);

        return $piano;
    }

    /**
     * Le scelte come le dice il corpo, completate coi valori di partenza e controllate sul piano (Anteprima::scelte). Il finto non ha le liste: una lista di
     * `liste_retrospettiva` o di `liste_stati` non è della board.
     *
     * @param  array<string, mixed>  $piano
     * @param  array<string, mixed>  $scelte
     * @return array<string, mixed>
     */
    private function scelteDelPassaggio(array $piano, array $scelte): array
    {
        $candidati = $this->candidatiDelPassaggio($piano['board']['workspace']);
        $proposto = $scelte['product_owner'] ?? null;

        if ($proposto !== null && ! in_array(strtolower($proposto), $candidati, true)) {
            throw $this->erroreCrm('scelte.product_owner', 'validation.in', 'valore_non_ammesso', ['attribute' => 'product_owner']);
        }

        $productOwner = $this->poDelPassaggio($piano, $proposto === null ? null : strtolower($proposto));
        $developer = $this->developerDelPassaggio($piano, $productOwner);

        foreach (array_values($scelte['non_developer'] ?? []) as $posizione => $utente) {
            if (! in_array(strtolower($utente), $developer, true)) {
                throw $this->erroreCrm("scelte.non_developer.{$posizione}", 'validation.in', 'valore_non_ammesso', ['attribute' => 'non_developer']);
            }
        }

        foreach (['liste_retrospettiva', 'liste_stati'] as $genere) {
            foreach (array_values($scelte[$genere] ?? []) as $posizione => $riga) {
                throw $this->erroreCrm("scelte.{$genere}.{$posizione}.lista_id", 'validation.in', 'valore_non_ammesso', ['attribute' => 'lista_id']);
            }
        }

        return [
            'liste_come' => null, 'product_owner' => $productOwner,
            'non_developer' => array_values(array_unique(array_map('strtolower', $scelte['non_developer'] ?? []))), 'liste_retrospettiva' => [], 'liste_stati' => [],
        ];
    }

    /**
     * Il Product Owner e lo Scrum Master della board, per id di persona (BoardRuoliEpiche).
     *
     * @param  array<string, mixed>  $board
     * @return array{product_owner_id: string|null, scrum_master_id: string|null}
     */
    private function ruoliDelPassaggio(array $board): array
    {
        $ruoli = $this->ruoliDelleBoard[$board['id']] ?? [];

        return [
            'product_owner_id' => isset($ruoli['product_owner_id']) ? strtolower($ruoli['product_owner_id']) : null,
            'scrum_master_id' => isset($ruoli['scrum_master_id']) ? strtolower($ruoli['scrum_master_id']) : null,
        ];
    }

    /**
     * Il Product Owner della board, se è una persona che può esserlo (Anteprima::poDaScegliere): senza, il passaggio lo fa scegliere.
     *
     * @param  array<string, mixed>  $piano
     */
    private function poDellaBoardCheRegge(array $piano): ?string
    {
        $dellaBoard = $this->ruoliDelPassaggio($piano['board'])['product_owner_id'];

        return $dellaBoard !== null && in_array($dellaBoard, $this->candidatiDelPassaggio($piano['board']['workspace']), true) ? $dellaBoard : null;
    }

    /**
     * Il Product Owner del progetto: quello della board se regge, altrimenti la scelta, altrimenti chi porta (Anteprima::productOwner).
     *
     * @param  array<string, mixed>  $piano
     */
    private function poDelPassaggio(array $piano, ?string $scelto): string
    {
        return $this->poDellaBoardCheRegge($piano) ?? $scelto ?? $piano['chi']['persona'];
    }

    /**
     * Lo Scrum Master della board, se è una persona che può esserlo (Anteprima::chi); come membro dello Scrum Team, se non è anche il Product Owner (Anteprima::team).
     *
     * @param  array<string, mixed>  $piano
     */
    private function scrumMasterDelPassaggio(array $piano): ?string
    {
        $sm = $this->ruoliDelPassaggio($piano['board'])['scrum_master_id'];

        return $sm !== null && in_array($sm, $this->candidatiDelPassaggio($piano['board']['workspace']), true) ? $sm : null;
    }

    /** @return list<string> chi può essere Product Owner: i membri del workspace che non sono ospiti */
    private function candidatiDelPassaggio(string $workspace): array
    {
        return array_keys(array_filter($this->membri[$workspace] ?? [], fn (string $ruolo) => $ruolo !== 'ospite'));
    }

    /**
     * Chi diventerebbe Developer: gli assegnatari delle voci che non sono ospiti né il Product Owner né lo Scrum Master della board.
     *
     * @param  array<string, mixed>  $piano
     * @return list<string>
     */
    private function developerDelPassaggio(array $piano, string $productOwner): array
    {
        $candidati = $this->candidatiDelPassaggio($piano['board']['workspace']);
        $scrumMaster = $this->ruoliDelPassaggio($piano['board'])['scrum_master_id'];
        $assegnatari = [];

        foreach ($piano['voci'] as $scheda) {
            foreach ($scheda['assegnatari'] as $utente) {
                if (in_array($utente, $candidati, true) && $utente !== $productOwner && $utente !== $scrumMaster) {
                    $assegnatari[$utente] = $utente;
                }
            }
        }

        return array_values($assegnatari);
    }

    /** @return array{id: string, nome: string} */
    private function personaDelPassaggio(string $utente): array
    {
        $persona = $this->persone[$utente] ?? [];

        return ['id' => $utente, 'nome' => trim(($persona['nome'] ?? '').' '.($persona['cognome'] ?? ''))];
    }

    /** Il tipo della voce: quello della scheda se Scrum lo ha, altrimenti un'attività. */
    private static function tipoDellaVoceDelPassaggio(array $scheda): string
    {
        return in_array($scheda['tipo'] ?? null, ['storia', 'bug', 'attivita', 'spike'], true) ? $scheda['tipo'] : 'attivita';
    }

    /**
     * L'anteprima intera (Anteprima::di).
     *
     * @param  array<string, mixed>  $piano
     * @return array<string, mixed>
     */
    private function anteprimaDi(array $piano): array
    {
        $scelte = $piano['scelte'];
        $ws = $piano['board']['workspace'];
        $inBreve = fn (array $scheda) => ['id' => $scheda['id'], 'numero' => $scheda['numero'], 'titolo' => $scheda['titolo']];
        $cambia = [];

        foreach ($piano['voci'] as $scheda) {
            if (($scheda['tipo'] ?? null) !== null && $scheda['tipo'] !== self::tipoDellaVoceDelPassaggio($scheda)) {
                $cambia[] = ['cosa' => 'tipo', 'tipo' => self::tipoDellaVoceDelPassaggio($scheda), 'scheda' => $inBreve($scheda)];
            }
        }

        if (($piano['board']['metodo'] ?? null) === 'scrumban') {
            $cambia[] = ['cosa' => 'misure_del_flusso', 'scheda' => null];
        }

        $developer = array_values(array_diff($this->developerDelPassaggio($piano, $scelte['product_owner']), $scelte['non_developer']));
        $scrumMaster = $this->scrumMasterDelPassaggio($piano);
        $gestiscono = [];

        foreach ($this->membri[$ws] as $utente => $ruolo) {
            if (in_array($ruolo, ['proprietario', 'amministratore'], true) || $utente === $scelte['product_owner'] || $utente === $scrumMaster || in_array($utente, $developer, true)) {
                $gestiscono[] = $utente;
            }
        }

        // Chi lavora sulla board: gli assegnatari di ogni sua scheda, poi il Product Owner e lo Scrum Master (Piano::chiLavora). Chi non gestisce il progetto potrà solo
        // leggere, e un ospite non lo vedrà (Anteprima::chi).
        $lavorano = [];

        foreach ($this->schede as $scheda) {
            if ($scheda['board'] === $piano['board']['id']) {
                foreach ($scheda['assegnatari'] as $utente) {
                    $lavorano[$utente] = true;
                }
            }
        }

        foreach ($this->ruoliDelPassaggio($piano['board']) as $ruolo) {
            if ($ruolo !== null) {
                $lavorano[$ruolo] = true;
            }
        }

        $soloLettura = [];
        $nonVedranno = [];

        foreach (array_keys($lavorano) as $utente) {
            if (! isset($this->membri[$ws][$utente]) || in_array($utente, $gestiscono, true)) {
                continue;
            }

            if ($this->membri[$ws][$utente] === 'ospite') {
                $nonVedranno[] = $this->personaDelPassaggio($utente);
            } else {
                $soloLettura[] = $this->personaDelPassaggio($utente);
            }
        }

        $fuori = [];

        foreach ($piano['voci'] as $scheda) {
            foreach ($scheda['assegnatari'] as $utente) {
                if (! in_array($utente, $this->candidatiDelPassaggio($ws), true) || in_array($utente, $scelte['non_developer'], true)) {
                    $fuori[$utente] = $this->personaDelPassaggio($utente)['nome'];
                }
            }
        }

        return [
            'versione_board' => $this->versioneDellaBoardDelPassaggio($piano['board']),
            'si_porta' => ['voci' => count($piano['voci']), 'epiche' => 0, 'sottoattivita' => 0, 'fasi' => 0, 'sprint' => 0, 'legami' => 0, 'commenti' => 0, 'allegati' => 0, 'crm' => 0],
            'cambia' => $cambia,
            'resta' => [
                'generi' => [
                    ['genere' => 'cronologia', 'n' => null],
                    ...($piano['archiviate'] > 0 ? [['genere' => 'schede_archiviate', 'n' => $piano['archiviate']]] : []),
                    ...($fuori === [] ? [] : [['genere' => 'altri_assegnatari', 'n' => count($fuori), 'nomi' => array_values($fuori)]]),
                ],
                'schede' => array_map($inBreve, $piano['restano']), 'legami' => [], 'inizio' => 0, 'checklist_aperte' => 0,
            ],
            'chi_vede' => [
                'solo_lettura' => $soloLettura, 'non_vedranno' => $nonVedranno, 'gestiranno' => array_map($this->personaDelPassaggio(...), $gestiscono),
                'tu_non_modifichi' => ! in_array($piano['chi']['persona'], $gestiscono, true),
            ],
            'scelte' => $scelte,
            'richieste' => [
                'liste_come' => false,
                'product_owner' => $this->poDellaBoardCheRegge($piano) !== null ? null : array_map($this->personaDelPassaggio(...), $this->candidatiDelPassaggio($ws)),
                'developer' => array_map($this->personaDelPassaggio(...), $this->developerDelPassaggio($piano, $scelte['product_owner'])),
                'liste_retrospettiva' => [], 'liste_stati' => [],
            ],
        ];
    }

    /**
     * La versione della board che l'anteprima ha letto: cambia se cambia la board o una sua scheda (PianoDelPassaggio::versione).
     *
     * @param  array<string, mixed>  $board
     */
    private function versioneDellaBoardDelPassaggio(array $board): string
    {
        $schede = array_filter($this->schede, fn (array $scheda) => $scheda['board'] === $board['id']);
        $pezzi = [
            [$board['id'], self::iso($board['aggiornata_il']), $board['stato']], count($schede), $this->versioni[$board['id']] ?? 0,
            array_map(fn (array $scheda) => [$scheda['id'], self::iso($scheda['aggiornata_il']), $scheda['completata_il'] === null, $scheda['archiviata_il'] === null, $scheda['assegnatari']], array_values($schede)),
        ];

        return substr(hash('sha256', json_encode($pezzi, JSON_THROW_ON_ERROR)), 0, 32);
    }

    /** I progetti vivi del workspace non superano il tetto: 409 `limite_raggiunto`. */
    private function tettoDeiProgettiDelPassaggio(string $workspace): void
    {
        if (count(array_filter($this->progettiDiProject, fn (array $p) => $p['workspace'] === $workspace)) >= self::PROGETTI_PER_WORKSPACE) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::PROGETTI_PER_WORKSPACE], limite: 'progetti_per_workspace');
        }
    }

    /**
     * Il progetto Scrum che nasce: il nome e l'area della board, il Product Owner e i Developer come nomine, le schede come voci del backlog.
     *
     * @param  array<string, mixed>  $piano
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @return array<string, mixed>
     */
    private function progettoDelPassaggio(array $piano, array $chi, CarbonImmutable $ora): array
    {
        $scelte = $piano['scelte'];
        $nomine = [];
        $scrumMaster = $this->scrumMasterDelPassaggio($piano);
        $team = [['product_owner', $scelte['product_owner']], ...($scrumMaster !== null && $scrumMaster !== $scelte['product_owner'] ? [['scrum_master', $scrumMaster]] : []), ...array_map(fn (string $utente) => ['developer', $utente], array_values(array_diff($this->developerDelPassaggio($piano, $scelte['product_owner']), $scelte['non_developer'])))];

        foreach ($team as [$funzione, $utente]) {
            $id = self::id();
            $nomine[$id] = ['id' => $id, 'funzione' => $funzione, 'campo' => 'utente_id', 'valore' => $utente, 'nominativo_id' => self::id()];
        }

        $voci = [];
        $nelTeam = array_column($team, 1);
        $ordine = 0;

        foreach ($piano['voci'] as $numero => $scheda) {
            $voce = self::voceNuova(self::tipoDellaVoceDelPassaggio($scheda));
            // Il numero è quello della scheda (Esecuzione::voci); i punti e «pronta» sono delle storie e dei bug, coi valori della scala (Voce::PUNTI).
            $conPunti = in_array($voce['tipo'], ['storia', 'bug'], true);
            $voce['numero'] = $scheda['numero'];
            $voce['titolo'] = mb_substr($scheda['titolo'], 0, 300);
            $voce['punti'] = $conPunti && in_array($scheda['punti'] ?? null, [1, 2, 3, 5, 8, 13], true) ? $scheda['punti'] : null;
            $voce['pronta'] = $conPunti && ($scheda['pronta'] ?? false);
            $voce['scadenza'] = $scheda['scadenza'] ?? null;
            $voce['assegnatari'] = array_values(array_intersect($scheda['assegnatari'], $nelTeam));
            $voce['ordine'] = self::PASSO_DEL_BACKLOG * ++$ordine;
            $voce['da_scheda_id'] = $scheda['id'];
            $voce['creata_il'] = $ora;
            $voce['aggiornata_il'] = $ora;
            $voci[$voce['id']] = $voce;
        }

        $id = self::id();
        $cartella = $this->cartelle[$piano['board']['cartella']] ?? null;

        return [
            'id' => $id, 'workspace' => $chi['workspace'], 'nomine' => $nomine, 'risorse' => [], 'scrum' => null, 'goal_precedenti' => [], 'dod' => [], 'voci' => $voci, 'sprint' => [], 'raci' => [], 'nomine_tolte' => [],
            'nome' => $piano['board']['nome'], 'tipo' => 'scrum', 'area_id' => $cartella['id'] ?? $piano['board']['cartella'], 'descrizione' => null,
            'obiettivo' => null, 'perche' => null, 'inizio' => null, 'fine_desiderata' => null, 'budget_massimo' => null, 'riserva' => null, 'valuta' => 'EUR',
            'decide' => 'sponsor', 'avvio_chiuso_il' => $ora, 'stato' => 'nessuno_sprint', 'chiusure' => [], 'versione_piano' => 1, 'indici_accesi' => false, 'righe' => [],
            'creato_il' => $ora, 'aggiornato_il' => $ora,
        ];
    }

    /** @return array<string, mixed> il passaggio del workspace, o 404 */
    private function passaggioDelWorkspace(string $workspace, string $id): array
    {
        $passaggio = $this->passaggiDiProject[strtolower($id)] ?? null;

        if ($passaggio === null || $passaggio['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $passaggio;
    }

    /**
     * Chi gestisce il progetto; senza progetto (annullato o eliminato) il proprietario e gli amministratori.
     *
     * @param  array<string, mixed>  $passaggio
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     */
    private function soloChiGestisceIlPassaggio(array $passaggio, array $chi): void
    {
        $progetto = $this->progettiDiProject[$passaggio['progetto_id']] ?? null;

        if ($progetto !== null) {
            $this->soloChiGestisceIlProgetto($progetto, $chi);

            return;
        }

        if (! in_array($this->membri[$chi['workspace']][$chi['persona']], ['proprietario', 'amministratore'], true)) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * Qualcuno ha scritto nel progetto dopo il passaggio (DopoIlPassaggio::scritto), o il progetto è stato eliminato: una scrittura su una qualunque delle sue parti.
     *
     * @param  array<string, mixed>  $passaggio
     */
    private function scrittoDopoIlPassaggio(array $passaggio): bool
    {
        $progetto = $this->progettiDiProject[$passaggio['progetto_id']] ?? null;

        if ($progetto === null) {
            return true;
        }

        return self::scrittoDopo($progetto, $passaggio['creata_il']->format('Y-m-d H:i:s.v'));
    }

    /** @var list<string> le chiavi che dicono quando una parte del progetto è stata scritta: nata, cambiata, annullata o archiviata */
    private const ISTANTI_DI_SCRITTURA = [
        'creata_il', 'creato_il', 'aggiornata_il', 'aggiornato_il', 'modificato_il', 'archiviata_il', 'annullata_il', 'annullato_il', 'eliminata_il', 'eliminato_il',
    ];

    /**
     * Una parte del progetto, a qualunque livello (voci, rilasci, Sprint, stime, retrospettive, cronologia), con un istante di scrittura dopo `$soglia`.
     */
    private static function scrittoDopo(mixed $dati, string $soglia): bool
    {
        if (! is_array($dati)) {
            return false;
        }

        foreach ($dati as $chiave => $valore) {
            if ($valore instanceof CarbonImmutable && in_array($chiave, self::ISTANTI_DI_SCRITTURA, true) && $valore->format('Y-m-d H:i:s.v') > $soglia) {
                return true;
            }

            if (self::scrittoDopo($valore, $soglia)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Un passaggio come lo dà l'API (FormaDelPassaggio::di).
     *
     * @param  array<string, mixed>  $passaggio
     * @return array<string, mixed>
     */
    private function formaDelPassaggio(array $passaggio): array
    {
        return [
            'id' => $passaggio['id'], 'board_id' => $passaggio['board_id'], 'board_nome' => $this->boards[$passaggio['board_id']]['nome'] ?? null,
            'progetto_id' => $passaggio['progetto_id'], 'tipo' => $passaggio['tipo'], 'fatto_da' => $this->personaDelPassaggio($passaggio['fatto_da']),
            'fatto_il' => self::iso($passaggio['creata_il']), 'annullabile' => $passaggio['annullato_il'] === null && ! $this->scrittoDopoIlPassaggio($passaggio),
            'annullato_il' => $passaggio['annullato_il'] === null ? null : self::iso($passaggio['annullato_il']),
            'board_chiuse' => array_column($passaggio['board_chiuse'], 'board_id'), 'sprint' => $passaggio['sprint'], 'riepilogo' => array_diff_key($passaggio['riepilogo'], ['resta' => 1]),
        ];
    }

    /**
     * Il passaggio come lo porta il progetto che ne è nato (R-40, PassaggioDelProgetto): `resta` com'era al momento del passaggio. Il progetto di un passaggio annullato non c'è più.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>|null
     */
    private function passaggioDelProgetto(array $progetto): ?array
    {
        foreach ($this->passaggiDiProject as $passaggio) {
            if ($passaggio['progetto_id'] === $progetto['id'] && $passaggio['annullato_il'] === null) {
                return [
                    'id' => $passaggio['id'], 'board_id' => $passaggio['board_id'], 'board_nome' => $this->boards[$passaggio['board_id']]['nome'] ?? null,
                    'il' => self::iso($passaggio['creata_il']), 'da' => $this->personaDelPassaggio($passaggio['fatto_da']),
                    'annullabile' => ! $this->scrittoDopoIlPassaggio($passaggio), 'resta' => $passaggio['riepilogo']['resta'],
                ];
            }
        }

        return null;
    }
}
