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

// assistenti.attivazioni.modifica nel finto (#5880, zr-pm-ac 28/12): JSON Merge Patch su stato e slack, come AttivazioniController::modifica.
// Ordine del vero: il ruolo (403), l'agente del catalogo (404), il corpo (422), poi la sospensione dello staff (409); niente si scrive su un errore.

/** L'attivazione di un assistente com'è per l'elenca del finto. */
function attivazioneDi(string $gettone, string $agente): array
{
    return alFinto('GET', '/v1/assistenti/attivazioni?agente='.$agente, gettone: $gettone)->json('data.0');
}

it('accende un assistente: 200 con l\'attivazione, e l\'elenca la riporta uguale', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');

    $risposta = alFinto('PATCH', '/v1/assistenti/attivazioni/kai', ['stato' => 'attivo'], $anna);

    expect($risposta->status())->toBe(200)
        ->and($risposta->json('data'))->toBe([
            'agente' => 'kai',
            'stato' => 'attivo',
            'slack' => ['messaggi_diretti' => false, 'canali_permessi' => []],
            'chiave' => ['valida' => false, 'motivo' => 'nessuna_chiave'],
        ])
        ->and(attivazioneDi($anna, 'kai'))->toBe($risposta->json('data'))
        ->and(attivazioneDi($anna, 'zed')['stato'])->toBe('spento');
});

it('Merge Patch: ciò che manca resta com\'era, slack si fonde campo per campo e i canali si sostituiscono', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');
    alFinto('PATCH', '/v1/assistenti/attivazioni/ivy', ['stato' => 'attivo', 'slack' => ['messaggi_diretti' => true, 'canali_permessi' => ['C123', 'G456']]], $anna);

    $soloDm = alFinto('PATCH', '/v1/assistenti/attivazioni/ivy', ['slack' => ['messaggi_diretti' => false]], $anna);
    $canali = alFinto('PATCH', '/v1/assistenti/attivazioni/ivy', ['slack' => ['canali_permessi' => ['C999']]], $anna);

    expect($soloDm->json('data.stato'))->toBe('attivo')
        ->and($soloDm->json('data.slack'))->toBe(['messaggi_diretti' => false, 'canali_permessi' => ['C123', 'G456']])
        ->and($canali->json('data.slack'))->toBe(['messaggi_diretti' => false, 'canali_permessi' => ['C999']])
        ->and($canali->json('data.stato'))->toBe('attivo');
});

it('serve almeno un campo: corpo vuoto o {} è 422 dati_non_validi sul corpo intero', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');

    $vuoto = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', [], $anna);
    $senzaCampi = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['slack' => []], $anna);

    expect([$vuoto->status(), $vuoto->json('codice'), $vuoto->json('errors.0.pointer')])->toBe([422, 'dati_non_validi', '#']);
    // `slack: {}` non porta un campo: il vero lo lascia com'è, senza scrivere e senza errori (nessuna colonna cambia).
    expect($senzaCampi->status())->toBe(200)
        ->and(attivazioneDi($anna, 'zed')['stato'])->toBe('spento');
});

it('rifiuta senza salvare niente: stato fuori elenco, campo estraneo, canale che non è C… o G…, ripetuto, più di 50', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');
    $prima = attivazioneDi($anna, 'dex');

    $stato = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['stato' => 'acceso'], $anna);
    $estraneo = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['stato' => 'attivo', 'chiave' => ['valida' => true]], $anna);
    $minuscolo = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['stato' => 'attivo', 'slack' => ['canali_permessi' => ['c123']]], $anna);
    $ripetuto = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['slack' => ['canali_permessi' => ['C1', 'C1']]], $anna);
    $troppi = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['slack' => ['canali_permessi' => array_map(fn (int $n) => 'C'.$n, range(1, 51))]], $anna);
    $dm = alFinto('PATCH', '/v1/assistenti/attivazioni/dex', ['slack' => ['messaggi_diretti' => 'si']], $anna);

    expect([$stato->status(), $stato->json('errors.0.pointer')])->toBe([422, '#/stato'])
        ->and([$estraneo->status(), $estraneo->json('errors.0.pointer')])->toBe([422, '#/chiave'])
        ->and([$minuscolo->status(), $minuscolo->json('errors.0.pointer')])->toBe([422, '#/slack/canali_permessi/0'])
        ->and($ripetuto->status())->toBe(422)
        ->and($ripetuto->json('errors.0.pointer'))->toStartWith('#/slack/canali_permessi/')
        ->and([$troppi->status(), $troppi->json('errors.0.pointer')])->toBe([422, '#/slack/canali_permessi'])
        ->and([$dm->status(), $dm->json('errors.0.pointer')])->toBe([422, '#/slack/messaggi_diretti'])
        ->and(attivazioneDi($anna, 'dex'))->toBe($prima);
});

it('un agente fuori catalogo è 404 non_trovato, prima del corpo; membro e ospite sono 403 permesso_negato, prima dell\'agente', function () {
    [$gettone, $finto, $studio] = conAssistenti();
    $ospite = $finto->persona('olga@example.com', PASSWORD, nome: 'Olga');
    $finto->membro($studio, $ospite, 'ospite');

    $fuori = alFinto('PATCH', '/v1/assistenti/attivazioni/zorro', ['stato' => 'inesistente'], $gettone('anna@example.com'));
    $membro = alFinto('PATCH', '/v1/assistenti/attivazioni/zorro', ['stato' => 'attivo'], $gettone('carla@example.com'));
    $membroKai = alFinto('PATCH', '/v1/assistenti/attivazioni/kai', ['stato' => 'attivo'], $gettone('carla@example.com'));
    $ospiteKai = alFinto('PATCH', '/v1/assistenti/attivazioni/kai', ['stato' => 'attivo'], $gettone('olga@example.com'));

    expect([$fuori->status(), $fuori->json('codice')])->toBe([404, 'non_trovato'])
        ->and([$membro->status(), $membro->json('codice')])->toBe([403, 'permesso_negato'])
        ->and([$membroKai->status(), $membroKai->json('codice')])->toBe([403, 'permesso_negato'])
        ->and([$ospiteKai->status(), $ospiteKai->json('codice')])->toBe([403, 'permesso_negato'])
        ->and(attivazioneDi($gettone('anna@example.com'), 'kai')['stato'])->toBe('spento');
});

it('lo stesso stato non cambia niente; `sospeso` da workspace si toglie con `attivo` o `spento`', function () {
    [$gettone] = conAssistenti();
    $anna = $gettone('anna@example.com');

    $due = alFinto('PATCH', '/v1/assistenti/attivazioni/rio', ['stato' => 'spento'], $anna);
    $sospeso = alFinto('PATCH', '/v1/assistenti/attivazioni/rio', ['stato' => 'sospeso'], $anna);
    $ancora = alFinto('PATCH', '/v1/assistenti/attivazioni/rio', ['stato' => 'sospeso'], $anna);
    $acceso = alFinto('PATCH', '/v1/assistenti/attivazioni/rio', ['stato' => 'attivo'], $anna);

    expect($due->json('data.stato'))->toBe('spento')
        ->and($sospeso->json('data.stato'))->toBe('sospeso')
        ->and($ancora->json())->toBe($sospeso->json())
        ->and($acceso->json('data.stato'))->toBe('attivo');
});

it('sospeso dallo staff: attivo o spento è 409 sospeso_dallo_staff e non cambia niente, `sospeso` non cambia chi l\'ha messa, Slack si cambia lo stesso', function () {
    [$gettone, $finto, $studio] = conAssistenti();
    $anna = $gettone('anna@example.com');
    $finto->sospendiAssistenteDalloStaff($studio, 'zed');

    $spento = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'spento', 'slack' => ['messaggi_diretti' => true]], $anna);
    $dopoErrore = attivazioneDi($anna, 'zed');
    $attivo = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'attivo'], $anna);
    $sospeso = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'sospeso'], $anna);
    $slack = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['slack' => ['messaggi_diretti' => true, 'canali_permessi' => ['C1']]], $anna);
    $dopoSlack = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'attivo'], $anna);

    expect([$spento->status(), $spento->json('codice')])->toBe([409, 'sospeso_dallo_staff'])
        ->and([$attivo->status(), $attivo->json('codice')])->toBe([409, 'sospeso_dallo_staff'])
        ->and([$sospeso->status(), $sospeso->json('data.stato')])->toBe([200, 'sospeso'])
        ->and($slack->json('data.stato'))->toBe('sospeso')
        ->and($slack->json('data.slack'))->toBe(['messaggi_diretti' => true, 'canali_permessi' => ['C1']])
        // Il 409 non scrive niente (nemmeno lo Slack mandato insieme allo stato), e la sospensione resta dello staff anche dopo un `sospeso` del workspace.
        ->and($dopoErrore['slack']['messaggi_diretti'])->toBeFalse()
        ->and($dopoErrore['stato'])->toBe('sospeso')
        ->and($dopoSlack->status())->toBe(409);
});

it('l\'accesso senza workspace è 403 gettone_senza_workspace, senza gettone 401', function () {
    conAssistenti();
    $accesso = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $senzaWorkspace = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'attivo'], $accesso);
    $anonimo = alFinto('PATCH', '/v1/assistenti/attivazioni/zed', ['stato' => 'attivo']);

    expect([$senzaWorkspace->status(), $senzaWorkspace->json('codice')])->toBe([403, 'gettone_senza_workspace'])
        ->and($anonimo->status())->toBe(401);
});
