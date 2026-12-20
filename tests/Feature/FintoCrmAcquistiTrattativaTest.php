<?php

// #5302 (CRM vendita e trattativa): `crm.acquisti.crea` accetta `trattativa_id`. Se il compratore è il contatto della trattativa e il pagato copre il
// prezzo la trattativa aperta diventa vinta; negli altri casi lo stato non cambia e nasce un compito «Vendita da verificare». Qui ciò che un frontend vede
// dal suo lato; che le risposte e gli errori siano quelli del backoffice lo prova il suo FintoTest. Il finto non ha chiavi di servizio: con una
// persona un id che non si risolve è sempre 422, e `avvisi` non compare mai.

/**
 * Lo studio col CRM, una voce da 6.000 EUR, il compratore e una trattativa aperta del compratore.
 *
 * @return array{0: array<string, string>, 1: string, 2: string, 3: string}
 */
function venditaConTrattativaDelFinto(): array
{
    [, $gettoni] = studioColCrm();
    $persona = alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $gettoni['carla'])->json('data.id');
    $voce = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Percorso', 'prezzo' => ['importo' => 6000, 'valuta' => 'EUR']], $gettoni['anna'])->json('data.id');
    $pipeline = alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 10]]], $gettoni['bruno'])->json('data.id');
    $trattativa = alFinto('POST', '/v1/crm/trattative', ['titolo' => 'Fornitura', 'pipeline_id' => $pipeline, 'persona_id' => $persona], $gettoni['anna'])->json('data.id');

    return [$gettoni, $persona, $voce, $trattativa];
}

/** @return array<string, mixed> */
function venditaPagataDelFinto(string $persona, string $voce, array $campi = []): array
{
    return ['persona_id' => $persona, 'voce_id' => $voce, 'acquistato_il' => now()->format('Y-m-d'), 'metodo_pagamento' => 'carta', 'pagato' => ['importo' => 6000, 'valuta' => 'EUR'], ...$campi];
}

/** I compiti «Vendita da verificare» di una trattativa. @return list<array<string, mixed>> */
function daVerificareDelFinto(array $gettoni, string $trattativa): array
{
    $tutte = alFinto('GET', '/v1/crm/attivita', null, $gettoni['anna'])->json('data');

    return array_values(array_filter($tutte, fn (array $attivita) => $attivita['trattativa_id'] === $trattativa && $attivita['titolo'] === 'Vendita da verificare'));
}

it('un acquisto con trattativa_id rende il collegamento in creazione e in lettura, e senza lo rende null (T1)', function () {
    [$gettoni, $persona, $voce, $trattativa] = venditaConTrattativaDelFinto();

    $creato = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => $trattativa]), $gettoni['anna']);
    $letto = alFinto('GET', '/v1/crm/acquisti/'.$creato->json('data.id'), null, $gettoni['anna']);
    $senza = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce), $gettoni['anna']);
    $storto = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => ['x']]), $gettoni['anna']);

    expect($creato->status())->toBe(201, $creato->body())
        ->and($creato->json('data.trattativa_id'))->toBe($trattativa)
        ->and($creato->json())->not->toHaveKey('avvisi')
        ->and($creato->json('data'))->not->toHaveKey('trattativa_non_trovata')
        ->and($letto->json('data.trattativa_id'))->toBe($trattativa)
        ->and($letto->json('data'))->not->toHaveKey('trattativa_non_trovata')
        ->and($senza->json('data.trattativa_id'))->toBeNull()
        ->and($storto->status())->toBe(422)
        ->and($storto->json('errors.0.pointer'))->toBe('#/trattativa_id');
});

it('il contatto della trattativa paga per intero: la trattativa aperta è vinta; da pagare resta aperta, senza compito (T2)', function () {
    [$gettoni, $persona, $voce, $trattativa] = venditaConTrattativaDelFinto();

    $dapagare = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => $trattativa, 'metodo_pagamento' => 'da_pagare', 'pagato' => ['importo' => 0, 'valuta' => 'EUR']]), $gettoni['anna']);
    $dopoDaPagare = alFinto('GET', '/v1/crm/trattative/'.$trattativa, null, $gettoni['anna'])->json('data.stato');
    $pagata = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => $trattativa]), $gettoni['anna']);
    $dopoPagata = alFinto('GET', '/v1/crm/trattative/'.$trattativa, null, $gettoni['anna'])->json('data.stato');

    expect($dapagare->status())->toBe(201, $dapagare->body())->and($dopoDaPagare)->toBe('aperta')
        ->and($pagata->status())->toBe(201, $pagata->body())->and($dopoPagata)->toBe('vinta')
        ->and(daVerificareDelFinto($gettoni, $trattativa))->toBe([]);
});

it('un compratore diverso dal contatto: la vendita nasce, la trattativa resta aperta e nasce il compito da verificare (T3)', function () {
    [$gettoni, , $voce, $trattativa] = venditaConTrattativaDelFinto();
    $altra = alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco'], $gettoni['carla'])->json('data.id');

    $creato = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($altra, $voce, ['trattativa_id' => $trattativa]), $gettoni['anna']);
    $stato = alFinto('GET', '/v1/crm/trattative/'.$trattativa, null, $gettoni['anna'])->json('data.stato');
    $compiti = daVerificareDelFinto($gettoni, $trattativa);

    expect($creato->status())->toBe(201, $creato->body())
        ->and($creato->json('data.trattativa_id'))->toBe($trattativa)
        ->and($stato)->toBe('aperta')
        ->and($compiti)->toHaveCount(1)
        ->and($compiti[0]['tipo'])->toBe('compito')
        ->and($compiti[0]['persona_id'])->toBe($altra)
        ->and($compiti[0]['fatta'])->toBeFalse();
});

it('un id che non è di questo workspace è 422 sul campo e non nasce nessun acquisto; in modifica trattativa_id è vietato (T4, T5)', function () {
    [$gettoni, $persona, $voce, $trattativa] = venditaConTrattativaDelFinto();

    $ignota = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => strtolower('01JZZZZZZZZZZZZZZZZZZZZZZZ')]), $gettoni['anna']);
    $elenco = alFinto('GET', '/v1/crm/acquisti', null, $gettoni['anna'])->json('data');
    $creato = alFinto('POST', '/v1/crm/acquisti', venditaPagataDelFinto($persona, $voce, ['trattativa_id' => $trattativa, 'metodo_pagamento' => 'da_pagare', 'pagato' => ['importo' => 0, 'valuta' => 'EUR']]), $gettoni['anna']);
    $modificato = alFinto('PATCH', '/v1/crm/acquisti/'.$creato->json('data.id'), ['trattativa_id' => null], $gettoni['anna'], null, ['If-Match' => $creato->header('ETag')]);

    expect($ignota->status())->toBe(422)
        ->and($ignota->json('errors.0.pointer'))->toBe('#/trattativa_id')
        ->and($ignota->json('errors.0.regola'))->toBe('non_trovato')
        ->and($elenco)->toBe([])
        ->and($modificato->status())->toBe(422)
        ->and($modificato->json('errors.0.regola'))->toBe('campo_vietato');
});
