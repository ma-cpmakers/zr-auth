<?php

// #4812: crm.preventivi.ricerca.crea nel finto. Qui ciò che un frontend vede dal suo lato; che risposte ed errori siano quelli del backoffice lo prova il suo FintoTest.

/** @return array{string, array<string, string>} i gettoni dello studio e il preventivo di Anna Bianchi */
function ricercaDiPreventiviNelFinto(): array
{
    [, $gettoni] = studioColCrm();
    $anna = alFinto('POST', '/v1/crm/persone', ['nome' => 'Anna', 'cognome' => 'Bianchi'], $gettoni['carla'])->json('data.id');
    $luca = alFinto('POST', '/v1/crm/persone', ['nome' => 'Luca', 'cognome' => 'Verdi'], $gettoni['carla'])->json('data.id');
    $riga = [['descrizione' => 'Consulenza', 'quantita' => 1, 'prezzo_unitario' => ['importo' => 10000, 'valuta' => 'EUR']]];

    foreach ([$anna, $luca] as $persona) {
        expect(alFinto('POST', '/v1/crm/preventivi', ['persona_id' => $persona, 'righe' => $riga], $gettoni['carla'])->status())->toBe(201);
    }

    return [$anna, $gettoni];
}

it('cerca per cognome senza maiuscole e per numero, con il termine nel corpo: 200, la pagina dell\'elenco e il totale', function () {
    [$anna, $gettoni] = ricercaDiPreventiviNelFinto();

    $per_nome = alFinto('POST', '/v1/crm/preventivi/ricerca', ['q' => 'BIANCHI', 'totale' => true], $gettoni['carla']);
    $per_numero = alFinto('POST', '/v1/crm/preventivi/ricerca', ['q' => 'P-'.date('Y'), 'totale' => true], $gettoni['carla']);
    $nessuno = alFinto('POST', '/v1/crm/preventivi/ricerca', ['q' => 'bianchi verdi'], $gettoni['carla']);
    $tutti = alFinto('POST', '/v1/crm/preventivi/ricerca', [], $gettoni['carla']);

    expect($per_nome->status())->toBe(200, $per_nome->body())
        ->and($per_nome->header('Location'))->toBeEmpty()
        ->and(array_column($per_nome->json('data'), 'persona_id'))->toBe([$anna])
        ->and($per_nome->json('totale'))->toBe(1)
        ->and($per_numero->json('totale'))->toBe(2)
        ->and($nessuno->json('data'))->toBe([])
        ->and(count($tutti->json('data')))->toBe(2);
});

it('un campo estraneo, uno stato ripetuto e un cursore di un altro metodo sono 422 sul loro pointer; il corpo vuoto di PHP passa', function () {
    [, $gettoni] = ricercaDiPreventiviNelFinto();
    $carla = $gettoni['carla'];

    $estraneo = alFinto('POST', '/v1/crm/preventivi/ricerca', ['titolo' => 'x'], $carla);
    $ripetuto = alFinto('POST', '/v1/crm/preventivi/ricerca', ['stato' => ['bozza', 'bozza']], $carla);
    $cursore = alFinto('POST', '/v1/crm/preventivi/ricerca', ['cursore' => 'non-mio'], $carla);
    $lungo = alFinto('POST', '/v1/crm/preventivi/ricerca', ['q' => str_repeat('a', 101)], $carla);

    expect($estraneo->status())->toBe(422)->and($estraneo->json('codice'))->toBe('dati_non_validi')
        ->and($ripetuto->status())->toBe(422)->and($ripetuto->json('errors.0.pointer'))->toBe('#/stato/1')
        ->and($cursore->status())->toBe(422)->and($cursore->json('errors.0.pointer'))->toBe('#/cursore')
        ->and($lungo->status())->toBe(422)->and($lungo->json('errors.0.pointer'))->toBe('#/q');
});
