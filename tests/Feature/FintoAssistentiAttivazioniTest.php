<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// assistenti.attivazioni.elenca nel finto (richiesta di zr-pm-70 del 06/12, per la sezione «Assistenti» della cornice di zr-core, #4797).
// Che le risposte e gli errori siano quelli del backoffice lo prova il suo FintoTest; qui ciò che un frontend vede: il catalogo intero
// nell'ordine del catalogo, ognuno `spento` e senza chiave finché nessuno lo accende, il filtro `agente`, il cursore e i ruoli.

/** Un workspace con Anna proprietaria e Carla membro: [gettone(email), finto, workspace]. */
function conAssistenti(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio', $anna);
    $carla = $finto->persona('carla@example.com', PASSWORD, nome: 'Carla');
    $finto->membro($studio, $carla, 'membro');

    return [fn (string $email) => alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto($email)['gettone']['gettone'])->json('data.gettone'), $finto, $studio];
}

it('elenca il catalogo nell\'ordine del catalogo, ogni assistente spento, senza canali e senza chiave', function () {
    [$gettone] = conAssistenti();

    $risposta = alFinto('GET', '/v1/assistenti/attivazioni', gettone: $gettone('anna@example.com'));

    expect($risposta->status())->toBe(200)
        ->and($risposta->json('successivo'))->toBeNull()
        ->and(array_column($risposta->json('data'), 'agente'))->toBe(['zed', 'kai', 'ivy', 'dex', 'rio'])
        ->and($risposta->json('data.0'))->toBe([
            'agente' => 'zed',
            'stato' => 'spento',
            'slack' => ['messaggi_diretti' => false, 'canali_permessi' => []],
            'chiave' => ['valida' => false, 'motivo' => 'nessuna_chiave'],
        ]);
});

it('lo leggono anche il membro, e una lettura non cambia niente', function () {
    [$gettone] = conAssistenti();
    $prima = alFinto('GET', '/v1/assistenti/attivazioni', gettone: $gettone('anna@example.com'))->json();

    $membro = alFinto('GET', '/v1/assistenti/attivazioni', gettone: $gettone('carla@example.com'));

    expect($membro->status())->toBe(200)->and($membro->json())->toBe($prima);
});

it('il filtro agente restringe a un assistente; un codice fuori dal catalogo è 422 sul parametro, non un elenco vuoto', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');

    $uno = alFinto('GET', '/v1/assistenti/attivazioni?agente=ivy', gettone: $anna);
    $fuori = alFinto('GET', '/v1/assistenti/attivazioni?agente=zorro', gettone: $anna);

    expect(array_column($uno->json('data'), 'agente'))->toBe(['ivy'])
        ->and($fuori->status())->toBe(422)
        ->and($fuori->json('codice'))->toBe('dati_non_validi')
        ->and($fuori->json('errors.0.parameter'))->toBe('agente');
});

it('il cursore porta alla pagina dopo, nell\'ordine del catalogo, e l\'ultima ha successivo null', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');

    $prima = alFinto('GET', '/v1/assistenti/attivazioni?limite=2', gettone: $anna);
    $dopo = alFinto('GET', '/v1/assistenti/attivazioni?limite=2&cursore='.urlencode($prima->json('successivo')), gettone: $anna);
    $ultima = alFinto('GET', '/v1/assistenti/attivazioni?limite=2&cursore='.urlencode($dopo->json('successivo')), gettone: $anna);

    expect(array_column($prima->json('data'), 'agente'))->toBe(['zed', 'kai'])
        ->and(array_column($dopo->json('data'), 'agente'))->toBe(['ivy', 'dex'])
        ->and(array_column($ultima->json('data'), 'agente'))->toBe(['rio'])
        ->and($ultima->json('successivo'))->toBeNull();
});

it('il gettone dell\'accesso è 403 gettone_senza_workspace e senza gettone è 401', function () {
    conAssistenti();
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $senzaWorkspace = alFinto('GET', '/v1/assistenti/attivazioni', gettone: $accesso);
    $anonimo = alFinto('GET', '/v1/assistenti/attivazioni');

    expect([$senzaWorkspace->status(), $senzaWorkspace->json('codice')])->toBe([403, 'gettone_senza_workspace'])
        ->and($anonimo->status())->toBe(401);
});

it('l\'ospite del workspace non lo legge: 403 permesso_negato', function () {
    [$gettone, $finto, $studio] = conAssistenti();
    $ospite = $finto->persona('olga@example.com', PASSWORD, nome: 'Olga');
    $finto->membro($studio, $ospite, 'ospite');

    $risposta = alFinto('GET', '/v1/assistenti/attivazioni', gettone: $gettone('olga@example.com'));

    expect([$risposta->status(), $risposta->json('codice')])->toBe([403, 'permesso_negato']);
});
