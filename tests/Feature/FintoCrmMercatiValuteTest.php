<?php

// #5281 (CRM Mercati M2): la valuta e il mercato di un acquisto, le rate e i pagamenti nella sua valuta, le fatture solo in euro. Qui ciò che un
// frontend vede dal suo lato; che le risposte e gli errori siano quelli del backoffice lo prova il suo FintoTest.

/**
 * Un contatto e una voce di catalogo da 6.000 EUR, con i gettoni dello studio.
 *
 * @return array{0: array<string, string>, 1: string, 2: string}
 */
function venditaDelFinto(): array
{
    [, $gettoni] = studioColCrm();
    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $gettoni['carla'])->json('data.id');
    $voce = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Percorso', 'prezzo' => ['importo' => 6000, 'valuta' => 'EUR']], $gettoni['anna'])->json('data.id');

    return [$gettoni, $persona, $voce];
}

/** @return array<string, mixed> il corpo di un acquisto da pagare, con i campi dati in più */
function acquistoDelFinto(string $persona, string $voce, array $campi = []): array
{
    return ['persona_id' => $persona, 'voce_id' => $voce, 'acquistato_il' => now()->format('Y-m-d'), 'metodo_pagamento' => 'da_pagare', ...$campi];
}

it('un acquisto in pesos col suo prezzo: valuta della riga, prezzo, pagato e rate in MXN (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();

    $creato = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => ['importo' => 100000, 'valuta' => 'MXN']]), $gettoni['anna']);
    $id = $creato->json('data.id');
    $rate = alFinto('GET', '/v1/crm/rate?acquisto_id='.$id, null, $gettoni['anna']);

    expect($creato->status())->toBe(201, $creato->body())
        ->and($creato->json('data.prezzo'))->toBe(['importo' => 100000, 'valuta' => 'MXN'])
        ->and($creato->json('data.pagato'))->toBe(['importo' => 0, 'valuta' => 'MXN'])
        ->and($rate->json('data.0.importo'))->toBe(['importo' => 100000, 'valuta' => 'MXN'])
        ->and($rate->json('data.0.residuo.valuta'))->toBe('MXN');
});

it('un acquisto in un\'altra valuta senza prezzo è 422 su #/valuta: i prezzi non si convertono (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();

    $risposta = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['valuta' => 'MXN']), $gettoni['anna']);

    expect($risposta->status())->toBe(422)
        ->and($risposta->json('errors.0.pointer'))->toBe('#/valuta')
        ->and($risposta->json('errors.0.regola'))->toBe('valore_non_ammesso');
});

it('una valuta che il CRM non vende, o un prezzo di un\'altra valuta della riga, è 422 (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();

    $ignota = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['valuta' => 'XXX', 'prezzo' => ['importo' => 10, 'valuta' => 'XXX']]), $gettoni['anna']);
    $diversa = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['valuta' => 'MXN', 'prezzo' => ['importo' => 10, 'valuta' => 'ARS']]), $gettoni['anna']);

    expect($ignota->status())->toBe(422)
        ->and($ignota->json('errors.0.pointer'))->toBe('#/valuta')
        ->and($diversa->status())->toBe(422)
        ->and($diversa->json('errors.0.pointer'))->toBe('#/prezzo/valuta');
});

it('il pagato di un acquisto in pesos è in pesos, e oltre il suo prezzo è 422 (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();
    $prezzo = ['importo' => 100000, 'valuta' => 'MXN'];

    $euro = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => $prezzo, 'metodo_pagamento' => 'bonifico', 'pagato' => ['importo' => 10, 'valuta' => 'EUR']]), $gettoni['anna']);
    $troppo = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => $prezzo, 'metodo_pagamento' => 'bonifico', 'pagato' => ['importo' => 100001, 'valuta' => 'MXN']]), $gettoni['anna']);
    $giusto = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => $prezzo, 'metodo_pagamento' => 'bonifico', 'pagato' => ['importo' => 100000, 'valuta' => 'MXN']]), $gettoni['anna']);

    expect($euro->status())->toBe(422)
        ->and($euro->json('errors.0.pointer'))->toBe('#/pagato/valuta')
        ->and($troppo->status())->toBe(422)
        ->and($troppo->json('errors.0.pointer'))->toBe('#/pagato/importo')
        ->and($giusto->status())->toBe(201, $giusto->body())
        ->and($giusto->json('data.pagato'))->toBe(['importo' => 100000, 'valuta' => 'MXN']);
});

it('il mercato di un acquisto: quello del corpo, poi quello del contatto, poi il predefinito (M2.1)', function () {
    [$gettoni, , $voce] = venditaDelFinto();
    $messico = alFinto('POST', '/v1/crm/mercati', ['codice' => 'mx', 'nome' => ['it' => 'Messico'], 'paesi' => ['MX'], 'valuta' => 'MXN'], $gettoni['bruno'])->json('data.id');
    $cile = alFinto('POST', '/v1/crm/mercati', ['codice' => 'cl', 'nome' => ['it' => 'Cile'], 'paesi' => ['CL'], 'valuta' => 'CLP'], $gettoni['bruno'])->json('data.id');
    $predefinito = alFinto('GET', '/v1/crm/mercati', null, $gettoni['bruno'])->json('data.0.id');
    $conMercato = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'mercato_id' => $messico], $gettoni['carla'])->json('data.id');
    $senza = alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco'], $gettoni['carla'])->json('data.id');

    $delContatto = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($conMercato, $voce), $gettoni['anna']);
    $delCorpo = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($conMercato, $voce, ['mercato_id' => $cile]), $gettoni['anna']);
    $dellaDefault = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($senza, $voce), $gettoni['anna']);
    $ignoto = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($senza, $voce, ['mercato_id' => '01zzzzzzzzzzzzzzzzzzzzzzzz']), $gettoni['anna']);

    expect($delContatto->json('data.mercato_id'))->toBe($messico)
        ->and($delCorpo->json('data.mercato_id'))->toBe($cile)
        ->and($dellaDefault->json('data.mercato_id'))->toBe($predefinito)
        ->and($ignoto->status())->toBe(422)
        ->and($ignoto->json('errors.0.pointer'))->toBe('#/mercato_id')
        ->and($ignoto->json('errors.0.regola'))->toBe('non_trovato');
});

it('il pagamento di una rata è nella valuta dell\'acquisto, e il riepilogo delle rate non somma le valute (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();
    $pesos = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => ['importo' => 100000, 'valuta' => 'MXN']]), $gettoni['anna'])->json('data.id');
    alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce), $gettoni['anna']);
    $rata = alFinto('GET', '/v1/crm/rate?acquisto_id='.$pesos, null, $gettoni['anna'])->json('data.0.id');

    $inEuro = alFinto('POST', "/v1/crm/rate/{$rata}/pagamenti", ['importo' => ['importo' => 500, 'valuta' => 'EUR'], 'metodo' => 'bonifico'], $gettoni['anna']);
    $inPesos = alFinto('POST', "/v1/crm/rate/{$rata}/pagamenti", ['importo' => ['importo' => 40000, 'valuta' => 'MXN'], 'metodo' => 'bonifico'], $gettoni['anna']);
    $riepilogo = alFinto('GET', '/v1/crm/rate/riepilogo', null, $gettoni['anna']);

    expect($inEuro->status())->toBe(422)
        ->and($inEuro->json('errors.0.pointer'))->toBe('#/importo/valuta')
        ->and($inPesos->status())->toBe(201, $inPesos->body())
        ->and($inPesos->json('data.importo'))->toBe(['importo' => 40000, 'valuta' => 'MXN'])
        ->and(alFinto('GET', "/v1/crm/rate/{$rata}", null, $gettoni['anna'])->json('data.residuo'))->toBe(['importo' => 60000, 'valuta' => 'MXN'])
        ->and($riepilogo->json('data.da_incassare'))->toBe(['importo' => 6000, 'valuta' => 'EUR'])
        ->and(array_column($riepilogo->json('data.per_valuta'), 'valuta'))->toBe(['EUR', 'MXN'])
        ->and($riepilogo->json('data.per_valuta.1.da_incassare'))->toBe(['importo' => 60000, 'valuta' => 'MXN']);
});

it('il riepilogo dei pagamenti non somma le valute: in testa quella del workspace, per_valuta una voce per valuta (M2.2)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();
    $pesos = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => ['importo' => 100000, 'valuta' => 'MXN']]), $gettoni['anna'])->json('data.id');
    $euro = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce), $gettoni['anna'])->json('data.id');
    $rataPesos = alFinto('GET', '/v1/crm/rate?acquisto_id='.$pesos, null, $gettoni['anna'])->json('data.0.id');
    $rataEuro = alFinto('GET', '/v1/crm/rate?acquisto_id='.$euro, null, $gettoni['anna'])->json('data.0.id');
    alFinto('POST', "/v1/crm/rate/{$rataPesos}/pagamenti", ['importo' => ['importo' => 40000, 'valuta' => 'MXN'], 'metodo' => 'bonifico'], $gettoni['anna']);
    alFinto('POST', "/v1/crm/rate/{$rataEuro}/pagamenti", ['importo' => ['importo' => 500, 'valuta' => 'EUR'], 'metodo' => 'bonifico'], $gettoni['anna']);

    $riepilogo = alFinto('GET', '/v1/crm/pagamenti/riepilogo', null, $gettoni['anna'])->json('data');

    expect($riepilogo['incassato'])->toBe(['importo' => 500, 'valuta' => 'EUR'])
        ->and($riepilogo['pagamenti'])->toBe(1)
        ->and($riepilogo['per_valuta'])->toBe([
            ['valuta' => 'EUR', 'incassato' => ['importo' => 500, 'valuta' => 'EUR'], 'pagamenti' => 1],
            ['valuta' => 'MXN', 'incassato' => ['importo' => 40000, 'valuta' => 'MXN'], 'pagamenti' => 1],
        ]);
});

it('la fattura di un acquisto in pesos è 409 fatturazione_non_disponibile, quella in euro no (M2.3)', function () {
    [$gettoni, $persona, $voce] = venditaDelFinto();
    $partenza = alFinto('POST', '/v1/crm/integrazioni/fatturazione/autorizzazione', ['programma' => 'fatture_in_cloud'], $gettoni['anna'])->json('data.stato');
    alFinto('POST', '/v1/crm/integrazioni/fatturazione/collegamento', ['programma' => 'fatture_in_cloud', 'codice' => 'c', 'stato' => $partenza], $gettoni['anna']);
    $pesos = alFinto('POST', '/v1/crm/acquisti', acquistoDelFinto($persona, $voce, ['prezzo' => ['importo' => 100000, 'valuta' => 'MXN']]), $gettoni['anna'])->json('data.id');
    $rata = alFinto('GET', '/v1/crm/rate?acquisto_id='.$pesos, null, $gettoni['anna'])->json('data.0.id');

    $fattura = alFinto('POST', '/v1/crm/fatture', ['rata_id' => $rata], $gettoni['anna']);

    expect($fattura->status())->toBe(409)
        ->and($fattura->json('codice'))->toBe('fatturazione_non_disponibile')
        ->and(alFinto('GET', "/v1/crm/rate/{$rata}", null, $gettoni['anna'])->json('data.fattura'))->toBeNull();
});
