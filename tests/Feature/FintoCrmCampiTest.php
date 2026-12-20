<?php

use Illuminate\Http\Client\Response;

// #2024 (G67): le sezioni e i campi del CRM nel finto. Qui ciò che un frontend vede dal suo lato; che le risposte e gli errori
// siano quelli del backoffice lo prova il suo FintoTest (confronta finto e backoffice sulle stesse chiamate).

/** Le sezioni di un oggetto, nell'ordine dell'elenco: [id => nome.it]. */
function sezioniDelFinto(string $gettone, string $oggetto): array
{
    $voci = alFinto('GET', "/v1/crm/sezioni?oggetto={$oggetto}", null, $gettone)->json('data');

    return array_combine(array_column($voci, 'id'), array_map(fn (array $voce) => $voce['nome']['it'], $voci));
}

/** Una modifica che deve riuscire: dà la risposta. */
function riuscita(Response $risposta): Response
{
    expect($risposta->status())->toBeLessThan(300, $risposta->body());

    return $risposta;
}

/** I campi di una sezione, nell'ordine dell'elenco: le chiavi. */
function campiDellaSezione(string $gettone, string $oggetto, string $sezione): array
{
    $campi = alFinto('GET', "/v1/crm/campi?oggetto={$oggetto}", null, $gettone)->json('data');

    return array_values(array_column(array_filter($campi, fn (array $campo) => $campo['sezione_id'] === $sezione), 'chiave'));
}

it('crm.campi.elenca e crm.sezioni.elenca danno il catalogo degli standard: persona 25 campi in 6 sezioni, organizzazione 17 in 4, trattativa 11 in 2 (FC.2)', function () {
    [, $gettoni] = studioColCrm();

    foreach ([['persona', 25, 6], ['organizzazione', 17, 4], ['trattativa', 11, 2]] as [$oggetto, $campi, $sezioni]) {
        $elencoCampi = alFinto('GET', "/v1/crm/campi?oggetto={$oggetto}", null, $gettoni['carla']);
        $elencoSezioni = alFinto('GET', "/v1/crm/sezioni?oggetto={$oggetto}", null, $gettoni['carla']);

        expect($elencoCampi->status())->toBe(200)
            ->and($elencoCampi->json('data'))->toHaveCount($campi)
            ->and($elencoCampi->json('successivo'))->toBeNull()
            ->and($elencoSezioni->json('data'))->toHaveCount($sezioni)
            ->and($elencoSezioni->json('data.0'))->toMatchArray(['id' => "{$oggetto}.principali", 'oggetto' => $oggetto, 'nome' => ['it' => 'Principali', 'en' => 'Main', 'es' => 'Principales'], 'posizione' => 1, 'fissa' => true, 'creato_il' => '2026-10-13T00:00:00.000Z', 'aggiornato_il' => '2026-10-13T00:00:00.000Z'])
            ->and(array_column($elencoSezioni->json('data'), 'posizione'))->toBe(range(1, $sezioni))
            ->and(array_unique(array_column($elencoCampi->json('data'), 'origine')))->toBe(['standard'])
            ->and(array_unique(array_column($elencoCampi->json('data'), 'obbligatorio')))->toBe([false]);
    }

    $persona = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $gettoni['anna'])->json('data'))->keyBy('chiave');

    $nome = $persona['nome'];
    unset($nome['chiave']);

    expect($persona['nome']['chiave'])->toBe('nome')
        ->and($nome)->toBe([
            'id' => 'persona.nome', 'oggetto' => 'persona', 'origine' => 'standard', 'tipo' => 'testo', 'opzioni' => null, 'opzioni_archiviate' => null, 'elenco_id' => null,
            'nome' => ['it' => 'Nome', 'en' => 'First name', 'es' => 'Nombre'], 'visibilita' => 'visibile', 'sezione_id' => 'persona.principali',
            'posizione' => 1, 'obbligatorio' => false, 'aiuto' => null, 'predefinito' => null, 'limiti' => null, 'in_elenco' => false, 'nel_crea' => false,
            'sensibile' => false, 'genera_scadenza' => null, 'avvisa' => false, 'indispensabile' => true, 'in_campi' => false,
            'creato_il' => '2026-10-13T00:00:00.000Z', 'aggiornato_il' => '2026-10-13T00:00:00.000Z', 'archiviato_il' => null, 'ripristinabile_fino' => null,
            'estensione' => null, 'personale' => true, 'unico' => false, 'verso' => null, 'molteplicita' => null, 'se_archiviato' => null, 'tipo_scheda' => null,
        ])
        ->and($persona['organizzazione_id']['sistema'])->toBe('organizzazione')
        ->and($persona['ruolo'])->not->toHaveKey('sistema')
        ->and(array_intersect_key($persona['reparto'], array_flip(['visibilita', 'sezione_id', 'posizione', 'in_campi'])))->toBe(['visibilita' => 'nascosto', 'sezione_id' => 'persona.lavoro', 'posizione' => 3, 'in_campi' => true])
        ->and($persona->where('indispensabile', true)->keys()->all())->toBe(['nome', 'cognome', 'email']);
});

it('gli elenchi vanno a pagine con un cursore legato all\'oggetto, e un parametro che non va è 422 sul suo nome (FC.1)', function () {
    [, $gettoni] = studioColCrm();
    $prima = alFinto('GET', '/v1/crm/campi?oggetto=persona&limite=10', null, $gettoni['anna']);
    $seconda = alFinto('GET', '/v1/crm/campi?oggetto=persona&limite=10&cursore='.urlencode($prima->json('successivo')), null, $gettoni['anna']);
    $terza = alFinto('GET', '/v1/crm/campi?oggetto=persona&limite=10&cursore='.urlencode($seconda->json('successivo')), null, $gettoni['anna']);
    $tutti = alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $gettoni['anna'])->json('data');

    expect($prima->json('data'))->toHaveCount(10)
        ->and($seconda->json('data'))->toHaveCount(10)
        ->and($terza->json('data'))->toHaveCount(5)
        ->and($terza->json('successivo'))->toBeNull()
        ->and([...$prima->json('data'), ...$seconda->json('data'), ...$terza->json('data')])->toBe($tutti);

    $sezioni = alFinto('GET', '/v1/crm/sezioni?oggetto=persona&limite=4', null, $gettoni['anna']);
    $resto = alFinto('GET', '/v1/crm/sezioni?oggetto=persona&limite=4&cursore='.urlencode($sezioni->json('successivo')), null, $gettoni['anna']);

    expect(array_column($sezioni->json('data'), 'id'))->toBe(['persona.principali', 'persona.lavoro', 'persona.dati_personali', 'persona.recapiti'])
        ->and(array_column($resto->json('data'), 'id'))->toBe(['persona.consensi', 'persona.altro'])
        ->and($resto->json('successivo'))->toBeNull();

    foreach ([
        'senza oggetto' => ['/v1/crm/campi', 'oggetto', 'obbligatorio'],
        'oggetto che non c\'è' => ['/v1/crm/sezioni?oggetto=progetto', 'oggetto', 'valore_non_ammesso'],
        'limite a zero' => ['/v1/crm/campi?oggetto=persona&limite=0', 'limite', 'fuori_intervallo'],
        'limite oltre 300' => ['/v1/crm/sezioni?oggetto=persona&limite=301', 'limite', 'fuori_intervallo'],
        'cursore inventato' => ['/v1/crm/campi?oggetto=persona&cursore=abc', 'cursore', 'formato'],
        'cursore di un altro oggetto' => ['/v1/crm/campi?oggetto=trattativa&cursore='.urlencode($prima->json('successivo')), 'cursore', 'formato'],
        'cursore di un\'altra lista' => ['/v1/crm/sezioni?oggetto=persona&cursore='.urlencode($prima->json('successivo')), 'cursore', 'formato'],
    ] as [$percorso, $parametro, $regola]) {
        $risposta = alFinto('GET', $percorso, null, $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.parameter'))->toBe($parametro)
            ->and($risposta->json('errors.0.regola'))->toBe($regola);
    }
});

it('crm.sezioni.crea: in fondo all\'elenco, con Location e il nome nelle lingue date; il nome `it` è unico senza maiuscole né accenti (SZ.2)', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();

    $nuova = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => 'Famiglia', 'en' => 'Family', 'es' => '']], $gettoni['bruno']);
    $id = $nuova->json('data.id');

    expect($nuova->status())->toBe(201)
        ->and($nuova->header('Location'))->toBe("/v1/crm/sezioni/{$id}")
        ->and($nuova->json('data'))->toBe([
            'id' => $id, 'oggetto' => 'persona', 'nome' => ['it' => 'Famiglia', 'en' => 'Family', 'es' => null], 'posizione' => 7, 'fissa' => false,
            'creato_il' => iso(now()->toImmutable()->startOfMillisecond()), 'aggiornato_il' => iso(now()->toImmutable()->startOfMillisecond()), 'estensione' => null,
        ])
        ->and(array_keys(sezioniDelFinto($gettoni['anna'], 'persona')))->toBe(['persona.principali', 'persona.lavoro', 'persona.dati_personali', 'persona.recapiti', 'persona.consensi', 'persona.altro', $id])
        ->and(sezioniDelFinto($gettoni['anna'], 'organizzazione'))->not->toHaveKey($id);

    foreach (['famiglia', ' FAMÍGLIA ', 'lavoro', 'RECAPITI'] as $doppione) {
        $risposta = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => $doppione]], $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe('#/nome/it')
            ->and($risposta->json('errors.0.regola'))->toBe('duplicato');
    }

    // Lo stesso nome in un altro oggetto è un'altra sezione.
    expect(alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'trattativa', 'nome' => ['it' => 'Famiglia']], $gettoni['anna'])->status())->toBe(201);

    // I corpi che non vanno: sul pointer del campo, senza scrivere niente.
    foreach ([
        [['oggetto' => 'persona'], '#/nome', 'obbligatorio'],
        [['oggetto' => 'persona', 'nome' => ['en' => 'Only English']], '#/nome/it', 'obbligatorio'],
        [['oggetto' => 'persona', 'nome' => ['it' => '']], '#/nome/it', 'obbligatorio'],
        [['oggetto' => 'persona', 'nome' => ['it' => str_repeat('a', 61)]], '#/nome/it', 'troppo_lungo'],
        [['oggetto' => 'persona', 'nome' => ['it' => "A\u{200B}B"]], '#/nome/it', 'carattere_non_ammesso'],
        [['oggetto' => 'cliente', 'nome' => ['it' => 'Altro']], '#/oggetto', 'valore_non_ammesso'],
        [['nome' => ['it' => 'Senza oggetto']], '#/oggetto', 'obbligatorio'],
    ] as [$corpo, $pointer, $regola]) {
        $risposta = alFinto('POST', '/v1/crm/sezioni', $corpo, $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe($pointer)
            ->and($risposta->json('errors.0.regola'))->toBe($regola);
    }

    expect(sezioniDelFinto($gettoni['anna'], 'persona'))->toHaveCount(7);
});

it('crm.sezioni.crea: al cinquantunesimo posto è 409 limite_raggiunto, e con Idempotency-Key la stessa chiamata dà la stessa sezione (SZ.2)', function () {
    [, $gettoni] = studioColCrm();

    $ripetuta = 'prima-chiamata';
    $una = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'trattativa', 'nome' => ['it' => 'Prima']], $gettoni['anna'], null, ['Idempotency-Key' => $ripetuta]);
    $ancora = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'trattativa', 'nome' => ['it' => 'Prima']], $gettoni['anna'], null, ['Idempotency-Key' => $ripetuta]);

    expect($una->status())->toBe(201)
        ->and($ancora->json('data.id'))->toBe($una->json('data.id'))
        ->and(sezioniDelFinto($gettoni['anna'], 'trattativa'))->toHaveCount(3);

    foreach (range(1, 47) as $n) {
        expect(alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'trattativa', 'nome' => ['it' => "Sezione {$n}"]], $gettoni['anna'])->status())->toBe(201);
    }

    $oltre = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'trattativa', 'nome' => ['it' => 'Una di troppo']], $gettoni['anna']);

    expect(esito($oltre))->toBe([409, 'limite_raggiunto'])
        ->and($oltre->json('limite'))->toBe(50)
        ->and(sezioniDelFinto($gettoni['anna'], 'trattativa'))->toHaveCount(50);
});

it('crm.sezioni.modifica: il nome (null torna al catalogo, o toglie la lingua di una creata) e il posto da 2; «Principali» non cambia (SZ.3)', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();
    $creata = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => 'Famiglia', 'en' => 'Family']], $gettoni['anna'])->json('data.id');
    $this->travel(5)->seconds();

    // Una seminata: il nome in una lingua cambia, le altre restano quelle del catalogo.
    $rinominata = alFinto('PATCH', '/v1/crm/sezioni/persona.lavoro', ['nome' => ['it' => 'Professione']], $gettoni['bruno']);

    expect($rinominata->status())->toBe(200)
        ->and($rinominata->json('data.nome'))->toBe(['it' => 'Professione', 'en' => 'Work', 'es' => 'Trabajo'])
        ->and($rinominata->json('data.posizione'))->toBe(2)
        ->and($rinominata->json('data.creato_il'))->toBe('2026-10-13T00:00:00.000Z')
        ->and($rinominata->json('data.aggiornato_il'))->toBe(iso(now()->toImmutable()->startOfMillisecond()));

    // null torna al catalogo; la stessa modifica due volte non scrive, e `aggiornato_il` resta.
    $this->travel(5)->seconds();
    $torna = alFinto('PATCH', '/v1/crm/sezioni/persona.lavoro', ['nome' => ['it' => null]], $gettoni['anna']);
    $this->travel(5)->seconds();
    $uguale = alFinto('PATCH', '/v1/crm/sezioni/persona.lavoro', ['nome' => ['it' => null]], $gettoni['anna']);

    expect($torna->json('data.nome.it'))->toBe('Lavoro')
        ->and($uguale->json('data'))->toBe($torna->json('data'));

    // Il nome del catalogo scritto per esteso non cambia niente, come nel backoffice.
    $this->travel(5)->seconds();
    $catalogo = alFinto('PATCH', '/v1/crm/sezioni/persona.altro', ['nome' => ['it' => 'Altro', 'en' => 'Other']], $gettoni['anna']);

    expect($catalogo->status())->toBe(200)->and($catalogo->json('data.aggiornato_il'))->toBe('2026-10-13T00:00:00.000Z');

    // Una creata: l'inglese si toglie con null, l'italiano no.
    $senzaInglese = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['nome' => ['en' => null, 'es' => 'Familia']], $gettoni['anna']);
    $senzaItaliano = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['nome' => ['it' => null]], $gettoni['anna']);

    expect($senzaInglese->json('data.nome'))->toBe(['it' => 'Famiglia', 'en' => null, 'es' => 'Familia'])
        ->and(esito($senzaItaliano))->toBe([422, 'dati_non_validi'])
        ->and($senzaItaliano->json('errors.0.pointer'))->toBe('#/nome/it')
        ->and($senzaItaliano->json('errors.0.regola'))->toBe('obbligatorio');

    // Il posto: da 2, oltre la fine è in fondo, e le altre scalano.
    $secondo = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['posizione' => 2], $gettoni['anna']);

    expect($secondo->json('data.posizione'))->toBe(2)
        ->and(array_keys(sezioniDelFinto($gettoni['anna'], 'persona')))->toBe(['persona.principali', $creata, 'persona.lavoro', 'persona.dati_personali', 'persona.recapiti', 'persona.consensi', 'persona.altro']);

    $principali = alFinto('PATCH', '/v1/crm/sezioni/persona.principali', ['posizione' => 3], $gettoni['anna']);
    $inFondo = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['posizione' => 99], $gettoni['anna']);

    expect(esito($principali))->toBe([409, 'sezione_di_sistema'])
        ->and($inFondo->json('data.posizione'))->toBe(7)
        ->and(array_key_last(sezioniDelFinto($gettoni['anna'], 'persona')))->toBe($creata);

    $primo = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['posizione' => 1], $gettoni['anna']);

    expect(esito($primo))->toBe([422, 'dati_non_validi'])
        ->and($primo->json('errors.0.pointer'))->toBe('#/posizione')
        ->and($primo->json('errors.0.regola'))->toBe('fuori_intervallo');

    // Il nome di un'altra sezione, senza maiuscole né accenti, è 422; il proprio, no.
    $doppione = alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['nome' => ['it' => 'RECAPITI']], $gettoni['anna']);

    expect(esito($doppione))->toBe([422, 'dati_non_validi'])
        ->and($doppione->json('errors.0.pointer'))->toBe('#/nome/it')
        ->and($doppione->json('errors.0.regola'))->toBe('duplicato')
        ->and(alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['nome' => ['it' => 'FAMIGLIA']], $gettoni['anna'])->json('data.nome.it'))->toBe('FAMIGLIA');
});

it('crm.sezioni.modifica ed elimina: il corpo viene prima della sezione, poi il 404, il 403 a un membro, e la sezione di un altro oggetto non si confonde (SZ.3, SZ.4)', function () {
    [, $gettoni] = studioColCrm();

    foreach ([
        [['nome' => []], '#/nome', 'obbligatorio'],
        [[], '#', 'obbligatorio'],
        [['posizione' => '2'], '#/posizione', 'tipo'],
    ] as [$corpo, $pointer, $regola]) {
        $risposta = alFinto('PATCH', '/v1/crm/sezioni/persona.inesistente', $corpo, $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe($pointer)
            ->and($risposta->json('errors.0.regola'))->toBe($regola);
    }

    foreach (['persona.inesistente', 'Persona.Lavoro', '01jzzzzzzzzzzzzzzzzzzzzzzz', 'x'] as $id) {
        expect(esito(alFinto('PATCH', "/v1/crm/sezioni/{$id}", ['posizione' => 2], $gettoni['anna'])))->toBe([404, 'non_trovato'])
            ->and(esito(alFinto('DELETE', "/v1/crm/sezioni/{$id}", null, $gettoni['anna'])))->toBe([404, 'non_trovato']);
    }

    // Prima il ruolo: un membro è 403 anche per una sezione che non c'è e per un corpo che non va.
    expect(esito(alFinto('PATCH', '/v1/crm/sezioni/persona.lavoro', ['posizione' => 2], $gettoni['carla'])))->toBe([403, 'permesso_negato'])
        ->and(esito(alFinto('PATCH', '/v1/crm/sezioni/nessuna', [], $gettoni['carla'])))->toBe([403, 'permesso_negato'])
        ->and(esito(alFinto('POST', '/v1/crm/sezioni', [], $gettoni['carla'])))->toBe([403, 'permesso_negato'])
        ->and(esito(alFinto('DELETE', '/v1/crm/sezioni/persona.lavoro', null, $gettoni['carla'])))->toBe([403, 'permesso_negato'])
        ->and(esito(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['visibilita' => 'nascosto'], $gettoni['carla'])))->toBe([403, 'permesso_negato']);

    // Senza gettone.
    expect(esito(alFinto('GET', '/v1/crm/campi?oggetto=persona')))->toBe([401, 'gettone_assente']);
});

it('crm.sezioni.elimina: la sezione sparisce (404 da lì) e il nome torna libero; «Principali» e una sezione con campi sono 409 (SZ.4)', function () {
    [, $gettoni] = studioColCrm();
    $creata = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => 'Famiglia']], $gettoni['anna'])->json('data.id');

    expect(esito(alFinto('DELETE', '/v1/crm/sezioni/persona.principali', null, $gettoni['anna'])))->toBe([409, 'sezione_di_sistema'])
        ->and(esito(alFinto('DELETE', '/v1/crm/sezioni/organizzazione.principali', null, $gettoni['anna'])))->toBe([409, 'sezione_di_sistema'])
        ->and(esito(alFinto('DELETE', '/v1/crm/sezioni/persona.lavoro', null, $gettoni['anna'])))->toBe([409, 'sezione_non_vuota']);

    // Una creata con un campo dentro non si elimina; senza, sì.
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['sezione_id' => $creata], $gettoni['anna']));

    expect(esito(alFinto('DELETE', "/v1/crm/sezioni/{$creata}", null, $gettoni['anna'])))->toBe([409, 'sezione_non_vuota']);

    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['sezione_id' => 'persona.lavoro', 'posizione' => 1], $gettoni['anna']));
    $eliminata = alFinto('DELETE', "/v1/crm/sezioni/{$creata}", null, $gettoni['anna']);

    expect($eliminata->status())->toBe(204)
        ->and($eliminata->body())->toBe('')
        ->and(esito(alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['posizione' => 2], $gettoni['anna'])))->toBe([404, 'non_trovato'])
        ->and(esito(alFinto('DELETE', "/v1/crm/sezioni/{$creata}", null, $gettoni['anna'])))->toBe([404, 'non_trovato'])
        ->and(sezioniDelFinto($gettoni['anna'], 'persona'))->toHaveCount(6)
        ->and(alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => 'Famiglia']], $gettoni['anna'])->status())->toBe(201);

    // Una seminata vuota si elimina come una creata: «Altro» dei contatti dopo aver spostato i suoi tre campi.
    foreach (['fonte', 'codice_cliente', 'data_primo_contatto'] as $chiave) {
        riuscita(alFinto('PATCH', "/v1/crm/campi/persona.{$chiave}", ['sezione_id' => 'persona.lavoro'], $gettoni['anna']));
    }

    expect(alFinto('DELETE', '/v1/crm/sezioni/persona.altro', null, $gettoni['anna'])->status())->toBe(204)
        ->and(sezioniDelFinto($gettoni['anna'], 'persona'))->not->toHaveKey('persona.altro')
        ->and(esito(alFinto('PATCH', '/v1/crm/sezioni/persona.altro', ['posizione' => 2], $gettoni['anna'])))->toBe([404, 'non_trovato'])
        ->and(sezioniDelFinto($gettoni['anna'], 'organizzazione'))->toHaveKey('organizzazione.altro');
});

it('crm.campi.modifica: il nome per lingua (null torna al catalogo) e la visibilità; una modifica che non cambia niente non porta avanti aggiornato_il (CP.2)', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();
    $this->travel(5)->seconds();
    $adesso = iso(now()->toImmutable()->startOfMillisecond());

    $nome = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['it' => 'Mansione', 'en' => 'Job']], $gettoni['bruno']);

    expect($nome->status())->toBe(200)
        ->and($nome->json('data.nome'))->toBe(['it' => 'Mansione', 'en' => 'Job', 'es' => 'Cargo'])
        ->and($nome->json('data.aggiornato_il'))->toBe($adesso)
        ->and($nome->json('data.creato_il'))->toBe('2026-10-13T00:00:00.000Z');

    // Le stesse cose di adesso (il nome inglese, la visibilità e la sezione che ha) non sono una modifica.
    $this->travel(5)->seconds();
    $stessi = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['en' => 'Job'], 'visibilita' => 'visibile', 'sezione_id' => 'persona.lavoro'], $gettoni['anna']);

    expect($stessi->json('data'))->toBe($nome->json('data'));

    $torna = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['it' => null, 'en' => 'Role']], $gettoni['anna']);

    expect($torna->json('data.nome'))->toBe(['it' => 'Ruolo', 'en' => 'Role', 'es' => 'Cargo']);

    $this->travel(5)->seconds();
    $visibile = alFinto('PATCH', '/v1/crm/campi/persona.sito', ['visibilita' => 'visibile'], $gettoni['anna']);
    $this->travel(5)->seconds();
    $ancora = alFinto('PATCH', '/v1/crm/campi/persona.sito', ['visibilita' => 'visibile'], $gettoni['anna']);

    expect($visibile->json('data.visibilita'))->toBe('visibile')
        ->and($ancora->json('data'))->toBe($visibile->json('data'))
        ->and($ancora->json('data.aggiornato_il'))->not->toBe('2026-10-13T00:00:00.000Z');
});

it('crm.campi.modifica: la sezione e il posto; senza posizione un campo che cambia sezione va in fondo, e gli altri scalano senza aggiornato_il (CP.2)', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();

    expect(campiDellaSezione($gettoni['anna'], 'persona', 'persona.lavoro'))->toBe(['ruolo', 'professione', 'reparto']);

    $this->travel(5)->seconds();
    $inFondo = alFinto('PATCH', '/v1/crm/campi/persona.titolo', ['sezione_id' => 'persona.lavoro'], $gettoni['anna']);

    expect($inFondo->json('data.sezione_id'))->toBe('persona.lavoro')
        ->and($inFondo->json('data.posizione'))->toBe(4)
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.lavoro'))->toBe(['ruolo', 'professione', 'reparto', 'titolo'])
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.dati_personali'))->toBe(['secondo_nome', 'genere', 'data_nascita', 'luogo_nascita', 'cittadinanza']);

    $primo = alFinto('PATCH', '/v1/crm/campi/persona.titolo', ['posizione' => 1], $gettoni['anna']);
    $reparto = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $gettoni['anna'])->json('data'))->keyBy('chiave')['reparto'];

    expect($primo->json('data.posizione'))->toBe(1)
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.lavoro'))->toBe(['titolo', 'ruolo', 'professione', 'reparto'])
        ->and($reparto['posizione'])->toBe(4)
        ->and($reparto['aggiornato_il'])->toBe('2026-10-13T00:00:00.000Z');

    // Oltre la fine è in fondo, e lo stesso posto non cambia niente.
    $oltre = alFinto('PATCH', '/v1/crm/campi/persona.titolo', ['posizione' => 50], $gettoni['anna']);
    $stesso = alFinto('PATCH', '/v1/crm/campi/persona.titolo', ['posizione' => 50], $gettoni['anna']);

    expect($oltre->json('data.posizione'))->toBe(4)
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.lavoro'))->toBe(['ruolo', 'professione', 'reparto', 'titolo'])
        ->and($stesso->json('data'))->toBe($oltre->json('data'));

    // L'elenco dei campi segue l'ordine delle sezioni.
    riuscita(alFinto('PATCH', '/v1/crm/sezioni/persona.altro', ['posizione' => 2], $gettoni['anna']));
    $campi = alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $gettoni['anna'])->json('data');

    expect(array_values(array_unique(array_column($campi, 'sezione_id'))))->toBe(['persona.principali', 'persona.altro', 'persona.lavoro', 'persona.dati_personali', 'persona.recapiti', 'persona.consensi']);
});

it('crm.campi.modifica: un campo indispensabile non si nasconde e non lascia «Principali»; la sezione che non c\'è o è di un altro oggetto è 422 non_trovato (CP.3)', function () {
    [, $gettoni] = studioColCrm();

    foreach ([
        [['visibilita' => 'nascosto'], '#/visibilita', 'campo_indispensabile'],
        [['sezione_id' => 'persona.lavoro'], '#/sezione_id', 'campo_indispensabile'],
    ] as [$corpo, $pointer, $regola]) {
        $risposta = alFinto('PATCH', '/v1/crm/campi/persona.email', $corpo, $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe($pointer)
            ->and($risposta->json('errors.0.regola'))->toBe($regola);
    }

    // Il posto in «Principali» si cambia, e visibile resta visibile.
    $posto = alFinto('PATCH', '/v1/crm/campi/persona.email', ['posizione' => 1, 'visibilita' => 'visibile'], $gettoni['anna']);

    expect($posto->status())->toBe(200)
        ->and($posto->json('data.posizione'))->toBe(1)
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.principali'))->toBe(['email', 'nome', 'cognome', 'telefoni', 'organizzazione_id', 'responsabile_id', 'stato']);

    foreach (['persona.inesistente', 'organizzazione.lavoro', 'nessuna', ''] as $sezione) {
        $risposta = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['sezione_id' => $sezione === '' ? null : $sezione], $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe('#/sezione_id');
    }

    $altroOggetto = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['sezione_id' => 'organizzazione.altro'], $gettoni['anna']);

    expect($altroOggetto->json('errors.0.regola'))->toBe('non_trovato')
        ->and(campiDellaSezione($gettoni['anna'], 'persona', 'persona.lavoro'))->toBe(['ruolo', 'professione', 'reparto']);
});

it('crm.campi.modifica: il nome `it` è unico fra i campi dell\'oggetto col nome che hanno adesso, e un campo che non c\'è è 404 dopo il corpo (CP.2)', function () {
    [, $gettoni] = studioColCrm();

    foreach (['cognome', ' COGNOME', 'Sito'] as $doppione) {
        $risposta = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['it' => $doppione]], $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe('#/nome/it')
            ->and($risposta->json('errors.0.regola'))->toBe('duplicato');
    }

    // Il nome nuovo di un campo conta per tutti: «Mansione» è preso, e «Ruolo» torna libero.
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['it' => 'Mansione']], $gettoni['anna']));

    expect(esito(alFinto('PATCH', '/v1/crm/campi/persona.reparto', ['nome' => ['it' => 'MANSIONE']], $gettoni['anna'])))->toBe([422, 'dati_non_validi'])
        ->and(alFinto('PATCH', '/v1/crm/campi/persona.reparto', ['nome' => ['it' => 'Ruolo']], $gettoni['anna'])->json('data.nome.it'))->toBe('Ruolo')
        ->and(alFinto('PATCH', '/v1/crm/campi/organizzazione.nome', ['nome' => ['it' => 'Cognome']], $gettoni['anna'])->json('data.nome.it'))->toBe('Cognome');

    foreach ([
        [[], '#', 'obbligatorio'],
        [['visibilita' => 'segreto'], '#/visibilita', 'valore_non_ammesso'],
        [['posizione' => 0], '#/posizione', 'fuori_intervallo'],
        [['sezione_id' => str_repeat('a', 41)], '#/sezione_id', 'troppo_lungo'],
        [['nome' => ['it' => str_repeat('a', 61)]], '#/nome/it', 'troppo_lungo'],
    ] as [$corpo, $pointer, $regola]) {
        $risposta = alFinto('PATCH', '/v1/crm/campi/persona.inesistente', $corpo, $gettoni['anna']);

        expect(esito($risposta))->toBe([422, 'dati_non_validi'])
            ->and($risposta->json('errors.0.pointer'))->toBe($pointer)
            ->and($risposta->json('errors.0.regola'))->toBe($regola);
    }

    foreach (['persona.inesistente', 'cliente.nome', 'Persona.Ruolo', 'x'] as $id) {
        expect(esito(alFinto('PATCH', "/v1/crm/campi/{$id}", ['visibilita' => 'visibile'], $gettoni['anna'])))->toBe([404, 'non_trovato']);
    }
});

it('le sezioni e i campi sono di ogni workspace, e il CRM spento è 403 app_non_attiva prima del corpo (FC.1)', function () {
    [$finto, $gettoni] = studioColCrm();
    $altro = $finto->workspace('Altro studio', $finto->persona('dora@example.com', PASSWORD, 'Dora'));
    $finto->attivaApp($altro, 'crm');
    $dora = alFinto('POST', '/v1/gettoni', ['workspace_id' => $altro['id']], entraNelFinto('dora@example.com')['gettone']['gettone'])->json('data.gettone');
    $creata = alFinto('POST', '/v1/crm/sezioni', ['oggetto' => 'persona', 'nome' => ['it' => 'Famiglia']], $gettoni['anna'])->json('data.id');
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['nome' => ['it' => 'Mansione'], 'sezione_id' => $creata], $gettoni['anna']));

    // L'altro workspace vede il catalogo com'è, e la sezione del primo per lui non c'è.
    expect(sezioniDelFinto($dora, 'persona'))->toHaveCount(6)
        ->and(esito(alFinto('PATCH', "/v1/crm/sezioni/{$creata}", ['posizione' => 2], $dora)))->toBe([404, 'non_trovato'])
        ->and(esito(alFinto('DELETE', "/v1/crm/sezioni/{$creata}", null, $dora)))->toBe([404, 'non_trovato'])
        ->and(alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['sezione_id' => $creata], $dora)->json('errors.0.regola'))->toBe('non_trovato')
        ->and(collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $dora)->json('data'))->keyBy('chiave')['ruolo']['nome']['it'])->toBe('Ruolo');

    expect(alFinto('PATCH', '/v1/app/crm', ['stato' => 'disponibile'], $gettoni['anna'])->status())->toBe(200);

    foreach ([['GET', '/v1/crm/campi?oggetto=persona', null], ['PATCH', '/v1/crm/campi/persona.ruolo', []], ['POST', '/v1/crm/sezioni', []], ['GET', '/v1/crm/sezioni', null]] as [$metodo, $percorso, $corpo]) {
        expect(esito(alFinto($metodo, $percorso, $corpo, $gettoni['anna'])))->toBe([403, 'app_non_attiva']);
    }
});

it('i testi dei nuovi errori sono quelli del backoffice (FC.1)', function () {
    [, $gettoni] = studioColCrm();

    $sistema = alFinto('PATCH', '/v1/crm/sezioni/persona.principali', ['posizione' => 3], $gettoni['anna']);
    $vuota = alFinto('DELETE', '/v1/crm/sezioni/persona.lavoro', null, $gettoni['anna']);
    $indispensabile = alFinto('PATCH', '/v1/crm/campi/persona.nome', ['visibilita' => 'nascosto'], $gettoni['anna']);

    expect($sistema->json('title'))->toBe('Sezione di sistema')
        ->and($sistema->json('detail'))->toBe('«Principali» è la sezione fissa dei campi di un oggetto: non si rinomina, non si sposta e non si elimina. Il metodo non ha scritto niente.')
        ->and($vuota->json('detail'))->toBe("Questa sezione ha ancora campi: si elimina solo senza. Sposta i suoi campi in un'altra sezione con crm.campi.modifica, poi ripeti.")
        ->and($indispensabile->json('errors.0.detail'))->toBe('Questo campo è indispensabile e non si nasconde: lascia `visibilita` a `visibile`.');
});

it('crm.campi.crea: un campo «tuo» in fondo a «Principali», chiave dal nome, opzioni con id, tipi di V1, tetto e nome unico; modifica lo accetta (CC.1-CC.7, CC.11)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $creato = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello di studio'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'Diploma'], 'colore' => '#A1B2C3'], ['nome' => ['it' => 'Laurea']]]], $anna));
    $campo = $creato->json('data');

    expect($creato->status())->toBe(201)
        ->and($creato->header('Location'))->toBe('/v1/crm/campi/persona.livello_di_studio')
        ->and($campo['chiave'])->toBe('livello_di_studio')
        ->and($campo)->toMatchArray(['id' => 'persona.livello_di_studio', 'origine' => 'tuo', 'tipo' => 'elenco', 'sezione_id' => 'persona.principali', 'obbligatorio' => false, 'indispensabile' => false, 'in_campi' => true])
        ->and($campo['opzioni'][0]['colore'])->toBe('#a1b2c3')
        ->and($campo['opzioni'][0]['id'])->toHaveLength(26)
        ->and($campo['nome'])->toBe(['it' => 'Livello di studio', 'en' => null, 'es' => null])
        ->and(collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->pluck('id')->all())->toContain('persona.livello_di_studio');

    foreach ([['tipo' => 'email'], ['tipo' => 'elenco'], ['tipo' => 'testo', 'opzioni' => [['nome' => ['it' => 'X']]]], ['nome' => ['it' => 'ruolo'], 'tipo' => 'testo'], ['tipo' => 'testo', 'sezione_id' => 'trattativa.dettagli']] as $corpo) {
        $risposta = alFinto('POST', '/v1/crm/campi', $corpo + ['oggetto' => 'persona', 'nome' => ['it' => 'Altro']], $anna);
        expect($risposta->status())->toBe(422, $risposta->body());
    }

    expect(riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Ruolo!'], 'tipo' => 'testo'], $anna))->json('data.chiave'))->toBe('ruolo_2');

    $nome = riuscita(alFinto('PATCH', '/v1/crm/campi/persona.livello_di_studio', ['nome' => ['en' => 'Education']], $anna));
    expect($nome->json('data.nome'))->toBe(['it' => 'Livello di studio', 'en' => 'Education', 'es' => null]);
    expect(alFinto('PATCH', '/v1/crm/campi/persona.livello_di_studio', ['nome' => ['it' => null]], $anna)->status())->toBe(422);
});

// #2125 (CRM-12 B): i valori dei campi «tuoi» sui contatti. Che le risposte siano quelle del backoffice lo prova il suo FintoTest.
it('i valori dei campi «tuoi» di un contatto: campi {} senza valori, normalizzati, Merge Patch che toglie con null, e nessuno nell\'elenco (CV.1-CV.5, CV.7)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Pagina'], 'tipo' => 'url'], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Budget'], 'tipo' => 'valuta'], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Punteggio'], 'tipo' => 'numero'], $anna));
    $taglia = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Taglia'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'S']], ['nome' => ['it' => 'M']]]], $anna))->json('data');

    $creato = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $anna));
    $id = $creato->json('data.id');

    // Senza valori è un oggetto vuoto in JSON, mai una lista.
    expect($creato->status())->toBe(201)
        ->and($creato->body())->toContain('"campi":{}')
        ->and(alFinto('GET', "/v1/crm/persone/{$id}", null, $anna)->body())->toContain('"campi":{}');

    $risposta = riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => [
        'punteggio' => 10.0, 'budget' => ['importo' => 700], 'taglia' => strtoupper($taglia['opzioni'][1]['id']), 'pagina' => 'https://example.com/a',
    ]], $anna));

    // L'ordine è quello dei campi; l'intero resta intero, la valuta è quella del CRM, l'id dell'opzione sta in minuscolo.
    expect($risposta->json('data.campi'))->toBe([
        'pagina' => 'https://example.com/a', 'budget' => ['importo' => 700, 'valuta' => 'EUR'], 'punteggio' => 10, 'taglia' => $taglia['opzioni'][1]['id'],
    ]);

    $prima = alFinto('GET', "/v1/crm/persone/{$id}", null, $anna)->json('data.aggiornato_il');
    $uguale = riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => ['punteggio' => 10]], $anna));
    expect($uguale->json('data.aggiornato_il'))->toBe($prima);

    $tolto = riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => ['pagina' => null, 'budget' => ['importo' => 800]]], $anna));
    expect($tolto->json('data.campi'))->toBe(['budget' => ['importo' => 800, 'valuta' => 'EUR'], 'punteggio' => 10, 'taglia' => $taglia['opzioni'][1]['id']]);

    // L'elenco porta `campi` coi soli campi in elenco (qui nessuno: vuoto); la ricerca, senza `campi`, ha il suo test (#2169).
    expect(alFinto('GET', '/v1/crm/persone', null, $anna)->json('data.0.campi'))->toBe([]);

    // La cronologia nomina `campi.<chiave>`: col prima e il dopo per i tipi che lo ammettono, il solo nome per un url.
    $voci = collect(alFinto('GET', "/v1/crm/persone/{$id}/cronologia", null, $anna)->json('data'))->where('tipo', 'modificata')->sortBy(fn (array $voce) => count($voce['campi']))->values();
    expect($voci)->toHaveCount(2)
        ->and($voci[0]['campi'])->toBe([['campo' => 'campi.pagina'], ['campo' => 'campi.budget', 'prima' => ['importo' => 700, 'valuta' => 'EUR'], 'dopo' => ['importo' => 800, 'valuta' => 'EUR']]])
        ->and(array_column($voci[1]['campi'], 'campo'))->toBe(['campi.pagina', 'campi.budget', 'campi.punteggio', 'campi.taglia']);
});

it('un valore che non va, uno standard o una chiave che non c\'è è 422 sul pointer del campo e non scrive niente (CV.2, CV.3, CV.6)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Punteggio'], 'tipo' => 'numero'], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Obbligo'], 'tipo' => 'testo', 'obbligatorio' => true], $anna));
    $id = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['obbligo' => 'x']], $anna))->json('data.id');

    foreach ([
        [['punteggio' => '12'], '#/campi/punteggio'],
        [['punteggio' => 1.23456], '#/campi/punteggio'],
        [['ruolo' => 'x'], '#/campi/ruolo'],
        [['non_c_e' => 1], '#/campi/non_c_e'],
        [['obbligo' => null], '#/campi/obbligo'],
    ] as [$campi, $pointer]) {
        $risposta = alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => $campi + ['punteggio' => 5]], $anna);

        expect($risposta->status())->toBe(422, $risposta->body())
            ->and($risposta->json('errors.0.pointer'))->toBe($pointer);
    }

    // Un campo obbligatorio vuole il suo valore alla creazione.
    expect(alFinto('POST', '/v1/crm/persone', ['nome' => 'Altro'], $anna)->status())->toBe(422)
        ->and(alFinto('GET', "/v1/crm/persone/{$id}", null, $anna)->json('data.campi'))->toBe(['obbligo' => 'x']);

    // L'oblio svuota i valori.
    riuscita(alFinto('POST', "/v1/crm/persone/{$id}/anonimizzazione", null, $anna));
    expect(alFinto('GET', "/v1/crm/persone/{$id}", null, $anna)->body())->toContain('"campi":{}');
});

// #2133 (CRM-12 B): crm.campi.modifica cambia anche `obbligatorio`, dei soli campi «tuoi». Che le risposte siano quelle del backoffice lo
// prova il suo FintoTest.
it('crm.campi.modifica: obbligatorio si cambia su un campo «tuo» e vale per le scritture nuove; su uno standard è 422 campo_estraneo (OB.1-OB.3)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Codice'], 'tipo' => 'testo'], $anna))->json('data');
    $vecchia = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Vecchia'], $anna))->json('data.id');

    $reso = riuscita(alFinto('PATCH', '/v1/crm/campi/persona.codice', ['obbligatorio' => true], $anna));
    $uguale = riuscita(alFinto('PATCH', '/v1/crm/campi/persona.codice', ['obbligatorio' => true], $anna));

    expect($reso->json('data.obbligatorio'))->toBeTrue()
        ->and($reso->json('data.aggiornato_il'))->toBeGreaterThan($campo['aggiornato_il'])
        ->and($uguale->json('data.aggiornato_il'))->toBe($reso->json('data.aggiornato_il'))
        ->and(alFinto('POST', '/v1/crm/persone', ['nome' => 'Nuova'], $anna)->status())->toBe(422);

    // Il contatto di prima senza il valore resta modificabile.
    riuscita(alFinto('PATCH', "/v1/crm/persone/{$vecchia}", ['ruolo' => 'Cliente'], $anna));

    expect(riuscita(alFinto('PATCH', '/v1/crm/campi/persona.codice', ['obbligatorio' => false], $anna))->json('data.obbligatorio'))->toBeFalse()
        ->and(alFinto('POST', '/v1/crm/persone', ['nome' => 'Nuova'], $anna)->status())->toBe(201);

    foreach (['si', 1, null] as $valore) {
        $risposta = alFinto('PATCH', '/v1/crm/campi/persona.codice', ['obbligatorio' => $valore], $anna);
        expect($risposta->status())->toBe(422, $risposta->body())->and($risposta->json('errors.0.pointer'))->toBe('#/obbligatorio');
    }

    $standard = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['obbligatorio' => true], $anna);
    expect($standard->status())->toBe(422, $standard->body())
        ->and($standard->json('errors.0.pointer'))->toBe('#/obbligatorio')
        ->and($standard->json('errors.0.regola'))->toBe('campo_estraneo');
});

// #2154 (CRM-12 C1): crm.campi.elimina e il ripristino. Che le risposte siano quelle del backoffice lo prova il suo FintoTest.
it('crm.campi.elimina: 204, il campo esce dall\'elenco e compare in archiviati=true; i suoi valori non si leggono né si scrivono (CE.1, CE.2)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'testo'], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Codice'], 'tipo' => 'testo', 'obbligatorio' => true], $anna));
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['codice' => 'A1', 'livello' => 'alto']], $anna))->json('data.id');

    $eliminato = alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna);
    $eliminatoObbligatorio = alFinto('DELETE', '/v1/crm/campi/persona.codice', null, $anna);
    $archiviati = alFinto('GET', '/v1/crm/campi?oggetto=persona&archiviati=true', null, $anna);
    $scrittura = alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['livello' => 'basso']], $anna);

    expect($eliminato->status())->toBe(204)
        ->and($eliminatoObbligatorio->status())->toBe(204)
        ->and(collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->pluck('id')->all())->not->toContain('persona.livello')
        ->and(array_column($archiviati->json('data'), 'id'))->toBe(['persona.codice', 'persona.livello'])
        ->and($archiviati->json('data.1.archiviato_il'))->not->toBeNull()
        ->and($archiviati->json('data.1.ripristinabile_fino'))->toBeGreaterThan($archiviati->json('data.1.archiviato_il'))
        ->and(alFinto('GET', "/v1/crm/persone/{$persona}", null, $anna)->json('data.campi'))->toBe([])
        ->and($scrittura->status())->toBe(422)
        ->and($scrittura->json('errors.0.pointer'))->toBe('#/campi/livello')
        ->and($scrittura->json('errors.0.regola'))->toBe('non_trovato')
        // `codice` era obbligatorio: eliminato non vincola più.
        ->and(alFinto('POST', '/v1/crm/persone', ['nome' => 'Zeno'], $anna)->status())->toBe(201)
        ->and(alFinto('GET', '/v1/crm/campi?oggetto=persona&archiviati=forse', null, $anna)->status())->toBe(422);
});

it('crm.campi.elimina: uno standard è 409 campo_di_sistema, uno già eliminato o che non c\'è è 404, il membro 403 (CE.3, CE.8)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'testo'], $anna));

    $standard = alFinto('DELETE', '/v1/crm/campi/persona.ruolo', null, $anna);
    $membro = alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $gettoni['carla']);

    expect($standard->status())->toBe(409)
        ->and($standard->json('codice'))->toBe('campo_di_sistema')
        ->and($membro->status())->toBe(403)
        ->and($membro->json('codice'))->toBe('permesso_negato')
        ->and(alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna)->status())->toBe(204)
        ->and(alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna)->status())->toBe(404)
        ->and(alFinto('DELETE', '/v1/crm/campi/persona.inesistente', null, $anna)->status())->toBe(404);
});

it('crm.campi.modifica {archiviato: false} ripristina in fondo alla sezione coi valori; true è 422; un nome preso è 422 duplicato; dopo 30 giorni è 404 (CE.4, CE.5)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'testo'], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Codice'], 'tipo' => 'testo'], $anna));
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['livello' => 'alto']], $anna))->json('data.id');
    alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna);

    $vero = alFinto('PATCH', '/v1/crm/campi/persona.livello', ['archiviato' => true], $anna);
    $estraneo = alFinto('PATCH', '/v1/crm/campi/persona.livello', ['archiviato' => false, 'nome' => ['it' => 'Altro']], $anna);
    $ripristinato = riuscita(alFinto('PATCH', '/v1/crm/campi/persona.livello', ['archiviato' => false], $anna));
    $elenco = array_column(array_filter(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'), fn (array $campo) => $campo['sezione_id'] === 'persona.principali'), 'id');

    expect($vero->status())->toBe(422)
        ->and($vero->json('errors.0.pointer'))->toBe('#/archiviato')
        ->and($vero->json('errors.0.regola'))->toBe('valore_non_ammesso')
        ->and($estraneo->status())->toBe(422)
        ->and($estraneo->json('errors.0.regola'))->toBe('campo_estraneo')
        ->and($ripristinato->json('data.archiviato_il'))->toBeNull()
        ->and(array_slice($elenco, -2))->toBe(['persona.codice', 'persona.livello'])
        ->and(alFinto('GET', "/v1/crm/persone/{$persona}", null, $anna)->json('data.campi'))->toBe(['livello' => 'alto'])
        // Su un campo vivo `archiviato: false` non cambia niente.
        ->and(riuscita(alFinto('PATCH', '/v1/crm/campi/persona.codice', ['archiviato' => false], $anna))->json('data.id'))->toBe('persona.codice');

    // Il nome preso nel frattempo: il ripristino è 422 duplicato e il campo resta eliminato.
    alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna);
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'testo'], $anna));
    $preso = alFinto('PATCH', '/v1/crm/campi/persona.livello', ['archiviato' => false], $anna);

    expect($preso->status())->toBe(422)
        ->and($preso->json('errors.0.pointer'))->toBe('#/nome/it')
        ->and($preso->json('errors.0.regola'))->toBe('duplicato')
        ->and(array_column(alFinto('GET', '/v1/crm/campi?oggetto=persona&archiviati=true', null, $anna)->json('data'), 'id'))->toBe(['persona.livello']);

    // Eliminato 31 giorni fa passa nell'archivio: per l'API non c'è più, nemmeno per ripristinarlo (il gettone non scade: il tempo torna indietro).
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Vecchio'], 'tipo' => 'testo'], $anna));
    $this->travelTo(now()->subDays(31));
    alFinto('DELETE', '/v1/crm/campi/persona.vecchio', null, $anna);
    $this->travelBack();

    expect(alFinto('PATCH', '/v1/crm/campi/persona.vecchio', ['archiviato' => false], $anna)->status())->toBe(404)
        ->and(array_column(alFinto('GET', '/v1/crm/campi?oggetto=persona&archiviati=true', null, $anna)->json('data'), 'id'))->toBe(['persona.livello']);
});

it('la cronologia non porta le voci di un campo eliminato, e una riga che diceva solo di quelle esce; col ripristino tornano (CE.10)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'testo'], $anna));
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $anna))->json('data.id');
    riuscita(alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['livello' => 'alto']], $anna));
    $righe = fn () => alFinto('GET', "/v1/crm/persone/{$persona}/cronologia", null, $anna)->json('data');
    $voci = fn () => collect($righe())->pluck('campi')->flatten(1)->pluck('campo')->all();
    $prima = count($righe());

    expect($voci())->toContain('campi.livello');

    alFinto('DELETE', '/v1/crm/campi/persona.livello', null, $anna);

    expect($voci())->not->toContain('campi.livello')
        ->and(count($righe()))->toBeLessThan($prima);

    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.livello', ['archiviato' => false], $anna));

    expect($voci())->toContain('campi.livello')->and(count($righe()))->toBe($prima);
});

// #2155 (CRM-12 C2): le avanzate di un campo «tuo». Che le risposte siano quelle del backoffice lo prova il suo FintoTest.
it('crm.campi.crea e modifica: aiuto, predefinito, limiti, in_elenco e nel_crea si scrivono, si fondono e tornano in elenca (CA.1, CA.2, CA.4)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $campo = riuscita(alFinto('POST', '/v1/crm/campi', [
        'oggetto' => 'persona', 'nome' => ['it' => 'Punteggio'], 'tipo' => 'numero', 'aiuto' => ['it' => 'Da 1 a 10'],
        'limiti' => ['minimo' => 1, 'massimo' => 10], 'predefinito' => 5, 'in_elenco' => true,
    ], $anna))->json('data');
    $semplice = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Soprannome'], 'tipo' => 'testo'], $anna))->json('data');

    expect($campo['aiuto'])->toBe(['it' => 'Da 1 a 10', 'en' => null, 'es' => null])
        ->and($campo['limiti'])->toBe(['minimo' => 1, 'massimo' => 10])
        ->and($campo['predefinito'])->toBe(5)
        ->and($campo['in_elenco'])->toBeTrue()
        ->and($campo['nel_crea'])->toBeFalse()
        ->and(array_intersect_key($semplice, array_flip(['aiuto', 'predefinito', 'limiti', 'in_elenco', 'nel_crea'])))
        ->toBe(['aiuto' => null, 'predefinito' => null, 'limiti' => null, 'in_elenco' => false, 'nel_crea' => false]);

    $r = riuscita(alFinto('PATCH', '/v1/crm/campi/persona.punteggio', ['aiuto' => ['en' => 'From 1 to 10'], 'limiti' => ['massimo' => 20], 'predefinito' => null], $anna));

    expect($r->json('data.aiuto'))->toBe(['it' => 'Da 1 a 10', 'en' => 'From 1 to 10', 'es' => null])
        ->and($r->json('data.limiti'))->toBe(['minimo' => 1, 'massimo' => 20])
        ->and($r->json('data.predefinito'))->toBeNull();

    $senzaItaliano = alFinto('PATCH', '/v1/crm/campi/persona.punteggio', ['aiuto' => ['it' => null]], $anna);
    $invertiti = alFinto('PATCH', '/v1/crm/campi/persona.punteggio', ['limiti' => ['minimo' => 30]], $anna);
    $vietati = alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Interessato'], 'tipo' => 'si_no', 'limiti' => ['minimo' => 0]], $anna);
    $standard = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['in_elenco' => true], $anna);

    expect([$senzaItaliano->status(), $senzaItaliano->json('errors.0.pointer'), $senzaItaliano->json('errors.0.regola')])->toBe([422, '#/aiuto/it', 'obbligatorio'])
        ->and([$invertiti->status(), $invertiti->json('errors.0.pointer'), $invertiti->json('errors.0.regola')])->toBe([422, '#/limiti/minimo', 'fuori_intervallo'])
        ->and([$vietati->status(), $vietati->json('errors.0.pointer'), $vietati->json('errors.0.regola')])->toBe([422, '#/limiti', 'campo_vietato'])
        ->and([$standard->status(), $standard->json('errors.0.pointer'), $standard->json('errors.0.regola')])->toBe([422, '#/in_elenco', 'campo_estraneo']);
});

it('i limiti valgono per le scritture nuove di campi: fuori è 422 troppo_lungo o fuori_intervallo, e un valore già salvato resta (CA.3)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Soprannome'], 'tipo' => 'testo', 'limiti' => ['lunghezza_max' => 5]], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Voto'], 'tipo' => 'numero', 'limiti' => ['minimo' => 1, 'massimo' => 10]], $anna));
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['soprannome' => '12345', 'voto' => 10]], $anna))->json('data.id');

    $lungo = alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['soprannome' => '123456']], $anna);
    $fuori = alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['voto' => 11]], $anna);

    expect([$lungo->status(), $lungo->json('errors.0.pointer'), $lungo->json('errors.0.regola')])->toBe([422, '#/campi/soprannome', 'troppo_lungo'])
        ->and([$fuori->status(), $fuori->json('errors.0.pointer'), $fuori->json('errors.0.regola')])->toBe([422, '#/campi/voto', 'fuori_intervallo']);

    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.voto', ['limiti' => ['minimo' => 20, 'massimo' => 30]], $anna));

    expect(alFinto('GET', "/v1/crm/persone/{$persona}", null, $anna)->json('data.campi.voto'))->toBe(10);
});

it('un valore rimandato uguale a quello salvato non si rigiudica coi limiti, e il predefinito salvato deve rientrare nei limiti nuovi (rilievi 2 e 3 di C2)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Voto'], 'tipo' => 'numero', 'limiti' => ['minimo' => 1, 'massimo' => 10], 'predefinito' => 5], $anna));
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['voto' => 10]], $anna))->json('data.id');

    $fuori = alFinto('PATCH', '/v1/crm/campi/persona.voto', ['limiti' => ['minimo' => 20, 'massimo' => 30]], $anna);

    expect([$fuori->status(), $fuori->json('errors.0.pointer'), $fuori->json('errors.0.regola')])->toBe([422, '#/limiti', 'fuori_intervallo']);

    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.voto', ['limiti' => ['minimo' => 20, 'massimo' => 30], 'predefinito' => 25], $anna));
    riuscita(alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['voto' => 10]], $anna));
    $cambiato = alFinto('PATCH', "/v1/crm/persone/{$persona}", ['campi' => ['voto' => 11]], $anna);

    expect([$cambiato->status(), $cambiato->json('errors.0.pointer'), $cambiato->json('errors.0.regola')])->toBe([422, '#/campi/voto', 'fuori_intervallo']);
});

it('un campo standard con due avanzate dà un errore per ognuna; il predefinito di un testo è al più 1.000 caratteri e una lista enorme è un errore solo (rilievi 1, 4 e 7 di C2)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $standard = alFinto('PATCH', '/v1/crm/campi/persona.ruolo', ['aiuto' => ['it' => 'Ciao'], 'limiti' => ['lunghezza_max' => 10]], $anna);

    expect($standard->status())->toBe(422)
        ->and(array_column($standard->json('errors'), 'pointer'))->toBe(['#/aiuto', '#/limiti']);

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Libero'], 'tipo' => 'testo_lungo'], $anna));
    $lungo = alFinto('PATCH', '/v1/crm/campi/persona.libero', ['predefinito' => str_repeat('x', 1001)], $anna);
    $lista = alFinto('PATCH', '/v1/crm/campi/persona.libero', ['predefinito' => array_fill(0, 10000, 1)], $anna);

    expect([$lungo->status(), $lungo->json('errors.0.pointer'), $lungo->json('errors.0.regola')])->toBe([422, '#/predefinito', 'troppo_lungo'])
        ->and($lista->status())->toBe(422)
        ->and($lista->json('errors'))->toHaveCount(1);

    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.libero', ['predefinito' => str_repeat('x', 1000)], $anna));
});

// Sprint 37, #2156 (CRM-12 C3): le opzioni di un elenco proprio nel finto — crea, modifica, elimina.

it('crm.campi.opzioni.crea e modifica: id, posizione e archiviato_il null; unico per nome; al posto chiesto; il nome si cambia senza cambiare l\'id (CO.1-CO.3)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'Alfa']], ['nome' => ['it' => 'Beta']]]], $anna));

    $nuova = riuscita(alFinto('POST', '/v1/crm/campi/persona.livello/opzioni', ['nome' => ['it' => 'Gamma', 'en' => 'Gamma'], 'colore' => '#A1B2C3'], $anna));
    $uno = riuscita(alFinto('POST', '/v1/crm/campi/persona.livello/opzioni', ['nome' => ['it' => 'Zero'], 'posizione' => 1], $anna));
    $doppia = alFinto('POST', '/v1/crm/campi/persona.livello/opzioni', ['nome' => ['it' => ' ZERO ']], $anna);
    $id = $nuova->json('data.id');
    $rinominata = riuscita(alFinto('PATCH', "/v1/crm/campi/persona.livello/opzioni/{$id}", ['nome' => ['it' => 'Gamma due', 'en' => null], 'colore' => null, 'posizione' => 99], $anna));
    $senzaIt = alFinto('PATCH', "/v1/crm/campi/persona.livello/opzioni/{$id}", ['nome' => ['it' => null]], $anna);
    $opzioni = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->firstWhere('id', 'persona.livello')['opzioni'];

    expect($nuova->status())->toBe(201)
        ->and(array_keys($nuova->json('data')))->toBe(['id', 'nome', 'colore', 'posizione', 'archiviato_il'])
        ->and($nuova->json('data.colore'))->toBe('#a1b2c3')
        ->and($nuova->json('data.posizione'))->toBe(3)
        ->and($nuova->header('Location'))->toBe("/v1/crm/campi/persona.livello/opzioni/{$id}")
        ->and($uno->json('data.posizione'))->toBe(1)
        ->and([$doppia->status(), $doppia->json('errors.0.pointer'), $doppia->json('errors.0.regola')])->toBe([422, '#/nome/it', 'duplicato'])
        ->and($rinominata->json('data.id'))->toBe($id)
        ->and($rinominata->json('data.nome'))->toBe(['it' => 'Gamma due', 'en' => null, 'es' => null])
        ->and($rinominata->json('data.posizione'))->toBe(4)
        ->and([$senzaIt->status(), $senzaIt->json('errors.0.pointer'), $senzaIt->json('errors.0.regola')])->toBe([422, '#/nome/it', 'obbligatorio'])
        ->and(array_column($opzioni, 'posizione'))->toBe([1, 2, 3, 4])
        ->and(array_column(array_column($opzioni, 'nome'), 'it'))->toBe(['Zero', 'Alfa', 'Beta', 'Gamma due']);
});

it('crm.campi.opzioni.elimina archivia: 204, esce dall\'elenco, il record la tiene e un altro non la prende; l\'ultima è 409 ultima_opzione (CO.4, CO.5)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'Alfa']], ['nome' => ['it' => 'Beta']]]], $anna))->json('data');
    [$alfa, $beta] = $campo['opzioni'];
    $giulia = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => ['livello' => $beta['id']]], $anna))->json('data.id');
    $marta = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Marta'], $anna))->json('data.id');

    $tolta = alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$beta['id']}", null, $anna);
    $ancora = alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$beta['id']}", null, $anna);
    $rimandata = alFinto('PATCH', "/v1/crm/persone/{$giulia}", ['campi' => ['livello' => $beta['id']]], $anna);
    $nuova = alFinto('PATCH', "/v1/crm/persone/{$marta}", ['campi' => ['livello' => $beta['id']]], $anna);
    $ultima = alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$alfa['id']}", null, $anna);
    $membro = alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$alfa['id']}", null, $gettoni['carla']);
    $opzioni = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->firstWhere('id', 'persona.livello')['opzioni'];

    expect($tolta->status())->toBe(204)
        ->and($ancora->status())->toBe(404)
        ->and(array_column($opzioni, 'id'))->toBe([$alfa['id']])
        ->and($opzioni[0]['posizione'])->toBe(1)
        ->and(alFinto('GET', "/v1/crm/persone/{$giulia}", null, $anna)->json('data.campi.livello'))->toBe($beta['id'])
        ->and($rimandata->status())->toBe(200)
        ->and([$nuova->status(), $nuova->json('errors.0.pointer'), $nuova->json('errors.0.regola')])->toBe([422, '#/campi/livello', 'valore_non_ammesso'])
        ->and([$ultima->status(), $ultima->json('codice')])->toBe([409, 'ultima_opzione'])
        ->and([$membro->status(), $membro->json('codice')])->toBe([403, 'permesso_negato']);
});

it('crm.campi.opzioni.*: un campo senza opzioni proprie, uno standard o che non c\'è è 404, e il predefinito tolto con l\'opzione torna null (CO.1, CO.4)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Codice'], 'tipo' => 'testo'], $anna));
    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'Alfa']], ['nome' => ['it' => 'Beta']]]], $anna))->json('data');
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.livello', ['predefinito' => $campo['opzioni'][1]['id']], $anna));

    foreach (['persona.codice', 'persona.ruolo', 'persona.inesistente'] as $id) {
        expect(alFinto('POST', "/v1/crm/campi/{$id}/opzioni", ['nome' => ['it' => 'Nuova']], $anna)->status())->toBe(404);
    }

    riuscita(alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$campo['opzioni'][1]['id']}", null, $anna));

    expect(collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->firstWhere('id', 'persona.livello')['predefinito'])->toBeNull();
});

it('Campo.opzioni_archiviate: id, nome e archiviato_il delle opzioni tolte, dalla meno recente; [] se nessuna, null per gli altri campi (#2156)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Livello'], 'tipo' => 'elenco', 'opzioni' => [['nome' => ['it' => 'Alfa'], 'colore' => '#112233'], ['nome' => ['it' => 'Beta']], ['nome' => ['it' => 'Gamma']]]], $anna))->json('data');
    [$alfa, $beta, $gamma] = $campo['opzioni'];
    $campi = fn () => collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->keyBy('id');

    expect($campo['opzioni_archiviate'])->toBe([])
        ->and($campi()['persona.nome']['opzioni_archiviate'])->toBeNull();

    riuscita(alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$gamma['id']}", null, $anna));
    riuscita(alFinto('DELETE', "/v1/crm/campi/persona.livello/opzioni/{$alfa['id']}", null, $anna));
    $tolte = $campi()['persona.livello']['opzioni_archiviate'];

    expect(array_column($tolte, 'id'))->toContain($alfa['id'])->toContain($gamma['id'])->not->toContain($beta['id'])
        ->and(array_keys($tolte[0]))->toBe(['id', 'nome', 'archiviato_il'])
        ->and(array_column($campi()['persona.livello']['opzioni'], 'id'))->toBe([$beta['id']])
        ->and(json_encode($tolte))->not->toContain('colore')->not->toContain('posizione');
});

// Il corpo come lo legge il backoffice: il JSON sul filo, non i dati PHP di Http::fake (zr-crm sprint 41, #2171).
it('un `campi` mandato come oggetto è la mappa del JSON: valori scritti, mappa vuota senza valori, chiave «0» sconosciuta', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Nota'], 'tipo' => 'testo'], $anna))->json('data.chiave');

    // Un `(object) […]` è `{"nota":"Nuova"}` sul filo: non un array PHP da rifiutare.
    $id = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => (object) [$campo => 'Nuova']], $anna))->json('data.id');
    expect(alFinto('GET', "/v1/crm/persone/{$id}", null, $anna)->json('data.campi.'.$campo))->toBe('Nuova');

    // Una mappa vuota è `{}`: nessun valore, e il contatto non cambia.
    $vuota = riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => (object) []], $anna));
    expect($vuota->json('data.campi.'.$campo))->toBe('Nuova');

    // La chiave «0» è una chiave come un'altra: non c'è nessun campo che si chiami così.
    $zero = alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => (object) ['0' => 'x']], $anna);
    expect($zero->status())->toBe(422)
        ->and(collect($zero->json('errors'))->pluck('pointer')->all())->not->toContain('#/campi');
});

it('crm.*.elenca: ogni riga porta campi con i soli campi in elenco che hanno un valore; la ricerca no (#2169, CL.1, CL.2)', function (string $oggetto, string $percorso) {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => $oggetto, 'nome' => ['it' => 'Livello'], 'tipo' => 'testo', 'in_elenco' => true], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => $oggetto, 'nome' => ['it' => 'Nota'], 'tipo' => 'testo'], $anna));
    $pipeline = $oggetto === 'trattativa'
        ? riuscita(alFinto('POST', '/v1/crm/pipeline', ['nome' => 'Vendite', 'fasi' => [['nome' => 'Contatto', 'probabilita' => 10]]], $anna))->json('data.id')
        : null;
    $corpo = fn (string $nome) => $oggetto === 'trattativa' ? ['titolo' => $nome, 'pipeline_id' => $pipeline] : ['nome' => $nome];
    $id = riuscita(alFinto('POST', $percorso, $corpo('Rec 1') + ['campi' => (object) ['livello' => 'alto', 'nota' => 'riservata']], $anna))->json('data.id');
    $senza = riuscita(alFinto('POST', $percorso, $corpo('Rec 2'), $anna))->json('data.id');

    $righe = collect(riuscita(alFinto('GET', $percorso, null, $anna))->json('data'))->keyBy('id');

    // Una riga senza valori porta `{}` nel JSON (un oggetto, non una lista): lo dice il body grezzo, non il decode.
    $grezzo = riuscita(alFinto('GET', $percorso, null, $anna))->body();
    expect($grezzo)->toContain('"campi":{}')->and($grezzo)->not->toContain('"campi":[]');

    expect($righe[$id]['campi'])->toBe(['livello' => 'alto'])
        ->and($righe[$senza]['campi'])->toBe([])
        ->and(alFinto('GET', "{$percorso}/{$id}", null, $anna)->json('data.campi'))->toBe(['livello' => 'alto', 'nota' => 'riservata']);

    // La ricerca no.
    $ricerca = riuscita(alFinto('POST', "{$percorso}/ricerca", ['q' => 'Rec'], $anna));
    expect($ricerca->json('data.0'))->not->toHaveKey('campi');
})->with([['persona', '/v1/crm/persone'], ['organizzazione', '/v1/crm/organizzazioni'], ['trattativa', '/v1/crm/trattative']]);

it('al più 10 campi in elenco per oggetto: l\'undicesimo in crea, in modifica o nel ripristino è 409 limite_raggiunto con limite 10 (#2169, CL.3)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    foreach (range(1, 10) as $n) {
        riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => "Colonna {$n}"], 'tipo' => 'testo', 'in_elenco' => true], $anna));
    }

    $troppo = alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Di troppo'], 'tipo' => 'testo', 'in_elenco' => true], $anna);
    expect($troppo->status())->toBe(409)->and($troppo->json('codice'))->toBe('limite_raggiunto')->and($troppo->json('limite'))->toBe(10);

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Di troppo'], 'tipo' => 'testo'], $anna));
    $modifica = alFinto('PATCH', '/v1/crm/campi/persona.di_troppo', ['in_elenco' => true], $anna);
    expect($modifica->status())->toBe(409)->and($modifica->json('limite'))->toBe(10);

    // Chi è già in elenco si modifica; un altro oggetto ha il suo tetto.
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.colonna_2', ['in_elenco' => true, 'nome' => ['it' => 'Colonna due']], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'organizzazione', 'nome' => ['it' => 'Uno'], 'tipo' => 'testo', 'in_elenco' => true], $anna));

    // Eliminare libera il posto; il ripristino oltre il tetto è 409 e il campo resta eliminato; uscito un altro, entra.
    expect(alFinto('DELETE', '/v1/crm/campi/persona.colonna_1', null, $anna)->status())->toBe(204);
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.di_troppo', ['in_elenco' => true], $anna));
    $ripristino = alFinto('PATCH', '/v1/crm/campi/persona.colonna_1', ['archiviato' => false], $anna);
    expect($ripristino->status())->toBe(409)->and($ripristino->json('limite'))->toBe(10);
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.di_troppo', ['in_elenco' => false], $anna));
    expect(riuscita(alFinto('PATCH', '/v1/crm/campi/persona.colonna_1', ['archiviato' => false], $anna))->json('data.in_elenco'))->toBeTrue();
});

it('un testo_lungo non va in elenco: in_elenco true in crea o in modifica è 422 valore_non_ammesso su #/in_elenco; false e gli altri tipi passano (#2169, CL.5)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];

    $crea = alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Storia'], 'tipo' => 'testo_lungo', 'in_elenco' => true], $anna);
    expect($crea->status())->toBe(422)->and($crea->json('errors.0.pointer'))->toBe('#/in_elenco')->and($crea->json('errors.0.regola'))->toBe('valore_non_ammesso')
        ->and(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data.*.chiave'))->not->toContain('storia');

    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Storia'], 'tipo' => 'testo_lungo', 'in_elenco' => false], $anna));
    $modifica = alFinto('PATCH', '/v1/crm/campi/persona.storia', ['in_elenco' => true], $anna);
    expect($modifica->status())->toBe(422)->and($modifica->json('errors.0.pointer'))->toBe('#/in_elenco')->and($modifica->json('errors.0.regola'))->toBe('valore_non_ammesso');
    riuscita(alFinto('PATCH', '/v1/crm/campi/persona.storia', ['in_elenco' => false], $anna));
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Breve'], 'tipo' => 'testo', 'in_elenco' => true], $anna));
});

// #2693 (zr-crm #2691 M7, A1-A5): sensibile, genera_scadenza e avvisa di un campo «tuo». Che le risposte siano quelle del backoffice lo prova il suo FintoTest.
it('crm.campi: sensibile, genera_scadenza e avvisa si scrivono, tornano in elenca e hanno le regole del backoffice (A1-A5)', function () {
    [, $gettoni] = studioColCrm();
    $anna = $gettoni['anna'];
    $tipo = riuscita(alFinto('POST', '/v1/crm/scadenze/tipi', ['nome' => 'Certificato medico'], $anna))->json('data.id');
    $archiviato = riuscita(alFinto('POST', '/v1/crm/scadenze/tipi', ['nome' => 'Vecchio'], $anna))->json('data.id');
    riuscita(alFinto('PATCH', "/v1/crm/scadenze/tipi/{$archiviato}", ['stato' => 'archiviato'], $anna));

    $semplice = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Soprannome'], 'tipo' => 'testo'], $anna))->json('data');
    $certificato = riuscita(alFinto('POST', '/v1/crm/campi', [
        'oggetto' => 'persona', 'nome' => ['it' => 'Certificato medico'], 'tipo' => 'data', 'sensibile' => true, 'genera_scadenza' => ['tipo_id' => $tipo], 'avvisa' => true,
    ], $anna))->json('data');

    expect(array_intersect_key($semplice, array_flip(['sensibile', 'genera_scadenza', 'avvisa'])))->toBe(['sensibile' => false, 'genera_scadenza' => null, 'avvisa' => false])
        ->and($certificato)->toMatchArray(['sensibile' => true, 'genera_scadenza' => ['tipo_id' => $tipo], 'avvisa' => true]);

    $elenco = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $anna)->json('data'))->keyBy('id');
    expect($elenco['persona.cognome']['sensibile'])->toBeFalse()
        ->and($elenco['persona.cognome']['genera_scadenza'])->toBeNull()
        ->and($elenco[$certificato['id']]['genera_scadenza'])->toBe(['tipo_id' => $tipo]);

    $tolta = riuscita(alFinto('PATCH', "/v1/crm/campi/{$certificato['id']}", ['genera_scadenza' => null, 'avvisa' => false], $anna));
    expect($tolta->json('data.genera_scadenza'))->toBeNull()->and($tolta->json('data.avvisa'))->toBeFalse();

    $nonData = alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Nota breve'], 'tipo' => 'testo', 'genera_scadenza' => ['tipo_id' => $tipo]], $anna);
    $nonDataAvvisa = alFinto('PATCH', "/v1/crm/campi/{$semplice['id']}", ['avvisa' => true], $anna);
    $tipoArchiviato = alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Scade'], 'tipo' => 'data', 'genera_scadenza' => ['tipo_id' => $archiviato]], $anna);
    $tipoVuoto = alFinto('PATCH', "/v1/crm/campi/{$certificato['id']}", ['genera_scadenza' => []], $anna);
    $standard = alFinto('PATCH', '/v1/crm/campi/persona.cognome', ['sensibile' => true], $anna);

    expect($nonData->status())->toBe(422)->and($nonData->json('errors.0.pointer'))->toBe('#/genera_scadenza')->and($nonData->json('errors.0.regola'))->toBe('campo_vietato')
        ->and($nonDataAvvisa->status())->toBe(422)->and($nonDataAvvisa->json('errors.0.pointer'))->toBe('#/avvisa')
        ->and($tipoArchiviato->status())->toBe(422)->and($tipoArchiviato->json('errors.0.pointer'))->toBe('#/genera_scadenza/tipo_id')
        ->and($tipoVuoto->status())->toBe(422)
        ->and($standard->status())->toBe(422)->and($standard->json('errors.0.regola'))->toBe('campo_estraneo');
});

// #2694 (zr-crm #2691 M7, B1-B3): i valori di un campo «sensibile» li vedono solo il proprietario e gli amministratori. Che sia come nel backoffice lo prova il suo FintoTest.
it('crm.persone: la chiave di un campo sensibile manca per un membro in ogni risposta, e la cronologia non ha i valori per nessuno (B1, B2)', function () {
    [, $gettoni] = studioColCrm();
    ['anna' => $anna, 'bruno' => $bruno, 'carla' => $carla] = $gettoni;
    $sensibile = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Pressione'], 'tipo' => 'numero', 'sensibile' => true, 'in_elenco' => true], $anna))->json('data.chiave');
    $normale = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Soprannome'], 'tipo' => 'testo', 'in_elenco' => true], $anna))->json('data.chiave');
    $id = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => [$sensibile => 120, $normale => 'Giuli']], $anna))->json('data.id');
    riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => [$sensibile => 135]], $anna));

    foreach (['anna' => $anna, 'bruno' => $bruno] as $token) {
        expect(alFinto('GET', "/v1/crm/persone/{$id}", null, $token)->json("data.campi.{$sensibile}"))->toBe(135)
            ->and(alFinto('GET', '/v1/crm/persone', null, $token)->json("data.0.campi.{$sensibile}"))->toBe(135);
    }

    $risposte = [
        alFinto('GET', "/v1/crm/persone/{$id}", null, $carla), alFinto('GET', '/v1/crm/persone', null, $carla),
        alFinto('PATCH', "/v1/crm/persone/{$id}", ['cognome' => 'Rossi'], $carla), alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco', 'campi' => [$normale => 'Marcolino']], $carla),
    ];

    foreach ($risposte as $risposta) {
        expect($risposta->status())->toBeLessThan(300, $risposta->body())->and($risposta->body())->not->toContain($sensibile);
    }

    expect(alFinto('GET', "/v1/crm/persone/{$id}", null, $carla)->json("data.campi.{$normale}"))->toBe('Giuli');

    foreach ([$anna, $bruno, $carla] as $token) {
        $voci = collect(alFinto('GET', "/v1/crm/persone/{$id}/cronologia", null, $token)->json('data'))->pluck('campi')->flatten(1)->where('campo', "campi.{$sensibile}");
        expect($voci)->not->toBeEmpty()->and($voci->every(fn (array $voce) => $voce === ['campo' => "campi.{$sensibile}"]))->toBeTrue();
    }

    $scrittura = alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco', 'campi' => [$sensibile => 'x']], $carla);
    expect($scrittura->status())->toBe(422)->and($scrittura->json('errors.0.pointer'))->toBe("#/campi/{$sensibile}")->and($scrittura->json('errors.0.regola'))->toBe('campo_estraneo');

    // Un campo reso «sensibile» dopo aver scritto i valori: la cronologia che c'era non porta più prima e dopo.
    $peso = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Peso'], 'tipo' => 'numero'], $anna));
    riuscita(alFinto('PATCH', "/v1/crm/persone/{$id}", ['campi' => [$peso->json('data.chiave') => 70]], $anna));
    riuscita(alFinto('PATCH', "/v1/crm/campi/persona.{$peso->json('data.chiave')}", ['sensibile' => true], $anna));

    foreach ([$anna, $carla] as $token) {
        $voci = collect(alFinto('GET', "/v1/crm/persone/{$id}/cronologia", null, $token)->json('data'))->pluck('campi')->flatten(1)->where('campo', "campi.{$peso->json('data.chiave')}");
        expect($voci)->not->toBeEmpty()->and($voci->every(fn (array $voce) => $voce === ['campo' => "campi.{$peso->json('data.chiave')}"]))->toBeTrue();
    }
});

// #2696, opzione A (zr-pm, 2/11): la scadenza nata da un campo sensibile ha la data nascosta a un membro. Che sia come nel backoffice lo prova il suo FintoTest.
it('crm.scadenze: la data di una scadenza nata da un campo sensibile è null per un membro, che non la cambia, e filtri, ordine e riepilogo non la rivelano', function () {
    [, $gettoni] = studioColCrm();
    ['anna' => $anna, 'carla' => $carla] = $gettoni;
    $tipo = riuscita(alFinto('POST', '/v1/crm/scadenze/tipi', ['nome' => 'Certificato medico'], $anna))->json('data.id');
    $campo = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Certificato'], 'tipo' => 'data', 'sensibile' => true, 'genera_scadenza' => ['tipo_id' => $tipo]], $anna))->json('data.chiave');
    $data = now()->addDays(10)->format('Y-m-d');
    $persona = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia', 'campi' => [$campo => $data]], $anna))->json('data.id');
    $scadenza = alFinto('GET', "/v1/crm/scadenze?persona_id={$persona}", null, $anna)->json('data.0.id');

    expect(alFinto('GET', "/v1/crm/scadenze/{$scadenza}", null, $anna)->json('data.scade_il'))->toBe($data);

    $mostrata = alFinto('GET', "/v1/crm/scadenze/{$scadenza}", null, $carla);
    expect($mostrata->json('data.scade_il'))->toBeNull()->and($mostrata->json('data.prossimo_preavviso_il'))->toBeNull()->and($mostrata->json('data.stato'))->not->toBeNull();

    // Per un membro la data è la più lontana: il riepilogo non la conta in nessuna fascia; `entro` la include solo per lo stato (in preavviso o scaduta, #2952) e il riepilogo la conta a parte.
    $inPreavviso = $mostrata->json('data.stato') === 'in_preavviso';
    $righe = alFinto('GET', '/v1/crm/scadenze?entro='.now()->addDays(15)->format('Y-m-d'), null, $carla)->json('data');
    expect(array_column($righe, 'id'))->toBe($inPreavviso ? [$scadenza] : [])
        ->and(array_unique(array_column($righe, 'scade_il')))->toBe($inPreavviso ? [null] : [])
        ->and(alFinto('GET', '/v1/crm/scadenze/riepilogo', null, $carla)->json('data.entro_30'))->toBe(0)
        ->and(alFinto('GET', '/v1/crm/scadenze/riepilogo', null, $carla)->json('data.riservate_in_preavviso'))->toBe($inPreavviso ? 1 : 0)
        ->and(alFinto('GET', '/v1/crm/scadenze/riepilogo', null, $anna)->json('data.riservate_in_preavviso'))->toBe(0)
        ->and(alFinto('GET', '/v1/crm/scadenze/riepilogo', null, $anna)->json('data.entro_30'))->toBe(1)
        ->and(alFinto('PATCH', "/v1/crm/scadenze/{$scadenza}", ['scade_il' => $data], $carla)->status())->toBe(403)
        ->and(alFinto('POST', "/v1/crm/scadenze/{$scadenza}/rinnovo", ['scade_il' => $data], $carla)->status())->toBe(403)
        ->and(alFinto('POST', "/v1/crm/scadenze/{$scadenza}/chiusura", ['motivo' => 'x'], $carla)->status())->toBe(403);

    riuscita(alFinto('POST', "/v1/crm/scadenze/{$scadenza}/chiusura", ['motivo' => 'consegnato'], $anna));
    expect(alFinto('GET', "/v1/crm/persone/{$persona}/cronologia", null, $anna)->body())->not->toContain($data)->not->toContain('consegnato');
});

// #2695 (zr-crm #2691 Q5, C1-C4): avvisi in mostra e in elenca. Che sia come nel backoffice lo prova il suo FintoTest.
it('crm.persone: avvisi dice quali campi data con avvisa mancano o sono scaduti, uguale per i tre ruoli e anche per un campo sensibile (C1-C4)', function () {
    [, $gettoni] = studioColCrm();
    ['anna' => $anna, 'carla' => $carla] = $gettoni;
    $certificato = riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Certificato'], 'tipo' => 'data', 'avvisa' => true, 'sensibile' => true], $anna))->json('data.chiave');
    riuscita(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => 'Senza avviso'], 'tipo' => 'data'], $anna));
    $senza = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Giulia'], $anna));
    $scaduto = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Marco', 'campi' => [$certificato => '2020-01-01']], $anna));
    $valido = riuscita(alFinto('POST', '/v1/crm/persone', ['nome' => 'Anna', 'campi' => [$certificato => '2999-01-01']], $anna));

    expect($senza->json('data.avvisi'))->toBe([['campo' => $certificato, 'motivo' => 'manca']])
        ->and($scaduto->json('data.avvisi'))->toBe([['campo' => $certificato, 'motivo' => 'scaduto']])
        ->and($valido->json('data.avvisi'))->toBe([]);

    foreach ([$anna, $carla] as $token) {
        $righe = collect(alFinto('GET', '/v1/crm/persone', null, $token)->json('data'))->keyBy('id');

        expect($righe[$scaduto->json('data.id')]['avvisi'])->toBe([['campo' => $certificato, 'motivo' => 'scaduto']])
            ->and($righe[$valido->json('data.id')]['avvisi'])->toBe([])
            ->and(alFinto('GET', '/v1/crm/persone/'.$senza->json('data.id'), null, $token)->json('data.avvisi'))->toBe([['campo' => $certificato, 'motivo' => 'manca']]);
    }
});

it('«Professione» è uno standard dei contatti accanto a ruolo, il suo nome è preso, e il CSV dei contatti ha la colonna dopo ruolo (#2713, T4.1, T4.2)', function () {
    [, $gettoni] = studioColCrm();
    $professione = collect(alFinto('GET', '/v1/crm/campi?oggetto=persona', null, $gettoni['anna'])->json('data'))->keyBy('chiave')['professione'];

    expect(array_intersect_key($professione, array_flip(['origine', 'tipo', 'visibilita', 'sezione_id', 'posizione', 'indispensabile', 'in_campi'])))
        ->toBe(['origine' => 'standard', 'tipo' => 'testo', 'visibilita' => 'visibile', 'sezione_id' => 'persona.lavoro', 'posizione' => 2, 'indispensabile' => false, 'in_campi' => false])
        ->and($professione['nome'])->toBe(['it' => 'Professione', 'en' => 'Profession', 'es' => 'Profesión'])
        ->and(esito(alFinto('POST', '/v1/crm/campi', ['oggetto' => 'persona', 'nome' => ['it' => ' PROFESSIONE '], 'tipo' => 'testo'], $gettoni['anna'])))->toBe([422, 'dati_non_validi']);

    alFinto('POST', '/v1/crm/persone', ['nome' => 'Anna', 'cognome' => 'Rossi', 'ruolo' => 'Direttrice', 'professione' => 'Avvocata'], $gettoni['anna']);
    $righe = array_map(fn (string $riga) => str_getcsv($riga, escape: ''), preg_split('/\r\n/', trim(ltrim(alFinto('GET', '/v1/crm/persone/esportazione', null, $gettoni['anna'])->body(), "\xEF\xBB\xBF")), -1, PREG_SPLIT_NO_EMPTY));
    $colonne = array_combine($righe[0], $righe[1]);

    expect(array_slice($righe[0], 0, 6))->toBe(['id', 'nome', 'cognome', 'ruolo', 'professione', 'stato'])
        ->and(array_intersect_key($colonne, array_flip(['ruolo', 'professione'])))->toBe(['ruolo' => 'Direttrice', 'professione' => 'Avvocata']);
});
