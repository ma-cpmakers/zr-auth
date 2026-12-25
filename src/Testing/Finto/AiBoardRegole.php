<?php

namespace Zeiras\Auth\Testing\Finto;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Le regole del workspace di AI Board nel backoffice finto (#5607, F3-bis): `aiboard.rules.{elenca, crea, mostra, elimina}` e
 * `aiboard.rules.versions.{elenca, crea, decision.crea}`, con le regole, la forma e l'ordine di `RegoleController` e di `Regole` del backoffice. L'app
 * si apre con conAiBoard(). Nell'ordine del backoffice: il ruolo (403), l'app (403 `app_non_attiva`), la Idempotency-Key e il corpo (422), poi
 * l'articolo (404, 409 se archiviato). Ogni membro legge, anche un articolo archiviato; scrive il proprietario o l'amministratore. L'id di un altro
 * workspace, o che non c'è, è 404. La versione di una persona nasce in vigore e quella di prima è superata; una proposta aspetta il sì: nel finto la
 * fa proponiRegola(), perché l'agente (F2a) non c'è. L'elimina archivia (204, anche la seconda volta) e l'articolo si legge ancora.
 */
trait AiBoardRegole
{
    private const AIBOARD_REGOLA_TITOLO = 120;

    private const AIBOARD_REGOLA_TESTO = 20000;

    /** @var list<string> */
    private const AIBOARD_REGOLA_STATI = ['in_vigore', 'proposta', 'superata', 'rifiutata'];

    /** @var array<string, array<string, mixed>> id => articolo, con le sue `versioni` dalla più vecchia */
    private array $aiboardRegole = [];

    /**
     * Fa nascere nel workspace una proposta di un agente (in attesa del sì di una persona) sull'articolo, come la scriverà F2a: la versione nuova
     * non vale finché una persona non la decide con `aiboard.rules.versions.decision.crea`.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array{titolo: string, testo: string}  $campi
     * @return array<string, mixed> la versione, come la dà aiboard.rules.versions.elenca
     */
    public function proponiRegola(array $workspace, string $regola, array $campi): array
    {
        $articolo = $this->aiboardRegole[strtolower($regola)] ?? null;

        if ($articolo === null || $articolo['workspace'] !== ($workspace['id'] ?? null)) {
            throw new InvalidArgumentException("L'articolo non è del workspace: nasce con aiboard.rules.crea.");
        }

        $versione = $this->nuovaVersioneAiBoard($regola, 'proposta', 'agente', $campi, null, null);
        $this->aiboardRegole[strtolower($regola)]['aggiornato_il'] = $versione['creato_il'];

        return $this->voceVersioneAiBoard($versione);
    }

    /**
     * aiboard.rules.elenca (RegoleController::elenca): gli articoli attivi, o con `archiviati=true` solo quelli archiviati, in ordine di numero, a
     * cursore, senza il testo. Un cursore preso con l'altro valore non vale.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaRegoleAiBoard(Request $richiesta): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $archiviati = (self::query($richiesta)['archiviati'] ?? null) === 'true';
        $voci = [];

        foreach ($this->aiboardRegole as $articolo) {
            if ($articolo['workspace'] === $chi['workspace'] && ($articolo['archiviato_il'] !== null) === $archiviati) {
                $voci[] = $this->voceRegolaAiBoard($articolo, false) + ['__n' => sprintf('%010d', $articolo['numero'])];
            }
        }

        [$stato, $corpo] = $this->pagina(
            $richiesta,
            'aiboard.rules.elenca'.($archiviati ? ':archiviati' : ''),
            '__n',
            $voci,
            fn (array $voce) => [$voce['__n']],
            fn (string $numero) => [$numero],
            regole: ['archiviati' => ['sometimes', 'string', Rule::in(['true', 'false'])]],
        );

        return [$stato, $this->senzaPosizioneAiBoard($corpo)];
    }

    /**
     * aiboard.rules.crea (RegoleController::crea): l'articolo col numero libero dopo il più alto del workspace (archiviati compresi) e la sua prima
     * versione in vigore; 201 con `Location`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaRegolaAiBoard(Request $richiesta, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.rules.crea', $chi, ['corpo' => $corpo], function () use ($chi, $corpo) {
            $campi = $this->campiRegolaAiBoard($corpo);
            $id = strtolower(self::id());
            $ora = now()->toImmutable()->startOfMillisecond();
            $numeri = array_column(array_filter($this->aiboardRegole, fn (array $articolo) => $articolo['workspace'] === $chi['workspace']), 'numero');

            $this->aiboardRegole[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'numero' => ($numeri === [] ? 0 : max($numeri)) + 1,
                'creato_il' => $ora, 'aggiornato_il' => $ora, 'archiviato_il' => null, 'versioni' => [],
            ];
            $this->nuovaVersioneAiBoard($id, 'in_vigore', 'persona', $campi, $ora, $chi['persona']);

            return [201, ['data' => $this->voceRegolaAiBoard($this->aiboardRegole[$id], true)], ['Location' => "/v1/aiboard/rules/{$id}"]];
        });
    }

    /**
     * aiboard.rules.mostra (RegoleController::mostra): l'articolo col testo della versione in vigore; anche archiviato.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraRegolaAiBoard(Request $richiesta, string $regola): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);

        return [200, ['data' => $this->voceRegolaAiBoard($this->trovaRegolaAiBoard($chi['workspace'], $regola), true)]];
    }

    /**
     * aiboard.rules.elimina (RegoleController::elimina): archivia l'articolo con le sue versioni, che si leggono ancora; la seconda volta 204 senza scrivere.
     *
     * @return array{int, null}
     */
    private function eliminaRegolaAiBoard(Request $richiesta, string $regola): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);
        $articolo = $this->trovaRegolaAiBoard($chi['workspace'], $regola);

        if ($articolo['archiviato_il'] === null) {
            $this->aiboardRegole[$articolo['id']]['archiviato_il'] = now()->toImmutable()->startOfMillisecond();
        }

        return [204, null];
    }

    /**
     * aiboard.rules.versions.elenca (RegoleController::versioniElenca): le versioni dalla più nuova alla più vecchia, a cursore; `stato` ne tiene una
     * sola sorta (uno dei quattro). Il cursore è legato all'articolo e al filtro.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaVersioniRegolaAiBoard(Request $richiesta, string $regola): array
    {
        $chi = $this->conAiBoardAttiva($richiesta);
        $query = self::query($richiesta);
        $stato = is_string($query['stato'] ?? null) ? $query['stato'] : null;

        [$codice, $corpo] = $this->pagina(
            $richiesta,
            'aiboard.rules.versions.elenca:'.strtolower($regola).':'.($stato ?? ''),
            '__n',
            function () use ($chi, $regola, $stato) {
                $articolo = $this->trovaRegolaAiBoard($chi['workspace'], $regola);

                return array_map(
                    fn (array $versione) => $this->voceVersioneAiBoard($versione) + ['__n' => sprintf('%010d', $versione['numero'])],
                    array_values(array_filter($articolo['versioni'], fn (array $versione) => $stato === null || $versione['stato'] === $stato)),
                );
            },
            fn (array $voce) => [$voce['__n']],
            fn (string $numero) => [$numero],
            dalPiuRecente: true,
            regole: ['stato' => ['sometimes', 'string', Rule::in(self::AIBOARD_REGOLA_STATI)]],
        );

        return [$codice, $this->senzaPosizioneAiBoard($corpo)];
    }

    /**
     * aiboard.rules.versions.crea (RegoleController::versioniCrea): la versione nuova scritta da una persona nasce in vigore, quella di prima e le proposte in attesa sono superate.
     * Titolo e testo uguali a quelli in vigore sono 422 su `#/testo`; un articolo archiviato è 409 `regola_archiviata`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVersioneRegolaAiBoard(Request $richiesta, string $regola, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.rules.versions.crea', $chi, ['regola' => strtolower($regola), 'corpo' => $corpo], function () use ($chi, $regola, $corpo) {
            $campi = $this->campiRegolaAiBoard($corpo);
            $articolo = $this->scrivibileRegolaAiBoard($chi['workspace'], $regola);
            $inVigore = $this->versioneInVigoreAiBoard($articolo);

            if ($inVigore !== null && $inVigore['titolo'] === $campi['titolo'] && $inVigore['testo'] === $campi['testo']) {
                throw $this->erroreCrm('testo', 'regole.versione_invariata', 'valore_non_ammesso');
            }

            $ora = now()->toImmutable()->startOfMillisecond();
            $this->cambiaStatoVersioneAiBoard($articolo['id'], $inVigore['id'] ?? null, 'superata', null);
            $this->superaProposteAiBoard($articolo['id'], null);
            $versione = $this->nuovaVersioneAiBoard($articolo['id'], 'in_vigore', 'persona', $campi, $ora, $chi['persona']);
            $this->aiboardRegole[$articolo['id']]['aggiornato_il'] = $ora;

            return [201, ['data' => $this->voceVersioneAiBoard($versione)], ['Location' => "/v1/aiboard/rules/{$articolo['id']}/versions"]];
        });
    }

    /**
     * aiboard.rules.versions.decision.crea (RegoleController::decisione): una persona dice `si` (la proposta passa in vigore, quella di prima e le altre proposte in attesa sono superate)
     * o `no` (la proposta è rifiutata). Una versione già decisa è 409 `regola_gia_decisa`; un articolo archiviato 409 `regola_archiviata`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function decidiVersioneRegolaAiBoard(Request $richiesta, string $regola, string $versione, array $corpo): array
    {
        $chi = $this->conAiBoardAttiva($richiesta, ['proprietario', 'amministratore']);

        return $this->conIdempotenza($richiesta, 'aiboard.rules.versions.decision.crea', $chi, ['regola' => strtolower($regola), 'versione' => strtolower($versione), 'corpo' => $corpo], function () use ($chi, $regola, $versione, $corpo) {
            $campi = $this->testi->validaCorpo($corpo, ['esito' => ['bail', 'required', 'string', 'in:si,no']]);
            $articolo = $this->scrivibileRegolaAiBoard($chi['workspace'], $regola);
            $proposta = collect($articolo['versioni'])->firstWhere('id', strtolower($versione)) ?? throw new Problema('non_trovato');

            if ($proposta['stato'] !== 'proposta') {
                throw new Problema('regola_gia_decisa');
            }

            $ora = now()->toImmutable()->startOfMillisecond();

            if ($campi['esito'] === 'si') {
                $this->cambiaStatoVersioneAiBoard($articolo['id'], $this->versioneInVigoreAiBoard($articolo)['id'] ?? null, 'superata', null);
                $this->superaProposteAiBoard($articolo['id'], $proposta['id']);
            }

            $this->cambiaStatoVersioneAiBoard($articolo['id'], $proposta['id'], $campi['esito'] === 'si' ? 'in_vigore' : 'rifiutata', $ora);
            $this->aiboardRegole[$articolo['id']]['aggiornato_il'] = $ora;

            return [200, ['data' => $this->voceVersioneAiBoard($this->aiboardRegole[$articolo['id']]['versioni'][$proposta['id']])]];
        });
    }

    /**
     * Il titolo e il testo di una versione (Regole::regole): il titolo è un nome scritto, al più 120 caratteri; il testo al più 20.000.
     *
     * @param  array<mixed>  $corpo
     * @return array{titolo: string, testo: string}
     */
    private function campiRegolaAiBoard(array $corpo): array
    {
        /** @var array{titolo: string, testo: string} */
        return $this->testi->validaCorpo($corpo, [
            'titolo' => ['bail', 'required', 'string', 'min:1', 'max:'.self::AIBOARD_REGOLA_TITOLO, new NomeScritto],
            'testo' => ['bail', 'required', 'string', 'min:1', 'max:'.self::AIBOARD_REGOLA_TESTO],
        ]);
    }

    /**
     * L'articolo del workspace del gettone, archiviato o no (Regole::trova): quello di un altro workspace, o che non c'è, è 404.
     *
     * @return array<string, mixed>
     */
    private function trovaRegolaAiBoard(string $workspace, string $id): array
    {
        $articolo = $this->aiboardRegole[strtolower($id)] ?? null;

        if ($articolo === null || $articolo['workspace'] !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $articolo;
    }

    /**
     * L'articolo per scriverci (Regole::bloccata): archiviato è 409 `regola_archiviata`.
     *
     * @return array<string, mixed>
     */
    private function scrivibileRegolaAiBoard(string $workspace, string $id): array
    {
        $articolo = $this->trovaRegolaAiBoard($workspace, $id);

        if ($articolo['archiviato_il'] !== null) {
            throw new Problema('regola_archiviata');
        }

        return $articolo;
    }

    /**
     * @param  array<string, mixed>  $articolo
     * @return array<string, mixed>|null
     */
    private function versioneInVigoreAiBoard(array $articolo): ?array
    {
        return collect($articolo['versioni'])->firstWhere('stato', 'in_vigore');
    }

    /**
     * Scrive una versione in fondo all'articolo, col numero dopo il più alto.
     *
     * @param  array{titolo: string, testo: string}  $campi
     * @return array<string, mixed>
     */
    private function nuovaVersioneAiBoard(string $regola, string $stato, string $scrittaDa, array $campi, ?CarbonInterface $deciso, ?string $autore): array
    {
        $regola = strtolower($regola);
        $id = strtolower(self::id());
        $numeri = array_column($this->aiboardRegole[$regola]['versioni'], 'numero');
        $versione = [
            'id' => $id, 'numero' => ($numeri === [] ? 0 : max($numeri)) + 1, 'titolo' => $campi['titolo'], 'testo' => $campi['testo'],
            'stato' => $stato, 'scritta_da' => $scrittaDa, 'autore_id' => $autore, 'deciso_il' => $deciso, 'creato_il' => now()->toImmutable()->startOfMillisecond(),
        ];
        $this->aiboardRegole[$regola]['versioni'][$id] = $versione;

        return $versione;
    }

    /** Le proposte ancora in attesa, tranne quella decisa, sono su una base che non vale più: passano a `superata` (Regole::superaLeProposte, #5645). */
    private function superaProposteAiBoard(string $regola, ?string $tranne): void
    {
        foreach ($this->aiboardRegole[$regola]['versioni'] as $id => $versione) {
            if ($versione['stato'] === 'proposta' && $id !== $tranne) {
                $this->aiboardRegole[$regola]['versioni'][$id]['stato'] = 'superata';
            }
        }
    }

    private function cambiaStatoVersioneAiBoard(string $regola, ?string $versione, string $stato, ?CarbonInterface $deciso): void
    {
        if ($versione === null) {
            return;
        }

        $this->aiboardRegole[$regola]['versioni'][$versione]['stato'] = $stato;

        if ($deciso !== null) {
            $this->aiboardRegole[$regola]['versioni'][$versione]['deciso_il'] = $deciso;
        }
    }

    /**
     * L'articolo come lo dà l'API (RegoleController::forma): il titolo e il testo sono della versione in vigore (senza, il titolo è quello della prima
     * versione e il testo `null`); `proposte` conta le versioni che aspettano il sì. Il testo c'è solo con `$conTesto` (mostra e crea).
     *
     * @param  array<string, mixed>  $articolo
     * @return array<string, mixed>
     */
    private function voceRegolaAiBoard(array $articolo, bool $conTesto): array
    {
        $versioni = array_values($articolo['versioni']);
        $inVigore = $this->versioneInVigoreAiBoard($articolo);
        $voce = ['id' => $articolo['id'], 'numero' => $articolo['numero'], 'titolo' => ($inVigore ?? $versioni[0] ?? null)['titolo'] ?? null];

        if ($conTesto) {
            $voce['testo'] = $inVigore['testo'] ?? null;
        }

        return $voce + [
            'versione' => $inVigore['numero'] ?? null,
            'proposte' => count(array_filter($versioni, fn (array $versione) => $versione['stato'] === 'proposta')),
            'creato_il' => self::iso($articolo['creato_il']),
            'aggiornato_il' => self::iso($articolo['aggiornato_il']),
            'archiviato_il' => $articolo['archiviato_il'] === null ? null : self::iso($articolo['archiviato_il']),
        ];
    }

    /**
     * La versione come la dà l'API (RegoleController::formaVersione).
     *
     * @param  array<string, mixed>  $versione
     * @return array<string, mixed>
     */
    private function voceVersioneAiBoard(array $versione): array
    {
        return [
            'id' => $versione['id'],
            'numero' => $versione['numero'],
            'titolo' => $versione['titolo'],
            'testo' => $versione['testo'],
            'stato' => $versione['stato'],
            'scritta_da' => $versione['scritta_da'],
            'autore_id' => $versione['autore_id'],
            'deciso_il' => $versione['deciso_il'] === null ? null : self::iso($versione['deciso_il']),
            'creato_il' => self::iso($versione['creato_il']),
        ];
    }

    /**
     * La pagina senza la posizione che serviva al cursore (`__n`): non è un campo dell'API.
     *
     * @param  array<string, mixed>  $corpo
     * @return array<string, mixed>
     */
    private function senzaPosizioneAiBoard(array $corpo): array
    {
        $corpo['data'] = array_map(function (array $voce) {
            unset($voce['__n']);

            return $voce;
        }, $corpo['data']);

        return $corpo;
    }
}
