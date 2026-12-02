<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Zeiras\Auth\Api;
use Zeiras\Auth\Sessione;
use Zeiras\Auth\Testing\BackofficeFinto;
use Zeiras\Auth\Testing\Finto\RichiestaSconosciuta;

// T2 (#1170, Z5): il backoffice finto del nucleo — entrare, uscire, il gettone di un workspace.

const CREDENZIALI_IT = ['Credenziali non valide', "L'email o la password non sono giuste."];

// T2.1

it('accessi.crea apre un accesso col suo gettone di 12 ore, senza workspace, e la persona con la sua lingua (T2.1)', function () {
    $finto = BackofficeFinto::attiva();
    $this->freezeTime();
    $ana = $finto->persona('Ana@Example.com', PASSWORD, nome: 'Ana', lingua: 'es');

    $risposta = alFinto('POST', '/v1/accessi', ['email' => '  ana@example.COM ', 'password' => PASSWORD], lingua: 'it');

    expect($risposta->status())->toBe(201)
        ->and($risposta->header('Content-Type'))->toBe('application/json')
        ->and($risposta->header('Link'))->toBe(linkDi('accessi.crea'));
    $accesso = $risposta->json('data');
    expect(array_keys($risposta->json()))->toBe(['data'])
        ->and(array_keys($accesso))->toBe(['id', 'creato_il', 'gettone'])
        ->and($accesso['id'])->toMatch('/^[0-9a-hjkmnp-tv-z]{26}$/')
        ->and($accesso['creato_il'])->toBe(iso(now()))
        ->and(array_keys($accesso['gettone']))->toBe(['gettone', 'scade_il', 'utente', 'workspace', 'ruolo'])
        ->and($accesso['gettone']['gettone'])->toMatch('/^zr_[A-Za-z0-9]{48}$/')
        ->and($accesso['gettone']['scade_il'])->toBe(iso(now()->addHours(12)))
        ->and($accesso['gettone']['workspace'])->toBeNull()
        ->and($accesso['gettone']['ruolo'])->toBeNull()
        // La persona come la dà persona(), con la sua lingua: non quella di Accept-Language.
        ->and($accesso['gettone']['utente'])->toBe($ana)
        ->and($ana)->toMatchArray(['nome' => 'Ana', 'email' => 'ana@example.com', 'lingua' => 'es', 'fuso_orario' => 'Europe/Rome'])
        ->and(array_keys($ana))->toBe(['id', 'nome', 'email', 'email_verificata_il', 'lingua', 'fuso_orario', 'formato_data', 'inizio_settimana', 'tema', 'cognome', 'mansione', 'telefono', 'foto_aggiornata_il'])
        ->and($ana['email_verificata_il'])->toBe(iso(now()));
});

it('il gettone di accessi.crea apre le chiamate dopo, e col gettone gli errori sono nella lingua della persona (T2.1)', function () {
    $finto = BackofficeFinto::attiva();
    $ana = $finto->persona('ana@example.com', PASSWORD, lingua: 'es');
    $studio = $finto->workspace('Estudio Ana', $ana);
    $gettone = entraNelFinto('ana@example.com')['gettone']['gettone'];

    expect(alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $gettone)->status())->toBe(201);

    $nonTrovato = alFinto('DELETE', '/v1/accessi/01k6r2v8x4c7n3m9p5q1s6t2w8', gettone: $gettone, lingua: 'it');
    expect($nonTrovato->status())->toBe(404)
        ->and($nonTrovato->json())->toBe(problemaAtteso('non_trovato', 404, 'Recurso no encontrado',
            'El recurso indicado en la ruta no existe o no se puede ver con el token.'));
});

it('il flusso di un frontend: Api::senzaGettone() e Sessione::apri(), Api::persona() e Sessione::entra() (T2.1, T2.4)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);

    Sessione::apri(Api::senzaGettone()->post('/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD])['data']);
    Sessione::entra(Api::persona()->post('/v1/gettoni', ['workspace_id' => $studio['id']])['data']);

    expect(Sessione::utente())->toBe($anna)
        ->and(Sessione::workspace())->toBe($studio)
        ->and(Sessione::ruolo())->toBe('proprietario')
        ->and(Sessione::aperta())->toBeTrue();
});

// T2.2

it('una password sbagliata, un\'email sconosciuta e una non verificata sono lo stesso 422 credenziali_non_valide (T2.2)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD, nome: 'Bruno', verificata: false);

    $risposte = [
        alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD_SBAGLIATA]),
        alFinto('POST', '/v1/accessi', ['email' => 'nessuno@example.com', 'password' => PASSWORD]),
        alFinto('POST', '/v1/accessi', ['email' => 'bruno@example.com', 'password' => PASSWORD]),
    ];

    foreach ($risposte as $risposta) {
        expect($risposta->status())->toBe(422)
            ->and($risposta->header('Content-Type'))->toBe('application/problem+json')
            ->and($risposta->header('Link'))->toBe(linkDi('accessi.crea'))
            ->and($risposta->json())->toBe(problemaAtteso('credenziali_non_valide', 422, ...CREDENZIALI_IT))
            ->and($risposta->body())->toBe($risposte[0]->body())
            ->and($risposta->headers())->toBe($risposte[0]->headers());
    }
});

it('title e detail sono nella lingua di Accept-Language, coi testi del backoffice (T2.2)', function (?string $lingua, string $titolo, string $dettaglio) {
    BackofficeFinto::attiva();

    $risposta = alFinto('POST', '/v1/accessi', ['email' => 'nessuno@example.com', 'password' => PASSWORD], lingua: $lingua);

    expect($risposta->json())->toBe(problemaAtteso('credenziali_non_valide', 422, $titolo, $dettaglio));
})->with([
    'senza Accept-Language: italiano' => [null, ...CREDENZIALI_IT],
    'it' => ['it-IT,it;q=0.9', ...CREDENZIALI_IT],
    'en' => ['en-GB', 'Invalid credentials', 'The email or the password is not correct.'],
    'es' => ['de;q=0.9, es', 'Credenciales no válidas', 'El correo electrónico o la contraseña no son correctos.'],
    'nessuna delle tre: inglese' => ['de, fr', 'Invalid credentials', 'The email or the password is not correct.'],
]);

it('il sesto tentativo in un minuto per la stessa email è 429 anche con la password giusta, coi secondi di Retry-After nel detail (T2.2)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $this->freezeTime();

    foreach (range(1, 5) as $tentativo) {
        expect(alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD_SBAGLIATA])->status())->toBe(422);
    }

    $frenata = alFinto('POST', '/v1/accessi', ['email' => ' ANNA@example.com', 'password' => PASSWORD]);
    expect($frenata->status())->toBe(429)
        ->and($frenata->header('Retry-After'))->toBe('60')
        ->and($frenata->header('Link'))->toBe(linkDi('accessi.crea'))
        ->and($frenata->json())->toBe(problemaAtteso('troppe_richieste', 429, 'Troppe richieste',
            'Troppe richieste in poco tempo: riprova fra 60 secondi.'))
        // Il freno è dell'email: le altre entrano.
        ->and(alFinto('POST', '/v1/accessi', ['email' => 'bruno@example.com', 'password' => PASSWORD])->status())->toBe(201);

    $this->travel(59)->seconds();
    $inglese = alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD], lingua: 'en');
    expect($inglese->status())->toBe(429)
        ->and($inglese->header('Retry-After'))->toBe('1')
        ->and($inglese->json('detail'))->toBe('Too many requests in a short time: try again in 1 second.');

    $this->travel(1)->seconds();
    expect(alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD])->status())->toBe(201);
});

it('un accesso riuscito azzera il conto dei tentativi (T2.2)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $this->freezeTime();
    $sbagliato = fn () => alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD_SBAGLIATA])->status();

    foreach (range(1, 4) as $tentativo) {
        expect($sbagliato())->toBe(422);
    }
    entraNelFinto('anna@example.com');

    foreach (range(1, 5) as $tentativo) {
        expect($sbagliato())->toBe(422);
    }
    expect($sbagliato())->toBe(429);
});

it('un\'email non valida o una password assente sono 422 dati_non_validi, col pointer e il testo del backoffice (T2.2)', function () {
    BackofficeFinto::attiva();

    $risposta = alFinto('POST', '/v1/accessi', ['email' => 'non è una email', 'password' => ''], lingua: 'en');

    expect($risposta->status())->toBe(422)
        ->and($risposta->json())->toBe(problemaAtteso('dati_non_validi', 422, 'Invalid data',
            'Some values are not valid: you find them in errors, with what is wrong and where they are.', ['errors' => [
                ['detail' => 'The email field must be a valid email address.', 'regola' => 'formato', 'pointer' => '#/email'],
                ['detail' => 'The password field is required.', 'regola' => 'obbligatorio', 'pointer' => '#/password'],
            ]]));
});

// T2.3

it('accessi.elimina chiude l\'accesso: 204, e da lì ogni suo gettone, anche quello del workspace, è 401 gettone_non_valido (T2.3)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $accesso = entraNelFinto('anna@example.com');
    $gettone = $accesso['gettone']['gettone'];
    $delWorkspace = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $gettone)->json('data.gettone');

    $uscita = alFinto('DELETE', "/v1/accessi/{$accesso['id']}", gettone: $delWorkspace);

    expect($uscita->status())->toBe(204)
        ->and($uscita->body())->toBe('')
        ->and($uscita->header('Link'))->toBe(linkDi('accessi.elimina'));

    foreach ([$gettone, $delWorkspace] as $chiuso) {
        $rifiutato = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $chiuso, lingua: 'en');
        expect($rifiutato->status())->toBe(401)
            ->and($rifiutato->header('WWW-Authenticate'))->toBe('Bearer realm="zeiras", error="invalid_token"')
            ->and($rifiutato->json())->toBe(problemaAtteso('gettone_non_valido', 401, 'Invalid token', 'The token of the request is not valid.'))
            ->and(alFinto('DELETE', "/v1/accessi/{$accesso['id']}", gettone: $chiuso)->status())->toBe(401);
    }
});

it('accessi.corrente.elimina chiude l\'accesso del gettone senza id: 204 con il Link, ogni suo gettone è 401, un altro accesso resta (#1383)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $accesso = entraNelFinto('anna@example.com');
    $gettone = $accesso['gettone']['gettone'];
    $delWorkspace = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $gettone)->json('data.gettone');
    $altro = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $uscita = alFinto('DELETE', '/v1/accessi/corrente', gettone: $delWorkspace);

    expect($uscita->status())->toBe(204)
        ->and($uscita->body())->toBe('')
        ->and($uscita->header('Link'))->toBe(linkDi('accessi.corrente.elimina'));

    foreach ([$gettone, $delWorkspace] as $chiuso) {
        $rifiutato = alFinto('DELETE', '/v1/accessi/corrente', gettone: $chiuso);
        expect($rifiutato->status())->toBe(401)
            ->and($rifiutato->json('codice'))->toBe('gettone_non_valido');
    }

    expect(alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $altro)->status())->toBe(201)
        ->and(alFinto('DELETE', '/v1/accessi/corrente')->status())->toBe(401);
});

it('accessi.altri.elimina chiude ogni altro accesso della persona e tiene quello del gettone: 204 con il Link, gli altri gettoni sono 401, 204 anche senza altri accessi (#1957)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $corrente = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $delWorkspace = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $corrente)->json('data.gettone');
    $secondo = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $terzo = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $diBruno = entraNelFinto('bruno@example.com')['gettone']['gettone'];

    $uscita = alFinto('DELETE', '/v1/accessi/altri', gettone: $delWorkspace);

    expect($uscita->status())->toBe(204)
        ->and($uscita->body())->toBe('')
        ->and($uscita->header('Link'))->toBe(linkDi('accessi.altri.elimina'));

    foreach ([$secondo, $terzo] as $chiuso) {
        $rifiutato = alFinto('DELETE', '/v1/accessi/altri', gettone: $chiuso);
        expect($rifiutato->status())->toBe(401)
            ->and($rifiutato->json('codice'))->toBe('gettone_non_valido');
    }

    expect(alFinto('DELETE', '/v1/accessi/altri', gettone: $corrente)->status())->toBe(204)
        ->and(alFinto('DELETE', '/v1/accessi/altri', gettone: $delWorkspace)->status())->toBe(204)
        ->and(alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $corrente)->status())->toBe(201)
        ->and(alFinto('DELETE', '/v1/accessi/altri', gettone: $diBruno)->status())->toBe(204)
        ->and(alFinto('DELETE', '/v1/accessi/altri')->status())->toBe(401);
});

it('accessi.conferma.crea: 200 con confermato_fino a dieci minuti, 422 su #/password con la password sbagliata, 429 oltre cinque errori anche con quella giusta (#1958)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $altro = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $giusta = alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);

    expect($giusta->status())->toBe(200)
        ->and($giusta->header('Link'))->toBe(linkDi('accessi.conferma.crea'))
        ->and($giusta->json('data.confermato_fino'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/')
        ->and(CarbonImmutable::parse($giusta->json('data.confermato_fino'))->diffInSeconds(now(), true))->toBeGreaterThan(598)->toBeLessThan(601);

    $sbagliata = alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD_SBAGLIATA], $altro);
    expect($sbagliata->status())->toBe(422)
        ->and($sbagliata->json('codice'))->toBe('dati_non_validi')
        ->and($sbagliata->json('errors.0.pointer'))->toBe('#/password')
        ->and($sbagliata->json('errors.0.regola'))->toBe('valore_non_ammesso')
        ->and(alFinto('POST', '/v1/accessi/conferma', [], $altro)->json('errors.0.regola'))->toBe('obbligatorio')
        ->and(alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD])->status())->toBe(401);

    foreach (range(1, 3) as $_) {
        alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD_SBAGLIATA], $altro);
    }

    expect(alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD_SBAGLIATA], $altro)->status())->toBe(422);

    $fermato = alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $altro);
    expect($fermato->status())->toBe(429)->and($fermato->json('codice'))->toBe('troppe_richieste');
});

it('accessi.elenca dà gli accessi aperti della persona, dal più recente, con provider e corrente: 200 col Link, a pagine, e un accesso chiuso o scaduto non c\'è (#1956)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $primo = entraNelFinto('anna@example.com');
    $secondo = entraNelFinto('anna@example.com');
    $delWorkspace = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $secondo['gettone']['gettone'])->json('data.gettone');
    entraNelFinto('bruno@example.com');

    $elenco = alFinto('GET', '/v1/accessi', gettone: $delWorkspace);

    expect($elenco->status())->toBe(200)
        ->and($elenco->header('Link'))->toBe(linkDi('accessi.elenca'))
        ->and(array_keys($elenco->json()))->toBe(['data', 'successivo'])
        ->and($elenco->json('successivo'))->toBeNull()
        ->and(array_column($elenco->json('data'), 'id'))->toBe([$secondo['id'], $primo['id']])
        ->and(array_keys($elenco->json('data.0')))->toBe(['id', 'creato_il', 'provider', 'corrente', 'dispositivo', 'luogo', 'ultimo_uso_il'])
        ->and(array_column($elenco->json('data'), 'provider'))->toBe(['password', 'password'])
        ->and(array_column($elenco->json('data'), 'corrente'))->toBe([true, false])
        ->and($elenco->json('data.1.creato_il'))->toBe($primo['creato_il']);

    $prima = alFinto('GET', '/v1/accessi?limite=1', gettone: $delWorkspace);
    $seconda = alFinto('GET', '/v1/accessi?limite=1&cursore='.urlencode((string) $prima->json('successivo')), gettone: $delWorkspace);
    expect(array_column($prima->json('data'), 'id'))->toBe([$secondo['id']])
        ->and($prima->json('successivo'))->toBeString()
        ->and(array_column($seconda->json('data'), 'id'))->toBe([$primo['id']])
        ->and($seconda->json('successivo'))->toBeNull()
        ->and(alFinto('GET', '/v1/accessi?limite=0', gettone: $delWorkspace)->json('codice'))->toBe('dati_non_validi')
        ->and(alFinto('GET', '/v1/accessi?cursore=inventato', gettone: $delWorkspace)->status())->toBe(422);

    alFinto('DELETE', "/v1/accessi/{$primo['id']}", gettone: $delWorkspace);
    expect(array_column(alFinto('GET', '/v1/accessi', gettone: $delWorkspace)->json('data'), 'id'))->toBe([$secondo['id']])
        ->and(alFinto('GET', '/v1/accessi', gettone: $primo['gettone']['gettone'])->json('codice'))->toBe('gettone_non_valido')
        ->and(alFinto('GET', '/v1/accessi')->json('codice'))->toBe('gettone_assente');
});

it('accessi.elenca dà il provider con cui è nato l\'accesso, e non dà un accesso scaduto, vecchio di 12 ore (#1956)', function () {
    [$finto, $stato] = fintoConPartenza('google');
    $finto->persona('anna@example.com', PASSWORD);
    $finto->identitaDelProvider('google', 'codice-anna', 'anna@example.com');
    $dalProvider = arrivo('google', 'codice-anna', $stato)->json('data');
    $conPassword = entraNelFinto('anna@example.com');

    $elenco = alFinto('GET', '/v1/accessi', gettone: $conPassword['gettone']['gettone']);
    expect(array_column($elenco->json('data'), 'provider', 'id'))->toBe([$conPassword['id'] => 'password', $dalProvider['id'] => 'google']);

    $this->travel(11)->hours();
    $recente = entraNelFinto('anna@example.com');
    $this->travel(2)->hours();

    expect(array_column(alFinto('GET', '/v1/accessi', gettone: $recente['gettone']['gettone'])->json('data'), 'id'))->toBe([$recente['id']])
        ->and(alFinto('GET', '/v1/accessi', gettone: $conPassword['gettone']['gettone'])->json('codice'))->toBe('gettone_non_valido');
});

it('io.email.cambio.crea vuole la conferma recente, poi risponde 202 uguale per un indirizzo libero e per uno già usato o proprio; il codice parte solo al libero (#1960)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $senza = alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);
    expect($senza->status())->toBe(403)->and($senza->json('codice'))->toBe('conferma_richiesta');

    expect(alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone)->status())->toBe(200);
    $libera = alFinto('POST', '/v1/io/email/cambio', ['email' => '  Nuova@Example.com '], $gettone);
    $this->travel(61)->seconds();
    $usata = alFinto('POST', '/v1/io/email/cambio', ['email' => 'bruno@example.com'], $gettone);
    $this->travel(61)->seconds();
    $propria = alFinto('POST', '/v1/io/email/cambio', ['email' => 'ANNA@example.com'], $gettone);

    expect([$libera->status(), $usata->status(), $propria->status()])->toBe([202, 202, 202])
        ->and($libera->header('Link'))->toBe(linkDi('io.email.cambio.crea'))
        ->and(array_keys($libera->json('data')))->toBe(['scade_il', 'nuovo_codice_dal'])
        ->and(array_keys($usata->json('data')))->toBe(['scade_il', 'nuovo_codice_dal'])
        ->and($finto->ultimoCodice('nuova@example.com'))->toMatch('/^\d{6}$/')
        ->and($finto->ultimoCodice('bruno@example.com'))->toBeNull();
});

it('io.esportazioni.*: conferma, una sola richiesta aperta, al più 3 in 24 ore, stato che segue la preparazione e archivio che si scarica una volta (#1959)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $gettoneBruno = entraNelFinto('bruno@example.com')['gettone']['gettone'];

    $senza = alFinto('POST', '/v1/io/esportazioni', [], $gettone);
    expect($senza->status())->toBe(403)->and($senza->json('codice'))->toBe('conferma_richiesta');

    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    $prima = alFinto('POST', '/v1/io/esportazioni', [], $gettone);
    $seconda = alFinto('POST', '/v1/io/esportazioni', [], $gettone);
    $id = $prima->json('data.id');

    expect($prima->status())->toBe(202)
        ->and($prima->header('Link'))->toBe(linkDi('io.esportazioni.crea'))
        ->and(array_keys($prima->json('data')))->toBe(['id', 'stato', 'creata_il', 'scade_il'])
        ->and($prima->json('data.stato'))->toBe('in_preparazione')
        ->and($prima->json('data.scade_il'))->toBeNull()
        ->and($seconda->json('data.id'))->toBe($id)
        ->and(alFinto('GET', "/v1/io/esportazioni/{$id}", gettone: $gettone)->json('data.stato'))->toBe('in_preparazione')
        ->and(alFinto('GET', "/v1/io/esportazioni/{$id}/archivio", gettone: $gettone)->status())->toBe(404);

    $finto->preparaLeEsportazioni('anna@example.com');
    $this->travel(601)->seconds();
    $senzaConferma = alFinto('GET', "/v1/io/esportazioni/{$id}/archivio", gettone: $gettone);
    expect($senzaConferma->status())->toBe(403)->and($senzaConferma->json('codice'))->toBe('conferma_richiesta');
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettoneBruno);
    $pronta = alFinto('GET', "/v1/io/esportazioni/{$id}", gettone: $gettone);

    expect($pronta->json('data.stato'))->toBe('pronta')
        ->and($pronta->json('data.scade_il'))->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/')
        ->and(alFinto('GET', "/v1/io/esportazioni/{$id}", gettone: $gettoneBruno)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/io/esportazioni/{$id}/archivio", gettone: $gettoneBruno)->status())->toBe(404);

    $zip = alFinto('GET', "/v1/io/esportazioni/{$id}/archivio", gettone: $gettone);
    $ancora = alFinto('GET', "/v1/io/esportazioni/{$id}/archivio", gettone: $gettone);
    $mai = alFinto('GET', '/v1/io/esportazioni/01k6r2t5b9d3f7h1k5m9n3q7r1/archivio', gettone: $gettone);

    expect($zip->status())->toBe(200)
        ->and($zip->header('Content-Type'))->toBe('application/zip')
        ->and(substr($zip->body(), 0, 2))->toBe('PK')
        ->and($ancora->status())->toBe(404)
        ->and($ancora->json('codice'))->toBe($mai->json('codice'))->toBe('non_trovato')
        ->and(alFinto('GET', "/v1/io/esportazioni/{$id}", gettone: $gettone)->json('data.stato'))->toBe('scaduta');
});

it('io.esportazioni.crea: la quarta richiesta in 24 ore è 429 con Retry-After, e passa a 24 ore dalla prima; una fallita si legge fallita (#1959)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);

    foreach ([1, 2, 3] as $n) {
        $id = alFinto('POST', '/v1/io/esportazioni', [], $gettone)->json('data.id');
        $n === 3 ? $finto->fallisciLeEsportazioni('anna@example.com') : $finto->preparaLeEsportazioni('anna@example.com');
        $this->travel(60)->seconds();
    }

    $quarta = alFinto('POST', '/v1/io/esportazioni', [], $gettone);

    expect(alFinto('GET', "/v1/io/esportazioni/{$id}", gettone: $gettone)->json('data.stato'))->toBe('fallita')
        ->and($quarta->status())->toBe(429)
        ->and($quarta->json('codice'))->toBe('troppe_richieste')
        ->and((int) $quarta->header('Retry-After'))->toBe(86400 - 180);

    $this->travel(86400)->seconds();
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);

    expect(alFinto('POST', '/v1/io/esportazioni', [], $gettone)->status())->toBe(202);
});

it('io.email.cambio.crea frena per persona: il secondo in un minuto è 429, anche per un indirizzo già usato (#1960)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);

    expect(alFinto('POST', '/v1/io/email/cambio', ['email' => 'bruno@example.com'], $gettone)->status())->toBe(202);
    $frenata = alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);

    expect($frenata->status())->toBe(429)->and($frenata->json('codice'))->toBe('troppe_richieste')->and($frenata->header('Retry-After'))->not->toBeNull();
});

it('io.email.cambio.crea: una richiesta verso un indirizzo già usato sostituisce comunque quella di prima, e il suo codice non vale più (#1960, nessun oracolo)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    alFinto('POST', '/v1/io/email/cambio', ['email' => 'prima@example.com'], $gettone);
    $codice = $finto->ultimoCodice('prima@example.com');
    $this->travel(61)->seconds();

    alFinto('POST', '/v1/io/email/cambio', ['email' => 'bruno@example.com'], $gettone);

    expect(alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $codice], $gettone)->status())->toBe(422)
        ->and(alFinto('GET', '/v1/io', gettone: $gettone)->json('data.utente.email'))->toBe('anna@example.com');
});

it('io.email.cambio.verifica.crea: dopo dieci codici sbagliati in un giorno nemmeno quello giusto vale (#1960)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);

    foreach (range(1, 2) as $_) {
        alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);
        $codice = $finto->ultimoCodice('nuova@example.com');
        $sbagliato = $codice === '000000' ? '000001' : '000000';
        foreach (range(1, 5) as $__) {
            alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $sbagliato], $gettone);
        }
        $this->travel(61)->seconds();
        alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    }
    alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);

    expect(alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $finto->ultimoCodice('nuova@example.com')], $gettone)->status())->toBe(422);
});

it('io.email.cambio.verifica.crea col codice giusto cambia l\'email e risponde con io; sbagliato, scaduto o mai chiesto è lo stesso 422 su #/codice; gli altri accessi restano (#1960)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $altro = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $nessuna = alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => '123456'], $gettone);
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);
    $codice = $finto->ultimoCodice('nuova@example.com');
    $sbagliato = alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $codice === '000000' ? '000001' : '000000'], $gettone);
    $giusto = alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $codice], $gettone);
    $riusato = alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $codice], $gettone);

    foreach ([$nessuna, $sbagliato, $riusato] as $rifiutato) {
        expect($rifiutato->status())->toBe(422)
            ->and($rifiutato->json('codice'))->toBe('dati_non_validi')
            ->and($rifiutato->json('errors.0.pointer'))->toBe('#/codice')
            ->and($rifiutato->json('errors.0.regola'))->toBe('valore_non_ammesso');
    }
    expect($giusto->status())->toBe(200)
        ->and($giusto->header('Link'))->toBe(linkDi('io.email.cambio.verifica.crea'))
        ->and($giusto->json('data.utente.email'))->toBe('nuova@example.com')
        ->and(alFinto('GET', '/v1/io', gettone: $altro)->json('data.utente.email'))->toBe('nuova@example.com')
        ->and(alFinto('POST', '/v1/accessi', ['email' => 'anna@example.com', 'password' => PASSWORD])->status())->toBe(422)
        ->and(alFinto('POST', '/v1/accessi', ['email' => 'nuova@example.com', 'password' => PASSWORD])->status())->toBe(201);
});

it('io.email.cambio.verifica.crea: dopo cinque errori nemmeno il codice giusto vale, e un codice scade in dieci minuti (#1960)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $gettone);
    alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);
    $codice = $finto->ultimoCodice('nuova@example.com');
    $sbagliato = $codice === '000000' ? '000001' : '000000';

    foreach (range(1, 5) as $_) {
        alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $sbagliato], $gettone);
    }
    expect(alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $codice], $gettone)->status())->toBe(422);

    $this->travel(61)->seconds();
    alFinto('POST', '/v1/io/email/cambio', ['email' => 'nuova@example.com'], $gettone);
    $nuovo = $finto->ultimoCodice('nuova@example.com');
    $this->travel(11)->minutes();

    expect(alFinto('POST', '/v1/io/email/cambio/verifica', ['codice' => $nuovo], $gettone)->status())->toBe(422);
});

it('si esce da un accesso con il gettone di un altro accesso della stessa persona, che resta aperto (T2.3)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $telefono = entraNelFinto('anna@example.com');
    $computer = entraNelFinto('anna@example.com');

    expect(alFinto('DELETE', "/v1/accessi/{$telefono['id']}", gettone: $computer['gettone']['gettone'])->status())->toBe(204)
        ->and(alFinto('DELETE', "/v1/accessi/{$telefono['id']}", gettone: $telefono['gettone']['gettone'])->status())->toBe(401)
        // Già chiuso: non si trova più.
        ->and(alFinto('DELETE', "/v1/accessi/{$telefono['id']}", gettone: $computer['gettone']['gettone'])->status())->toBe(404)
        ->and(alFinto('DELETE', "/v1/accessi/{$computer['id']}", gettone: $computer['gettone']['gettone'])->status())->toBe(204);
});

it('l\'accesso di un\'altra persona è 404 non_trovato, come uno che non esiste, e resta aperto (T2.3)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $finto->persona('bruno@example.com', PASSWORD, nome: 'Bruno');
    $anna = entraNelFinto('anna@example.com');
    $bruno = entraNelFinto('bruno@example.com');

    $altrui = alFinto('DELETE', "/v1/accessi/{$bruno['id']}", gettone: $anna['gettone']['gettone']);
    $inesistente = alFinto('DELETE', '/v1/accessi/01k6r2v8x4c7n3m9p5q1s6t2w8', gettone: $anna['gettone']['gettone']);

    expect($altrui->status())->toBe(404)
        ->and($altrui->header('Content-Type'))->toBe('application/problem+json')
        ->and($altrui->json())->toBe(problemaAtteso('non_trovato', 404, 'Risorsa non trovata',
            'La risorsa indicata nel percorso non esiste o non si può vedere col gettone.'))
        ->and($inesistente->body())->toBe($altrui->body())
        ->and(alFinto('DELETE', "/v1/accessi/{$bruno['id']}", gettone: $bruno['gettone']['gettone'])->status())->toBe(204);
});

// T2.4

it('workspace.esportazioni.*: ruoli, conferma, una sola in preparazione (409), al più 3 in 24 ore, stato che segue la preparazione e ZIP che si scarica una volta (#2015)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $bruno = $finto->persona('bruno@example.com', PASSWORD, nome: 'Bruno');
    $carla = $finto->persona('carla@example.com', PASSWORD, nome: 'Carla');
    $studio = $finto->workspace('Studio Anna', $anna);
    $altro = $finto->workspace('Altro studio', $bruno);
    $finto->membro($studio, $bruno, 'amministratore');
    $finto->membro($studio, $carla, 'membro');
    $gettone = function (string $email, array $workspace): string {
        $solo = entraNelFinto($email)['gettone']['gettone'];
        alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $solo);

        return alFinto('POST', '/v1/gettoni', ['workspace_id' => $workspace['id']], $solo)->json('data.gettone');
    };
    $gettoneAnna = $gettone('anna@example.com', $studio);
    $gettoneBruno = $gettone('bruno@example.com', $studio);
    $gettoneCarla = $gettone('carla@example.com', $studio);
    $gettoneBrunoAltro = $gettone('bruno@example.com', $altro);
    $soloAnna = entraNelFinto('anna@example.com')['gettone']['gettone'];

    expect(alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneCarla)->json('codice'))->toBe('permesso_negato')
        ->and(alFinto('POST', '/v1/workspace/esportazioni', [], $soloAnna)->json('codice'))->toBe('gettone_senza_workspace');

    $prima = alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneAnna);
    $seconda = alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneBruno);
    $id = $prima->json('data.id');

    expect($prima->status())->toBe(202)
        ->and($prima->header('Link'))->toBe(linkDi('workspace.esportazioni.crea'))
        ->and(array_keys($prima->json('data')))->toBe(['id', 'stato', 'creata_il', 'scade_il', 'dimensione', 'errore', 'limite'])
        ->and($prima->json('data.stato'))->toBe('in_preparazione')
        ->and($seconda->status())->toBe(409)->and($seconda->json('codice'))->toBe('esportazione_in_corso')->and($seconda->json('limite'))->toBeNull()
        ->and(alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettoneBruno)->json('data.stato'))->toBe('in_preparazione')
        ->and(alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettoneBrunoAltro)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettoneCarla)->json('codice'))->toBe('permesso_negato')
        ->and(alFinto('POST', "/v1/workspace/esportazioni/{$id}/scaricamento", gettone: $gettoneAnna)->status())->toBe(404);

    $finto->preparaLeEsportazioniDelWorkspace($studio['id']);
    $this->travel(601)->seconds();
    $senza = alFinto('POST', "/v1/workspace/esportazioni/{$id}/scaricamento", gettone: $gettoneBruno);
    expect($senza->status())->toBe(403)->and($senza->json('codice'))->toBe('conferma_richiesta');
    $solo = entraNelFinto('bruno@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $solo);
    $gettoneBruno = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $solo)->json('data.gettone');
    $pronta = alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettoneBruno);

    expect($pronta->json('data.stato'))->toBe('pronta')
        ->and($pronta->json('data.scade_il'))->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/')
        ->and($pronta->json('data.dimensione'))->toBe(22)->and($pronta->json('data.errore'))->toBeNull()->and($pronta->json('data.limite'))->toBeNull();

    $zip = alFinto('POST', "/v1/workspace/esportazioni/{$id}/scaricamento", gettone: $gettoneBruno);
    $ancora = alFinto('POST', "/v1/workspace/esportazioni/{$id}/scaricamento", gettone: $gettoneBruno);

    expect($zip->status())->toBe(200)
        ->and($zip->header('Content-Type'))->toBe('application/zip')
        ->and($zip->header('Content-Disposition'))->toBe('attachment; filename=zeiras-workspace-dati.zip')
        ->and($ancora->status())->toBe(404)
        ->and(alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettoneBruno)->json('data.stato'))->toBe('scaduta');

    // Una fallita non conta nel tetto di 3 in 24 ore: con la prima e altre due non fallite il tetto è pieno, e la quarta ha Retry-After.
    $conferma = fn () => alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $solo);
    $conferma();
    $fallita = alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneBruno)->json('data.id');
    $finto->fallisciLeEsportazioniDelWorkspace($studio['id']);

    alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneBruno);
    $finto->preparaLeEsportazioniDelWorkspace($studio['id']);
    $terza = alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneBruno);
    $finto->preparaLeEsportazioniDelWorkspace($studio['id']);
    $quarta = alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneBruno);

    expect(alFinto('GET', "/v1/workspace/esportazioni/{$fallita}", gettone: $gettoneBruno)->json('data.stato'))->toBe('fallita')
        ->and($terza->status())->toBe(202)
        ->and($quarta->status())->toBe(429)->and($quarta->json('codice'))->toBe('troppe_richieste')->and((int) $quarta->header('Retry-After'))->toBeGreaterThan(0);
});

it('gettoni.crea dà il gettone di un workspace della persona, col suo ruolo, che scade con l\'accesso (T2.4)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $bruno = $finto->persona('bruno@example.com', PASSWORD, nome: 'Bruno');
    $studio = $finto->workspace('Studio Anna', $anna);
    $finto->membro($studio, $bruno, 'membro');
    $this->freezeTime();
    $accesso = entraNelFinto('bruno@example.com');
    $this->travel(2)->hours();

    $risposta = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $accesso['gettone']['gettone']);

    expect($risposta->status())->toBe(201)
        ->and($risposta->header('Content-Type'))->toBe('application/json')
        ->and($risposta->header('Link'))->toBe(linkDi('gettoni.crea'))
        ->and(array_keys($risposta->json()))->toBe(['data'])
        ->and(array_keys($risposta->json('data')))->toBe(['gettone', 'scade_il', 'utente', 'workspace', 'ruolo'])
        ->and($risposta->json('data.gettone'))->toMatch('/^zr_[A-Za-z0-9]{48}$/')
        ->and($risposta->json('data.gettone'))->not->toBe($accesso['gettone']['gettone'])
        ->and($risposta->json('data.scade_il'))->toBe($accesso['gettone']['scade_il'])
        ->and($risposta->json('data.utente'))->toBe($bruno)
        ->and($risposta->json('data.workspace'))->toBe(['id' => $studio['id'], 'nome' => 'Studio Anna', 'slug' => $studio['slug'], 'azienda_id' => $studio['azienda_id'], 'settore' => null, 'lingua_contenuti' => null])
        ->and($risposta->json('data.ruolo'))->toBe('membro')
        ->and($studio['slug'])->toMatch('/^studio-anna-[a-z0-9]{6}$/');

    // Il gettone del workspace vale fino alla fine delle 12 ore dell'accesso, non oltre.
    $delWorkspace = $risposta->json('data.gettone');
    $this->travel(10 * 3600 - 1)->seconds();
    expect(alFinto('POST', '/v1/gettoni', [], $delWorkspace)->status())->toBe(403);
    $this->travel(1)->seconds();
    expect(alFinto('POST', '/v1/gettoni', [], $delWorkspace)->status())->toBe(401);
});

it('gettoni.crea col gettone di un workspace è 403 gettone_con_workspace, prima di guardare il corpo (T2.4)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD, lingua: 'en');
    $studio = $finto->workspace('Studio Anna', $anna);
    $delWorkspace = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone'])
        ->json('data.gettone');

    $risposta = alFinto('POST', '/v1/gettoni', ['workspace_id' => 42], $delWorkspace);

    expect($risposta->status())->toBe(403)
        ->and($risposta->header('Link'))->toBe(linkDi('gettoni.crea'))
        ->and($risposta->json())->toBe(problemaAtteso('gettone_con_workspace', 403, 'Token with workspace',
            'This method wants the token of the access, without workspace, and the token is of a workspace: repeat the request with the token of the access.'));
});

it('un workspace di cui la persona non è membro, o che non esiste, è lo stesso 422 su #/workspace_id (T2.4)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $carla = $finto->persona('carla@example.com', PASSWORD, nome: 'Carla');
    $finto->workspace('Studio Anna', $anna);
    $altrui = $finto->workspace('Studio Carla', $carla);
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];

    $nonSuo = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altrui['id']], $gettone);
    $inesistente = alFinto('POST', '/v1/gettoni', ['workspace_id' => '01k6r3a7c2e6g0j4m8p2s6v0x4'], $gettone);

    expect($nonSuo->status())->toBe(422)
        ->and($nonSuo->header('Link'))->toBe(linkDi('gettoni.crea'))
        ->and($nonSuo->json())->toBe(problemaAtteso('dati_non_validi', 422, 'Dati non validi',
            'Alcuni valori non vanno bene: li trovi in errors, con cosa non va e dove stanno.', ['errors' => [[
                'detail' => "Non sei membro di un workspace con questo id: l'id lo dà io.workspace.crea, alla nascita del workspace.",
                'regola' => 'non_trovato',
                'pointer' => '#/workspace_id',
            ]]]))
        ->and($inesistente->body())->toBe($nonSuo->body())
        ->and(alFinto('POST', '/v1/gettoni', [], $gettone)->json('errors'))
        ->toBe([['detail' => 'Il campo workspace è obbligatorio.', 'regola' => 'obbligatorio', 'pointer' => '#/workspace_id']]);
});

it('gettoni.crea senza gettone è 401 gettone_assente, con un gettone inventato 401 gettone_non_valido (T2.4)', function (?string $gettone, string $codice, string $titolo, string $dettaglio, string $sfida) {
    BackofficeFinto::attiva();

    $risposta = alFinto('POST', '/v1/gettoni', ['workspace_id' => '01k6r3a7c2e6g0j4m8p2s6v0x4'], $gettone, lingua: 'es');

    expect($risposta->status())->toBe(401)
        ->and($risposta->header('Content-Type'))->toBe('application/problem+json')
        ->and($risposta->header('WWW-Authenticate'))->toBe($sfida)
        ->and($risposta->header('Link'))->toBe(linkDi('gettoni.crea'))
        ->and($risposta->json())->toBe(problemaAtteso($codice, 401, $titolo, $dettaglio));
})->with([
    'senza gettone' => [null, 'gettone_assente', 'Falta el token',
        'La solicitud no lleva un token: envíalo en la cabecera Authorization, como Bearer.', 'Bearer realm="zeiras"'],
    'gettone inventato' => [GETTONE_ACCESSO, 'gettone_non_valido', 'Token no válido', 'El token de la solicitud no es válido.',
        'Bearer realm="zeiras", error="invalid_token"'],
    'non è un gettone di Zeiras' => ['abc', 'gettone_non_valido', 'Token no válido', 'El token de la solicitud no es válido.',
        'Bearer realm="zeiras", error="invalid_token"'],
]);

// Il finto e gli altri.

it('una richiesta di /v1 che il finto non conosce lancia; una che non è del backoffice resta agli altri', function () {
    BackofficeFinto::attiva();

    expect(fn () => alFinto('GET', '/v1/sconosciuto'))->toThrow(RichiestaSconosciuta::class, 'GET /v1/sconosciuto')
        ->and(fn () => alFinto('PUT', '/v1/accessi'))->toThrow(RichiestaSconosciuta::class, 'PUT /v1/accessi')
        ->and(fn () => Http::get('https://altrove.example/v1/accessi'))->toThrow(StrayRequestException::class);
});

it('persona() rifiuta un\'email che il finto ha già e una lingua che Zeiras non parla; membro() un ruolo che non c\'è', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);

    expect(fn () => $finto->persona(' Anna@Example.com', 'altra'))->toThrow(LogicException::class, 'anna@example.com')
        ->and(fn () => $finto->persona('bruno@example.com', PASSWORD, lingua: 'de'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $finto->membro($studio, $anna, 'visitatore'))->toThrow(InvalidArgumentException::class);
});

// I freni dei metodi col gettone, e la scadenza al millesimo, come il backoffice.

it('gettoni.crea dà al più 60 gettoni in un\'ora a una persona, poi 429 fino alla fine della finestra (T2.4)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $this->freezeTime();
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];

    foreach (range(1, 60) as $richiesta) {
        expect(alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $gettone)->status())->toBe(201);
    }
    // Col gettone di un altro accesso della stessa persona: il freno è suo.
    $frenata = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone']);

    expect($frenata->status())->toBe(429)
        ->and($frenata->header('Retry-After'))->toBe('3600')
        ->and($frenata->header('Link'))->toBe(linkDi('gettoni.crea'))
        ->and($frenata->json('detail'))->toBe('Troppe richieste in poco tempo: riprova fra 3600 secondi.');

    $this->travel(3600)->seconds();
    expect(alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $gettone)->status())->toBe(201);
});

it('un gettone fa al più 600 chiamate in un minuto: la seicentunesima è 429, nella lingua della persona (T2.3)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD, lingua: 'en');
    $this->freezeTime();
    $gettone = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $altro = entraNelFinto('anna@example.com')['gettone']['gettone'];
    $esci = fn (string $con) => alFinto('DELETE', '/v1/accessi/01k6r2v8x4c7n3m9p5q1s6t2w8', gettone: $con);

    foreach (range(1, 600) as $chiamata) {
        expect($esci($gettone)->status())->toBe(404);
    }
    $this->travel(20)->seconds();
    $frenata = $esci($gettone);

    expect($frenata->status())->toBe(429)
        ->and($frenata->header('Retry-After'))->toBe('40')
        ->and($frenata->json('detail'))->toBe('Too many requests in a short time: try again in 40 seconds.')
        // Il freno è del gettone: un altro gettone della stessa persona no.
        ->and($esci($altro)->status())->toBe(404);

    $this->travel(40)->seconds();
    expect($esci($gettone)->status())->toBe(404);
});

it('un gettone non vale più all\'istante del suo scade_il, al millesimo (T2.1)', function () {
    $finto = BackofficeFinto::attiva();
    $finto->persona('anna@example.com', PASSWORD);
    $gettone = entraNelFinto('anna@example.com')['gettone'];
    $scade = CarbonImmutable::parse($gettone['scade_il']);

    $this->travelTo($scade->subMillisecond());
    expect(alFinto('DELETE', '/v1/accessi/01k6r2v8x4c7n3m9p5q1s6t2w8', gettone: $gettone['gettone'])->status())->toBe(404);

    $this->travelTo($scade);
    expect(alFinto('DELETE', '/v1/accessi/01k6r2v8x4c7n3m9p5q1s6t2w8', gettone: $gettone['gettone'])->status())->toBe(401);
});

it('workspace.esportazioni.*: una fallita dice perché (errore, e limite se troppo_grande), la dimensione è della pronta, e dieci fallite in 24 ore chiudono le richieste (#2015)', function () {
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio Anna', $anna);
    $this->freezeTime();
    $solo = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $solo);
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $solo)->json('data.gettone');
    $crea = fn () => alFinto('POST', '/v1/workspace/esportazioni', [], $gettone);
    $mostra = fn (string $id) => alFinto('GET', "/v1/workspace/esportazioni/{$id}", gettone: $gettone)->json('data');

    $pronta = $crea()->json('data.id');
    $finto->preparaLeEsportazioniDelWorkspace($studio['id']);
    $grande = $crea()->json('data.id');
    $finto->fallisciLeEsportazioniDelWorkspace($studio['id'], 'troppo_grande');
    $guasto = $crea()->json('data.id');
    $finto->fallisciLeEsportazioniDelWorkspace($studio['id']);

    expect($mostra($pronta))->toMatchArray(['stato' => 'pronta', 'dimensione' => 22, 'errore' => null, 'limite' => null])
        ->and($mostra($grande))->toMatchArray(['stato' => 'fallita', 'dimensione' => null, 'errore' => 'troppo_grande', 'limite' => ['byte' => 52_428_800, 'secondi' => 300]])
        ->and($mostra($guasto))->toMatchArray(['stato' => 'fallita', 'dimensione' => null, 'errore' => 'non_riuscita', 'limite' => null]);
    expect(fn () => $finto->fallisciLeEsportazioniDelWorkspace($studio['id'], 'strano'))->toThrow(InvalidArgumentException::class);

    // Due fallite finora: otto in più, e la richiesta dopo la decima è 429 col posto che si libera fra 24 ore.
    for ($i = 0; $i < 8; $i++) {
        expect($crea()->status())->toBe(202);
        $finto->fallisciLeEsportazioniDelWorkspace($studio['id']);
    }

    $decima = $crea();

    expect($decima->status())->toBe(429)->and($decima->json('codice'))->toBe('troppe_richieste')->and($decima->header('Retry-After'))->toBe('86400');
    // Passate le 24 ore le fallite non contano più. L'accesso di prima è scaduto: se ne apre uno nuovo, con la sua conferma.
    $this->travel(24)->hours();
    $this->travel(1)->seconds();
    $nuovo = entraNelFinto('anna@example.com')['gettone']['gettone'];
    alFinto('POST', '/v1/accessi/conferma', ['password' => PASSWORD], $nuovo);
    $gettoneNuovo = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], $nuovo)->json('data.gettone');

    expect(alFinto('POST', '/v1/workspace/esportazioni', [], $gettoneNuovo)->status())->toBe(202);
});
