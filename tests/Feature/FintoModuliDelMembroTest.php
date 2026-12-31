<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// Accesso per persona ai moduli (Luciano 29/12, zr-pm-ac 30/12): `moduli` in io.mostra e il 403 modulo_non_concesso di Amministrazione (`business`). Che le risposte
// e l'errore siano quelli del backoffice, byte per byte, lo prova il suo FintoTest.

/**
 * Un workspace con Finanze aperta e tre persone: Anna (proprietaria), Bruno (amministratore) e Carla (membro).
 *
 * @return array<string, string> i gettoni, per nome
 */
function gettoniDeiModuli(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio', $anna);
    $finto->membro($studio, $finto->persona('bruno@example.com', PASSWORD, 'Bruno'), 'amministratore');
    $finto->membro($studio, $finto->persona('carla@example.com', PASSWORD, 'Carla'), 'membro');
    $finto->conFinanze($studio);

    $gettoni = [];

    foreach (['anna', 'bruno', 'carla'] as $nome) {
        $gettoni[$nome] = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto("{$nome}@example.com")['gettone']['gettone'])->json('data.gettone');
    }

    return $gettoni;
}

it('io.mostra dà i moduli: tutti a proprietario e amministratori, senza `business` a un membro, null col gettone dell\'accesso', function () {
    $gettoni = gettoniDeiModuli();

    foreach (['anna', 'bruno'] as $nome) {
        $moduli = alFinto('GET', '/v1/io', null, $gettoni[$nome])->json('data.moduli');
        expect($moduli)->toContain('business', 'crm', 'flow')->and($moduli)->toBe(collect($moduli)->sort()->values()->all());
    }

    $membro = alFinto('GET', '/v1/io', null, $gettoni['carla'])->json('data.moduli');
    expect($membro)->toContain('crm', 'flow')->and($membro)->not->toContain('business');

    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];
    expect(alFinto('GET', '/v1/io', null, $accesso)->json('data'))->toHaveKey('moduli', null);
});

it('flow.business.versions.elenca è 403 modulo_non_concesso a un membro, e si apre a proprietario e amministratori', function () {
    $gettoni = gettoniDeiModuli();

    $rifiuto = alFinto('GET', '/v1/flow/business/versions', null, $gettoni['carla']);
    expect($rifiuto->status())->toBe(403)->and($rifiuto->json('codice'))->toBe('modulo_non_concesso');

    foreach (['anna', 'bruno'] as $nome) {
        expect(alFinto('GET', '/v1/flow/business/versions', null, $gettoni[$nome])->status())->toBe(200);
    }
});
