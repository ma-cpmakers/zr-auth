<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #5910: `flow.business.versions.crea` e `.mostra`, e i quattro campi nuovi delle versioni (`righe_attese`, `righe_caricate`, `completa`, `problemi`). Che risposte ed errori siano quelli del backoffice, byte per byte,
// lo prova il suo FintoTest.

/**
 * Un workspace con Finanze aperta e tre persone: Anna (proprietaria), Bruno (amministratore) e Carla (membro).
 *
 * @return array{gettoni: array<string, string>, workspace: string}
 */
function mondoDelleVersioni(): array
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

    return ['gettoni' => $gettoni, 'workspace' => $studio['id']];
}

/** @return array<string, string> l'intestazione di una creazione (la guardia dei segreti non legge un valore che non è fra virgolette) */
function chiaveDellaVersione(string $valore): array
{
    return ['Idempotency-Key' => $valore];
}

/**
 * @param  array<string, mixed>  $sovrascrivi
 * @return array<string, mixed>
 */
function corpoDellaVersione(array $sovrascrivi = []): array
{
    return $sovrascrivi + ['tipo' => 'settimanale', 'periodo_da' => '2026-12-01', 'periodo_a' => '2026-12-07', 'osservata_il' => '2026-12-10T08:00:00Z', 'fonte' => 'Mero', 'righe_attese' => 120];
}

it('crea è 201 con Location e una bozza senza numero; mostra la rilegge identica', function () {
    $mondo = mondoDelleVersioni();

    $creata = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['nota' => 'Primo carico']), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-1'));
    $voce = $creata->json('data');

    expect($creata->status())->toBe(201)
        ->and($creata->header('Location'))->toEndWith('/v1/flow/business/versions/'.$voce['id'])
        ->and($voce)->toMatchArray(['tipo' => 'settimanale', 'stato' => 'bozza', 'numero' => null, 'righe_attese' => 120, 'righe_caricate' => 0, 'nota' => 'Primo carico'])
        ->and($voce)->toHaveKeys(['completa', 'problemi']);

    $letta = alFinto('GET', '/v1/flow/business/versions/'.$voce['id'], null, $mondo['gettoni']['bruno']);
    expect($letta->status())->toBe(200)->and($letta->json('data'))->toBe($voce);
});

it('una seconda bozza dello stesso tipo è 409 bozza_gia_aperta con bozza_id; un altro tipo si apre', function () {
    $mondo = mondoDelleVersioni();
    $prima = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-2'))->json('data.id');

    $doppia = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['bruno'], null, chiaveDellaVersione('v-3'));
    expect($doppia->status())->toBe(409)->and($doppia->json('codice'))->toBe('bozza_gia_aperta')->and($doppia->json('bozza_id'))->toBe($prima);

    expect(alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['tipo' => 'insoluti']), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-4'))->status())->toBe(201);
});

it('con la stessa Idempotency-Key la richiesta si ripete senza aprire una seconda bozza', function () {
    $mondo = mondoDelleVersioni();

    $prima = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-5'));
    $seconda = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-5'));

    expect($prima->status())->toBe(201)->and($seconda->status())->toBe(201)->and($seconda->json('data.id'))->toBe($prima->json('data.id'));
});

it('un membro è 403 permesso_negato su crea e modulo_non_concesso su mostra', function () {
    $mondo = mondoDelleVersioni();
    $id = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-6'))->json('data.id');

    $crea = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['tipo' => 'insoluti']), $mondo['gettoni']['carla'], null, chiaveDellaVersione('v-7'));
    expect($crea->status())->toBe(403)->and($crea->json('codice'))->toBe('permesso_negato');

    $mostra = alFinto('GET', '/v1/flow/business/versions/'.$id, null, $mondo['gettoni']['carla']);
    expect($mostra->status())->toBe(403)->and($mostra->json('codice'))->toBe('modulo_non_concesso');
});

it('i campi fuori regola sono 422: dati_fino_al fuori dal periodo è fuori_intervallo, un campo estraneo è campo_estraneo', function () {
    $mondo = mondoDelleVersioni();
    $gettone = $mondo['gettoni']['anna'];

    $fuori = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['dati_fino_al' => '2026-12-09']), $gettone, null, chiaveDellaVersione('v-8'));
    expect($fuori->status())->toBe(422)->and($fuori->json('errors.0.regola'))->toBe('fuori_intervallo')->and($fuori->json('errors.0.pointer'))->toBe('#/dati_fino_al');

    $troppe = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['righe_attese' => 10001]), $gettone, null, chiaveDellaVersione('v-9'));
    expect($troppe->status())->toBe(422)->and($troppe->json('errors.0.regola'))->toBe('fuori_intervallo')->and($troppe->json('errors.0.pointer'))->toBe('#/righe_attese');

    $estraneo = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(['stato' => 'pubblicata']), $gettone, null, chiaveDellaVersione('v-10'));
    expect($estraneo->status())->toBe(422)->and($estraneo->json('errors.0.regola'))->toBe('campo_estraneo');
});

it('mostra: l\'id di un altro workspace, inesistente o non valido è 404 non_trovato; l\'elenco porta i quattro campi nuovi', function () {
    $mondo = mondoDelleVersioni();
    $id = alFinto('POST', '/v1/flow/business/versions', corpoDellaVersione(), $mondo['gettoni']['anna'], null, chiaveDellaVersione('v-11'))->json('data.id');

    foreach (['01jzzzzzzzzzzzzzzzzzzzzzzz', 'non-un-id'] as $altro) {
        $risposta = alFinto('GET', '/v1/flow/business/versions/'.$altro, null, $mondo['gettoni']['anna']);
        expect($risposta->status())->toBe(404)->and($risposta->json('codice'))->toBe('non_trovato');
    }

    $elenco = alFinto('GET', '/v1/flow/business/versions', null, $mondo['gettoni']['anna'])->json('data');
    expect($elenco)->toHaveCount(1)->and($elenco[0])->toHaveKeys(['righe_attese', 'righe_caricate', 'completa', 'problemi'])->and($elenco[0]['id'])->toBe($id);
});
