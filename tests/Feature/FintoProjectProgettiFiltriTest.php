<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #4807 (zr-project): `project.progetti.elenca` con `stato=attivi` e `con_attivita`, e la regola dei progetti attivi che il Riepilogo
// usa per le sue attività. Che finto e backoffice diano le stesse risposte lo prova il FintoTest del backoffice.

/** @return array<string, string> l'intestazione di una creazione (la guardia dei segreti non legge un valore che non è fra virgolette) */
function chiaveDeiFiltri(string $valore): array
{
    return ['Idempotency-Key' => $valore];
}

/**
 * Un workspace con Project e un progetto `uni11648` di Anna appena nato, quindi in Bozza.
 *
 * @return array{string, string}
 */
function conUnProgettoInBozzaPerIFiltri(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD, 'Anna Bianchi');
    $studio = $finto->workspace('Studio', $anna);
    $finto->conProject($studio);
    $area = $finto->cartella($studio, 'Interni');
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone'])->json('data.gettone');
    $progetto = alFinto('POST', '/v1/project/progetti', ['nome' => 'Nuovo sito', 'tipo' => 'uni11648', 'area_id' => $area['id']], $gettone, intestazioni: chiaveDeiFiltri('progetto-in-bozza'))->json('data.id');

    return [$progetto, $gettone];
}

it('un progetto in Bozza non è attivo: stato=attivi e con_attivita non lo mostrano, stato=bozza sì', function () {
    [$progetto, $gettone] = conUnProgettoInBozzaPerIFiltri();
    $ids = fn (string $query) => array_column(alFinto('GET', '/v1/project/progetti?'.$query, null, $gettone)->json('data'), 'id');

    expect($ids('stato=bozza'))->toBe([$progetto])
        ->and($ids('stato=attivi'))->toBe([])
        ->and($ids('con_attivita=mie'))->toBe([])
        ->and($ids('stato=bozza&con_attivita=mie'))->toBe([])
        ->and(alFinto('GET', '/v1/project/riepilogo', null, $gettone)->json('data.progetti_attivi'))->toBe(0);
});

it('un valore che non conosce è 422 su quel parametro', function () {
    [, $gettone] = conUnProgettoInBozzaPerIFiltri();

    foreach (['stato=tutti' => 'stato', 'con_attivita=tutte' => 'con_attivita'] as $query => $campo) {
        $r = alFinto('GET', '/v1/project/progetti?'.$query, null, $gettone);

        expect([$r->status(), $r->json('errors.0.parameter')])->toBe([422, $campo]);
    }
});

// #5223: `project.progetti.ricerca.crea` ammette `stato: "attivi"` come l'elenco; un valore che non conosce resta 422 su `#/stato`.
it('la ricerca ammette stato=attivi e dà lo stesso insieme dell\'elenco', function () {
    [$progetto, $gettone] = conUnProgettoInBozzaPerIFiltri();
    $cerca = fn (array $corpo) => alFinto('POST', '/v1/project/progetti/ricerca', $corpo, $gettone);

    $attivi = $cerca(['q' => 'sito', 'stato' => 'attivi']);
    $bozza = $cerca(['q' => 'sito', 'stato' => 'bozza']);
    $sconosciuto = $cerca(['q' => 'sito', 'stato' => 'tutti']);

    expect($attivi->status())->toBe(200)
        ->and(array_column($attivi->json('data'), 'id'))->toBe([])
        ->and(array_column($bozza->json('data'), 'id'))->toBe([$progetto])
        ->and([$sconosciuto->status(), $sconosciuto->json('errors.0.pointer')])->toBe([422, '#/stato']);
});

it('ogni riga porta attivita_nel_filtro, null senza con_attivita (#5222)', function () {
    [$progetto, $gettone] = conUnProgettoInBozzaPerIFiltri();
    $riga = alFinto('GET', '/v1/project/progetti?stato=bozza', null, $gettone)->json('data.0');
    $ricerca = alFinto('POST', '/v1/project/progetti/ricerca', ['q' => 'sito'], $gettone)->json('data.0');

    expect($riga['id'])->toBe($progetto)->and($riga)->toHaveKey('attivita_nel_filtro')->and($riga['attivita_nel_filtro'])->toBeNull()
        ->and($ricerca)->toHaveKey('attivita_nel_filtro')->and($ricerca['attivita_nel_filtro'])->toBeNull();
});
