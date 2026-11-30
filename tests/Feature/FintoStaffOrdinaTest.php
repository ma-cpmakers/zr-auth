<?php

use Illuminate\Support\Carbon;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Testing\BackofficeFinto;

// #4299 e #4305 (zr-superadmin #4298 e #4304): `ordina` negli elenchi degli utenti e dei workspace dello staff e nelle loro due ricerche, il filtro `proprietario` e `app_n` di
// `staff.workspace.elenca`. Che forme ed errori siano quelli del backoffice lo prova il FintoTest del backoffice; qui si prova che il finto tiene le regole: l'ordine con le
// maiuscole e le pagine senza buchi, il cursore legato all'ordine e ai filtri, il valore che non c'è (422 su `ordina`), il filtro che si somma a `stato` e il numero delle app.

beforeEach(function () {
    Carbon::setTestNow('2026-11-24 10:00:00');
    config(['zr-auth.cliente' => BackofficeFinto::CLIENTE, 'zr-auth.segreto' => BackofficeFinto::SEGRETO_DEL_CLIENTE]);
    request()->server->set('REMOTE_ADDR', '203.0.113.7');
    $this->finto = BackofficeFinto::attiva();
    $this->gettone = $this->finto->ingressoDelloStaff($this->finto->staffDi($this->finto->persona('sara@lucianocastro.com', PASSWORD, nome: 'Sara'), 'superadmin', false, false));
});

/** @return array{int|null, string|null, string|null} lo stato, il codice e il primo `parameter` o `pointer` di un errore di /v1, o [null, null, null] se riesce. */
function esitoOrdina(Closure $chiamata): array
{
    try {
        $chiamata();
    } catch (ErroreApi $errore) {
        return [$errore->stato, $errore->codice, $errore->errori[0]['parameter'] ?? $errore->errori[0]['pointer'] ?? null];
    }

    return [null, null, null];
}

/** Tutte le pagine di un elenco o di una ricerca, una riga alla volta: gli id nell'ordine in cui arrivano. */
function pagineOrdinate(Closure $pagina): array
{
    $ids = [];
    $cursore = null;

    do {
        $risposta = $pagina($cursore);
        array_push($ids, ...array_column($risposta['data'], 'id'));
        $cursore = $risposta['successivo'];
    } while ($cursore !== null);

    return $ids;
}

it('ordina gli utenti per nome senza distinguere le maiuscole, a pagine di una riga senza ripetere né saltare, e senza ordina o con -creato_il è l\'ordine di sempre (#4299 T1.1, T1.3)', function () {
    foreach (['zeno', 'Bruno', 'anna', 'Carla'] as $nome) {
        $this->finto->persona("{$nome}@example.com", PASSWORD, nome: $nome);
        Carbon::setTestNow(now()->addMinute());
    }

    $elenco = fn (array $query) => Api::staff($this->gettone)->get('/v1/staff/utenti', $query);
    $nomi = fn (array $risposta) => array_column($risposta['data'], 'nome');
    $perNome = array_values(array_filter($nomi($elenco(['ordina' => 'nome', 'limite' => 50])), fn (string $nome) => $nome !== 'Sara'));

    expect($perNome)->toBe(['anna', 'Bruno', 'Carla', 'zeno']);

    $ids = pagineOrdinate(fn (?string $cursore) => $elenco(['ordina' => 'nome', 'limite' => 1] + ($cursore === null ? [] : ['cursore' => $cursore])));
    expect($ids)->toBe(array_column($elenco(['ordina' => 'nome', 'limite' => 50])['data'], 'id'))
        ->and($nomi($elenco(['limite' => 50])))->toBe($nomi($elenco(['ordina' => '-creato_il', 'limite' => 50])))
        ->and(array_slice($nomi($elenco(['limite' => 50])), 0, 4))->toBe(['Carla', 'anna', 'Bruno', 'zeno']);
});

it('un valore di ordina che non c\'è, anche vuoto, è 422 su ordina negli elenchi e nelle ricerche; la direzione è il segno, non un valore (#4299 T1.1)', function () {
    foreach (['', 'azienda', 'creato_il', 'nome,id'] as $valore) {
        expect(esitoOrdina(fn () => Api::staff($this->gettone)->get('/v1/staff/utenti', ['ordina' => $valore])))->toBe([422, 'dati_non_validi', 'ordina']);
    }

    foreach (['', 'nome', 'creato_il'] as $valore) {
        expect(esitoOrdina(fn () => Api::staff($this->gettone)->get('/v1/staff/workspace', ['ordina' => $valore])))->toBe([422, 'dati_non_validi', 'ordina']);
    }

    expect(esitoOrdina(fn () => Api::staff($this->gettone)->post('/v1/staff/utenti/ricerca', ['ordina' => 'azienda'])))->toBe([422, 'dati_non_validi', '#/ordina'])
        ->and(esitoOrdina(fn () => Api::staff($this->gettone)->post('/v1/staff/workspace/ricerca', ['ordina' => 'nome'])))->toBe([422, 'dati_non_validi', '#/ordina']);
});

it('il cursore porta l\'ordine: preso con un altro ordina, o senza, è 422 su cursore, e nell\'elenco e nella ricerca è suo (#4299 T1.2)', function () {
    foreach (['anna', 'bruno', 'carla'] as $nome) {
        $this->finto->persona("{$nome}@example.com", PASSWORD, nome: $nome);
    }

    $elenco = fn (array $query) => Api::staff($this->gettone)->get('/v1/staff/utenti', $query);
    $cerca = fn (array $corpo) => Api::staff($this->gettone)->post('/v1/staff/utenti/ricerca', $corpo);
    $perNome = $elenco(['ordina' => 'nome', 'limite' => 1])['successivo'];
    $perData = $elenco(['limite' => 1])['successivo'];

    expect($perNome)->not->toBeNull()
        ->and(esitoOrdina(fn () => $elenco(['ordina' => '-creato_il', 'limite' => 1, 'cursore' => $perNome])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['limite' => 1, 'cursore' => $perNome])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['ordina' => 'nome', 'limite' => 1, 'cursore' => $perData])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['ordina' => 'nome', 'limite' => 1, 'cursore' => $perNome])))->toBe([null, null, null])
        ->and(esitoOrdina(fn () => $cerca(['ordina' => 'nome', 'limite' => 1, 'cursore' => $perNome])))->toBe([422, 'dati_non_validi', '#/cursore']);

    $dellaRicerca = $cerca(['ordina' => 'nome', 'limite' => 1])['successivo'];

    expect(esitoOrdina(fn () => $cerca(['limite' => 1, 'cursore' => $dellaRicerca])))->toBe([422, 'dati_non_validi', '#/cursore'])
        ->and(esitoOrdina(fn () => $cerca(['ordina' => 'nome', 'limite' => 1, 'cursore' => $dellaRicerca])))->toBe([null, null, null]);
});

it('ordina i workspace per azienda, poi nome e id, senza distinguere le maiuscole, a pagine di una riga, e la ricerca ha lo stesso ordina (#4299 T1.1)', function () {
    $anna = $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $stesso = $this->finto->workspace('Zeta', $anna);

    foreach (['beta', 'Alfa', 'Gamma'] as $nome) {
        $this->finto->workspace($nome, $anna);
    }

    $this->finto->workspace('Zeta due', $anna, $stesso['azienda_id']);

    $elenco = fn (array $query) => Api::staff($this->gettone)->get('/v1/staff/workspace', $query);
    $cerca = fn (array $corpo) => Api::staff($this->gettone)->post('/v1/staff/workspace/ricerca', $corpo);
    $nomi = fn (array $risposta) => array_column($risposta['data'], 'nome');

    expect($nomi($elenco(['ordina' => 'azienda', 'limite' => 50])))->toBe(['Alfa', 'beta', 'Gamma', 'Zeta', 'Zeta due'])
        ->and($nomi($cerca(['ordina' => 'azienda', 'limite' => 50])))->toBe(['Alfa', 'beta', 'Gamma', 'Zeta', 'Zeta due'])
        ->and(pagineOrdinate(fn (?string $cursore) => $elenco(['ordina' => 'azienda', 'limite' => 1] + ($cursore === null ? [] : ['cursore' => $cursore]))))
        ->toBe(array_column($elenco(['ordina' => 'azienda', 'limite' => 50])['data'], 'id'))
        ->and(pagineOrdinate(fn (?string $cursore) => $cerca(['ordina' => 'azienda', 'limite' => 2] + ($cursore === null ? [] : ['cursore' => $cursore]))))
        ->toBe(array_column($elenco(['ordina' => 'azienda', 'limite' => 50])['data'], 'id'))
        ->and($nomi($elenco(['limite' => 50])))->toBe($nomi($elenco(['ordina' => '-creato_il', 'limite' => 50])));

    $perAzienda = $elenco(['ordina' => 'azienda', 'limite' => 1])['successivo'];
    $perData = $elenco(['limite' => 1])['successivo'];

    expect(esitoOrdina(fn () => $elenco(['limite' => 1, 'cursore' => $perAzienda])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['ordina' => 'azienda', 'limite' => 1, 'cursore' => $perData])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $cerca(['ordina' => 'azienda', 'limite' => 1, 'cursore' => $perAzienda])))->toBe([422, 'dati_non_validi', '#/cursore'])
        ->and(esitoOrdina(fn () => $cerca(['limite' => 1, 'cursore' => $cerca(['ordina' => 'azienda', 'limite' => 1])['successivo']])))->toBe([422, 'dati_non_validi', '#/cursore']);
});

it('il filtro proprietario torna i workspace di quella persona e si somma a stato; un id che non è proprietario di nessuno è l\'elenco vuoto; un valore che non è un id è 422 (#4305 T1.1, T1.3)', function () {
    $anna = $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $bea = $this->finto->persona('bea@example.com', PASSWORD, nome: 'Bea');
    $carlo = $this->finto->persona('carlo@example.com', PASSWORD, nome: 'Carlo');
    $uno = $this->finto->workspace('Uno', $anna);
    $due = $this->finto->workspace('Due', $anna);
    $this->finto->workspace('Tre', $bea);
    $this->finto->membro($uno, $carlo, 'amministratore');

    $elenco = fn (array $query) => Api::staff($this->gettone)->get('/v1/staff/workspace', $query);
    $cerca = fn (array $corpo) => Api::staff($this->gettone)->post('/v1/staff/workspace/ricerca', $corpo);
    $id = fn (array $risposta) => array_column($risposta['data'], 'id');

    expect($id($elenco(['proprietario' => $anna['id']])))->toEqualCanonicalizing([$uno['id'], $due['id']])
        ->and($id($cerca(['proprietario' => $anna['id']])))->toEqualCanonicalizing([$uno['id'], $due['id']])
        ->and($id($elenco(['proprietario' => $carlo['id']])))->toBe([])
        ->and($id($elenco(['proprietario' => $anna['id'], 'stato' => 'sospeso'])))->toBe([])
        ->and($id($elenco(['proprietario' => $anna['id'], 'stato' => 'attivo'])))->toEqualCanonicalizing([$uno['id'], $due['id']])
        ->and(esitoOrdina(fn () => $elenco(['proprietario' => 'anna@example.com'])))->toBe([422, 'dati_non_validi', 'proprietario'])
        ->and(esitoOrdina(fn () => $elenco(['proprietario' => ''])))->toBe([422, 'dati_non_validi', 'proprietario'])
        ->and(esitoOrdina(fn () => $cerca(['proprietario' => 'anna'])))->toBe([422, 'dati_non_validi', '#/proprietario']);

    $prima = $elenco(['proprietario' => $anna['id'], 'limite' => 1]);

    expect($prima['successivo'])->not->toBeNull()
        ->and(esitoOrdina(fn () => $elenco(['proprietario' => $bea['id'], 'limite' => 1, 'cursore' => $prima['successivo']])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['limite' => 1, 'cursore' => $prima['successivo']])))->toBe([422, 'dati_non_validi', 'cursore'])
        ->and(esitoOrdina(fn () => $elenco(['proprietario' => $anna['id'], 'limite' => 1, 'cursore' => $prima['successivo']])))->toBe([null, null, null]);
});

it('ogni riga ha app_n, le app che il workspace può avere, come le righe di staff.workspace.app.elenca, e mai meno di app_attive_n (#4305 T1.2)', function () {
    $anna = $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $uno = $this->finto->workspace('Uno', $anna);
    $this->finto->workspace('Due', $anna);
    $this->finto->attivaApp($uno, 'crm');

    $righe = Api::staff($this->gettone)->get('/v1/staff/workspace', ['limite' => 50])['data'];
    $ricerca = Api::staff($this->gettone)->post('/v1/staff/workspace/ricerca', ['limite' => 50])['data'];

    expect($righe)->toHaveCount(2);

    foreach ($righe as $riga) {
        $app = Api::staff($this->gettone)->get("/v1/staff/workspace/{$riga['id']}/app", ['limite' => 50])['data'];

        expect($riga['app_n'])->toBeInt()->toBe(count($app))->toBeGreaterThanOrEqual($riga['app_attive_n']);
    }

    expect(array_column($ricerca, 'app_n'))->toBe(array_column($righe, 'app_n'))
        ->and(Api::staff($this->gettone)->get("/v1/staff/workspace/{$uno['id']}")['data']['app_n'])->toBe(array_column($righe, 'app_n', 'id')[$uno['id']]);
});

it('con Bookings in anteprima app_n, app_attive_n e staff.workspace.app.elenca tornano come nel backoffice, e un\'app accesa si spegne e si riaccende (review del 30/11)', function () {
    $anna = $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $uno = $this->finto->workspace('Uno', $anna);
    $this->finto->conBookings($uno);

    $riga = Api::staff($this->gettone)->get('/v1/staff/workspace', ['limite' => 50])['data'][0];
    $app = Api::staff($this->gettone)->get("/v1/staff/workspace/{$uno['id']}/app", ['limite' => 50])['data'];

    expect(array_column($app, 'codice'))->toContain('bookings')
        ->and($riga['app_n'])->toBe(count($app))
        ->and($riga['app_attive_n'])->toBe(count(array_filter($app, fn (array $voce) => $voce['attiva'])))
        ->and(esitoOrdina(fn () => Api::staff($this->gettone)->patch("/v1/staff/workspace/{$uno['id']}/app/bookings", ['attiva' => false])))->toBe([null, null, null]);
});

it('il cursore dei workspace dello staff vale per gli stessi filtri comunque scritti, come nel backoffice (review del 30/11)', function () {
    $anna = $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $this->finto->workspace('Uno', $anna);
    $this->finto->workspace('Due', $anna);
    $elenco = fn (array $query) => Api::staff($this->gettone)->get('/v1/staff/workspace', $query);

    $cursore = $elenco(['stato' => 'attivo', 'proprietario' => $anna['id'], 'limite' => 1])['successivo'];

    expect(esitoOrdina(fn () => $elenco(['proprietario' => strtoupper($anna['id']), 'prova' => 'includi', 'stato' => 'attivo', 'limite' => 1, 'cursore' => $cursore])))->toBe([null, null, null]);

    $cerca = fn (array $corpo) => Api::staff($this->gettone)->post('/v1/staff/workspace/ricerca', $corpo);
    $cursore = $cerca(['proprietario' => $anna['id'], 'limite' => 1])['successivo'];

    expect(esitoOrdina(fn () => $cerca(['proprietario' => strtoupper($anna['id']), 'limite' => 1, 'cursore' => $cursore])))->toBe([null, null, null]);
});

it('nell\'ordine per nome e per azienda una lettera accentata sta con la sua lettera, come nella collation di produzione (review del 30/11)', function () {
    $persone = [];

    foreach (['Zeno', 'Èva', 'Dario'] as $i => $nome) {
        $persone[] = $this->finto->persona("p{$i}@example.com", PASSWORD, nome: $nome);
        $this->finto->workspace($nome, $persone[$i]);
    }

    $aziende = array_column(Api::staff($this->gettone)->get('/v1/staff/workspace', ['ordina' => 'azienda', 'limite' => 50])['data'], 'nome');

    expect($aziende)->toBe(['Dario', 'Èva', 'Zeno']);
});
