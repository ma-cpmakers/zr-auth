<?php

use Illuminate\Support\Carbon;
use Zeiras\Auth\Api;
use Zeiras\Auth\Errori\ErroreApi;
use Zeiras\Auth\Errori\GettoneRifiutato;
use Zeiras\Auth\Testing\BackofficeFinto;

// staff.app.elenca (GET /v1/staff/app) del finto: il catalogo delle app per il filtro `app` dei Workspace dello staff (zr-superadmin). Che forme ed errori siano quelli del backoffice lo prova il
// FintoTest del backoffice; qui si provano le regole che il finto tiene: ogni app del catalogo (anche in arrivo) con codice e nome nelle tre lingue, in ordine di codice, a cursore; il ruolo; nessuna riga di registro.

beforeEach(function () {
    Carbon::setTestNow('2026-12-31 10:00:00');
    config(['zr-auth.cliente' => BackofficeFinto::CLIENTE, 'zr-auth.segreto' => BackofficeFinto::SEGRETO_DEL_CLIENTE]);
    request()->server->set('REMOTE_ADDR', '203.0.113.7');
    $this->finto = BackofficeFinto::attiva();
});

/** Lo stato e il codice di un errore di /v1, o ['ok', null] se riesce. */
function esitoAppStaff(Closure $chiamata): array
{
    try {
        $chiamata();
    } catch (ErroreApi $errore) {
        return [$errore->stato, $errore->codice];
    } catch (GettoneRifiutato $rifiutato) {
        return [$rifiutato->errore?->stato, $rifiutato->errore?->codice];
    }

    return ['ok', null];
}

/** Una persona dello staff già entrata col ruolo dato: il suo gettone. */
function gettoneAppStaff(BackofficeFinto $finto, string $email, string $ruolo = 'superadmin'): string
{
    $persona = $finto->persona($email, PASSWORD, nome: ucfirst(strstr($email, '@', true)));

    return $finto->ingressoDelloStaff($finto->staffDi($persona, $ruolo, true));
}

it('staff.app.elenca dà ogni app del catalogo, anche in arrivo e support, con codice e nome nelle tre lingue, in ordine di codice, e nient\'altro', function () {
    $gettone = gettoneAppStaff($this->finto, 'sara@lucianocastro.com');

    $risposta = Api::staff($gettone)->get('/v1/staff/app', ['limite' => 50]);
    $app = array_column($risposta['data'], null, 'codice');

    expect(array_keys($risposta))->toBe(['data', 'successivo'])->and($risposta['successivo'])->toBeNull()
        ->and(array_column($risposta['data'], 'codice'))->toBe(['aiboard', 'automations', 'bookings', 'business', 'content', 'crm', 'flow', 'pm', 'project', 'reports', 'support'])
        ->and(array_keys($risposta['data'][0]))->toBe(['codice', 'nome'])
        ->and($risposta['data'][0])->toBe(['codice' => 'aiboard', 'nome' => ['it' => 'AI Board', 'en' => 'AI Board', 'es' => 'AI Board']])
        ->and($app['flow']['nome'])->toBe(['it' => 'Finanze', 'en' => 'Finance', 'es' => 'Finanzas'])
        ->and($app['support']['nome'])->toBe(['it' => 'Supporto', 'en' => 'Support', 'es' => 'Soporte'])
        // Anche l'app «in arrivo» c'è: l'elenco è il catalogo, non lo stato in un workspace.
        ->and($app)->toHaveKey('reports');
});

it('staff.app.elenca è a cursore sul codice, con limite da 1 a 50 (25 se manca); un cursore non suo o un limite fuori è 422', function () {
    $gettone = gettoneAppStaff($this->finto, 'sara@lucianocastro.com');

    $pagina = Api::staff($gettone)->get('/v1/staff/app', ['limite' => 3]);
    $dopo = Api::staff($gettone)->get('/v1/staff/app', ['limite' => 3, 'cursore' => $pagina['successivo']]);

    expect(array_column($pagina['data'], 'codice'))->toBe(['aiboard', 'automations', 'bookings'])->and($pagina['successivo'])->not->toBeNull()
        ->and(array_column($dopo['data'], 'codice'))->toBe(['business', 'content', 'crm'])
        ->and(Api::staff($gettone)->get('/v1/staff/app')['data'])->toHaveCount(11)
        ->and(esitoAppStaff(fn () => Api::staff($gettone)->get('/v1/staff/app', ['limite' => 51])))->toBe([422, 'dati_non_validi'])
        ->and(esitoAppStaff(fn () => Api::staff($gettone)->get('/v1/staff/app', ['limite' => 0])))->toBe([422, 'dati_non_validi'])
        ->and(esitoAppStaff(fn () => Api::staff($gettone)->get('/v1/staff/app', ['cursore' => 'non-un-cursore'])))->toBe([422, 'dati_non_validi']);
});

it('staff.app.elenca lo leggono superadmin e supporto; la fatturazione è 403 permesso_negato, un gettone di persona 403, senza gettone 401, e leggere non scrive nel registro dello staff', function () {
    $sara = gettoneAppStaff($this->finto, 'sara@lucianocastro.com');
    $paola = gettoneAppStaff($this->finto, 'paola@lucianocastro.com', 'supporto');
    $fabio = gettoneAppStaff($this->finto, 'fabio@lucianocastro.com', 'fatturazione');
    $registro = count($this->finto->registroDelloStaff());

    expect(esitoAppStaff(fn () => Api::staff($sara)->get('/v1/staff/app')))->toBe(['ok', null])
        ->and(esitoAppStaff(fn () => Api::staff($paola)->get('/v1/staff/app')))->toBe(['ok', null])
        ->and(esitoAppStaff(fn () => Api::staff($fabio)->get('/v1/staff/app')))->toBe([403, 'permesso_negato'])
        ->and(esitoAppStaff(fn () => Api::staff()->get('/v1/staff/app')))->toBe([401, 'gettone_assente'])
        ->and(count($this->finto->registroDelloStaff()))->toBe($registro);

    $this->finto->persona('anna@example.com', PASSWORD, nome: 'Anna');
    $gettoneDiAnna = entraNelFinto('anna@example.com')['gettone']['gettone'];

    expect(esitoAppStaff(fn () => Api::staff($gettoneDiAnna)->get('/v1/staff/app')))->toBe([403, 'permesso_negato']);
});
