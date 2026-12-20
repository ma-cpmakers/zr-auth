<?php

use Zeiras\Auth\Testing\BackofficeFinto;

// #2517: luoghi.suggerimenti.crea e luoghi.dettaglio.crea nel finto. Qui ciò che un frontend vede dal suo lato; che le risposte e gli errori
// siano quelli del backoffice lo prova il suo FintoTest.

function studioPerILuoghi(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD);
    $studio = $finto->workspace('Studio', $anna);
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone'])->json('data.gettone');

    return [$finto, $gettone];
}

function unaSessione(): string
{
    return strtolower((string) Illuminate\Support\Str::ulid());
}

it('suggerisce i luoghi, ne sceglie uno e chiude la sessione (LU.1, LU.2, LU.3)', function () {
    [, $gettone] = studioPerILuoghi();
    $sessione = unaSessione();

    $suggerimenti = alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'ROMA milano', 'paese' => 'IT', 'sessione' => $sessione], $gettone);

    expect($suggerimenti->status())->toBe(200)->and($suggerimenti->json())->toBe([
        'data' => [['id' => 'finto-via-roma-12-milano', 'descrizione' => 'Via Roma 12, Milano MI, Italia']],
        'meta' => ['resta' => 14],
    ]);

    $dettaglio = alFinto('POST', '/v1/luoghi/dettaglio', ['id' => 'finto-via-roma-12-milano', 'sessione' => $sessione], $gettone);

    expect($dettaglio->status())->toBe(200)->and($dettaglio->json('data.precisione'))->toBe('indirizzo')->and($dettaglio->json('data.via'))->toBe('Via Roma 12')
        ->and(array_keys($dettaglio->json('data')))->toBe(['via', 'cap', 'citta', 'provincia', 'paese', 'testo', 'lat', 'lng', 'place_id', 'precisione']);

    foreach (['/v1/luoghi/dettaglio' => ['id' => 'finto-milano'], '/v1/luoghi/suggerimenti' => ['testo' => 'milano']] as $percorso => $corpo) {
        $chiusa = alFinto('POST', $percorso, $corpo + ['sessione' => $sessione], $gettone);
        expect($chiusa->status())->toBe(422)->and($chiusa->json('errors.0.pointer'))->toBe('#/sessione');
    }
});

it('un id sconosciuto è 404 e lascia aperta la sessione; la sessione di un altro o mai vista è 422 (LU.2, LU.3)', function () {
    [, $gettone] = studioPerILuoghi();
    $sessione = unaSessione();

    expect(alFinto('POST', '/v1/luoghi/dettaglio', ['id' => 'finto-milano', 'sessione' => $sessione], $gettone)->status())->toBe(422);
    expect(alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'milano', 'sessione' => $sessione], $gettone)->status())->toBe(200);

    $sconosciuto = alFinto('POST', '/v1/luoghi/dettaglio', ['id' => 'non-esiste', 'sessione' => $sessione], $gettone);
    expect($sconosciuto->status())->toBe(404)->and($sconosciuto->json('codice'))->toBe('non_trovato');
    expect(alFinto('POST', '/v1/luoghi/dettaglio', ['id' => 'finto-milano', 'sessione' => $sessione], $gettone)->status())->toBe(200);
});

it('il testo, la sessione e l\'id si validano come nel backoffice, e un campo estraneo è 422 sul suo pointer (LU.1)', function () {
    [, $gettone] = studioPerILuoghi();

    $caso = fn (array $corpo) => alFinto('POST', '/v1/luoghi/suggerimenti', $corpo, $gettone);

    expect($caso(['testo' => 'mi', 'sessione' => unaSessione()])->json('errors.0.pointer'))->toBe('#/testo')
        ->and($caso(['testo' => 'milano', 'sessione' => 'no'])->json('errors.0.pointer'))->toBe('#/sessione')
        ->and($caso(['testo' => 'milano', 'paese' => 'it', 'sessione' => unaSessione()])->json('errors.0.pointer'))->toBe('#/paese')
        ->and($caso(['testo' => 'milano', 'sessione' => unaSessione(), 'altro' => 1])->json('errors.0.pointer'))->toBe('#/altro')
        ->and(alFinto('POST', '/v1/luoghi/dettaglio', ['id' => '../x', 'sessione' => unaSessione()], $gettone)->json('errors.0.pointer'))->toBe('#/id');
});

it('i tetti: 15 suggerimenti per sessione, 15 sessioni per persona al giorno, con Retry-After (LU.3, LU.4)', function () {
    [, $gettone] = studioPerILuoghi();
    $sessione = unaSessione();

    foreach (range(1, 15) as $n) {
        expect(alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'milano', 'sessione' => $sessione], $gettone)->status())->toBe(200);
    }

    $sedicesimo = alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'milano', 'sessione' => $sessione], $gettone);
    expect($sedicesimo->status())->toBe(429)->and($sedicesimo->json('codice'))->toBe('troppe_richieste')->and((int) $sedicesimo->header('Retry-After'))->toBeGreaterThan(0);

    foreach (range(2, 15) as $n) {
        expect(alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'milano', 'sessione' => unaSessione()], $gettone)->status())->toBe(200);
    }

    $oltre = alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'milano', 'sessione' => unaSessione()], $gettone);
    expect($oltre->status())->toBe(429)->and((int) $oltre->header('Retry-After'))->toBeGreaterThan(0);
});

it('luoghiDiGoogle() cambia i luoghi e spegniGoogleLuoghi() dà 503 senza consumare i tetti (LU.5)', function () {
    [$finto, $gettone] = studioPerILuoghi();
    $finto->luoghiDiGoogle([['id' => 'L1', 'descrizione' => 'Corso Garibaldi, Torino TO, Italia', 'indirizzo' => ['via' => null, 'cap' => null, 'citta' => null, 'provincia' => null, 'paese' => null, 'testo' => 'Torino', 'lat' => null, 'lng' => null, 'place_id' => null, 'precisione' => 'testo_libero']]]);

    expect(alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'garibaldi', 'sessione' => ($sessione = unaSessione())], $gettone)->json('data'))->toBe([['id' => 'L1', 'descrizione' => 'Corso Garibaldi, Torino TO, Italia']])
        ->and(alFinto('POST', '/v1/luoghi/dettaglio', ['id' => 'L1', 'sessione' => $sessione], $gettone)->json('data.precisione'))->toBe('testo_libero');

    $finto->spegniGoogleLuoghi();

    foreach (range(1, 20) as $n) {
        $r = alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'garibaldi', 'sessione' => unaSessione()], $gettone);
        expect($r->status())->toBe(503)->and($r->json('codice'))->toBe('servizio_non_disponibile');
    }

    $finto->spegniGoogleLuoghi(false);
    expect(alFinto('POST', '/v1/luoghi/suggerimenti', ['testo' => 'garibaldi', 'sessione' => unaSessione()], $gettone)->json('meta.resta'))->toBe(13);
});
