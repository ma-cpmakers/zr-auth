<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/**
 * I metodi dell'app `project` del backoffice finto (#4550): come il backoffice, vogliono l'app attiva nel workspace (conProject()).
 * L'ordine dei controlli è quello del vero: gettone, workspace, ruolo, app, corpo.
 */
trait Project
{
    /** Le scelte di un workspace che non ne ha mai fatte (App\Models\Project\Impostazioni::PARTENZA). */
    private const IMPOSTAZIONI_DI_PROJECT = [
        'primo_giorno' => 'lunedi',
        'tipo_di_partenza' => 'piano',
        'proponi_modelli' => true,
        'paese' => 'IT',
        'promemoria_di_partenza' => 1440,
        'giorni_attivita_ferma' => 5,
    ];

    /** @var array<string, array<string, mixed>> le scelte di Project cambiate, per workspace */
    private array $impostazioniDiProject = [];

    /**
     * @param  list<string>  $ruoli
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conAppProject(Request $richiesta, array $ruoli = []): array
    {
        $chi = $this->conWorkspace($richiesta, $ruoli);

        if (! $this->appAttiva($chi['workspace'], 'project')) {
            throw new Problema('app_non_attiva');
        }

        return $chi;
    }

    /** @return array{int, array<string, mixed>} */
    private function mostraImpostazioniDiProject(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta);

        return [200, ['data' => $this->impostazioniDiProject[$chi['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT]];
    }

    /**
     * @param  array<array-key, mixed>  $corpo
     * @param  list<string>  $ruoli
     * @return array{int, array<string, mixed>}
     */
    private function modificaImpostazioniDiProject(Request $richiesta, array $corpo, array $ruoli): array
    {
        $chi = $this->conAppProject($richiesta, $ruoli);
        // `modificaCrm` è il corpo di ogni PATCH del finto: serve almeno un campo.
        $campi = $this->modificaCrm($corpo, [
            'primo_giorno' => ['bail', 'filled', 'string', Rule::in(['lunedi', 'domenica'])],
            'tipo_di_partenza' => ['bail', 'filled', 'string', Rule::in(['piano', 'uni11648', 'pmp', 'prince2', 'scrum'])],
            'proponi_modelli' => ['filled', 'boolean:strict'],
            'paese' => ['bail', 'filled', 'string', Rule::in(['IT'])],
            'promemoria_di_partenza' => ['bail', 'nullable', 'integer:strict', Rule::in([0, 60, 1440])],
            'giorni_attivita_ferma' => ['bail', 'filled', 'integer:strict', Rule::in([3, 5, 7, 10])],
        ]);

        $scelte = [...($this->impostazioniDiProject[$chi['workspace']] ?? self::IMPOSTAZIONI_DI_PROJECT), ...$campi];
        $this->impostazioniDiProject[$chi['workspace']] = $scelte;

        return [200, ['data' => $scelte]];
    }
}
