<?php

// Estensioni del CRM, voce A (#4687): ciò che un frontend vede dal finto del catalogo. Che le risposte e gli errori siano quelli del backoffice
// lo prova il suo FintoTest.

it('ogni voce porta tipo_scheda null e campi {}, e crm.catalogo.tipi-scheda.elenca risponde data [] ai tre ruoli (A5)', function () {
    [, $gettoni] = studioColCrm();

    $voce = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Corso'], $gettoni['anna']);
    $tipi = alFinto('GET', '/v1/crm/catalogo/tipi-scheda', null, $gettoni['carla']);

    expect($voce->status())->toBe(201)
        ->and($voce->json('data.tipo_scheda'))->toBeNull()
        ->and($voce->json('data.campi'))->toBe([])
        ->and($voce->body())->toContain('"campi":{}')
        ->and($tipi->status())->toBe(200)
        ->and($tipi->json())->toBe(['data' => [], 'successivo' => null]);
});

it('un tipo di scheda in creazione è 422 non_trovato, e in modifica 422 campo_vietato (A5)', function () {
    [, $gettoni] = studioColCrm();
    $id = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'Corso'], $gettoni['anna'])->json('data.id');

    $nuova = alFinto('POST', '/v1/crm/catalogo', ['tipo' => 'servizio', 'nome' => 'X', 'tipo_scheda' => 'formazione.corso'], $gettoni['anna']);
    $modifica = alFinto('PATCH', "/v1/crm/catalogo/{$id}", ['tipo_scheda' => null], $gettoni['anna']);

    expect($nuova->status())->toBe(422)->and($nuova->json('errors.0.pointer'))->toBe('#/tipo_scheda')->and($nuova->json('errors.0.regola'))->toBe('non_trovato')
        ->and($modifica->status())->toBe(422)->and($modifica->json('errors.0.pointer'))->toBe('#/tipo_scheda')->and($modifica->json('errors.0.regola'))->toBe('campo_vietato');
});
