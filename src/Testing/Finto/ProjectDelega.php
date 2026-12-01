<?php

namespace Zeiras\Auth\Testing\Finto;

use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\Rule;

/** La delega del project manager (#4583, zr-project R-19): `project.progetti.delega.modifica` e `delega` nel progetto. */
trait ProjectDelega
{
    /** @return array{int, array<string, mixed>} */
    private function modificaDelegaDiProject(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $progetto = $this->progettoDelWorkspace($chi['workspace'], $id);

        if ($progetto['tipo'] === 'scrum') {
            throw new Problema('non_trovato');
        }

        $voce = $this->voceProgetto($progetto, $chi);

        if (! $voce['posso_decidere'] && ! ($voce['accesso'] === 'gestisce' && ($voce['stato_piano'] === 'in_costruzione' || $voce['delega']['posso_registrare']))) {
            throw new Problema('permesso_negato');
        }

        $versione = $this->ifMatchDelPiano($richiesta);
        $conBudget = is_array($corpo['budget_cambiamenti'] ?? null) ? 'required' : 'sometimes';
        $regole = [
            'giorni' => ['bail', 'sometimes', 'required', 'integer:strict', 'min:0', 'max:10000'],
            'costi_percentuale' => ['bail', 'sometimes', 'required', 'numeric:strict', 'min:0', 'max:10000', 'decimal:0,2'],
            'autorita_utente_id' => ['bail', 'nullable', 'string', 'max:64', function (string $campo, mixed $utente, Closure $rifiuta) use ($chi) {
                if (($this->membri[$chi['workspace']][strtolower((string) $utente)] ?? 'ospite') === 'ospite') {
                    $this->rifiutaCrm($rifiuta, $campo, 'non_trovato', 'regole.nominato_utente');
                }
            }],
            'budget_cambiamenti' => ['bail', 'nullable', 'array:importo,valuta'],
            'budget_cambiamenti.importo' => ['bail', $conBudget, 'integer:strict', 'min:0', 'max:999999999999'],
            'budget_cambiamenti.valuta' => ['bail', $conBudget, 'string', Rule::in([$progetto['valuta']])],
        ];
        $campi = $this->modificaCrm($corpo, $progetto['tipo'] === 'prince2' ? $regole : array_intersect_key($regole, array_flip(['giorni', 'costi_percentuale'])));
        self::pretendiIlPiano($versione, $progetto);
        $dopo = $progetto;

        if (array_key_exists('giorni', $campi)) {
            $dopo['delega_giorni'] = $campi['giorni'];
        }

        if (array_key_exists('costi_percentuale', $campi)) {
            $dopo['delega_costi'] = (int) round($campi['costi_percentuale'] * 100);
        }

        if (array_key_exists('autorita_utente_id', $campi)) {
            $utente = $campi['autorita_utente_id'] === null ? null : strtolower($campi['autorita_utente_id']);

            if ($utente !== ($progetto['delega_autorita'] ?? null)) {
                $dopo['delega_autorita'] = $utente;
                $dopo['delega_nominativo'] = $utente === null ? null : $this->nominativoDellAutorita($progetto, $utente);
            }
        }

        if (array_key_exists('budget_cambiamenti', $campi)) {
            $dopo['delega_budget'] = $campi['budget_cambiamenti']['importo'] ?? null;
        }

        // Autorità e budget stanno nel pannello del gate: cambiati, la versione del piano cresce.
        if (($dopo['delega_autorita'] ?? null) !== ($progetto['delega_autorita'] ?? null) || ($dopo['delega_budget'] ?? null) !== ($progetto['delega_budget'] ?? null)) {
            $dopo['versione_piano']++;
        }

        if ($dopo != $progetto) {
            $dopo['aggiornato_il'] = now()->toImmutable()->startOfMillisecond();
            $this->salvaProgetto($dopo, $chi);
        }

        return [200, ['data' => $this->voceProgetto($dopo, $chi)['delega']]];
    }

    /** @param array<string, mixed> $progetto */
    private function nominativoDellAutorita(array $progetto, string $utente): string
    {
        foreach ($this->nominativiDiProject as $id => $nominativo) {
            if ($nominativo[0] === 'utente_id' && $nominativo[1] === $utente && $nominativo[2] === $progetto['id']) {
                return $id;
            }
        }

        $id = self::id();
        $this->nominativiDiProject[$id] = ['utente_id', $utente, $progetto['id'], $progetto['workspace'], 'delega', $progetto['id']];

        return $id;
    }

    /**
     * Lo schema `DelegaDelProgetto`: le chiavi ci sono sempre.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed>
     */
    private function voceDelega(array $progetto, string $accesso): array
    {
        $prince2 = $progetto['tipo'] === 'prince2';
        $vede = $prince2 && in_array($accesso, ['gestisce', 'sponsor'], true);
        $budget = $progetto['delega_budget'] ?? null;
        $usato = $this->usatoDallAutorita($progetto, $progetto['delega_autorita'] ?? null);
        $decisori = self::chiDecideAiGate($progetto);
        $conAccount = array_filter($decisori, fn (array $n) => $n['campo'] === 'utente_id' && isset($this->membri[$progetto['workspace']][$n['valore']]));
        $percento = $progetto['delega_costi'] ?? 500;

        return [
            'giorni' => $progetto['delega_giorni'] ?? 10,
            'costi_percentuale' => $percento % 100 === 0 ? intdiv($percento, 100) : $percento / 100,
            'posso_registrare' => $accesso === 'gestisce' && $decisori !== [] && $conAccount === [],
            'autorita_utente_id' => $prince2 ? ($progetto['delega_autorita'] ?? null) : null,
            'budget_cambiamenti' => $vede ? self::denaroDiProject($progetto, $budget) : null,
            'usato' => $vede ? self::denaroDiProject($progetto, $usato) : null,
            'resta' => $vede && $budget !== null ? self::denaroDiProject($progetto, $budget - $usato) : null,
        ];
    }

    /**
     * I limiti come li registra la cronologia: di una persona il solo id del nominativo.
     *
     * @param  array<string, mixed>  $progetto
     * @return array<string, mixed> per nome del dato
     */
    private static function delegaInCronologia(array $progetto): array
    {
        $percento = $progetto['delega_costi'] ?? 500;

        return [
            'delega_giorni' => $progetto['delega_giorni'] ?? 10,
            'delega_costi_percentuale' => $percento % 100 === 0 ? intdiv($percento, 100) : $percento / 100,
            'delega_autorita' => ($progetto['delega_nominativo'] ?? null) === null ? null : ['nominativo_id' => $progetto['delega_nominativo']],
            'delega_budget_cambiamenti' => self::denaroDiProject($progetto, $progetto['delega_budget'] ?? null),
        ];
    }
}
