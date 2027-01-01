<?php

use Illuminate\Support\Carbon;
use Zeiras\Auth\Api;
use Zeiras\Auth\Testing\BackofficeFinto;

// #3773 e #3774: staff.registro.ricerca.crea, `totale` su staff.registro.elenca e staff.utenti.registro.elenca, `aziende` nella scheda di staff.utenti.mostra, e Elenco::$totale.
// Che le risposte siano quelle del backoffice lo prova il FintoTest del backoffice; qui si provano le regole che il finto tiene.

beforeEach(function () {
    Carbon::setTestNow('2026-11-14 10:00:00');
    config(['zr-auth.cliente' => BackofficeFinto::CLIENTE, 'zr-auth.segreto' => BackofficeFinto::SEGRETO_DEL_CLIENTE]);
    request()->server->set('REMOTE_ADDR', '203.0.113.7');
    $this->finto = BackofficeFinto::attiva();
});

function ricercaDelRegistro(string $gettone, array $corpo): array
{
    return Api::staff($gettone)->post('/v1/staff/registro/ricerca', $corpo);
}

it('totale è delle righe che i filtri lasciano, non della pagina: su staff.registro.elenca e sul registro di un utente (#3773)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');

    foreach ([1, 2, 3] as $i) {
        Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id']);
    }

    $pagina = Api::staff($gettone)->get('/v1/staff/registro', ['limite' => 1]);
    $filtrata = Api::staff($gettone)->get('/v1/staff/registro', ['azione' => 'staff.utenti.mostra', 'limite' => 1]);
    $dellUtente = Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id'].'/registro', ['limite' => 1]);

    expect(array_keys($pagina))->toBe(['data', 'successivo', 'totale'])->and($pagina['data'])->toHaveCount(1)->and($pagina['totale'])->toBeGreaterThanOrEqual(4)
        ->and($filtrata['totale'])->toBe(3)->and($dellUtente['totale'])->toBe(3)
        ->and(Api::staff($gettone)->get('/v1/staff/registro', ['azione' => 'staff.inesistente'])['totale'])->toBe(0);
});

it('q cerca in azione, nome di chi ha agito, nome del bersaglio e nome e azienda di un workspace, mai nell\'email; parole in qualsiasi ordine, senza maiuscole né accenti (#3773)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    $workspace = $this->finto->workspace('Studio Rossi', $giulia);
    Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id']);
    Api::staff($gettone)->get('/v1/staff/workspace/'.$workspace['id']);

    $azioni = fn (array $corpo) => array_column(ricercaDelRegistro($gettone, $corpo)['data'], 'azione');

    expect($azioni(['q' => 'utenti.mostra']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['q' => 'GIULIA']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['q' => 'rossi studio']))->toBe(['staff.workspace.mostra'])
        ->and($azioni(['q' => 'sara']))->toHaveCount(ricercaDelRegistro($gettone, ['q' => 'sara'])['totale'])
        ->and($azioni(['q' => 'example.com']))->toBe([])
        ->and($azioni(['q' => 'giulia inesistente']))->toBe([])
        ->and(ricercaDelRegistro($gettone, ['q' => 'giulia', 'azione' => 'staff.workspace.mostra'])['totale'])->toBe(0);
});

it('q è obbligatoria da 2 a 100 caratteri, un campo estraneo è 422, e il cursore è di questa ricerca e di questo q (#3773)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');

    foreach (range(1, 3) as $i) {
        Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id']);
    }

    foreach ([[], ['q' => 'a'], ['q' => str_repeat('a', 101)], ['q' => 'ab', 'colore' => 'rosso'], ['q' => 'ab', 'limite' => 51]] as $corpo) {
        expect(esitoDelloStaff(fn () => ricercaDelRegistro($gettone, $corpo)))->toBe([422, 'dati_non_validi']);
    }

    $prima = ricercaDelRegistro($gettone, ['q' => 'giulia', 'limite' => 1]);
    $seconda = ricercaDelRegistro($gettone, ['q' => 'giulia', 'limite' => 1, 'cursore' => $prima['successivo']]);

    expect($prima['totale'])->toBe(3)->and($seconda['totale'])->toBe(3)->and($seconda['data'][0]['id'])->not->toBe($prima['data'][0]['id'])
        ->and(esitoDelloStaff(fn () => ricercaDelRegistro($gettone, ['q' => 'sara', 'limite' => 1, 'cursore' => $prima['successivo']])))->toBe([422, 'dati_non_validi'])
        ->and(esitoDelloStaff(fn () => Api::staff($gettone)->get('/v1/staff/registro', ['limite' => 1, 'cursore' => $prima['successivo']])))->toBe([422, 'dati_non_validi']);
});

it('supporto e fatturazione cercano e contano le sole proprie righe, e non scrivono nel registro (#3773)', function () {
    $capo = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    Api::staff($capo)->get('/v1/staff/utenti/'.$giulia['id']);
    Carbon::setTestNow('2026-11-14 10:05:00');
    $supporto = gettoneDelloStaffDi($this->finto, 'dora@lucianocastro.com', 'supporto');
    Api::staff($supporto)->get('/v1/staff/utenti/'.$giulia['id']);
    $prima = count($this->finto->registroDelloStaff());

    $mie = ricercaDelRegistro($supporto, ['q' => 'giulia']);

    expect($mie['totale'])->toBe(1)->and(array_unique(array_column($mie['data'], 'ruolo')))->toBe(['supporto'])
        ->and(Api::staff($supporto)->get('/v1/staff/registro')['totale'])->toBe(count(array_filter($this->finto->registroDelloStaff(), fn (array $riga) => $riga['staff_id'] === $mie['data'][0]['staff_id'])))
        ->and(count($this->finto->registroDelloStaff()))->toBe($prima);
});

it('la scheda ha aziende: {id, nome} per nome, una volta sola, vuota senza workspace (#3774)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    $marco = $this->finto->persona('marco@example.com', PASSWORD, nome: 'Marco');
    $zeta = $this->finto->workspace('Zeta', $giulia);
    $alfa = $this->finto->workspace('Alfa', $giulia);
    $this->finto->workspace('Zeta bis', $giulia, $zeta['azienda_id']);

    $scheda = Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id'])['data'];
    $senza = Api::staff($gettone)->get('/v1/staff/utenti/'.$marco['id'])['data'];

    expect(array_keys($scheda))->toContain('aziende')->and(array_search('aziende', array_keys($scheda)))->toBe(array_search('workspace', array_keys($scheda)) + 1)
        ->and($scheda['aziende'])->toBe([['id' => $alfa['azienda_id'], 'nome' => 'Alfa'], ['id' => $zeta['azienda_id'], 'nome' => 'Zeta']])
        ->and($senza['aziende'])->toBe([]);
});

it('ogni workspace della scheda porta stato e membri_n, come staff.workspace.elenca (#5208)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    $marco = $this->finto->persona('marco@example.com', PASSWORD, nome: 'Marco');
    $alfa = $this->finto->workspace('Alfa', $giulia);
    $this->finto->membro($alfa, $marco, 'membro');
    $this->finto->workspace('Beta', $giulia);

    $dopo = fn () => collect(Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id'])['data']['workspace'])->keyBy('nome');
    $prima = $dopo();

    expect($prima['Alfa'])->toMatchArray(['stato' => 'attivo', 'membri_n' => 2])
        ->and($prima['Beta'])->toMatchArray(['stato' => 'attivo', 'membri_n' => 1]);

    Api::staff($gettone)->post('/v1/staff/workspace/'.$alfa['id'].'/sospensione', ['motivo' => 'pagamento_non_riuscito']);

    expect($dopo()['Alfa'])->toMatchArray(['stato' => 'sospeso', 'membri_n' => 2]);
});

it('Elenco porta totale se la risposta lo ha (un intero ≥ 0, dall\'ultima pagina), altrimenti null (#3773)', function () {
    $gettone = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    foreach (range(1, 3) as $i) {
        Api::staff($gettone)->get('/v1/staff/utenti/'.$giulia['id']);
    }

    $registro = Api::staff($gettone)->elenco('/v1/staff/registro', ['limite' => 1], 2);
    $staff = Api::staff($gettone)->elenco('/v1/staff', ['limite' => 50]);

    expect($registro->totale)->toBeInt()->toBeGreaterThanOrEqual(4)->and($registro->tagliato)->toBeTrue()->and($registro->elementi)->toHaveCount(2)
        ->and($staff->totale)->toBeNull();
});

// Il backoffice 12de6fbe3 (#486): `staff_id` e `azione` di staff.registro.elenca accettano più voci separate da virgola, in OR. Gli esempi sono quelli di RegistroStaffLetturaTest del backoffice.

it('azione e staff_id accettano più voci separate da virgola, in OR: ripetute, troppo lunghe o non id sono 422 sul loro parametro; nel corpo restano a un valore (#486)', function () {
    $sara = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $dora = $this->finto->staffDi($this->finto->persona('dora@lucianocastro.com', PASSWORD, nome: 'Dora'), 'superadmin', true);
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    $workspace = $this->finto->workspace('Studio Rossi', $giulia);
    Api::staff($sara)->get('/v1/staff/utenti/'.$giulia['id']);
    Api::staff($sara)->get('/v1/staff/workspace/'.$workspace['id']);
    $registro = fn (array $query) => Api::staff($sara)->get('/v1/staff/registro', $query);
    $azioni = fn (array $query) => collect($registro($query)['data'])->pluck('azione')->sort()->values()->all();
    $errori = function (array $query) use ($registro) {
        try {
            $registro($query);
        } catch (Zeiras\Auth\Errori\ErroreApi $errore) {
            return [$errore->stato, array_map(fn (array $e) => [$e['parameter'] ?? null, $e['regola'] ?? null], $errore->errori)];
        }

        return ['ok', []];
    };
    $miaId = $registro(['azione' => 'staff.utenti.mostra'])['data'][0]['staff_id'];

    expect($azioni(['azione' => 'staff.utenti.mostra,staff.workspace.mostra']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and($azioni(['azione' => 'staff.utenti.mostra']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['azione' => ' staff.workspace.mostra , staff.utenti.mostra ']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and($azioni(['azione' => 'staff.utenti.mostra,staff.inesistente']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['staff_id' => $miaId.','.$dora['id'], 'azione' => 'staff.utenti.mostra,staff.workspace.mostra']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and($azioni(['staff_id' => $dora['id'].','.strtoupper($dora['id'])]))->toBe([])
        ->and($registro(['staff_id' => $miaId.','.$dora['id']])['totale'])->toBe($registro([])['totale'])
        ->and($registro(['staff_id' => $dora['id']])['totale'])->toBe(0);

    // Il cursore nato con un ordine delle voci vale con l'altro.
    $prima = $registro(['limite' => 1, 'azione' => 'staff.utenti.mostra,staff.workspace.mostra']);
    $seconda = $registro(['limite' => 1, 'azione' => 'staff.workspace.mostra,staff.utenti.mostra', 'cursore' => $prima['successivo']]);

    expect($prima['totale'])->toBe(2)->and($seconda['totale'])->toBe(2)->and($seconda['data'][0]['id'])->not->toBe($prima['data'][0]['id']);

    expect($errori(['azione' => 'staff.utenti.mostra,staff.utenti.mostra']))->toBe([422, [['azione', 'duplicato']]])
        ->and($errori(['staff_id' => $dora['id'].','.$dora['id']]))->toBe([422, [['staff_id', 'duplicato']]])
        ->and($errori(['staff_id' => $dora['id'].',non-un-id']))->toBe([422, [['staff_id', 'formato']]])
        ->and($errori(['azione' => str_repeat('a', 121).',staff.utenti.mostra']))->toBe([422, [['azione', 'troppo_lungo']]])
        ->and($errori(['azione' => str_repeat('a', 120).',staff.utenti.mostra']))->toBe(['ok', []]);

    // Anche nei corpi di ricerca e di esportazione portano più voci (provato nel test dei corpi).
    expect(ricercaDelRegistro($sara, ['q' => 'giulia', 'staff_id' => $miaId])['totale'])->toBe(1);
});

it('nei corpi di ricerca e di esportazione del registro azione e staff_id portano più voci in OR, il cursore non dipende dall\'ordine, ripetute o non id sono 422 sul loro #/campo (#486)', function () {
    $sara = gettoneDelloStaffDi($this->finto, 'sara@lucianocastro.com');
    $dora = $this->finto->staffDi($this->finto->persona('dora@lucianocastro.com', PASSWORD, nome: 'Dora'), 'superadmin', true);
    $giulia = $this->finto->persona('giulia@example.com', PASSWORD, nome: 'Giulia');
    $workspace = $this->finto->workspace('Studio Rossi', $giulia);
    Api::staff($sara)->get('/v1/staff/utenti/'.$giulia['id']);
    Api::staff($sara)->get('/v1/staff/workspace/'.$workspace['id']);
    $miaId = Api::staff($sara)->get('/v1/staff/registro', ['azione' => 'staff.utenti.mostra'])['data'][0]['staff_id'];
    $azioni = fn (array $corpo) => collect(ricercaDelRegistro($sara, ['q' => 'staff'] + $corpo)['data'])->pluck('azione')->sort()->values()->all();
    $errori = function (Closure $chiamata) {
        try {
            $chiamata();
        } catch (Zeiras\Auth\Errori\ErroreApi $errore) {
            return [$errore->stato, array_map(fn (array $e) => [$e['pointer'] ?? null, $e['regola'] ?? null], $errore->errori)];
        }

        return ['ok', []];
    };

    expect($azioni(['azione' => 'staff.utenti.mostra,staff.workspace.mostra']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and($azioni(['azione' => ' staff.workspace.mostra , staff.utenti.mostra ']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and($azioni(['azione' => 'staff.utenti.mostra']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['azione' => 'staff.utenti.mostra,staff.inesistente']))->toBe(['staff.utenti.mostra'])
        ->and($azioni(['staff_id' => $miaId.','.$dora['id'], 'azione' => 'staff.utenti.mostra,staff.workspace.mostra']))->toBe(['staff.utenti.mostra', 'staff.workspace.mostra'])
        ->and(ricercaDelRegistro($sara, ['q' => 'staff', 'staff_id' => $miaId.','.$dora['id']])['totale'])->toBe(ricercaDelRegistro($sara, ['q' => 'staff'])['totale'])
        ->and(ricercaDelRegistro($sara, ['q' => 'staff', 'staff_id' => $dora['id']])['totale'])->toBe(0);

    // Il cursore nato con un ordine delle voci vale con l'altro.
    $prima = ricercaDelRegistro($sara, ['q' => 'staff', 'limite' => 1, 'azione' => 'staff.utenti.mostra,staff.workspace.mostra']);
    $seconda = ricercaDelRegistro($sara, ['q' => 'staff', 'limite' => 1, 'azione' => 'staff.workspace.mostra,staff.utenti.mostra', 'cursore' => $prima['successivo']]);

    expect($prima['totale'])->toBe(2)->and($seconda['totale'])->toBe(2)->and($seconda['data'][0]['id'])->not->toBe($prima['data'][0]['id']);

    expect($errori(fn () => ricercaDelRegistro($sara, ['q' => 'staff', 'azione' => 'staff.utenti.mostra,staff.utenti.mostra'])))->toBe([422, [['#/azione', 'duplicato']]])
        ->and($errori(fn () => ricercaDelRegistro($sara, ['q' => 'staff', 'staff_id' => $dora['id'].','.$dora['id']])))->toBe([422, [['#/staff_id', 'duplicato']]])
        ->and($errori(fn () => ricercaDelRegistro($sara, ['q' => 'staff', 'staff_id' => $dora['id'].',non-un-id'])))->toBe([422, [['#/staff_id', 'formato']]])
        ->and($errori(fn () => ricercaDelRegistro($sara, ['q' => 'staff', 'azione' => str_repeat('a', 121).',staff.utenti.mostra'])))->toBe([422, [['#/azione', 'troppo_lungo']]]);

    // L'esportazione: il CSV tiene le righe di ogni voce di `azione` e di `staff_id`; ripetute o non id sono 422.
    $csv = function (array $corpo) use ($sara) {
        $contenuto = '';

        foreach (Api::staff($sara)->scaricaConPost('/v1/staff/registro/esportazioni', corpo: $corpo)->blocchi() as $blocco) {
            $contenuto .= $blocco;
        }

        return $contenuto;
    };
    $file = $csv(['azione' => 'staff.utenti.mostra, staff.workspace.mostra', 'staff_id' => $miaId.','.$dora['id']]);

    expect(substr_count($file, "\r\n"))->toBe(3)->and($file)->toContain(',staff.utenti.mostra,')->toContain(',staff.workspace.mostra,')
        ->and(substr_count($csv(['staff_id' => $dora['id'].','.$miaId]), "\r\n"))->toBeGreaterThan(3)
        ->and($errori(fn () => $csv(['azione' => 'staff.utenti.mostra,staff.utenti.mostra'])))->toBe([422, [['#/azione', 'duplicato']]])
        ->and($errori(fn () => $csv(['staff_id' => $miaId.',non-un-id'])))->toBe([422, [['#/staff_id', 'formato']]]);
});
