<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Zeiras\Auth\Testing\BackofficeFinto;

// #4590 (zr-project R-26): i link di condivisione di Project nel finto. Qui ciò che un frontend vede dal suo lato (le forme, il gettone e il codice solo
// nella 201, la lettura senza gettone di accesso, i freni, la revoca e il suo «Annulla», il creatore che esce); che risposte ed errori siano quelli del
// backoffice lo prova il FintoTest del backoffice, che confronta finto e backoffice sulle stesse chiamate.

/** @return array<string, string> l'intestazione di una creazione (la guardia dei segreti non legge un valore che non è fra virgolette) */
function chiaveDeiLink(string $valore): array
{
    return ['Idempotency-Key' => $valore];
}

/**
 * Un workspace con Project, un progetto `uni11648` di Anna (che lo gestisce) e Bruno, un membro del workspace che è fra le risorse del progetto.
 *
 * @return array{BackofficeFinto, array<string, mixed>, string, string, string, string}
 */
function conUnProgettoPerILink(): array
{
    $finto = BackofficeFinto::attiva();
    $anna = $finto->persona('anna@example.com', PASSWORD, 'Anna Bianchi');
    $bruno = $finto->persona('bruno@example.com', PASSWORD, 'Bruno Neri');
    $studio = $finto->workspace('Studio', $anna);
    $finto->membro($studio, $bruno, 'membro');
    $finto->conProject($studio);
    $area = $finto->cartella($studio, 'Interni');
    $gettone = fn (string $email) => alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto($email)['gettone']['gettone'])->json('data.gettone');
    $gettoneDiAnna = $gettone('anna@example.com');
    $gettoneDiBruno = $gettone('bruno@example.com');
    $progetto = alFinto('POST', '/v1/project/progetti', ['nome' => 'Nuovo sito', 'tipo' => 'uni11648', 'area_id' => $area['id']], $gettoneDiAnna, intestazioni: chiaveDeiLink('creazione-del-progetto'))->json('data.id');
    expect(alFinto('POST', "/v1/project/progetti/{$progetto}/risorse", ['tipo' => 'membro', 'utente_id' => $bruno['id']], $gettoneDiAnna, intestazioni: chiaveDeiLink('risorsa-di-bruno'))->status())->toBe(201);

    return [$finto, $studio, $progetto, $gettoneDiAnna, $gettoneDiBruno, $bruno['id']];
}

/** Un documento del progetto, emesso: il suo id. */
function unDocumentoEmessoPerILink(string $progetto, string $gettone): string
{
    $modello = alFinto('GET', "/v1/project/progetti/{$progetto}/documenti", null, $gettone)->json('data.0.modello');
    $id = alFinto('POST', "/v1/project/progetti/{$progetto}/documenti", ['modello' => $modello], $gettone, intestazioni: chiaveDeiLink('documento-'.$modello))->json('data.id');
    expect(alFinto('POST', "/v1/project/progetti/{$progetto}/documenti/{$id}/versioni", [], $gettone, intestazioni: chiaveDeiLink('emissione-'.$modello))->status())->toBe(201);

    return $id;
}

/** La lettura di un link senza nessun gettone di accesso. */
function apriUnLinkDiProject(array $corpo): Response
{
    return alFinto('POST', '/v1/project/pubblico/link/lettura', $corpo);
}

it('un link per chiunque dà il gettone di 43 caratteri e il codice di 6 cifre solo nella 201, che non si mette in cache; l’elenco e l’anteprima non li hanno mai', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();

    $nato = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => true], $anna);

    expect($nato->status())->toBe(201)
        ->and($nato->header('Cache-Control'))->toContain('no-store')
        ->and(array_keys($nato->json('data')))->toBe(['id', 'cosa', 'documento_id', 'versione', 'titolo', 'per', 'scade_il', 'con_codice', 'scarica_pdf', 'importi', 'stato', 'revocato_il', 'creato_da', 'creato_il', 'mio', 'gettone', 'codice'])
        ->and(strlen($nato->json('data.gettone')))->toBe(43)
        ->and($nato->json('data.codice'))->toMatch('/^[0-9]{6}$/')
        ->and([$nato->json('data.stato'), $nato->json('data.mio'), $nato->json('data.creato_da')])->toBe(['attivo', true, ['nome' => 'Anna Bianchi', 'rimosso' => false]]);

    $elenco = alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $anna);
    $anteprima = alFinto('GET', "/v1/project/progetti/{$progetto}/link/{$nato->json('data.id')}/anteprima", null, $anna);

    expect(array_keys($elenco->json('data.0')))->not->toContain('gettone')->not->toContain('codice')
        ->and(array_keys($elenco->json()))->toBe(['data', 'successivo', 'scelte'])
        ->and(array_keys($elenco->json('scelte')))->toBe(['puo_creare', 'cosa', 'importi', 'scadenza_giorni', 'apertura', 'codice', 'documenti'])
        ->and($elenco->getBody()->getContents())->not->toContain($nato->json('data.gettone'))
        ->and(array_keys($anteprima->json('data')))->toBe(['cosa', 'titolo', 'condiviso_da', 'azienda', 'scade_il', 'scarica_pdf', 'fuso_orario', 'contenuto'])
        ->and($anteprima->json('data.fuso_orario'))->toBe('Europe/Rome')
        ->and($anteprima->json('data.condiviso_da'))->toBe('Anna Bianchi');

    $perMembri = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'membri'], $anna);

    expect([$perMembri->json('data.gettone'), $perMembri->json('data.codice'), $perMembri->json('data.scade_il')])->toBe([null, null, null]);
});

it('le scelte del workspace valgono per la scadenza e il codice; i corpi che non stanno insieme e i documenti non emessi sono 422 e 409, come nel backoffice', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $crea = fn (array $corpo) => alFinto('POST', "/v1/project/progetti/{$progetto}/link", $corpo, $anna);

    $predefinito = $crea(['cosa' => 'gantt', 'per' => 'chiunque']);
    $trentaGiorni = Carbon::parse($predefinito->json('data.scade_il'))->diffInDays(now(), true);

    expect($predefinito->json('data.con_codice'))->toBeTrue()
        ->and($trentaGiorni)->toBeGreaterThan(29)->toBeLessThan(31)
        ->and($crea(['cosa' => 'gantt', 'per' => 'chiunque', 'scadenza_giorni' => null])->json('data.scade_il'))->toBeNull()
        ->and($crea(['cosa' => 'gantt', 'per' => 'chiunque', 'scade_il' => now()->addDays(3)->format('Y-m-d')])->json('data.scade_il'))->toBe(Carbon::parse(now()->addDays(3)->format('Y-m-d'), 'Europe/Rome')->endOfDay()->utc()->format('Y-m-d\TH:i:s.v\Z'));

    foreach ([
        [['cosa' => 'documento', 'per' => 'chiunque'], '#/documento_id'],
        [['cosa' => 'gantt', 'per' => 'chiunque', 'documento_id' => 'x'], '#/documento_id'],
        [['cosa' => 'gantt', 'per' => 'chiunque', 'scarica_pdf' => true], '#/scarica_pdf'],
        [['cosa' => 'gantt', 'per' => 'membri', 'con_codice' => true], '#/con_codice'],
        [['cosa' => 'gantt', 'per' => 'membri', 'scadenza_giorni' => 7], '#/scadenza_giorni'],
        [['cosa' => 'gantt', 'per' => 'chiunque', 'scadenza_giorni' => 7, 'scade_il' => now()->addDays(3)->format('Y-m-d')], '#/scade_il'],
        [['cosa' => 'gantt', 'per' => 'chiunque', 'scadenza_giorni' => 5], '#/scadenza_giorni'],
        [['cosa' => 'gantt', 'per' => 'chiunque', 'altro' => 1], '#/altro'],
    ] as [$corpo, $campo]) {
        $r = $crea($corpo);
        expect([$r->status(), $r->json('errors.0.pointer')])->toBe([422, $campo]);
    }

    $nonEsiste = $crea(['cosa' => 'documento', 'per' => 'membri', 'documento_id' => '01k6w2c4e6g8j0m2p4r6t8v0d1']);
    $costi = $crea(['cosa' => 'costi', 'per' => 'chiunque']);

    expect([$nonEsiste->status(), $nonEsiste->json('errors.0.regola')])->toBe([422, 'non_trovato'])
        ->and([$costi->status(), $costi->json('codice')])->toBe([409, 'condivisione_non_ammessa']);
});

it('un documento si condivide solo emesso, con la versione di adesso; `aggiorna` rilegge l’ultima, e la lettura pubblica dà la versione del link', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $modello = alFinto('GET', "/v1/project/progetti/{$progetto}/documenti", null, $anna)->json('data.0.modello');
    $documento = alFinto('POST', "/v1/project/progetti/{$progetto}/documenti", ['modello' => $modello], $anna, intestazioni: chiaveDeiLink('un-documento'))->json('data.id');
    $link = fn (array $altri = []) => alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'documento', 'per' => 'chiunque', 'documento_id' => $documento, 'con_codice' => false] + $altri, $anna);

    $bozza = $link();
    expect([$bozza->status(), $bozza->json('codice')])->toBe([409, 'versione_non_emessa']);

    expect(alFinto('POST', "/v1/project/progetti/{$progetto}/documenti/{$documento}/versioni", [], $anna, intestazioni: chiaveDeiLink('prima-versione'))->status())->toBe(201);
    $nato = $link(['scarica_pdf' => true]);
    $letto = apriUnLinkDiProject(['gettone' => $nato->json('data.gettone')]);

    expect([$nato->status(), $nato->json('data.versione'), $nato->json('data.scarica_pdf'), $nato->json('data.documento_id')])->toBe([201, 1, true, $documento])
        ->and($nato->json('data.titolo'))->toBeString()
        ->and($letto->status())->toBe(200)
        ->and(array_keys($letto->json('data.contenuto')))->toBe(['modello', 'lingua', 'versione', 'emessa_il', 'parti'])
        ->and($letto->json('data.contenuto.versione'))->toBe(1)
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $anna)->json('scelte.documenti.0'))->toMatchArray(['id' => $documento, 'versione' => 1]);

    $pdf = alFinto('PATCH', "/v1/project/progetti/{$progetto}/link/{$nato->json('data.id')}", ['aggiorna' => true], $anna);
    expect([$pdf->status(), $pdf->json('data.versione')])->toBe([200, 1]);

    $gantt = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'chiunque'], $anna)->json('data.id');
    $noDocumento = alFinto('PATCH', "/v1/project/progetti/{$progetto}/link/{$gantt}", ['aggiorna' => true], $anna);
    expect([$noDocumento->status(), $noDocumento->json('errors.0.pointer')])->toBe([422, '#/aggiorna']);
});

it('si apre senza gettone di accesso: il Gantt, la WBS, le risorse e i costi di oggi, con gli importi solo se il link e il workspace li danno', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $apri = function (string $cosa) use ($progetto, $anna) {
        $nato = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => $cosa, 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');

        return apriUnLinkDiProject(['gettone' => $nato['gettone']]);
    };

    $gantt = $apri('gantt');
    $wbs = $apri('wbs');
    $risorse = $apri('risorse');

    expect($gantt->status())->toBe(200)
        ->and(array_keys($gantt->json('data.contenuto.righe.0')))->toBe(['id', 'padre_id', 'codice', 'genere', 'tipo', 'nome', 'riepilogo', 'inizio', 'fine', 'avanzamento', 'predecessori'])
        ->and(array_keys($wbs->json('data.contenuto.righe.0')))->toBe(['id', 'padre_id', 'codice', 'genere', 'tipo', 'nome', 'deliverable', 'responsabile'])
        ->and(array_keys($risorse->json('data.contenuto.risorse.0')))->toBe(['tipo', 'nome', 'ruolo', 'unita'])
        ->and($risorse->json('data.contenuto.risorse.0.nome'))->toBe('Anna Bianchi')
        ->and($risorse->json('data.titolo'))->toBe('Nuovo sito')
        // Gli importi: il workspace non li ammette per i link, quindi `costi` per chiunque non si crea.
        ->and(alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'costi', 'per' => 'chiunque'], $anna)->json('codice'))->toBe('condivisione_non_ammessa');

    expect(alFinto('PATCH', '/v1/project/impostazioni', ['link_importi' => true], $anna)->status())->toBe(200);
    $conImporti = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'costi', 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $letto = apriUnLinkDiProject(['gettone' => $conImporti['gettone']]);

    expect([$conImporti['importi'], $letto->json('data.contenuto.valuta')])->toBe([true, 'EUR'])
        ->and(array_keys($letto->json('data.contenuto')))->toBe(['valuta', 'bac', 'budget_massimo', 'fasi'])
        ->and($letto->json('data.contenuto.bac'))->toMatchArray(['valuta' => 'EUR']);

    // Spegnerli vale subito anche su un link nato con gli importi: i numeri ci sono e valgono null.
    alFinto('PATCH', '/v1/project/impostazioni', ['link_importi' => false], $anna);
    expect(apriUnLinkDiProject(['gettone' => $conImporti['gettone']])->json('data.contenuto'))->toBe(['valuta' => 'EUR', 'bac' => null, 'budget_massimo' => null, 'fasi' => []]);
});

it('un link sconosciuto, scaduto, revocato o di un progetto eliminato è sempre lo stesso 404 link_non_valido; il codice vuole 403, e dopo 5 errori il link si blocca', function () {
    [$finto, , $progetto, $anna] = conUnProgettoPerILink();
    $nato = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => true], $anna)->json('data');
    $sconosciuto = apriUnLinkDiProject(['gettone' => str_repeat('a', 43)]);

    expect([$sconosciuto->status(), $sconosciuto->json('codice')])->toBe([404, 'link_non_valido']);

    $senzaCodice = apriUnLinkDiProject(['gettone' => $nato['gettone']]);
    $sbagliato = apriUnLinkDiProject(['gettone' => $nato['gettone'], 'codice' => $nato['codice'] === '000000' ? '111111' : '000000']);

    expect([$senzaCodice->status(), $senzaCodice->json('codice')])->toBe([403, 'codice_errato'])
        ->and([$sbagliato->status(), $sbagliato->json('codice')])->toBe([403, 'codice_errato'])
        ->and(apriUnLinkDiProject(['gettone' => $nato['gettone'], 'codice' => $nato['codice']])->status())->toBe(200);

    // Cinque codici sbagliati (uno già dato): il quinto blocca il link per 15 minuti, anche per il codice giusto.
    foreach (range(1, 4) as $_) {
        apriUnLinkDiProject(['gettone' => $nato['gettone'], 'codice' => '999999']);
    }

    $bloccato = apriUnLinkDiProject(['gettone' => $nato['gettone'], 'codice' => $nato['codice']]);

    expect([$bloccato->status(), $bloccato->json('codice')])->toBe([429, 'troppi_tentativi'])
        ->and((int) $bloccato->header('Retry-After'))->toBeGreaterThan(0);

    // Un altro link non ne risente, e il blocco passa dopo 15 minuti.
    $altro = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => true], $anna)->json('data');
    expect(apriUnLinkDiProject(['gettone' => $altro['gettone'], 'codice' => $altro['codice']])->status())->toBe(200);
    Carbon::setTestNow(now()->addMinutes(16));
    expect(apriUnLinkDiProject(['gettone' => $nato['gettone'], 'codice' => $nato['codice']])->status())->toBe(200);
    Carbon::setTestNow();

    // Scaduto: lo stesso errore di un link sconosciuto, e l'anteprima di chi lo ha creato lo vede ancora, `scaduto`.
    $breve = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => false, 'scadenza_giorni' => 7], $anna)->json('data');
    // Il tempo del finto è now(): il gettone di accesso dura 12 ore, quindi la scadenza del link si porta indietro nel link, non si avanza l'orologio.
    Closure::bind(function () use ($progetto, $breve) {
        $this->linkDiProject[$progetto][$breve['id']]['scade_il'] = now()->toImmutable()->subDay();
    }, $finto, $finto::class)();
    $scaduto = apriUnLinkDiProject(['gettone' => $breve['gettone']]);

    expect(senzaIstanzaDelLink($scaduto))->toBe(senzaIstanzaDelLink($sconosciuto))
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link/{$breve['id']}/anteprima", null, $anna)->status())->toBe(200)
        ->and(collect(alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $anna)->json('data'))->firstWhere('id', $breve['id'])['stato'])->toBe('scaduto');

    // Un progetto eliminato.
    expect(alFinto('DELETE', "/v1/project/progetti/{$progetto}", null, $anna)->status())->toBe(204)
        ->and(senzaIstanzaDelLink(apriUnLinkDiProject(['gettone' => $altro['gettone'], 'codice' => $altro['codice']])))->toBe(senzaIstanzaDelLink($sconosciuto));
    expect($finto)->toBeInstanceOf(BackofficeFinto::class);
});

/** Il corpo di un errore senza il campo che cambia a ogni richiesta. */
function senzaIstanzaDelLink(Response $risposta): array
{
    $corpo = $risposta->json();
    unset($corpo['istanza'], $corpo['instance']);

    return [$risposta->status(), $corpo];
}

it('la lettura pubblica ha il suo freno per gettone: oltre 60 al minuto è 429 troppe_richieste, anche per un gettone che non esiste', function () {
    conUnProgettoPerILink();
    $gettone = str_repeat('b', 43);

    foreach (range(1, 60) as $_) {
        expect(apriUnLinkDiProject(['gettone' => $gettone])->status())->toBe(404);
    }

    $oltre = apriUnLinkDiProject(['gettone' => $gettone]);

    expect([$oltre->status(), $oltre->json('codice')])->toBe([429, 'troppe_richieste'])
        ->and(apriUnLinkDiProject(['gettone' => str_repeat('c', 43)])->status())->toBe(404)
        ->and(apriUnLinkDiProject(['gettone' => 5])->status())->toBe(422)
        ->and(apriUnLinkDiProject([])->json('errors.0.pointer'))->toBe('#/gettone');
});

it('revocare un link lo archivia (404 poi, e `Annullamento`), anche a progetto chiuso; l’«Annulla» lo riapre; chi non gestisce tocca solo i suoi', function () {
    [$finto, $studio, $progetto, $anna, $bruno] = conUnProgettoPerILink();
    alFinto('PATCH', '/v1/project/impostazioni', ['link_chi_crea' => 'membri'], $anna);
    $suo = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $diBruno = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'chiunque', 'con_codice' => false], $bruno);

    expect($diBruno->status())->toBe(201)
        ->and(collect(alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $bruno)->json('data'))->pluck('id')->all())->toBe([$diBruno->json('data.id')])
        ->and(collect(alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $anna)->json('data'))->pluck('id')->all())->toBe([$diBruno->json('data.id'), $suo['id']])
        ->and(alFinto('DELETE', "/v1/project/progetti/{$progetto}/link/{$suo['id']}", null, $bruno)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link/{$suo['id']}/anteprima", null, $bruno)->status())->toBe(404);

    $revoca = alFinto('DELETE', "/v1/project/progetti/{$progetto}/link/{$suo['id']}", null, $anna);

    expect($revoca->status())->toBe(204)
        ->and($revoca->header('Annullamento'))->toBeString()
        ->and(apriUnLinkDiProject(['gettone' => $suo['gettone']])->json('codice'))->toBe('link_non_valido')
        ->and(alFinto('DELETE', "/v1/project/progetti/{$progetto}/link/{$suo['id']}", null, $anna)->status())->toBe(404)
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link", null, $anna)->json('data.0.id'))->toBe($diBruno->json('data.id'));

    $annulla = alFinto('POST', "/v1/project/progetti/{$progetto}/scritture/{$revoca->header('Annullamento')}/annullamento", [], $anna, intestazioni: chiaveDeiLink('annulla-la-revoca'));

    expect($annulla->status())->toBe(200)
        ->and(apriUnLinkDiProject(['gettone' => $suo['gettone']])->status())->toBe(200);

    // A progetto chiuso si revoca e si crea un link solo su un documento emesso; la modifica no.
    $documento = unDocumentoEmessoPerILink($progetto, $anna);
    $perDocumento = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'documento', 'per' => 'membri', 'documento_id' => $documento], $anna)->json('data.id');
    Closure::bind(function () use ($progetto) {
        $this->progettiDiProject[$progetto]['chiuso_il'] = now()->toImmutable();
    }, $finto, $finto::class)();

    $chiuso = fn (string $verbo, string $coda, ?array $corpo = null) => alFinto($verbo, "/v1/project/progetti/{$progetto}/link{$coda}", $corpo, $anna);

    expect($chiuso('POST', '', ['cosa' => 'gantt', 'per' => 'membri'])->json('codice'))->toBe('progetto_chiuso')
        ->and($chiuso('POST', '', ['cosa' => 'documento', 'per' => 'membri', 'documento_id' => $documento])->status())->toBe(201)
        ->and($chiuso('PATCH', "/{$perDocumento}", ['aggiorna' => true])->json('codice'))->toBe('progetto_chiuso')
        ->and($chiuso('DELETE', "/{$suo['id']}")->status())->toBe(204);
    expect($studio['id'])->toBeString();
});

it('un link per chiunque vale finché chi l’ha creato potrebbe crearlo oggi con la stessa portata: uscito dal workspace o dal team, è 404 link_non_valido come uno inesistente', function () {
    [$finto, $studio, $progetto, $anna, $bruno, $idDiBruno] = conUnProgettoPerILink();
    alFinto('PATCH', '/v1/project/impostazioni', ['link_chi_crea' => 'membri'], $anna);
    $nato = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => false], $bruno)->json('data');
    $sconosciuto = apriUnLinkDiProject(['gettone' => str_repeat('d', 43)]);
    $tienilo = fn (Closure $fai) => Closure::bind($fai, $finto, $finto::class)();

    expect(apriUnLinkDiProject(['gettone' => $nato['gettone']])->status())->toBe(200);

    // Con le scelte che non ammettono più un membro, Bruno non potrebbe crearlo oggi.
    alFinto('PATCH', '/v1/project/impostazioni', ['link_chi_crea' => 'gestisce'], $anna);
    expect(senzaIstanzaDelLink(apriUnLinkDiProject(['gettone' => $nato['gettone']])))->toBe(senzaIstanzaDelLink($sconosciuto));
    alFinto('PATCH', '/v1/project/impostazioni', ['link_chi_crea' => 'membri'], $anna);
    expect(apriUnLinkDiProject(['gettone' => $nato['gettone']])->status())->toBe(200);

    // Fuori dal team, scende a `lettura`: non crea più link.
    $risorsa = $tienilo(fn () => array_key_first(array_filter($this->progettiDiProject[$progetto]['risorse'], fn (array $r) => ($r['nominato']['utente_id'] ?? null) === $idDiBruno)));
    expect(alFinto('DELETE', "/v1/project/progetti/{$progetto}/risorse/{$risorsa}", null, $anna)->status())->toBe(204)
        ->and(senzaIstanzaDelLink(apriUnLinkDiProject(['gettone' => $nato['gettone']])))->toBe(senzaIstanzaDelLink($sconosciuto));

    // Rientrato nel team torna a valere; uscito dal workspace, no.
    expect(alFinto('POST', "/v1/project/progetti/{$progetto}/risorse", ['tipo' => 'membro', 'utente_id' => $idDiBruno], $anna, intestazioni: chiaveDeiLink('bruno-rientra'))->status())->toBe(201)
        ->and(apriUnLinkDiProject(['gettone' => $nato['gettone']])->status())->toBe(200);
    $tienilo(function () use ($studio, $idDiBruno) {
        unset($this->membri[$studio['id']][$idDiBruno]);
    });
    expect(senzaIstanzaDelLink(apriUnLinkDiProject(['gettone' => $nato['gettone']])))->toBe(senzaIstanzaDelLink($sconosciuto));
});

it('un documento letto da un link dà ciò che l’accesso del link vede: senza importi mai il budget massimo, mai stakeholder, rischi e budget per voce, e le celle che non vede sono null', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $modelli = array_column(alFinto('GET', "/v1/project/progetti/{$progetto}/documenti", null, $anna)->json('data'), 'modello');
    $fontiDeiBlocchi = [];
    $documenti = [];

    foreach ($modelli as $modello) {
        $id = alFinto('POST', "/v1/project/progetti/{$progetto}/documenti", ['modello' => $modello], $anna, intestazioni: chiaveDeiLink('doc-'.$modello))->json('data.id');
        expect(alFinto('POST', "/v1/project/progetti/{$progetto}/documenti/{$id}/versioni", [], $anna, intestazioni: chiaveDeiLink('emissione-'.$modello))->status())->toBe(201);
        $documenti[$id] = $modello;

        foreach (alFinto('GET', "/v1/project/progetti/{$progetto}/documenti/{$id}", null, $anna)->json('data.parti') as $parte) {
            $fontiDeiBlocchi[$parte['id']] = $parte['fonte'];
        }
    }

    $obiettivo = ['obiettivo_perche', 'business_case', 'giustificazione_problema', 'giustificazione_benefici'];
    $budgetMassimo = ['sponsor_date_budget_massimo', 'budget_totale'];
    $riservate = ['budget_per_voce', 'stakeholder', 'rischi', 'rischi_alti', 'rischi_avvenuti', 'rischi_alti_questioni_aperte', 'lezioni', 'richieste_modifica'];
    // Gli importi di un link li dà il workspace alla sua nascita (`importi` non è un campo del corpo).
    $crea = fn () => array_map(
        fn (string $id) => alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'documento', 'per' => 'chiunque', 'documento_id' => $id, 'con_codice' => false], $anna)->json('data.gettone'),
        array_keys($documenti),
    );
    $letto = function (array $gettoni) {
        $parti = [];
        $valori = [];

        foreach ($gettoni as $gettone) {
            $letto = apriUnLinkDiProject(['gettone' => $gettone]);
            expect($letto->status())->toBe(200);

            foreach ($letto->json('data.contenuto.parti') as $parte) {
                $parti[$parte['id']] = $parte;

                foreach ($parte['valori'] ?? [] as $nome => $cella) {
                    $valori[$nome][] = $cella;
                }
            }
        }

        return [$parti, $valori];
    };
    $fonti = fn (array $parti) => array_values(array_unique(array_filter(array_map(fn (string $id) => $fontiDeiBlocchi[$id] ?? null, array_keys($parti)))));

    // Senza importi: l'accesso `link`. L'obiettivo c'è, il budget massimo, gli stakeholder e i rischi no.
    [$parti, $valori] = $letto($crea());
    expect($fonti($parti))->toContain(...array_intersect($obiettivo, array_values($fontiDeiBlocchi)))
        ->and(array_values(array_intersect($fonti($parti), [...$budgetMassimo, ...$riservate])))->toBe([])
        ->and(array_values(array_intersect($budgetMassimo, array_values($fontiDeiBlocchi))))->not->toBe([])
        ->and($valori['obiettivo'] ?? [])->not->toBe([])
        ->and(array_filter($valori['budget'] ?? []))->toBe([])
        ->and(array_filter($valori['rischialti'] ?? []))->toBe([])
        ->and(array_filter($valori['obiettivo'] ?? []))->not->toBe([]);

    // Con gli importi (e il workspace che li ammette): `link_importi` vede anche il budget massimo e il budget del progetto, mai gli stakeholder, i rischi e il budget per voce.
    expect(alFinto('PATCH', '/v1/project/impostazioni', ['link_importi' => true], $anna)->status())->toBe(200);
    $conImporti = $crea();
    [$parti, $valori] = $letto($conImporti);
    expect($fonti($parti))->toContain(...array_intersect([...$obiettivo, ...$budgetMassimo], array_values($fontiDeiBlocchi)))
        ->and(array_values(array_intersect($fonti($parti), $riservate)))->toBe([])
        ->and(array_filter($valori['budget'] ?? []))->not->toBe([])
        ->and(array_filter($valori['rischialti'] ?? []))->toBe([]);

    // Spegnere gli importi nel workspace vale subito: di nuovo l'accesso `link`.
    alFinto('PATCH', '/v1/project/impostazioni', ['link_importi' => false], $anna);
    [$parti, $valori] = $letto($conImporti);
    expect(array_values(array_intersect($fonti($parti), [...$budgetMassimo, ...$riservate])))->toBe([])
        ->and(array_filter($valori['budget'] ?? []))->toBe([]);
});

it('link.modifica con scade_il: null la toglie a un link per chiunque, una data valida la cambia, e su un link per membri qualunque scade_il, anche null, è 422 dati_non_validi su #/scade_il', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $modifica = fn (string $id, array $corpo) => alFinto('PATCH', "/v1/project/progetti/{$progetto}/link/{$id}", $corpo, $anna);
    $perChiunque = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $perMembri = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'membri'], $anna)->json('data');

    expect($perChiunque['scade_il'])->toBeString();

    // Una data valida resta com'è: la fine di quel giorno nel fuso dell’azienda (#4897).
    $dopo = $modifica($perChiunque['id'], ['scade_il' => now()->addDays(5)->format('Y-m-d')]);
    expect([$dopo->status(), $dopo->json('data.scade_il')])->toBe([200, Carbon::parse(now()->addDays(5)->format('Y-m-d'), 'Europe/Rome')->endOfDay()->utc()->format('Y-m-d\TH:i:s.v\Z')]);

    // Il corpo vuoto resta com'è: 422 su `#` (almeno un campo), e la scadenza non cambia.
    $vuoto = $modifica($perChiunque['id'], []);
    expect([$vuoto->status(), $vuoto->json('errors.0.pointer')])->toBe([422, '#'])
        ->and(apriUnLinkDiProject(['gettone' => $perChiunque['gettone']])->json('data.scade_il'))->toBe($dopo->json('data.scade_il'));

    // null la toglie.
    $tolta = $modifica($perChiunque['id'], ['scade_il' => null]);
    expect([$tolta->status(), $tolta->json('data.scade_il'), $tolta->json('data.stato')])->toBe([200, null, 'attivo'])
        ->and(apriUnLinkDiProject(['gettone' => $perChiunque['gettone']])->json('data.scade_il'))->toBeNull();

    // Un link per membri non ha scadenza: ogni valore, anche null, è 422.
    foreach ([null, now()->addDays(5)->format('Y-m-d')] as $valore) {
        $no = $modifica($perMembri['id'], ['scade_il' => $valore]);

        expect([$no->status(), $no->json('codice'), $no->json('errors.0.pointer')])->toBe([422, 'dati_non_validi', '#/scade_il']);
    }

    expect($modifica($perMembri['id'], [])->json('errors.0.pointer'))->toBe('#');
});

it('la pagina del link ha l’intestazione dell’azienda del workspace, e il logo si legge senza gettone di accesso: 404 senza logo, WebP mai in cache con il logo, gli errori del link come nella lettura', function () {
    [$finto, $studio, $progetto, $anna] = conUnProgettoPerILink();
    $tienilo = fn (Closure $fai) => Closure::bind($fai, $finto, $finto::class)();
    $azienda = $tienilo(fn () => $this->workspace[$studio['id']]['azienda_id']);
    $link = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'wbs', 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $logo = fn (array $corpo) => alFinto('POST', '/v1/project/pubblico/link/logo/lettura', $corpo);

    // Solo il nome: il resto è null, e senza logo il logo è 404.
    $vuota = apriUnLinkDiProject(['gettone' => $link['gettone']])->json('data.azienda');
    expect(array_keys($vuota))->toBe(['nome', 'partita_iva', 'sito', 'indirizzo', 'email', 'telefono', 'logo_aggiornato_il'])
        ->and([$vuota['partita_iva'], $vuota['sito'], $vuota['indirizzo'], $vuota['email'], $vuota['telefono'], $vuota['logo_aggiornato_il']])->toBe([null, null, null, null, null, null])
        ->and([$logo(['gettone' => $link['gettone']])->status(), $logo(['gettone' => $link['gettone']])->json('codice')])->toBe([404, 'non_trovato']);

    // Con i dati dell'azienda e il logo.
    $tienilo(function () use ($azienda) {
        $this->datiAziende[$azienda] = [...$this->datiAziende[$azienda], 'partita_iva' => 'IT01234567890', 'email' => 'info@example.com', 'telefono' => '+39 02 1234567',
            'indirizzo' => ['via' => 'Via Roma', 'civico' => '12', 'cap' => '20121', 'citta' => 'Milano', 'provincia' => 'MI', 'paese' => 'IT'], 'logo_aggiornato_il' => '2027-01-05T09:30:00.000Z'];
        $this->loghiDelleAziende[$azienda] = 'v1';
    });
    $piena = apriUnLinkDiProject(['gettone' => $link['gettone']])->json('data.azienda');
    $conLogo = $logo(['gettone' => $link['gettone']]);

    expect($piena['partita_iva'])->toBe('IT01234567890')
        ->and($piena['indirizzo']['citta'])->toBe('Milano')
        ->and($piena['logo_aggiornato_il'])->toBe('2027-01-05T09:30:00.000Z')
        ->and(array_keys($piena))->not->toContain('id')
        ->and($conLogo->status())->toBe(200)
        ->and($conLogo->header('Content-Type'))->toBe('image/webp')
        ->and($conLogo->header('Cache-Control'))->toContain('no-store')
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link/{$link['id']}/anteprima", null, $anna)->json('data.azienda'))->toBe($piena);

    // Gli errori sono quelli del link: sconosciuto, corpo che non va.
    $sconosciuto = $logo(['gettone' => str_repeat('d', 43)]);
    expect([$sconosciuto->status(), $sconosciuto->json('codice')])->toBe([404, 'link_non_valido'])
        ->and($logo([])->status())->toBe(422);
});

it('il PDF di un link si legge senza gettone di accesso solo se è di un documento creato con scarica_pdf: `scarica_pdf` lo dice nella lettura, il resto è 404 non_trovato, e il PDF non si mette in cache (#5149)', function () {
    [, , $progetto, $anna] = conUnProgettoPerILink();
    $documento = unDocumentoEmessoPerILink($progetto, $anna);
    $crea = fn (array $corpo) => alFinto('POST', "/v1/project/progetti/{$progetto}/link", $corpo + ['per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $pdf = fn (array $corpo) => alFinto('POST', '/v1/project/pubblico/link/pdf/lettura', $corpo);
    $conPdf = $crea(['cosa' => 'documento', 'documento_id' => $documento, 'scarica_pdf' => true]);
    $senzaPdf = $crea(['cosa' => 'documento', 'documento_id' => $documento]);
    $gantt = $crea(['cosa' => 'gantt']);

    $scarica = $pdf(['gettone' => $conPdf['gettone']]);

    expect(apriUnLinkDiProject(['gettone' => $conPdf['gettone']])->json('data.scarica_pdf'))->toBeTrue()
        ->and(apriUnLinkDiProject(['gettone' => $senzaPdf['gettone']])->json('data.scarica_pdf'))->toBeFalse()
        ->and(apriUnLinkDiProject(['gettone' => $gantt['gettone']])->json('data.scarica_pdf'))->toBeFalse()
        ->and($scarica->status())->toBe(200)
        ->and($scarica->header('Content-Type'))->toBe('application/pdf')
        ->and($scarica->header('Content-Disposition'))->toStartWith('attachment; filename="')->not->toContain($conPdf['gettone'])
        ->and($scarica->header('Cache-Control'))->toContain('no-store');

    foreach ([$senzaPdf, $gantt] as $spento) {
        $no = $pdf(['gettone' => $spento['gettone']]);
        expect([$no->status(), $no->json('codice')])->toBe([404, 'non_trovato']);
    }

    $sconosciuto = $pdf(['gettone' => str_repeat('d', 43)]);
    expect([$sconosciuto->status(), $sconosciuto->json('codice')])->toBe([404, 'link_non_valido'])
        ->and($pdf([])->status())->toBe(422);
});

it('link.revoca.crea tiene il link nell’elenco con stato revocato e revocato_il, la pagina pubblica non lo apre più, la seconda revoca dà lo stesso istante, e un altro è 404 (#4717)', function () {
    [, , $progetto, $anna, $bruno] = conUnProgettoPerILink();
    $perChiunque = alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'chiunque', 'con_codice' => false], $anna)->json('data');
    $revoca = fn (string $id, string $gettone) => alFinto('POST', "/v1/project/progetti/{$progetto}/link/{$id}/revoca", [], $gettone);

    expect($perChiunque['revocato_il'])->toBeNull()
        ->and(apriUnLinkDiProject(['gettone' => $perChiunque['gettone']])->status())->toBe(200)
        ->and($revoca($perChiunque['id'], $bruno)->status())->toBe(404);

    $prima = $revoca($perChiunque['id'], $anna);
    expect([$prima->status(), $prima->json('data.stato')])->toBe([200, 'revocato'])
        ->and($prima->json('data.revocato_il'))->toBeString();

    $seconda = $revoca($perChiunque['id'], $anna);
    expect($seconda->json('data.revocato_il'))->toBe($prima->json('data.revocato_il'));

    $aperto = apriUnLinkDiProject(['gettone' => $perChiunque['gettone']]);
    $nellElenco = collect(alFinto('GET', "/v1/project/progetti/{$progetto}/link", [], $anna)->json('data'))->firstWhere('id', $perChiunque['id']);

    expect([$aperto->status(), $aperto->json('codice')])->toBe([404, 'link_non_valido'])
        ->and($nellElenco['stato'])->toBe('revocato');
});

it('il finto legge la scadenza e «oggi» nel fuso dell’azienda, non in Europe/Rome (#4897)', function () {
    [, $studio, $progetto, $anna] = conUnProgettoPerILink();
    expect(alFinto('PATCH', "/v1/aziende/{$studio['azienda_id']}", ['fuso_orario' => 'America/New_York'], $anna)->status())->toBe(200);
    // A New York è ancora il 7, in UTC e a Roma già l'8.
    $this->travelTo(Carbon::parse('2027-01-08 02:00:00', 'UTC'));
    $gettone = alFinto('POST', '/v1/gettoni', ['workspace_id' => $studio['id']], entraNelFinto('anna@example.com')['gettone']['gettone'])->json('data.gettone');
    $crea = fn (string $giorno) => alFinto('POST', "/v1/project/progetti/{$progetto}/link", ['cosa' => 'gantt', 'per' => 'chiunque', 'scade_il' => $giorno], $gettone);

    expect($crea('2027-01-07')->status())->toBe(422);
    $nato = $crea('2027-01-08');

    expect($nato->json('data.scade_il'))->toBe('2027-01-09T04:59:59.999Z')
        ->and(alFinto('GET', "/v1/project/progetti/{$progetto}/link/{$nato->json('data.id')}/anteprima", null, $gettone)->json('data.fuso_orario'))->toBe('America/New_York');
});
