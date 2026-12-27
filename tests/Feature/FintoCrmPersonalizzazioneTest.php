<?php

use Zeiras\Auth\Testing\BackofficeFinto;

/** Il valore com'è: la guardia «nessun segreto» prende un nome con «chiave» seguito da un testo fra virgolette per una chiave scritta nel file, e qui sono dati di prova. */
function crmValore(string $valore): string
{
    return $valore;
}

// La personalizzazione del CRM nel finto (P1 #2638-#2641, P2 #2674-#2676): ciò che un frontend vede dal suo lato. Che le risposte e gli
// errori siano quelli del backoffice lo prova il suo FintoTest (confronta finto e backoffice sulle stesse chiamate).

it('un workspace che non ha scelto ha il pack generico: tutte le funzioni accese tranne documenti e beni, la barra intera, 78 testi, quattro passi da fare e «Benvenuto» da mostrare', function () {
    [, $gettoni] = studioColCrm();

    $mostra = alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['carla']);

    expect($mostra->status())->toBe(200)
        ->and($mostra->json('data'))->toBe([
            'pack' => ['chiave' => crmValore('generico'), 'versione' => 1, 'variante' => null],
            'tipo_cliente_predefinito' => 'persona',
            'barra' => ['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'catalogo', 'preventivi', 'incassi', 'scadenze', 'impostazioni'],
            'installata_il' => null,
            'installabile' => true,
        ]);

    $funzioni = collect(alFinto('GET', '/v1/crm/funzioni', null, $gettoni['carla'])->json('data'))->keyBy('chiave');

    expect($funzioni->keys()->all())->toBe(['clienti', 'pipeline', 'attivita', 'lead', 'catalogo', 'preventivi', 'acquisti', 'incassi', 'scadenze', 'documenti', 'beni'])
        ->and($funzioni->where('attivo', false)->keys()->all())->toBe(['documenti', 'beni'])
        ->and($funzioni->where('sempre_attiva', true)->keys()->all())->toBe(['clienti', 'pipeline', 'attivita'])
        ->and($funzioni['incassi'])->toBe(['chiave' => crmValore('incassi'), 'attivo' => true, 'sempre_attiva' => false, 'richiede' => ['acquisti'], 'dati_presenti' => false]);

    $vocabolario = alFinto('GET', '/v1/crm/vocabolario', null, $gettoni['carla']);

    expect($vocabolario->json('data'))->toHaveCount(78)
        ->and($vocabolario->json('data.0'))->toBe(['chiave' => crmValore('barra.dashboard'), 'testo' => 'Panoramica', 'testi' => ['it' => 'Panoramica', 'en' => 'Overview', 'es' => 'Resumen'], 'personalizzato' => false]);

    $passi = alFinto('GET', '/v1/crm/primi-passi', null, $gettoni['carla'])->json('data');

    expect(array_column($passi, 'chiave'))->toBe(['primo_prodotto', 'primi_clienti', 'primo_potenziale_cliente', 'prima_attivita'])
        ->and(array_unique(array_column($passi, 'stato')))->toBe(['da_fare'])
        ->and($passi[0])->toBe(['chiave' => crmValore('primo_prodotto'), 'stato' => 'da_fare', 'fatto_il' => null, 'azione' => 'catalogo.prima_voce']);
});

it('i pacchetti: l\'elenco e l\'anteprima del generico nella lingua della persona, un pacchetto che non c\'è è 404', function () {
    [, $gettoni] = studioColCrm();

    $elenco = alFinto('GET', '/v1/crm/personalizzazioni', null, $gettoni['carla']);

    expect($elenco->status())->toBe(200)
        ->and(array_column($elenco->json('data'), 'chiave'))->toBe([crmValore('generico'), crmValore('personal_trainer')])
        ->and($elenco->json('data.0'))->toBe(['chiave' => crmValore('generico'), 'nome' => 'Generico', 'descrizione' => "Il CRM com'è: contatti, aziende, trattative, attività, catalogo, preventivi e scadenze, senza un settore.", 'versione' => 1, 'varianti' => []])
        ->and($elenco->json('data.1'))->toMatchArray(['chiave' => crmValore('personal_trainer'), 'nome' => 'Personal trainer', 'versione' => 1, 'varianti' => []]);

    $anteprima = alFinto('GET', '/v1/crm/personalizzazioni/generico', null, $gettoni['carla']);

    expect($anteprima->status())->toBe(200)
        ->and($anteprima->json('data.anteprima.vocabolario_chiavi'))->toBe([])
        ->and($anteprima->json('data.anteprima.funzioni_attive'))->toBe(['clienti', 'pipeline', 'attivita', 'lead', 'catalogo', 'preventivi', 'acquisti', 'incassi', 'scadenze'])
        ->and($anteprima->json('data.anteprima.primi_passi'))->toBe(['primo_prodotto', 'primi_clienti', 'primo_potenziale_cliente', 'prima_attivita']);

    expect(alFinto('GET', '/v1/crm/personalizzazioni/palestra', null, $gettoni['carla'])->status())->toBe(404);
});

it('l\'installazione: solo proprietario e amministratore, 201 con Location, una sola per workspace (409) e Benvenuto chiuso', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();

    expect(alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['carla'])->json('codice'))->toBe('permesso_negato');

    $fuori = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'palestra'], $gettoni['anna']);
    $variante = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico', 'variante' => 'uno'], $gettoni['anna']);

    expect($fuori->status())->toBe(422)
        ->and($fuori->json('errors.0.pointer'))->toBe('#/pack')
        ->and($fuori->json('errors.0.regola'))->toBe('valore_non_ammesso')
        ->and($variante->status())->toBe(422)
        ->and($variante->json('errors.0.pointer'))->toBe('#/variante');

    $fatta = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['bruno'], null, ['Idempotency-Key' => crmValore('installa-1')]);

    expect($fatta->status())->toBe(201)
        ->and($fatta->header('Location'))->toBe('/v1/crm/personalizzazione')
        ->and($fatta->json('data'))->toBe(['pack' => ['chiave' => crmValore('generico'), 'versione' => 1, 'variante' => null], 'installata_il' => now()->toImmutable()->startOfMillisecond()->format('Y-m-d\TH:i:s.v\Z'), 'pipeline_archiviate' => []]);

    // La stessa chiave dà la stessa risposta; un'altra chiave è il 409.
    $ancora = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['bruno'], null, ['Idempotency-Key' => crmValore('installa-1')]);
    $altra = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['anna']);

    expect($ancora->status())->toBe(201)
        ->and($altra->status())->toBe(409)
        ->and($altra->json('codice'))->toBe('pacchetto_gia_installato');

    $mostra = alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['carla']);

    expect($mostra->json('data.installabile'))->toBeFalse()
        ->and($mostra->json('data.installata_il'))->toBe($fatta->json('data.installata_il'));
});

it('con dei dati nel CRM il pacchetto non si installa (409), e il primo passo di quei dati è fatto', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();

    expect(alFinto('POST', '/v1/crm/persone', ['nome' => 'Marta'], $gettoni['anna'])->status())->toBe(201);

    $rifiutata = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['anna']);
    $mostra = alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna']);
    $funzioni = collect(alFinto('GET', '/v1/crm/funzioni', null, $gettoni['anna'])->json('data'))->keyBy('chiave');
    $passi = collect(alFinto('GET', '/v1/crm/primi-passi', null, $gettoni['anna'])->json('data'))->keyBy('chiave');

    expect($rifiutata->status())->toBe(409)
        ->and($rifiutata->json('codice'))->toBe('personalizzazione_con_dati')
        ->and($mostra->json('data.installabile'))->toBeFalse()
        ->and($mostra->json('data.installata_il'))->toBeNull()
        ->and($funzioni['clienti']['dati_presenti'])->toBeTrue()
        ->and($funzioni['pipeline']['dati_presenti'])->toBeFalse()
        ->and($passi['primi_clienti']['stato'])->toBe('fatto')
        ->and($passi['primi_clienti']['fatto_il'])->toBe(now()->toImmutable()->startOfMillisecond()->format('Y-m-d\TH:i:s.v\Z'))
        ->and($passi['primo_prodotto']['stato'])->toBe('da_fare');

    // Un passo già fatto resta fatto: saltarlo è 200 senza scrivere.
    $salta = alFinto('PATCH', '/v1/crm/primi-passi/primi_clienti', ['stato' => 'saltato'], $gettoni['anna']);

    expect($salta->status())->toBe(200)->and($salta->json('data.stato'))->toBe('fatto');
});

it('le funzioni: nessuna cascata, le vincolate sono 409, la barra e i passi seguono quelle accese', function () {
    [, $gettoni] = studioColCrm();
    $modifica = fn (string $funzione, mixed $attivo, string $chi = 'anna') => alFinto('PATCH', "/v1/crm/funzioni/{$funzione}", ['attivo' => $attivo], $gettoni[$chi]);

    expect($modifica('catalogo', false)->json('codice'))->toBe('funzione_vincolata')        // preventivi e acquisti lo richiedono
        ->and($modifica('clienti', false)->json('codice'))->toBe('funzione_vincolata')      // sempre attiva
        ->and($modifica('documenti', true)->status())->toBe(200)                            // non richiede niente
        ->and($modifica('catalogo', true)->status())->toBe(200)                             // lo stesso valore: 200 senza scrivere
        ->and($modifica('clienti', true)->status())->toBe(200)                              // anche una sempre attiva: il valore uguale vince sul vincolo
        ->and($modifica('catalogo', false, 'carla')->json('codice'))->toBe('permesso_negato')
        ->and($modifica('magia', false)->status())->toBe(404)
        ->and(alFinto('PATCH', '/v1/crm/funzioni/magia', [], $gettoni['anna'])->status())->toBe(404)      // il 404 viene prima del corpo
        ->and(alFinto('PATCH', '/v1/crm/funzioni/catalogo', [], $gettoni['carla'])->json('codice'))->toBe('permesso_negato');   // il 403 viene prima del corpo

    $testo = $modifica('scadenze', 'false');

    expect($testo->status())->toBe(422)->and($testo->json('errors.0.pointer'))->toBe('#/attivo');

    foreach (['incassi', 'acquisti', 'preventivi', 'catalogo'] as $funzione) {
        expect($modifica($funzione, false)->json('data.attivo'))->toBeFalse();
    }

    expect($modifica('preventivi', true)->json('codice'))->toBe('funzione_vincolata');      // il catalogo è spento

    $mostra = alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['carla']);
    $passi = alFinto('GET', '/v1/crm/primi-passi', null, $gettoni['carla'])->json('data');

    expect($mostra->json('data.barra'))->toBe(['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'scadenze', 'impostazioni'])
        ->and(array_column($passi, 'chiave'))->toBe(['primi_clienti', 'primo_potenziale_cliente', 'prima_attivita']);

    // Chi riaccende da sé, in ordine.
    expect($modifica('catalogo', true)->json('data.attivo'))->toBeTrue()
        ->and($modifica('preventivi', true)->json('data.attivo'))->toBeTrue()
        ->and(alFinto('GET', '/v1/crm/primi-passi', null, $gettoni['carla'])->json('data.0.chiave'))->toBe('primo_prodotto');
});

it('il vocabolario: una rinomina vince sul pack in tutte e tre le lingue, null la toglie, e gli errori sono tutti insieme e non scrivono niente', function () {
    [, $gettoni] = studioColCrm();
    $modifica = fn (array $corpo, string $chi = 'anna') => alFinto('PATCH', '/v1/crm/vocabolario', $corpo, $gettoni[$chi]);

    $fatta = $modifica(['barra.clienti' => ['it' => ' Soci ', 'en' => 'Members', 'es' => 'Socios']]);
    $soci = collect($fatta->json('data'))->firstWhere('chiave', 'barra.clienti');

    expect($fatta->status())->toBe(200)
        ->and($fatta->json('data'))->toHaveCount(78)
        ->and($soci)->toBe(['chiave' => crmValore('barra.clienti'), 'testo' => 'Soci', 'testi' => ['it' => 'Soci', 'en' => 'Members', 'es' => 'Socios'], 'personalizzato' => true]);

    // Il testo è nella lingua della persona del gettone (italiano), le tre lingue sono in `testi`; la rinomina la vede anche un membro.
    $letta = collect(alFinto('GET', '/v1/crm/vocabolario', null, $gettoni['carla'])->json('data'))->firstWhere('chiave', 'barra.clienti');

    expect($letta['testo'])->toBe('Soci')->and($letta['testi']['en'])->toBe('Members');

    // Una chiave buona accanto alle sbagliate: tutto o niente, non se ne scrive nessuna.
    $rifiutata = $modifica(['barra.catalogo' => ['it' => 'Prodotti', 'en' => 'Products', 'es' => 'Productos'], 'barra.aziende' => ['it' => 'Ditte', 'en' => str_repeat('x', 201)], 'barra.inesistente' => ['it' => 'x', 'en' => 'x', 'es' => 'x'], 'barra.da_fare' => ['it' => 'Fare', 'en' => 'Do', 'es' => 'Hacer', 'fr' => 'Faire']]);

    expect($rifiutata->status())->toBe(422)
        ->and(array_map(fn (array $errore) => [$errore['pointer'], $errore['regola']], $rifiutata->json('errors')))->toBe([
            ['#/barra.aziende/en', 'troppo_lungo'],
            ['#/barra.aziende/es', 'obbligatorio'],
            ['#/barra.inesistente', 'campo_estraneo'],
            ['#/barra.da_fare/fr', 'campo_estraneo'],
        ]);

    $dopo = collect(alFinto('GET', '/v1/crm/vocabolario', null, $gettoni['carla'])->json('data'));

    expect($dopo->firstWhere('chiave', 'barra.catalogo')['personalizzato'])->toBeFalse()
        ->and($dopo->firstWhere('chiave', 'barra.aziende')['personalizzato'])->toBeFalse()
        ->and($dopo->firstWhere('chiave', 'barra.da_fare')['personalizzato'])->toBeFalse();

    $tolta = $modifica(['barra.clienti' => null]);

    expect(collect($tolta->json('data'))->firstWhere('chiave', 'barra.clienti')['personalizzato'])->toBeFalse()
        ->and($modifica([])->json('errors.0.pointer'))->toBe('#')
        ->and($modifica(['barra.clienti' => null], 'carla')->json('codice'))->toBe('permesso_negato');
});

it('i primi passi: si salta e si riporta a da_fare, fatto non si scrive (422), un passo che non c\'è o con la funzione spenta è 404', function () {
    [, $gettoni] = studioColCrm();
    $modifica = fn (string $passo, array $corpo, string $chi = 'anna') => alFinto('PATCH', "/v1/crm/primi-passi/{$passo}", $corpo, $gettoni[$chi]);

    $salta = $modifica('primo_prodotto', ['stato' => 'saltato']);

    expect($salta->status())->toBe(200)
        ->and($salta->json('data'))->toBe(['chiave' => crmValore('primo_prodotto'), 'stato' => 'saltato', 'fatto_il' => null, 'azione' => 'catalogo.prima_voce'])
        ->and($modifica('primo_prodotto', ['stato' => 'da_fare'])->json('data.stato'))->toBe('da_fare');

    $fatto = $modifica('primo_prodotto', ['stato' => 'fatto']);

    expect($fatto->status())->toBe(422)
        ->and($fatto->json('errors.0.pointer'))->toBe('#/stato')
        ->and($modifica('primo_prodotto', ['stato' => 'saltato'], 'carla')->json('codice'))->toBe('permesso_negato')
        ->and($modifica('ultimo_passo', ['stato' => 'saltato'])->status())->toBe(404)
        ->and($modifica('ultimo_passo', [])->status())->toBe(404)                                    // il 404 viene prima del corpo
        ->and($modifica('primo_prodotto', [], 'carla')->json('codice'))->toBe('permesso_negato');    // il 403 viene prima del corpo

    foreach (['incassi', 'acquisti', 'preventivi', 'catalogo'] as $funzione) {
        alFinto('PATCH', "/v1/crm/funzioni/{$funzione}", ['attivo' => false], $gettoni['anna']);
    }

    expect($modifica('primo_prodotto', ['stato' => 'saltato'])->status())->toBe(404);
});

it('i testi seguono la lingua della persona del gettone: per una persona spagnola il pacchetto e il vocabolario escono in spagnolo', function () {
    $finto = BackofficeFinto::attiva();
    $eva = $finto->persona('eva@example.com', PASSWORD, 'Eva', lingua: 'es');
    $studio = $finto->workspace('Estudio', $eva);
    $finto->attivaApp($studio, 'crm');
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('eva@example.com')['gettone']['gettone'])->json('data.gettone');

    $pacchetto = alFinto('GET', '/v1/crm/personalizzazioni', null, $gettone)->json('data.0');
    $dashboard = collect(alFinto('GET', '/v1/crm/vocabolario', null, $gettone)->json('data'))->firstWhere('chiave', 'barra.dashboard');

    expect($pacchetto['nome'])->toBe('General')
        ->and($pacchetto['descrizione'])->toStartWith('El CRM tal cual')
        ->and($dashboard['testo'])->toBe('Resumen')
        ->and($dashboard['testi']['it'])->toBe('Panoramica');
});

it('il pacchetto personal_trainer: l\'anteprima dice i nomi e le chiavi, e l\'installazione scrive pipeline, motivi, tipi di scadenza e catalogo in bozza (#2680)', function () {
    [, $gettoni] = studioColCrm();

    $anteprima = alFinto('GET', '/v1/crm/personalizzazioni/personal_trainer', null, $gettoni['carla'])->json('data.anteprima');

    expect($anteprima['vocabolario_chiavi'])->toHaveCount(34)
        ->and($anteprima['pipeline'])->toBe(['Potenziali clienti', 'Personal training'])
        ->and($anteprima['campi'])->toBe([])
        ->and($anteprima['catalogo_bozza'])->toHaveCount(9)->and($anteprima['catalogo_bozza'][8])->toBe('Lezione di prova')
        ->and($anteprima['tipi_scadenza'])->toBe(['Certificato medico', 'Fine abbonamento', 'Tesseramento', 'Pacchetto in scadenza'])
        ->and($anteprima['funzioni_attive'])->toBe(['clienti', 'pipeline', 'attivita', 'lead', 'catalogo', 'acquisti', 'incassi', 'scadenze', 'documenti'])
        ->and($anteprima['barra'])->toBe(['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'catalogo', 'incassi', 'scadenze'])
        ->and($anteprima['primi_passi'])->toBe(['primo_prodotto', 'primi_clienti', 'primo_potenziale_cliente', 'prima_attivita'])
        ->and($anteprima['pipeline_dettaglio'][0])->toBe(['pipeline' => 'Potenziali clienti', 'nome' => 'Lead', 'probabilita' => 10, 'esempio' => ['titolo' => 'Lead', 'riga' => '10%', 'probabilita' => 10]])
        ->and(array_column($anteprima['catalogo_dettaglio'], 'nome'))->toBe($anteprima['catalogo_bozza'])
        ->and(array_column($anteprima['catalogo_dettaglio'], 'sottotitolo'))->toContain('Abbonamento')->toContain('Servizio · 60 minuti')
        ->and(array_keys($anteprima['catalogo_dettaglio'][0]))->toBe(['nome', 'sottotitolo', 'tipo', 'durata_minuti'])
        ->and(array_column($anteprima['catalogo_dettaglio'], 'tipo'))->toContain('servizio')->toContain('abbonamento')
        ->and(array_column($anteprima['catalogo_dettaglio'], 'durata_minuti'))->toContain(60)->toContain(null);

    $fatta = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna']);
    expect($fatta->status())->toBe(201)->and($fatta->json('data.pack.chiave'))->toBe('personal_trainer');

    $pipeline = collect(alFinto('GET', '/v1/crm/pipeline', null, $gettoni['anna'])->json('data'));
    $motivi = collect(alFinto('GET', '/v1/crm/motivi', null, $gettoni['anna'])->json('data'));
    $tipi = collect(alFinto('GET', '/v1/crm/scadenze/tipi', null, $gettoni['anna'])->json('data'));
    $catalogo = collect(alFinto('GET', '/v1/crm/catalogo', null, $gettoni['anna'])->json('data'));
    $funzioni = collect(alFinto('GET', '/v1/crm/funzioni', null, $gettoni['anna'])->json('data'))->pluck('attivo', 'chiave');
    $vocabolario = collect(alFinto('GET', '/v1/crm/vocabolario', null, $gettoni['anna'])->json('data'))->firstWhere('chiave', 'catalogo.titolo');

    expect($pipeline->pluck('nome')->all())->toBe(['Potenziali clienti', 'Personal training'])
        ->and($motivi->pluck('nome')->all())->toBe(['Prezzo', 'Distanza', 'Orari', 'Non si è presentato alla prova', 'Ha scelto un altro personal trainer'])
        ->and($tipi->pluck('nome')->all())->toEqualCanonicalizing(['Certificato medico', 'Fine abbonamento', 'Tesseramento', 'Pacchetto in scadenza'])
        ->and($catalogo)->toHaveCount(9)
        ->and($catalogo->pluck('stato')->unique()->all())->toBe(['bozza'])
        ->and($funzioni['preventivi'])->toBeFalse()->and($funzioni['documenti'])->toBeTrue()
        ->and($vocabolario['testo'])->toBe('Pacchetti e abbonamenti')->and($vocabolario['personalizzato'])->toBeFalse();
});

/** Il corpo della pipeline di partenza di prova (#2707). Un finto per test: una seconda `studioColCrm()` non risponderebbe più. */
function pipelineDiPartenzaDiProva(): array
{
    return ['nome' => 'Pipeline', 'fasi' => [['nome' => 'Uno', 'probabilita' => 10], ['nome' => 'Due', 'probabilita' => 50]]];
}

it('la pipeline di partenza intatta si archivia all\'installazione di un pacchetto con pipeline (#2707)', function () {
    $corpo = pipelineDiPartenzaDiProva();
    [, $gettoni] = studioColCrm();
    $partenza = alFinto('POST', '/v1/crm/pipeline/partenza', $corpo, $gettoni['anna'])->json('data');
    expect(alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.installabile'))->toBeTrue();

    $fatta = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna']);

    expect($fatta->status())->toBe(201)
        ->and($fatta->json('data.pipeline_archiviate'))->toBe([['id' => $partenza['id'], 'nome' => 'Pipeline']])
        ->and(array_column(alFinto('GET', '/v1/crm/pipeline', null, $gettoni['anna'])->json('data'), 'nome'))->toBe(['Potenziali clienti', 'Personal training'])
        ->and(array_column(alFinto('GET', '/v1/crm/pipeline?archiviate=true', null, $gettoni['anna'])->json('data'), 'id'))->toBe([$partenza['id']]);

});

it('il pacchetto generico non porta pipeline: non archivia niente (#2707)', function () {
    $corpo = pipelineDiPartenzaDiProva();
    [, $gettoni] = studioColCrm();
    $partenza = alFinto('POST', '/v1/crm/pipeline/partenza', $corpo, $gettoni['anna'])->json('data');
    $generico = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'generico'], $gettoni['anna']);

    expect($generico->status())->toBe(201)->and($generico->json('data.pipeline_archiviate'))->toBe([])
        ->and(alFinto('GET', "/v1/crm/pipeline/{$partenza['id']}", null, $gettoni['anna'])->json('data.archiviata_il'))->toBeNull();

});

it('una pipeline creata dalla persona blocca l\'installazione: il CRM non è vuoto (#2707)', function () {
    $corpo = pipelineDiPartenzaDiProva();
    [, $gettoni] = studioColCrm();
    alFinto('POST', '/v1/crm/pipeline', $corpo, $gettoni['anna']);
    $rifiutata = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna']);

    expect(alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.installabile'))->toBeFalse()
        ->and($rifiutata->status())->toBe(409)->and($rifiutata->json('codice'))->toBe('personalizzazione_con_dati');

});

it('una pipeline di partenza toccata (una fase rinominata) blocca; lo stesso nome riscritto non cambia niente (#2707)', function () {
    $corpo = pipelineDiPartenzaDiProva();
    [, $gettoni] = studioColCrm();
    $partenza = alFinto('POST', '/v1/crm/pipeline/partenza', $corpo, $gettoni['anna'])->json('data');
    alFinto('PATCH', "/v1/crm/pipeline/{$partenza['id']}", ['nome' => 'Pipeline'], $gettoni['anna']);
    expect(alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.installabile'))->toBeTrue();

    alFinto('PATCH', '/v1/crm/fasi/'.$partenza['fasi'][0]['id'], ['nome' => 'Primo'], $gettoni['anna']);
    $toccata = alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna']);

    expect(alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.installabile'))->toBeFalse()
        ->and($toccata->status())->toBe(409)->and($toccata->json('codice'))->toBe('personalizzazione_con_dati');
});

it('#3549 la barra ha una voce per ogni funzione accesa, in ogni pacchetto, e nessuna per una funzione spenta (come il backoffice)', function () {
    [, $gettoni] = studioColCrm();
    expect(alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna'])->status())->toBe(201);
    $barra = fn () => alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.barra');

    expect($barra())->toBe(['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'catalogo', 'incassi', 'scadenze']);

    alFinto('PATCH', '/v1/crm/funzioni/preventivi', ['attivo' => true], $gettoni['anna']);
    expect($barra())->toBe(['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'catalogo', 'preventivi', 'incassi', 'scadenze']);

    alFinto('PATCH', '/v1/crm/funzioni/incassi', ['attivo' => false], $gettoni['anna']);
    expect($barra())->toBe(['dashboard', 'potenziali_clienti', 'clienti', 'aziende', 'da_fare', 'catalogo', 'preventivi', 'scadenze']);
});

it('l\'aggiunta di un pacchetto a un CRM con dati (#5707): prova senza scrivere, 201 che aggiunge, la ripetizione non duplica, un altro pacchetto è 409', function () {
    $this->freezeTime();
    [, $gettoni] = studioColCrm();
    alFinto('POST', '/v1/crm/pipeline', pipelineDiPartenzaDiProva(), $gettoni['anna']);

    expect(alFinto('POST', '/v1/crm/personalizzazione/installazione', ['pack' => 'personal_trainer'], $gettoni['anna'])->json('codice'))->toBe('personalizzazione_con_dati')
        ->and(alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'personal_trainer'], $gettoni['carla'])->json('codice'))->toBe('permesso_negato');

    $errata = alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'personal_trainer', 'prova' => 'si'], $gettoni['anna']);

    expect($errata->status())->toBe(422)->and($errata->json('errors.0.pointer'))->toBe('#/prova');

    $prova = alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'personal_trainer', 'prova' => true], $gettoni['anna']);

    expect($prova->status())->toBe(200)
        ->and($prova->json('data.prova'))->toBeTrue()
        ->and($prova->json('data.aggiunte.percorsi'))->toBe(2)
        ->and($prova->json('data.aggiunte.voci_catalogo'))->toBe(9)
        ->and($prova->json('data.aggiunte.tipi_scadenza'))->toBe(4)
        ->and($prova->json('data'))->not->toHaveKey('installata_il')
        ->and(alFinto('GET', '/v1/crm/personalizzazione', null, $gettoni['anna'])->json('data.installata_il'))->toBeNull();

    $fatta = alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'personal_trainer'], $gettoni['bruno'], null, ['Idempotency-Key' => crmValore('aggiungi-1')]);

    expect($fatta->status())->toBe(201)
        ->and($fatta->header('Location'))->toBe('/v1/crm/personalizzazione')
        ->and($fatta->json('data.prova'))->toBeFalse()
        ->and($fatta->json('data.installata_il'))->not->toBeNull()
        ->and($fatta->json('data.aggiunte'))->toBe($prova->json('data.aggiunte'))
        ->and($fatta->json('data.gia_presenti'))->toBe(['percorsi' => 0, 'voci_catalogo' => 0, 'tipi_scadenza' => 0, 'motivi_perdita' => 0]);

    $ancora = alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'personal_trainer'], $gettoni['anna']);

    expect($ancora->status())->toBe(201)
        ->and($ancora->json('data.aggiunte.percorsi'))->toBe(0)
        ->and($ancora->json('data.aggiunte.voci_catalogo'))->toBe(0)
        ->and($ancora->json('data.aggiunte.tipi_scadenza'))->toBe(0)
        ->and($ancora->json('data.gia_presenti.percorsi'))->toBe(2)
        ->and($ancora->json('data.gia_presenti.voci_catalogo'))->toBe(9)
        ->and(alFinto('POST', '/v1/crm/personalizzazione/additions', ['pack' => 'generico'], $gettoni['anna'])->json('codice'))->toBe('pacchetto_gia_installato');
});
