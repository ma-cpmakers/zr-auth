<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #5266: in un progetto `prince2` il gate di ogni fase del piano di partenza si chiama «limite di fase»; negli altri tipi resta «Gate N». Che i nomi siano
// quelli del backoffice lo prova il FintoTest del backoffice (lang/{lingua}/project.php, `scheletro.limite`).

/** @return array<string, string> l'intestazione di una creazione (la guardia dei segreti non legge un valore che non è fra virgolette) */
function chiaveDellaNascita(string $valore): array
{
    return ['Idempotency-Key' => $valore];
}

/** @return list<string> i nomi dei gate (genere milestone) di un progetto appena nato del tipo dato */
function gateDelPianoDiPartenza(string $tipo): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD, 'Anna Bianchi');
    $studio = $finto->workspace('Studio', $anna);
    $finto->conProject($studio);
    $area = $finto->cartella($studio, 'Interni');
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone'])->json('data.gettone');
    $progetto = alFinto('POST', '/v1/project/progetti', ['nome' => 'Nuovo sito', 'tipo' => $tipo, 'area_id' => $area['id']], $gettone, intestazioni: chiaveDellaNascita("nascita-{$tipo}"))->json('data.id');
    $righe = alFinto('GET', "/v1/project/progetti/{$progetto}/righe", null, $gettone)->json('data');

    return array_values(array_map(fn (array $riga) => $riga['nome'], array_filter($righe, fn (array $riga) => $riga['genere'] === 'milestone')));
}

it('chiama limite di fase il gate di un progetto prince2', function () {
    expect(gateDelPianoDiPartenza('prince2'))->toBe([
        'Limite di fase 1 · avvio approvato', 'Limite di fase 2 · piano approvato', 'Limite di fase 3 · esecuzione conclusa', 'Limite di fase 4 · chiusura approvata',
    ]);
});

it('lascia Gate N agli altri tipi', function () {
    expect(gateDelPianoDiPartenza('pmp')[0])->toBe('Gate 1 · avvio approvato');
});
