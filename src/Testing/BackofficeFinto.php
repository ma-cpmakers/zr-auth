<?php

namespace Zeiras\Auth\Testing;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use DateTimeZone;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use LogicException;
use Random\Randomizer;
use SensitiveParameter;
use stdClass;
use Zeiras\Auth\Eventi\Firma;
use Zeiras\Auth\Testing\Finto\AiBoard;
use Zeiras\Auth\Testing\Finto\AiBoardProposte;
use Zeiras\Auth\Testing\Finto\AiBoardRegole;
use Zeiras\Auth\Testing\Finto\AiBoardAgenti;
use Zeiras\Auth\Testing\Finto\Chiavi;
use Zeiras\Auth\Testing\Finto\BookingsPrenotazioni;
use Zeiras\Auth\Testing\Finto\Crm;
use Zeiras\Auth\Testing\Finto\Flow;
use Zeiras\Auth\Testing\Finto\Fornitori;
use Zeiras\Auth\Testing\Finto\Provenienza;
use Zeiras\Auth\Testing\Finto\CrmAcquisti;
use Zeiras\Auth\Testing\Finto\CrmAvanzate;
use Zeiras\Auth\Testing\Finto\CrmCampi;
use Zeiras\Auth\Testing\Finto\CrmEsportazioni;
use Zeiras\Auth\Testing\Finto\CrmViste;
use Zeiras\Auth\Testing\Finto\CrmCatalogo;
use Zeiras\Auth\Testing\Finto\CrmElenchi;
use Zeiras\Auth\Testing\Finto\CrmFatture;
use Zeiras\Auth\Testing\Finto\CrmAbbonamenti;
use Zeiras\Auth\Testing\Finto\CrmRate;
use Zeiras\Auth\Testing\Finto\CrmEsiti;
use Zeiras\Auth\Testing\Finto\CrmMercati;
use Zeiras\Auth\Testing\Finto\CrmPrezzi;
use Zeiras\Auth\Testing\Finto\CrmStati;
use Zeiras\Auth\Testing\Finto\BoardFunzioni;
use Zeiras\Auth\Testing\Finto\BoardPadri;
use Zeiras\Auth\Testing\Finto\BoardRuoliEpiche;
use Zeiras\Auth\Testing\Finto\CrmPersonalizzazione;
use Zeiras\Auth\Testing\Finto\CrmPreventivi;
use Zeiras\Auth\Testing\Finto\CrmDocumenti;
use Zeiras\Auth\Testing\Finto\CrmPreventiviPubblici;
use Zeiras\Auth\Testing\Finto\CrmProfili;
use Zeiras\Auth\Testing\Finto\CrmScadenze;
use Zeiras\Auth\Testing\Finto\CrmUnioni;
use Zeiras\Auth\Testing\Finto\CrmValori;
use Zeiras\Auth\Testing\Finto\CrmValoriFiltri;
use Zeiras\Auth\Testing\Finto\Eventi;
use Zeiras\Auth\Testing\Finto\Gate;
use Zeiras\Auth\Testing\Finto\NomeScritto;
use Zeiras\Auth\Testing\Finto\Contatti;
use Zeiras\Auth\Testing\Finto\PrivacyCancellazioni;
use Zeiras\Auth\Testing\Finto\NotifichePreferenze;
use Zeiras\Auth\Testing\Finto\Problema;
use Zeiras\Auth\Testing\Finto\Regola;
use Zeiras\Auth\Testing\Finto\RichiestaSconosciuta;
use Zeiras\Auth\Testing\Finto\Riepiloghi;
use Zeiras\Auth\Testing\Finto\Retrospettiva;
use Zeiras\Auth\Testing\Finto\Staff;
use Zeiras\Auth\Testing\Finto\StaffAssistenza;
use Zeiras\Auth\Testing\Finto\StaffUtenti;
use Zeiras\Auth\Testing\Finto\StaffWorkspace;
use Zeiras\Auth\Testing\Finto\ProjectChiusura;
use Zeiras\Auth\Testing\Finto\ProjectParti;
use Zeiras\Auth\Testing\Finto\ProjectRigheAllegati;
use Zeiras\Auth\Testing\Finto\ProjectRigheCommenti;
use Zeiras\Auth\Testing\Finto\ProjectRigheCrm;
use Zeiras\Auth\Testing\Finto\ProjectRighePromemoria;
use Zeiras\Auth\Testing\Finto\SchedeCrm;
use Zeiras\Auth\Testing\Finto\Scrumban;
use Zeiras\Auth\Testing\Finto\Sprint;
use Zeiras\Auth\Testing\Finto\SenzaCarattereNullo;
use Zeiras\Auth\Testing\Finto\Testi;
use Zeiras\Auth\Testing\Finto\Todo;
use Zeiras\Auth\Testing\Finto\TodoCrm;
use Zeiras\Auth\Testing\Finto\TodoPromemoria;
use Zeiras\Auth\Testing\Finto\UscitaAzienda;

/**
 * Il backoffice finto, per i test dei frontend (nota 5721): risponde alle chiamate di /v1 come zr-backoffice, senza rete
 * e senza database, con le forme del contratto, i codici del catalogo, i testi del backoffice e i suoi freni. Che risponda
 * come il contratto lo prova la CI del backoffice, che passa ogni sua risposta alla validazione del contratto vero (D17).
 *
 *     $finto = BackofficeFinto::attiva();
 *     $anna = $finto->persona('anna@example.com', 'una password lunga e sicura');
 *     $studio = $finto->workspace('Studio Anna', $anna);
 *
 * Fa i metodi del nucleo (registrarsi, entrare, uscire, il gettone di un workspace, la verifica dell'email) e le letture
 * della persona e del workspace: io.mostra, io.workspace.elenca, app.elenca, workspace.membri.elenca, e la nascita di un workspace, io.workspace.crea. La registrazione è
 * chiusa come nel backoffice, finché il test non dà la lista dei consentiti (consenti()) o la apre (apri(), che vale solo
 * con Turnstile acceso); Turnstile è spento, finché il test non lo accende (accendiTurnstile()) o lo guasta
 * (guastaTurnstile()).
 *
 * I dati nascono dai metodi del finto, mai da campi comodi nelle risposte: il codice di verifica si legge da
 * ultimoCodice(), che fa da casella di posta. Il tempo è now(): un test lo sposta con travel(). Una chiamata di /v1 che il
 * finto non conosce lancia RichiestaSconosciuta; una chiamata che non va alle API resta agli altri Http::fake del test.
 */
final class BackofficeFinto
{
    use AiBoard;
    use AiBoardProposte;
    use AiBoardRegole;
    use AiBoardAgenti;
    use Chiavi;
    use BoardFunzioni;
    use BoardPadri;
    use BoardRuoliEpiche;
    use BookingsPrenotazioni;
    use Contatti;
    use Provenienza;
    use PrivacyCancellazioni;
    use NotifichePreferenze;
    use Crm;
    use CrmEsportazioni;
    use CrmViste;
    use Flow;
    use Fornitori;
    use CrmAcquisti;
    use CrmAvanzate;
    use CrmCampi;
    use CrmCatalogo;
    use CrmElenchi;
    use CrmFatture;
    use CrmAbbonamenti;

    use CrmRate;
    use CrmEsiti;
    use CrmMercati;
    use CrmPrezzi;
    use CrmStati;
    use CrmPersonalizzazione;
    use CrmPreventivi;
    use CrmDocumenti;
    use CrmPreventiviPubblici;
    use Gate;
    use ProjectParti;
    use ProjectRigheAllegati;
    use ProjectRigheCommenti;
    use ProjectRigheCrm;
    use ProjectRighePromemoria;
    use ProjectChiusura;
    use SchedeCrm;
    use Retrospettiva;
    use Staff;
    use Riepiloghi;
    use StaffAssistenza;
    use StaffUtenti;
    use StaffWorkspace;
    use Scrumban;
    use Sprint;
    use CrmProfili;
    use CrmScadenze;
    use CrmUnioni;
    use CrmValori;
    use CrmValoriFiltri;
    use Eventi;
    use UscitaAzienda;
    use Todo;
    use TodoCrm;
    use TodoPromemoria;
    use \Zeiras\Auth\Testing\Finto\AziendeLogo;
    use \Zeiras\Auth\Testing\Finto\Project;
    use \Zeiras\Auth\Testing\Finto\ProjectDelega;
    use \Zeiras\Auth\Testing\Finto\ProjectLink;
    use \Zeiras\Auth\Testing\Finto\ProjectAnteprime;
    use \Zeiras\Auth\Testing\Finto\ProjectRichieste;
    use \Zeiras\Auth\Testing\Finto\ProjectGate;
    use \Zeiras\Auth\Testing\Finto\ProjectMetodo;
    use \Zeiras\Auth\Testing\Finto\ProjectProdotti;
    use \Zeiras\Auth\Testing\Finto\ProjectDocumenti;
    use \Zeiras\Auth\Testing\Finto\ProjectModelli;
    use \Zeiras\Auth\Testing\Finto\ProjectRegistri;
    use \Zeiras\Auth\Testing\Finto\ProjectRighe;
    use \Zeiras\Auth\Testing\Finto\ProjectScritture;

    /** La risposta del widget che il finto accetta con Turnstile acceso: quella che danno i tasti di prova di Cloudflare. */
    public const TURNSTILE_VALIDO = 'XXXX.DUMMY.TOKEN.XXXX';

    /** Il client registrato che il finto riconosce (#1447) e il suo segreto: con `ZR_AUTH_CLIENTE=finto` e questo come ZR_BACKOFFICE_SEGRETO il client firma e il finto verifica. */
    public const CLIENTE = 'finto';

    public const SEGRETO_DEL_CLIENTE = 'segreto-del-client-finto-0123456789abcdef';

    /**
     * Chi scambia il codice di un'app (config `catalogo.client_dell_app` e `catalogo.client_di_sistema` del backoffice, #3344): per ogni app, i client firmati che possono
     * scambiare un codice nato per lei; i client di sistema (il monitoraggio e la UAT) scambiano quello di qualunque app. `finto` è il client di prova del finto, e
     * vale per ogni app: un modulo che nei suoi test firma come `finto` non cambia. Il finto firma con lo stesso segreto per tutti i nomi: quale nome firma lo decide il test.
     */
    private const CLIENT_DELL_APP = ['aiboard' => ['aiboard'], 'bookings' => ['bookings'], 'business' => ['business'], 'crm' => ['crm'], 'flow' => ['flow'], 'pm' => ['board'], 'project' => ['project'], 'support' => ['support']];

    private const CLIENT_DI_SISTEMA = ['monitor', 'uat'];

    /** Le app in cui si entra anche spente, per la vetrina (`zeiras.ingressi_a_modulo_spento` del backoffice, #4859). */
    private const APP_CON_VETRINA = ['project', 'crm', 'bookings'];

    /** Il solo client che scambia il codice di `ingressi.staff.crea` (#3445): nemmeno un client di sistema. */
    private const CLIENT_DELLO_STAFF = 'superadmin';

    /** La password che il finto dà per trapelata, al posto di Have I Been Pwned: utenti.crea la rifiuta. */
    public const PASSWORD_TRAPELATA = 'una password trapelata';

    private const DOCUMENTAZIONE = 'https://docs.zeiras.com/v1/';

    /** I tetti delle attese di una scheda e della catena (Tetti del backoffice, #1457). */
    private const ATTESE_IN_USCITA = 10;

    /** Le richieste di «Avvisami al lancio» vive di una persona (ModuloInteresse::TETTO del backoffice, #2869). */
    private const MODULI_INTERESSE_TETTO = 50;

    private const ATTESE_IN_ENTRATA = 50;

    private const CATENA = 20;

    /** Le notifiche che una lettura in blocco segna al più, e quelle di un giro (IoNotificheController, #1411). */
    private const NOTIFICHE_PER_CHIAMATA = 5000;

    /** Un istante ISO 8601 con il fuso (`Z` o un offset), con o senza frazione di secondo (IoNotificheController::ISO_CON_FUSO). */
    private const ISO_CON_FUSO = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|[+-]\d{2}:\d{2})$/';

    /** L'app di un tipo di evento, dal primo prefisso che il tipo ha (config/catalogo.php del backoffice, `prefissi`). */
    /** I prefissi dei tipi di notifica e l'app, come `catalogo.prefissi` del backoffice (anche quelli di `crm.`, `board.` e `bookings.`, che non sono eventi: #3323). */
    private const PREFISSI_DELLE_APP = ['com.zeiras.board.' => 'pm', 'com.zeiras.crm.' => 'crm', 'com.zeiras.bookings.' => 'bookings', 'com.zeiras.flow.' => 'flow', 'com.zeiras.project.' => 'project', 'crm.' => 'crm', 'board.' => 'pm', 'bookings.' => 'bookings', 'project.' => 'project'];

    /** I quattro metodi di una board (#2928). */
    public const METODI_DELLA_BOARD = ['kanban', 'scrum', 'scrumban', 'waterfall'];

    private const SCHEDE_VISITATE = 2000;

    /** Le voci di ogni fonte nuova di ricerca.crea, e le parole distinte del termine che contano (FontiDellaCornice del backoffice). */
    private const RICERCA_TETTO = 10;

    private const RICERCA_PAROLE = 8;

    /** Se `impagina` legge i suoi parametri dal corpo (ricerca.crea): un cursore che non vale è 422 sul pointer, non sul parametro. */
    private bool $parametriDelCorpo = false;

    /** L'id della lista di ogni scheda del finto, che non modella le liste. */
    private const LISTA_DI_PROVA = 'lista-di-prova';

    /** Il passo fra le posizioni delle schede e la soglia oltre cui si rinumera (Posizioni del backoffice, #1418). */
    private const PASSO_DELLE_POSIZIONI = 1024;

    private const SOGLIA_DELLE_POSIZIONI = 1_000_000_000;

    /** I soli metodi che il gettone nato da un link di Bookings apre (AmbitoDelGettone::AMMESSI): l'uscita. */
    private const AMMESSI_DEL_LINK = ['accessi.corrente.elimina'];

    /** Le app che hanno uno spazio per il cliente (config `catalogo.clienti` del backoffice, #3304): ingressi.clienti.crea le accetta. */
    private const APP_PER_I_CLIENTI = ['bookings'];

    /** I soli metodi che il gettone ristretto del cliente apre (MetodiDelCliente::ELENCO, #3304): `*` copre ogni metodo sotto il prefisso. */
    private const METODI_DEL_CLIENTE = ['accessi.corrente.elimina', 'io.mostra', 'io.modifica', 'io.prenotazioni.*'];

    /** I metodi che il finto fa: verbo, percorso, operationId. */
    private const METODI = [
        ['POST', '#^/v1/staff/accessi$#', 'staff.accessi.crea'],
        ['POST', '#^/v1/staff/accessi/verifica$#', 'staff.accessi.verifica.crea'],
        ['DELETE', '#^/v1/staff/accessi/corrente$#', 'staff.accessi.corrente.elimina'],
        ['GET', '#^/v1/staff/corrente$#', 'staff.corrente.mostra'],
        ['GET', '#^/v1/staff/impersonificazioni$#', 'staff.impersonificazioni.elenca'],
        ['DELETE', '#^/v1/staff/impersonificazioni/([^/]+)$#', 'staff.impersonificazioni.elimina'],
        ['POST', '#^/v1/staff/utenti/([^/]+)/impersonificazioni$#', 'staff.utenti.impersonificazioni.crea'],
        ['POST', '#^/v1/staff/inviti/accettazione$#', 'staff.inviti.accettazione.crea'],
        ['POST', '#^/v1/staff/totp$#', 'staff.totp.crea'],
        ['POST', '#^/v1/staff/totp/conferma$#', 'staff.totp.conferma.crea'],
        ['POST', '#^/v1/staff/totp/codici-di-recupero$#', 'staff.totp.codici-di-recupero.crea'],
        ['GET', '#^/v1/staff/app$#', 'staff.app.elenca'],
        ['GET', '#^/v1/staff/utenti/conteggi$#', 'staff.utenti.conteggi.mostra'],
        ['GET', '#^/v1/staff/workspace/conteggi$#', 'staff.workspace.conteggi.mostra'],
        ['GET', '#^/v1/staff/workspace$#', 'staff.workspace.elenca'],
        ['POST', '#^/v1/staff/workspace/ricerca$#', 'staff.workspace.ricerca.crea'],
        ['POST', '#^/v1/staff/workspace/([^/]+)/project/nominativi/ricerca$#', 'staff.workspace.project.nominativi.ricerca.crea'],
        ['POST', '#^/v1/staff/workspace/([^/]+)/project/nominativi/anonimizzazione$#', 'staff.workspace.project.nominativi.anonimizzazione.crea'],
        ['GET', '#^/v1/staff/workspace/([^/]+)/app$#', 'staff.workspace.app.elenca'],
        ['PATCH', '#^/v1/staff/workspace/([^/]+)/app/([^/]+)$#', 'staff.workspace.app.modifica'],
        ['GET', '#^/v1/staff/workspace/([^/]+)/membri$#', 'staff.workspace.membri.elenca'],
        ['PATCH', '#^/v1/staff/workspace/([^/]+)/membri/([^/]+)$#', 'staff.workspace.membri.modifica'],
        ['DELETE', '#^/v1/staff/workspace/([^/]+)/membri/([^/]+)$#', 'staff.workspace.membri.elimina'],
        ['PATCH', '#^/v1/staff/workspace/([^/]+)/proprietario$#', 'staff.workspace.proprietario.modifica'],
        ['POST', '#^/v1/staff/workspace/([^/]+)/sospensione$#', 'staff.workspace.sospensione.crea'],
        ['DELETE', '#^/v1/staff/workspace/([^/]+)/sospensione$#', 'staff.workspace.sospensione.elimina'],
        ['POST', '#^/v1/staff/workspace/([^/]+)/eliminazione$#', 'staff.workspace.eliminazione.crea'],
        ['DELETE', '#^/v1/staff/workspace/([^/]+)/eliminazione$#', 'staff.workspace.eliminazione.elimina'],
        ['GET', '#^/v1/staff/workspace/([^/]+)$#', 'staff.workspace.mostra'],
        ['PATCH', '#^/v1/staff/workspace/([^/]+)$#', 'staff.workspace.modifica'],
        ['GET', '#^/v1/staff/utenti$#', 'staff.utenti.elenca'],
        ['POST', '#^/v1/staff/utenti/ricerca$#', 'staff.utenti.ricerca.crea'],
        ['POST', '#^/v1/staff/utenti/ricerca/esportazioni$#', 'staff.utenti.ricerca.esportazioni.crea'],
        ['GET', '#^/v1/staff/utenti/([^/]+)$#', 'staff.utenti.mostra'],
        ['PATCH', '#^/v1/staff/utenti/([^/]+)$#', 'staff.utenti.modifica'],
        ['DELETE', '#^/v1/staff/utenti/([^/]+)/cambio-email$#', 'staff.utenti.cambio-email.elimina'],
        ['GET', '#^/v1/staff/utenti/([^/]+)/registro$#', 'staff.utenti.registro.elenca'],
        ['POST', '#^/v1/staff/utenti/([^/]+)/sospensione$#', 'staff.utenti.sospensione.crea'],
        ['DELETE', '#^/v1/staff/utenti/([^/]+)/sospensione$#', 'staff.utenti.sospensione.elimina'],
        ['DELETE', '#^/v1/staff/utenti/([^/]+)/sessioni$#', 'staff.utenti.sessioni.elimina'],
        ['POST', '#^/v1/staff/utenti/([^/]+)/password/recupero$#', 'staff.utenti.password.recupero.crea'],
        ['POST', '#^/v1/staff/utenti/([^/]+)/esportazioni$#', 'staff.utenti.esportazioni.crea'],
        ['GET', '#^/v1/staff/esportazioni/([^/]+)$#', 'staff.esportazioni.mostra'],
        ['POST', '#^/v1/staff/esportazioni/([^/]+)/scaricamento$#', 'staff.esportazioni.scaricamento.crea'],
        ['GET', '#^/v1/staff/registro$#', 'staff.registro.elenca'],
        ['POST', '#^/v1/staff/registro/ricerca$#', 'staff.registro.ricerca.crea'],
        ['POST', '#^/v1/staff/registro/esportazioni$#', 'staff.registro.esportazioni.crea'],
        ['GET', '#^/v1/staff$#', 'staff.elenca'],
        ['POST', '#^/v1/staff$#', 'staff.crea'],
        ['GET', '#^/v1/staff/([^/]+)$#', 'staff.mostra'],
        ['PATCH', '#^/v1/staff/([^/]+)$#', 'staff.modifica'],
        ['DELETE', '#^/v1/staff/([^/]+)$#', 'staff.elimina'],
        ['POST', '#^/v1/staff/([^/]+)/totp/reimpostazione$#', 'staff.totp.reimpostazione.crea'],
        ['POST', '#^/v1/accessi$#', 'accessi.crea'],
        ['POST', '#^/v1/accessi/codici$#', 'accessi.codici.crea'],
        ['POST', '#^/v1/sfide$#', 'sfide.crea'],
        ['POST', '#^/v1/accessi/codici/verifica$#', 'accessi.codici.verifica.crea'],
        ['POST', '#^/v1/accessi/link$#', 'accessi.link.crea'],
        ['GET', '#^/v1/accessi$#', 'accessi.elenca'],
        ['GET', '#^/v1/accessi/corrente$#', 'accessi.corrente.mostra'],
        ['DELETE', '#^/v1/accessi/corrente$#', 'accessi.corrente.elimina'],
        ['DELETE', '#^/v1/accessi/altri$#', 'accessi.altri.elimina'],
        ['POST', '#^/v1/accessi/conferma$#', 'accessi.conferma.crea'],
        ['POST', '#^/v1/io/email/cambio$#', 'io.email.cambio.crea'],
        ['POST', '#^/v1/io/email/cambio/verifica$#', 'io.email.cambio.verifica.crea'],
        ['POST', '#^/v1/io/esportazioni$#', 'io.esportazioni.crea'],
        ['GET', '#^/v1/io/esportazioni/([^/]+)$#', 'io.esportazioni.mostra'],
        ['GET', '#^/v1/io/esportazioni/([^/]+)/archivio$#', 'io.esportazioni.archivio.mostra'],
        ['POST', '#^/v1/workspace/esportazioni$#', 'workspace.esportazioni.crea'],
        ['GET', '#^/v1/workspace/esportazioni/([^/]+)$#', 'workspace.esportazioni.mostra'],
        ['POST', '#^/v1/workspace/esportazioni/([^/]+)/scaricamento$#', 'workspace.esportazioni.scaricamento.crea'],
        ['DELETE', '#^/v1/accessi/([^/]+)$#', 'accessi.elimina'],
        ['GET', '#^/v1/ricerca$#', 'ricerca.elenca'],
        ['POST', '#^/v1/ricerca$#', 'ricerca.crea'],
        ['POST', '#^/v1/luoghi/suggerimenti$#', 'luoghi.suggerimenti.crea'],
        ['POST', '#^/v1/luoghi/dettaglio$#', 'luoghi.dettaglio.crea'],
        ['GET', '#^/v1/board/cartelle$#', 'board.cartelle.elenca'],
        ['GET', '#^/v1/project/modelli-documento$#', 'project.modelli-documento.elenca'],
        ['GET', '#^/v1/project/modelli-documento/([^/]+)/anteprima$#', 'project.modelli-documento.anteprima.mostra'],
        ['GET', '#^/v1/project/modelli-documento/([^/]+)$#', 'project.modelli-documento.mostra'],
        ['POST', '#^/v1/project/modelli-documento/([^/]+)/parti$#', 'project.modelli-documento.parti.crea'],
        ['PATCH', '#^/v1/project/modelli-documento/([^/]+)/parti/([^/]+)$#', 'project.modelli-documento.parti.modifica'],
        ['DELETE', '#^/v1/project/modelli-documento/([^/]+)/parti/([^/]+)$#', 'project.modelli-documento.parti.elimina'],
        ['POST', '#^/v1/project/modelli-documento/([^/]+)/ripristino$#', 'project.modelli-documento.ripristino.crea'],
        ['GET', '#^/v1/project/impostazioni$#', 'project.impostazioni.mostra'],
        ['PATCH', '#^/v1/project/impostazioni$#', 'project.impostazioni.modifica'],
        ['GET', '#^/v1/project/attivita$#', 'project.attivita.elenca'],
        ['GET', '#^/v1/project/riepilogo$#', 'project.riepilogo.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/riepilogo$#', 'project.progetti.riepilogo.mostra'],
        ['GET', '#^/v1/project/passaggi/board$#', 'project.passaggi.board.elenca'],
        ['POST', '#^/v1/project/passaggi/anteprima$#', 'project.passaggi.anteprima.crea'],
        ['POST', '#^/v1/project/passaggi$#', 'project.passaggi.crea'],
        ['GET', '#^/v1/project/passaggi/([^/]+)$#', 'project.passaggi.mostra'],
        ['POST', '#^/v1/project/passaggi/([^/]+)/annullamento$#', 'project.passaggi.annullamento.crea'],
        ['GET', '#^/v1/project/progetti$#', 'project.progetti.elenca'],
        ['POST', '#^/v1/project/progetti$#', 'project.progetti.crea'],
        ['POST', '#^/v1/project/progetti/ricerca$#', 'project.progetti.ricerca.crea'],
        ['POST', '#^/v1/project/nominativi/ricerca$#', 'project.nominativi.ricerca.crea'],
        ['POST', '#^/v1/project/nominativi/anonimizzazione$#', 'project.nominativi.anonimizzazione.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)$#', 'project.progetti.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)$#', 'project.progetti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)$#', 'project.progetti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/nomine$#', 'project.progetti.nomine.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/nomine$#', 'project.progetti.nomine.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/nomine/([^/]+)$#', 'project.progetti.nomine.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/risorse$#', 'project.progetti.risorse.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/risorse$#', 'project.progetti.risorse.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/risorse/([^/]+)$#', 'project.progetti.risorse.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/risorse/([^/]+)$#', 'project.progetti.risorse.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe$#', 'project.progetti.righe.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe$#', 'project.progetti.righe.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)$#', 'project.progetti.righe.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)$#', 'project.progetti.righe.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)$#', 'project.progetti.righe.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/spostamento$#', 'project.progetti.righe.spostamento.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/allegati$#', 'project.progetti.righe.allegati.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/allegati$#', 'project.progetti.righe.allegati.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/allegati/([^/]+)/contenuto$#', 'project.progetti.righe.allegati.contenuto.mostra'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/allegati/([^/]+)$#', 'project.progetti.righe.allegati.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/promemoria$#', 'project.progetti.righe.promemoria.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/promemoria$#', 'project.progetti.righe.promemoria.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/promemoria/([^/]+)$#', 'project.progetti.righe.promemoria.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/commenti$#', 'project.progetti.righe.commenti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/commenti$#', 'project.progetti.righe.commenti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/commenti/([^/]+)$#', 'project.progetti.righe.commenti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/commenti/([^/]+)$#', 'project.progetti.righe.commenti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/crm$#', 'project.progetti.righe.crm.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/crm$#', 'project.progetti.righe.crm.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/crm/([^/]+)$#', 'project.progetti.righe.crm.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/registrazioni$#', 'project.progetti.registrazioni.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/lavoro$#', 'project.progetti.lavoro.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/registrazioni$#', 'project.progetti.righe.registrazioni.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/registrazioni/([^/]+)$#', 'project.progetti.righe.registrazioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/consuntivi$#', 'project.progetti.consuntivi.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/voci$#', 'project.progetti.righe.voci.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/consuntivi$#', 'project.progetti.righe.consuntivi.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/assegnazioni$#', 'project.progetti.righe.assegnazioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/assegnazioni/([^/]+)$#', 'project.progetti.righe.assegnazioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/righe/([^/]+)/assegnazioni/([^/]+)$#', 'project.progetti.righe.assegnazioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/costi$#', 'project.progetti.costi.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/domini$#', 'project.progetti.domini.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/tolleranze$#', 'project.progetti.tolleranze.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/indici$#', 'project.progetti.indici.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/indici$#', 'project.progetti.indici.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/documenti$#', 'project.progetti.documenti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti$#', 'project.progetti.documenti.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)$#', 'project.progetti.documenti.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)$#', 'project.progetti.documenti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)$#', 'project.progetti.documenti.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/parti$#', 'project.progetti.documenti.parti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/parti/([^/]+)$#', 'project.progetti.documenti.parti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/parti/([^/]+)$#', 'project.progetti.documenti.parti.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/ripristino$#', 'project.progetti.documenti.ripristino.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/versioni$#', 'project.progetti.documenti.versioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/versioni$#', 'project.progetti.documenti.versioni.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/versioni/([^/]+)$#', 'project.progetti.documenti.versioni.mostra'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/bozza$#', 'project.progetti.documenti.bozza.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/parti/([^/]+)/file$#', 'project.progetti.documenti.parti.file.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/documenti/([^/]+)/parti/([^/]+)/file$#', 'project.progetti.documenti.parti.file.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/rapporti$#', 'project.progetti.rapporti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/rapporti$#', 'project.progetti.rapporti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/rapporti/([^/]+)$#', 'project.progetti.rapporti.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/carico$#', 'project.progetti.carico.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/carico/celle$#', 'project.progetti.carico.celle.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/carico/accettazioni$#', 'project.progetti.carico.accettazioni.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/scritture/([^/]+)/annullamento$#', 'project.progetti.scritture.annullamento.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/stakeholder$#', 'project.progetti.stakeholder.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/stakeholder$#', 'project.progetti.stakeholder.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/stakeholder/([^/]+)$#', 'project.progetti.stakeholder.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/stakeholder/([^/]+)$#', 'project.progetti.stakeholder.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/rischi$#', 'project.progetti.rischi.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/rischi$#', 'project.progetti.rischi.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/rischi/([^/]+)$#', 'project.progetti.rischi.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/rischi/([^/]+)$#', 'project.progetti.rischi.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/registri/conteggi$#', 'project.progetti.registri.conteggi.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/questioni$#', 'project.progetti.questioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/questioni$#', 'project.progetti.questioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/questioni/([^/]+)$#', 'project.progetti.questioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/questioni/([^/]+)$#', 'project.progetti.questioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/decisioni$#', 'project.progetti.decisioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/decisioni$#', 'project.progetti.decisioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/decisioni/([^/]+)$#', 'project.progetti.decisioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/decisioni/([^/]+)$#', 'project.progetti.decisioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/lezioni$#', 'project.progetti.lezioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/lezioni$#', 'project.progetti.lezioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/lezioni/([^/]+)$#', 'project.progetti.lezioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/lezioni/([^/]+)$#', 'project.progetti.lezioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/qualita$#', 'project.progetti.qualita.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/qualita$#', 'project.progetti.qualita.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/qualita/([^/]+)$#', 'project.progetti.qualita.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/qualita/([^/]+)$#', 'project.progetti.qualita.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/diario$#', 'project.progetti.diario.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/diario$#', 'project.progetti.diario.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/diario/([^/]+)$#', 'project.progetti.diario.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/diario/([^/]+)$#', 'project.progetti.diario.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/calendario$#', 'project.progetti.calendario.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/raci$#', 'project.progetti.raci.elenca'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/raci/([^/]+)$#', 'project.progetti.raci.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/ruoli$#', 'project.progetti.ruoli.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/metodo$#', 'project.progetti.metodo.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/metodo$#', 'project.progetti.metodo.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/benefici$#', 'project.progetti.benefici.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/benefici$#', 'project.progetti.benefici.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/benefici/([^/]+)$#', 'project.progetti.benefici.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/benefici/([^/]+)$#', 'project.progetti.benefici.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/comunicazioni$#', 'project.progetti.comunicazioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/comunicazioni$#', 'project.progetti.comunicazioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/comunicazioni/([^/]+)$#', 'project.progetti.comunicazioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/comunicazioni/([^/]+)$#', 'project.progetti.comunicazioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/cambiamenti-organizzativi$#', 'project.progetti.cambiamenti-organizzativi.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/cambiamenti-organizzativi$#', 'project.progetti.cambiamenti-organizzativi.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/cambiamenti-organizzativi/([^/]+)$#', 'project.progetti.cambiamenti-organizzativi.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/cambiamenti-organizzativi/([^/]+)$#', 'project.progetti.cambiamenti-organizzativi.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/informazioni$#', 'project.progetti.informazioni.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/informazioni$#', 'project.progetti.informazioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/informazioni/([^/]+)$#', 'project.progetti.informazioni.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/informazioni/([^/]+)$#', 'project.progetti.informazioni.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/approvvigionamenti$#', 'project.progetti.approvvigionamenti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/approvvigionamenti$#', 'project.progetti.approvvigionamenti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/approvvigionamenti/([^/]+)$#', 'project.progetti.approvvigionamenti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/approvvigionamenti/([^/]+)$#', 'project.progetti.approvvigionamenti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/conformita$#', 'project.progetti.conformita.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/conformita$#', 'project.progetti.conformita.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/conformita/([^/]+)$#', 'project.progetti.conformita.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/conformita/([^/]+)$#', 'project.progetti.conformita.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/escalation$#', 'project.progetti.escalation.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/escalation$#', 'project.progetti.escalation.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/escalation/([^/]+)$#', 'project.progetti.escalation.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/escalation/([^/]+)$#', 'project.progetti.escalation.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/ambiente$#', 'project.progetti.ambiente.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/ambiente$#', 'project.progetti.ambiente.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/ambiente/([^/]+)$#', 'project.progetti.ambiente.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/ambiente/([^/]+)$#', 'project.progetti.ambiente.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/impedimenti$#', 'project.progetti.impedimenti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/impedimenti$#', 'project.progetti.impedimenti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/impedimenti/([^/]+)$#', 'project.progetti.impedimenti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/impedimenti/([^/]+)$#', 'project.progetti.impedimenti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/artefatti$#', 'project.progetti.artefatti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/artefatti$#', 'project.progetti.artefatti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/artefatti/([^/]+)$#', 'project.progetti.artefatti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/artefatti/([^/]+)$#', 'project.progetti.artefatti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/piani$#', 'project.progetti.piani.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/piani$#', 'project.progetti.piani.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/piani/([^/]+)$#', 'project.progetti.piani.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/piani/([^/]+)$#', 'project.progetti.piani.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/prodotti$#', 'project.progetti.prodotti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/prodotti$#', 'project.progetti.prodotti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/prodotti/([^/]+)$#', 'project.progetti.prodotti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/prodotti/([^/]+)$#', 'project.progetti.prodotti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/scrum$#', 'project.progetti.scrum.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/scrum$#', 'project.progetti.scrum.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/dod$#', 'project.progetti.dod.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/dod$#', 'project.progetti.dod.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/dod/([^/]+)$#', 'project.progetti.dod.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/dod/([^/]+)$#', 'project.progetti.dod.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci$#', 'project.progetti.voci.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint$#', 'project.progetti.sprint.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint$#', 'project.progetti.sprint.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)$#', 'project.progetti.sprint.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/andamento$#', 'project.progetti.sprint.andamento.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/giorno$#', 'project.progetti.sprint.giorno.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/revisione$#', 'project.progetti.sprint.revisione.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/revisione$#', 'project.progetti.sprint.revisione.modifica'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/revisione/rientri$#', 'project.progetti.sprint.revisione.rientri.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva$#', 'project.progetti.sprint.retrospettiva.mostra'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva$#', 'project.progetti.sprint.retrospettiva.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/schede$#', 'project.progetti.sprint.retrospettiva.schede.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/schede/([^/]+)$#', 'project.progetti.sprint.retrospettiva.schede.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/schede/([^/]+)$#', 'project.progetti.sprint.retrospettiva.schede.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/schede/([^/]+)/voti$#', 'project.progetti.sprint.retrospettiva.schede.voti.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/schede/([^/]+)/voti$#', 'project.progetti.sprint.retrospettiva.schede.voti.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/retrospettiva/azioni$#', 'project.progetti.sprint.retrospettiva.azioni.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/stime$#', 'project.progetti.stime.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima$#', 'project.progetti.voci.stima.mostra'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima$#', 'project.progetti.voci.stima.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima$#', 'project.progetti.voci.stima.elimina'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima/voto$#', 'project.progetti.voci.stima.voto.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima/voto$#', 'project.progetti.voci.stima.voto.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima/scoperta$#', 'project.progetti.voci.stima.scoperta.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima/giri$#', 'project.progetti.voci.stima.giri.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/stima/fissazione$#', 'project.progetti.voci.stima.fissazione.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/previsione$#', 'project.progetti.previsione.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/rilasci$#', 'project.progetti.rilasci.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/rilasci$#', 'project.progetti.rilasci.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/rilasci/([^/]+)$#', 'project.progetti.rilasci.modifica'],
        ['POST', '#^/v1/project/progetti/([^/]+)/rilasci/([^/]+)/uscita$#', 'project.progetti.rilasci.uscita.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)$#', 'project.progetti.sprint.modifica'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/disponibilita$#', 'project.progetti.sprint.disponibilita.modifica'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/avvio$#', 'project.progetti.sprint.avvio.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/chiusura$#', 'project.progetti.sprint.chiusura.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/sprint/([^/]+)/annullamento$#', 'project.progetti.sprint.annullamento.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci$#', 'project.progetti.voci.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/ricerca$#', 'project.progetti.voci.ricerca.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/spostamenti$#', 'project.progetti.voci.spostamenti.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/modifiche$#', 'project.progetti.voci.modifiche.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/eliminazioni$#', 'project.progetti.voci.eliminazioni.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)$#', 'project.progetti.voci.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)$#', 'project.progetti.voci.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)$#', 'project.progetti.voci.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/divisione$#', 'project.progetti.voci.divisione.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/criteri$#', 'project.progetti.voci.criteri.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/criteri/([^/]+)$#', 'project.progetti.voci.criteri.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/criteri/([^/]+)$#', 'project.progetti.voci.criteri.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/allegati$#', 'project.progetti.voci.allegati.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/allegati$#', 'project.progetti.voci.allegati.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/allegati/([^/]+)/contenuto$#', 'project.progetti.voci.allegati.contenuto.mostra'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/allegati/([^/]+)$#', 'project.progetti.voci.allegati.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/commenti$#', 'project.progetti.voci.commenti.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/commenti$#', 'project.progetti.voci.commenti.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/commenti/([^/]+)$#', 'project.progetti.voci.commenti.modifica'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/commenti/([^/]+)$#', 'project.progetti.voci.commenti.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/crm$#', 'project.progetti.voci.crm.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/crm$#', 'project.progetti.voci.crm.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/voci/([^/]+)/crm/([^/]+)$#', 'project.progetti.voci.crm.elimina'],
        ['GET', '#^/v1/project/progetti/([^/]+)/cronologia$#', 'project.progetti.cronologia.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/gate$#', 'project.progetti.gate.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/piani-iniziali$#', 'project.progetti.piani-iniziali.elenca'],
        ['GET', '#^/v1/project/progetti/([^/]+)/piani-iniziali/([^/]+)$#', 'project.progetti.piani-iniziali.mostra'],
        ['GET', '#^/v1/project/progetti/([^/]+)/gate/([^/]+)$#', 'project.progetti.gate.mostra'],
        ['POST', '#^/v1/project/progetti/([^/]+)/gate/([^/]+)/approvazione$#', 'project.progetti.gate.approvazione.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/gate/([^/]+)/decisioni$#', 'project.progetti.gate.decisioni.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/cronologia/([^/]+)$#', 'project.progetti.cronologia.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/chiusura$#', 'project.progetti.chiusura.mostra'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/chiusura$#', 'project.progetti.chiusura.modifica'],
        ['POST', '#^/v1/project/progetti/([^/]+)/chiusura/accettazione$#', 'project.progetti.chiusura.accettazione.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/chiusura/accettazione$#', 'project.progetti.chiusura.accettazione.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/chiusura/conferma$#', 'project.progetti.chiusura.conferma.crea'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/chiusura/conferma$#', 'project.progetti.chiusura.conferma.elimina'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/delega$#', 'project.progetti.delega.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/link$#', 'project.progetti.link.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/link$#', 'project.progetti.link.crea'],
        ['PATCH', '#^/v1/project/progetti/([^/]+)/link/([^/]+)$#', 'project.progetti.link.modifica'],
        ['GET', '#^/v1/project/progetti/([^/]+)/link/([^/]+)/anteprima$#', 'project.progetti.link.anteprima.mostra'],
        ['DELETE', '#^/v1/project/progetti/([^/]+)/link/([^/]+)$#', 'project.progetti.link.elimina'],
        ['POST', '#^/v1/project/progetti/([^/]+)/link/([^/]+)/revoca$#', 'project.progetti.link.revoca.crea'],
        ['POST', '#^/v1/project/pubblico/link/lettura$#', 'project.pubblico.link.lettura.crea'],
        ['POST', '#^/v1/project/pubblico/link/file/lettura$#', 'project.pubblico.link.file.lettura.crea'],
        ['POST', '#^/v1/project/pubblico/link/logo/lettura$#', 'project.pubblico.link.logo.lettura.crea'],
        ['POST', '#^/v1/project/pubblico/link/pdf/lettura$#', 'project.pubblico.link.pdf.lettura.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/piano/anteprime$#', 'project.progetti.piano.anteprime.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/richieste$#', 'project.progetti.richieste.elenca'],
        ['POST', '#^/v1/project/progetti/([^/]+)/richieste$#', 'project.progetti.richieste.crea'],
        ['GET', '#^/v1/project/progetti/([^/]+)/richieste/([^/]+)$#', 'project.progetti.richieste.mostra'],
        ['POST', '#^/v1/project/progetti/([^/]+)/richieste/([^/]+)/decisione$#', 'project.progetti.richieste.decisione.crea'],
        ['POST', '#^/v1/project/progetti/([^/]+)/richieste/([^/]+)/ritiro$#', 'project.progetti.richieste.ritiro.crea'],
        ['GET', '#^/v1/board/funzioni$#', 'board.funzioni.elenca'],
        ['PATCH', '#^/v1/board/funzioni/([^/]+)$#', 'board.funzioni.modifica'],
        ['GET', '#^/v1/board/board$#', 'board.board.elenca'],
        ['GET', '#^/v1/board/schede$#', 'board.schede.elenca'],
        ['GET', '#^/v1/board/schede/([^/]+)$#', 'board.schede.mostra'],
        ['POST', '#^/v1/board/schede/([^/]+)/spostamento$#', 'board.schede.spostamento.crea'],
        ['POST', '#^/v1/board/schede/([^/]+)/trasferimento$#', 'board.schede.trasferimento.crea'],
        ['POST', '#^/v1/board/schede/([^/]+)/trasferimento/anteprima$#', 'board.schede.trasferimento.anteprima.crea'],
        ['POST', '#^/v1/board/schede/([^/]+)/completamento$#', 'board.schede.completamento.crea'],
        ['DELETE', '#^/v1/board/schede/([^/]+)/completamento$#', 'board.schede.completamento.elimina'],
        ['GET', '#^/v1/board/schede/([^/]+)/collegamenti$#', 'board.schede.collegamenti.elenca'],
        ['POST', '#^/v1/board/schede/([^/]+)/collegamenti$#', 'board.schede.collegamenti.crea'],
        ['DELETE', '#^/v1/board/schede/([^/]+)/collegamenti/([^/]+)$#', 'board.schede.collegamenti.elimina'],
        ['GET', '#^/v1/board/schede/([^/]+)/figlie$#', 'board.schede.figlie.elenca'],
        ['GET', '#^/v1/board/schede/([^/]+)/crm$#', 'board.schede.crm.elenca'],
        ['POST', '#^/v1/board/schede/([^/]+)/crm$#', 'board.schede.crm.crea'],
        ['DELETE', '#^/v1/board/schede/([^/]+)/crm/([^/]+)$#', 'board.schede.crm.elimina'],
        ['POST', '#^/v1/board/schede/([^/]+)/gate/richiesta$#', 'board.schede.gate.richiesta.crea'],
        ['POST', '#^/v1/board/schede/([^/]+)/gate/annullamento$#', 'board.schede.gate.annullamento.crea'],
        ['POST', '#^/v1/board/schede/([^/]+)/gate/decisione$#', 'board.schede.gate.decisione.crea'],
        ['GET', '#^/v1/board/sprint$#', 'board.sprint.elenca'],
        ['POST', '#^/v1/board/sprint$#', 'board.sprint.crea'],
        ['GET', '#^/v1/board/sprint/([^/]+)$#', 'board.sprint.mostra'],
        ['PATCH', '#^/v1/board/sprint/([^/]+)$#', 'board.sprint.modifica'],
        ['POST', '#^/v1/board/sprint/([^/]+)/avvio$#', 'board.sprint.avvio.crea'],
        ['POST', '#^/v1/board/sprint/([^/]+)/chiusura$#', 'board.sprint.chiusura.crea'],
        ['GET', '#^/v1/board/sprint/([^/]+)/schede-non-completate$#', 'board.sprint.schede-non-completate.elenca'],
        ['GET', '#^/v1/board/sprint/([^/]+)/andamento$#', 'board.sprint.andamento.mostra'],
        ['POST', '#^/v1/board/sprint/([^/]+)/retrospettiva$#', 'board.sprint.retrospettiva.crea'],
        ['GET', '#^/v1/board/schede/([^/]+)/voti$#', 'board.schede.voti.elenca'],
        ['POST', '#^/v1/board/schede/([^/]+)/voti$#', 'board.schede.voti.crea'],
        ['DELETE', '#^/v1/board/schede/([^/]+)/voti$#', 'board.schede.voti.elimina'],
        ['POST', '#^/v1/board/board/([^/]+)/pianificazione$#', 'board.board.pianificazione.crea'],
        ['GET', '#^/v1/board/board/([^/]+)/flusso$#', 'board.board.flusso.mostra'],
        ['GET', '#^/v1/board/todo/liste$#', 'board.todo.liste.elenca'],
        ['POST', '#^/v1/board/todo/liste$#', 'board.todo.liste.crea'],
        ['PATCH', '#^/v1/board/todo/liste/([^/]+)$#', 'board.todo.liste.modifica'],
        ['GET', '#^/v1/board/todo/elementi$#', 'board.todo.elementi.elenca'],
        ['POST', '#^/v1/board/todo/elementi$#', 'board.todo.elementi.crea'],
        ['GET', '#^/v1/board/todo/elementi/([^/]+)$#', 'board.todo.elementi.mostra'],
        ['PATCH', '#^/v1/board/todo/elementi/([^/]+)$#', 'board.todo.elementi.modifica'],
        ['DELETE', '#^/v1/board/todo/elementi/([^/]+)$#', 'board.todo.elementi.elimina'],
        ['POST', '#^/v1/board/todo/elementi/([^/]+)/archiviazione$#', 'board.todo.elementi.archiviazione.crea'],
        ['DELETE', '#^/v1/board/todo/elementi/([^/]+)/archiviazione$#', 'board.todo.elementi.archiviazione.elimina'],
        ['POST', '#^/v1/board/todo/elementi/([^/]+)/completamento$#', 'board.todo.elementi.completamento.crea'],
        ['DELETE', '#^/v1/board/todo/elementi/([^/]+)/completamento$#', 'board.todo.elementi.completamento.elimina'],
        ['GET', '#^/v1/board/todo/elementi/([^/]+)/crm$#', 'board.todo.elementi.crm.elenca'],
        ['POST', '#^/v1/board/todo/elementi/([^/]+)/crm$#', 'board.todo.elementi.crm.crea'],
        ['DELETE', '#^/v1/board/todo/elementi/([^/]+)/crm/([^/]+)$#', 'board.todo.elementi.crm.elimina'],
        ['GET', '#^/v1/board/todo/elementi/([^/]+)/promemoria$#', 'board.todo.elementi.promemoria.elenca'],
        ['POST', '#^/v1/board/todo/elementi/([^/]+)/promemoria$#', 'board.todo.elementi.promemoria.crea'],
        ['DELETE', '#^/v1/board/todo/elementi/([^/]+)/promemoria/([^/]+)$#', 'board.todo.elementi.promemoria.elimina'],
        ['GET', '#^/v1/board/todo/riepilogo$#', 'board.todo.riepilogo.mostra'],
        ['GET', '#^/v1/board/todo/tag$#', 'board.todo.tag.elenca'],
        ['GET', '#^/v1/board/board/([^/]+)/ruoli$#', 'board.board.ruoli.elenca'],
        ['PATCH', '#^/v1/board/board/([^/]+)/ruoli$#', 'board.board.ruoli.modifica'],
        ['GET', '#^/v1/viste$#', 'viste.elenca'],
        ['POST', '#^/v1/viste$#', 'viste.crea'],
        ['PATCH', '#^/v1/viste/([^/]+)$#', 'viste.modifica'],
        ['DELETE', '#^/v1/viste/([^/]+)$#', 'viste.elimina'],
        ['GET', '#^/v1/board/board/([^/]+)/viste$#', 'board.board.viste.elenca'],
        ['POST', '#^/v1/board/board/([^/]+)/viste$#', 'board.board.viste.crea'],
        ['PATCH', '#^/v1/board/board/([^/]+)/viste/([^/]+)$#', 'board.board.viste.modifica'],
        ['DELETE', '#^/v1/board/board/([^/]+)/viste/([^/]+)$#', 'board.board.viste.elimina'],
        ['GET', '#^/v1/accessi/provider$#', 'accessi.provider.elenca'],
        ['POST', '#^/v1/accessi/provider/([^/]+)/autorizzazioni$#', 'accessi.provider.autorizzazioni.crea'],
        ['POST', '#^/v1/accessi/provider/([^/]+)$#', 'accessi.provider.crea'],
        ['POST', '#^/v1/accessi/provider/([^/]+)/conferme$#', 'accessi.provider.conferme.crea'],
        ['GET', '#^/v1/io/provider$#', 'io.provider.elenca'],
        ['POST', '#^/v1/io/provider/([^/]+)/autorizzazioni$#', 'io.provider.autorizzazioni.crea'],
        ['POST', '#^/v1/io/provider/([^/]+)$#', 'io.provider.crea'],
        ['DELETE', '#^/v1/io/provider/([^/]+)$#', 'io.provider.elimina'],
        ['GET', '#^/v1/app$#', 'app.elenca'],
        ['PATCH', '#^/v1/app/([^/]+)$#', 'app.modifica'],
        ['PATCH', '#^/v1/assistenti/attivazioni/([^/]+)$#', 'assistenti.attivazioni.modifica'],
        ['GET', '#^/v1/assistenti/attivazioni$#', 'assistenti.attivazioni.elenca'],
        ['GET', '#^/v1/assistenti/riepiloghi$#', 'assistenti.riepiloghi.elenca'],
        ['POST', '#^/v1/assistenti/riepiloghi$#', 'assistenti.riepiloghi.crea'],
        ['GET', '#^/v1/assistenti/riepiloghi/([^/]+)$#', 'assistenti.riepiloghi.mostra'],
        ['POST', '#^/v1/assistenti/riepiloghi/([^/]+)/voci$#', 'assistenti.riepiloghi.voci.crea'],
        ['POST', '#^/v1/gettoni$#', 'gettoni.crea'],
        ['POST', '#^/v1/ingressi$#', 'ingressi.crea'],
        ['POST', '#^/v1/ingressi/clienti$#', 'ingressi.clienti.crea'],
        ['POST', '#^/v1/ingressi/staff$#', 'ingressi.staff.crea'],
        ['POST', '#^/v1/ingressi/scambio$#', 'ingressi.scambio.crea'],
        ['POST', '#^/v1/inviti/accettazione$#', 'inviti.accettazione.crea'],
        ['POST', '#^/v1/inviti/verifica$#', 'inviti.verifica.crea'],
        ['POST', '#^/v1/preventivi/pubblici/lettura$#', 'preventivi.pubblici.lettura.crea'],
        ['POST', '#^/v1/preventivi/pubblici/accettazione$#', 'preventivi.pubblici.accettazione.crea'],
        ['POST', '#^/v1/preventivi/pubblici/richieste$#', 'preventivi.pubblici.richieste.crea'],
        ['POST', '#^/v1/documenti/pubblici/lettura$#', 'documenti.pubblici.lettura.crea'],
        ['POST', '#^/v1/documenti/pubblici/firma$#', 'documenti.pubblici.firma.crea'],
        ['POST', '#^/v1/link/accettazione$#', 'link.accettazione.crea'],
        ['POST', '#^/v1/link/verifica$#', 'link.verifica.crea'],
        ['GET', '#^/v1/io$#', 'io.mostra'],
        ['GET', '#^/v1/io/notifiche$#', 'io.notifiche.elenca'],
        ['GET', '#^/v1/io/notifiche/preferenze$#', 'io.notifiche.preferenze.mostra'],
        ['PATCH', '#^/v1/io/notifiche/preferenze$#', 'io.notifiche.preferenze.modifica'],
        ['POST', '#^/v1/contatti$#', 'contatti.crea'],
        ['POST', '#^/v1/privacy/cancellazioni$#', 'privacy.cancellazioni.crea'],
        ['GET', '#^/v1/privacy/cancellazioni/([^/]+)$#', 'privacy.cancellazioni.mostra'],
        ['POST', '#^/v1/privacy/cancellazioni/([^/]+)/conferma$#', 'privacy.cancellazioni.conferma.crea'],
        ['POST', '#^/v1/notifiche/disiscrizione$#', 'notifiche.disiscrizione.crea'],
        ['POST', '#^/v1/notifiche/disiscrizione/verifica$#', 'notifiche.disiscrizione.verifica.crea'],
        ['POST', '#^/v1/io/notifiche/letture$#', 'io.notifiche.letture.crea'],
        ['PATCH', '#^/v1/io/notifiche/([^/]+)/lettura$#', 'io.notifiche.lettura.modifica'],
        ['GET', '#^/v1/aziende/([^/]+)$#', 'aziende.mostra'],
        ['PATCH', '#^/v1/aziende/([^/]+)$#', 'aziende.modifica'],
        ['GET', '#^/v1/aziende/([^/]+)/profilo$#', 'aziende.profilo.mostra'],
        ['PATCH', '#^/v1/aziende/([^/]+)/profilo$#', 'aziende.profilo.modifica'],
        ['GET', '#^/v1/aziende/([^/]+)/workspace$#', 'aziende.workspace.elenca'],
        ['GET', '#^/v1/aziende/([^/]+)/logo$#', 'aziende.logo.mostra'],
        ['PATCH', '#^/v1/aziende/([^/]+)/logo$#', 'aziende.logo.modifica'],
        ['DELETE', '#^/v1/aziende/([^/]+)/logo$#', 'aziende.logo.elimina'],
        ['GET', '#^/v1/io/aziende$#', 'io.aziende.elenca'],
        ['POST', '#^/v1/io/aziende/([^/]+)/uscita$#', 'io.aziende.uscita.crea'],
        ['GET', '#^/v1/eventi$#', 'eventi.elenca'],
        ['GET', '#^/v1/eventi/ultimo$#', 'eventi.ultimo.mostra'],
        ['POST', '#^/v1/io/inviti/verifica$#', 'io.inviti.verifica.crea'],
        ['PATCH', '#^/v1/io$#', 'io.modifica'],
        ['DELETE', '#^/v1/io$#', 'io.elimina'],
        ['POST', '#^/v1/io/email/codice$#', 'io.email.codice.crea'],
        ['POST', '#^/v1/io/email/verifica$#', 'io.email.verifica.crea'],
        ['PATCH', '#^/v1/io/password$#', 'io.password.modifica'],
        ['POST', '#^/v1/io/presenza$#', 'io.presenza.crea'],
        ['GET', '#^/v1/io/workspace$#', 'io.workspace.elenca'],
        ['POST', '#^/v1/io/workspace$#', 'io.workspace.crea'],
        ['DELETE', '#^/v1/io/workspace/([^/]+)$#', 'io.workspace.elimina'],
        ['DELETE', '#^/v1/io/workspace/([^/]+)/eliminazione$#', 'io.workspace.eliminazione.elimina'],
        ['GET', '#^/v1/lingue$#', 'lingue.elenca'],
        ['POST', '#^/v1/password/recupero$#', 'password.recupero.crea'],
        ['POST', '#^/v1/password/reimpostazione$#', 'password.reimpostazione.crea'],
        ['POST', '#^/v1/utenti$#', 'utenti.crea'],
        ['PATCH', '#^/v1/workspace$#', 'workspace.modifica'],
        ['DELETE', '#^/v1/workspace$#', 'workspace.elimina'],
        ['DELETE', '#^/v1/workspace/eliminazione$#', 'workspace.eliminazione.elimina'],
        ['GET', '#^/v1/workspace/contenuti$#', 'workspace.contenuti.mostra'],
        ['GET', '#^/v1/legale/documenti$#', 'legale.documenti.elenca'],
        ['GET', '#^/v1/legale/accettazioni$#', 'legale.accettazioni.elenca'],
        ['POST', '#^/v1/legale/accettazioni$#', 'legale.accettazioni.crea'],
        ['GET', '#^/v1/moduli/interesse$#', 'moduli.interesse.elenca'],
        ['POST', '#^/v1/moduli/([^/]+)/interesse$#', 'moduli.interesse.crea'],
        ['DELETE', '#^/v1/moduli/([^/]+)/interesse$#', 'moduli.interesse.elimina'],
        ['GET', '#^/v1/flow/conti$#', 'flow.conti.elenca'],
        ['POST', '#^/v1/flow/conti$#', 'flow.conti.crea'],
        ['POST', '#^/v1/flow/conti/esportazione$#', 'flow.conti.esportazione.crea'],
        ['GET', '#^/v1/flow/conti/([^/]+)$#', 'flow.conti.mostra'],
        ['PATCH', '#^/v1/flow/conti/([^/]+)$#', 'flow.conti.modifica'],
        ['DELETE', '#^/v1/flow/conti/([^/]+)$#', 'flow.conti.elimina'],
        ['POST', '#^/v1/flow/conti/([^/]+)/archiviazione$#', 'flow.conti.archiviazione.crea'],
        ['DELETE', '#^/v1/flow/conti/([^/]+)/archiviazione$#', 'flow.conti.archiviazione.elimina'],
        ['GET', '#^/v1/flow/conti/([^/]+)/importazioni$#', 'flow.conti.importazioni.elenca'],
        ['POST', '#^/v1/flow/conti/([^/]+)/importazioni$#', 'flow.conti.importazioni.crea'],
        ['POST', '#^/v1/flow/conti/([^/]+)/importazioni/([^/]+)/annullamento$#', 'flow.conti.importazioni.annullamento.crea'],
        ['GET', '#^/v1/flow/categorie$#', 'flow.categorie.elenca'],
        ['GET', '#^/v1/flow/movimenti$#', 'flow.movimenti.elenca'],
        ['GET', '#^/v1/flow/movimenti/totali$#', 'flow.movimenti.totali.mostra'],
        ['POST', '#^/v1/flow/movimenti$#', 'flow.movimenti.crea'],
        ['POST', '#^/v1/flow/movimenti/ricerca$#', 'flow.movimenti.ricerca.crea'],
        ['GET', '#^/v1/flow/movimenti/([^/]+)$#', 'flow.movimenti.mostra'],
        ['PATCH', '#^/v1/flow/movimenti/([^/]+)$#', 'flow.movimenti.modifica'],
        ['DELETE', '#^/v1/flow/movimenti/([^/]+)$#', 'flow.movimenti.elimina'],
        ['GET', '#^/v1/flow/business/versions$#', 'flow.business.versions.elenca'],
        ['POST', '#^/v1/flow/business/versions$#', 'flow.business.versions.crea'],
        ['GET', '#^/v1/flow/business/versions/([^/]+)$#', 'flow.business.versions.mostra'],
        ['GET', '#^/v1/flow/regole$#', 'flow.regole.elenca'],
        ['POST', '#^/v1/flow/regole$#', 'flow.regole.crea'],
        ['DELETE', '#^/v1/flow/regole/([^/]+)$#', 'flow.regole.elimina'],
        ['POST', '#^/v1/flow/regole/([^/]+)/applicazioni$#', 'flow.regole.applicazioni.crea'],
        ['POST', '#^/v1/flow/cancellazioni$#', 'flow.cancellazioni.crea'],
        ['GET', '#^/v1/io/finanze/conservati$#', 'io.finanze.conservati.elenca'],
        ['POST', '#^/v1/io/finanze/([^/]+)/cancellazione$#', 'io.finanze.cancellazione.crea'],
        ['GET', '#^/v1/flow/fisse$#', 'flow.fisse.elenca'],
        ['POST', '#^/v1/flow/fisse$#', 'flow.fisse.crea'],
        ['DELETE', '#^/v1/flow/fisse/([^/]+)$#', 'flow.fisse.elimina'],
        ['GET', '#^/v1/flow/collegamenti$#', 'flow.collegamenti.elenca'],
        ['POST', '#^/v1/flow/collegamenti$#', 'flow.collegamenti.crea'],
        ['POST', '#^/v1/flow/collegamenti/([^/]+)/sincronizzazioni$#', 'flow.collegamenti.sincronizzazioni.crea'],
        ['POST', '#^/v1/flow/collegamenti/([^/]+)/rinnovo$#', 'flow.collegamenti.rinnovo.crea'],
        ['DELETE', '#^/v1/flow/collegamenti/([^/]+)$#', 'flow.collegamenti.elimina'],
        ['GET', '#^/v1/flow/ricorrenti$#', 'flow.ricorrenti.elenca'],
        ['GET', '#^/v1/flow/ricorrenti/([^/]+)$#', 'flow.ricorrenti.mostra'],
        ['PATCH', '#^/v1/flow/ricorrenti/([^/]+)$#', 'flow.ricorrenti.modifica'],
        ['GET', '#^/v1/flow/avvisi$#', 'flow.avvisi.elenca'],
        ['GET', '#^/v1/flow/avvisi/([^/]+)$#', 'flow.avvisi.mostra'],
        ['PATCH', '#^/v1/flow/avvisi/([^/]+)$#', 'flow.avvisi.modifica'],
        ['GET', '#^/v1/flow/bilancio$#', 'flow.bilancio.mostra'],
        ['PATCH', '#^/v1/flow/bilancio/entrate$#', 'flow.bilancio.entrate.modifica'],
        ['GET', '#^/v1/flow/riepiloghi/([^/]+)$#', 'flow.riepiloghi.mostra'],
        ['GET', '#^/v1/flow/riepiloghi/([^/]+)/esportazione$#', 'flow.riepiloghi.esportazione.mostra'],
        ['GET', '#^/v1/flow/previsioni/([^/]+)$#', 'flow.previsioni.mostra'],
        ['GET', '#^/v1/flow/membri/([^/]+)/uscita$#', 'flow.membri.uscita.mostra'],
        ['GET', '#^/v1/flow/futuro$#', 'flow.futuro.mostra'],
        ['GET', '#^/v1/flow/futuro/calendario$#', 'flow.futuro.calendario.elenca'],
        ['GET', '#^/v1/aiboard/projects$#', 'aiboard.projects.elenca'],
        ['POST', '#^/v1/aiboard/projects$#', 'aiboard.projects.crea'],
        ['GET', '#^/v1/aiboard/projects/([^/]+)$#', 'aiboard.projects.mostra'],
        ['PATCH', '#^/v1/aiboard/projects/([^/]+)$#', 'aiboard.projects.modifica'],
        ['POST', '#^/v1/aiboard/projects/([^/]+)/archive$#', 'aiboard.projects.archive.crea'],
        ['DELETE', '#^/v1/aiboard/projects/([^/]+)/archive$#', 'aiboard.projects.archive.elimina'],
        ['PATCH', '#^/v1/aiboard/teams/([^/]+)$#', 'aiboard.teams.modifica'],
        ['POST', '#^/v1/aiboard/teams/([^/]+)/archive$#', 'aiboard.teams.archive.crea'],
        ['DELETE', '#^/v1/aiboard/teams/([^/]+)/archive$#', 'aiboard.teams.archive.elimina'],
        ['POST', '#^/v1/aiboard/teams/([^/]+)/phases$#', 'aiboard.teams.phases.crea'],
        ['PATCH', '#^/v1/aiboard/phases/([^/]+)$#', 'aiboard.phases.modifica'],
        ['POST', '#^/v1/aiboard/phases/([^/]+)/archive$#', 'aiboard.phases.archive.crea'],
        ['GET', '#^/v1/aiboard/proposals$#', 'aiboard.proposals.elenca'],
        ['POST', '#^/v1/aiboard/proposals$#', 'aiboard.proposals.crea'],
        ['GET', '#^/v1/aiboard/proposals/([^/]+)$#', 'aiboard.proposals.mostra'],
        ['PATCH', '#^/v1/aiboard/proposals/([^/]+)$#', 'aiboard.proposals.modifica'],
        ['POST', '#^/v1/aiboard/proposals/([^/]+)/approval$#', 'aiboard.proposals.approval.crea'],
        ['POST', '#^/v1/aiboard/proposals/([^/]+)/rejection$#', 'aiboard.proposals.rejection.crea'],
        ['POST', '#^/v1/aiboard/proposals/([^/]+)/reopening$#', 'aiboard.proposals.reopening.crea'],
        ['POST', '#^/v1/aiboard/proposals/([^/]+)/cancellation$#', 'aiboard.proposals.cancellation.crea'],
        ['GET', '#^/v1/aiboard/rules$#', 'aiboard.rules.elenca'],
        ['POST', '#^/v1/aiboard/rules$#', 'aiboard.rules.crea'],
        ['GET', '#^/v1/aiboard/rules/([^/]+)$#', 'aiboard.rules.mostra'],
        ['DELETE', '#^/v1/aiboard/rules/([^/]+)$#', 'aiboard.rules.elimina'],
        ['GET', '#^/v1/aiboard/rules/([^/]+)/versions$#', 'aiboard.rules.versions.elenca'],
        ['POST', '#^/v1/aiboard/rules/([^/]+)/versions$#', 'aiboard.rules.versions.crea'],
        ['POST', '#^/v1/aiboard/rules/([^/]+)/versions/([^/]+)/decision$#', 'aiboard.rules.versions.decision.crea'],
        ['GET', '#^/v1/chiavi$#', 'chiavi.elenca'],
        ['POST', '#^/v1/chiavi$#', 'chiavi.crea'],
        ['DELETE', '#^/v1/chiavi/([^/]+)$#', 'chiavi.elimina'],
        ['POST', '#^/v1/chiavi/([^/]+)/rotazione$#', 'chiavi.rotazione.crea'],
        ['GET', '#^/v1/aiboard/teams$#', 'aiboard.teams.elenca'],
        ['GET', '#^/v1/aiboard/teams/([^/]+)$#', 'aiboard.teams.mostra'],
        ['GET', '#^/v1/aiboard/agents/([^/]+)/rejections$#', 'aiboard.agents.rejections.elenca'],
        ['GET', '#^/v1/aiboard/agents$#', 'aiboard.agents.elenca'],
        ['POST', '#^/v1/aiboard/agents$#', 'aiboard.agents.crea'],
        ['GET', '#^/v1/aiboard/agents/([^/]+)$#', 'aiboard.agents.mostra'],
        ['PATCH', '#^/v1/aiboard/agents/([^/]+)$#', 'aiboard.agents.modifica'],
        ['DELETE', '#^/v1/aiboard/agents/([^/]+)$#', 'aiboard.agents.elimina'],
        ['GET', '#^/v1/aiboard/agents/([^/]+)/keys$#', 'aiboard.agents.keys.elenca'],
        ['POST', '#^/v1/aiboard/agents/([^/]+)/keys$#', 'aiboard.agents.keys.crea'],
        ['POST', '#^/v1/aiboard/agents/([^/]+)/keys/([^/]+)/rotation$#', 'aiboard.agents.keys.rotation.crea'],
        ['DELETE', '#^/v1/aiboard/agents/([^/]+)/keys/([^/]+)$#', 'aiboard.agents.keys.elimina'],
        ['GET', '#^/v1/aiboard/agents/([^/]+)/teams$#', 'aiboard.agents.teams.elenca'],
        ['POST', '#^/v1/aiboard/agents/([^/]+)/teams$#', 'aiboard.agents.teams.crea'],
        ['DELETE', '#^/v1/aiboard/agents/([^/]+)/teams/([^/]+)$#', 'aiboard.agents.teams.elimina'],
        ['GET', '#^/v1/aiboard/agents/([^/]+)/accesses$#', 'aiboard.agents.accesses.elenca'],
        ['POST', '#^/v1/aiboard/agents/([^/]+)/accesses$#', 'aiboard.agents.accesses.crea'],
        ['PATCH', '#^/v1/aiboard/agents/([^/]+)/accesses/([^/]+)$#', 'aiboard.agents.accesses.modifica'],
        ['DELETE', '#^/v1/aiboard/agents/([^/]+)/accesses/([^/]+)$#', 'aiboard.agents.accesses.elimina'],
        ['GET', '#^/v1/io/fornitori$#', 'io.fornitori.elenca'],
        ['GET', '#^/v1/io/fornitori/nascosti$#', 'io.fornitori.nascosti.elenca'],
        ['POST', '#^/v1/io/fornitori/nascosti$#', 'io.fornitori.nascosti.crea'],
        ['DELETE', '#^/v1/io/fornitori/nascosti/([^/]+)$#', 'io.fornitori.nascosti.elimina'],
        ['PATCH', '#^/v1/io/foto$#', 'io.foto.modifica'],
        ['DELETE', '#^/v1/io/foto$#', 'io.foto.elimina'],
        ['GET', '#^/v1/io/foto/file$#', 'io.foto.file.mostra'],
        ['GET', '#^/v1/workspace/link$#', 'workspace.link.mostra'],
        ['POST', '#^/v1/workspace/link$#', 'workspace.link.crea'],
        ['DELETE', '#^/v1/workspace/link$#', 'workspace.link.elimina'],
        ['GET', '#^/v1/workspace/inviti$#', 'workspace.inviti.elenca'],
        ['POST', '#^/v1/workspace/inviti$#', 'workspace.inviti.crea'],
        ['DELETE', '#^/v1/workspace/inviti/([^/]+)$#', 'workspace.inviti.elimina'],
        ['POST', '#^/v1/workspace/inviti/([^/]+)/reinvio$#', 'workspace.inviti.reinvio.crea'],
        ['GET', '#^/v1/workspace$#', 'workspace.mostra'],
        ['GET', '#^/v1/workspace/primi-passi$#', 'workspace.primi-passi.mostra'],
        ['GET', '#^/v1/workspace/membri$#', 'workspace.membri.elenca'],
        ['GET', '#^/v1/workspace/membri/([^/]+)/foto$#', 'workspace.membri.foto.mostra'],
        ['PATCH', '#^/v1/workspace/membri/([^/]+)$#', 'workspace.membri.modifica'],
        ['DELETE', '#^/v1/workspace/membri/([^/]+)$#', 'workspace.membri.elimina'],
        ['POST', '#^/v1/workspace/uscita$#', 'workspace.uscita.crea'],
        ['PATCH', '#^/v1/workspace/proprietario$#', 'workspace.proprietario.modifica'],
    ];

    /**
     * Il catalogo delle app (config/catalogo.php del backoffice, D15): lo stato di ogni app, per codice. `crm` è disponibile per
     * ogni workspace, come in produzione dal 12/10 (l'anteprima aperta a tutti, #1856); `flow` (Finanze) lo è senza anteprima (#3550, zr-pm-07 09/11).
     */
    /** Gli assistenti AI del catalogo, nell'ordine del catalogo (assistenti.attivazioni.elenca, #4289): `agente` è uno di questi codici. */
    private const ASSISTENTI = ['zed', 'kai', 'ivy', 'dex', 'rio'];

    /** Gli agenti che un riepilogo può nominare (config/assistenti.php `agenti` del backoffice, A3 #4123): oggi il solo `zed`, come `Rule::in` della rotta vera. */
    private const AGENTI_ASSISTENTI = ['zed'];

    private const CATALOGO = [
        // AI Board (agents.zeiras.com, zr-pm-ac 23/12): «in arrivo» come in produzione finché il sito non risponde (ZR_AIBOARD_DISPONIBILE).
        'aiboard' => 'in_arrivo',
        'automations' => 'in_arrivo',
        'bookings' => 'in_arrivo',
        // Amministrazione (zr-business, zr-pm-ac 30/12): disponibile per tutti, senza anteprima; non nasce attiva nei workspace nuovi.
        'business' => 'disponibile',
        'content' => 'in_arrivo',
        'crm' => 'disponibile',
        'flow' => 'disponibile',
        'pm' => 'disponibile',
        // Project (#4542): «in arrivo» come in produzione finché project.zeiras.com non è online; un test lo apre con conProject().
        'project' => 'in_arrivo',
        'reports' => 'in_arrivo',
        // Supporto (zr-crm-ca, zr-pm-ac 30/12): disponibile per tutti, senza anteprima; non nasce attiva nei workspace nuovi.
        'support' => 'disponibile',
    ];

    /**
     * Il nome di ogni app (config/catalogo.php del backoffice, `nomi`, #1204): per codice e per lingua. Il nome del
     * prodotto è lo stesso nelle tre lingue; Finanze si traduce («Finance», «Finanzas»: zr-pm-07 09/11, #3550).
     */
    private const NOMI = [
        'aiboard' => ['it' => 'AI Board', 'en' => 'AI Board', 'es' => 'AI Board'],
        'automations' => ['it' => 'Automations', 'en' => 'Automations', 'es' => 'Automations'],
        'bookings' => ['it' => 'Bookings', 'en' => 'Bookings', 'es' => 'Bookings'],
        'business' => ['it' => 'Amministrazione', 'en' => 'Amministrazione', 'es' => 'Amministrazione'],
        'content' => ['it' => 'Content', 'en' => 'Content', 'es' => 'Content'],
        'crm' => ['it' => 'CRM', 'en' => 'CRM', 'es' => 'CRM'],
        'flow' => ['it' => 'Finanze', 'en' => 'Finance', 'es' => 'Finanzas'],
        'pm' => ['it' => 'Project Management', 'en' => 'Project Management', 'es' => 'Project Management'],
        'project' => ['it' => 'Project', 'en' => 'Project', 'es' => 'Project'],
        'reports' => ['it' => 'Reports', 'en' => 'Reports', 'es' => 'Reports'],
        'support' => ['it' => 'Supporto', 'en' => 'Support', 'es' => 'Soporte'],
    ];

    /**
     * Il nome di ogni lingua scritto in quella lingua (config/lingue.php del backoffice, `nomi`, #1204): lingue.elenca le
     * dà in ordine di codice.
     */
    private const NOMI_LINGUE = ['it' => 'Italiano', 'en' => 'English', 'es' => 'Español'];

    /**
     * I campi della risposta di io.mostra che io.modifica non cambia, col metodo che li cambia (null: nessuno, li dà il
     * sistema): un campo di questi nel corpo è un errore sul suo pointer che dice dove andare (IoController::ALTRI_CAMPI).
     */
    private const ALTRI_CAMPI_DI_IO = [
        'utente.id' => null,
        'utente.email' => 'io.email.cambio.crea',
        'utente.email_verificata_il' => null,
        'workspace' => 'workspace.modifica',
        'ruolo' => 'workspace.membri.modifica',
    ];

    /** Gli errori sulla password attuale che una persona può fare in un'ora (IoPasswordController::ERRORI). */
    private const ERRORI_DELLA_PASSWORD = 5;

    /** I tentativi di «Conferma che sei tu» (#1958): per persona in un'ora, per gettone in dieci minuti. */
    private const CONFERME_PER_PERSONA = 10;

    private const CONFERME_PER_GETTONE = 5;

    private const DIECI_MINUTI = 600;

    /**
     * I provider con cui si entra (App\Provider del backoffice, #1429): per slug, lo scope e l'indirizzo a cui la persona
     * autorizza. Quali sono accesi lo dice il test (provider()), come in produzione lo dicono le credenziali.
     */
    private const PROVIDER = [
        'facebook' => ['scope' => 'email public_profile', 'indirizzo' => 'https://www.facebook.com/dialog/oauth'],
        'google' => ['scope' => 'openid email profile', 'indirizzo' => 'https://accounts.google.com/o/oauth2/v2/auth'],
        'linkedin-openid' => ['scope' => 'openid email profile', 'indirizzo' => 'https://www.linkedin.com/oauth/v2/authorization'],
    ];

    /** Quanto vale lo stato di una partenza, in secondi (AccessiProviderController::VALIDITA_STATO): una volta sola. */
    private const SECONDI_DELLO_STATO = 600;

    /** Gli elementi di una pagina di una lista, se `limite` manca, e al più (ListaRequest). */
    private const LIMITE_PREDEFINITO = 50;

    private const LIMITE_MASSIMO = 100;

    /** La regola di `ordina` di board.board.elenca e board.cartelle.elenca (ElencoBoardRequest::ORDINI, #1574): vuoto o altro è 422. */
    private const REGOLA_ORDINA_BOARD = ['ordina' => ['sometimes', 'filled', 'string', 'in:nome,aggiornata_il,-aggiornata_il']];

    /** Il tetto del `limite` della lettura di una board con board.schede.elenca (#1940); con `assegnatario_id`, come gli altri elenchi, resta 100. */
    private const LIMITE_MASSIMO_SCHEDE = 1000;

    /** Lo slug di un workspace (Workspace::nuovoSlug, D13): quanti caratteri del nome, poi quanti casuali, e da dove. */
    private const SLUG_DAL_NOME = 40;

    private const SLUG_CASUALI = 6;

    private const ALFABETO = 'abcdefghijklmnopqrstuvwxyz0123456789';

    /** Quante ore valgono i gettoni di un accesso, dalla sua nascita (Gettoni::ORE). */
    private const ORE = 12;

    /**
     * I freni del backoffice (config zeiras.freni): per email, richieste in un minuto ai metodi senza gettone; `gettone`,
     * chiamate in un minuto per gettone (FrenoPerGettone); `gettoni`, gettoni di gettoni.crea in un'ora per persona.
     */
    private const FRENI = ['accessi' => 5, 'accessi_codici' => 5, 'accessi_codici_verifiche' => 5, 'codici' => 5, 'registrazioni' => 5, 'verifiche' => 5, 'recuperi' => 5, 'reimpostazioni' => 5, 'gettone' => 600, 'gettoni' => 60, 'inviti_per_email' => 5, 'inviti_per_workspace' => 50, 'inviti_per_persona_al_giorno' => 100, 'link_per_persona_al_giorno' => 20, 'link_per_workspace' => 10, 'link_accettazioni_per_persona' => 20, 'link_verifiche_per_codice' => 30, 'inviti_verifiche_per_codice' => 30, 'io_inviti_verifiche_per_persona' => 30, 'legale_accettazioni_per_persona' => 60, 'moduli_interesse_per_persona' => 60, 'io_fornitori_nascosti_per_persona' => 120, 'io_provider_partenza_per_persona' => 20, 'io_provider_arrivo_per_persona' => 20, 'io_provider_elimina_per_persona' => 20, 'io_foto_modifica_per_persona' => 20, 'io_foto_elimina_per_persona' => 20, 'workspace' => 10, 'provider_elenco' => 120, 'provider_globale' => 120, 'provider_partenza' => 60, 'provider_arrivo_globale' => 120, 'provider_arrivo' => 60, 'provider_stato' => 5, 'board_collegamenti_persona' => 60, 'board_crm_persona' => 60, 'board_promemoria_persona' => 60, 'board_todo_liste_persona' => 60, 'board_todo_elementi_persona' => 1000, 'ricerca_minuto' => 120, 'ricerca_giorno' => 2000, 'azienda_modifiche' => 20, 'azienda_logo' => 20, 'project_modelli' => 120, 'accessi_massimo' => 30, 'accessi_per_ip' => 5, 'eliminazioni_persona' => 5, 'preventivi_pubblici_letture_per_token' => 30, 'preventivi_pubblici_accettazioni_per_token' => 10, 'preventivi_pubblici_richieste_per_token' => 10, 'documenti_pubblici_letture_per_token' => 30, 'documenti_pubblici_firme_per_token' => 10, 'notifiche_disiscrizione_per_token' => 30, 'flow_conti_persona' => 60, 'flow_annullamenti_persona' => 60, 'flow_importazioni_persona' => 30, 'flow_importazioni_prova_persona' => 120, 'flow_movimenti_persona' => 300, 'flow_regole_persona' => 60, 'flow_regole_applicazioni_persona' => 30, 'flow_fisse_persona' => 60, 'flow_collegamenti_persona' => 20, 'flow_sincronizzazioni_persona' => 30, 'flow_rinnovi_persona' => 20, 'flow_bilancio_persona' => 120, 'flow_ricorrenti_persona' => 120, 'flow_avvisi_persona' => 120, 'flow_cancellazioni_persona' => 5, 'io_finanze_cancellazione_per_persona' => 5, 'io_finanze_conservati_per_persona' => 60, 'presenza_gettone' => 10, 'luoghi_sessioni_workspace' => 30, 'luoghi_sessioni_persona' => 15, 'luoghi_suggerimenti_sessione' => 15, 'luoghi_google_giorno' => 250];

    /** La palette del colore del workspace (Workspace::COLORI, #2010). */
    private const COLORI = ['pine', 'citrus', 'coral', 'sky', 'plum', 'neutral'];

    /** Quanti membri iniziali al più in io.workspace.crea (#2012, C.2): ognuno è un invito, cioè una mail. */
    private const MEMBRI_INIZIALI = 20;

    /** I settori di un'azienda e di un workspace (App\Settori del backoffice): un elenco solo. */
    private const SETTORI = ['formazione', 'consulenza', 'eventi', 'agenzia_marketing', 'studio_professionale', 'vendite', 'sviluppo_software', 'commercio', 'altro'];

    /** Le fasce di persone di un'azienda (Azienda::PERSONE del backoffice). */
    private const PERSONE = ['solo_io', '2-10', '11-50', 'oltre_50'];

    /** I paesi di un'azienda: i codici ISO 3166-1 alpha-2 (resources/dati/paesi-iso-3166-1.txt del backoffice). */
    private const PAESI = [
        'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AS', 'AT', 'AU', 'AW', 'AX', 'AZ', 'BA', 'BB',
        'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY',
        'BZ', 'CA', 'CC', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN', 'CO', 'CR', 'CU', 'CV', 'CW', 'CX',
        'CY', 'CZ', 'DE', 'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK',
        'FM', 'FO', 'FR', 'GA', 'GB', 'GD', 'GE', 'GF', 'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS',
        'GT', 'GU', 'GW', 'GY', 'HK', 'HM', 'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IR',
        'IS', 'IT', 'JE', 'JM', 'JO', 'JP', 'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KP', 'KR', 'KW', 'KY', 'KZ', 'LA',
        'LB', 'LC', 'LI', 'LK', 'LR', 'LS', 'LT', 'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MH', 'MK',
        'ML', 'MM', 'MN', 'MO', 'MP', 'MQ', 'MR', 'MS', 'MT', 'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA', 'NC', 'NE',
        'NF', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM', 'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM',
        'PN', 'PR', 'PS', 'PT', 'PW', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU', 'RW', 'SA', 'SB', 'SC', 'SD', 'SE', 'SG',
        'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST', 'SV', 'SX', 'SY', 'SZ', 'TC', 'TD', 'TF',
        'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV', 'TW', 'TZ', 'UA', 'UG', 'UM', 'US', 'UY',
        'UZ', 'VA', 'VC', 'VE', 'VG', 'VI', 'VN', 'VU', 'WF', 'WS', 'YE', 'YT', 'ZA', 'ZM', 'ZW',
    ];

    /** Le valute di un'azienda: le monete in uso del backoffice (config zeiras.crm.valute, ISO 4217). */
    private const VALUTE = [
        'AED', 'AFN', 'ALL', 'AMD', 'AOA', 'ARS', 'AUD', 'AWG', 'AZN', 'BAM', 'BBD', 'BDT', 'BHD', 'BIF', 'BMD', 'BND',
        'BOB', 'BRL', 'BSD', 'BTN', 'BWP', 'BYN', 'BZD', 'CAD', 'CDF', 'CHF', 'CLP', 'CNY', 'COP', 'CRC', 'CUP', 'CVE',
        'CZK', 'DJF', 'DKK', 'DOP', 'DZD', 'EGP', 'ERN', 'ETB', 'EUR', 'FJD', 'FKP', 'GBP', 'GEL', 'GHS', 'GIP', 'GMD',
        'GNF', 'GTQ', 'GYD', 'HKD', 'HNL', 'HTG', 'HUF', 'IDR', 'ILS', 'INR', 'IQD', 'IRR', 'ISK', 'JMD', 'JOD', 'JPY',
        'KES', 'KGS', 'KHR', 'KMF', 'KPW', 'KRW', 'KWD', 'KYD', 'KZT', 'LAK', 'LBP', 'LKR', 'LRD', 'LSL', 'LYD', 'MAD',
        'MDL', 'MGA', 'MKD', 'MMK', 'MNT', 'MOP', 'MRU', 'MUR', 'MVR', 'MWK', 'MXN', 'MYR', 'MZN', 'NAD', 'NGN', 'NIO',
        'NOK', 'NPR', 'NZD', 'OMR', 'PAB', 'PEN', 'PGK', 'PHP', 'PKR', 'PLN', 'PYG', 'QAR', 'RON', 'RSD', 'RUB', 'RWF',
        'SAR', 'SBD', 'SCR', 'SDG', 'SEK', 'SGD', 'SHP', 'SLE', 'SOS', 'SRD', 'SSP', 'STN', 'SYP', 'SZL', 'THB', 'TJS',
        'TMT', 'TND', 'TOP', 'TRY', 'TTD', 'TWD', 'TZS', 'UAH', 'UGX', 'USD', 'UYU', 'UZS', 'VES', 'VND', 'VUV', 'WST',
        'XAF', 'XCD', 'XCG', 'XOF', 'XPF', 'YER', 'ZAR', 'ZMW', 'ZWG',
    ];

    private const ORA = 3600;

    private const MINUTO = 60;

    /** Le viste di una board (VisteController): il nome, il testo del filtro, gli id di un elenco e i tetti (Tetti::VISTE_*). */
    private const VISTA_NOME = 60;

    private const VISTA_TESTO = 100;

    private const VISTA_ELENCO = 50;

    private const VISTE_PERSONALI = 25;

    private const VISTE_CONDIVISE = 25;

    private const VISTE_PER_PERSONA_ALL_ORA = 120;

    private const VISTE_PER_BOARD_ALL_ORA = 600;

    /** I freni degli invii dei codici di una persona, contando quello della nascita: invii, secondi (VerificaEmail). */
    /** Quanto vale un arrivo sospeso di Facebook, e il codice che lo chiude (#1587): 10 minuti. */
    private const SECONDI_DEL_SOSPESO = 600;

    private const INVII = ['invio' => [1, 60], 'ora' => [5, 3600], 'giorno' => [10, 86400]];

    /** Quanto vale un codice, e quanti errori ammette (VerificaEmail::MINUTI, TENTATIVI, ERRORI_AL_GIORNO). */
    private const MINUTI_DEL_CODICE = 10;

    private const TENTATIVI = 5;

    /** Quanto vale il codice di un ingresso, in secondi (Ingresso::TTL), e quanti scambi ammette in un minuto (IngressiController). */
    private const SECONDI_DELL_INGRESSO = 60;

    private const SCAMBI = 5;

    private const ERRORI_AL_GIORNO = 10;

    /** I ruoli dal più alto al più basso: l'`ospite` (#3366) è solo visualizzazione. */
    private const RUOLI = ['proprietario', 'amministratore', 'membro', 'ospite'];

    /** I ruoli che un amministratore dà e tocca: mai un amministratore né il proprietario. */
    private const DELL_AMMINISTRATORE = ['membro', 'ospite'];

    /** I moduli che l'ospite legge, come `zeiras.ospite_legge` del backoffice: il primo segmento del nome del metodo. Solo in GET, nei metodi senza ruoli scritti. */
    private const OSPITE_LEGGE = ['board'];

    /** I singoli metodi, fuori da quei moduli, che l'ospite legge in GET (#3591), come `zeiras.ospite_legge_metodi`; e le app che vede (`zeiras.ospite_ingressi`). */
    private const OSPITE_LEGGE_METODI = ['app.elenca'];

    private const OSPITE_APP = ['pm'];

    /** Quanti giorni vale un invito (Invito::GIORNI). */
    private const GIORNI_DELL_INVITO = 7;

    /** Quante volte si può rimandare la mail di un invito (Invito::REINVII, #2229). */
    private const REINVII_DELL_INVITO = 3;

    /** Quanti giorni vale un link d'invito (LinkInvito::GIORNI) e quante persone fa entrare (LinkInvito::INGRESSI). */
    private const GIORNI_DEL_LINK = 7;

    private const INGRESSI_DEL_LINK = 20;

    /** I membri di un workspace, con gli inviti vivi che li diventerebbero, al più (Tetti::MEMBRI, #1411): il 50º posto è l'ultimo. */
    private const MEMBRI = 50;

    /** Per quanto il backoffice ricorda la risposta di una Idempotency-Key (Idempotenza::VALIDITA): 24 ore. */
    private const SECONDI_DELL_IDEMPOTENZA = 86400;

    /** Utente::REGOLE_EMAIL del backoffice. */
    private const REGOLE_EMAIL = ['bail', 'required', 'string', 'max:254', 'email:rfc,filter'];

    /** Il codice che le porte d'invito accettano (Invito::REGEX_CODICE, #4166): 8 cifre con al più uno spazio nel mezzo, o i 43 caratteri degli inviti di prima. */
    /** Il `dispositivo_id` (#5652, #5715): 22-64 caratteri `A-Za-z0-9_-`, facoltativo, sui cinque ingressi (Provenienza::REGOLE_DISPOSITIVO del backoffice). */
    private const REGOLE_DISPOSITIVO = ['sometimes', 'string', 'regex:/^[A-Za-z0-9_-]{22,64}$/D'];

    private const REGEX_CODICE_INVITO = '/^(?:\d{4}[\s\p{Z}]?\d{4}|[A-Za-z0-9_-]{43})$/Du';

    /** Il freno dei codici d'invito sbagliati (CodiciDInvito, #4166): quanti per la stessa email o lo stesso IP prima del blocco, e quanto dura (15 minuti). */
    private const CODICI_SBAGLIATI = 5;

    private const BLOCCO_DEI_CODICI = 900;

    /** Quanti caratteri può avere la risposta del widget (Turnstile::LUNGHEZZA). */
    private const LUNGHEZZA_TURNSTILE = 2048;

    /** @var array<string, array{nome: string, cognome: ?string, mansione: ?string, telefono: ?string, formato_data: ?string, inizio_settimana: ?string, tema: ?string, creato_il: CarbonImmutable, email: string, email_verificata_il: ?CarbonImmutable, lingua: string, fuso_orario: string, password: string}> per id */
    private array $persone = [];

    /** @var array<string, array{codice: string, email: string, scade: CarbonImmutable, tentativi: int}> per id della persona: il cambio di email in attesa */
    private array $cambiEmail = [];

    /** @var array<string, array{persona: string, stato: string, creata: CarbonImmutable, scade: ?CarbonImmutable}> per id: le richieste «Esporta i miei dati» */
    private array $esportazioni = [];

    /** @var array<string, array{workspace: string, persona: string, stato: string, creata: CarbonImmutable, scade: ?CarbonImmutable, byte: ?int, errore: ?string, fallita: ?CarbonImmutable}> per id: le esportazioni dei dati di un workspace (#2015) */
    private array $esportazioniWorkspace = [];

    /** @var array<string, array{utente: string, creato_il: CarbonImmutable, chiuso: bool, via?: string}> per id */
    private array $accessi = [];

    /** @var array<string, array{accesso: string, workspace: ?string, tipo?: string}> per gettone, in chiaro: il finto vive nella memoria del test; `tipo` è `cliente` per il gettone ristretto (#3304) */
    private array $gettoni = [];

    /** @var array<string, array{id: string, nome: string, slug: string, azienda_id: string, settore: ?string, lingua_contenuti: ?string}> per id */
    private array $workspace = [];

    /** @var array<string, CarbonImmutable> quando ogni persona ha chiesto di eliminare l'account (io.elimina, #1961), per id: il finto non anonimizza al trentesimo giorno */
    private array $eliminazioniPersona = [];

    /** @var array<string, string> il colore scelto per workspace (#2010): senza una scelta il workspace è `neutral` (Forme::workspaceConRuolo) */
    private array $colori = [];

    /** @var array<string, array{tema: string, sfondo: ?string, principale: ?string}> l'aspetto delle pagine pubbliche scelto per workspace (#4211): senza una riga è `null`, quello di partenza */
    private array $aspetti = [];

    /** @var array<string, array{nome: string, sfondo: string|null, principale: string|null}> il tema del portale di ogni workspace (#4699): oggetto intero, mai a pezzi */
    private array $temi = [];

    /** @var array<string, CarbonImmutable> quando si archivia ogni workspace di cui il proprietario ha chiesto l'eliminazione, per id: il finto non archivia alla scadenza */
    private array $eliminazioni = [];

    /** @var array<string, CarbonImmutable> fino a quando il tetto di un giro di email ogni 24 ore ferma la prossima, per «tipo:workspace» (`eliminato`, `ripristinato`): è `membri_avvisati` */
    private array $avvisi = [];

    /** @var array<string, string> la persona che ha chiesto l'eliminazione di ogni workspace in eliminazione (`eliminato_da`, #2601), per id del workspace */
    private array $eliminatiDa = [];

    /** @var array<string, string> i workspace la cui eliminazione l'ha programmata io.elimina (il solo account del workspace), per id: la persona che l'ha chiesta; il rientro li ritrova */
    private array $eliminazioniConAccount = [];

    /** @var array<string, string> il nome di ogni azienda, per id: quello del primo workspace che l'ha fatta nascere, mai aggiornato */
    private array $aziende = [];

    /** @var array<string, array{partita_iva: ?string, settore: ?string, persone: ?string, sito: ?string, paese: ?string, valuta: ?string, fuso_orario: ?string, lingua: ?string, indirizzo: ?array<string, ?string>, email: ?string, telefono: ?string, logo_aggiornato_il: ?string}> i dati di ogni azienda, per id: `null` se non dati */
    private array $datiAziende = [];

    /**
     * Il profilo di ogni azienda che l'ha scritto (#4179): azienda => i cinque testi e `confermato_il`. Un'azienda che non c'è qui ha il profilo vuoto, e la lettura non lo crea.
     *
     * @var array<string, array<string, string|CarbonInterface|null>>
     */
    private array $profiliAziende = [];

    /** @var array<string, array<string, string>> il ruolo, per workspace e per persona */
    private array $membri = [];

    /** @var array<string, array<string, CarbonImmutable>> da quando la persona è nel workspace (`entrato_il`, #1791), per workspace e per persona */
    private array $entrati = [];

    /** @var array<string, array{codice: string, tentativi: int, scade: int}> il codice che vale, per persona */
    private array $codici = [];

    /** @var array<string, array{codice: string, tentativi: int, scade: int}> il codice di recupero che vale, per persona */
    private array $recuperi = [];

    /** @var array<string, string> l'ultimo codice partito, per email */
    private array $posta = [];

    /** @var array<string, array{id: string, workspace: string, email: string, ruolo: string, reinvii: int, codice: string, scade: CarbonImmutable, creato_il: CarbonImmutable}> gli inviti che non sono né revocati né accettati, per id */
    private array $inviti = [];

    /** @var array<string, string> gli inviti accettati: l'HMAC del codice => il workspace. Il backoffice li tiene archiviati e li legge solo io.inviti.verifica.crea */
    private array $invitiAccettati = [];

    /**
     * L'email dell'invito accettato, per impronta del codice: un codice di 8 cifre accettato vale ancora, per la sola email dell'invito, a io.inviti.verifica.crea (Inviti::trova con gli archiviati).
     *
     * @var array<string, string>
     */
    private array $emailInvitiAccettati = [];

    /** @var array<string, array{codice: string, tentativi: int, scade: int}> i codici di accesso (accessi.codici.crea) in attesa, per email: la persona può non esserci */
    private array $codiciDiAccesso = [];

    /** @var array<string, array{provider: string, id: string, email: string, nome: ?string, termini: bool, invito: ?string, scade: int}> gli arrivi da Facebook in sospeso (#1587), per `sospeso`: aspettano il codice alla posta */
    private array $sospesi = [];

    /** @var array<string, array{persona: ?string, prenotazione: string, scade: int, usato: bool}> i link monouso di Bookings (accessi.link.crea), per codice */
    private array $linkDiAccesso = [];

    /** @var array<string, array{versione: string, in_vigore_dal: string, impronta: string}> i documenti «ospite» in vigore (config/legale.php, `ospiti`): vuoto è l'interruttore spento */
    private array $documentiOspite = [];

    /** @var array<string, string> l'ultimo codice d'invito partito, per email */
    private array $postaInviti = [];

    /** @var array<string, array{versione: string, in_vigore_dal: string, impronta: string}> i documenti legali in vigore: vuoto è l'interruttore spento, come in produzione (config/legale.php) */
    private array $documentiLegali = [];

    /** @var ?array{versione: string, in_vigore_dal: string, impronta: string} l'accordo sul trattamento dei dati in vigore: null è l'interruttore spento (config/legale.php, `accordi`) */
    private ?array $accordoLegale = null;

    /** @var array<string, array<string, true>> le aziende che hanno accettato l'accordo: per azienda, la versione */
    private array $accordiAccettati = [];

    /** @var array<string, array<string, string>> le accettazioni di ogni persona: per persona, «documento@versione» → l'istante */
    private array $accettazioni = [];

    /** @var array<string, array<string, array{id: string, richiesto_il: string}>> le richieste «Avvisami al lancio» vive di ogni persona: per persona, il codice del modulo */
    private array $moduliInteresse = [];

    /** @var array<string, array{etag: string}> la foto viva di ogni persona (FotoPersona del backoffice, #2870): l'impronta del file caricato; il file servito è sempre uno stesso WebP minimo */
    private array $foto = [];

    /**
     * I battiti di presenza vivi (io.presenza.crea, #4450): `<workspace>:<persona>` e l'istante in cui scadono, 90 secondi dopo il battito. Come nel backoffice, nessun evento e nessuna riga.
     *
     * @var array<string, \Carbon\CarbonImmutable>
     */
    private array $presenze = [];

    /** L'ordine in cui nascono le richieste di avviso (nel backoffice l'id): una richiesta tolta e rifatta ne ha uno nuovo. */
    private int $ordineInteresse = 0;

    /** @var array<string, array{codice: string, scade: CarbonImmutable, massimi: int, usati: int}> il link d'invito vivo di ogni workspace (LinkInvito), per workspace: uno solo */
    private array $links = [];

    /** @var array<string, array{impronta: string, stato: int, dati: array<string, mixed>, header: array<string, string>, scade: int}> le risposte che l'Idempotency-Key ricorda, per chiave */
    private array $ricordate = [];

    /** @var array<string, array<string, true>> le app che il workspace ha attivato (app.modifica), per workspace e per codice */
    private array $attive = [];

    /** @var array<string, array<string, array{stato: string, da: string|null, messaggi_diretti: bool, canali_permessi: list<string>}>> le attivazioni degli assistenti (assistenti.attivazioni.modifica), per workspace e agente; chi non ha una riga è spento (`da`: chi ha messo la sospensione, `workspace` o `staff`) */
    private array $attivazioni = [];

    /** @var array<string, array<string, true>> le app non ancora disponibili nel catalogo che il workspace ha in anteprima (conBookings, conProject), per workspace e per codice */
    private array $anteprime = [];

    /** @var array<string, array<string, bool>> workspace → persona → ha nascosto la guida dei primi passi (#1664); assente = false */
    private array $primiPassiNascosti = [];

    /** @var array<string, string> dove un'app riceve il codice di un ingresso (ZR_RITORNO_<CODICE>), per codice dell'app */
    private array $ritorni = [];

    /** @var array<string, array{accesso: string, workspace: ?string, app: string, sfida: string, scade: int}> gli ingressi che valgono, per codice; `workspace` è null per il codice di un cliente (#3304) */
    private array $ingressi = [];

    /** @var array<string, array{id: string, workspace: string, persona: string, tipo: string, soggetto: string, dati: array<string, mixed>, autore: ?string, risorsa_nome: ?string, board: ?array{id: string, nome: string}, letta_il: ?CarbonImmutable, creata_il: CarbonImmutable, ultima_azione_il: CarbonImmutable, azioni: int}> le notifiche (notifica()), per id */
    private array $notifiche = [];

    /** @var array<string, array{id: string, workspace: string, board: string, numero: int, titolo: string, scadenza: ?string, tipo?: ?string, punti?: ?int, pronta?: bool, assegnatari: list<string>, completata_il: ?CarbonImmutable, archiviata_il: ?CarbonImmutable, creata_il: CarbonImmutable, aggiornata_il: CarbonImmutable, versione?: int}> le schede (scheda()), per id */
    private array $schede = [];

    /** @var array<string, int> il numero della versione di ogni board (#1941), che sale a ogni scrittura che cambia delle sue schede */
    private array $versioni = [];

    /** @var array<string, array{id: string, workspace: string, nome: string, colore: string, settore: ?string, metodo: ?string, stato: string, nel_cestino_il: ?CarbonImmutable, creata_il: CarbonImmutable, aggiornata_il: CarbonImmutable}> le cartelle (cartella()), per id */
    private array $cartelle = [];

    /** @var array<string, array{id: string, workspace: string, nome: string, cartella: string, stato: string, creata_il: CarbonImmutable, aggiornata_il: CarbonImmutable, chiusa_il: ?CarbonImmutable, nel_cestino_il: ?CarbonImmutable}> le board (board()), per id */
    private array $boards = [];

    /** @var array<string, array{id: string, scheda: string, aspettata: string, creato_il: CarbonImmutable}> i collegamenti «aspetta» vivi, per id */
    private array $collegamenti = [];

    /** @var array<string, array{id: string, workspace: string, board: string, nome: string, filtri: array<string, mixed>, condivisa: bool, creata_da: string, creata_il: CarbonImmutable, aggiornata_il: CarbonImmutable}> le viste salvate vive, per id */
    private array $viste = [];

    /** @var array<string, true> i provider accesi (provider()), per slug */
    private array $provider = [];

    /** @var array<string, true> i provider che non rispondono (guastaProvider()), per slug */
    private array $providerGuasti = [];

    /** Il tetto alle esportazioni del CRM in corso è pieno (occupaEsportazioni()): le due esportazioni rispondono `429` `troppe_richieste`. */
    private bool $esportazioniOccupate = false;

    /** @var ?list<array{id: string, descrizione: string, indirizzo: array<string, mixed>}> i luoghi che il finto di Google conosce (luoghiDiGoogle()); `null` i due di prova */
    private ?array $luoghiDiGoogle = null;

    /** La chiave di Google non c'è (spegniGoogleLuoghi()): `luoghi.*` rispondono `503` senza consumare nessun tetto. */
    private bool $luoghiSpenti = false;

    /** @var array<string, array{suggerimenti: int, scade: CarbonImmutable, chiusa: bool}> le sessioni di compilazione dei luoghi, per workspace, persona e ULID */
    private array $sessioniDeiLuoghi = [];

    /** @var array<string, array{id: string, email: string, verificata: bool, nome: ?string}> il profilo che il provider dà per un codice (identitaDelProvider()), per slug e codice */
    private array $profili = [];

    /** @var array<string, array{provider: string, scade: CarbonImmutable, verificatore: string, ritorno: string, persona?: string}> le partenze che valgono, per stato (`persona`: quelle di io.provider.autorizzazioni.crea) */
    private array $partenze = [];

    /** @var array<string, string> la persona di ogni identità del provider, per slug e id del provider */
    private array $identita = [];

    /** @var array<string, array<string, array{ordine: int, chiave: string, collegato_il: CarbonImmutable}>> i provider collegati di ogni persona: per persona e slug, la chiave in `identita` e l'istante */
    private array $providerCollegati = [];

    /** @var array<string, string> la persona di ogni identità scollegata con io.provider.elimina (archiviata nel backoffice), per slug e id del provider */
    private array $identitaScollegate = [];

    /** L'ordine in cui nascono i collegamenti (nel backoffice l'id): uno scollegato e rifatto ne ha uno nuovo. */
    private int $ordineCollegamenti = 0;

    /** Il numero d'ordine dell'ultimo evento che consegna() ha fatto: cresce di uno a ogni consegna (`sequence`). */
    private int $sequenza = 0;

    /** @var list<string> la lista dei consentiti (zeiras.registrazione.consentiti): email intere o «@dominio» */
    private array $consentiti = [];

    /** La registrazione aperta a tutti (RegistrazioneConsentita::aperta()). */
    private bool $aperta = false;

    /** @var list<array{operazione: string, cliente: string, ip: string}> gli IP che il client ha firmato, uno per richiesta firmata (ipVisti()) */
    private array $ipVisti = [];

    /** L'IP firmato della richiesta in corso; null se è anonima. */
    private ?string $ipFirmato = null;

    /** Il nome del client che ha firmato la richiesta in corso, null se è anonima (Cliente::nome del backoffice). */
    private ?string $clienteFirmato = null;

    /** L'operationId del metodo in corso: la guardia del gettone lo confronta con quelli che l'accettazione obbligatoria lascia aperti (#1699). */
    private ?string $operazioneInCorso = null;

    /** Il verbo e l'`Idempotency-Key` della richiesta in corso, per la guardia del progetto chiuso. */
    private string $metodoInCorso = 'GET';

    private ?string $chiaveInCorso = null;

    private ?Request $richiestaInCorso = null;

    /** Turnstile in utenti.crea: spento (null), `acceso`, o `guasto` (Cloudflare non risponde). */
    private ?string $turnstile = null;

    /** @var array<string, array{risposta: string, errori: int}> le sfide vive (#4815), per id: la risposta giusta e le risposte sbagliate già date. */
    private array $sfide = [];

    /** L'obbligo di Turnstile anche con un invito (ZR_INVITO_TURNSTILE del backoffice): spento di default (accendiTurnstileSullInvito()). */
    private bool $invitoTurnstile = false;

    /** Il gradino del widget di accessi.crea (ZR_ACCESSI_TURNSTILE del backoffice): spento di default (accendiGradinoAccessi()). */
    private bool $gradinoAccessi = false;

    /** I freni, con RateLimiter come nel backoffice: in memoria, e col tempo di now(). */
    private readonly RateLimiter $freni;

    private readonly Testi $testi;

    /** La chiave con cui il finto firma i suoi cursori, come Cursori con APP_KEY: nasce col finto, e vale solo per lui. */
    private readonly string $chiaveDeiCursori;

    /** Il caso dei caratteri casuali degli slug; non è readonly perché un test del finto lo fissa, per provare l'unicità. */
    private Randomizer $caso;

    private function __construct()
    {
        $this->freni = new RateLimiter(new Repository(new ArrayStore));
        $this->testi = new Testi;
        $this->chiaveDeiCursori = random_bytes(32);
        $this->caso = new Randomizer;
    }

    /** Accende il finto: da qui le chiamate alle API di `zr-auth.api` le riceve lui. */
    public static function attiva(): self
    {
        $finto = new self;
        Http::fake(fn (Request $richiesta) => $finto->risponde($richiesta));

        return $finto;
    }

    /**
     * Fa nascere una persona, con l'email già verificata o da verificare: allora le parte il primo codice, come alla
     * registrazione, e conta fra i suoi invii.
     *
     * @return array<string, mixed> la persona, come la dà il backoffice (lo schema Utente)
     */
    public function persona(string $email, #[SensitiveParameter] string $password, string $nome = 'Anna', string $lingua = 'it', bool $verificata = true): array
    {
        $email = self::normalizza($email);

        if (! in_array($lingua, Testi::LINGUE, true)) {
            throw new InvalidArgumentException("Zeiras non parla «{$lingua}»: le sue lingue sono ".implode(', ', Testi::LINGUE).'.');
        }

        if ($this->conEmail($email) !== null) {
            throw new LogicException("Nel finto c'è già una persona con l'email {$email}.");
        }

        $id = self::id();
        $this->persone[$id] = [
            'nome' => $nome,
            'cognome' => null,
            'mansione' => null,
            'telefono' => null,
            'formato_data' => null,
            'inizio_settimana' => null,
            'tema' => null,
            'foto_aggiornata_il' => null,
            'creato_il' => now()->toImmutable()->startOfMillisecond(),
            'email' => $email,
            'email_verificata_il' => $verificata ? now()->toImmutable() : null,
            'lingua' => $lingua,
            'fuso_orario' => 'Europe/Rome',
            'password' => $password,
        ];

        if (! $verificata) {
            $this->chiediCodice($id);
        }

        return $this->utente($id);
    }

    /**
     * Una scheda di una board del workspace, per provare i collegamenti «aspetta» (`board.schede.collegamenti.*`): il finto non
     * modella boards, liste né schede vere, solo il minimo che le attese guardano (la board, il numero, il titolo, se è
     * completata o archiviata). Il `numero` parte da 1 per ogni board e non si riusa. Le schede di una stessa `$board` si
     * possono collegare fra loro; una scheda di un'altra board è «di un'altra board». `$board` è l'id di una board() o un nome
     * qualunque. `$scadenza` è un giorno `AAAA-MM-GG`; `$assegnatari` le persone (di workspace() o persona()) o i loro id; `$tipo` (#2661) il tipo che
     * le letture danno alla scheda, come lo darebbe il backoffice: il finto non lo controlla contro i `tipi` della board, perché non modella i metodi. `$punti` e `$pronta` (#2706) la stima e il «pronta per lo sprint» che le letture danno alla scheda, senza controllare che il tipo sia una storia o un bug. `$sprint` (#2664) l'id di uno sprint non chiuso di questa board, di sprint(): la scheda ci sta dal momento in cui nasce.
     * `$orizzonte` (#2666) è l'orizzonte della scheda del backlog di una board Scrumban che le letture danno: `3_mesi`, `6_mesi`, `1_anno` o nessuno.
     * `$dallaScheda` (#2667) è l'id di una scheda non archiviata di una retrospettiva da cui nasce questa: le letture la danno in `dalla_scheda_id`, e quella d'origine la nomina in `trasformata_in`.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  list<array<string, mixed>|string>  $assegnatari
     * @return array{id: string, board_id: string, numero: int, titolo: string}
     */
    public function scheda(array $workspace, string $titolo, string $board = 'board-di-prova', ?string $scadenza = null, array $assegnatari = [], ?string $tipo = null, ?int $punti = null, bool $pronta = false, ?string $sprint = null, ?string $orizzonte = null, ?string $dallaScheda = null, ?string $epica = null, ?string $padre = null): array
    {
        $idWorkspace = $workspace['id'] ?? null;

        if (! is_string($idWorkspace) || ! isset($this->workspace[$idWorkspace])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        if ($sprint !== null && (($this->sprint[$sprint]['workspace'] ?? null) !== $idWorkspace || $this->sprint[$sprint]['board'] !== $board || $this->sprint[$sprint]['stato'] === 'chiuso')) {
            throw new InvalidArgumentException('Lo sprint non è uno sprint non chiuso di questa board: nasce con sprint(), e la board è il suo id.');
        }

        if ($orizzonte !== null && ! in_array($orizzonte, ['3_mesi', '6_mesi', '1_anno'], true)) {
            throw new InvalidArgumentException("L'orizzonte «{$orizzonte}» non c'è: sono 3_mesi, 6_mesi e 1_anno.");
        }

        if ($dallaScheda !== null && (($this->schede[$dallaScheda]['workspace'] ?? null) !== $idWorkspace || $this->schede[$dallaScheda]['archiviata_il'] !== null || $this->sprintDellaRetrospettiva($this->schede[$dallaScheda]['board']) === null)) {
            throw new InvalidArgumentException('La scheda d\'origine non è una scheda non archiviata di una retrospettiva di questo workspace: nasce con scheda() sulla board di retrospettiva.crea.');
        }

        if ($epica !== null && (($this->schede[$epica]['workspace'] ?? null) !== $idWorkspace || $this->schede[$epica]['board'] !== $board || ($this->schede[$epica]['tipo'] ?? null) !== 'epica' || $tipo === 'epica')) {
            throw new InvalidArgumentException('L\'epica non è una scheda di tipo epica di questa board (nata con scheda()), e un\'epica non ha un\'epica.');
        }

        if ($padre !== null && (($this->schede[$padre]['workspace'] ?? null) !== $idWorkspace || $this->schede[$padre]['board'] !== $board || $this->schede[$padre]['archiviata_il'] !== null)) {
            throw new InvalidArgumentException('Il padre non è una scheda non archiviata di questa board (nata con scheda()).');
        }

        $numero = count(array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $idWorkspace && $scheda['board'] === $board)) + 1;
        $id = self::id();
        $ora = now()->toImmutable()->startOfMillisecond();
        $cambiate = [];
        $posizione = $this->inCoda($idWorkspace, $board, $cambiate);
        $this->schede[$id] = ['id' => $id, 'workspace' => $idWorkspace, 'board' => $board, 'numero' => $numero, 'titolo' => $titolo, 'posizione' => $posizione, 'scadenza' => $scadenza, 'tipo' => $tipo, 'punti' => $punti, 'pronta' => $pronta, 'orizzonte' => $orizzonte, 'dalla_scheda' => $dallaScheda, 'epica_id' => $epica, 'padre_id' => $padre, 'sprint_id' => $sprint, 'nello_sprint_dal' => $sprint === null ? null : $ora, 'assegnatari' => array_values(array_map(fn (array|string $persona) => is_array($persona) ? (string) $persona['id'] : $persona, $assegnatari)), 'completata_il' => null, 'archiviata_il' => null, 'creata_il' => $ora, 'aggiornata_il' => $ora];

        $this->versione([$id, ...$cambiate]);

        return ['id' => $id, 'board_id' => $board, 'numero' => $numero, 'titolo' => $titolo];
    }

    /**
     * Una cartella delle board del workspace, per provare `board.cartelle.elenca` e il selettore di cartelle di un frontend.
     *
     * Il `settore` (`edilizia` o `digitale`) e il `metodo` (`kanban`, `scrum`, `scrumban` o `waterfall`) sono indipendenti (#2928), come in
     * `board.cartelle.crea`: ognuno anche `null`; un valore che il backoffice rifiuta con 422 qui è un `InvalidArgumentException`.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @return array{id: string, nome: string, colore: string, settore: ?string, metodo: ?string, stato: string}
     */
    public function cartella(array $workspace, string $nome, string $colore = 'pine', string $stato = 'attiva', ?string $settore = null, ?string $metodo = null): array
    {
        $idWorkspace = $this->workspaceDelFinto($workspace);

        if ($settore !== null && ! in_array($settore, ['edilizia', 'digitale'], true)) {
            throw new InvalidArgumentException("Il settore «{$settore}» non c'è: sono edilizia e digitale.");
        }

        if ($metodo !== null && ! in_array($metodo, self::METODI_DELLA_BOARD, true)) {
            throw new InvalidArgumentException("Il metodo «{$metodo}» non c'è: sono kanban, scrum, scrumban e waterfall.");
        }

        if (! in_array($colore, ['pine', 'citrus', 'coral', 'sky', 'plum', 'neutral'], true)) {
            throw new InvalidArgumentException("Il colore «{$colore}» non c'è: sono pine, citrus, coral, sky, plum e neutral.");
        }

        if (! in_array($stato, ['attiva', 'cestino'], true)) {
            throw new InvalidArgumentException("Lo stato «{$stato}» di una cartella non c'è: sono attiva e cestino.");
        }

        $id = self::id();
        $ora = now()->toImmutable()->startOfMillisecond();
        $this->cartelle[$id] = ['id' => $id, 'workspace' => $idWorkspace, 'nome' => $nome, 'colore' => $colore, 'settore' => $settore, 'metodo' => $metodo, 'stato' => $stato, 'nel_cestino_il' => $stato === 'cestino' ? $ora : null, 'creata_il' => $ora, 'aggiornata_il' => $ora];

        return ['id' => $id, 'nome' => $nome, 'colore' => $colore, 'settore' => $settore, 'metodo' => $metodo, 'stato' => $stato];
    }

    /**
     * Una board del workspace, per provare `board.board.elenca` e le schede di una board vera: sta in una `$cartella` di cartella()
     * (senza, in una «Generale» che nasce con la prima board), `attiva`, `chiusa` o nel `cestino`. Il finto non modella liste né
     * etichette: la board porta il minimo (nome, cartella, stato e il conto delle schede non archiviate che scheda() le ha date).
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array<string, mixed>|null  $cartella  una cartella di cartella() dello stesso workspace
     * Il `metodo` (#2928: kanban, scrum, scrumban o waterfall, mai null) è quello che la board porta in board.board.elenca; senza, è
     * `kanban` (come una board di prima nel backoffice). Il finto non controlla la cartella, come non modella le liste.
     *
     * @return array{id: string, nome: string, cartella_id: string, stato: string}
     */
    public function board(array $workspace, string $nome, ?array $cartella = null, string $stato = 'attiva', ?string $metodo = null): array
    {
        $idWorkspace = $this->workspaceDelFinto($workspace);

        if (! in_array($stato, ['attiva', 'chiusa', 'cestino'], true)) {
            throw new InvalidArgumentException("Lo stato «{$stato}» non c'è: sono attiva, chiusa e cestino.");
        }

        $idCartella = $cartella['id'] ?? null;

        if ($idCartella === null) {
            $generale = array_values(array_filter($this->cartelle, fn (array $voce) => $voce['workspace'] === $idWorkspace && $voce['nome'] === 'Generale'));
            $idCartella = $generale[0]['id'] ?? $this->cartella($workspace, 'Generale')['id'];
        }

        if (! is_string($idCartella) || ($this->cartelle[$idCartella]['workspace'] ?? null) !== $idWorkspace) {
            throw new InvalidArgumentException('La cartella non è di questo workspace: nasce con cartella().');
        }

        if ($metodo !== null && ! in_array($metodo, self::METODI_DELLA_BOARD, true)) {
            throw new InvalidArgumentException("Il metodo «{$metodo}» non c'è: sono kanban, scrum, scrumban e waterfall.");
        }

        $id = self::id();
        $ora = now()->toImmutable()->startOfMillisecond();
        $this->boards[$id] = [
            'id' => $id, 'workspace' => $idWorkspace, 'nome' => $nome, 'cartella' => $idCartella, 'metodo' => $metodo ?? 'kanban', 'stato' => $stato, 'creata_il' => $ora, 'aggiornata_il' => $ora,
            'chiusa_il' => $stato === 'chiusa' ? $ora : null, 'nel_cestino_il' => $stato === 'cestino' ? $ora : null,
        ];

        return ['id' => $id, 'nome' => $nome, 'cartella_id' => $idCartella, 'stato' => $stato];
    }

    /**
     * L'id di un workspace di workspace(), o un errore se non è del finto.
     *
     * @param  array<string, mixed>  $workspace
     */
    private function workspaceDelFinto(array $workspace): string
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        return $id;
    }

    /**
     * Completa o archivia una scheda del finto (`completata_il`, `archiviata_il` ora): una scheda completata o archiviata conta
     * ancora nei tetti, nel giro e nella catena, e una archiviata è 409 scheda_archiviata per ogni scrittura.
     *
     * @param  array<string, mixed>  $scheda  una scheda di scheda()
     */
    public function segnaScheda(array $scheda, string $stato): self
    {
        $id = $scheda['id'] ?? null;

        if (! is_string($id) || ! isset($this->schede[$id])) {
            throw new InvalidArgumentException('La scheda non è del finto: nasce con scheda().');
        }

        if (! in_array($stato, ['completata', 'archiviata'], true)) {
            throw new InvalidArgumentException("Lo stato «{$stato}» non c'è: sono completata e archiviata.");
        }

        $this->schede[$id][$stato.'_il'] = now()->toImmutable()->startOfMillisecond();
        $this->versione([$id]);

        return $this;
    }

    /**
     * Una notifica di una persona nel workspace, per provare la campanella e la pagina delle notifiche (`io.notifiche.*`): il
     * finto non modella gli eventi che le generano, come il backoffice li scrive in `Scrittura::registra`. L'app di una
     * notifica la dà il tipo (`pm` per `com.zeiras.board.*`, altrimenti `null`): `$app` si dice solo per chiarezza, e un'app che
     * il tipo non ha è un errore. `$creataIl` è adesso, `$lettaIl` null (non letta); i millesimi sono quelli del finto. Il finto non
     * accorpa: una notifica che racconta più azioni (backoffice #1862) si semina con `$azioni` e `$ultimaAzioneIl` (senza, `$creataIl`).
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array<string, mixed>  $persona  una persona di persona(), membra del workspace
     * @param  array<string, mixed>  $dati  quale risorsa è cambiata, coi soli id (come `data` dell'evento)
     * @param  array<string, mixed>|null  $autore  la persona che ha fatto, di persona(): `autore` dice il suo nome di oggi finché è membra del workspace, poi `null`; senza, `null` (lo ha fatto il sistema)
     * @param  string|null  $risorsaNome  il nome della cosa a cui si riferisce il soggetto; senza, `risorsa_nome` è `null`
     * @param  array{id: string, nome: string}|null  $board  la board di ciò che sta dentro una board (scheda, lista, etichetta, vista); senza, `null`
     * @return array{id: string, workspace_id: string, tipo: string, app: ?string, soggetto: string, dati: array<string, mixed>, letta_il: ?string, creata_il: string, quando: null, ultima_azione_il: string, azioni: int, autore: ?array{nome: string}, persona: ?array{id: string, nome: ?string}, risorsa_nome: ?string, workspace_nome: ?string, board: ?array{id: string, nome: string}, progetto: null, decisore: null, per_me: null, spazio_cliente: ?bool}
     */
    public function notifica(array $workspace, array $persona, string $tipo, ?string $app = null, ?CarbonInterface $creataIl = null, ?CarbonInterface $lettaIl = null, array $dati = [], ?string $soggetto = null, ?array $autore = null, ?string $risorsaNome = null, ?array $board = null, int $azioni = 1, ?CarbonInterface $ultimaAzioneIl = null): array
    {
        $idWorkspace = $workspace['id'] ?? null;
        $idPersona = $persona['id'] ?? null;

        if (! is_string($idWorkspace) || ! isset($this->workspace[$idWorkspace])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        if (! is_string($idPersona) || ! isset($this->membri[$idWorkspace][$idPersona])) {
            throw new InvalidArgumentException('La persona non è del workspace: ne è membra con workspace() o membro().');
        }

        $idAutore = $autore['id'] ?? null;

        if ($autore !== null && (! is_string($idAutore) || ! isset($this->persone[$idAutore]))) {
            throw new InvalidArgumentException("L'autore non è del finto: nasce con persona().");
        }

        $delTipo = self::appDelTipo($tipo);

        if ($app !== null && $app !== $delTipo) {
            throw new InvalidArgumentException('L\'app di una notifica la dà il tipo: '.($delTipo === null ? "«{$tipo}» non è di un'app" : "«{$tipo}» è di {$delTipo}").'.');
        }

        $id = self::id();
        $creata = ($creataIl ?? now())->toImmutable()->startOfMillisecond();
        $letta = $lettaIl?->toImmutable()->startOfMillisecond();
        $dati = $dati === [] ? ['id' => $id] : $dati;
        if ($azioni < 1) {
            throw new InvalidArgumentException('Una notifica racconta almeno un\'azione.');
        }

        $ultima = $ultimaAzioneIl === null ? $creata : $ultimaAzioneIl->toImmutable()->startOfMillisecond();
        $this->notifiche[$id] = ['id' => $id, 'workspace' => $idWorkspace, 'persona' => $idPersona, 'tipo' => $tipo, 'soggetto' => $soggetto ?? '/v1/board/schede/'.$id, 'dati' => $dati, 'autore' => $idAutore, 'risorsa_nome' => $risorsaNome, 'board' => $board, 'letta_il' => $letta, 'creata_il' => $creata, 'ultima_azione_il' => $ultima, 'azioni' => $azioni];

        return $this->voceNotifica($this->notifiche[$id]);
    }

    /**
     * Accende dei provider (Google, LinkedIn, Facebook: `google`, `linkedin-openid`, `facebook`), come in produzione li
     * accendono le credenziali: finché non sono accesi, `accessi.provider.elenca` non li dà e gli altri due metodi li
     * trattano come sconosciuti (404).
     */
    public function provider(string ...$provider): self
    {
        foreach ($provider as $slug) {
            if (! isset(self::PROVIDER[$slug])) {
                throw new InvalidArgumentException("Il finto non conosce il provider «{$slug}»: i suoi sono ".implode(', ', array_keys(self::PROVIDER)).'.');
            }

            $this->provider[$slug] = true;
        }

        return $this;
    }

    /**
     * Dice che cosa risponde il provider quando la pagina gli porta il `codice` del ritorno: la persona che ha autorizzato.
     * Un codice che il test non ha detto è un codice che il provider rifiuta. `$verificata: false` è un'email che il
     * provider non garantisce: l'accesso non riesce con `email_del_provider_non_verificata` (non vale per Facebook, la cui email non vale mai verificata e
     * si prova col codice alla posta, #1587). Senza `$id` l'id opaco del provider lo fa il finto, uguale per la
     * stessa email.
     */
    public function identitaDelProvider(string $provider, string $codice, string $email, ?string $nome = null, bool $verificata = true, ?string $id = null): self
    {
        if (! isset(self::PROVIDER[$provider])) {
            throw new InvalidArgumentException("Il finto non conosce il provider «{$provider}»: i suoi sono ".implode(', ', array_keys(self::PROVIDER)).'.');
        }

        $this->profili[$provider.'|'.$codice] = [
            'id' => $id ?? 'finto-'.substr(hash('sha256', $provider.'|'.self::normalizza($email)), 0, 21),
            'email' => trim($email),
            'verificata' => $verificata,
            'nome' => $nome,
        ];

        return $this;
    }

    /**
     * Il tetto alle esportazioni del CRM in corso è pieno (#2162): `crm.persone.esportazione.mostra` e `crm.organizzazioni.esportazione.mostra`
     * rispondono `429` `troppe_richieste` con `Retry-After`, come col backoffice quando un'esportazione della stessa persona scorre ancora.
     * Il ruolo, l'app e i filtri vengono prima, come là; il 429 non consuma il freno a ora. `occupaEsportazioni(false)` lo libera.
     */
    public function occupaEsportazioni(bool $occupate = true): self
    {
        $this->esportazioniOccupate = $occupate;

        return $this;
    }

    /**
     * I luoghi che il finto di Google Places conosce (#2517), per `luoghi.suggerimenti.crea` e `luoghi.dettaglio.crea`: ognuno con l'`id` che dà il suggerimento, la `descrizione` e l'`indirizzo` che
     * rende il dettaglio (le dieci chiavi del CRM). I suggerimenti sono i luoghi la cui descrizione ha ogni parola del testo, senza maiuscole né accenti, al più cinque; `paese` tiene solo quelli di
     * quel paese. Senza questa chiamata i luoghi sono due: «Via Roma 12, Milano» e «Milano».
     *
     * @param  list<array{id: string, descrizione: string, indirizzo: array<string, mixed>}>  $luoghi
     */
    public function luoghiDiGoogle(array $luoghi): self
    {
        $this->luoghiDiGoogle = $luoghi;

        return $this;
    }

    /** La chiave di Google non c'è (#2517): `luoghi.suggerimenti.crea` e `luoghi.dettaglio.crea` sono `503` `servizio_non_disponibile`, senza consumare nessun tetto. `spegniGoogleLuoghi(false)` la rimette. */
    public function spegniGoogleLuoghi(bool $spenti = true): self
    {
        $this->luoghiSpenti = $spenti;

        return $this;
    }

    /** Il provider non risponde: l'arrivo (`accessi.provider.crea`) è `503 servizio_non_disponibile`. */
    public function guastaProvider(string $provider): self
    {
        $this->provider_guasti[$provider] = true;

        return $this;
    }

    /**
     * Fa nascere un workspace, con la persona come proprietaria, e lo slug del backoffice (D13).
     *
     * @param  array<string, mixed>  $proprietaria  una persona di persona()
     * @param  string|null  $azienda  l'`azienda_id` di un workspace che c'è già, per farne nascere un altro nella stessa azienda
     * @return array{id: string, nome: string, slug: string, azienda_id: string, settore: ?string, lingua_contenuti: ?string} il workspace, come lo dà il backoffice (lo schema Workspace)
     */
    public function workspace(string $nome, array $proprietaria, ?string $azienda = null): array
    {
        $id = self::id();

        if ($azienda !== null && ! isset($this->aziende[$azienda])) {
            throw new InvalidArgumentException("L'azienda {$azienda} non c'è: si passa l'azienda_id di un workspace che c'è già.");
        }

        // Un'azienda sua, come fa il backoffice vero senza azienda_id passato (#1259, decisione 5612 del #76), o quella
        // data: più workspace nella stessa azienda, per il ruolo più alto e l'elenco di aziende.mostra (#1590).
        $this->workspace[$id] = ['id' => $id, 'nome' => $nome, 'slug' => $this->nuovoSlug($nome), 'azienda_id' => $azienda ?? $this->nuovaAzienda($nome), 'settore' => null, 'lingua_contenuti' => null];
        $this->membro($this->workspace[$id], $proprietaria, 'proprietario');
        $this->nascitaDelWorkspace($id, $proprietaria['id']);

        return $this->workspace[$id];
    }

    /**
     * Mette una persona in un workspace, col ruolo: proprietario, amministratore, membro od ospite.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     * @param  array<string, mixed>  $persona  una persona di persona()
     */
    public function membro(array $workspace, array $persona, string $ruolo): void
    {
        $idWorkspace = $workspace['id'] ?? null;
        $idPersona = $persona['id'] ?? null;

        if (! is_string($idWorkspace) || ! isset($this->workspace[$idWorkspace])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        if (! is_string($idPersona) || ! isset($this->persone[$idPersona])) {
            throw new InvalidArgumentException('La persona non è del finto: nasce con persona().');
        }

        if (! in_array($ruolo, self::RUOLI, true)) {
            throw new InvalidArgumentException("Il ruolo «{$ruolo}» non c'è: i ruoli sono ".implode(', ', self::RUOLI).'.');
        }

        $this->entra($idWorkspace, $idPersona, $ruolo);
    }

    /**
     * Mette indirizzi nella lista dei consentiti di utenti.crea (ZR_REGISTRAZIONE_CONSENTITI del backoffice): un'email
     * intera o «@dominio», per uguaglianza. Di norma la lista è vuota, e ogni registrazione è 403 registrazione_non_aperta.
     */
    public function consenti(string ...$voci): self
    {
        foreach ($voci as $voce) {
            $this->consentiti[] = self::normalizza($voce);
        }

        return $this;
    }

    /**
     * Apre la registrazione a tutti, come l'interruttore del backoffice: vale solo con Turnstile acceso (accendiTurnstile()
     * o guastaTurnstile()), perché il backoffice senza il segreto resta alla lista.
     */
    public function apri(): self
    {
        $this->aperta = true;

        return $this;
    }

    /**
     * Accende Turnstile in utenti.crea, come il backoffice col segreto: una registrazione vuole `turnstile` uguale a
     * TURNSTILE_VALIDO, e senza o con un altro valore è 422 turnstile_non_valido.
     */
    public function accendiTurnstile(): self
    {
        $this->turnstile = 'acceso';

        return $this;
    }

    /**
     * Accende l'obbligo di Turnstile anche per chi ha un invito (ZR_INVITO_TURNSTILE del backoffice, #1536): con
     * Turnstile acceso, `utenti.crea` con un `invito` ma senza `turnstile` è 422 turnstile_non_valido, uguale per un invito
     * vero e uno falso, prima di guardare il codice. Spento (di default) l'invito è una scorciatoia: `turnstile` si
     * controlla solo se c'è.
     */
    public function accendiTurnstileSullInvito(): self
    {
        $this->invitoTurnstile = true;

        return $this;
    }

    /**
     * Accende il gradino del widget di accessi.crea, come ZR_ACCESSI_TURNSTILE nel backoffice (spento di default, finché la pagina
     * di accesso non mostra il widget): dal sesto al trentesimo tentativo di un'email serve `turnstile` (se Turnstile è acceso,
     * accendiTurnstile()), e senza è 422 turnstile_non_valido. Spento, il sesto tentativo di un'email è 429.
     */
    public function accendiGradinoAccessi(): self
    {
        $this->gradinoAccessi = true;

        return $this;
    }

    /**
     * Turnstile acceso, e Cloudflare che non risponde: una risposta del widget ben formata è 503 turnstile_non_disponibile,
     * una mancante o malformata resta 422 turnstile_non_valido.
     */
    public function guastaTurnstile(): self
    {
        $this->turnstile = 'guasto';

        return $this;
    }

    /**
     * Attiva delle app in un workspace, come app.modifica del proprietario: solo un'app che il catalogo dà disponibile.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     */
    public function attivaApp(array $workspace, string ...$app): self
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        foreach ($app as $codice) {
            if ((self::CATALOGO[$codice] ?? null) !== 'disponibile') {
                throw new InvalidArgumentException("L'app «{$codice}» non c'è fra quelle disponibili del catalogo: ".implode(', ', array_keys(array_filter(self::CATALOGO, fn (string $stato) => $stato === 'disponibile'))).'.');
            }

            $this->attive[$id][$codice] = true;
        }

        return $this;
    }

    /**
     * Dove un'app riceve il codice di un ingresso (ZR_RITORNO_<CODICE> del backoffice): ingressi.crea lo dà in `ritorno`.
     * Senza, l'app non riceve ingressi e ingressi.crea è 503 servizio_non_disponibile.
     */
    public function ritorno(string $app, string $indirizzo): self
    {
        // `admin` non è un'app del catalogo dei workspace ma ha il suo ritorno (`catalogo.ritorno.admin`, #3445): ingressi.staff.crea lo dà.
        if (! isset(self::CATALOGO[$app]) && $app !== 'admin') {
            throw new InvalidArgumentException("L'app «{$app}» non c'è nel catalogo: ".implode(', ', [...array_keys(self::CATALOGO), 'admin']).'.');
        }

        $this->ritorni[$app] = $indirizzo;

        return $this;
    }

    /**
     * L'ultimo codice partito per l'email, null se nessuno: la casella di posta del finto. È di verifica o di recupero
     * della password, quello partito per ultimo.
     */
    public function ultimoCodice(string $email): ?string
    {
        return $this->posta[self::normalizza($email)] ?? null;
    }

    /**
     * Un link monouso di Bookings per la persona dell'email e la sua prenotazione (LinkDiAccesso::emetti): il codice in chiaro, che nel
     * backoffice sta nell'email di una prenotazione e qui il test legge da questo metodo. Vale fino a `$scadeIl` (un giorno da adesso se
     * manca) e una volta sola con accessi.link.crea. La persona deve esserci.
     */
    public function link(string $email, string $prenotazione, ?CarbonImmutable $scadeIl = null): string
    {
        $persona = $this->conEmail(self::normalizza($email)) ?? throw new LogicException("Nessuna persona con l'email {$email}: il link è di una persona che c'è.");
        $codice = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->linkDiAccesso[$codice] = ['persona' => $persona, 'prenotazione' => $prenotazione, 'scade' => ($scadeIl ?? now()->toImmutable()->addDay())->getTimestamp(), 'usato' => false];

        return $codice;
    }

    /**
     * Un link monouso di Bookings per un contatto del CRM senza account (LinkDiAccesso::emettiPerContatto) e la sua prenotazione: il codice
     * in chiaro. Con accessi.link.crea dà OspiteDalLink (il gettone, la scadenza e la `prenotazione_id`: nessun accesso, nessuna persona). Vale
     * fino a `$scadeIl` (un giorno da adesso se manca) e una volta sola.
     */
    public function linkOspite(string $prenotazione, ?CarbonImmutable $scadeIl = null): string
    {
        $codice = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->linkDiAccesso[$codice] = ['persona' => null, 'prenotazione' => $prenotazione, 'scade' => ($scadeIl ?? now()->toImmutable()->addDay())->getTimestamp(), 'usato' => false];

        return $codice;
    }

    /**
     * L'ultimo codice d'invito partito per l'email, null se nessuno: la casella di posta degli inviti. Il codice non esce
     * mai dalle risposte (workspace.inviti.crea, workspace.inviti.elenca): è nella mail, e il test lo legge da qui.
     */
    public function ultimoInvito(string $email): ?string
    {
        return $this->postaInviti[self::normalizza($email)] ?? null;
    }

    /**
     * La consegna di un evento del backoffice a un modulo, come la fa Consegna::manda: i tre header di Standard Webhooks e
     * il corpo, nella forma di Forme::evento (stesse chiavi, stesso ordine), firmati col segreto di `zr-auth.eventi.segreto`.
     * Il test la manda alla rotta del ricevitore (`zr-auth.eventi.percorso`) e prova il suo ascoltatore. L'`id` è un ULID
     * nuovo a ogni chiamata e `sequence` cresce di uno, a 12 cifre; il `timestamp` è adesso, se il test non lo dice.
     *
     * @param  array<string, mixed>  $data  il `data` dell'evento: un oggetto anche se vuoto
     * @return array{intestazioni: array{'webhook-id': string, 'webhook-timestamp': string, 'webhook-signature': string}, corpo: string}
     */
    public function consegna(string $tipo, string $subject, array $data = [], ?int $timestamp = null): array
    {
        $chiave = Firma::chiave(config('zr-auth.eventi.segreto'));

        if ($chiave === null) {
            throw new LogicException('Per consegnare un evento il finto firma col segreto di zr-auth.eventi.segreto (ZR_EVENTI_SEGRETO): "whsec_" e da 24 a 64 byte in base64.');
        }

        $timestamp ??= now()->getTimestamp();
        $id = self::id();
        $workspace = array_key_last($this->workspace) ?? self::id();

        // L'ordine delle chiavi è quello di Forme::evento; `data` resta un oggetto anche se è vuoto (in JSON un array vuoto è una lista).
        $corpo = json_encode([
            'specversion' => '1.0',
            'id' => $id,
            'source' => 'https://api.zeiras.com/workspace/'.$workspace,
            'type' => $tipo,
            'subject' => $subject,
            'time' => self::iso(CarbonImmutable::createFromTimestampUTC($timestamp)),
            'sequence' => str_pad((string) ++$this->sequenza, 12, '0', STR_PAD_LEFT),
            'autore' => null,
            'agente' => null,
            'causa' => null,
            'datacontenttype' => 'application/json',
            'data' => (object) $data,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return [
            'intestazioni' => [
                'webhook-id' => $id,
                'webhook-timestamp' => (string) $timestamp,
                'webhook-signature' => Firma::calcola($chiave, $id, $timestamp, $corpo),
            ],
            'corpo' => $corpo,
        ];
    }

    /**
     * Gli IP che il client ha dichiarato con una firma valida, uno per richiesta, nell'ordine: l'operazione, il client e
     * l'IP. Un modulo prova così che passa l'IP della persona e non il suo.
     *
     * @return list<array{operazione: string, cliente: string, ip: string}>
     */
    public function ipVisti(): array
    {
        return $this->ipVisti;
    }

    /** Le rotte senza gettone a cui un client firma l'IP. */
    /** I metodi che chi non ha accettato i documenti legali può chiamare (Accettazione::ESENTI del backoffice, #1699). */
    private const APERTI_SENZA_ACCETTAZIONE = ['legale.documenti.elenca', 'legale.accettazioni.crea', 'io.mostra', 'accessi.corrente.elimina', 'accessi.elimina'];

    private const SENZA_GETTONE = ['sfide.crea', 'accessi.crea', 'accessi.codici.crea', 'accessi.codici.verifica.crea', 'accessi.link.crea', 'accessi.provider.elenca', 'accessi.provider.autorizzazioni.crea', 'accessi.provider.crea', 'accessi.provider.conferme.crea', 'utenti.crea', 'io.email.codice.crea', 'io.email.verifica.crea', 'ingressi.scambio.crea', 'link.verifica.crea', 'inviti.verifica.crea', 'preventivi.pubblici.lettura.crea', 'preventivi.pubblici.accettazione.crea', 'preventivi.pubblici.richieste.crea', 'documenti.pubblici.lettura.crea', 'documenti.pubblici.firma.crea', 'project.pubblico.link.lettura.crea', 'project.pubblico.link.file.lettura.crea', 'project.pubblico.link.logo.lettura.crea', 'project.pubblico.link.pdf.lettura.crea', 'password.recupero.crea', 'password.reimpostazione.crea', 'notifiche.disiscrizione.crea', 'notifiche.disiscrizione.verifica.crea', 'contatti.crea', 'privacy.cancellazioni.crea', 'privacy.cancellazioni.mostra', 'privacy.cancellazioni.conferma.crea'];

    /**
     * Come Cliente::riconosci del backoffice: una firma che non torna (client sconosciuto, IP che non è un IP, istante lontano più di 30
     * secondi, HMAC diverso) è 401 cliente_non_riconosciuto, sempre lo stesso. Il backoffice in produzione vuole la firma su ogni rotta
     * pubblica; il finto la pretende quando la richiesta porta un gettone (è il caso di un client che firma solo senza), e senza gettone
     * lascia passare una richiesta anonima, perché i test dei moduli non sono obbligati a configurare il client.
     */
    private function riconosciIlCliente(Request $richiesta, string $operazione): void
    {
        $valori = array_map(fn (string $nome) => self::header($richiesta, $nome), ['Zr-Cliente', 'Zr-Ip', 'Zr-Istante', 'Zr-Firma', 'Zr-Agente', 'Zr-Luogo']);

        if (array_filter($valori, fn (?string $valore) => $valore !== null) === [] && self::header($richiesta, 'Authorization') === null) {
            return;
        }

        [$cliente, $ip, $istante, $firma, $agente, $luogo] = $valori;
        $percorso = (string) parse_url($richiesta->url(), PHP_URL_PATH);
        // Con uno dei due header di #2212 la firma è `zr2` e li porta tutti e due (vuoto se manca); senza, `zr1` come prima: un header non coperto invalida la firma.
        $dichiarati = $agente === null && $luogo === null ? '' : "\n{$agente}\n{$luogo}";
        $attesa = hash_hmac('sha256', ($dichiarati === '' ? 'zr1' : 'zr2')."\n{$cliente}\n{$istante}\n".strtoupper($richiesta->method())."\n{$percorso}\n{$ip}{$dichiarati}", self::SEGRETO_DEL_CLIENTE);

        if (! in_array($cliente, [self::CLIENTE, 'home', 'board', 'crm', 'bookings', self::CLIENT_DELLO_STAFF, ...self::CLIENT_DI_SISTEMA], true)
            || $ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false
            || $istante === null || preg_match('/^\d{1,12}$/', $istante) !== 1 || abs(now()->timestamp - (int) $istante) > 30
            || $firma === null || ! hash_equals($attesa, $firma)) {
            throw new Problema('cliente_non_riconosciuto');
        }

        $this->ipFirmato = strtolower($ip);
        $this->clienteFirmato = $cliente;
        // Solo dopo la firma, e solo se torna: un valore di un header senza firma non entra mai.
        $this->agenteFirmato = $agente;
        $this->luogoFirmato = $luogo;
        $this->ipVisti[] = ['operazione' => $operazione, 'cliente' => $cliente, 'ip' => $this->ipFirmato];
    }

    /** La risposta a una chiamata: null se non va alle API /v1, e allora resta agli altri Http::fake del test. */
    private function risponde(Request $richiesta): ?PromiseInterface
    {
        $api = rtrim((string) config('zr-auth.api'), '/');
        $indirizzo = explode('?', $richiesta->url(), 2)[0];

        if (! str_starts_with($indirizzo, $api.'/')) {
            return null;
        }

        // Come il router di Laravel, il percorso senza la barra finale.
        $percorso = '/'.trim(substr($indirizzo, strlen($api)), '/');

        if ($percorso !== '/v1' && ! str_starts_with($percorso, '/v1/')) {
            return null;
        }

        $instradato = $this->verboInstradato($richiesta);

        foreach ([...self::METODI, ...self::METODI_CRM] as [$verbo, $forma, $operazione]) {
            if ($instradato === $verbo && preg_match($forma, $percorso, $parti) === 1) {
                return $this->esegue($operazione, $richiesta, array_map(rawurldecode(...), array_slice($parti, 1)));
            }
        }

        throw new RichiestaSconosciuta($richiesta->method(), $percorso);
    }

    /**
     * Il verbo con cui il backoffice instrada la richiesta: quello vero, o, per un `POST` multipart, il campo `_method` (il method override di Laravel, l'unico modo di far
     * arrivare un file a PHP per una modifica: i file di un `PATCH` multipart non si leggono).
     */
    private function verboInstradato(Request $richiesta): string
    {
        if ($richiesta->method() !== 'POST' || ! $richiesta->isMultipart()) {
            return $richiesta->method();
        }

        foreach ($richiesta->data() as $parte) {
            if (is_array($parte) && ($parte['name'] ?? null) === '_method' && ! isset($parte['filename'])) {
                $contenuto = $parte['contents'] ?? '';
                $dichiarato = strtoupper(is_resource($contenuto) ? (string) stream_get_contents($contenuto) : (is_string($contenuto) ? $contenuto : ''));

                return in_array($dichiarato, ['PUT', 'PATCH', 'DELETE'], true) ? $dichiarato : 'POST';
            }
        }

        return 'POST';
    }

    /**
     * Esegue un metodo, e scrive la risposta come il backoffice: JSON, o un problema di RFC 9457 coi testi nella lingua
     * della richiesta (o della persona del gettone), e su ogni risposta il Link alla pagina del metodo.
     *
     * @param  list<string>  $parametri  i parametri del percorso
     */
    private function esegue(string $operazione, Request $richiesta, array $parametri): PromiseInterface
    {
        $this->testi->usa(Testi::dellaRichiesta(self::header($richiesta, 'Accept-Language')));
        // Il corpo come lo legge il backoffice: il JSON sul filo, non i dati PHP di Http::fake (un `(object) [...]` è una mappa, `{"0": …}` una chiave «0»).
        $corpo = $richiesta->isJson() ? json_decode($richiesta->body(), true) : $richiesta->data();
        $corpo = is_array($corpo) ? $corpo : [];

        $this->ipFirmato = null;
        $this->clienteFirmato = null;
        $this->agenteFirmato = null;
        $this->luogoFirmato = null;
        $this->operazioneInCorso = $operazione;
        $this->metodoInCorso = $richiesta->method();
        $this->richiestaInCorso = $richiesta;
        $this->chiaveInCorso = $richiesta->hasHeader('Idempotency-Key') ? $richiesta->toPsrRequest()->getHeaderLine('Idempotency-Key') : null;

        try {
            if (in_array($operazione, self::SENZA_GETTONE, true)) {
                $this->riconosciIlCliente($richiesta, $operazione);
            }

            $esito = match ($operazione) {
                'staff.accessi.crea' => $this->creaAccessoDelloStaff($richiesta, $corpo),
                'staff.accessi.verifica.crea' => $this->verificaAccessoDelloStaff($richiesta, $corpo),
                'staff.accessi.corrente.elimina' => $this->eliminaAccessoDelloStaff($richiesta),
                'staff.corrente.mostra' => $this->mostraLoStaffCorrente($richiesta),
                'staff.inviti.accettazione.crea' => $this->accettaLInvitoDelloStaff($richiesta, $corpo),
                'staff.totp.crea' => $this->avviaIlTotpDelloStaff($richiesta),
                'staff.totp.conferma.crea' => $this->confermaIlTotpDelloStaff($richiesta, $corpo),
                'staff.totp.codici-di-recupero.crea' => $this->rigeneraICodiciDelloStaff($richiesta, $corpo),
                'staff.elenca' => $this->elencaLoStaff($richiesta),
                'staff.mostra' => $this->mostraUnoDelloStaff($richiesta, $parametri[0]),
                'staff.crea' => $this->creaUnoDelloStaff($richiesta, $corpo),
                'staff.modifica' => $this->modificaUnoDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.elimina' => $this->eliminaUnoDelloStaff($richiesta, $parametri[0]),
                'staff.totp.reimpostazione.crea' => $this->reimpostaIlTotpDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.app.elenca' => $this->elencaLeAppDelloStaff($richiesta),
                'staff.utenti.conteggi.mostra' => $this->contaLePersoneDelloStaff($richiesta),
                'staff.workspace.conteggi.mostra' => $this->contaIWorkspaceDelloStaff($richiesta),
                'staff.workspace.elenca' => $this->elencaIWorkspaceDelloStaff($richiesta),
                'staff.workspace.ricerca.crea' => $this->cercaIWorkspaceDelloStaff($richiesta, $corpo),
                'staff.workspace.app.elenca' => $this->elencaLeAppDelWorkspaceDelloStaff($richiesta, $parametri[0]),
                'staff.workspace.membri.elenca' => $this->elencaIMembriDelWorkspaceDelloStaff($richiesta, $parametri[0]),
                'staff.workspace.membri.modifica' => $this->modificaIlRuoloDiUnMembroDelloStaff($richiesta, $corpo, $parametri[0], $parametri[1]),
                'staff.workspace.proprietario.modifica' => $this->passaLaProprietaDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.workspace.sospensione.crea' => $this->sospendiUnWorkspaceDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.workspace.sospensione.elimina' => $this->riattivaUnWorkspaceDelloStaff($richiesta, $parametri[0]),
                'staff.workspace.eliminazione.crea' => $this->pianificaLEliminazioneDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.workspace.eliminazione.elimina' => $this->annullaLEliminazioneDelloStaff($richiesta, $parametri[0]),
                'staff.workspace.membri.elimina' => $this->eliminaUnMembroDelloStaff($richiesta, $parametri[0], $parametri[1]),
                'staff.workspace.app.modifica' => $this->modificaLeAppDelWorkspaceDelloStaff($richiesta, $corpo, $parametri[0], $parametri[1]),
                'staff.workspace.mostra' => $this->mostraUnWorkspaceDelloStaff($richiesta, $parametri[0]),
                'staff.workspace.modifica' => $this->modificaUnWorkspaceDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.utenti.elenca' => $this->elencaGliUtentiDelloStaff($richiesta),
                'staff.utenti.ricerca.crea' => $this->cercaGliUtentiDelloStaff($richiesta, $corpo),
                'staff.utenti.ricerca.esportazioni.crea' => $this->esportaGliUtentiDelloStaff($richiesta, $corpo),
                'staff.utenti.mostra' => $this->mostraUnUtenteDelloStaff($richiesta, $parametri[0]),
                'staff.utenti.modifica' => $this->modificaUnUtenteDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.utenti.cambio-email.elimina' => $this->annullaIlCambioEmailDiUnUtente($richiesta, $parametri[0]),
                'staff.utenti.registro.elenca' => $this->elencaIlRegistroDiUnUtente($richiesta, $parametri[0]),
                'staff.utenti.sospensione.crea' => $this->sospendiUnUtenteDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.utenti.sospensione.elimina' => $this->riattivaUnUtenteDelloStaff($richiesta, $parametri[0]),
                'staff.utenti.sessioni.elimina' => $this->chiudiLeSessioniDiUnUtente($richiesta, $parametri[0]),
                'staff.utenti.password.recupero.crea' => $this->avviaIlRecuperoDiUnUtente($richiesta, $parametri[0]),
                'staff.utenti.esportazioni.crea' => $this->esportaUnUtenteDelloStaff($richiesta, $parametri[0]),
                'staff.esportazioni.mostra' => $this->mostraUnaEsportazioneDelloStaff($richiesta, $parametri[0]),
                'staff.esportazioni.scaricamento.crea' => $this->scaricaUnaEsportazioneDelloStaff($richiesta, $parametri[0]),
                'staff.registro.elenca' => $this->elencaIlRegistroDelloStaff($richiesta),
                'staff.registro.ricerca.crea' => $this->cercaNelRegistroDelloStaff($richiesta, $corpo),
                'staff.registro.esportazioni.crea' => $this->esportaIlRegistroDelloStaff($richiesta, $corpo),
                'sfide.crea' => $this->creaSfida(),
                'accessi.crea' => $this->creaAccesso($corpo),
                'accessi.codici.crea' => $this->creaCodiceDiAccesso($corpo),
                'accessi.codici.verifica.crea' => $this->verificaCodiceDiAccesso($richiesta, $corpo),
                'accessi.link.crea' => $this->creaAccessoDalLink($corpo),
                'accessi.elenca' => $this->elencaAccessi($richiesta),
                'accessi.corrente.mostra' => $this->mostraLAccessoCorrente($richiesta),
                'accessi.corrente.elimina' => $this->eliminaAccessoCorrente($richiesta),
                'staff.impersonificazioni.elenca' => $this->elencaLeAssistenzeDelloStaff($richiesta),
                'staff.impersonificazioni.elimina' => $this->chiudiUnaAssistenzaDelloStaff($richiesta, $parametri[0]),
                'staff.utenti.impersonificazioni.crea' => $this->creaUnaAssistenza($richiesta, $corpo, $parametri[0]),
                'accessi.altri.elimina' => $this->eliminaAltriAccessi($richiesta),
                'accessi.conferma.crea' => $this->confermaAccesso($richiesta, $corpo),
                'io.email.cambio.crea' => $this->chiediCambioEmail($richiesta, $corpo),
                'io.email.cambio.verifica.crea' => $this->verificaCambioEmail($richiesta, $corpo),
                'io.esportazioni.crea' => $this->chiediEsportazione($richiesta),
                'io.esportazioni.mostra' => $this->mostraEsportazione($richiesta, $parametri[0]),
                'io.esportazioni.archivio.mostra' => $this->scaricaEsportazione($richiesta, $parametri[0]),
                'workspace.esportazioni.crea' => $this->chiediEsportazioneWorkspace($richiesta, $corpo),
                'workspace.esportazioni.mostra' => $this->mostraEsportazioneWorkspace($richiesta, $parametri[0]),
                'workspace.esportazioni.scaricamento.crea' => $this->scaricaEsportazioneWorkspace($richiesta, $parametri[0]),
                'accessi.elimina' => $this->eliminaAccesso($richiesta, $parametri[0]),
                'accessi.provider.elenca' => $this->elencaProvider($richiesta),
                'accessi.provider.autorizzazioni.crea' => $this->creaAutorizzazione($corpo, $parametri[0]),
                'accessi.provider.crea' => $this->creaAccessoDalProvider($corpo, $parametri[0]),
                'accessi.provider.conferme.crea' => $this->confermaAccessoDalProvider($corpo, $parametri[0]),
                'io.provider.elenca' => $this->elencaProviderCollegati($richiesta),
                'io.provider.autorizzazioni.crea' => $this->creaAutorizzazioneCollegamento($richiesta, $corpo, $parametri[0]),
                'io.provider.crea' => $this->collegaProvider($richiesta, $corpo, $parametri[0]),
                'io.provider.elimina' => $this->scollegaProvider($richiesta, $parametri[0]),
                'ricerca.elenca' => $this->elencaRicerca($richiesta),
                'ricerca.crea' => $this->creaRicerca($richiesta, $corpo),
                'luoghi.suggerimenti.crea' => $this->suggerisciILuoghi($richiesta, $corpo),
                'luoghi.dettaglio.crea' => $this->dettaglioDelLuogo($richiesta, $corpo),
                'board.cartelle.elenca' => $this->elencaCartelle($richiesta),
                'project.modelli-documento.elenca' => $this->elencaModelli($richiesta),
                'project.modelli-documento.mostra' => $this->mostraModello($richiesta, $parametri[0]),
                'project.modelli-documento.anteprima.mostra' => $this->anteprimaDelModello($richiesta, $parametri[0]),
                'project.modelli-documento.parti.crea' => $this->creaParteDiModello($richiesta, $corpo, $parametri[0]),
                'project.modelli-documento.parti.modifica' => $this->modificaParteDiModello($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.modelli-documento.parti.elimina' => $this->eliminaParteDiModello($richiesta, $parametri[0], $parametri[1]),
                'project.modelli-documento.ripristino.crea' => $this->ripristinaModello($richiesta, $corpo, $parametri[0]),
                'project.impostazioni.mostra' => $this->mostraImpostazioniDiProject($richiesta),
                'project.impostazioni.modifica' => $this->modificaImpostazioniDiProject($richiesta, $corpo, ['proprietario', 'amministratore']),
                'project.attivita.elenca' => $this->elencaLeMieAttivita($richiesta),
                'project.riepilogo.mostra' => $this->mostraIlRiepilogoDiProject($richiesta),
                'project.progetti.riepilogo.mostra' => $this->mostraLeCarteDelProgetto($richiesta, $parametri[0]),
                'project.passaggi.board.elenca' => $this->elencaBoardPortabili($richiesta),
                'project.passaggi.anteprima.crea' => $this->anteprimaDelPassaggio($richiesta, $corpo),
                'project.passaggi.crea' => $this->creaPassaggio($richiesta, $corpo),
                'project.passaggi.mostra' => $this->mostraPassaggio($richiesta, $parametri[0]),
                'project.passaggi.annullamento.crea' => $this->annullaPassaggio($richiesta, $corpo, $parametri[0]),
                'project.progetti.elenca' => $this->elencaProgetti($richiesta),
                'project.progetti.crea' => $this->creaProgetto($richiesta, $corpo),
                'project.progetti.ricerca.crea' => $this->cercaProgetti($richiesta, $corpo),
                'project.nominativi.ricerca.crea' => $this->cercaNominativiDiProject($richiesta, $corpo),
                'project.nominativi.anonimizzazione.crea' => $this->anonimizzaNominativiDiProject($richiesta, $corpo),
                'staff.workspace.project.nominativi.ricerca.crea' => $this->cercaNominativiDiProjectDelloStaff($richiesta, $corpo, $parametri[0]),
                'staff.workspace.project.nominativi.anonimizzazione.crea' => $this->anonimizzaNominativiDiProjectDelloStaff($richiesta, $corpo, $parametri[0]),
                'project.progetti.mostra' => $this->mostraProgetto($richiesta, $parametri[0]),
                'project.progetti.modifica' => $this->modificaProgetto($richiesta, $corpo, $parametri[0]),
                'project.progetti.chiusura.mostra' => $this->mostraChiusuraDiProject($richiesta, $parametri[0]),
                'project.progetti.chiusura.modifica' => $this->modificaChiusuraDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.chiusura.accettazione.crea' => $this->accettaDeliverableDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.chiusura.accettazione.elimina' => $this->togliAccettazioneDiProject($richiesta, $parametri[0]),
                'project.progetti.chiusura.conferma.crea' => $this->chiudiProgetto($richiesta, $corpo, $parametri[0]),
                'project.progetti.chiusura.conferma.elimina' => $this->riapriProgetto($richiesta, $parametri[0]),
                'project.progetti.delega.modifica' => $this->modificaDelegaDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.link.elenca' => $this->elencaLinkDiProject($richiesta, $parametri[0]),
                'project.progetti.link.crea' => $this->creaLinkDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.link.modifica' => $this->modificaLinkDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.link.anteprima.mostra' => $this->mostraAnteprimaDelLinkDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.link.elimina' => $this->eliminaLinkDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.link.revoca.crea' => $this->revocaLinkDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.pubblico.link.lettura.crea' => $this->leggiIlLinkDiProject($corpo),
                'project.pubblico.link.file.lettura.crea' => $this->leggiIlFileDelLinkDiProject($corpo),
                'project.pubblico.link.logo.lettura.crea' => $this->leggiIlLogoDelLinkDiProject($corpo),
                'project.pubblico.link.pdf.lettura.crea' => $this->leggiIlPdfDelLinkDiProject($corpo),
                'project.progetti.piano.anteprime.crea' => $this->provaUnAnteprima($richiesta, $corpo, $parametri[0]),
                'project.progetti.richieste.elenca' => $this->elencaRichiesteDiProject($richiesta, $parametri[0]),
                'project.progetti.richieste.crea' => $this->creaRichiestaDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.richieste.mostra' => $this->mostraRichiestaDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.richieste.decisione.crea' => $this->decidiRichiestaDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.richieste.ritiro.crea' => $this->ritiraRichiestaDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.cronologia.modifica' => $this->modificaCronologiaDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.elimina' => $this->eliminaProgetto($richiesta, $parametri[0]),
                'project.progetti.nomine.elenca' => $this->elencaNomine($richiesta, $parametri[0]),
                'project.progetti.nomine.crea' => $this->creaNomina($richiesta, $corpo, $parametri[0]),
                'project.progetti.nomine.elimina' => $this->eliminaNomina($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.risorse.elenca' => $this->elencaRisorse($richiesta, $parametri[0]),
                'project.progetti.risorse.crea' => $this->creaRisorsa($richiesta, $corpo, $parametri[0]),
                'project.progetti.risorse.modifica' => $this->modificaRisorsa($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.risorse.elimina' => $this->eliminaRisorsa($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.elenca' => $this->elencaRighe($richiesta, $parametri[0]),
                'project.progetti.righe.crea' => $this->creaRiga($richiesta, $corpo, $parametri[0]),
                'project.progetti.righe.mostra' => $this->mostraRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.modifica' => $this->modificaRiga($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.elimina' => $this->eliminaRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.spostamento.crea' => $this->spostaRiga($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.allegati.elenca' => $this->elencaAllegatiDiRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.allegati.crea' => $this->creaAllegatoDiRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.allegati.contenuto.mostra' => $this->contenutoAllegatoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.allegati.elimina' => $this->eliminaAllegatoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.promemoria.elenca' => $this->elencaPromemoriaDiRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.promemoria.crea' => $this->creaPromemoriaDiRiga($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.promemoria.elimina' => $this->eliminaPromemoriaDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.commenti.elenca' => $this->elencaCommentiDiRiga($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.commenti.crea' => $this->creaCommentoDiRiga($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.commenti.modifica' => $this->modificaCommentoDiRiga($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.commenti.elimina' => $this->eliminaCommentoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.crm.elenca' => $this->elencaRigheCrm($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.crm.crea' => $this->creaRigaCrm($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.crm.elimina' => $this->eliminaRigaCrm($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.registrazioni.elenca' => $this->elencaRegistrazioni($richiesta, $parametri[0]),
                'project.progetti.lavoro.elenca' => $this->elencaLavoro($richiesta, $parametri[0]),
                'project.progetti.righe.registrazioni.crea' => $this->creaRegistrazione($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.registrazioni.elimina' => $this->eliminaRegistrazione($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.consuntivi.elenca' => $this->elencaConsuntivi($richiesta, $parametri[0]),
                'project.progetti.righe.voci.elenca' => $this->elencaVociDiConsuntivo($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.righe.consuntivi.crea' => $this->creaConsuntivi($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.assegnazioni.crea' => $this->creaAssegnazione($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.righe.assegnazioni.modifica' => $this->modificaAssegnazione($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.righe.assegnazioni.elimina' => $this->eliminaAssegnazione($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.costi.mostra' => $this->mostraCostiDiProject($richiesta, $parametri[0]),
                'project.progetti.domini.mostra' => $this->mostraDominiDiProject($richiesta, $parametri[0]),
                'project.progetti.tolleranze.mostra' => $this->mostraTolleranzeDiProject($richiesta, $parametri[0]),
                'project.progetti.indici.mostra' => $this->mostraIndiciDiProject($richiesta, $parametri[0]),
                'project.progetti.indici.modifica' => $this->modificaIndiciDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.documenti.elenca' => $this->elencaDocumentiDiProject($richiesta, $parametri[0]),
                'project.progetti.documenti.crea' => $this->creaDocumentoDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.documenti.mostra' => $this->mostraDocumentoDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.documenti.modifica' => $this->modificaDocumentoDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.documenti.elimina' => $this->eliminaDocumentoDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.documenti.parti.crea' => $this->creaParteDiDocumento($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.documenti.parti.modifica' => $this->modificaParteDiDocumento($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.documenti.parti.elimina' => $this->eliminaParteDiDocumento($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.documenti.ripristino.crea' => $this->ripristinaDocumentoDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.documenti.versioni.elenca' => $this->elencaVersioniDiDocumento($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.documenti.versioni.crea' => $this->creaVersioneDiDocumento($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.documenti.versioni.mostra' => $this->mostraVersioneDiDocumento($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.documenti.bozza.crea' => $this->creaBozzaDiDocumento($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.documenti.parti.file.crea' => $this->creaFileDiParte($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.documenti.parti.file.mostra' => $this->mostraFileDiParte($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.rapporti.elenca' => $this->elencaRapportiDiProject($richiesta, $parametri[0]),
                'project.progetti.rapporti.crea' => $this->creaRapportoDiProject($richiesta, $corpo, $parametri[0]),
                'project.progetti.rapporti.modifica' => $this->modificaRapportoDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.carico.mostra' => $this->mostraCaricoDiProject($richiesta, $parametri[0]),
                'project.progetti.carico.celle.elenca' => $this->elencaCelleDelCarico($richiesta, $parametri[0]),
                'project.progetti.carico.accettazioni.crea' => $this->accettaIlSovraccarico($richiesta, $corpo, $parametri[0]),
                'project.progetti.scritture.annullamento.crea' => $this->annullaScritturaDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.metodo.mostra' => $this->mostraMetodo($richiesta, $parametri[0]),
                'project.progetti.metodo.modifica' => $this->modificaMetodo($richiesta, $corpo, $parametri[0]),
                'project.progetti.benefici.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'benefici'),
                'project.progetti.benefici.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'benefici'),
                'project.progetti.benefici.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'benefici'),
                'project.progetti.benefici.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'benefici'),
                'project.progetti.comunicazioni.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'comunicazioni'),
                'project.progetti.comunicazioni.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'comunicazioni'),
                'project.progetti.comunicazioni.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'comunicazioni'),
                'project.progetti.comunicazioni.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'comunicazioni'),
                'project.progetti.cambiamenti-organizzativi.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'cambiamenti-organizzativi'),
                'project.progetti.cambiamenti-organizzativi.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'cambiamenti-organizzativi'),
                'project.progetti.cambiamenti-organizzativi.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'cambiamenti-organizzativi'),
                'project.progetti.cambiamenti-organizzativi.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'cambiamenti-organizzativi'),
                'project.progetti.informazioni.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'informazioni'),
                'project.progetti.informazioni.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'informazioni'),
                'project.progetti.informazioni.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'informazioni'),
                'project.progetti.informazioni.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'informazioni'),
                'project.progetti.approvvigionamenti.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'approvvigionamenti'),
                'project.progetti.approvvigionamenti.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'approvvigionamenti'),
                'project.progetti.approvvigionamenti.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'approvvigionamenti'),
                'project.progetti.approvvigionamenti.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'approvvigionamenti'),
                'project.progetti.conformita.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'conformita'),
                'project.progetti.conformita.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'conformita'),
                'project.progetti.conformita.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'conformita'),
                'project.progetti.conformita.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'conformita'),
                'project.progetti.escalation.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'escalation'),
                'project.progetti.escalation.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'escalation'),
                'project.progetti.escalation.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'escalation'),
                'project.progetti.escalation.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'escalation'),
                'project.progetti.ambiente.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'ambiente'),
                'project.progetti.ambiente.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'ambiente'),
                'project.progetti.ambiente.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'ambiente'),
                'project.progetti.ambiente.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'ambiente'),
                'project.progetti.impedimenti.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'impedimenti'),
                'project.progetti.impedimenti.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'impedimenti'),
                'project.progetti.impedimenti.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'impedimenti'),
                'project.progetti.impedimenti.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'impedimenti'),
                'project.progetti.artefatti.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'artefatti'),
                'project.progetti.artefatti.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'artefatti'),
                'project.progetti.artefatti.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'artefatti'),
                'project.progetti.artefatti.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'artefatti'),
                'project.progetti.piani.elenca' => $this->elencaTabellaDelMetodo($richiesta, $parametri[0], 'piani'),
                'project.progetti.piani.crea' => $this->creaRigaDelMetodo($richiesta, $corpo, $parametri[0], 'piani'),
                'project.progetti.piani.modifica' => $this->modificaRigaDelMetodo($richiesta, $corpo, $parametri[0], $parametri[1], 'piani'),
                'project.progetti.piani.elimina' => $this->eliminaRigaDelMetodo($richiesta, $parametri[0], $parametri[1], 'piani'),
                'project.progetti.prodotti.elenca' => $this->elencaProdotti($richiesta, $parametri[0]),
                'project.progetti.prodotti.crea' => $this->creaProdotto($richiesta, $corpo, $parametri[0]),
                'project.progetti.prodotti.modifica' => $this->modificaProdotto($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.prodotti.elimina' => $this->eliminaProdotto($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.stakeholder.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'stakeholder'),
                'project.progetti.stakeholder.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'stakeholder'),
                'project.progetti.stakeholder.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'stakeholder'),
                'project.progetti.stakeholder.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'stakeholder'),
                'project.progetti.rischi.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'rischi'),
                'project.progetti.rischi.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'rischi'),
                'project.progetti.rischi.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'rischi'),
                'project.progetti.rischi.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'rischi'),
                'project.progetti.registri.conteggi.mostra' => $this->conteggiDeiRegistri($richiesta, $parametri[0]),
                'project.progetti.questioni.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'questioni'),
                'project.progetti.questioni.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'questioni'),
                'project.progetti.questioni.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'questioni'),
                'project.progetti.questioni.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'questioni'),
                'project.progetti.decisioni.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'decisioni'),
                'project.progetti.decisioni.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'decisioni'),
                'project.progetti.decisioni.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'decisioni'),
                'project.progetti.decisioni.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'decisioni'),
                'project.progetti.lezioni.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'lezioni'),
                'project.progetti.lezioni.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'lezioni'),
                'project.progetti.lezioni.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'lezioni'),
                'project.progetti.lezioni.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'lezioni'),
                'project.progetti.qualita.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'qualita'),
                'project.progetti.qualita.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'qualita'),
                'project.progetti.qualita.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'qualita'),
                'project.progetti.qualita.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'qualita'),
                'project.progetti.diario.elenca' => $this->elencaRegistro($richiesta, $parametri[0], 'diario'),
                'project.progetti.diario.crea' => $this->creaVoceDiRegistro($richiesta, $corpo, $parametri[0], 'diario'),
                'project.progetti.diario.modifica' => $this->modificaVoceDiRegistro($richiesta, $corpo, $parametri[0], $parametri[1], 'diario'),
                'project.progetti.diario.elimina' => $this->eliminaVoceDiRegistro($richiesta, $parametri[0], $parametri[1], 'diario'),
                'project.progetti.calendario.mostra' => $this->mostraCalendarioDiProject($richiesta, $parametri[0]),
                'project.progetti.raci.elenca' => $this->elencaRaci($richiesta, $parametri[0]),
                'project.progetti.raci.modifica' => $this->modificaRaci($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.ruoli.elenca' => $this->elencaRuoliDelMetodo($richiesta, $parametri[0]),
                'project.progetti.scrum.mostra' => $this->mostraScrum($richiesta, $parametri[0]),
                'project.progetti.scrum.modifica' => $this->modificaScrum($richiesta, $corpo, $parametri[0]),
                'project.progetti.dod.elenca' => $this->elencaDod($richiesta, $parametri[0]),
                'project.progetti.dod.crea' => $this->creaCriterio($richiesta, $corpo, $parametri[0]),
                'project.progetti.dod.modifica' => $this->modificaCriterio($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.dod.elimina' => $this->eliminaCriterio($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.elenca' => $this->elencaVoci($richiesta, $parametri[0]),
                'project.progetti.sprint.elenca' => $this->elencaSprintDiScrum($richiesta, $parametri[0]),
                'project.progetti.sprint.crea' => $this->creaSprintDiScrum($richiesta, $corpo, $parametri[0]),
                'project.progetti.sprint.mostra' => $this->mostraSprintDiScrum($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.sprint.andamento.mostra' => $this->mostraAndamentoDiScrum($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.sprint.giorno.mostra' => $this->mostraGiornoDiScrum($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.sprint.revisione.mostra' => $this->mostraRevisioneDiScrum($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.sprint.revisione.modifica' => $this->modificaRevisioneDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.revisione.rientri.crea' => $this->rientraDallaRevisioneDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.retrospettiva.mostra' => $this->mostraRetrospettivaDiScrum($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.sprint.retrospettiva.crea' => $this->creaRetrospettivaDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.retrospettiva.schede.crea' => $this->creaSchedaDiRetrospettiva($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.retrospettiva.schede.modifica' => $this->modificaSchedaDiRetrospettiva($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.sprint.retrospettiva.schede.elimina' => $this->eliminaSchedaDiRetrospettiva($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.sprint.retrospettiva.schede.voti.crea' => $this->votaSchedaDiRetrospettiva($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.sprint.retrospettiva.schede.voti.elimina' => $this->togliVotoDiRetrospettiva($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.sprint.retrospettiva.azioni.crea' => $this->creaAzioniDiRetrospettiva($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.stime.elenca' => $this->elencaStime($richiesta, $parametri[0]),
                'project.progetti.voci.stima.mostra' => $this->mostraStima($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.crea' => $this->creaStima($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.elimina' => $this->eliminaStima($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.voto.modifica' => $this->modificaVotoDiStima($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.voto.elimina' => $this->eliminaVotoDiStima($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.scoperta.crea' => $this->scopriStima($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.giri.crea' => $this->nuovoGiroDiStima($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.stima.fissazione.crea' => $this->fissaStima($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.previsione.mostra' => $this->mostraPrevisioneDiScrum($richiesta, $parametri[0]),
                'project.progetti.rilasci.elenca' => $this->elencaRilasciDiScrum($richiesta, $parametri[0]),
                'project.progetti.rilasci.crea' => $this->creaRilascioDiScrum($richiesta, $corpo, $parametri[0]),
                'project.progetti.rilasci.modifica' => $this->modificaRilascioDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.rilasci.uscita.crea' => $this->uscitaDelRilascioDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.modifica' => $this->modificaSprintDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.disponibilita.modifica' => $this->modificaDisponibilitaDelloSprintDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.avvio.crea' => $this->avviaSprintDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.chiusura.crea' => $this->chiudiSprintDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.sprint.annullamento.crea' => $this->annullaSprintDiScrum($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.crea' => $this->creaVoce($richiesta, $corpo, $parametri[0]),
                'project.progetti.voci.ricerca.crea' => $this->cercaVoci($richiesta, $corpo, $parametri[0]),
                'project.progetti.voci.spostamenti.crea' => $this->spostaVoci($richiesta, $corpo, $parametri[0]),
                'project.progetti.voci.modifiche.crea' => $this->modificaVociScelte($richiesta, $corpo, $parametri[0]),
                'project.progetti.voci.eliminazioni.crea' => $this->eliminaVociScelte($richiesta, $corpo, $parametri[0]),
                'project.progetti.voci.mostra' => $this->mostraVoce($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.modifica' => $this->modificaVoce($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.elimina' => $this->eliminaVoce($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.voci.divisione.crea' => $this->dividiVoce($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.criteri.crea' => $this->creaCriterioDellaVoce($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.voci.criteri.modifica' => $this->modificaCriterioDellaVoce($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.voci.criteri.elimina' => $this->eliminaCriterioDellaVoce($richiesta, $parametri[0], $parametri[1], $parametri[2]),
                'project.progetti.voci.allegati.elenca' => $this->elencaAllegatiDiRiga($richiesta, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.allegati.crea' => $this->creaAllegatoDiRiga($richiesta, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.allegati.contenuto.mostra' => $this->contenutoAllegatoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2], 'voci'),
                'project.progetti.voci.allegati.elimina' => $this->eliminaAllegatoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2], 'voci'),
                'project.progetti.voci.commenti.elenca' => $this->elencaCommentiDiRiga($richiesta, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.commenti.crea' => $this->creaCommentoDiRiga($richiesta, $corpo, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.commenti.modifica' => $this->modificaCommentoDiRiga($richiesta, $corpo, $parametri[0], $parametri[1], $parametri[2], 'voci'),
                'project.progetti.voci.commenti.elimina' => $this->eliminaCommentoDiRiga($richiesta, $parametri[0], $parametri[1], $parametri[2], 'voci'),
                'project.progetti.voci.crm.elenca' => $this->elencaRigheCrm($richiesta, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.crm.crea' => $this->creaRigaCrm($richiesta, $corpo, $parametri[0], $parametri[1], 'voci'),
                'project.progetti.voci.crm.elimina' => $this->eliminaRigaCrm($richiesta, $parametri[0], $parametri[1], $parametri[2], 'voci'),
                'project.progetti.cronologia.elenca' => $this->elencaCronologiaDiProject($richiesta, $parametri[0]),
                'project.progetti.gate.elenca' => $this->elencaGateDiProject($richiesta, $parametri[0]),
                'project.progetti.piani-iniziali.elenca' => $this->elencaPianiInizialiDiProject($richiesta, $parametri[0]),
                'project.progetti.piani-iniziali.mostra' => $this->mostraPianoInizialeDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.gate.mostra' => $this->mostraGateDiProject($richiesta, $parametri[0], $parametri[1]),
                'project.progetti.gate.approvazione.crea' => $this->chiediApprovazioneDiGate($richiesta, $corpo, $parametri[0], $parametri[1]),
                'project.progetti.gate.decisioni.crea' => $this->decidiGateDiProject($richiesta, $corpo, $parametri[0], $parametri[1]),
                'board.funzioni.elenca' => $this->elencaFunzioniBoard($richiesta),
                'board.funzioni.modifica' => $this->modificaFunzioneBoard($richiesta, $corpo, $parametri[0]),
                'board.board.elenca' => $this->elencaBoard($richiesta),
                'board.schede.elenca' => $this->elencaSchede($richiesta),
                'board.schede.mostra' => $this->mostraScheda($richiesta, $parametri[0]),
                'board.schede.spostamento.crea' => $this->spostaScheda($richiesta, $corpo, $parametri[0]),
                'board.schede.trasferimento.crea' => $this->trasferisciScheda($richiesta, $corpo, $parametri[0], true),
                'board.schede.trasferimento.anteprima.crea' => $this->trasferisciScheda($richiesta, $corpo, $parametri[0], false),
                'board.schede.completamento.crea' => $this->completaScheda($richiesta, $parametri[0], true),
                'board.schede.completamento.elimina' => $this->completaScheda($richiesta, $parametri[0], false),
                'board.schede.collegamenti.elenca' => $this->elencaCollegamenti($richiesta, $parametri[0]),
                'board.schede.collegamenti.crea' => $this->creaCollegamento($richiesta, $corpo, $parametri[0]),
                'board.schede.collegamenti.elimina' => $this->eliminaCollegamento($richiesta, $parametri[0], $parametri[1]),
                'board.schede.figlie.elenca' => $this->elencaFigliePerScheda($richiesta, $parametri[0]),
                'board.board.ruoli.elenca' => $this->elencaRuoliBoard($richiesta, $parametri[0]),
                'board.board.ruoli.modifica' => $this->modificaRuoliBoard($richiesta, $corpo, $parametri[0]),
                'board.schede.crm.elenca' => $this->elencaSchedeCrm($richiesta, $parametri[0]),
                'board.schede.crm.crea' => $this->creaSchedaCrm($richiesta, $corpo, $parametri[0]),
                'board.schede.crm.elimina' => $this->eliminaSchedaCrm($richiesta, $parametri[0], $parametri[1]),
                'board.schede.gate.richiesta.crea' => $this->richiediGate($richiesta, $parametri[0]),
                'board.schede.gate.annullamento.crea' => $this->annullaGate($richiesta, $parametri[0]),
                'board.schede.gate.decisione.crea' => $this->decidiGate($richiesta, $corpo, $parametri[0]),
                'board.sprint.elenca' => $this->elencaSprint($richiesta),
                'board.sprint.crea' => $this->creaSprint($richiesta, $corpo),
                'board.sprint.mostra' => $this->mostraSprint($richiesta, $parametri[0]),
                'board.sprint.modifica' => $this->modificaSprint($richiesta, $corpo, $parametri[0]),
                'board.sprint.avvio.crea' => $this->avviaSprint($richiesta, $parametri[0]),
                'board.sprint.chiusura.crea' => $this->chiudiSprint($richiesta, $corpo, $parametri[0]),
                'board.sprint.schede-non-completate.elenca' => $this->elencaNonCompletate($richiesta, $parametri[0]),
                'board.sprint.andamento.mostra' => $this->mostraAndamentoSprint($richiesta, $parametri[0]),
                'board.sprint.retrospettiva.crea' => $this->creaRetrospettiva($richiesta, $corpo, $parametri[0]),
                'board.schede.voti.elenca' => $this->elencaVoti($richiesta, $parametri[0]),
                'board.schede.voti.crea' => $this->votaScheda($richiesta, $corpo, $parametri[0]),
                'board.schede.voti.elimina' => $this->togliVoto($richiesta, $parametri[0]),
                'board.board.pianificazione.crea' => $this->pianificaBoard($richiesta, $corpo, $parametri[0]),
                'board.board.flusso.mostra' => $this->mostraFlusso($richiesta, $parametri[0]),
                'board.todo.liste.elenca' => $this->elencaListeTodo($richiesta),
                'board.todo.liste.crea' => $this->creaListaTodo($richiesta, $corpo),
                'board.todo.liste.modifica' => $this->modificaListaTodo($richiesta, $corpo, $parametri[0]),
                'board.todo.elementi.elenca' => $this->elencaElementiTodo($richiesta),
                'board.todo.elementi.crea' => $this->creaElementoTodo($richiesta, $corpo),
                'board.todo.elementi.mostra' => $this->mostraElementoTodo($richiesta, $parametri[0]),
                'board.todo.elementi.modifica' => $this->modificaElementoTodo($richiesta, $corpo, $parametri[0]),
                'board.todo.elementi.elimina' => $this->eliminaElementoTodo($richiesta, $parametri[0]),
                'board.todo.elementi.archiviazione.crea' => $this->archiviazioneCreaTodo($richiesta, $parametri[0]),
                'board.todo.elementi.archiviazione.elimina' => $this->archiviazioneEliminaTodo($richiesta, $parametri[0]),
                'board.todo.elementi.completamento.crea' => $this->completamentoCreaTodo($richiesta, $parametri[0]),
                'board.todo.elementi.completamento.elimina' => $this->completamentoEliminaTodo($richiesta, $parametri[0]),
                'board.todo.elementi.crm.elenca' => $this->elencaTodoCrm($richiesta, $parametri[0]),
                'board.todo.elementi.crm.crea' => $this->creaTodoCrm($richiesta, $corpo, $parametri[0]),
                'board.todo.elementi.crm.elimina' => $this->eliminaTodoCrm($richiesta, $parametri[0], $parametri[1]),
                'board.todo.elementi.promemoria.elenca' => $this->elencaPromemoriaTodo($richiesta, $parametri[0]),
                'board.todo.elementi.promemoria.crea' => $this->creaPromemoriaTodo($richiesta, $corpo, $parametri[0]),
                'board.todo.elementi.promemoria.elimina' => $this->eliminaPromemoriaTodo($richiesta, $parametri[0], $parametri[1]),
                'board.todo.riepilogo.mostra' => $this->riepilogoTodo($richiesta),
                'board.todo.tag.elenca' => $this->tagTodo($richiesta),
                'viste.elenca' => $this->elencaVisteDeiModuli($richiesta),
                'viste.crea' => $this->creaVistaDelModulo($richiesta, $corpo),
                'viste.modifica' => $this->modificaVistaDelModulo($richiesta, $corpo, $parametri[0]),
                'viste.elimina' => $this->eliminaVistaDelModulo($richiesta, $parametri[0]),
                'board.board.viste.elenca' => $this->elencaViste($richiesta, $parametri[0]),
                'board.board.viste.crea' => $this->creaVista($richiesta, $corpo, $parametri[0]),
                'board.board.viste.modifica' => $this->modificaVista($richiesta, $corpo, $parametri[0], $parametri[1]),
                'board.board.viste.elimina' => $this->eliminaVista($richiesta, $parametri[0], $parametri[1]),
                'app.elenca' => $this->elencaApp($richiesta),
                'app.modifica' => $this->modificaApp($richiesta, $corpo, $parametri[0]),
                'assistenti.attivazioni.elenca' => $this->elencaAttivazioniDegliAssistenti($richiesta),
                'assistenti.attivazioni.modifica' => $this->modificaAttivazioneDiUnAssistente($richiesta, $corpo, $parametri[0]),
                'assistenti.riepiloghi.elenca' => $this->elencaRiepiloghi($richiesta),
                'assistenti.riepiloghi.crea' => $this->creaRiepilogo($richiesta, $corpo),
                'assistenti.riepiloghi.mostra' => $this->mostraRiepilogo($richiesta, $parametri[0]),
                'assistenti.riepiloghi.voci.crea' => $this->aggiungiAlRiepilogo($richiesta, $corpo, $parametri[0]),
                'gettoni.crea' => $this->creaGettone($richiesta, $corpo),
                'ingressi.crea' => $this->creaIngresso($richiesta, $corpo),
                'ingressi.clienti.crea' => $this->creaIngressoCliente($richiesta, $corpo),
                'ingressi.staff.crea' => $this->creaIngressoStaff($richiesta, $corpo),
                'ingressi.scambio.crea' => $this->scambiaIngresso($corpo),
                'inviti.accettazione.crea' => $this->accettaInvito($richiesta, $corpo),
                'link.accettazione.crea' => $this->accettaLink($richiesta, $corpo),
                'link.verifica.crea' => $this->verificaLink($corpo),
                'inviti.verifica.crea' => $this->verificaInvito($corpo),
                'preventivi.pubblici.lettura.crea' => $this->leggiPreventivoPubblico($corpo),
                'preventivi.pubblici.accettazione.crea' => $this->accettaPreventivoPubblico($corpo),
                'preventivi.pubblici.richieste.crea' => $this->chiediModificaPreventivoPubblico($corpo),
                'documenti.pubblici.lettura.crea' => $this->leggiDocumentoPubblicoCrm($corpo),
                'documenti.pubblici.firma.crea' => $this->firmaDocumentoPubblicoCrm($corpo, self::header($richiesta, 'Zr-Ip') ?? '127.0.0.1'),
                'legale.documenti.elenca' => $this->elencaDocumentiLegali($richiesta),
                'legale.accettazioni.elenca' => $this->elencaAccettazioniLegali($richiesta),
                'legale.accettazioni.crea' => $this->accettaDocumentoLegale($richiesta, $corpo),
                'moduli.interesse.elenca' => $this->elencaModuliInteresse($richiesta),
                'moduli.interesse.crea' => $this->chiediAvvisoModulo($richiesta, $parametri[0]),
                'moduli.interesse.elimina' => $this->togliAvvisoModulo($richiesta, $parametri[0]),
                'flow.conti.elenca' => $this->elencaContiFlow($richiesta),
                'flow.conti.crea' => $this->creaContoFlow($richiesta, $corpo),
                'flow.conti.esportazione.crea' => $this->esportaContiFlow($richiesta, $corpo),
                'flow.conti.mostra' => $this->mostraContoFlow($richiesta, $parametri[0]),
                'flow.conti.modifica' => $this->modificaContoFlow($richiesta, $corpo, $parametri[0]),
                'flow.conti.elimina' => $this->eliminaContoFlow($richiesta, $parametri[0]),
                'flow.conti.archiviazione.crea' => $this->archiviazioneContoFlow($richiesta, $parametri[0], true),
                'flow.conti.archiviazione.elimina' => $this->archiviazioneContoFlow($richiesta, $parametri[0], false),
                'flow.conti.importazioni.elenca' => $this->elencaImportazioniFlow($richiesta, $parametri[0]),
                'flow.conti.importazioni.crea' => $this->creaImportazioneFlow($richiesta, $corpo, $parametri[0]),
                'flow.conti.importazioni.annullamento.crea' => $this->annullaImportazioneFlow($richiesta, $corpo, $parametri[0], $parametri[1]),
                'flow.categorie.elenca' => $this->elencaCategorieFlow($richiesta),
                'flow.movimenti.elenca' => $this->elencaMovimentiFlow($richiesta),
                'flow.movimenti.totali.mostra' => $this->totaliMovimentiFlow($richiesta),
                'flow.movimenti.crea' => $this->creaMovimentoFlow($richiesta, $corpo),
                'flow.movimenti.ricerca.crea' => $this->cercaMovimentiFlow($richiesta, $corpo),
                'flow.movimenti.mostra' => $this->mostraMovimentoFlow($richiesta, $parametri[0]),
                'flow.movimenti.modifica' => $this->modificaMovimentoFlow($richiesta, $corpo, $parametri[0]),
                'flow.movimenti.elimina' => $this->eliminaMovimentoFlow($richiesta, $parametri[0]),
                'flow.business.versions.elenca' => $this->elencaVersioniBusinessFlow($richiesta),
                'flow.business.versions.crea' => $this->creaVersioneBusinessFlow($richiesta, $corpo),
                'flow.business.versions.mostra' => $this->mostraVersioneBusinessFlow($richiesta, $parametri[0]),
                'flow.regole.elenca' => $this->elencaRegoleFlow($richiesta),
                'flow.regole.crea' => $this->creaRegolaFlow($richiesta, $corpo),
                'flow.regole.elimina' => $this->eliminaRegolaFlow($richiesta, $parametri[0]),
                'flow.regole.applicazioni.crea' => $this->applicaRegolaFlow($richiesta, $corpo, $parametri[0]),
                'flow.cancellazioni.crea' => $this->creaCancellazioneFlow($richiesta, $corpo),
                'io.finanze.conservati.elenca' => $this->elencaFinanzeConservateFlow($richiesta),
                'io.finanze.cancellazione.crea' => $this->creaCancellazioneDelWorkspaceFlow($richiesta, $corpo, $parametri[0]),
                'flow.fisse.elenca' => $this->elencaFisseFlow($richiesta),
                'flow.fisse.crea' => $this->creaFissaFlow($richiesta, $corpo),
                'flow.fisse.elimina' => $this->eliminaFissaFlow($richiesta, $parametri[0]),
                'flow.collegamenti.elenca' => $this->elencaCollegamentiFlow($richiesta),
                'flow.collegamenti.crea' => $this->creaCollegamentoFlow($richiesta, $corpo),
                'flow.collegamenti.sincronizzazioni.crea' => $this->creaSincronizzazioneFlow($richiesta, $corpo, $parametri[0]),
                'flow.collegamenti.rinnovo.crea' => $this->creaRinnovoFlow($richiesta, $corpo, $parametri[0]),
                'flow.collegamenti.elimina' => $this->eliminaCollegamentoFlow($richiesta, $parametri[0]),
                'flow.ricorrenti.elenca' => $this->elencaRicorrentiFlow($richiesta),
                'flow.ricorrenti.mostra' => $this->mostraRicorrenteFlow($richiesta, $parametri[0]),
                'flow.ricorrenti.modifica' => $this->modificaRicorrenteFlow($richiesta, $corpo, $parametri[0]),
                'flow.avvisi.elenca' => $this->elencaAvvisiFlow($richiesta),
                'flow.avvisi.mostra' => $this->mostraAvvisoFlow($richiesta, $parametri[0]),
                'flow.avvisi.modifica' => $this->modificaAvvisoFlow($richiesta, $corpo, $parametri[0]),
                'flow.bilancio.mostra' => $this->mostraBilancioFlow($richiesta),
                'flow.riepiloghi.mostra' => $this->mostraRiepilogoFlow($richiesta, $parametri[0]),
                'flow.riepiloghi.esportazione.mostra' => $this->esportaRiepilogoFlow($richiesta, $parametri[0]),
                'flow.previsioni.mostra' => $this->mostraPrevisioneFlow($richiesta, $parametri[0]),
                'flow.membri.uscita.mostra' => $this->mostraUscitaFlow($richiesta, $parametri[0]),
                'flow.futuro.mostra' => $this->mostraFuturoFlow($richiesta),
                'flow.futuro.calendario.elenca' => $this->elencaCalendarioFuturoFlow($richiesta),
                'flow.bilancio.entrate.modifica' => $this->correggiEntrateFlow($richiesta, $corpo),
                'aiboard.projects.elenca' => $this->elencaProgettiAiBoard($richiesta),
                'aiboard.projects.crea' => $this->creaProgettoAiBoard($richiesta, $corpo),
                'aiboard.projects.mostra' => $this->mostraProgettoAiBoard($richiesta, $parametri[0]),
                'aiboard.projects.modifica' => $this->modificaProgettoAiBoard($richiesta, $corpo, $parametri[0]),
                'aiboard.projects.archive.crea' => $this->archiviaProgettoAiBoard($richiesta, $parametri[0], true),
                'aiboard.projects.archive.elimina' => $this->archiviaProgettoAiBoard($richiesta, $parametri[0], false),
                'aiboard.teams.modifica' => $this->modificaTeamAiBoard($richiesta, $corpo, $parametri[0]),
                'aiboard.teams.archive.crea' => $this->archiviaTeamAiBoard($richiesta, $parametri[0]),
                'aiboard.teams.archive.elimina' => $this->ripristinaTeamAiBoard($richiesta, $parametri[0]),
                'aiboard.teams.phases.crea' => $this->creaFaseAiBoard($richiesta, $corpo, $parametri[0]),
                'aiboard.phases.modifica' => $this->modificaFaseAiBoard($richiesta, $corpo, $parametri[0]),
                'aiboard.phases.archive.crea' => $this->archiviaFaseAiBoard($richiesta, $parametri[0]),
                'aiboard.proposals.elenca' => $this->elencaProposteAiBoard($richiesta),
                'aiboard.proposals.crea' => $this->creaPropostaAiBoard($richiesta),
                'aiboard.proposals.mostra' => $this->mostraPropostaAiBoard($richiesta, $parametri[0]),
                'aiboard.proposals.modifica' => $this->modificaPropostaAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.proposals.approval.crea' => $this->approvaPropostaAiBoard($richiesta, $parametri[0]),
                'aiboard.proposals.rejection.crea' => $this->scartaPropostaAiBoard($richiesta, $parametri[0]),
                'aiboard.proposals.reopening.crea' => $this->riapriPropostaAiBoard($richiesta, $parametri[0]),
                'aiboard.proposals.cancellation.crea' => $this->annullaPropostaAiBoard($richiesta, $parametri[0]),
                'aiboard.rules.elenca' => $this->elencaRegoleAiBoard($richiesta),
                'aiboard.rules.crea' => $this->creaRegolaAiBoard($richiesta, $corpo),
                'aiboard.rules.mostra' => $this->mostraRegolaAiBoard($richiesta, $parametri[0]),
                'aiboard.rules.elimina' => $this->eliminaRegolaAiBoard($richiesta, $parametri[0]),
                'aiboard.rules.versions.elenca' => $this->elencaVersioniRegolaAiBoard($richiesta, $parametri[0]),
                'aiboard.rules.versions.crea' => $this->creaVersioneRegolaAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.rules.versions.decision.crea' => $this->decidiVersioneRegolaAiBoard($richiesta, $parametri[0], $parametri[1], $corpo),
                'aiboard.teams.elenca' => $this->elencaTeamAiBoard($richiesta),
                'aiboard.teams.mostra' => $this->mostraTeamAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.rejections.elenca' => $this->elencaRifiutiAgenteAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.elenca' => $this->elencaAgentiAiBoard($richiesta),
                'aiboard.agents.crea' => $this->creaAgenteAiBoard($richiesta, $corpo),
                'aiboard.agents.mostra' => $this->mostraAgenteAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.modifica' => $this->modificaAgenteAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.agents.elimina' => $this->eliminaAgenteAiBoard($richiesta, $parametri[0]),
                'chiavi.elenca' => $this->elencaChiaviDiServizio($richiesta),
                'chiavi.crea' => $this->creaChiaveDiServizio($richiesta, $corpo),
                'chiavi.elimina' => $this->revocaChiaveDiServizio($richiesta, $parametri[0]),
                'chiavi.rotazione.crea' => $this->ruotaChiaveDiServizio($richiesta, $parametri[0], $corpo),
                'aiboard.agents.keys.elenca' => $this->elencaChiaviAgenteAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.keys.crea' => $this->creaChiaveAgenteAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.agents.keys.rotation.crea' => $this->ruotaChiaveAgenteAiBoard($richiesta, $parametri[0], $parametri[1], $corpo),
                'aiboard.agents.keys.elimina' => $this->revocaChiaveAgenteAiBoard($richiesta, $parametri[0], $parametri[1]),
                'aiboard.agents.teams.elenca' => $this->elencaTeamAgenteAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.teams.crea' => $this->creaTeamAgenteAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.agents.teams.elimina' => $this->eliminaTeamAgenteAiBoard($richiesta, $parametri[0], $parametri[1]),
                'aiboard.agents.accesses.elenca' => $this->elencaAccessiAgenteAiBoard($richiesta, $parametri[0]),
                'aiboard.agents.accesses.crea' => $this->creaAccessoAgenteAiBoard($richiesta, $parametri[0], $corpo),
                'aiboard.agents.accesses.modifica' => $this->modificaAccessoAgenteAiBoard($richiesta, $parametri[0], $parametri[1], $corpo),
                'aiboard.agents.accesses.elimina' => $this->eliminaAccessoAgenteAiBoard($richiesta, $parametri[0], $parametri[1]),
                'io.fornitori.elenca' => $this->elencaFornitori($richiesta),
                'io.fornitori.nascosti.elenca' => $this->elencaFornitoriNascosti($richiesta),
                'io.fornitori.nascosti.crea' => $this->nascondiFornitore($richiesta, $corpo),
                'io.fornitori.nascosti.elimina' => $this->rimettiFornitore($richiesta, $parametri[0]),
                'io.foto.modifica' => $this->caricaFoto($richiesta),
                'io.foto.elimina' => $this->togliFoto($richiesta),
                'io.foto.file.mostra' => $this->leggiFoto($richiesta),
                'io.mostra' => $this->mostraIo($richiesta),
                'io.notifiche.elenca' => $this->elencaNotifiche($richiesta),
                'io.notifiche.preferenze.mostra' => $this->mostraPreferenzeDiNotifica($richiesta),
                'io.notifiche.preferenze.modifica' => $this->modificaPreferenzeDiNotifica($richiesta, $corpo),
                'contatti.crea' => $this->mandaUnMessaggioDeiContatti($corpo),
                'privacy.cancellazioni.crea' => $this->chiediLaCancellazione($corpo),
                'privacy.cancellazioni.mostra' => $this->mostraLaCancellazione($parametri[0]),
                'privacy.cancellazioni.conferma.crea' => $this->confermaLaCancellazione($corpo, $parametri[0]),
                'notifiche.disiscrizione.crea' => $this->disiscrivitiDallEmail($corpo),
                'notifiche.disiscrizione.verifica.crea' => $this->verificaLaDisiscrizione($corpo),
                'io.notifiche.letture.crea' => $this->segnaNotificheLette($richiesta, $corpo),
                'io.presenza.crea' => $this->battePresenza($richiesta, $corpo),
                'io.notifiche.lettura.modifica' => $this->segnaNotifica($richiesta, $corpo, $parametri[0]),
                'io.modifica' => $this->modificaIo($richiesta, $corpo),
                'io.elimina' => $this->eliminaPersona($richiesta),
                'io.password.modifica' => $this->modificaPassword($richiesta, $corpo),
                'io.email.codice.crea' => $this->creaCodice($corpo),
                'io.email.verifica.crea' => $this->verificaEmail($corpo),
                'aziende.mostra' => $this->mostraAzienda($richiesta, $parametri[0]),
                'aziende.modifica' => $this->modificaAzienda($richiesta, $corpo, $parametri[0]),
                'aziende.profilo.mostra' => $this->mostraProfiloAzienda($richiesta, $parametri[0]),
                'aziende.profilo.modifica' => $this->modificaProfiloAzienda($richiesta, $corpo, $parametri[0]),
                'aziende.workspace.elenca' => $this->elencaWorkspaceDellAzienda($richiesta, $parametri[0]),
                'aziende.logo.mostra' => $this->mostraLogoDellAzienda($richiesta, $parametri[0]),
                'aziende.logo.modifica' => $this->modificaLogoDellAzienda($richiesta, $parametri[0]),
                'aziende.logo.elimina' => $this->eliminaLogoDellAzienda($richiesta, $parametri[0]),
                'io.aziende.elenca' => $this->elencaAziende($richiesta),
                'io.aziende.uscita.crea' => $this->lasciaLAzienda($richiesta, $corpo, $parametri[0]),
                'eventi.elenca' => $this->elencaEventi($richiesta),
                'eventi.ultimo.mostra' => $this->mostraUltimoEvento($richiesta),
                'io.inviti.verifica.crea' => $this->verificaInvitoIo($richiesta, $corpo),
                'io.workspace.elenca' => $this->elencaWorkspace($richiesta),
                'io.workspace.crea' => $this->creaWorkspaceDellaPersona($richiesta, $corpo),
                'io.workspace.elimina' => $this->lasciaIlWorkspace($richiesta, $corpo, $parametri[0]),
                'io.workspace.eliminazione.elimina' => $this->ripristinaIlWorkspace($richiesta, $corpo, $parametri[0]),
                'lingue.elenca' => $this->elencaLingue($richiesta),
                'password.recupero.crea' => $this->creaRecupero($corpo),
                'password.reimpostazione.crea' => $this->reimposta($corpo),
                'utenti.crea' => $this->creaUtente($corpo),
                'workspace.modifica' => $this->modificaWorkspace($richiesta, $corpo),
                'workspace.elimina' => $this->programmaEliminazione($richiesta),
                'workspace.eliminazione.elimina' => $this->annullaEliminazione($richiesta),
                'workspace.contenuti.mostra' => $this->mostraContenuti($richiesta),
                'workspace.link.mostra' => $this->mostraLink($richiesta),
                'workspace.link.crea' => $this->creaLink($richiesta, $corpo),
                'workspace.link.elimina' => $this->eliminaLink($richiesta),
                'workspace.inviti.elenca' => $this->elencaInviti($richiesta),
                'workspace.inviti.crea' => $this->creaInvito($richiesta, $corpo),
                'workspace.inviti.elimina' => $this->eliminaInvito($richiesta, $parametri[0]),
                'workspace.inviti.reinvio.crea' => $this->reinviaInvito($richiesta, $corpo, $parametri[0]),
                'workspace.mostra' => $this->mostraWorkspace($richiesta),
                'workspace.primi-passi.mostra' => $this->mostraPrimiPassi($richiesta),
                'workspace.membri.elenca' => $this->elencaMembri($richiesta),
                'workspace.membri.foto.mostra' => $this->leggiFotoDelMembro($richiesta, $parametri[0]),
                'workspace.membri.modifica' => $this->modificaMembro($richiesta, $corpo, $parametri[0]),
                'workspace.membri.elimina' => $this->eliminaMembro($richiesta, $parametri[0]),
                'workspace.uscita.crea' => $this->esceDalWorkspace($richiesta, $corpo),
                'workspace.proprietario.modifica' => $this->passaLaProprieta($richiesta, $corpo),
                default => $this->eseguiCrm($operazione, $richiesta, $corpo, $parametri),
            };
            // Le intestazioni di una risposta riuscita (la Location di una creazione) sono il terzo elemento, se c'è.
            [$stato, $dati] = $esito;
            // Un file (l'esportazione CSV del CRM) è una stringa, con le sue intestazioni: non si codifica in JSON.
            $header = ($dati === null || is_string($dati) ? [] : ['Content-Type' => 'application/json']) + ($esito[2] ?? []);
        } catch (Problema $problema) {
            [$stato, $dati] = [$problema->stato(), $this->testi->problema($problema)];
            $header = ['Content-Type' => 'application/problem+json', ...$problema->header];
        }

        $header['Link'] = '<'.self::DOCUMENTAZIONE.$operazione.'>; rel="describedby"';

        return Http::response(is_string($dati) ? $dati : ($dati === null ? null : json_encode($dati, JSON_THROW_ON_ERROR)), $stato, $header);
    }

    /**
     * Il workspace del gettone col suo metodo dell'app `pm` (i middleware `workspace` e `app:pm` del backoffice): al gettone
     * dell'accesso 403 gettone_senza_workspace, con l'app spenta 403 app_non_attiva, prima di guardare la scheda del percorso.
     *
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conPm(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);

        if (! $this->appAttiva($chi['workspace'], 'pm')) {
            throw new Problema('app_non_attiva');
        }

        return $chi;
    }

    /**
     * La scheda del percorso, nel workspace del gettone: una di un altro workspace, o che non c'è, è 404.
     *
     * @return array<string, mixed>
     */
    private function schedaDelPercorso(string $workspace, string $id): array
    {
        $scheda = $this->schede[$id] ?? null;

        return $scheda !== null && $scheda['workspace'] === $workspace ? $scheda : throw new Problema('non_trovato');
    }

    /** Cambia `aggiornata_il` delle schede date, come ogni scrittura di un collegamento nel backoffice (T3.8). */
    private function tocca(string ...$schede): void
    {
        $ora = now()->toImmutable()->startOfMillisecond();

        foreach ($schede as $scheda) {
            $this->schede[$scheda]['aggiornata_il'] = $ora;
        }

        $this->versione($schede);
    }

    /**
     * La versione di una board (#1941, Versioni del backoffice): ogni scrittura che cambia delle schede alza di uno il numero
     * della loro board e lo scrive sulle schede cambiate; più board nella stessa scrittura, un numero ciascuna.
     *
     * @param  list<string>  $schede
     */
    private function versione(array $schede): void
    {
        $perBoard = [];

        foreach ($schede as $id) {
            $perBoard[$this->schede[$id]['board']][] = $id;
        }

        ksort($perBoard, SORT_STRING);

        foreach ($perBoard as $board => $ids) {
            $numero = $this->versioni[$board] = ($this->versioni[$board] ?? 0) + 1;

            foreach ($ids as $id) {
                $this->schede[$id]['versione'] = $numero;
            }
        }
    }

    /** La versione che il backoffice dà: dieci cifre dell'istante in secondi e il numero della board. */
    private function testoDellaVersione(string $board): string
    {
        return sprintf('%010d', now()->getTimestamp()).($this->versioni[$board] ?? 0);
    }

    /**
     * Una scheda aperta: né completata né archiviata. Solo una scheda aperta tiene ferma qualcuno, e solo una aperta si sblocca.
     *
     * @param  array<string, mixed>  $scheda
     */
    private static function aperta(array $scheda): bool
    {
        return $scheda['completata_il'] === null && $scheda['archiviata_il'] === null;
    }

    /**
     * Le schede che `$scheda` aspetta e che sono ancora aperte (`attese_aperte`), nell'ordine in cui sono state collegate.
     *
     * @return list<array{id: string, numero: int}>
     */
    private function atteseAperte(string $scheda): array
    {
        $attese = [];

        foreach ($this->collegamenti as $collegamento) {
            if ($collegamento['scheda'] === $scheda && self::aperta($this->schede[$collegamento['aspettata']])) {
                $attese[] = ['id' => $collegamento['aspettata'], 'numero' => $this->schede[$collegamento['aspettata']]['numero']];
            }
        }

        return $attese;
    }

    /**
     * La scheda intera come la dà il backoffice (Forme::scheda). Il finto non modella liste, etichette, assegnatari, checklist
     * né commenti: `lista_id` è un id fisso di prova e le altre parti sono vuote. Ciò che le attese guardano c'è tutto.
     *
     * @param  array<string, mixed>  $scheda
     * @return array<string, mixed>
     */
    private function voceScheda(array $scheda): array
    {
        return [
            'id' => $scheda['id'],
            'board_id' => $scheda['board'],
            'lista_id' => self::LISTA_DI_PROVA,
            'numero' => $scheda['numero'],
            'titolo' => $scheda['titolo'],
            'descrizione' => '',
            'posizione' => $scheda['posizione'],
            'inizio' => null,
            'scadenza' => $scheda['scadenza'],
            'copertina' => null,
            'esito' => $this->esitoDelGate($scheda),
            'approvatore' => $this->dettagliDelGate($scheda)['approvatore'],
            'decisione' => $this->dettagliDelGate($scheda)['decisione'],
            'tipo' => $scheda['tipo'] ?? null,
            'punti' => $scheda['punti'] ?? null,
            'pronta' => $scheda['pronta'] ?? false,
            'orizzonte' => $scheda['orizzonte'] ?? null,
            'epica_id' => $scheda['epica_id'] ?? null,
            'padre_id' => $scheda['padre_id'] ?? null,
            'sprint_id' => $scheda['sprint_id'] ?? null,
            'nello_sprint_dal' => ($scheda['nello_sprint_dal'] ?? null) === null ? null : self::iso($scheda['nello_sprint_dal']),
            'dalla_scheda_id' => $scheda['dalla_scheda'] ?? null,
            'trasformata_in' => $this->trasformataIn($scheda['id']),
            'voti' => count($this->voti[$scheda['id']] ?? []),
            'etichette' => [],
            'assegnatari' => $scheda['assegnatari'],
            'numero_voci' => 0,
            'numero_voci_spuntate' => 0,
            'numero_commenti' => 0,
            'n_allegati' => 0,
            'attese_aperte' => $this->atteseAperte($scheda['id']),
            'figlie' => $this->contoDelleFiglie($scheda),
            ...$this->contiDelPadre($scheda),
            'completata_il' => $scheda['completata_il'] === null ? null : self::iso($scheda['completata_il']),
            'archiviata_il' => $scheda['archiviata_il'] === null ? null : self::iso($scheda['archiviata_il']),
            'creata_il' => self::iso($scheda['creata_il']),
            'aggiornata_il' => self::iso($scheda['aggiornata_il']),
            'etag' => '"'.hash('xxh128', implode('|', [$scheda['id'], self::iso($scheda['aggiornata_il']), 8])).'"',
            // «Porta in Project» (#4611): il finto non lo modella, resta null anche dopo project.passaggi.crea.
            'portata_in_progetto' => null,
        ];
    }

    /**
     * Le board e le cartelle del workspace il cui nome contiene `$frase` (senza maiuscole né accenti), nel cestino no, nella forma di
     * `ricerca.elenca`: `tipo`, `id`, `titolo`; con `$esteso`, anche `contesto` (null) e `indirizzo` come `ricerca.crea`.
     *
     * @return list<array<string, mixed>>
     */
    private function boardECartelleTrovate(string $workspace, string $frase, bool $esteso): array
    {
        $voci = [];

        foreach ([['board.board', $this->boards, '/v1/board/board/'], ['board.cartelle', $this->cartelle, '/v1/board/cartelle/']] as [$tipo, $elenco, $indirizzo]) {
            foreach ($elenco as $voce) {
                if ($voce['workspace'] === $workspace && $voce['stato'] !== 'cestino' && str_contains(Str::lower(Str::ascii($voce['nome'])), Str::lower(Str::ascii($frase)))) {
                    $voci[] = ['tipo' => $tipo, 'id' => $voce['id'], 'titolo' => $voce['nome']] + ($esteso ? ['contesto' => null, 'indirizzo' => $indirizzo.$voce['id']] : []);
                }
            }
        }

        return $voci;
    }

    /** La posizione di una voce di ricerca (titolo senza maiuscole né accenti, poi id) e quella della voce di un cursore (la sua id). */
    private function posizioneDellaRicerca(): array
    {
        return [
            fn (array $voce) => [Str::lower(Str::ascii($voce['titolo'])), $voce['id']],
            function (string $id): ?array {
                $voce = $this->boards[$id] ?? $this->cartelle[$id] ?? null;

                return $voce === null ? null : self::perNomeEId($voce);
            },
        ];
    }

    /**
     * ricerca.elenca (RicercaController::elenca, deprecato): le board e le cartelle del workspace del gettone il cui nome contiene `q`
     * (da 2 a 100 caratteri), in ordine di titolo e poi di id, a cursore; senza `pm` nessuna. Mai un 403 `app_non_attiva`: è della cornice.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaRicerca(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);
        $query = $this->testi->validaQuery(self::query($richiesta), ['q' => ['required', 'string', 'min:2', 'max:100']]);
        [$posizione, $dalCursore] = $this->posizioneDellaRicerca();
        $voci = $this->appAttiva($chi['workspace'], 'pm') ? $this->boardECartelleTrovate($chi['workspace'], (string) $query['q'], false) : [];

        return $this->pagina($richiesta, 'ricerca.elenca', 'id', $voci, $posizione, $dalCursore);
    }

    /**
     * luoghi.suggerimenti.crea (LuoghiController::suggerimentiCrea, #2517): i suggerimenti per `testo` (da 3 a 200 caratteri) nel corpo, mai nell'indirizzo, con la `sessione` (un ULID che genera chi chiama)
     * e `meta.resta`, le sessioni rimaste oggi (il minimo fra workspace e persona). Il corpo si valida prima; la chiave assente è 503 prima di ogni tetto; poi la sessione chiusa è 422 su `sessione`, la
     * prima chiamata di una sessione conta per workspace (30) e per persona (15) al giorno, ogni sessione ha 15 suggerimenti, e in tutto 250 richieste a Google al giorno: oltre, 429 `troppe_richieste`.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function suggerisciILuoghi(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $campi = $this->testi->validaStretta($corpo, [
            'testo' => ['bail', 'required', 'string', 'min:3', 'max:200'],
            'paese' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'sessione' => ['bail', 'required', 'string', 'ulid'],
        ]);

        $this->luoghiSpenti && throw new Problema('servizio_non_disponibile');

        $chiave = $chi['workspace'].'|'.$chi['persona'].'|'.Str::lower((string) $campi['sessione']);
        $ora = CarbonImmutable::now();
        $sessione = $this->sessioniDeiLuoghi[$chiave] ?? null;

        if ($sessione !== null && ($sessione['chiusa'] || $sessione['scade'] <= $ora)) {
            unset($this->sessioniDeiLuoghi[$chiave]);
            $sessione = $sessione['chiusa'] ? throw $this->sessioneDeiLuoghiSconosciuta() : null;
        }

        if ($sessione === null) {
            $this->frena('luoghi.workspace:'.$chi['workspace'], self::FRENI['luoghi_sessioni_workspace'], 86400);
            $this->frena('luoghi.persona:'.$chi['persona'], self::FRENI['luoghi_sessioni_persona'], 86400);
            $sessione = ['suggerimenti' => 0, 'scade' => $ora->addMinutes(30), 'chiusa' => false];
        }

        if ($sessione['suggerimenti'] >= self::FRENI['luoghi_suggerimenti_sessione']) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) max(1, $ora->diffInSeconds($sessione['scade']))]);
        }

        $this->frena('luoghi.google', self::FRENI['luoghi_google_giorno'], 86400);
        $sessione['suggerimenti']++;
        $this->sessioniDeiLuoghi[$chiave] = $sessione;

        $parole = preg_split('/\s+/u', Str::lower(Str::ascii(trim((string) $campi['testo']))), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $voci = [];

        foreach ($this->luoghiNoti() as $luogo) {
            $testo = Str::lower(Str::ascii($luogo['descrizione']));

            if (array_filter($parole, fn (string $parola) => ! str_contains($testo, $parola)) === []
                && (($campi['paese'] ?? null) === null || ($luogo['indirizzo']['paese'] ?? null) === $campi['paese'])) {
                $voci[] = ['id' => $luogo['id'], 'descrizione' => $luogo['descrizione']];
            }
        }

        $resta = max(0, min(
            self::FRENI['luoghi_sessioni_workspace'] - $this->freni->attempts('luoghi.workspace:'.$chi['workspace']),
            self::FRENI['luoghi_sessioni_persona'] - $this->freni->attempts('luoghi.persona:'.$chi['persona']),
        ));

        return [200, ['data' => array_slice($voci, 0, 5), 'meta' => ['resta' => $resta]]];
    }

    /**
     * luoghi.dettaglio.crea (LuoghiController::dettaglioCrea, #2517): l'indirizzo del luogo scelto, nella forma del CRM, e chiude la sessione. Una sessione chiusa, scaduta, mai aperta o di un'altra
     * persona è 422 su `sessione`; un `id` che il finto non conosce è 404 `non_trovato` e la sessione resta aperta. Conta nel tetto di 250 richieste a Google al giorno.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function dettaglioDelLuogo(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $campi = $this->testi->validaStretta($corpo, [
            'id' => ['bail', 'required', 'string', 'regex:/^[A-Za-z0-9_-]{1,255}$/'],
            'sessione' => ['bail', 'required', 'string', 'ulid'],
        ]);

        $this->luoghiSpenti && throw new Problema('servizio_non_disponibile');

        $chiave = $chi['workspace'].'|'.$chi['persona'].'|'.Str::lower((string) $campi['sessione']);
        $sessione = $this->sessioniDeiLuoghi[$chiave] ?? null;

        if ($sessione === null || $sessione['chiusa'] || $sessione['scade'] <= CarbonImmutable::now()) {
            throw $this->sessioneDeiLuoghiSconosciuta();
        }

        $this->frena('luoghi.google', self::FRENI['luoghi_google_giorno'], 86400);

        foreach ($this->luoghiNoti() as $luogo) {
            if ($luogo['id'] === $campi['id']) {
                $this->sessioniDeiLuoghi[$chiave]['chiusa'] = true;

                return [200, ['data' => $luogo['indirizzo']]];
            }
        }

        throw new Problema('non_trovato');
    }

    private function sessioneDeiLuoghiSconosciuta(): Problema
    {
        return new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.sessione_dei_luoghi'), 'regola' => 'non_trovato', 'pointer' => '#/sessione']]);
    }

    /**
     * I luoghi del finto di Google: quelli di luoghiDiGoogle(), o i due di prova.
     *
     * @return list<array{id: string, descrizione: string, indirizzo: array<string, mixed>}>
     */
    private function luoghiNoti(): array
    {
        return $this->luoghiDiGoogle ?? [
            ['id' => 'finto-via-roma-12-milano', 'descrizione' => 'Via Roma 12, Milano MI, Italia', 'indirizzo' => [
                'via' => 'Via Roma 12', 'cap' => '20121', 'citta' => 'Milano', 'provincia' => 'MI', 'paese' => 'IT', 'testo' => null,
                'lat' => 45.4642, 'lng' => 9.19, 'place_id' => 'finto-via-roma-12-milano', 'precisione' => 'indirizzo',
            ]],
            ['id' => 'finto-milano', 'descrizione' => 'Milano MI, Italia', 'indirizzo' => [
                'via' => null, 'cap' => null, 'citta' => 'Milano', 'provincia' => 'MI', 'paese' => 'IT', 'testo' => null,
                'lat' => 45.4642, 'lng' => 9.19, 'place_id' => 'finto-milano', 'precisione' => 'citta',
            ]],
        ];
    }

    /**
     * ricerca.crea (RicercaController::crea): la stessa ricerca con `q` nel corpo, e in più, nella prima pagina, le schede del workspace
     * (il titolo: ogni parola del termine, in qualsiasi ordine, le prime otto distinte; non quelle di una board chiusa o nel cestino; prima i titoli che cominciano con la prima parola, poi le più recenti) al più dieci, prima di board e cartelle. Ogni
     * voce porta `contesto` e `indirizzo`. Il finto non modella il CRM: contatti, aziende e opportunità non compaiono mai. Il freno per
     * persona (120 al minuto, 2.000 al giorno) è contato dopo la validazione e prima della ricerca; il cursore vale per questo termine
     * (la lista porta l'impronta di `q`), per un altro è 422 su `#/cursore`. Risponde 200: nessuna risorsa nasce.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaRicerca(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $termine = is_string($corpo['q'] ?? null) ? $corpo['q'] : '';
        $lista = 'ricerca.crea:'.hash('sha256', Str::lower($termine));
        $campi = $this->testi->validaStretta($corpo, [
            'q' => ['bail', 'required', 'string', 'min:2', 'max:100'],
            'limite' => ['nullable', 'integer:strict', 'between:1,'.self::LIMITE_MASSIMO],
            // Il cursore che non vale lo dice `impagina`, dopo il freno e col nome «cursore» in ogni lingua, come il backoffice.
            'cursore' => ['nullable', 'string'],
        ]);

        $this->frena('ricerca.crea:minuto:'.$chi['persona'], self::FRENI['ricerca_minuto'], self::MINUTO);
        $this->frena('ricerca.crea:giorno:'.$chi['persona'], self::FRENI['ricerca_giorno'], 86400);

        $voci = [];
        $schede = [];

        if ($this->appAttiva($chi['workspace'], 'pm')) {
            $voci = $this->boardECartelleTrovate($chi['workspace'], (string) $campi['q'], true);
            $parole = array_slice(array_values(array_unique(preg_split('/\s+/u', Str::lower(trim((string) $campi['q'])), -1, PREG_SPLIT_NO_EMPTY) ?: [])), 0, self::RICERCA_PAROLE);

            foreach ($this->schede as $scheda) {
                $titolo = Str::lower(Str::ascii($scheda['titolo']));
                $board = $this->boards[$scheda['board']] ?? null;

                if ($scheda['workspace'] === $chi['workspace'] && $scheda['archiviata_il'] === null && ($board === null || $board['stato'] === 'attiva')
                    && array_filter($parole, fn (string $parola) => ! str_contains($titolo, Str::ascii($parola))) === []) {
                    $schede[] = ['tipo' => 'board.scheda', 'id' => $scheda['id'], 'titolo' => $scheda['titolo'], 'contesto' => ['board' => $board['nome'] ?? '', 'lista' => 'Da fare'], 'indirizzo' => '/v1/board/schede/'.$scheda['id']];
                }
            }

            // Per pertinenza (FontiDellaCornice del backoffice): prima i titoli che cominciano con la prima parola del termine, poi le
            // schede toccate più di recente, a parità l'id. Le board chiuse non compaiono, come quelle nel cestino.
            $prima = Str::ascii($parole[0] ?? '');
            $pertinenza = fn (array $voce): array => [str_starts_with(Str::lower(Str::ascii($voce['titolo'])), $prima) ? 0 : 1, -(int) $this->schede[$voce['id']]['aggiornata_il']->format('Uv')];
            usort($schede, fn (array $una, array $altra) => ($pertinenza($una) <=> $pertinenza($altra)) ?: strcmp($una['id'], $altra['id']));
            $schede = array_slice($schede, 0, self::RICERCA_TETTO);
        }

        // I colleghi (#1774): i membri del workspace il cui nome ha ogni parola, anche con `pm` spenta; mai l'email.
        $parole = array_slice(array_values(array_unique(preg_split('/\s+/u', Str::lower(trim((string) $campi['q'])), -1, PREG_SPLIT_NO_EMPTY) ?: [])), 0, self::RICERCA_PAROLE);
        $colleghi = [];

        foreach ($this->membri[$chi['workspace']] ?? [] as $idPersona => $ruolo) {
            $nome = Str::lower(Str::ascii($this->persone[$idPersona]['nome']));

            if (array_filter($parole, fn (string $parola) => ! str_contains($nome, Str::ascii($parola))) === []) {
                $colleghi[] = ['tipo' => 'workspace.membro', 'id' => $idPersona, 'titolo' => $this->persone[$idPersona]['nome'], 'contesto' => ['ruolo' => $ruolo], 'indirizzo' => '/v1/workspace/membri/'.$idPersona];
            }
        }

        usort($colleghi, fn (array $una, array $altra) => self::confronta([Str::lower(Str::ascii($una['titolo'])), $una['id']], [Str::lower(Str::ascii($altra['titolo'])), $altra['id']]));
        $colleghi = array_slice($colleghi, 0, self::RICERCA_TETTO);

        [$posizione, $dalCursore] = $this->posizioneDellaRicerca();
        $this->parametriDelCorpo = true;

        try {
            [$stato, $risposta] = $this->impagina(array_filter($campi, fn (mixed $valore) => $valore !== null), $lista, 'id', $voci, $posizione, $dalCursore);
        } finally {
            $this->parametriDelCorpo = false;
        }

        // Le fonti nuove stanno nella sola prima pagina.
        if (! isset($campi['cursore'])) {
            $risposta['data'] = [...$schede, ...$colleghi, ...$risposta['data']];
        }

        return [$stato, $risposta];
    }

    /**
     * Le aree (board.cartelle) servono alla Board e a Project (il middleware `app:pm|project`, #4542): basta una delle due app
     * attiva. All'ospite vale la sola `pm`.
     *
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conLeAree(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);
        $ospite = $this->membri[$chi['workspace']][$chi['persona']] === 'ospite';

        if (! $this->appAttiva($chi['workspace'], 'pm') && ($ospite || ! $this->appAttiva($chi['workspace'], 'project'))) {
            throw new Problema('app_non_attiva');
        }

        return $chi;
    }

    /**
     * Apre l'app Project nel workspace, come il backoffice con `ZR_PROJECT_DISPONIBILE` e Project attivo (#4542): il catalogo del finto la
     * dà «in_arrivo», app.elenca la mostra `attivo` in questo workspace, app.modifica la rifiuta, e le aree si leggono anche con `pm` spenta.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     */
    public function conProject(array $workspace): self
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        $this->attive[$id]['project'] = true;
        $this->anteprime[$id]['project'] = true;

        return $this;
    }

    /**
     * board.cartelle.elenca (CartelleController::elenca): le cartelle del workspace del gettone, in ordine di nome (maiuscole e
     * accenti non contano) e poi di id, o con `ordina` per `aggiornata_il` (#1574), a cursore.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaCartelle(Request $richiesta): array
    {
        $chi = $this->conLeAree($richiesta);
        $query = $this->testi->validaQuery(self::query($richiesta), ['stato' => ['sometimes', 'string', 'in:attiva,cestino']]);
        $stato = (string) ($query['stato'] ?? 'attiva');
        $ordina = self::ordinaBoard($richiesta);
        $voci = [];

        foreach ($this->cartelle as $cartella) {
            if ($cartella['workspace'] === $chi['workspace'] && $cartella['stato'] === $stato) {
                $voci[] = [
                    'id' => $cartella['id'], 'nome' => $cartella['nome'], 'colore' => $cartella['colore'], 'settore' => $cartella['settore'], 'metodo' => $cartella['metodo'], 'creata_il' => self::iso($cartella['creata_il']), 'aggiornata_il' => self::iso($cartella['aggiornata_il']),
                    'stato' => $cartella['stato'],
                    'nel_cestino_il' => $cartella['nel_cestino_il'] === null ? null : self::iso($cartella['nel_cestino_il']),
                    'cancellata_il' => $cartella['nel_cestino_il'] === null ? null : self::iso($cartella['nel_cestino_il']->addDays(30)),
                ];
            }
        }

        return $this->pagina($richiesta, 'board.cartelle.elenca:'.$stato.self::listaDelCursoreBoard($ordina), 'id', $voci, self::posizioneBoard($ordina),
            fn (string $id) => isset($this->cartelle[$id]) ? self::posizioneBoard($ordina)($this->cartelle[$id]) : null, $ordina === '-aggiornata_il', regole: self::REGOLA_ORDINA_BOARD);
    }

    /**
     * Il referente e lo stato del lavoro che board.board.elenca dà per una board (#4495). Il finto non li calcola: li scrive il test.
     * `stato_lavoro` vale per una board `attiva`; una chiusa o nel cestino ha `null`.
     *
     * @param  array{id: string, nome: string}|null  $referente
     */
    public function lavoroDellaBoard(string $board, string $statoLavoro = 'in_corso', ?array $referente = null): void
    {
        $this->boards[$board]['stato_lavoro'] = $statoLavoro;
        $this->boards[$board]['referente'] = $referente;
    }

    /**
     * L'ultima attività e la novità che board.board.elenca dà per una board (#4496). Il finto non le calcola: le scrive il test.
     * `ultima_attivita` è `{utente: {id, nome}|null, azione, scheda: {id, titolo}, avvenuta_il}` o `null`; `novita` è vera se un altro ha fatto qualcosa dopo la visita.
     *
     * @param  array{utente: array{id: string, nome: string}|null, azione: string, scheda: array{id: string, titolo: string}, avvenuta_il: string}|null  $ultimaAttivita
     */
    public function attivitaDellaBoard(string $board, ?array $ultimaAttivita, bool $novita = false): void
    {
        $this->boards[$board]['ultima_attivita'] = $ultimaAttivita;
        $this->boards[$board]['novita'] = $novita;
    }

    /** Le schede non archiviate di una board: il `numero_schede` che la board dà (CS8). */
    private function schedeDellaBoard(string $board): int
    {
        return count(array_filter($this->schede, fn (array $scheda) => $scheda['board'] === $board && $scheda['archiviata_il'] === null));
    }

    /**
     * board.board.elenca (BoardController::elenca): le board del workspace, di tutte le cartelle, in ordine di nome e poi di id, o con
     * `ordina` per `aggiornata_il` (#1574).
     * `stato` (`attiva` se manca, `chiusa` o `cestino`) ne sceglie uno; le altre non compaiono.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaBoard(Request $richiesta): array
    {
        $chi = $this->conPm($richiesta);
        $query = $this->testi->validaQuery(self::query($richiesta), ['stato' => ['sometimes', 'string', 'in:attiva,chiusa,cestino']]);
        $stato = (string) ($query['stato'] ?? 'attiva');
        $ordina = self::ordinaBoard($richiesta);
        $voci = [];

        foreach ($this->boards as $board) {
            if ($board['workspace'] === $chi['workspace'] && $board['stato'] === $stato) {
                $voci[] = [
                    'id' => $board['id'], 'nome' => $board['nome'], 'cartella_id' => $board['cartella'], 'metodo' => $board['metodo'] ?? 'kanban', 'funzione_attiva' => true, 'creata_il' => self::iso($board['creata_il']),
                    'aggiornata_il' => self::iso($board['aggiornata_il']), 'numero_schede' => $this->schedeDellaBoard($board['id']), 'descrizione' => null,
                    'sfondo' => 'neutral', 'stato' => $board['stato'], 'applica_regole' => true,
                    'chiusa_il' => $board['chiusa_il'] === null ? null : self::iso($board['chiusa_il']),
                    'nel_cestino_il' => $board['nel_cestino_il'] === null ? null : self::iso($board['nel_cestino_il']),
                    'cancellata_il' => $board['nel_cestino_il'] === null ? null : self::iso($board['nel_cestino_il']->addDays(30)),
                    'portata_in_progetto' => null,
                    'referente' => $board['referente'] ?? null,
                    'stato_lavoro' => $board['stato'] !== 'attiva' ? null : ($board['stato_lavoro'] ?? 'in_corso'),
                    'ultima_attivita' => $board['ultima_attivita'] ?? null,
                    'novita' => $board['novita'] ?? false,
                ];
            }
        }

        return $this->pagina($richiesta, 'board.board.elenca:'.$stato.self::listaDelCursoreBoard($ordina), 'id', $voci, self::posizioneBoard($ordina),
            fn (string $id) => isset($this->boards[$id]) ? self::posizioneBoard($ordina)($this->boards[$id]) : null, $ordina === '-aggiornata_il', regole: self::REGOLA_ORDINA_BOARD);
    }

    /**
     * L'ordine che si chiede (ElencoBoardRequest::ordinaChiesto): quello della query se è uno dei tre, altrimenti `nome`. Un valore che non
     * va è già il suo 422, validato con `limite` e `cursore`, e il cursore resta quello del nome.
     */
    private static function ordinaBoard(Request $richiesta): string
    {
        $ordina = self::query($richiesta)['ordina'] ?? null;

        return in_array($ordina, ['aggiornata_il', '-aggiornata_il'], true) ? $ordina : 'nome';
    }

    /**
     * La lista del cursore di board.board.elenca e board.cartelle.elenca (ElencoBoardRequest::lista): quella di sempre per l'ordine di
     * nome, con l'ordine in coda per gli altri, così il cursore di un ordine non vale con un altro.
     */
    private static function listaDelCursoreBoard(string $ordina): string
    {
        return $ordina === 'nome' ? '' : ':'.$ordina;
    }

    /**
     * La posizione di una riga nell'ordine che si chiede: per nome e poi id, o per `aggiornata_il` e poi id (nello stesso verso: il
     * `-` rovescia la lista intera). La riga è quella del finto, con un istante, o quella già resa, con il testo ISO. Il cursore porta
     * il solo id e la posizione si rilegge dalla riga: il backoffice firma l'istante, ma il finto non cambia `aggiornata_il` di una
     * board o di una cartella dopo la nascita, e la differenza non si vede. Se un giorno lo farà, il cursore dovrà portarlo.
     *
     * @return Closure(array<string, mixed>): list<string>
     */
    private static function posizioneBoard(string $ordina): Closure
    {
        return $ordina === 'nome'
            ? self::perNomeEId(...)
            : fn (array $voce): array => [$voce['aggiornata_il'] instanceof CarbonInterface ? self::iso($voce['aggiornata_il']) : $voce['aggiornata_il'], $voce['id']];
    }

    /**
     * board.schede.elenca (SchedeController::elenca), nelle due forme che un frontend chiama: le schede non archiviate di una
     * board (`board_id`), nell'ordine del numero (il finto ha una lista sola), e quelle di una persona (`assegnatario_id`): le
     * aperte per scadenza, le senza data in fondo, poi per board e numero; con `completate=true` le completate, dalla più recente,
     * e in tutte e due il `totale` del filtro. Le schede arrivano nella forma breve, senza `descrizione`. `archiviate` e `numero`
     * il finto non li fa: sono un errore di chi lo usa, non una risposta.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaSchede(Request $richiesta): array
    {
        $chi = $this->conPm($richiesta);
        $grezzo = self::query($richiesta);

        if ((isset($grezzo['archiviate']) || isset($grezzo['numero'])) && ! isset($grezzo['per_lista'])) {
            throw new LogicException('Il finto non fa board.schede.elenca con archiviate né con numero: sono la lista delle archiviate e la ricerca per numero del backoffice.');
        }

        // Come SchedeElencaRequest: il limite della lista e i parametri della richiesta si guardano insieme, il limite per primo.
        $query = $this->testi->validaQuery($grezzo, [
            'limite' => ['sometimes', 'integer', 'between:1,'.(isset($grezzo['assegnatario_id']) ? self::LIMITE_MASSIMO : self::LIMITE_MASSIMO_SCHEDE)],
            'board_id' => ['bail', 'required_without:assegnatario_id', 'string', function (string $attributo, mixed $valore, Closure $fail) use ($chi) {
                if (($this->boards[$valore]['workspace'] ?? null) !== $chi['workspace'] && ! $this->laBoardDiProva($chi['workspace'], $valore)) {
                    $this->testi->dichiara($attributo, 'non_trovato');
                    $fail('regole.board_del_workspace')->translate();
                }
            }],
            'assegnatario_id' => ['bail', 'required_with:completate', 'string', function (string $attributo, mixed $valore, Closure $fail) use ($chi) {
                if (! isset($this->membri[$chi['workspace']][$valore])) {
                    $this->testi->dichiara($attributo, 'non_trovato');
                    $fail('regole.utente_del_workspace')->translate();
                }
            }],
            'completate' => ['sometimes', 'string', 'in:true,false'],
            // Le prime N schede di ogni lista (#1942): una lettura a sé, senza pagine e senza altri filtri.
            'per_lista' => ['sometimes', 'integer', 'between:1,30', 'prohibits:cursore,limite,archiviate,numero,assegnatario_id,cambiate_dopo'],
            'cambiate_dopo' => ['bail', 'sometimes', 'string', 'prohibits:assegnatario_id', function (string $attributo, mixed $valore, Closure $fail) use ($grezzo, $chi) {
                $versione = preg_match('/^\d{10}\d{1,18}$/D', $valore) === 1 ? [(int) substr($valore, 0, 10), (int) substr($valore, 10)] : null;

                if ($versione === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.versione_formato')->translate();
                } elseif (isset($grezzo['board_id']) && is_string($grezzo['board_id']) && (($this->boards[$grezzo['board_id']]['workspace'] ?? null) === $chi['workspace'] || $this->laBoardDiProva($chi['workspace'], $grezzo['board_id'])) && $versione[1] > ($this->versioni[$grezzo['board_id']] ?? 0)) {
                    $this->testi->dichiara($attributo, 'fuori_intervallo');
                    $fail('regole.versione_futura')->translate();
                }
            }],
        ]);
        $persona = $query['assegnatario_id'] ?? null;
        $board = $query['board_id'] ?? null;

        if (isset($query['cambiate_dopo'])) {
            return $this->cambiateDopo($richiesta, $chi['workspace'], (string) $board, (string) $query['cambiate_dopo']);
        }

        $completate = ($query['completate'] ?? 'false') === 'true';
        $breve = fn (array $scheda) => array_diff_key($this->voceScheda($scheda), ['descrizione' => true]);
        $giuste = array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $chi['workspace'] && $scheda['archiviata_il'] === null
            && ($board === null || $scheda['board'] === $board)
            && ($persona === null || (in_array($persona, $scheda['assegnatari'], true) && ($board !== null || ($this->boards[$scheda['board']]['stato'] ?? 'attiva') === 'attiva')))
            && ($persona === null || $completate === ($scheda['completata_il'] !== null)));

        // Le prime N schede di ogni lista (#1942): il finto ha una lista sola, quindi le prime N della board, senza pagine e con la
        // `versione` della lettura intera (SchedeController::perLista).
        if (isset($query['per_lista'])) {
            $prime = array_values($giuste);
            usort($prime, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);

            return [200, [
                'data' => array_map(fn (array $scheda) => ['id' => $scheda['id']] + $breve($scheda), array_slice($prime, 0, (int) $query['per_lista'])),
                'successivo' => null,
                'versione' => $this->testoDellaVersione((string) $board),
            ]];
        }

        if ($persona === null) {
            // La lettura di una board va per lista e, dentro la lista, per `posizione` (SchedeController::attive); il finto ha una lista sola.
            $posizione = fn (array $scheda) => [sprintf('%010d', $scheda['posizione']), $scheda['id']];
            $lista = 'board.schede.elenca:'.$board;
            $dalPiuRecente = false;
        } elseif ($completate) {
            $posizione = fn (array $scheda) => [self::iso($scheda['completata_il']), $scheda['id']];
            $lista = 'board.schede.elenca:'.$persona.':completate:'.($board ?? '');
            $dalPiuRecente = true;
        } else {
            $posizione = fn (array $scheda) => [$scheda['scadenza'] === null ? '1' : '0', $scheda['scadenza'] ?? '', $scheda['board'], sprintf('%010d', $scheda['numero']), $scheda['id']];
            $lista = 'board.schede.elenca:'.$persona.':aperte:'.($board ?? '');
            $dalPiuRecente = false;
        }

        // La lettura di una board porta la `versione` (#1941): quella della prima pagina, che il cursore tiene per le altre.
        $versione = $persona === null
            ? ($this->leggiPosizione($lista, ['id', 'versione'], $query['cursore'] ?? null)['versione'] ?? $this->testoDellaVersione((string) $board))
            : null;

        [$stato, $pagina] = $this->pagina(
            $richiesta, $lista, 'id', array_map(fn (array $scheda) => ['id' => $scheda['id']] + $breve($scheda), array_values($giuste)),
            fn (array $voce) => $posizione($this->schede[$voce['id']]),
            fn (string $id) => isset($this->schede[$id]) ? $posizione($this->schede[$id]) : null,
            $dalPiuRecente,
            $persona === null ? self::LIMITE_MASSIMO_SCHEDE : self::LIMITE_MASSIMO,
            $versione,
        );

        if ($persona !== null) {
            $pagina['totale'] = count($giuste);
        } else {
            $pagina['versione'] = $versione;
        }

        return [$stato, $pagina];
    }

    /**
     * board.schede.elenca con `cambiate_dopo` (SchedeController::cambiate, #1941): le schede della board cambiate dopo la versione,
     * `data` quelle che ci sono ancora e `uscite` le archiviate, per id, con la stessa `versione` su tutte le pagine. Una versione
     * di più di 30 giorni è 410 `versione_scaduta`. Il finto non ha liste da archiviare né schede da eliminare.
     *
     * @return array{int, array<string, mixed>}
     */
    private function cambiateDopo(Request $richiesta, string $workspace, string $board, string $da): array
    {
        $lista = 'board.schede.elenca:'.$board;
        $numero = (int) substr($da, 10);

        if ((int) substr($da, 0, 10) < now()->getTimestamp() - 30 * 86400) {
            throw new Problema('versione_scaduta');
        }

        $versione = $this->leggiPosizione($lista, ['id', 'versione'], self::query($richiesta)['cursore'] ?? null)['versione'] ?? $this->testoDellaVersione($board);
        $voci = [];

        foreach ($this->schede as $scheda) {
            if ($scheda['workspace'] === $workspace && $scheda['board'] === $board && ($scheda['versione'] ?? 0) > $numero) {
                $voci[] = $scheda['archiviata_il'] === null
                    ? ['id' => $scheda['id']] + array_diff_key($this->voceScheda($scheda), ['descrizione' => true])
                    : ['id' => $scheda['id'], 'uscita' => 'archiviata'];
            }
        }

        [$stato, $pagina] = $this->pagina(
            $richiesta, $lista, 'id', $voci,
            fn (array $voce) => [$voce['id']],
            fn (string $id) => isset($this->schede[$id]) ? [$id] : null,
            false,
            self::LIMITE_MASSIMO_SCHEDE,
            $versione,
        );
        $uscite = array_values(array_filter($pagina['data'], fn (array $voce) => isset($voce['uscita'])));

        return [$stato, [
            'data' => array_values(array_filter($pagina['data'], fn (array $voce) => ! isset($voce['uscita']))),
            'uscite' => array_map(fn (array $voce) => ['id' => $voce['id'], 'motivo' => $voce['uscita']], $uscite),
            'successivo' => $pagina['successivo'],
            'versione' => $versione,
        ]];
    }

    /** Se `$board` è il nome di una scheda() senza board() (il «board-di-prova» di chi non modella le board) che il workspace ha. */
    private function laBoardDiProva(string $workspace, string $board): bool
    {
        return ! isset($this->boards[$board]) && array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $workspace && $scheda['board'] === $board) !== [];
    }

    /**
     * board.schede.mostra (SchedeController::mostra): la scheda intera, anche archiviata, con le sue `attese_aperte`; l'header `ETag` dice
     * la sua versione (il campo `etag`).
     *
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function mostraScheda(Request $richiesta, string $scheda): array
    {
        $chi = $this->conPm($richiesta);
        $voce = $this->voceScheda($this->schedaDelPercorso($chi['workspace'], $scheda));

        return [200, ['data' => $voce], ['ETag' => $voce['etag']]];
    }

    /** Le schede della «lista» di una board del finto (una per board), non archiviate, nell'ordine di `posizione`. @return list<array<string, mixed>> */
    private function schedeDellaLista(string $workspace, string $board, ?string $escludi = null): array
    {
        $viste = array_values(array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $workspace && $scheda['board'] === $board && $scheda['archiviata_il'] === null && $scheda['id'] !== $escludi));
        usort($viste, fn (array $una, array $altra) => $una['posizione'] <=> $altra['posizione']);

        return $viste;
    }

    /**
     * La posizione di una scheda che nasce in fondo alla lista della board (Posizioni::inCoda): se in coda non c'è più spazio la
     * lista si rinumera, e le schede che cambiano posto sono in `$cambiate`.
     *
     * @param  list<string>  $cambiate
     */
    private function inCoda(string $workspace, string $board, array &$cambiate): int
    {
        return $this->postoCercato($workspace, $board, null, 'fondo', null) ?? $this->rinumera($workspace, $board, null, 'fondo', null, $cambiate);
    }

    /** Il punto a metà fra due posizioni, o null se non c'è spazio (Posizioni::meta). */
    private function tra(?int $prima, ?int $dopo): ?int
    {
        return match (true) {
            $prima === null && $dopo === null => self::PASSO_DELLE_POSIZIONI,
            $prima === null => $dopo > 1 ? intdiv($dopo, 2) : null,
            $dopo === null => $prima + self::PASSO_DELLE_POSIZIONI <= self::SOGLIA_DELLE_POSIZIONI ? $prima + self::PASSO_DELLE_POSIZIONI : null,
            default => $dopo - $prima > 1 ? intdiv($prima + $dopo, 2) : null,
        };
    }

    /** La posizione fra i vicini: in `cima`, in `fondo` o dopo l'ancora; null se non c'è spazio (Posizioni::collocare). */
    private function postoCercato(string $workspace, string $board, ?string $escludi, string $posizione, ?string $ancora): ?int
    {
        $valori = array_map(fn (array $scheda) => $scheda['posizione'], $this->schedeDellaLista($workspace, $board, $escludi));

        if ($ancora !== null) {
            $prima = $this->schede[$ancora]['posizione'];
            $indice = array_search($prima, $valori, true);

            return $this->tra($prima, $indice === false ? null : ($valori[$indice + 1] ?? null));
        }

        return $posizione === 'cima' ? $this->tra(null, $valori[0] ?? null) : $this->tra($valori === [] ? null : end($valori), null);
    }

    /**
     * Rinumera la lista di PASSO in PASSO, escludendo la scheda che si sposta, e dà il posto cercato. Le schede che cambiano
     * posto sono «cambiate» per chi legge con `cambiate_dopo`, come nel backoffice (Posizioni::rilancia, Registro::rinumerate):
     * le dà `$cambiate`, e il chiamante alza la versione.
     *
     * @param  list<string>  $cambiate
     */
    private function rinumera(string $workspace, string $board, ?string $escludi, string $posizione, ?string $ancora, array &$cambiate): int
    {
        foreach ($this->schedeDellaLista($workspace, $board, $escludi) as $indice => $scheda) {
            $nuova = self::PASSO_DELLE_POSIZIONI * ($indice + 1);

            if ($scheda['posizione'] !== $nuova) {
                $this->schede[$scheda['id']]['posizione'] = $nuova;
                $cambiate[] = $scheda['id'];
            }
        }

        return $this->postoCercato($workspace, $board, $escludi, $posizione, $ancora) ?? throw new LogicException('Il finto non trova spazio nemmeno dopo la rinumerazione.');
    }

    /**
     * board.schede.spostamento.crea (SchedeController::spostamentoCrea), nella lista sola che il finto ha per board: la scheda va
     * in `cima`, in `fondo` o dopo `dopo_scheda_id`, con lo stesso passo (1024) e la stessa rinumerazione dei vicini quando fra
     * due posizioni non c'è più spazio. La scheda spostata e quelle rinumerate hanno una versione nuova (board.schede.elenca con
     * `cambiate_dopo`). Una scheda archiviata è 409, l'ancora che non è più una scheda aperta della lista 409 `posizione_cambiata`.
     * Le regole di passaggio, i limiti e il completamento all'arrivo delle liste non ci sono: il finto non modella le liste.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function spostaScheda(Request $richiesta, array $corpo, string $scheda): array
    {
        $chi = $this->conPm($richiesta);
        $mia = $this->schedaDelPercorso($chi['workspace'], $scheda);

        if ($mia['archiviata_il'] !== null) {
            throw new Problema('scheda_archiviata');
        }

        $campi = $this->testi->validaStretta($corpo, [
            'lista_id' => ['required', 'string'],
            'posizione' => ['sometimes', 'string', Rule::in(['cima', 'fondo'])],
            'dopo_scheda_id' => ['sometimes', 'string'],
        ]);

        if (array_key_exists('posizione', $campi) === array_key_exists('dopo_scheda_id', $campi)) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.una_posizione_o_un_ancora'), 'regola' => 'non_valida', 'pointer' => '#']]);
        }

        if ($campi['lista_id'] !== self::LISTA_DI_PROVA) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.lista_della_board'), 'regola' => 'non_trovato', 'pointer' => '#/lista_id']]);
        }

        $ancora = null;

        if (isset($campi['dopo_scheda_id'])) {
            $ancora = $this->schede[strtolower($campi['dopo_scheda_id'])] ?? null;

            if ($ancora === null || $ancora['workspace'] !== $mia['workspace'] || $ancora['board'] !== $mia['board']) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.scheda_della_board'), 'regola' => 'non_trovato', 'pointer' => '#/dopo_scheda_id']]);
            }

            if ($ancora['archiviata_il'] !== null || $ancora['id'] === $mia['id']) {
                throw new Problema('posizione_cambiata');
            }
        }

        $cambiate = [];
        $nuova = $this->postoCercato($mia['workspace'], $mia['board'], $mia['id'], $campi['posizione'] ?? '', $ancora['id'] ?? null)
            ?? $this->rinumera($mia['workspace'], $mia['board'], $mia['id'], $campi['posizione'] ?? '', $ancora['id'] ?? null, $cambiate);

        $ora = now()->toImmutable()->startOfMillisecond();
        $this->schede[$scheda]['posizione'] = $nuova;
        $this->schede[$scheda]['aggiornata_il'] = $ora;
        $this->versione([$scheda, ...$cambiate]);

        return [200, ['data' => $this->voceScheda($this->schede[$scheda]), 'sbloccate' => [], 'avvisi' => []]];
    }

    /**
     * board.schede.trasferimento.crea e board.schede.trasferimento.anteprima.crea (TrasferimentoController::schedaCrea e
     * schedaAnteprimaCrea): la scheda passa nella lista di un'altra board del workspace (la lista sola che il finto ha per board), con
     * lo stesso id e il numero successivo dell'arrivo, nel posto di `posizione` o `dopo_scheda_id`; l'anteprima dà le stesse liste
     * senza scrivere. La risposta porta `etichette_create` (il finto non ha etichette: sempre []), `assegnatari_tolti` ([] anche nel
     * backoffice), `collegamenti_tolti` (le attese con schede che restano indietro, nei due versi), `fuori_dallo_sprint` e
     * `senza_epica`. Una board d'arrivo di un altro workspace, che non c'è o che è quella di partenza è 422 su `#/board_id` (mai 404:
     * nessun oracolo fra workspace); una board non attiva, di partenza o d'arrivo, 409 `board_chiusa`; il tipo che il metodo della
     * board d'arrivo non ha, 422 su `#/board_id`. If-Match, il tetto delle schede, i limiti delle liste e gli sprint chiusi non ci
     * sono: il finto non modella liste né sprint. Le liste (board.liste.trasferimento.*) il finto non le ha.
     *
     * @param  array<string, mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function trasferisciScheda(Request $richiesta, array $corpo, string $scheda, bool $davvero): array
    {
        $chi = $this->conPm($richiesta);
        $mia = $this->schedaDelPercorso($chi['workspace'], $scheda);

        if (($this->boards[$mia['board']]['stato'] ?? 'attiva') !== 'attiva') {
            throw new Problema('board_chiusa');
        }

        if ($mia['archiviata_il'] !== null) {
            throw new Problema('scheda_archiviata');
        }

        $campi = $this->testi->validaStretta($corpo, [
            'board_id' => ['required', 'string'],
            'lista_id' => ['required', 'string'],
            'posizione' => ['sometimes', 'string', Rule::in(['cima', 'fondo'])],
            'dopo_scheda_id' => ['sometimes', 'string'],
        ]);

        if (array_key_exists('posizione', $campi) === array_key_exists('dopo_scheda_id', $campi)) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.una_posizione_o_un_ancora'), 'regola' => 'non_valida', 'pointer' => '#']]);
        }

        $arrivo = $this->boards[$campi['board_id']] ?? null;

        if ($arrivo === null || $arrivo['workspace'] !== $mia['workspace']) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.board_del_workspace'), 'regola' => 'non_trovato', 'pointer' => '#/board_id']]);
        }

        if ($arrivo['id'] === $mia['board']) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.board_diversa'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/board_id']]);
        }

        if ($arrivo['stato'] !== 'attiva') {
            throw new Problema('board_chiusa');
        }

        if ($campi['lista_id'] !== self::LISTA_DI_PROVA) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.lista_d_arrivo'), 'regola' => 'non_trovato', 'pointer' => '#/lista_id']]);
        }

        $ancora = null;

        if (isset($campi['dopo_scheda_id'])) {
            $ancora = $this->schede[strtolower($campi['dopo_scheda_id'])] ?? null;

            if ($ancora === null || $ancora['workspace'] !== $mia['workspace'] || $ancora['board'] !== $arrivo['id']) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.scheda_d_arrivo'), 'regola' => 'non_trovato', 'pointer' => '#/dopo_scheda_id']]);
            }

            if ($ancora['archiviata_il'] !== null) {
                throw new Problema('posizione_cambiata');
            }
        }

        // I tipi del metodo della board d'arrivo (Board::tipi()): una scheda senza tipo va dappertutto. La `pratica` di waterfall c'è solo in un'area Edilizia (#2928).
        $tipi = ['waterfall' => ($this->cartelle[$arrivo['cartella']]['settore'] ?? null) === 'edilizia' ? ['fase', 'pratica', 'gate'] : ['fase', 'gate'], 'scrum' => ['storia', 'bug', 'attivita', 'spike', 'epica'], 'scrumban' => ['storia', 'bug', 'attivita', 'spike', 'epica']][(string) $arrivo['metodo']] ?? [];

        if (($mia['tipo'] ?? null) !== null && ! in_array($mia['tipo'], $tipi, true)) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.tipo_nella_board_d_arrivo', ['tipi' => $tipi === [] ? '—' : implode(', ', $tipi)]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/board_id']]);
        }

        // Le attese con schede che restano indietro escono, nei due versi; un'epica che parte stacca le figlie che restano; la scheda che
        // parte senza la sua epica la perde; lo sprint si lascia.
        $tolti = array_values(array_filter($this->collegamenti, fn (array $c) => $c['scheda'] === $mia['id'] || $c['aspettata'] === $mia['id']));
        $figlie = ($mia['tipo'] ?? null) === 'epica'
            ? array_values(array_map(fn (array $s) => $s['id'], array_filter($this->schede, fn (array $s) => ($s['epica_id'] ?? null) === $mia['id'])))
            : [];
        $senzaEpica = [...(($mia['epica_id'] ?? null) !== null ? [$mia['id']] : []), ...$figlie];
        $figli = $this->figliDelPadre($mia['id']);
        $senzaPadre = [...(($mia['padre_id'] ?? null) !== null ? [$mia['id']] : []), ...$figli];
        $risposta = [
            'etichette_create' => [],
            'assegnatari_tolti' => [],
            'collegamenti_tolti' => array_map(fn (array $c) => ['id' => $c['id'], 'scheda_id' => $c['scheda'], 'scheda_aspettata_id' => $c['aspettata']], $tolti),
            'fuori_dallo_sprint' => ($mia['sprint_id'] ?? null) !== null ? [$mia['id']] : [],
            'senza_epica' => $senzaEpica,
            'senza_padre' => $senzaPadre,
        ];

        if (! $davvero) {
            return [200, $risposta];
        }

        $numero = max([0, ...array_map(fn (array $s) => $s['numero'], array_filter($this->schede, fn (array $s) => $s['workspace'] === $mia['workspace'] && $s['board'] === $arrivo['id']))]) + 1;
        $cambiate = [];
        $nuova = $this->postoCercato($mia['workspace'], $arrivo['id'], null, $campi['posizione'] ?? '', $ancora['id'] ?? null)
            ?? $this->rinumera($mia['workspace'], $arrivo['id'], null, $campi['posizione'] ?? '', $ancora['id'] ?? null, $cambiate);

        foreach ($tolti as $c) {
            unset($this->collegamenti[$c['id']]);
        }

        foreach ($figlie as $id) {
            $this->schede[$id]['epica_id'] = null;
        }

        foreach ($figli as $id) {
            $this->schede[$id]['padre_id'] = null;
        }

        $ora = now()->toImmutable()->startOfMillisecond();
        $this->schede[$scheda]['board'] = $arrivo['id'];
        $this->schede[$scheda]['numero'] = $numero;
        $this->schede[$scheda]['posizione'] = $nuova;
        $this->schede[$scheda]['epica_id'] = null;
        $this->schede[$scheda]['padre_id'] = null;
        $this->schede[$scheda]['sprint_id'] = null;
        $this->schede[$scheda]['nello_sprint_dal'] = null;
        $this->schede[$scheda]['aggiornata_il'] = $ora;
        $this->versione([$scheda, ...$cambiate, ...$figlie, ...$figli, ...array_map(fn (array $c) => $c['scheda'] === $scheda ? $c['aspettata'] : $c['scheda'], $tolti)]);

        return [200, ['data' => $this->voceScheda($this->schede[$scheda]), ...$risposta]];
    }

    /**
     * board.schede.completamento.crea e .elimina (SchedeController::completamento): completa o riapre la scheda, senza
     * cambiare niente se è già com'è. Una scheda archiviata è 409. `sbloccate` sono le schede aperte per cui questa era
     * l'ultima attesa aperta, per numero, e solo se la scheda si completa adesso; riaprire non sblocca mai nessuno.
     *
     * @return array{int, array<string, mixed>}
     */
    private function completaScheda(Request $richiesta, string $scheda, bool $completa): array
    {
        $chi = $this->conPm($richiesta);
        $voce = $this->schedaDelPercorso($chi['workspace'], $scheda);

        if ($voce['archiviata_il'] !== null) {
            throw new Problema('scheda_archiviata');
        }

        $sbloccate = [];

        if (($voce['completata_il'] !== null) !== $completa) {
            $ora = now()->toImmutable()->startOfMillisecond();
            $this->schede[$scheda]['completata_il'] = $completa ? $ora : null;
            $this->schede[$scheda]['aggiornata_il'] = $ora;
            // Chi la aspetta mostra le sue attese aperte: cambiano anche loro (Versioni::scrivi).
            $this->versione([$scheda, ...array_values(array_unique(array_column(array_filter($this->collegamenti, fn (array $collegamento) => $collegamento['aspettata'] === $scheda), 'scheda')))]);

            if ($completa) {
                $sbloccate = $this->sbloccate($scheda);
            }
        }

        return [200, ['data' => $this->voceScheda($this->schede[$scheda]), 'sbloccate' => $sbloccate]];
    }

    /**
     * Le schede aperte che aspettavano `$scheda` (appena completata) e non hanno più nessuna attesa aperta, per numero.
     *
     * @return list<array{id: string, numero: int, titolo: string}>
     */
    private function sbloccate(string $scheda): array
    {
        $sbloccate = [];

        foreach ($this->collegamenti as $collegamento) {
            $chi = $this->schede[$collegamento['scheda']];

            if ($collegamento['aspettata'] === $scheda && self::aperta($chi) && $this->atteseAperte($chi['id']) === []) {
                $sbloccate[$chi['id']] = ['id' => $chi['id'], 'numero' => $chi['numero'], 'titolo' => $chi['titolo']];
            }
        }

        usort($sbloccate, fn (array $a, array $b) => $a['numero'] <=> $b['numero']);

        return array_slice($sbloccate, 0, self::ATTESE_IN_ENTRATA);
    }

    /**
     * Un collegamento come lo dà il backoffice (Forme::collegamento): le due schede con quanto serve a riconoscerle.
     *
     * @param  array<string, mixed>  $collegamento
     * @return array<string, mixed>
     */
    private function voceCollegamento(array $collegamento): array
    {
        $estremo = fn (string $id) => [
            'id' => $id,
            'numero' => $this->schede[$id]['numero'],
            'titolo' => $this->schede[$id]['titolo'],
            'completata_il' => $this->schede[$id]['completata_il'] === null ? null : self::iso($this->schede[$id]['completata_il']),
            'archiviata_il' => $this->schede[$id]['archiviata_il'] === null ? null : self::iso($this->schede[$id]['archiviata_il']),
        ];

        return [
            'id' => $collegamento['id'],
            'scheda_id' => $collegamento['scheda'],
            'scheda_aspettata_id' => $collegamento['aspettata'],
            'creato_il' => self::iso($collegamento['creato_il']),
            'scheda' => $estremo($collegamento['scheda']),
            'scheda_aspettata' => $estremo($collegamento['aspettata']),
        ];
    }

    /**
     * board.schede.collegamenti.elenca (CollegamentiController::elenca): le attese della scheda, per id, a cursore;
     * `in_uscita` (il default) le schede che aspetta, `in_entrata` quelle che la aspettano. Una scheda archiviata si legge.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaCollegamenti(Request $richiesta, string $scheda): array
    {
        $chi = $this->conPm($richiesta);
        $this->schedaDelPercorso($chi['workspace'], $scheda);
        $query = $this->testi->validaQuery(self::query($richiesta), ['direzione' => ['sometimes', 'string', 'in:in_uscita,in_entrata']]);
        $verso = ($query['direzione'] ?? 'in_uscita') === 'in_uscita' ? 'scheda' : 'aspettata';
        $voci = array_map(
            $this->voceCollegamento(...),
            array_filter($this->collegamenti, fn (array $collegamento) => $collegamento[$verso] === $scheda),
        );

        return $this->pagina($richiesta, 'board.schede.collegamenti.elenca', 'id', array_values($voci), fn (array $voce) => [$voce['id']], fn (string $id) => [$id]);
    }

    /**
     * board.schede.collegamenti.crea (CollegamentiController::crea): la scheda del percorso aspetta `scheda_aspettata_id`, della
     * stessa board. Nell'ordine del backoffice: il ruolo e l'app (403), la scheda del percorso (404), la Idempotency-Key, il
     * freno per persona (429), la scheda archiviata (409), il corpo (422), la aspettata che non c'è, è di un altro workspace o
     * di un'altra board (422, un testo solo), la aspettata archiviata (409), la scheda che aspetta sé stessa (422), il
     * doppione (409), i tetti (409 con `limite` e `direzione`), il giro e la catena (422).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaCollegamento(Request $richiesta, array $corpo, string $scheda): array
    {
        $chi = $this->conPm($richiesta);
        $mia = $this->schedaDelPercorso($chi['workspace'], $scheda);

        return $this->conIdempotenza($richiesta, 'board.schede.collegamenti.crea', $chi, ['corpo' => $corpo, 'percorso' => ['scheda' => $scheda]], function () use ($chi, $corpo, $mia) {
            $this->frena('collegamenti.crea:persona:'.$chi['persona'], self::FRENI['board_collegamenti_persona'], self::MINUTO);

            if ($mia['archiviata_il'] !== null) {
                throw new Problema('scheda_archiviata');
            }

            $campi = $this->testi->validaStretta($corpo, ['scheda_aspettata_id' => ['bail', 'required', 'string', 'ulid']]);
            $aspettata = $this->schede[strtolower($campi['scheda_aspettata_id'])] ?? null;

            if ($aspettata === null || $aspettata['workspace'] !== $mia['workspace'] || $aspettata['board'] !== $mia['board']) {
                throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.scheda_della_board'), 'regola' => 'non_trovato', 'pointer' => '#/scheda_aspettata_id']]);
            }

            if ($aspettata['archiviata_il'] !== null) {
                throw new Problema('scheda_archiviata');
            }

            if ($aspettata['id'] === $mia['id']) {
                throw new Problema('collegamento_circolare');
            }

            if (array_filter($this->collegamenti, fn (array $c) => $c['scheda'] === $mia['id'] && $c['aspettata'] === $aspettata['id']) !== []) {
                throw new Problema('collegamento_esistente');
            }

            if (count(array_filter($this->collegamenti, fn (array $c) => $c['scheda'] === $mia['id'])) >= self::ATTESE_IN_USCITA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::ATTESE_IN_USCITA, 'direzione' => 'in_uscita'], limite: 'attese_in_uscita_per_scheda');
            }

            if (count(array_filter($this->collegamenti, fn (array $c) => $c['aspettata'] === $aspettata['id'])) >= self::ATTESE_IN_ENTRATA) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::ATTESE_IN_ENTRATA, 'direzione' => 'in_entrata'], limite: 'attese_in_entrata_per_scheda');
            }

            $this->controllaLaCatena($mia['id'], $aspettata['id']);

            $id = self::id();
            $this->collegamenti[$id] = ['id' => $id, 'scheda' => $mia['id'], 'aspettata' => $aspettata['id'], 'creato_il' => now()->toImmutable()->startOfMillisecond()];
            $this->tocca($mia['id'], $aspettata['id']);

            return [201, ['data' => $this->voceCollegamento($this->collegamenti[$id])], ['Location' => "/v1/board/schede/{$mia['id']}/collegamenti/{$id}"]];
        });
    }

    /**
     * board.schede.collegamenti.elimina (CollegamentiController::elimina): toglie l'attesa, 204. Un collegamento che non è della
     * scheda del percorso (che aspetta) o non c'è più è 404; la scheda del percorso archiviata è 409, la aspettata archiviata no.
     *
     * @return array{int, null}
     */
    private function eliminaCollegamento(Request $richiesta, string $scheda, string $collegamento): array
    {
        $chi = $this->conPm($richiesta);
        $mia = $this->schedaDelPercorso($chi['workspace'], $scheda);
        $voce = $this->collegamenti[$collegamento] ?? null;

        if ($voce === null || $voce['scheda'] !== $mia['id']) {
            throw new Problema('non_trovato');
        }

        // Solo la scheda del percorso conta: l'attesa verso una scheda archiviata si toglie (zr-pm, 10/10, nota 7953).
        if ($mia['archiviata_il'] !== null) {
            throw new Problema('scheda_archiviata');
        }

        unset($this->collegamenti[$collegamento]);
        $this->tocca($voce['scheda'], $voce['aspettata']);

        return [204, null];
    }

    /**
     * Le regole di `condivisa` e dei cinque campi di `filtri` (VisteController::regole): un oggetto chiuso, e ognuno può essere
     * `null`, che vuol dire assente.
     *
     * @return array<string, mixed>
     */
    private function regoleDelleViste(): array
    {
        $elenco = ['bail', 'nullable', 'array', 'list', 'max:'.self::VISTA_ELENCO];

        return [
            'condivisa' => ['boolean:strict'],
            'filtri' => ['bail', 'array'],
            'filtri.etichette' => $elenco,
            'filtri.etichette.*' => ['bail', 'string', 'max:64'],
            'filtri.persone' => $elenco,
            'filtri.persone.*' => ['bail', 'string', 'max:64'],
            'filtri.scadenza' => ['bail', 'nullable', 'string', Rule::in(['scaduta', 'oggi', 'settimana', 'senza'])],
            'filtri.stato' => ['bail', 'nullable', 'string', Rule::in(['aperte', 'completate'])],
            'filtri.testo' => ['bail', 'nullable', 'string', 'max:'.self::VISTA_TESTO],
        ];
    }

    /**
     * I filtri nella forma con cui si salvano (VisteController::filtri): i cinque campi nel loro ordine, senza quelli assenti,
     * nulli o vuoti.
     *
     * @param  array<string, mixed>  $filtri
     * @return array<string, mixed>
     */
    private function filtriDellaVista(array $filtri): array
    {
        $salvati = [];

        foreach (['etichette', 'persone', 'scadenza', 'stato', 'testo'] as $campo) {
            $valore = $filtri[$campo] ?? null;

            if ($valore !== null && $valore !== []) {
                $salvati[$campo] = is_array($valore) ? array_values($valore) : $valore;
            }
        }

        return $salvati;
    }

    /**
     * Una vista come la dà il backoffice (Forme::vista): `filtri` è un oggetto anche vuoto.
     *
     * @param  array<string, mixed>  $vista
     * @return array<string, mixed>
     */
    private function voceVista(array $vista): array
    {
        return [
            'id' => $vista['id'], 'board_id' => $vista['board'], 'nome' => $vista['nome'],
            'filtri' => $vista['filtri'] === [] ? new stdClass : $vista['filtri'],
            'condivisa' => $vista['condivisa'], 'creata_da' => $vista['creata_da'],
            'creata_il' => self::iso($vista['creata_il']), 'aggiornata_il' => self::iso($vista['aggiornata_il']),
        ];
    }

    /** La board del percorso, nel workspace del gettone: una di un altro workspace, o che non c'è, è 404. */
    private function boardDelPercorso(string $workspace, string $id): string
    {
        $board = $this->boards[$id] ?? null;

        return $board !== null && $board['workspace'] === $workspace ? $id : throw new Problema('non_trovato');
    }

    /**
     * La vista del percorso, della board e visibile alla persona (condivisa, o sua): ogni altra — personale di un altro, anche
     * per un proprietario, di un'altra board, eliminata, che non c'è — è lo stesso 404 (G74).
     *
     * @return array<string, mixed>
     */
    private function vistaDelPercorso(string $board, string $id, string $persona): array
    {
        $vista = $this->viste[$id] ?? null;

        return $vista !== null && $vista['board'] === $board && ($vista['condivisa'] || $vista['creata_da'] === $persona) ? $vista : throw new Problema('non_trovato');
    }

    /** 409 limite_raggiunto con `limite` e `ambito` se la persona (o la board) ha già il tetto di viste (Tetti::viste). */
    private function tettoDelleViste(string $board, string $autore, bool $condivisa): void
    {
        $viste = array_filter($this->viste, fn (array $vista) => $vista['board'] === $board);
        $pieno = $condivisa
            ? count(array_filter($viste, fn (array $vista) => $vista['condivisa'])) >= self::VISTE_CONDIVISE
            : count(array_filter($viste, fn (array $vista) => ! $vista['condivisa'] && $vista['creata_da'] === $autore)) >= self::VISTE_PERSONALI;

        if ($pieno) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => $condivisa ? self::VISTE_CONDIVISE : self::VISTE_PERSONALI, 'ambito' => $condivisa ? 'condivisa' : 'personale'], limite: 'viste_per_board');
        }
    }

    /**
     * board.board.viste.elenca (VisteController::elenca): le viste condivise della board e le personali della persona, in ordine
     * di nome e poi di id, a cursore. Il cursore di una vista che la persona non vede è 422 sul parametro.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaViste(Request $richiesta, string $board): array
    {
        $chi = $this->conPm($richiesta);
        $board = $this->boardDelPercorso($chi['workspace'], $board);
        $visibili = fn (array $vista) => $vista['board'] === $board && ($vista['condivisa'] || $vista['creata_da'] === $chi['persona']);
        $voci = array_map($this->voceVista(...), array_values(array_filter($this->viste, $visibili)));

        return $this->pagina($richiesta, 'board.board.viste.elenca:'.$board, 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->viste[$id]) && $visibili($this->viste[$id]) ? self::perNomeEId($this->viste[$id]) : null);
    }

    /**
     * board.board.viste.crea (VisteController::crea): salva i filtri come vista personale o condivisa. Nell'ordine del backoffice:
     * il ruolo e l'app (403), la board del percorso (404), la Idempotency-Key, i freni per persona e per board (429), il corpo
     * (422), il tetto (409 con `limite` e `ambito`). Nessuna `Location`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaVista(Request $richiesta, array $corpo, string $board): array
    {
        $chi = $this->conPm($richiesta);
        $board = $this->boardDelPercorso($chi['workspace'], $board);

        return $this->conIdempotenza($richiesta, 'board.board.viste.crea', $chi, ['corpo' => $corpo, 'percorso' => ['board' => $board]], function () use ($chi, $corpo, $board) {
            $this->frena('board.viste.crea:persona:'.$chi['persona'], self::VISTE_PER_PERSONA_ALL_ORA, self::ORA);
            $this->frena('board.viste.crea:board:'.$board, self::VISTE_PER_BOARD_ALL_ORA, self::ORA);
            $campi = $this->testi->validaCorpo($corpo, [...$this->regoleDelleViste(), 'nome' => ['bail', 'required', 'string', 'max:'.self::VISTA_NOME, new NomeScritto]]);
            $condivisa = $campi['condivisa'] ?? false;
            $this->tettoDelleViste($board, $chi['persona'], $condivisa);

            $id = self::id();
            $ora = now()->toImmutable()->startOfMillisecond();
            $this->viste[$id] = [
                'id' => $id, 'workspace' => $chi['workspace'], 'board' => $board, 'nome' => trim((string) $campi['nome']),
                'filtri' => $this->filtriDellaVista($campi['filtri'] ?? []), 'condivisa' => $condivisa,
                'creata_da' => $chi['persona'], 'creata_il' => $ora, 'aggiornata_il' => $ora,
            ];

            return [201, ['data' => $this->voceVista($this->viste[$id])], []];
        });
    }

    /**
     * board.board.viste.modifica (VisteController::modifica): nome, filtri (sostituiti per intero) o condivisione, come JSON Merge
     * Patch. La vista si cerca prima del corpo (404). Un corpo senza campi è 422 sul corpo intero; uno che non cambia niente non
     * scrive. Rendere condivisa una personale conta nel tetto delle condivise, renderla personale in quello personale dell'autore.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaVista(Request $richiesta, array $corpo, string $board, string $vista): array
    {
        $chi = $this->conPm($richiesta);
        $board = $this->boardDelPercorso($chi['workspace'], $board);
        $corrente = $this->vistaDelPercorso($board, $vista, $chi['persona']);
        $regole = [...$this->regoleDelleViste(), 'nome' => ['bail', 'filled', 'string', 'max:'.self::VISTA_NOME, new NomeScritto]];
        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($campi === []) {
            $ammessi = array_values(array_unique(array_map(fn (string $chiave) => explode('.', $chiave, 2)[0], array_keys($regole))));

            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', $ammessi)]), 'regola' => 'obbligatorio', 'pointer' => '#']]);
        }

        $cambi = [];

        if (array_key_exists('nome', $campi) && trim((string) $campi['nome']) !== $corrente['nome']) {
            $cambi['nome'] = trim((string) $campi['nome']);
        }

        if (array_key_exists('filtri', $campi) && ($filtri = $this->filtriDellaVista($campi['filtri'])) !== $corrente['filtri']) {
            $cambi['filtri'] = $filtri;
        }

        if (array_key_exists('condivisa', $campi) && $campi['condivisa'] !== $corrente['condivisa']) {
            $this->tettoDelleViste($board, $corrente['creata_da'], $campi['condivisa']);
            $cambi['condivisa'] = $campi['condivisa'];
        }

        if ($cambi !== []) {
            $this->viste[$vista] = [...$corrente, ...$cambi, 'aggiornata_il' => now()->toImmutable()->startOfMillisecond()];
        }

        return [200, ['data' => $this->voceVista($this->viste[$vista])]];
    }

    /**
     * board.board.viste.elimina (VisteController::elimina): toglie la vista, 204. Gli stessi permessi di modifica: una personale
     * di un altro è 404.
     *
     * @return array{int, null}
     */
    private function eliminaVista(Request $richiesta, string $board, string $vista): array
    {
        $chi = $this->conPm($richiesta);
        $board = $this->boardDelPercorso($chi['workspace'], $board);
        $this->vistaDelPercorso($board, $vista, $chi['persona']);
        unset($this->viste[$vista]);

        return [204, null];
    }

    /**
     * Il giro e la catena (Collegamenti::controlla): `$scheda` → `$aspettata` non chiude un giro (422 collegamento_circolare) e
     * non porta la catena oltre 20 collegamenti, a monte, più il nuovo, più a valle (422 catena_troppo_lunga, anche oltre 2.000
     * schede visitate). Si cammina a livelli; la catena è il cammino più lungo.
     */
    private function controllaLaCatena(string $scheda, string $aspettata): void
    {
        $visitate = 0;
        $valle = $this->profondita($aspettata, 'scheda', 'aspettata', $scheda, $visitate);
        $monte = $this->profondita($scheda, 'aspettata', 'scheda', null, $visitate);

        if ($monte + 1 + $valle > self::CATENA) {
            throw new Problema('catena_troppo_lunga');
        }
    }

    private function profondita(string $inizio, string $da, string $verso, ?string $cerca, int &$visitate): int
    {
        $livello = [$inizio];
        $profondita = 0;

        while (true) {
            $successivo = array_values(array_unique(array_map(
                fn (array $c) => $c[$verso],
                array_filter($this->collegamenti, fn (array $c) => in_array($c[$da], $livello, true)),
            )));

            if ($successivo === []) {
                return $profondita;
            }

            if ($cerca !== null && in_array($cerca, $successivo, true)) {
                throw new Problema('collegamento_circolare');
            }

            $visitate += count($successivo);
            $profondita++;

            if ($visitate > self::SCHEDE_VISITATE || $profondita > self::CATENA) {
                throw new Problema('catena_troppo_lunga');
            }

            $livello = $successivo;
        }
    }

    /**
     * accessi.crea (AccessiController::crea): l'accesso e il suo gettone, senza workspace. Il freno dell'email si conta
     * prima delle credenziali, e un accesso riuscito lo azzera.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaAccesso(array $corpo): array
    {
        $dati = $this->testi->valida($corpo, self::credenziali() + ['turnstile' => ['sometimes', 'nullable', 'string', 'max:'.self::LUNGHEZZA_TURNSTILE], 'dispositivo_id' => self::REGOLE_DISPOSITIVO] + self::regoleSfida());
        $email = self::normalizza($dati['email']);
        // Come il backoffice (#1447): la coppia (email, IP firmato) frena al sesto tentativo in un minuto. L'email: oltre il quinto è
        // 429, come prima; solo col gradino acceso (accendiGradinoAccessi(), l'interruttore ZR_ACCESSI_TURNSTILE del backoffice, spento di
        // default) il widget si chiede dal sesto al trentesimo tentativo (se Turnstile è acceso) e il 429 viene oltre il trentesimo.
        $coppia = 'accessi-ip:'.$email.':'.($this->ipFirmato ?? 'anonimo');
        $this->frena($coppia, self::FRENI['accessi_per_ip'], self::MINUTO);
        $freno = 'accessi:'.$email;
        $tentativi = $this->freni->hit($freno, self::MINUTO);

        if ($tentativi > self::FRENI[$this->gradinoAccessi ? 'accessi_massimo' : 'accessi']) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) $this->freni->availableIn($freno)]);
        }

        // La sfida (#4815) vale sempre, anche sotto il gradino: chi la porta la deve superare, e con lei il widget non si chiama.
        if (self::haLaSfida($dati['sfida'] ?? null)) {
            $this->controllaAntiRobot(null, $dati['sfida']);
        } elseif ($this->gradinoAccessi && $tentativi > self::FRENI['accessi']) {
            $this->controllaTurnstile($dati['turnstile'] ?? null);
        }

        $persona = $this->conCredenziali($email, $dati['password']);

        if ($persona === null || $this->persone[$persona]['email_verificata_il'] === null) {
            throw new Problema('credenziali_non_valide');
        }

        $this->freni->clear($freno);
        $this->freni->clear($coppia);
        $accesso = self::id();
        // Al millesimo, come il backoffice (datetime(3)): la scadenza scritta nella risposta è quella vera.
        $this->rifiutaSeSospeso($persona);
        $this->accessi[$accesso] = ['utente' => $persona, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'chiuso' => false, 'via' => 'password', ...$this->provenienzaDellaRichiesta()];

        return [201, ['data' => [
            'id' => $accesso,
            'creato_il' => self::iso($this->accessi[$accesso]['creato_il']),
            'gettone' => $this->emetti($accesso, null),
            ...($this->annullaLEliminazione($persona) ? ['eliminazione_annullata' => true] : []),
        ]]];
    }

    /**
     * accessi.provider.elenca (AccessiProviderController::elenca), senza gettone: i provider accesi, in ordine di slug, a
     * pagine. Il freno è uno solo per tutti e si conta prima del resto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaProvider(Request $richiesta): array
    {
        $this->frena('provider.elenca', self::FRENI['provider_elenco'], self::MINUTO);

        return $this->pagina($richiesta, 'accessi.provider.elenca', 'provider', array_map(fn (string $slug) => ['provider' => $slug], array_keys($this->provider)), fn (array $voce) => [$voce['provider']], fn (string $slug) => [$slug]);
    }

    /**
     * accessi.provider.autorizzazioni.crea (AccessiProviderController::autorizzazioniCrea), senza gettone e con il solo campo
     * facoltativo `ritorno` (`home`, di partenza, o `bookings`, #2623; il finto non sa quale client chiama, e li accetta tutti e due:
     * il backoffice vuole `bookings` dal client `bookings`): la partenza. I freni (in tutto, poi del provider) contano prima di tutto, anche per uno slug sconosciuto, che non apre un
     * conto per slug; un provider spento o sconosciuto è 404. Dà l'indirizzo del provider con lo stato e la sfida PKCE
     * (S256); il verificatore resta nel finto. Il `client_id` è `finto-<slug>`: nel backoffice lo mette l'.env.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaAutorizzazione(array $corpo, string $provider): array
    {
        $this->frena('provider.autorizzazioni:globale', self::FRENI['provider_globale'], self::MINUTO);

        if (! isset($this->provider[$provider])) {
            throw new Problema('non_trovato');
        }

        $this->frena('provider.autorizzazioni:'.$provider, self::FRENI['provider_partenza'], self::MINUTO);
        $ritorno = (string) ($this->testi->validaStretta($corpo, ['ritorno' => ['sometimes', 'bail', 'string', 'in:home,bookings']])['ritorno'] ?? 'home');

        return $this->emettiPartenza($provider, $ritorno);
    }

    /**
     * Lo stato, la sfida PKCE e l'indirizzo del provider: la partenza di chi entra e quella di chi collega un provider a un account
     * aperto (`$persona`, io.provider.autorizzazioni.crea). Il verificatore resta nel finto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function emettiPartenza(string $provider, string $ritorno, ?string $persona = null): array
    {
        $stato = self::base64url(random_bytes(32));
        $verificatore = self::base64url(random_bytes(32));
        // Al millesimo, come il backoffice: la scadenza scritta nella risposta è quella vera.
        $scade = now()->toImmutable()->addSeconds(self::SECONDI_DELLO_STATO);
        $this->partenze[$stato] = ['provider' => $provider, 'scade' => $scade, 'verificatore' => $verificatore, 'ritorno' => $ritorno] + ($persona === null ? [] : ['persona' => $persona]);

        $url = self::PROVIDER[$provider]['indirizzo'].'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => 'finto-'.$provider,
            'redirect_uri' => $ritorno === 'bookings' ? 'https://bookings.zeiras.com/accedi/'.$provider.'/ritorno' : 'https://app.zeiras.com/auth/'.$provider.'/callback',
            'scope' => self::PROVIDER[$provider]['scope'],
            'state' => $stato,
            'code_challenge' => self::base64url(hash('sha256', $verificatore, true)),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return [201, ['data' => ['url' => $url, 'stato' => $stato, 'scade_il' => self::iso($scade)]]];
    }

    /**
     * accessi.provider.crea (AccessiProviderController::crea, AccessoConProvider::entra), senza gettone: l'arrivo. Nell'ordine
     * del backoffice: i freni (in tutto, del provider, dello stato), il corpo, lo stato, che si consuma una volta sola e
     * anche se il resto non riesce (sconosciuto, scaduto, già usato o di un altro provider: 422 verifica_non_riuscita); poi
     * il provider, che non risponde (503) o rifiuta il codice (422), un profilo senza email valida (422 verifica_non_riuscita) e uno con
     * l'email che il provider non garantisce (422 email_del_provider_non_verificata). Un'identità
     * già collegata entra; un'email che ha un account lo collega (se l'email non era verificata lo diventa, e la password
     * di prima non vale più); un'email nuova fa nascere la persona, se ha accettato i termini (422 su `#/termini_accettati`) e,
     * solo con Facebook, se la registrazione la ammette (403). Risponde come accessi.crea: un accesso e il suo gettone, senza workspace,
     * più `workspace_id`: quello dell'invito accettato, null senza invito (#1679).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaAccessoDalProvider(array $corpo, string $provider): array
    {
        $this->frena('provider.crea:globale', self::FRENI['provider_arrivo_globale'], self::MINUTO);

        if (! isset($this->provider[$provider])) {
            throw new Problema('non_trovato');
        }

        $this->frena('provider.crea:'.$provider, self::FRENI['provider_arrivo'], self::MINUTO);
        $dati = $this->testi->validaStretta($corpo, [
            'codice' => ['required', 'string', 'max:2048'],
            'stato' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'termini_accettati' => ['sometimes', 'nullable', 'boolean'],
            'invito' => ['sometimes', 'nullable', 'string', 'regex:'.self::REGEX_CODICE_INVITO],
            'dispositivo_id' => self::REGOLE_DISPOSITIVO,
        ]);
        $invito = $dati['invito'] ?? null;
        $this->frena('provider.crea:stato:'.hash('sha256', (string) $dati['stato']), self::FRENI['provider_stato'], self::MINUTO);

        $partenza = $this->partenze[$dati['stato']] ?? null;
        unset($this->partenze[$dati['stato']]);

        if ($partenza === null || $partenza['scade']->lte(now()) || $partenza['provider'] !== $provider || isset($partenza['persona'])) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        if (isset($this->provider_guasti[$provider])) {
            throw new Problema('servizio_non_disponibile');
        }

        $profilo = $this->profili[$provider.'|'.$dati['codice']] ?? null;

        if ($profilo === null || ! $this->emailValida($profilo['email'])) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        // Facebook non garantisce mai l'email (#1587): un'identità già collegata, o scollegata, segue la strada di sempre (l'id è la prova);
        // una nuova resta in sospeso e il codice parte alla casella. Ogni altro provider: un'email che non garantisce è un codice suo (#1555),
        // uguale con e senza un account.
        if ($provider === 'facebook') {
            $chiave = $provider.'|'.$profilo['id'];

            if (! isset($this->identita[$chiave]) && ! isset($this->identitaScollegate[$chiave])) {
                return $this->sospendiArrivo($provider, $profilo, ($dati['termini_accettati'] ?? false) === true, $invito);
            }
        } elseif (! $profilo['verificata']) {
            throw new Problema('email_del_provider_non_verificata');
        }

        return $this->collegaDalProvider($provider, $profilo, ($dati['termini_accettati'] ?? false) === true, $invito, false);
    }

    /**
     * L'arrivo da Facebook che aspetta il codice (AccessoConProvider::sospendi): 202 col `sospeso`, un testo che da solo non fa entrare nessuno, e
     * il codice alla posta del finto (`ultimoCodice`). Non nasce né si collega nessuno, e la risposta non dipende da un account.
     *
     * @param  array{id: string, email: string, verificata: bool, nome: ?string}  $profilo
     * @return array{int, array<string, mixed>}
     */
    private function sospendiArrivo(string $provider, array $profilo, bool $termini, ?string $invito): array
    {
        $sospeso = self::base64url(random_bytes(32));
        $scade = now()->toImmutable()->addSeconds(self::SECONDI_DEL_SOSPESO);
        $email = self::normalizza($profilo['email']);
        $this->sospesi[$sospeso] = ['provider' => $provider, 'id' => $profilo['id'], 'email' => $profilo['email'], 'nome' => $profilo['nome'], 'termini' => $termini, 'invito' => $invito, 'scade' => $scade->getTimestamp()];
        $this->mandaCodiceDiAccesso($email);

        return [202, ['data' => ['sospeso' => $sospeso, 'scade_il' => self::iso($scade)]]];
    }

    /**
     * accessi.provider.conferme.crea (AccessiProviderController::confermeCrea, AccessoConProvider::conferma), senza gettone: il codice alla posta
     * chiude l'arrivo sospeso di Facebook. L'ordine del backoffice: il provider (404 se spento), il corpo, i freni (del sospeso, del provider), il
     * sospeso (sconosciuto, scaduto o di un altro provider: 422 verifica_non_riuscita), il codice (sbagliato, scaduto o esaurito: la stessa 422;
     * un tentativo sbagliato si conta), e solo a codice giusto la persona nasce o si collega come nell'arrivo di un provider che garantisce l'email.
     * Un rifiuto di quel passo (403, 422 sui termini) lascia il codice e il sospeso. Chi ha già un'identità Facebook viva con un altro id la
     * sostituisce: la vecchia è archiviata.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function confermaAccessoDalProvider(array $corpo, string $provider): array
    {
        if (! isset($this->provider[$provider])) {
            throw new Problema('non_trovato');
        }

        $dati = $this->testi->validaStretta($corpo, [
            'sospeso' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'codice' => ['required', 'string', 'digits:6'],
            'dispositivo_id' => self::REGOLE_DISPOSITIVO,
        ]);
        $this->frena('provider.conferme:sospeso:'.hash('sha256', (string) $dati['sospeso']), self::FRENI['provider_stato'], self::MINUTO);
        $this->frena('provider.conferme:'.$provider, self::FRENI['provider_arrivo'], self::MINUTO);

        $sospeso = $this->sospesi[$dati['sospeso']] ?? null;

        if ($sospeso === null || $sospeso['scade'] <= now()->getTimestamp() || $sospeso['provider'] !== $provider) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        $email = self::normalizza($sospeso['email']);
        $stato = $this->codiciDiAccesso[$email] ?? null;
        $errori = "errori-accesso-codice:{$email}";

        if ($stato === null || $stato['scade'] - now()->getTimestamp() <= 0 || $stato['tentativi'] >= self::TENTATIVI
            || $this->freni->tooManyAttempts($errori, self::ERRORI_AL_GIORNO)) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        if (! hash_equals($stato['codice'], $dati['codice'])) {
            $this->codiciDiAccesso[$email]['tentativi']++;
            $this->freni->hit($errori, 86400);

            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        $profilo = ['id' => $sospeso['id'], 'email' => $sospeso['email'], 'verificata' => true, 'nome' => $sospeso['nome']];
        $risposta = $this->collegaDalProvider($provider, $profilo, $sospeso['termini'], $sospeso['invito'], true);
        unset($this->codiciDiAccesso[$email], $this->sospesi[$dati['sospeso']]);

        return $risposta;
    }

    /**
     * Il resto dell'arrivo dal provider, quando l'email è garantita (dal provider o dal codice alla posta): l'identità già collegata entra, un'email
     * che ha un account lo collega, una nuova fa nascere la persona. `$sostituisci` (solo dopo il codice di Facebook, #1587): l'identità viva
     * della stessa persona con un altro id si archivia e al suo posto va la nuova.
     *
     * @param  array{id: string, email: string, verificata: bool, nome: ?string}  $profilo
     * @return array{int, array<string, mixed>}
     */
    private function collegaDalProvider(string $provider, array $profilo, bool $terminiAccettati, ?string $invito, bool $sostituisci): array
    {
        $dati = ['termini_accettati' => $terminiAccettati];
        $email = self::normalizza($profilo['email']);
        $persona = $this->identita[$provider.'|'.$profilo['id']] ?? null;
        $this->rifiutaSeSospeso($persona);

        // Un'identità scollegata (io.provider.elimina) è archiviata: scollegata, non fa entrare e non si ricollega da qui.
        if ($persona === null && isset($this->identitaScollegate[$provider.'|'.$profilo['id']])) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        if ($persona === null) {
            $persona = $this->conEmail($email);
            $this->rifiutaSeSospeso($persona);

            if ($persona === null) {
                // Google e LinkedIn fanno nascere la persona anche a registrazione chiusa (#1554); Facebook resta alla lista,
                // o all'invito di quell'email (#1657).
                if ($provider === 'facebook' && ($invito === null || $this->invitoVivo($invito, $email) === null) && ! $this->consente($email)) {
                    throw new Problema('registrazione_non_aperta');
                }

                if (($dati['termini_accettati'] ?? false) !== true) {
                    throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.accepted', ['attribute' => $this->testi->nome('termini_accettati')]), 'regola' => 'valore_non_ammesso', 'pointer' => '#/termini_accettati']]);
                }

                $this->controllaInvitoDelProvider($invito, $email, null);

                $persona = self::id();
                $this->persone[$persona] = [
                    'nome' => ($profilo['nome'] !== null ? NomeScritto::pulisci($profilo['nome'], 255) : null) ?? Str::before($email, '@'),
                    'cognome' => null,
                    'mansione' => null,
                    'telefono' => null,
                    'formato_data' => null,
                    'inizio_settimana' => null,
                    'tema' => null,
                    'foto_aggiornata_il' => null,
                    'creato_il' => now()->toImmutable()->startOfMillisecond(),
                    'email' => $email,
                    'email_verificata_il' => now()->toImmutable(),
                    'lingua' => 'it',
                    'fuso_orario' => 'Europe/Rome',
                    'password' => Str::random(64),
                ];
                $this->accettaIDocumentiInVigore($persona);
            } else {
                $this->controllaInvitoDelProvider($invito, $this->persone[$persona]['email'], $persona);

                if ($this->persone[$persona]['email_verificata_il'] === null) {
                    // Il provider ha provato che l'email è sua: chi scelse la password prima, magari un altro, non entra più.
                    $this->persone[$persona]['email_verificata_il'] = now()->toImmutable();
                    $this->persone[$persona]['password'] = Str::random(64);
                }
            }

            // Un'identità per provider e persona, anche scollegata: chi arriva con un altro id dello stesso provider non è chi si era collegato, salvo che
            // il codice alla posta l'abbia provato (`$sostituisci`): allora la viva si archivia e va la nuova.
            $viva = $sostituisci ? ($this->providerCollegati[$persona][$provider] ?? null) : null;

            if ($viva === null && array_filter($this->identitaScollegate, fn (string $chi, string $chiave) => $chi === $persona && str_starts_with($chiave, $provider.'|'), ARRAY_FILTER_USE_BOTH) !== []) {
                throw new Problema('verifica_non_riuscita', verifica: 'provider');
            }

            if ($viva !== null) {
                unset($this->identita[$viva['chiave']], $this->providerCollegati[$persona][$provider]);
                $this->identitaScollegate[$viva['chiave']] = $persona;
            }

            $this->registraIdentita($persona, $provider, $profilo['id']);
        } else {
            $this->controllaInvitoDelProvider($invito, $this->persone[$persona]['email'], $persona);
        }

        // L'invito (#1657): la persona entra nel workspace dell'invito nella stessa scrittura dell'accesso. Tutto è già controllato
        // sopra, prima di toccare lo stato: un invito che non vale non lascia né account né identità.
        $workspace = $invito !== null ? $this->accettaCodice($invito, $persona, 'provider') : null;

        $accesso = self::id();
        $this->rifiutaSeSospeso($persona);
        $this->accessi[$accesso] = ['utente' => $persona, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'chiuso' => false, 'via' => $provider, ...$this->provenienzaDellaRichiesta()];

        return [201, ['data' => [
            'id' => $accesso,
            'creato_il' => self::iso($this->accessi[$accesso]['creato_il']),
            'gettone' => $this->emetti($accesso, null),
            ...($this->annullaLEliminazione($persona) ? ['eliminazione_annullata' => true] : []),
            'workspace_id' => $workspace,
        ]]];
    }

    /**
     * Registra un'identità del provider come collegata alla persona (`identita`) con l'istante e l'ordine di nascita, che io.provider.elenca
     * legge. Una scollegata e rifatta ha un ordine nuovo; la sua traccia di «scollegata» non conta più per quella chiave.
     */
    private function registraIdentita(string $persona, string $provider, string $id): void
    {
        $chiave = $provider.'|'.$id;
        $this->identita[$chiave] = $persona;
        $this->providerCollegati[$persona][$provider] = ['ordine' => ++$this->ordineCollegamenti, 'chiave' => $chiave, 'collegato_il' => now()->toImmutable()->startOfMillisecond()];
        unset($this->identitaScollegate[$chiave]);
    }

    /**
     * La riga di un provider collegato (ProviderCollegato): lo slug e l'istante. Mai l'email né l'id del provider.
     *
     * @param  array{ordine: int, chiave: string, collegato_il: CarbonImmutable}  $collegamento
     * @return array{provider: string, collegato_il: string}
     */
    private static function voceProviderCollegato(string $provider, array $collegamento): array
    {
        return ['provider' => $provider, 'collegato_il' => self::iso($collegamento['collegato_il'])];
    }

    /**
     * io.provider.elenca (IoProviderController::elenca, #2868): i provider collegati alla persona del gettone, dal collegamento più
     * recente, a pagine. L'ordine di nascita non esce: la riga porta provider e collegato_il. Vale ogni gettone della persona.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaProviderCollegati(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $voci = [];

        foreach ($this->providerCollegati[$chi['persona']] ?? [] as $provider => $collegamento) {
            $voci[] = ['id' => sprintf('%010d', $collegamento['ordine'])] + self::voceProviderCollegato($provider, $collegamento);
        }

        [$stato, $corpo] = $this->pagina($richiesta, 'io.provider.elenca', 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id], dalPiuRecente: true);
        $corpo['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['id' => true]), $corpo['data']);

        return [$stato, $corpo];
    }

    /**
     * io.provider.autorizzazioni.crea (IoProviderController::autorizzazioniCrea): la partenza di chi collega un provider, col gettone e il solo campo
     * facoltativo `ritorno` (`home`: il finto non sa da quale client chiama); lo stato è legato alla persona. Il freno è della persona e conta prima del provider, che spento o sconosciuto è 404.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaAutorizzazioneCollegamento(Request $richiesta, array $corpo, string $provider): array
    {
        $chi = $this->autentica($richiesta);
        $this->frena('io-provider-partenza:'.$chi['persona'], self::FRENI['io_provider_partenza_per_persona'], self::ORA);

        if (! isset($this->provider[$provider])) {
            throw new Problema('non_trovato');
        }

        $ritorno = (string) ($this->testi->validaStretta($corpo, ['ritorno' => ['sometimes', 'bail', 'string', 'in:home']])['ritorno'] ?? 'home');

        return $this->emettiPartenza($provider, $ritorno, $chi['persona']);
    }

    /**
     * io.provider.crea (IoProviderController::crea, AccessoConProvider::collegaA): l'arrivo di chi collega un provider. Nell'ordine del
     * backoffice: il freno della persona, il provider (404), il corpo, il freno dello stato, lo stato (si consuma una volta sola; sconosciuto,
     * scaduto, già usato, di un altro provider, di un'altra persona o dell'accesso: 422 verifica_non_riuscita), il provider che non risponde (503)
     * o rifiuta il codice (422). L'email del profilo non conta. Già collegata alla stessa persona 200 senza scrivere; di un'altra 409
     * identita_gia_collegata; un altro account dello stesso provider già collegato 409 provider_gia_collegato; se no 201.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function collegaProvider(Request $richiesta, array $corpo, string $provider): array
    {
        $chi = $this->autentica($richiesta);
        $this->frena('io-provider-arrivo:'.$chi['persona'], self::FRENI['io_provider_arrivo_per_persona'], self::ORA);

        if (! isset($this->provider[$provider])) {
            throw new Problema('non_trovato');
        }

        $dati = $this->testi->validaStretta($corpo, [
            'codice' => ['required', 'string', 'max:2048'],
            'stato' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
        ]);
        $this->frena('provider.crea:stato:'.hash('sha256', (string) $dati['stato']), self::FRENI['provider_stato'], self::MINUTO);

        $partenza = $this->partenze[$dati['stato']] ?? null;
        unset($this->partenze[$dati['stato']]);

        if ($partenza === null || $partenza['scade']->lte(now()) || $partenza['provider'] !== $provider || ($partenza['persona'] ?? null) !== $chi['persona']) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        if (isset($this->provider_guasti[$provider])) {
            throw new Problema('servizio_non_disponibile');
        }

        $profilo = $this->profili[$provider.'|'.$dati['codice']] ?? null;

        if ($profilo === null) {
            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        $chiave = $provider.'|'.$profilo['id'];
        $di = $this->identita[$chiave] ?? null;

        if ($di !== null) {
            if ($di !== $chi['persona']) {
                throw new Problema('identita_gia_collegata');
            }

            return [200, ['data' => self::voceProviderCollegato($provider, $this->providerCollegati[$chi['persona']][$provider])]];
        }

        if (isset($this->providerCollegati[$chi['persona']][$provider])) {
            throw new Problema('provider_gia_collegato');
        }

        $this->registraIdentita($chi['persona'], $provider, $profilo['id']);

        return [201, ['data' => self::voceProviderCollegato($provider, $this->providerCollegati[$chi['persona']][$provider])]];
    }

    /**
     * io.provider.elimina (IoProviderController::elimina): scollega il provider, archiviando il collegamento: 204. Un provider che il finto
     * non conosce, o non collegato, è 404; vale anche per un provider spento. L'identità scollegata non fa più entrare (accessi.provider.crea).
     *
     * @return array{int, null}
     */
    private function scollegaProvider(Request $richiesta, string $provider): array
    {
        $chi = $this->autentica($richiesta);
        $this->frena('io-provider-elimina:'.$chi['persona'], self::FRENI['io_provider_elimina_per_persona'], self::ORA);

        if (! isset(self::PROVIDER[$provider]) || ! isset($this->providerCollegati[$chi['persona']][$provider])) {
            throw new Problema('non_trovato');
        }

        $chiave = $this->providerCollegati[$chi['persona']][$provider]['chiave'];
        unset($this->identita[$chiave], $this->providerCollegati[$chi['persona']][$provider]);
        $this->identitaScollegate[$chiave] = $chi['persona'];

        return [204, null];
    }

    /**
     * L'invito di un arrivo dal provider (AccessoConProvider::collega, Inviti::accetta), controllato prima di scrivere: nel
     * backoffice è una transazione, qui il controllo viene prima dello stato. Un invito sconosciuto, scaduto, revocato o di
     * un'altra email dà 422 verifica_non_riuscita; chi è già membro 409 gia_membro; un workspace pieno 409 limite_raggiunto; uno in eliminazione 409 workspace_in_eliminazione, che viene prima di gia_membro.
     * Senza invito non fa niente.
     */
    private function controllaInvitoDelProvider(?string $invito, string $email, ?string $persona): void
    {
        if ($invito === null) {
            return;
        }

        // Il blocco dei codici sbagliati viene prima di ogni lettura (#4166), e un codice che non vale conta una volta sola: uno sbagliato, un conto (Inviti::valido con `conta: false`, poi accetta).
        $this->controllaCodiciDiInvito($email);
        $id = $this->invitoVivo($invito, $email);

        if ($id === null) {
            $this->codiceDiInvitoSbagliato($email);

            throw new Problema('verifica_non_riuscita', verifica: 'provider');
        }

        $workspace = $this->inviti[$id]['workspace'];

        // Prima di far nascere la persona (#2044) e prima di gia_membro, come Inviti::accetta e accettaCodice().
        $this->rifiutaSeInEliminazione($workspace);

        if ($persona !== null && isset($this->membri[$workspace][$persona])) {
            throw new Problema('gia_membro');
        }

        $this->tettoDeiMembri($workspace);
    }

    /**
     * workspace.link.mostra (LinkController::mostra): lo stato del link del workspace, senza il codice; 404 se non c'è.
     * Proprietario e amministratore.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraLink(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);

        return [200, ['data' => $this->voceLink($this->links[$chi['workspace']] ?? throw new Problema('non_trovato'))]];
    }

    /**
     * workspace.link.crea (LinkController::crea): crea il link del workspace o lo rigenera, e lo dà col codice, una volta
     * sola. Il ruolo (403) prima del corpo, che non ha campi (422), poi i freni della persona e del workspace (429). Un
     * workspace ha un link solo: il vecchio smette di valere. Non accetta Idempotency-Key.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaLink(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $this->testi->validaStretta($corpo, []);

        $this->rifiutaSeInEliminazione($chi['workspace']);

        $this->frena('link-persona:'.$chi['persona'], self::FRENI['link_per_persona_al_giorno'], 86400);
        $this->frena('link-workspace:'.$chi['workspace'], self::FRENI['link_per_workspace'], self::ORA);

        $this->links[$chi['workspace']] = [
            'codice' => self::base64url(random_bytes(32)),
            'scade' => now()->toImmutable()->startOfMillisecond()->addDays(self::GIORNI_DEL_LINK),
            'massimi' => self::INGRESSI_DEL_LINK,
            'usati' => 0,
        ];

        return [201, ['data' => ['codice' => $this->links[$chi['workspace']]['codice']] + $this->voceLink($this->links[$chi['workspace']])], ['Location' => '/v1/workspace/link']];
    }

    /**
     * workspace.link.elimina (LinkController::elimina): spegne il link del workspace, il cui codice non vale più; 404 se non c'è.
     *
     * @return array{int, null}
     */
    private function eliminaLink(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);

        if (! isset($this->links[$chi['workspace']])) {
            throw new Problema('non_trovato');
        }

        unset($this->links[$chi['workspace']]);

        return [204, null];
    }

    /**
     * Accende i documenti legali (config/legale.php del backoffice): senza, come in produzione oggi, l'elenco è vuoto e nessuna
     * accettazione è possibile.
     *
     * @param  array<string, array{versione: string, in_vigore_dal: string, impronta: string}>  $documenti
     * @param  ?array{versione: string, in_vigore_dal: string, impronta: string}  $accordo  l'accordo sul trattamento dei dati (#1700): con
     *                                                                                      uno, io.workspace.crea e aziende.modifica lo vogliono accettato
     */
    public function documentiLegali(array $documenti, ?array $accordo = null): static
    {
        $this->documentiLegali = $documenti;
        $this->accordoLegale = $accordo;

        return $this;
    }

    /**
     * Accende i documenti «ospite» (config/legale.php, `ospiti`, #2478): chi nasce con accessi.codici.verifica.crea li accetta, e finché non
     * accetta un documento dei workspace li vede e li accetta soltanto quelli (Legale::ospite). Serve anche documentiLegali(): a interruttore spento
     * non c'è nessun documento.
     *
     * @param  array<string, array{versione: string, in_vigore_dal: string, impronta: string}>  $documenti
     */
    public function documentiOspite(array $documenti): static
    {
        $this->documentiOspite = $documenti;

        return $this;
    }

    /**
     * Il campo `accordo_trattamento_dati_da_accettare` di aziende.mostra e aziende.modifica (Legale::accordoAccettato, #1765): vero se c'è un
     * accordo in vigore e l'azienda non ne ha accettato la versione; falso con l'accordo spento.
     */
    private function accordoDaAccettare(string $azienda): bool
    {
        return $this->accordoLegale !== null && ! isset($this->accordiAccettati[$azienda][$this->accordoLegale['versione']]);
    }

    /**
     * Rifiuta con 422 sul campo dell'accordo (obbligatorio, con `accordo` accanto) se l'azienda deve accettare e il corpo non dice
     * `true` (Legale::richiediAccordo); dice se l'accettazione va scritta. Spento, o già accettata la versione in vigore: no.
     */
    private function richiediAccordo(?string $azienda, mixed $campo): bool
    {
        if ($this->accordoLegale === null || ($azienda !== null && isset($this->accordiAccettati[$azienda][$this->accordoLegale['versione']]))) {
            return false;
        }

        if ($campo !== true) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('validation.required', ['attribute' => $this->testi->nome('accordo_trattamento_dati_accettato')]),
                'regola' => 'obbligatorio',
                'pointer' => '#/accordo_trattamento_dati_accettato',
            ]], estensioni: ['accordo' => ['documento' => 'accordo-trattamento-dati', 'versione' => $this->accordoLegale['versione']]]);
        }

        return true;
    }

    /**
     * legale.documenti.elenca (LegaleController::documentiElenca): i documenti in vigore con, per la persona del gettone, se ha
     * accettato proprio la versione in vigore. Vuoto a interruttore spento.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaDocumentiLegali(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $elenco = [];

        foreach ($this->documentiDi($chi['persona']) as $documento => $dati) {
            $elenco[] = ['documento' => $documento, 'versione' => $dati['versione'], 'in_vigore_dal' => $dati['in_vigore_dal'], 'impronta' => $dati['impronta'],
                'accettato' => isset($this->accettazioni[$chi['persona']][$documento.'@'.$dati['versione']])];
        }

        return [200, ['data' => $elenco]];
    }

    /**
     * legale.accettazioni.elenca (LegaleController::accettazioniElenca, #2867): le accettazioni della persona del gettone, dalla più
     * recente, a pagine; anche di versioni non più in vigore e a interruttore spento. La posizione è l'ordine in cui sono nate (nel
     * backoffice l'id), e non esce: la riga porta documento, versione e accettata_il. Vale ogni gettone della persona.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAccettazioniLegali(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $voci = [];

        foreach (array_keys($this->accettazioni[$chi['persona']] ?? []) as $ordine => $chiave) {
            [$documento, $versione] = explode('@', $chiave, 2);
            $voci[] = ['id' => sprintf('%010d', $ordine), 'documento' => $documento, 'versione' => $versione, 'accettata_il' => $this->accettazioni[$chi['persona']][$chiave]];
        }

        [$stato, $corpo] = $this->pagina($richiesta, 'legale.accettazioni.elenca', 'id', $voci, fn (array $voce) => [$voce['id']], fn (string $id) => [$id], dalPiuRecente: true);
        $corpo['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['id' => true]), $corpo['data']);

        return [$stato, $corpo];
    }

    /**
     * legale.accettazioni.crea (LegaleController::accettazioniCrea): la persona del gettone accetta la versione in vigore di un
     * documento: 201 la prima volta, 200 con la stessa riga se la ripete. Un documento o una versione fuori vigore è 422. Un ospite
     * che accetta un documento dei workspace (#2574) vuole la registrazione aperta, l'email nella lista dei consentiti o un invito vivo
     * per quell'email: senza, 403 registrazione_non_aperta e nessuna accettazione.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function accettaDocumentoLegale(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);
        $documento = $corpo['documento'] ?? null;
        $ospite = $this->eUnOspite($chi['persona']);
        $documenti = $this->documentiLegali + ($ospite ? $this->documentiOspite : []);
        $versione = is_string($documento) ? ($documenti[$documento]['versione'] ?? null) : null;

        $campi = $this->testi->validaStretta($corpo, [
            'documento' => ['required', 'bail', 'string', Rule::in(array_keys($documenti))],
            'versione' => ['required', 'bail', 'string', Rule::in($versione === null ? [] : [$versione])],
        ]);
        $this->frena('legale-accettazioni:'.$chi['persona'], self::FRENI['legale_accettazioni_per_persona'], self::ORA);

        if ($ospite && isset($this->documentiLegali[$campi['documento']]) && ! $this->puoDiventareUtente($chi['persona'])) {
            throw new Problema('registrazione_non_aperta');
        }

        $chiave = $campi['documento'].'@'.$campi['versione'];
        $nuova = ! isset($this->accettazioni[$chi['persona']][$chiave]);
        $this->accettazioni[$chi['persona']][$chiave] ??= self::iso(now());

        return [$nuova ? 201 : 200, ['data' => ['documento' => $campi['documento'], 'versione' => $campi['versione'], 'accettata_il' => $this->accettazioni[$chi['persona']][$chiave]]]];
    }

    /**
     * moduli.interesse.elenca (ModuliInteresseController::elenca, #2869): le richieste di avviso al lancio della persona del gettone
     * (qualunque gettone suo), dalla più recente, a pagine. L'ordine di nascita non esce: la riga porta modulo e richiesto_il.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaModuliInteresse(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);

        [$stato, $corpo] = $this->pagina($richiesta, 'moduli.interesse.elenca', 'id', array_values($this->moduliInteresse[$chi['persona']] ?? []), fn (array $voce) => [$voce['id']], fn (string $id) => [$id], dalPiuRecente: true);
        $corpo['data'] = array_map(fn (array $voce) => array_diff_key($voce, ['id' => true]), $corpo['data']);

        return [$stato, $corpo];
    }

    /**
     * moduli.interesse.crea (ModuliInteresseController::crea): la persona del gettone chiede l'avviso per un modulo: 201 la prima volta,
     * 200 con la stessa riga se lo ripete. Un codice fuori forma è 404; la cinquantunesima richiesta viva è 409 limite_raggiunto (limite 50).
     *
     * @return array{int, array<string, mixed>}
     */
    private function chiediAvvisoModulo(Request $richiesta, string $modulo): array
    {
        $chi = $this->autentica($richiesta);
        $this->codiceDiModulo($modulo);
        $this->frena('moduli-interesse:'.$chi['persona'], self::FRENI['moduli_interesse_per_persona'], self::ORA);

        $nuova = ! isset($this->moduliInteresse[$chi['persona']][$modulo]);

        if ($nuova && count($this->moduliInteresse[$chi['persona']] ?? []) >= self::MODULI_INTERESSE_TETTO) {
            throw new Problema('limite_raggiunto', estensioni: ['limite' => self::MODULI_INTERESSE_TETTO], limite: 'moduli_interesse_per_persona');
        }

        $this->moduliInteresse[$chi['persona']][$modulo] ??= ['id' => sprintf('%010d', ++$this->ordineInteresse), 'modulo' => $modulo, 'richiesto_il' => self::iso(now())];

        return [$nuova ? 201 : 200, ['data' => ['modulo' => $modulo, 'richiesto_il' => $this->moduliInteresse[$chi['persona']][$modulo]['richiesto_il']]]];
    }

    /**
     * moduli.interesse.elimina (ModuliInteresseController::elimina): toglie la richiesta, 204; senza una richiesta viva, o per un codice
     * fuori forma, è 404.
     *
     * @return array{int, null}
     */
    private function togliAvvisoModulo(Request $richiesta, string $modulo): array
    {
        $chi = $this->autentica($richiesta);
        $this->codiceDiModulo($modulo);

        if (! isset($this->moduliInteresse[$chi['persona']][$modulo])) {
            throw new Problema('non_trovato');
        }

        unset($this->moduliInteresse[$chi['persona']][$modulo]);

        return [204, null];
    }

    /** Il codice di un modulo (ModuliInteresseController::CODICE): minuscole, cifre e trattini, fino a 40 caratteri, comincia con una lettera o una cifra. */
    private function codiceDiModulo(string $modulo): void
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $modulo) !== 1) {
            throw new Problema('non_trovato');
        }
    }

    /**
     * io.foto.modifica (IoFotoController::modifica, #2870): la foto della persona del gettone, `multipart/form-data` col solo campo `file`. Il finto non
     * ridisegna l'immagine: controlla il peso (2 MB), il formato (JPEG, PNG o WebP dai primi byte) e, per un PNG, il lato (6000 px) e i pixel totali (25 milioni, #3806), e tiene l'impronta
     * del file; `200` con `aggiornata_il`, che cresce di almeno un millisecondo a ogni sostituzione. Un campo di testo in più è `campo_estraneo`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function caricaFoto(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $this->frena('io-foto-modifica:'.$chi['persona'], self::FRENI['io_foto_modifica_per_persona'], self::ORA);

        $file = $this->fileDelForm($richiesta, 'regole.foto_peso');
        $errore = $this->erroreDellaFoto($file);

        if ($errore !== null) {
            throw new Problema('dati_non_validi', [$errore]);
        }

        $prima = $this->persone[$chi['persona']]['foto_aggiornata_il'];
        $ora = now()->toImmutable()->startOfMillisecond();
        $this->persone[$chi['persona']]['foto_aggiornata_il'] = $prima !== null && $ora->lte($prima) ? $prima->addMillisecond() : $ora;
        $this->foto[$chi['persona']] = ['etag' => hash('sha256', $file)];

        return [200, ['data' => ['aggiornata_il' => self::iso($this->persone[$chi['persona']]['foto_aggiornata_il'])]]];
    }

    /**
     * Il file di un corpo `multipart/form-data` col solo campo `file` (FileDelForm del backoffice): ogni altro campo è `campo_estraneo`; senza il file
     * è `obbligatorio`, o, per un corpo più pesante del tetto di 2 MB, `troppo_lungo` col testo di `$chiaveDelPeso`.
     */
    private function fileDelForm(Request $richiesta, string $chiaveDelPeso): string
    {
        $file = null;
        $errori = [];

        // PHP legge i campi e i file di un multipart solo in un POST: un PATCH multipart arriva senza niente, e il file «manca» (o, oltre il tetto di PHP, pesa troppo).
        $lette = $richiesta->method() === 'POST' && $richiesta->isMultipart() ? $richiesta->data() : [];

        foreach ($lette as $parte) {
            if (! is_array($parte) || ! isset($parte['name']) || $parte['name'] === '_method') {
                continue;
            }

            if ($parte['name'] === 'file' && isset($parte['filename'])) {
                $contenuto = $parte['contents'] ?? '';
                $file = is_resource($contenuto) ? (string) stream_get_contents($contenuto) : (string) $contenuto;

                continue;
            }

            $errori[] = ['detail' => $this->testi->testo('validation.prohibited', ['attribute' => $this->testi->nome((string) $parte['name'])]), 'regola' => 'campo_estraneo', 'pointer' => '#/'.$parte['name']];
        }

        if ($file === null) {
            $errori[] = strlen($richiesta->body()) > 2 * 1024 * 1024 + 65536
                ? ['detail' => $this->testi->testo($chiaveDelPeso), 'regola' => 'troppo_lungo', 'pointer' => '#/file']
                : ['detail' => $this->testi->testo('validation.required', ['attribute' => $this->testi->nome('file')]), 'regola' => 'obbligatorio', 'pointer' => '#/file'];
        }

        if ($errori !== [] || $file === null) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $file;
    }

    /**
     * Il primo rifiuto di un file di foto (FotoDellaPersona::riduci): più grande di 2 MB, di un formato che non è JPEG, PNG o WebP, o con un lato
     * oltre 6000 px o più di 25 milioni di pixel in tutto (letti solo da un PNG: il finto non apre un JPEG).
     *
     * @return array{detail: string, regola: string, pointer: string}|null
     */
    private function erroreDellaFoto(string $file): ?array
    {
        if (strlen($file) > 2 * 1024 * 1024) {
            return ['detail' => $this->testi->testo('regole.foto_peso'), 'regola' => 'troppo_lungo', 'pointer' => '#/file'];
        }

        $png = str_starts_with($file, "\x89PNG\r\n\x1a\n");
        $formato = str_starts_with($file, "\xFF\xD8\xFF") || $png || (str_starts_with($file, 'RIFF') && substr($file, 8, 4) === 'WEBP');

        if (! $formato) {
            return ['detail' => $this->testi->testo('regole.foto_formato'), 'regola' => 'formato', 'pointer' => '#/file'];
        }

        if ($png && strlen($file) >= 24) {
            /** @var array{larghezza: int, altezza: int} $lati */
            $lati = unpack('Nlarghezza/Naltezza', substr($file, 16, 8));

            if ($lati['larghezza'] > 6000 || $lati['altezza'] > 6000) {
                return ['detail' => $this->testi->testo('regole.foto_lato', ['lato' => 6000]), 'regola' => 'fuori_intervallo', 'pointer' => '#/file'];
            }

            if ($lati['larghezza'] * $lati['altezza'] > 25_000_000) {
                return ['detail' => $this->testi->testo('regole.immagine_pixel', ['megapixel' => 25.0]), 'regola' => 'fuori_intervallo', 'pointer' => '#/file'];
            }
        }

        return null;
    }

    /**
     * io.foto.elimina (IoFotoController::elimina): toglie la foto, 204 (`foto_aggiornata_il` torna null); senza una foto viva è 404 foto_assente.
     *
     * @return array{int, null}
     */
    private function togliFoto(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $this->frena('io-foto-elimina:'.$chi['persona'], self::FRENI['io_foto_elimina_per_persona'], self::ORA);

        if (! isset($this->foto[$chi['persona']])) {
            throw new Problema('foto_assente');
        }

        unset($this->foto[$chi['persona']]);
        $this->persone[$chi['persona']]['foto_aggiornata_il'] = null;

        return [204, null];
    }

    /**
     * io.foto.file.mostra (IoFotoController::fileMostra): il file della foto, `200` `image/webp` con l'ETag forte (l'impronta del file) e
     * `Cache-Control: max-age=300, private`; `If-None-Match` uguale (anche debole, o `*`) è 304 senza corpo. Senza foto 404 foto_assente.
     * Il corpo è un WebP minimo, lo stesso per tutti.
     *
     * @return array{0: int, 1: ?string, 2: array<string, string>}
     */
    private function leggiFoto(Request $richiesta): array
    {
        return $this->fileDellaFoto($richiesta, $this->autentica($richiesta)['persona']);
    }

    /**
     * workspace.membri.foto.mostra (MembriController::fotoMostra, #2983): il file della foto di un membro del workspace del gettone, come
     * io.foto.file.mostra. Chi non è membro di questo workspace è 404 foto_assente come chi non ha la foto: nessun oracolo fra workspace.
     *
     * @return array{0: int, 1: ?string, 2: array<string, string>}
     */
    private function leggiFotoDelMembro(Request $richiesta, string $persona): array
    {
        $workspace = $this->delWorkspace($richiesta);

        if (! isset($this->membri[$workspace][$persona])) {
            throw new Problema('foto_assente');
        }

        return $this->fileDellaFoto($richiesta, $persona);
    }

    /** @return array{0: int, 1: ?string, 2: array<string, string>} */
    private function fileDellaFoto(Request $richiesta, string $persona): array
    {
        $foto = $this->foto[$persona] ?? throw new Problema('foto_assente');
        $etag = '"'.$foto['etag'].'"';
        $header = ['ETag' => $etag, 'Cache-Control' => 'max-age=300, private', 'X-Content-Type-Options' => 'nosniff'];
        $chiesti = array_map(fn (string $voce) => preg_replace('#^W/#', '', trim($voce)), explode(',', self::header($richiesta, 'If-None-Match') ?? ''));

        if (in_array($etag, $chiesti, true) || in_array('*', $chiesti, true)) {
            return [304, null, $header];
        }

        return [200, base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==', true) ?: '', $header + ['Content-Type' => 'image/webp']];
    }

    /**
     * Se un ospite può diventare utente dei workspace (Legale::puoDiventareUtente, #2574): la registrazione aperta o l'email nella lista
     * dei consentiti (consente()), o un invito vivo per quell'email, di un workspace qualsiasi.
     */
    private function puoDiventareUtente(string $persona): bool
    {
        $email = $this->persone[$persona]['email'];

        return $this->consente($email)
            || array_filter($this->inviti, fn (array $invito) => $invito['email'] === $email && $invito['scade']->gt(now())) !== [];
    }

    /**
     * link.accettazione.crea (LinkController::accettazioneCrea, Link::accetta): la persona del gettone dell'accesso entra nel
     * workspace del link come membro (201, la forma Membro). Il gettone di un workspace è 403 prima del corpo; poi il freno
     * della persona (429); ogni rifiuto del link, anche per l'email non verificata, è la stessa 422 verifica_non_riuscita;
     * chi è già membro 409 senza consumare un ingresso; un workspace pieno 409 limite_raggiunto.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function accettaLink(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $codice = (string) $this->testi->validaStretta($corpo, ['codice' => ['required', 'string', 'max:255']])['codice'];
        $this->frena('link-accettazione:'.$chi['persona'], self::FRENI['link_accettazioni_per_persona'], self::ORA);

        $workspace = $this->linkDelCodice($codice);
        $persona = $this->persone[$chi['persona']];

        if ($workspace === null || $persona['email_verificata_il'] === null) {
            throw new Problema('verifica_non_riuscita', verifica: 'link');
        }

        $this->rifiutaSeInEliminazione($workspace);

        if (isset($this->membri[$workspace][$chi['persona']])) {
            throw new Problema('gia_membro');
        }

        $this->tettoDeiMembri($workspace);

        $this->links[$workspace]['usati']++;
        $this->entra($workspace, $chi['persona'], 'membro');

        return [201, ['data' => $this->voceMembro($workspace, $chi['persona'])]];
    }

    /**
     * link.verifica.crea (LinkController::verificaCrea), senza gettone: dice se il codice di un link d'invito vale ancora, con
     * un campo solo, `valido`, uguale per ogni link che non vale. Non consuma un ingresso e non scrive. La forma del codice (422
     * dati_non_validi sul pointer #/codice), poi il freno per codice (mai per IP), poi la lettura del link.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaLink(array $corpo): array
    {
        $codice = (string) $this->testi->validaStretta($corpo, ['codice' => ['required', 'bail', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/']])['codice'];
        $this->frena('link-verifica:'.hash('sha256', $codice), self::FRENI['link_verifiche_per_codice'], self::MINUTO);

        return [200, ['data' => ['valido' => $this->linkDelCodice($codice) !== null]]];
    }

    /**
     * inviti.verifica.crea (InvitiController::verificaCrea), senza gettone: dice a chi apre un invito per email se vale ancora e, se
     * vale, in quale workspace entra, con quale ruolo e chi l'ha invitato. Un invito che non vale (sconosciuto, scaduto, revocato,
     * accettato) è sempre `{"valido": false}`. La forma del codice (422 sul pointer #/codice), poi il freno per codice, poi la lettura;
     * mai un'email né un id. `azienda_nome` solo se diverso dal nome del workspace.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaInvito(array $corpo): array
    {
        // Il codice di 8 cifre (anche «4827 1950») vuole l'email dell'invito: da solo sarebbe indovinabile (#4166). Il codice lungo di prima la lascia facoltativa.
        $numerico = fn (): bool => is_string($corpo['codice'] ?? null) && self::eNumerico($corpo['codice']);
        $dati = $this->testi->validaStretta($corpo, [
            'codice' => ['required', 'bail', 'string', 'regex:'.self::REGEX_CODICE_INVITO],
            'email' => ['bail', Rule::requiredIf($numerico), 'nullable', 'string', 'max:254', 'email:rfc,filter'],
        ]);
        $codice = self::senzaSpazi((string) $dati['codice']);
        $email = isset($dati['email']) ? self::normalizza((string) $dati['email']) : null;
        $this->frena('inviti-verifica:'.hash('sha256', $codice), self::FRENI['inviti_verifiche_per_codice'], self::MINUTO);
        $this->controllaCodiciDiInvito($email);

        $id = $this->invitoDelCodice($codice, $email);
        $uno = $id === null ? null : $this->inviti[$id];
        $vivo = $uno !== null && $uno['scade']->gt(now());
        $invito = $vivo ? $uno : null;
        $workspace = $invito === null ? null : ($this->workspace[$invito['workspace']] ?? null);

        if ($invito === null || $workspace === null) {
            $this->codiceDiInvitoSbagliato($email);

            // Solo chi porta il codice di 8 cifre e l'email dell'invito scaduto, e non accettato, sa che è scaduto: a chiunque altro non si dice niente (G11).
            $scaduto = $uno !== null && ! $vivo && self::eNumerico($codice);

            return [200, ['data' => $scaduto ? ['valido' => false, 'motivo' => 'scaduto'] : ['valido' => false]]];
        }

        $azienda = $this->aziende[$workspace['azienda_id']] ?? null;
        $invitante = isset($invito['invitante']) ? ($this->persone[$invito['invitante']] ?? null) : null;

        return [200, ['data' => array_filter([
            'valido' => true,
            'workspace_nome' => $workspace['nome'],
            'azienda_nome' => $azienda !== null && $azienda !== $workspace['nome'] ? $azienda : null,
            'invitante_nome' => $invitante === null ? null : trim($invitante['nome'].' '.($invitante['cognome'] ?? '')),
            'ruolo' => $invito['ruolo'],
        ], fn (mixed $valore) => $valore !== null)]];
    }

    /**
     * io.inviti.verifica.crea (IoInvitiController::verificaCrea), col gettone di una persona, di qualunque specie: se è già membro del
     * workspace dell'invito (vivo o già accettato, da chiunque) `valido: false`, `gia_membro: true` e il workspace (id, slug, nome);
     * se l'invito vale e non è membro, quello di inviti.verifica.crea; ogni altro caso `{"valido": false}`. Il codice conta nel freno
     * dell'anonimo e la persona ha il suo. Di sola lettura.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaInvitoIo(Request $richiesta, array $corpo): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $codice = self::senzaSpazi((string) $this->testi->validaStretta($corpo, ['codice' => ['required', 'bail', 'string', 'regex:'.self::REGEX_CODICE_INVITO]])['codice']);
        $this->frena('inviti-verifica:'.hash('sha256', $codice), self::FRENI['inviti_verifiche_per_codice'], self::MINUTO);
        $this->frena('io-inviti-verifica:'.$persona, self::FRENI['io_inviti_verifiche_per_persona'], self::MINUTO);

        // Il blocco dei codici sbagliati (#4166): l'email è quella del gettone, mai una dichiarata dal corpo; un codice di 8 cifre vale solo per l'email dell'invito.
        $email = $this->persone[$persona]['email'];
        $this->controllaCodiciDiInvito($email);

        $id = $this->invitoDelCodice($codice, $email);
        $vivo = $id !== null && $this->inviti[$id]['scade']->gt(now());
        $impronta = hash('sha256', $codice);
        $accettato = $this->invitiAccettati[$impronta] ?? null;

        if ($accettato !== null && self::eNumerico($codice) && ($this->emailInvitiAccettati[$impronta] ?? null) !== $email) {
            $accettato = null;
        }

        $workspace = $id !== null ? $this->inviti[$id]['workspace'] : $accettato;

        if ($workspace === null || ! isset($this->workspace[$workspace])) {
            $this->codiceDiInvitoSbagliato($email);

            return [200, ['data' => ['valido' => false]]];
        }

        if (isset($this->membri[$workspace][$persona]) && ($vivo || $id === null)) {
            return [200, ['data' => [
                'valido' => false,
                'gia_membro' => true,
                'workspace' => ['id' => $workspace, 'slug' => $this->workspace[$workspace]['slug'], 'nome' => $this->workspace[$workspace]['nome']],
            ]]];
        }

        if (! $vivo) {
            $this->codiceDiInvitoSbagliato($email);

            return [200, ['data' => ['valido' => false]]];
        }

        $invito = $this->inviti[$id];
        $azienda = $this->aziende[$this->workspace[$workspace]['azienda_id']] ?? null;
        $invitante = isset($invito['invitante']) ? ($this->persone[$invito['invitante']] ?? null) : null;

        return [200, ['data' => array_filter([
            'valido' => true,
            'workspace_nome' => $this->workspace[$workspace]['nome'],
            'azienda_nome' => $azienda !== null && $azienda !== $this->workspace[$workspace]['nome'] ? $azienda : null,
            'invitante_nome' => $invitante === null ? null : trim($invitante['nome'].' '.($invitante['cognome'] ?? '')),
            'ruolo' => $invito['ruolo'],
        ], fn (mixed $valore) => $valore !== null)]];
    }

    /** Il workspace del link che ha questo codice, se è vivo (non scaduto, con ingressi liberi): null se no (Link::valido). */
    private function linkDelCodice(#[SensitiveParameter] string $codice): ?string
    {
        foreach ($this->links as $workspace => $link) {
            if (hash_equals($link['codice'], $codice) && $link['scade']->gt(now()) && $link['usati'] < $link['massimi']) {
                return $workspace;
            }
        }

        return null;
    }

    /**
     * Un link come lo dà il backoffice (Forme::link): mai il codice.
     *
     * @param  array{codice: string, scade: CarbonImmutable, massimi: int, usati: int}  $link
     * @return array{scade_il: string, ingressi_massimi: int, ingressi_usati: int}
     */
    private function voceLink(array $link): array
    {
        return ['scade_il' => self::iso($link['scade']), 'ingressi_massimi' => $link['massimi'], 'ingressi_usati' => $link['usati']];
    }

    /** Se l'email passa le regole di Utente::REGOLE_EMAIL del backoffice. */
    private function emailValida(string $email): bool
    {
        try {
            $this->testi->valida(['email' => $email], ['email' => self::REGOLE_EMAIL]);
        } catch (Problema) {
            return false;
        }

        return true;
    }

    /**
     * accessi.elimina (AccessiController::elimina): chiude un accesso della persona del gettone, e con lui i suoi gettoni.
     * Un accesso di un'altra persona, o già chiuso, è 404 come uno che non esiste.
     *
     * @return array{int, null}
     */
    private function eliminaAccesso(Request $richiesta, string $accesso): array
    {
        $chi = $this->autentica($richiesta);
        $riga = $this->accessi[$accesso] ?? null;

        if ($riga === null || $riga['utente'] !== $chi['persona'] || $riga['chiuso']) {
            throw new Problema('non_trovato');
        }

        $this->accessi[$accesso]['chiuso'] = true;

        return [204, null];
    }

    /**
     * accessi.corrente.elimina (AccessiController::eliminaCorrente): chiude l'accesso da cui discende il gettone che chiama,
     * senza id. Da lì ogni suo gettone è 401 gettone_non_valido (la guardia lo guarda a ogni chiamata, anche una seconda
     * uscita); un altro accesso della stessa persona resta.
     *
     * @return array{int, null}
     */
    private function eliminaAccessoCorrente(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $gettone = (string) self::gettoneDi($richiesta);

        // Il «Termina» dell'assistenza (#2914): chiude l'assistenza e il suo accesso, gli altri accessi della persona restano.
        if (($this->gettoni[$gettone]['tipo'] ?? null) === 'assistenza') {
            $assistenza = $this->assistenzaDelLAccesso($chi['accesso']);

            if ($assistenza !== null) {
                $this->chiudiLAssistenza($assistenza['id']);
            }

            return [204, null];
        }

        // Il gettone ristretto del cliente (#3304) esce chiudendo solo se stesso: l'accesso è di zr-home e resta aperto.
        if (($this->gettoni[$gettone]['tipo'] ?? null) === 'cliente') {
            unset($this->gettoni[$gettone]);

            return [204, null];
        }

        $this->accessi[$chi['accesso']]['chiuso'] = true;

        return [204, null];
    }

    /**
     * accessi.elenca (AccessiController::elenca, #1956): gli accessi aperti della persona del gettone, dal più recente, a pagine
     * col solo id. Aperto è non chiuso e non scaduto (12 ore dalla nascita, come i gettoni). `provider` è la via con cui è nato
     * l'accesso (`password` o lo slug del provider), `corrente` quello del gettone che chiama. Vale ogni gettone della persona.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAccessi(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $voci = [];

        foreach ($this->accessi as $id => $riga) {
            // L'accesso di un «Accedi come» (#2914) non è della persona: non lo vede.
            if ($riga['utente'] === $chi['persona'] && ($riga['via'] ?? null) !== 'assistenza' && ! $riga['chiuso'] && $this->scadenza($riga)->gt(now()->startOfMillisecond())) {
                $voci[] = [
                    'id' => $id,
                    'creato_il' => self::iso($riga['creato_il']),
                    'provider' => $riga['via'] ?? null,
                    'corrente' => $id === $chi['accesso'],
                    ...self::provenienzaInElenco($riga),
                ];
            }
        }

        // Il cursore porta l'id dell'ultimo accesso, che nel frattempo può essersi chiuso: la posizione è l'id stesso.
        return $this->pagina($richiesta, 'accessi.elenca', 'id', $voci, fn (array $accesso) => [$accesso['id']], fn (string $id) => [$id], dalPiuRecente: true);
    }

    /**
     * accessi.altri.elimina (AccessiController::eliminaAltri, #1957): «Esci ovunque». Chiude ogni accesso aperto della persona del
     * gettone tranne quello da cui discende il gettone che chiama; nessun altro accesso aperto è 204 lo stesso. Gli accessi di
     * un'altra persona non si toccano.
     *
     * @return array{int, null}
     */
    private function eliminaAltriAccessi(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);

        foreach ($this->accessi as $id => $riga) {
            if ($riga['utente'] === $chi['persona'] && $id !== $chi['accesso']) {
                $this->accessi[$id]['chiuso'] = true;
            }
        }

        return [204, null];
    }

    /**
     * gettoni.crea (GettoniController::crea): il gettone di un workspace della persona, dallo stesso accesso. Al gettone
     * di un workspace 403, prima del corpo; un workspace non suo è lo stesso 422 di uno che non esiste.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaGettone(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $workspace = $this->testi->valida($corpo, ['workspace_id' => ['required', 'string']])['workspace_id'];

        if (! isset($this->membri[$workspace][$chi['persona']]) || isset($this->eliminazioni[$workspace])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.workspace_non_tuo'), 'regola' => 'non_trovato', 'pointer' => '#/workspace_id']]);
        }

        // Un workspace sospeso dallo staff (#3261) non fa nascere gettoni.
        if (isset($this->sospensioniWorkspace[$workspace])) {
            throw new Problema('workspace_sospeso');
        }

        // Il freno è della persona, con qualunque suo gettone, e si conta dopo il controllo del membro.
        $this->frena('gettoni:'.$chi['persona'], self::FRENI['gettoni'], self::ORA);

        return [201, ['data' => $this->emetti($chi['accesso'], $workspace)]];
    }

    /**
     * utenti.crea (UtentiController::crea): 202 con l'email, la stessa risposta per un'email nuova e per una che ha già un
     * account, che non cambia. Nell'ordine del backoffice: l'email, il suo freno, l'invito, Turnstile, la lista dei
     * consentiti, poi il resto. La persona nuova nasce con l'email da verificare, i valori predefiniti del backoffice e il
     * primo codice; con un `invito` valido per quell'email (uno per un'altra, scaduto, revocato o sconosciuto è 422
     * verifica_non_riuscita) nasce con l'email già verificata, senza codice, ed entra nel workspace dell'invito. Per
     * un'email che ha già un account l'invito non si accetta: lo accetta la persona, con inviti.accettazione.crea.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaUtente(array $corpo): array
    {
        $email = self::normalizza($this->testi->valida($corpo, ['email' => self::REGOLE_EMAIL])['email']);
        $this->frena('registrazioni:'.$email, self::FRENI['registrazioni'], self::MINUTO);
        // Il codice di un invito, se c'è: dal corpo come ogni campo. Il controllo Turnstile viene prima dell'invito (G48): con
        // l'obbligo acceso (accendiTurnstileSullInvito()) un invito senza la risposta del widget rimbalza uguale che sia vero
        // o falso. Spento, l'invito è una scorciatoia: si controlla solo se la risposta c'è. Senza invito, come sempre.
        $porte = $this->testi->valida($corpo, [
            'invito' => ['sometimes', 'nullable', 'string', 'max:255'],
            'link' => ['sometimes', 'nullable', 'string', 'max:255', 'prohibits:invito'],
        ] + self::regoleSfida());
        $invito = $porte['invito'] ?? null;
        $link = $porte['link'] ?? null;
        // Dal corpo pulito come lo legge il backoffice, dopo TrimStrings e ConvertEmptyStringsToNull.
        $turnstile = Testi::pulisci($corpo)['turnstile'] ?? null;

        $sfida = $porte['sfida'] ?? null;

        if ($link !== null || $invito === null || $this->invitoTurnstile || (is_string($turnstile) && $turnstile !== '') || self::haLaSfida($sfida)) {
            $this->controllaAntiRobot($turnstile, $sfida);
        }

        // Un invito per un'altra email, scaduto, revocato o sconosciuto è la stessa 422.
        if ($invito !== null) {
            // Prima il blocco dei codici sbagliati (429 troppi_codici_invito), poi un codice che non vale conta fra i 5 della sua email e del suo IP (#4166, Inviti::valido).
            $this->controllaCodiciDiInvito($email);

            if ($this->invitoVivo($invito, $email) === null) {
                $this->codiceDiInvitoSbagliato($email);

                throw new Problema('verifica_non_riuscita', verifica: 'registrazione');
            }
        }

        // L'invito sostituisce la lista dei consentiti: chi ha il codice è stato scelto.
        if ($invito === null && $link === null && ! $this->consente($email)) {
            throw new Problema('registrazione_non_aperta');
        }

        // Password::min(12)->uncompromised() del backoffice: la lunghezza, e la password trapelata al posto di HIBP.
        $dati = $this->testi->valida($corpo, [
            'password' => ['required', 'string', new SenzaCarattereNullo, 'min:12', function (string $campo, mixed $valore, Closure $fail) {
                if ($valore === self::PASSWORD_TRAPELATA) {
                    $this->testi->dichiara($campo, 'valore_non_ammesso');
                    $fail('validation.password.uncompromised')->translate();
                }
            }],
            'nome' => ['sometimes', 'nullable', 'string', 'max:255', new NomeScritto],
            'lingua' => ['sometimes', 'nullable', 'string', Rule::in(Testi::LINGUE)],
            'fuso_orario' => ['sometimes', 'nullable', 'string', 'timezone:all'],
            'termini_accettati' => ['required', 'boolean', 'accepted'],
            // La risposta del widget come la dichiara il contratto, anche a Turnstile spento; per ultima, come nel backoffice.
            'turnstile' => ['sometimes', 'nullable', 'string', 'max:'.self::LUNGHEZZA_TURNSTILE],
            'invito' => ['sometimes', 'nullable', 'string', 'max:255'],
            'link' => ['sometimes', 'nullable', 'string', 'max:255'],
        ] + self::regoleSfida());

        // Un link che non vale, a registrazione chiusa, risponde come uno vero senza far nascere niente (UtentiController).
        if ($link !== null && $this->linkDelCodice($link) === null && ! $this->consente($email)) {
            return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
        }

        if ($this->conEmail($email) === null) {
            // Nel backoffice è una transazione: un workspace al tetto dà 409 e la persona non nasce.
            if ($invito !== null) {
                $workspace = $this->inviti[$this->invitoDelCodice($invito, $email) ?? '']['workspace'] ?? '';
                // Un workspace in eliminazione non accoglie nessuno (#2259), nemmeno una persona che nasce con l'invito (#2044).
                $this->rifiutaSeInEliminazione($workspace);
                $this->tettoDeiMembri($workspace);
            }

            $id = self::id();
            $this->persone[$id] = [
                'nome' => $dati['nome'] ?? Str::before($email, '@'),
                'cognome' => null,
                'mansione' => null,
                'telefono' => null,
                'formato_data' => null,
                'inizio_settimana' => null,
                'tema' => null,
                'foto_aggiornata_il' => null,
                'creato_il' => now()->toImmutable()->startOfMillisecond(),
                'email' => $email,
                // L'invito è arrivato a quell'indirizzo: la persona che lo accetta ha già verificato l'email.
                'email_verificata_il' => $invito === null ? null : now()->toImmutable(),
                // La predefinita di config/lingue.php del backoffice, e il fuso di chi non lo sceglie.
                'lingua' => $dati['lingua'] ?? 'it',
                'fuso_orario' => $dati['fuso_orario'] ?? 'Europe/Rome',
                'password' => $dati['password'],
            ];
            $this->accettaIDocumentiInVigore($id);

            if ($invito === null) {
                $this->chiediCodice($id);
            } else {
                $this->accettaCodice($invito, $id, 'registrazione');
            }
        }

        return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
    }

    /**
     * `sfide.crea` (#4815): una somma da mostrare alla persona al posto del widget. L'id è un ULID, la risposta giusta non esce mai;
     * `scade_il` è a cinque minuti, ma il finto non fa passare il tempo: una sfida si perde solo consumandola.
     *
     * @return array{int, array<string, mixed>}
     */
    private function creaSfida(): array
    {
        $a = random_int(2, 9);
        $b = random_int(2, 9);
        $id = self::id();
        $this->sfide[$id] = ['risposta' => (string) ($a + $b), 'errori' => 0];

        return [201, ['data' => [
            'id' => $id,
            'domanda' => $this->testi->testo('sfide.domanda', ['a' => $a, 'b' => $b]),
            'scade_il' => CarbonImmutable::now()->addSeconds(300)->utc()->format('Y-m-d\TH:i:s\Z'),
        ]]];
    }

    /** Se il corpo porta una sfida (#4815): un oggetto con id e risposta stringhe. */
    private static function haLaSfida(mixed $sfida): bool
    {
        return is_array($sfida) && is_string($sfida['id'] ?? null) && is_string($sfida['risposta'] ?? null);
    }

    /**
     * Le regole del campo `sfida`, come AntiRobot::regole del backoffice.
     *
     * @return array<string, list<string>>
     */
    private static function regoleSfida(): array
    {
        return [
            'sfida' => ['sometimes', 'nullable', 'array'],
            'sfida.id' => ['required_with:sfida', 'string', 'size:26'],
            'sfida.risposta' => ['required_with:sfida', 'string', 'max:32'],
        ];
    }

    /**
     * Il controllo anti-robot come AntiRobot::controlla: con una sfida vale solo lei, e il widget non si interroga, anche a Turnstile
     * spento. Giusta, la sfida si consuma; sbagliata è 422 sfida_non_valida su `#/sfida` e alla terza si consuma; scaduta, consumata o
     * mai esistita è 422 sfida_scaduta, uguale nei tre casi.
     */
    private function controllaAntiRobot(mixed $turnstile, mixed $sfida): void
    {
        if (! self::haLaSfida($sfida)) {
            $this->controllaTurnstile($turnstile);

            return;
        }

        $id = (string) $sfida['id'];

        if (! isset($this->sfide[$id])) {
            throw new Problema('sfida_scaduta');
        }

        if (hash_equals($this->sfide[$id]['risposta'], trim((string) $sfida['risposta']))) {
            unset($this->sfide[$id]);

            return;
        }

        if (++$this->sfide[$id]['errori'] >= 3) {
            unset($this->sfide[$id]);
        }

        throw new Problema('sfida_non_valida', [['detail' => $this->testi->testo('errori.sfida_non_valida.detail'), 'regola' => 'non_valida', 'pointer' => '#/sfida']]);
    }

    /**
     * Turnstile come il backoffice (Turnstile::controlla): spento, niente. Acceso, una risposta assente, vuota, che non è
     * una stringa o è troppo lunga è 422 turnstile_non_valido, e Cloudflare passa solo TURNSTILE_VALIDO; guasto, la
     * risposta ben formata arriva a un Cloudflare che non risponde, 503 turnstile_non_disponibile.
     */
    private function controllaTurnstile(mixed $risposta): void
    {
        if ($this->turnstile === null) {
            return;
        }

        if (! is_string($risposta) || $risposta === '' || mb_strlen($risposta) > self::LUNGHEZZA_TURNSTILE) {
            throw new Problema('turnstile_non_valido');
        }

        if ($this->turnstile === 'guasto') {
            throw new Problema('turnstile_non_disponibile');
        }

        if ($risposta !== self::TURNSTILE_VALIDO) {
            throw new Problema('turnstile_non_valido');
        }
    }

    /**
     * La lista dei consentiti (RegistrazioneConsentita::consente): aperta e con Turnstile acceso, ogni email; altrimenti
     * un'email intera della lista o il suo dominio dopo «@», per uguaglianza.
     */
    private function consente(string $email): bool
    {
        if ($this->aperta && $this->turnstile !== null) {
            return true;
        }

        $dominio = Str::afterLast($email, '@');

        foreach ($this->consentiti as $voce) {
            if ($voce !== '' && (str_starts_with($voce, '@') ? $dominio === substr($voce, 1) : $email === $voce)) {
                return true;
            }
        }

        return false;
    }

    /**
     * io.email.codice.crea (CodiciEmailController::crea): 202 con l'email, la stessa risposta in ogni caso. Il codice
     * parte solo a email e password di una persona da verificare, e se i freni degli invii lo ammettono.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaCodice(array $corpo): array
    {
        $dati = $this->testi->valida($corpo, self::credenziali());
        $email = self::normalizza($dati['email']);
        $this->frena('codici:'.$email, self::FRENI['codici'], self::MINUTO);

        $persona = $this->conCredenziali($email, $dati['password']);

        if ($persona !== null && $this->persone[$persona]['email_verificata_il'] === null) {
            $this->chiediCodice($persona);
        }

        return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
    }

    /**
     * io.email.verifica.crea (VerificheEmailController::crea): 200 con la persona verificata a email, password e codice
     * giusti; ogni altra richiesta è lo stesso 422. Un tentativo sul codice si conta solo con la password giusta.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaEmail(array $corpo): array
    {
        $dati = $this->testi->valida($corpo, self::credenziali() + ['codice' => ['required', 'string', 'digits:6']]);
        $email = self::normalizza($dati['email']);
        $this->frena('verifiche:'.$email, self::FRENI['verifiche'], self::MINUTO);

        $persona = $this->conCredenziali($email, $dati['password']);

        if ($persona === null || $this->persone[$persona]['email_verificata_il'] !== null || ! $this->provaCodice($persona, $dati['codice'])) {
            throw new Problema('verifica_non_riuscita', verifica: 'email');
        }

        return [200, ['data' => $this->utente($persona)]];
    }

    /**
     * io.mostra (IoController::mostra): la persona del gettone e, col gettone di un workspace, quel workspace, il
     * ruolo della persona lì, letto a questa chiamata, e le sue notifiche non lette (#1260): il finto non ha
     * notifiche, quindi è sempre 0 con un workspace, null senza, come `workspace` e `ruolo`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraIo(Request $richiesta): array
    {
        return [200, ['data' => $this->io($this->autentica($richiesta))]];
    }

    /**
     * La forma di io.mostra (Forme::io), per la persona e il workspace del gettone: anche la risposta di io.modifica.
     *
     * @param  array{persona: string, workspace: ?string}  $chi
     * @return array<string, mixed>
     */
    private function io(array $chi): array
    {
        $workspace = $chi['workspace'];

        return [
            'utente' => $this->utente($chi['persona']),
            'workspace' => $workspace === null ? null : $this->workspace[$workspace],
            'ruolo' => $workspace === null ? null : $this->membri[$workspace][$chi['persona']],
            'notifiche_non_lette' => count(array_filter($this->notifiche, fn (array $notifica) => $this->notificaDelGettone($notifica, $chi) && $notifica['letta_il'] === null)),
            'primi_passi_nascosti' => $workspace === null ? null : ($this->primiPassiNascosti[$workspace][$chi['persona']] ?? false),
            'moduli' => $workspace === null ? null : $this->moduliDellaPersona($this->membri[$workspace][$chi['persona']]),
            'puo_creare' => $workspace === null ? null : $this->puoCreare($workspace, $this->membri[$workspace][$chi['persona']]),
        ];
    }

    /**
     * I codici delle cose che la persona crea nel CRM del workspace (App\Crm\PuoCreare::per): null senza workspace (il chiamante), lista vuota per
     * l'ospite o con l'app `crm` spenta, i sette dei membri o i dieci di chi gestisce, nell'ordine del backoffice. Il finto non ha le concessioni dei
     * moduli: un membro ha il modulo `crm`, come per `moduli`.
     *
     * @return list<string>
     */
    private function puoCreare(string $workspace, string $ruolo): array
    {
        if ($ruolo === 'ospite' || ! $this->appAttiva($workspace, 'crm')) {
            return [];
        }

        $codici = ['persona', 'organizzazione', 'trattativa', 'attivita', 'preventivo', 'nota', 'documento'];

        return in_array($ruolo, ['proprietario', 'amministratore'], true) ? [...$codici, 'acquisto', 'fattura', 'catalogo'] : $codici;
    }

    /**
     * I codici dei moduli che la persona ha nel workspace (IoController::moduliDellaPersona, in ordine): le app del catalogo e `business` al proprietario e
     * agli amministratori; a un membro le app, senza `business` (concesso di default solo a loro: il finto non ha le concessioni); a un ospite le app di OSPITE_APP.
     *
     * @return list<string>
     */
    private function moduliDellaPersona(string $ruolo): array
    {
        if ($ruolo === 'ospite') {
            return self::OSPITE_APP;
        }

        // `business` (Amministrazione) non è concesso di default ai membri: lo hanno il proprietario e gli amministratori, o chi se lo vede dare.
        $codici = array_values(array_diff(array_keys(self::CATALOGO), ['business']));

        if (in_array($ruolo, ['proprietario', 'amministratore'], true)) {
            $codici[] = 'business';
        }

        sort($codici);

        return $codici;
    }

    /**
     * io.notifiche.elenca (IoNotificheController::elenca): le notifiche della persona del gettone in questo workspace, più
     * recenti prima (ultima_azione_il e id decrescenti, backoffice #1862). Il cursore porta l'id, e la posizione si rilegge fra le
     * notifiche del workspace, di chiunque: il finto non accorpa, e le posizioni non si muovono durante lo sfoglio. Il gettone
     * dell'accesso, senza workspace, ha le sole notifiche da cliente della persona, in ogni workspace (#3323).
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaNotifiche(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $voci = array_values(array_filter($this->notifiche, fn (array $notifica) => $this->notificaDelGettone($notifica, $chi)));
        $posizione = fn (array $notifica) => [self::iso($notifica['ultima_azione_il']), $notifica['id']];

        return $this->pagina($richiesta, 'io.notifiche.elenca', 'id', array_map($this->voceNotifica(...), $voci),
            fn (array $voce) => [$voce['ultima_azione_il'], $voce['id']],
            fn (string $id) => isset($this->notifiche[$id]) && $this->notificaDelGettone($this->notifiche[$id], $chi, false) ? $posizione($this->notifiche[$id]) : null,
            dalPiuRecente: true);
    }

    /** I tipi delle notifiche da cliente (Notifica::DA_CLIENTE del backoffice, #3323): per la persona che ha prenotato, non un membro. */
    private const NOTIFICHE_DA_CLIENTE = ['bookings.cliente.prenotazione.confermata', 'bookings.cliente.prenotazione.spostata', 'bookings.cliente.prenotazione.annullata', 'bookings.cliente.prenotazione.promemoria'];

    /**
     * La notifica la vede questo gettone? Col gettone di un workspace le sue notifiche di quel workspace, meno quelle da cliente; senza workspace (l'accesso)
     * le sole da cliente, in ogni workspace (IoNotificheController::dellaPersona). `$dellaPersona` falso: nel cursore non conta di chi è.
     *
     * @param  array<string, mixed>  $notifica
     * @param  array<string, mixed>  $chi
     */
    private function notificaDelGettone(array $notifica, array $chi, bool $dellaPersona = true): bool
    {
        $daCliente = in_array($notifica['tipo'], self::NOTIFICHE_DA_CLIENTE, true);

        return ($dellaPersona === false || $notifica['persona'] === $chi['persona'])
            && ($chi['workspace'] === null ? $daCliente : ($notifica['workspace'] === $chi['workspace'] && ! $daCliente));
    }

    /**
     * io.notifiche.lettura.modifica (IoNotificheController::modifica): segna letta o non letta una notifica della persona del
     * gettone. Una che non è del workspace o di un'altra persona è 404, prima del corpo; `letta` è obbligatorio e booleano.
     * Letta, l'istante di adesso; ripetuta, non cambia; non letta, torna null.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function segnaNotifica(Request $richiesta, array $corpo, string $id): array
    {
        $chi = $this->autentica($richiesta);
        $notifica = $this->notifiche[$id] ?? null;

        if ($notifica === null || ! $this->notificaDelGettone($notifica, $chi)) {
            throw new Problema('non_trovato');
        }

        $letta = (bool) $this->testi->validaStretta($corpo, ['letta' => ['required', 'boolean']])['letta'];
        $this->notifiche[$id]['letta_il'] = $letta ? ($notifica['letta_il'] ?? now()->toImmutable()->startOfMillisecond()) : null;

        return [200, ['data' => $this->voceNotifica($this->notifiche[$id])]];
    }

    /**
     * io.presenza.crea (IoPresenzaController::crea): il battito «l'app è visibile adesso», 204. Persona e workspace dal gettone, ogni ruolo tranne l'ospite
     * (403 permesso_negato), l'accesso senza workspace 403 gettone_senza_workspace; il corpo è vuoto (un campo è 422 sul suo pointer). Il battito vive 90 secondi
     * e non lascia nient'altro: né un evento né una riga. Il freno è 10 al minuto, per accesso e workspace (il finto non ha l'id del gettone).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, null}
     */
    private function battePresenza(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $this->testi->validaStretta($corpo, []);
        $this->frena('io-presenza:'.$chi['accesso'].':'.$chi['workspace'], self::FRENI['presenza_gettone'], 60);
        $this->presenze[$chi['workspace'].':'.$chi['persona']] = now()->toImmutable()->addSeconds(90);

        return [204, null];
    }

    /**
     * io.notifiche.letture.crea (IoNotificheController::lettureCrea): segna lette le notifiche non lette della persona del
     * gettone in questo workspace con `creata_il` fino a `fino_a` compreso, al millesimo, al più 5000 per chiamata: `segnate`
     * quante, `altre` se ne restano. `fino_a` è ISO 8601 con il fuso e una data che esiste. Una già letta o di un'altra
     * persona non si tocca.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function segnaNotificheLette(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);
        $campi = $this->testi->validaStretta($corpo, ['fino_a' => ['bail', 'required', 'string', function (string $attributo, mixed $valore, Closure $fail) {
            if (preg_match(self::ISO_CON_FUSO, $valore) !== 1 || self::istanteIso($valore) === null) {
                $this->testi->dichiara($attributo, 'formato');
                $fail('validation.date')->translate(['attribute' => $this->testi->nome($attributo)]);
            }
        }]]);
        $fino = self::istanteIso((string) $campi['fino_a']) ?? throw new LogicException('fino_a già validato.');
        $adesso = now()->toImmutable()->startOfMillisecond();
        $daSegnare = array_filter($this->notifiche, fn (array $notifica) => $this->notificaDelGettone($notifica, $chi)
            && $notifica['letta_il'] === null && $notifica['creata_il']->lte($fino));
        uasort($daSegnare, fn (array $una, array $altra) => strcmp($una['id'], $altra['id']));
        $segnate = array_slice($daSegnare, 0, self::NOTIFICHE_PER_CHIAMATA, true);

        foreach (array_keys($segnate) as $id) {
            $this->notifiche[$id]['letta_il'] = $adesso;
        }

        return [200, ['data' => ['fino_a' => self::iso($fino), 'segnate' => count($segnate), 'altre' => count($daSegnare) > self::NOTIFICHE_PER_CHIAMATA]]];
    }

    /**
     * Una notifica nella forma del contratto (Forme::notifica).
     *
     * @param  array<string, mixed>  $notifica
     * @return array<string, mixed>
     */
    private function voceNotifica(array $notifica): array
    {
        $daCliente = in_array($notifica['tipo'], self::NOTIFICHE_DA_CLIENTE, true);

        return [
            'id' => $notifica['id'],
            'workspace_id' => $notifica['workspace'],
            'tipo' => $notifica['tipo'],
            'app' => self::appDelTipo($notifica['tipo']),
            'soggetto' => $notifica['soggetto'],
            'dati' => (object) $notifica['dati'],
            'letta_il' => $notifica['letta_il'] === null ? null : self::iso($notifica['letta_il']),
            'creata_il' => self::iso($notifica['creata_il']),
            // Il preavviso di una scadenza porta l'istante locale (`{il, fuso}`); il finto non ne semina: sempre `null` (#2428, come il backoffice per ogni altro tipo).
            'quando' => null,
            'ultima_azione_il' => self::iso($notifica['ultima_azione_il']),
            'azioni' => $notifica['azioni'],
            'autore' => $notifica['autore'] !== null && isset($this->membri[$notifica['workspace']][$notifica['autore']]) ? ['nome' => $this->persone[$notifica['autore']]['nome']] : null,
            'persona' => $this->personaUscita($notifica),
            'risorsa_nome' => $notifica['risorsa_nome'],
            // Il nome di oggi dell'azienda che scrive alla persona, solo per una notifica da cliente (#3399); le altre null.
            'workspace_nome' => $daCliente ? ($this->workspace[$notifica['workspace']]['nome'] ?? null) : null,
            'board' => $notifica['board'],
            // Gli avvisi di Project (R-43) il finto non li emette: progetto e decisore sempre null.
            'progetto' => null,
            'decisore' => null,
            'per_me' => null,
            // Una notifica da cliente dice se la persona ha uno spazio da aprire: cliente del workspace con lo spazio acceso e non nascosto (#3323); le altre null.
            'spazio_cliente' => $daCliente ? (isset($this->fornitoriDellaPersona($notifica['persona'])[$notifica['workspace']]) && ! isset($this->fornitoriNascosti[$notifica['persona']][$notifica['workspace']])) : null,
        ];
    }

    /**
     * `persona` di una notifica (#4332): solo `com.zeiras.workspace.membro.eliminato`, e solo per chi la legge da proprietario o
     * amministratore del workspace (il ruolo di oggi): `{id, nome}` con l'id di `dati.id`, e il nome di oggi finché la persona è
     * membra di un workspace della stessa azienda, `null` dopo (come il backoffice: NOME_SOLO_DI_CHI_E_NELL_AZIENDA). Ogni altra
     * notifica, e chi non è proprietario né amministratore, `null`.
     *
     * @param  array<string, mixed>  $notifica
     * @return array{id: string, nome: ?string}|null
     */
    private function personaUscita(array $notifica): ?array
    {
        $uscita = $notifica['dati']['id'] ?? null;

        if ($notifica['tipo'] !== 'com.zeiras.workspace.membro.eliminato' || ! is_string($uscita)
            || ! in_array($this->membri[$notifica['workspace']][$notifica['persona']] ?? null, ['proprietario', 'amministratore'], true)) {
            return null;
        }

        $azienda = $this->workspace[$notifica['workspace']]['azienda_id'];
        $nome = null;

        if (isset($this->persone[$uscita])) {
            foreach ($this->workspace as $idWorkspace => $workspace) {
                if ($workspace['azienda_id'] === $azienda && isset($this->membri[$idWorkspace][$uscita])) {
                    $nome = $this->persone[$uscita]['nome'];

                    break;
                }
            }
        }

        return ['id' => $uscita, 'nome' => $nome];
    }

    /** L'app di un tipo di evento (Forme::appDelTipo): quella del primo prefisso che il tipo ha, o null. */
    private static function appDelTipo(string $tipo): ?string
    {
        foreach (self::PREFISSI_DELLE_APP as $prefisso => $app) {
            if (str_starts_with($tipo, $prefisso)) {
                return $app;
            }
        }

        return null;
    }

    /** L'istante di un testo ISO 8601 con fuso, in UTC e al millesimo, o null se non è una data che esiste (IoNotificheController::istante). */
    private static function istanteIso(string $testo): ?CarbonImmutable
    {
        try {
            $istante = CarbonImmutable::parse($testo);
        } catch (\Throwable) {
            return null;
        }

        // Una data che non esiste (30 febbraio) Carbon la sposta: si confronta con ciò che si è letto.
        return $istante->format('Y-m-d') === substr($testo, 0, 10) ? $istante->utc()->startOfMillisecond() : null;
    }

    /**
     * io.elimina (IoController::elimina, #1961): «Elimina account» con ripensamento. Nell'ordine del backoffice: il gettone (ogni gettone
     * della persona, con o senza workspace), la conferma recente dell'accesso (403 `conferma_richiesta`, prima di guardare altro), il freno
     * di 5 richieste in un'ora per persona (429), poi i workspace di cui è proprietaria (409 `proprieta_da_trasferire`, con `workspace_da_trasferire`,
     * id e nome in ordine di id, accanto al codice: non cambia niente; non contano quelli in cui è l'unico account, che si eliminano con lei,
     * alla stessa data, e li ritrova chi rientra). Altrimenti 202 con `richiesta_il` e `anonimizzazione_il`, trenta giorni
     * dopo: gli accessi della persona si chiudono subito, e i loro gettoni, quello che chiama compreso, sono 401; il resto (nome, email, appartenenze)
     * resta com'è, e un nuovo accesso entro i trenta giorni toglie la richiesta (`eliminazione_annullata` in accessi.crea e accessi.provider.crea).
     * La seconda richiesta di chi l'ha già fatta non può arrivare con un gettone: dopo il 202 non ce n'è uno che valga.
     *
     * @return array{int, array<string, mixed>}
     */
    private function eliminaPersona(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }

        $persona = $chi['persona'];
        $this->frena('freni:io.elimina:persona:'.$persona, self::FRENI['eliminazioni_persona'], self::ORA);

        return $this->avviaLEliminazione($persona);
    }

    /**
     * Eliminazione::richiedi del backoffice: 409 `proprieta_da_trasferire` se la persona è proprietaria di un workspace con altri account, altrimenti accessi chiusi, trenta giorni e i workspace in cui è
     * sola programmati. La usano `io.elimina` e `privacy.cancellazioni.conferma.crea`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function avviaLEliminazione(string $persona): array
    {
        $daTrasferire = [];
        $soli = [];

        foreach ($this->workspace as $id => $workspace) {
            // Non contano i workspace con l'eliminazione già programmata (nota 16347 punto 1): se ne vanno da sé.
            if (($this->membri[$id][$persona] ?? null) !== 'proprietario' || isset($this->eliminazioni[$id])) {
                continue;
            }

            // Il workspace in cui è l'unico account non blocca: si elimina con lei, e se rientra lo ritrova (Luciano, 24/10).
            if (array_diff_key($this->membri[$id], [$persona => true]) === []) {
                $soli[] = $id;

                continue;
            }

            $daTrasferire[] = ['id' => $id, 'nome' => $workspace['nome']];
        }

        if ($daTrasferire !== []) {
            usort($daTrasferire, fn (array $a, array $b) => strcmp($a['id'], $b['id']));

            throw new Problema('proprieta_da_trasferire', estensioni: ['workspace_da_trasferire' => $daTrasferire]);
        }

        $adesso = now()->toImmutable()->startOfMillisecond();
        $quando = $this->eliminazioniPersona[$persona] ??= $adesso;

        // Le carte coperte se ne vanno subito, come le sue appartenenze nel backoffice (#4618).
        foreach ($this->progettiDiProject as $id => $uno) {
            $this->progettiDiProject[$id] = self::senzaLeCarteCoperteDi($uno, $persona);
        }

        foreach ($soli as $id) {
            $this->eliminazioni[$id] = $quando->addDays(30);
            $this->eliminatiDa[$id] = $persona;
            $this->eliminazioniConAccount[$id] = $persona;
        }

        foreach ($this->accessi as $id => $accesso) {
            if ($accesso['utente'] === $persona) {
                $this->accessi[$id]['chiuso'] = true;
            }
        }

        sort($soli, SORT_STRING);
        $eliminati = array_map(fn (string $id) => ['id' => $id, 'nome' => $this->workspace[$id]['nome']], $soli);

        return [202, ['data' => ['richiesta_il' => self::iso($quando), 'anonimizzazione_il' => self::iso($quando->addDays(30)), 'workspace_eliminati' => $eliminati]]];
    }

    /**
     * Il ripensamento (Eliminazione::annulla): chi apre un accesso dopo aver chiesto di eliminare l'account toglie la richiesta. Dice se
     * c'era, e l'accesso lo scrive nella risposta (`eliminazione_annullata: true`, solo allora).
     */
    private function annullaLEliminazione(string $persona): bool
    {
        if (! isset($this->eliminazioniPersona[$persona])) {
            return false;
        }

        unset($this->eliminazioniPersona[$persona]);

        foreach ($this->eliminazioniConAccount as $id => $chi) {
            if ($chi === $persona) {
                unset($this->eliminazioni[$id], $this->eliminatiDa[$id], $this->eliminazioniConAccount[$id]);
            }
        }

        return true;
    }

    /**
     * io.modifica (IoController::modifica): il nome, la lingua e il fuso orario della persona del gettone, come JSON Merge
     * Patch sotto `utente`. I campi di `utente` valgono col solo gettone dell'accesso (#1412): con uno di un workspace un corpo
     * che ne ha è 403 `gettone_con_workspace`, prima di guardarlo. Col gettone di un workspace il corpo è `primi_passi_nascosti`
     * (#1664), un booleano stretto per la persona del gettone in quel workspace; col gettone dell'accesso è 422 `campo_vietato`
     * sul suo pointer (workspace, ruolo, notifiche e primi passi null nella risposta); nell'ordine del backoffice: tutti i campi insieme, un valore sbagliato non ne lascia salvato nessuno (422 sul pointer del campo, anche
     * per un campo di altre risposte o che non esiste); un corpo senza campi da cambiare è un errore sul corpo. La persona è
     * sempre quella del gettone. Risponde con la forma di io.mostra, già aggiornata; la lingua nuova vale dalla chiamata dopo.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaIo(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        // Dal #1412 la scrittura sulla persona vuole il gettone dell'accesso: con quello di un workspace un corpo con `utente` è 403
        // prima di guardarlo. Il corpo di un gettone di un workspace è `primi_passi_nascosti` (#1664).
        $conWorkspace = $chi['workspace'] !== null;

        if ($conWorkspace && array_key_exists('utente', $corpo)) {
            throw new Problema('gettone_con_workspace');
        }

        $regole = [
            'utente' => ['sometimes', 'array'],
            'utente.nome' => ['filled', 'string', 'max:255', new NomeScritto],
            'utente.lingua' => ['filled', 'string', Rule::in(Testi::LINGUE)],
            'utente.fuso_orario' => ['filled', 'string', 'timezone:all'],
            // Le preferenze di data (#2228): `null` torna a quello della lingua.
            'utente.formato_data' => ['sometimes', 'nullable', 'string', Rule::in(['gg/mm/aaaa', 'mm/gg/aaaa', 'aaaa-mm-gg'])],
            'utente.inizio_settimana' => ['sometimes', 'nullable', 'string', Rule::in(['lunedi', 'domenica', 'sabato'])],
            // Il tema (#3365) non si toglie: `null`, vuoto o fuori elenco è un errore sul suo pointer.
            'utente.tema' => ['filled', 'string', Rule::in(['chiaro', 'scuro', 'sistema'])],
            'utente.cognome' => ['sometimes', 'nullable', 'string', 'max:255', new NomeScritto],
            'utente.mansione' => ['sometimes', 'nullable', 'string', 'max:100', new NomeScritto],
            'utente.telefono' => ['sometimes', 'nullable', 'bail', 'string', 'max:32', 'regex:/^(?=(?:\\D*\\d){5})[0-9+().\\- ]+$/'],
            'primi_passi_nascosti' => $conWorkspace ? ['filled', 'boolean:strict'] : [function (string $attributo, mixed $valore, Closure $rifiuta) {
                $this->testi->dichiara($attributo, 'campo_vietato');
                $rifiuta('regole.campo_del_workspace')->translate(['attribute' => $this->testi->nome($attributo)]);
            }],
        ];

        foreach (self::ALTRI_CAMPI_DI_IO as $campo => $metodo) {
            $regole[$campo] = [function (string $attributo, mixed $valore, Closure $rifiuta) use ($metodo) {
                $this->testi->dichiara($attributo, 'campo_vietato');
                $rifiuta($metodo === null ? 'regole.campo_di_nessun_metodo' : 'regole.campo_di_un_altro_metodo')
                    ->translate(['attribute' => $this->testi->nome($attributo), 'metodo' => (string) $metodo]);
            }];
        }

        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($conWorkspace) {
            if (! array_key_exists('primi_passi_nascosti', $campi)) {
                throw new Problema('dati_non_validi', [[
                    'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => 'primi_passi_nascosti']),
                    'regola' => 'obbligatorio',
                    'pointer' => '#',
                ]]);
            }

            $this->primiPassiNascosti[$chi['workspace']][$chi['persona']] = (bool) $campi['primi_passi_nascosti'];

            return [200, ['data' => $this->io($chi)]];
        }

        $utente = $campi['utente'] ?? [];

        if (! is_array($utente) || $utente === []) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => 'utente.nome, utente.cognome, utente.mansione, utente.telefono, utente.lingua, utente.fuso_orario, utente.formato_data, utente.inizio_settimana, utente.tema']),
                'regola' => 'obbligatorio',
                'pointer' => array_key_exists('utente', $campi) ? '#/utente' : '#',
            ]]);
        }

        foreach ($utente as $campo => $valore) {
            $this->persone[$chi['persona']][$campo] = $valore;
        }

        return [200, ['data' => $this->io($chi)]];
    }

    /**
     * io.password.modifica (IoPasswordController::modifica): la persona del gettone cambia la sua password, con il solo
     * gettone dell'accesso (#1412: uno di un workspace è 403 `gettone_con_workspace`). Nell'ordine del backoffice: il corpo, poi il freno degli errori sulla password
     * attuale (per persona, al sesto in un'ora 429 anche con quella giusta; una giusta lo azzera), poi la password attuale
     * (422 sul campo), poi la nuova trapelata. 204; i gettoni degli altri accessi della persona non valgono più, quelli
     * dell'accesso che chiama sì.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, null}
     */
    private function modificaPassword(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $persona = $chi['persona'];
        $dati = $this->testi->validaCorpo($corpo, [
            'password_attuale' => ['required', 'string', new SenzaCarattereNullo],
            'password_nuova' => ['required', 'string', new SenzaCarattereNullo, 'min:12'],
        ]);

        $this->frena('password:'.$persona, self::ERRORI_DELLA_PASSWORD, self::ORA);

        if (! hash_equals($this->persone[$persona]['password'], (string) $dati['password_attuale'])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.password_attuale'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/password_attuale']]);
        }

        $this->freni->clear('password:'.$persona);

        // Have I Been Pwned del backoffice (PasswordNuova::controlla), dopo il freno: la password trapelata è del finto.
        $this->testi->valida(['password_nuova' => $dati['password_nuova']], ['password_nuova' => [function (string $campo, mixed $valore, Closure $fail) {
            if ($valore === self::PASSWORD_TRAPELATA) {
                $this->testi->dichiara($campo, 'valore_non_ammesso');
                $fail('validation.password.uncompromised')->translate();
            }
        }]]);

        $this->persone[$persona]['password'] = $dati['password_nuova'];

        foreach ($this->accessi as $id => $accesso) {
            if ($accesso['utente'] === $persona && $id !== $chi['accesso']) {
                $this->accessi[$id]['chiuso'] = true;
            }
        }

        return [204, null];
    }

    /**
     * accessi.conferma.crea (AccessiConfermaController::crea, #1958): la persona del gettone conferma di essere lei con la sua password;
     * 200 con `confermato_fino`, dieci minuti da adesso, scritto sull'accesso del gettone (vale per ogni suo gettone). Nell'ordine del
     * backoffice: il corpo, poi i due freni dei tentativi (per gettone 5 in 10 minuti, per persona 10 in un'ora: oltre, 429 anche con la
     * password giusta; una giusta azzera quello del gettone), poi la password (422 su `#/password`, uguale per ogni persona).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function confermaAccesso(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);
        $dati = $this->testi->validaCorpo($corpo, ['password' => ['required', 'string', new SenzaCarattereNullo]]);

        $perPersona = 'conferma-persona:'.$chi['persona'];
        $perGettone = 'conferma-gettone:'.self::gettoneDi($richiesta);
        $this->frena($perGettone, self::CONFERME_PER_GETTONE, self::DIECI_MINUTI);
        $this->frena($perPersona, self::CONFERME_PER_PERSONA, self::ORA);

        if (! hash_equals($this->persone[$chi['persona']]['password'], (string) $dati['password'])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.conferma_password'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/password']]);
        }

        // Come il backoffice: una giusta azzera il conto del gettone, non quello della persona.
        $this->freni->clear($perGettone);

        $fino = now()->toImmutable()->startOfMillisecond()->addSeconds(self::DIECI_MINUTI);
        $this->accessi[$chi['accesso']]['confermato_fino'] = $fino;

        return [200, ['data' => ['confermato_fino' => self::iso($fino)]]];
    }

    /**
     * Fa finire le richieste «Esporta i miei dati» ancora in preparazione della persona con quell'email: da qui sono `pronta`, con la
     * scadenza a sette giorni. Il lavoro del backoffice è in coda e il finto non ne ha una: un test della pagina che segue lo stato sta
     * in `in_preparazione` finché non chiama questo, o `fallisciLeEsportazioni()`.
     */
    public function preparaLeEsportazioni(string $email): void
    {
        $persona = $this->conEmail(self::normalizza($email));

        foreach ($this->esportazioni as $id => $voce) {
            if ($voce['persona'] === $persona && $voce['stato'] === 'in_preparazione') {
                $this->esportazioni[$id]['stato'] = 'pronta';
                $this->esportazioni[$id]['scade'] = now()->toImmutable()->startOfMillisecond()->addDays(7);
            }
        }
    }

    /** Fa fallire le richieste «Esporta i miei dati» ancora in preparazione della persona con quell'email (l'archivio non si è potuto preparare). */
    public function fallisciLeEsportazioni(string $email): void
    {
        $persona = $this->conEmail(self::normalizza($email));

        foreach ($this->esportazioni as $id => $voce) {
            if ($voce['persona'] === $persona && $voce['stato'] === 'in_preparazione') {
                $this->esportazioni[$id]['stato'] = 'fallita';
            }
        }
    }

    /**
     * io.esportazioni.crea (IoEsportazioniController::crea, #1959): la conferma recente dell'accesso (403 `conferma_richiesta`), poi, se la
     * persona ne ha già una in preparazione, la stessa (202, senza contare nel tetto); oltre 3 richieste in 24 ore 429 con `Retry-After`; altrimenti
     * ne nasce una `in_preparazione`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function chiediEsportazione(Request $richiesta): array
    {
        $chi = $this->autentica($richiesta);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }

        $sue = array_filter($this->esportazioni, fn (array $voce) => $voce['persona'] === $chi['persona']);

        foreach ($sue as $id => $voce) {
            if ($voce['stato'] === 'in_preparazione') {
                return [202, ['data' => $this->formaEsportazione($id)]];
            }
        }

        $adesso = now()->toImmutable()->startOfMillisecond();
        $ultime = array_values(array_filter(array_column($sue, 'creata'), fn (CarbonImmutable $creata) => $creata->gt($adesso->subDay())));
        sort($ultime);

        if (count($ultime) >= 3) {
            $libera = $ultime[count($ultime) - 3]->addDay();

            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) max(1, (int) ceil($adesso->diffInSeconds($libera, true)))]);
        }

        $id = self::id();
        $this->esportazioni[$id] = ['persona' => $chi['persona'], 'stato' => 'in_preparazione', 'creata' => $adesso, 'scade' => null];

        return [202, ['data' => $this->formaEsportazione($id)]];
    }

    /**
     * io.esportazioni.mostra (IoEsportazioniController::mostra, #1959): la richiesta della persona; l'id di un'altra e uno mai esistito sono
     * lo stesso 404. Una `pronta` oltre la scadenza si legge `scaduta`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraEsportazione(Request $richiesta, string $id): array
    {
        $chi = $this->autentica($richiesta);

        if (($this->esportazioni[$id]['persona'] ?? null) !== $chi['persona']) {
            throw new Problema('non_trovato');
        }

        return [200, ['data' => $this->formaEsportazione($id)]];
    }

    /**
     * io.esportazioni.archivio.mostra (IoEsportazioniController::archivioMostra, #1959): con la conferma recente (403 `conferma_richiesta` senza), lo ZIP, una volta sola. Il finto dà uno ZIP vuoto
     * (22 byte validi): serve a provare il gesto di scaricare, non il contenuto. Dopo l'uso, alla scadenza, per un'altra persona e per un id
     * mai esistito è lo stesso 404.
     *
     * @return array{int, string, array<string, string>}
     */
    private function scaricaEsportazione(Request $richiesta, string $id): array
    {
        $chi = $this->autentica($richiesta);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        // La conferma recente prima di consumare l'archivio (zr-pm, 16/10): il 403 non lo brucia.
        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }
        $voce = $this->esportazioni[$id] ?? null;

        if ($voce === null || $voce['persona'] !== $chi['persona'] || $this->formaEsportazione($id)['stato'] !== 'pronta') {
            throw new Problema('non_trovato');
        }

        $this->esportazioni[$id]['stato'] = 'scaduta';

        return [200, "PK\x05\x06".str_repeat("\0", 18), [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename=zeiras-i-miei-dati.zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]];
    }

    /** @return array{id: string, stato: string, creata_il: string, scade_il: ?string} */
    private function formaEsportazione(string $id): array
    {
        $voce = $this->esportazioni[$id];
        $stato = $voce['stato'] === 'pronta' && $voce['scade'] !== null && $voce['scade']->lte(now()) ? 'scaduta' : $voce['stato'];

        return ['id' => $id, 'stato' => $stato, 'creata_il' => self::iso($voce['creata']), 'scade_il' => $voce['scade'] === null ? null : self::iso($voce['scade'])];
    }

    /**
     * Fa finire le esportazioni dei dati del workspace ancora in preparazione: da qui sono `pronta`, con la scadenza a sette giorni. Il lavoro
     * del backoffice è in coda e il finto non ne ha una: un test della pagina che segue lo stato sta in `in_preparazione` finché non chiama
     * questo, o `fallisciLeEsportazioniDelWorkspace()`.
     */
    public function preparaLeEsportazioniDelWorkspace(string $workspace): void
    {
        foreach ($this->esportazioniWorkspace as $id => $voce) {
            if ($voce['workspace'] === $workspace && $voce['stato'] === 'in_preparazione') {
                $this->esportazioniWorkspace[$id]['stato'] = 'pronta';
                // Uno ZIP vuoto: 22 byte, quelli che dà lo scaricamento del finto.
                $this->esportazioniWorkspace[$id]['byte'] = 22;
                $this->esportazioniWorkspace[$id]['scade'] = now()->toImmutable()->startOfMillisecond()->addDays(7);
            }
        }
    }

    /**
     * Fa fallire le esportazioni del workspace ancora in preparazione (lo ZIP non si è potuto preparare). `$errore` è il perché che dà
     * `mostra`: `non_riuscita` (un guasto) o `troppo_grande` (oltre il tetto di byte o di tempo: `limite` dice 50 MiB e 300 secondi).
     */
    public function fallisciLeEsportazioniDelWorkspace(string $workspace, string $errore = 'non_riuscita'): void
    {
        if (! in_array($errore, ['non_riuscita', 'troppo_grande'], true)) {
            throw new \InvalidArgumentException("L'errore di una esportazione fallita è `non_riuscita` o `troppo_grande`, non «{$errore}».");
        }

        foreach ($this->esportazioniWorkspace as $id => $voce) {
            if ($voce['workspace'] === $workspace && $voce['stato'] === 'in_preparazione') {
                $this->esportazioniWorkspace[$id]['stato'] = 'fallita';
                $this->esportazioniWorkspace[$id]['errore'] = $errore;
                $this->esportazioniWorkspace[$id]['fallita'] = now()->toImmutable()->startOfMillisecond();
            }
        }
    }

    /**
     * workspace.esportazioni.crea (WorkspaceEsportazioniController::crea, #2015): proprietario e amministratore (403 `permesso_negato`), la
     * conferma recente dell'accesso (403 `conferma_richiesta`), poi, se il workspace ne ha già una in preparazione, 409 `esportazione_in_corso`
     * (senza `limite`); 10 richieste fallite in 24 ore, o oltre 3 richieste in 24 ore (le fallite non contano), 429 con `Retry-After`; altrimenti
     * ne nasce una `in_preparazione`.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function chiediEsportazioneWorkspace(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }

        $sue = array_filter($this->esportazioniWorkspace, fn (array $voce) => $voce['workspace'] === $chi['workspace']);

        foreach ($sue as $voce) {
            if ($voce['stato'] === 'in_preparazione') {
                throw new Problema('esportazione_in_corso');
            }
        }

        $adesso = now()->toImmutable()->startOfMillisecond();
        $fallite = array_values(array_filter(
            array_column(array_filter($sue, fn (array $voce) => $voce['stato'] === 'fallita'), 'fallita'),
            fn (?CarbonImmutable $quando) => $quando !== null && $quando->gt($adesso->subDay()),
        ));
        sort($fallite);

        if (count($fallite) >= 10) {
            $libera = $fallite[count($fallite) - 10]->addDay();

            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) max(1, (int) ceil($adesso->diffInSeconds($libera, true)))]);
        }

        $ultime = array_values(array_filter(
            array_column(array_filter($sue, fn (array $voce) => $voce['stato'] !== 'fallita'), 'creata'),
            fn (CarbonImmutable $creata) => $creata->gt($adesso->subDay()),
        ));
        sort($ultime);

        if (count($ultime) >= 3) {
            $libera = $ultime[count($ultime) - 3]->addDay();

            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) max(1, (int) ceil($adesso->diffInSeconds($libera, true)))]);
        }

        $id = self::id();
        $this->esportazioniWorkspace[$id] = ['workspace' => $chi['workspace'], 'persona' => $chi['persona'], 'stato' => 'in_preparazione', 'creata' => $adesso, 'scade' => null, 'byte' => null, 'errore' => null, 'fallita' => null];

        return [202, ['data' => $this->formaEsportazioneWorkspace($id)]];
    }

    /**
     * workspace.esportazioni.mostra (WorkspaceEsportazioniController::mostra, #2015): la richiesta del workspace del gettone, per proprietario e
     * amministratore; l'id di un altro workspace e uno mai esistito sono lo stesso 404. Una `pronta` oltre la scadenza si legge `scaduta`.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraEsportazioneWorkspace(Request $richiesta, string $id): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);

        if (($this->esportazioniWorkspace[$id]['workspace'] ?? null) !== $chi['workspace']) {
            throw new Problema('non_trovato');
        }

        return [200, ['data' => $this->formaEsportazioneWorkspace($id)]];
    }

    /**
     * workspace.esportazioni.scaricamento.crea (WorkspaceEsportazioniController::scaricamentoCrea, #2015): con la conferma recente (403
     * `conferma_richiesta` senza, prima di consumare), lo ZIP, una volta sola, anche a un altro amministratore. Il finto dà uno ZIP vuoto (22
     * byte validi): serve a provare il gesto di scaricare, non il contenuto. Dopo l'uso, alla scadenza, per una fallita, per un altro workspace e
     * per un id mai esistito è lo stesso 404.
     *
     * @return array{int, string, array<string, string>}
     */
    private function scaricaEsportazioneWorkspace(Request $richiesta, string $id): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }

        if (($this->esportazioniWorkspace[$id]['workspace'] ?? null) !== $chi['workspace'] || $this->formaEsportazioneWorkspace($id)['stato'] !== 'pronta') {
            throw new Problema('non_trovato');
        }

        $this->esportazioniWorkspace[$id]['stato'] = 'scaduta';

        return [200, "PK\x05\x06".str_repeat("\0", 18), [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename=zeiras-workspace-dati.zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store, private',
        ]];
    }

    /** @return array{id: string, stato: string, creata_il: string, scade_il: ?string, dimensione: ?int, errore: ?string, limite: ?array{byte: int, secondi: int}} */
    private function formaEsportazioneWorkspace(string $id): array
    {
        $voce = $this->esportazioniWorkspace[$id];
        $stato = $voce['stato'] === 'pronta' && $voce['scade'] !== null && $voce['scade']->lte(now()) ? 'scaduta' : $voce['stato'];
        $fallita = $stato === 'fallita';

        return [
            'id' => $id,
            'stato' => $stato,
            'creata_il' => self::iso($voce['creata']),
            'scade_il' => $voce['scade'] === null ? null : self::iso($voce['scade']),
            'dimensione' => $voce['byte'],
            'errore' => $fallita ? ($voce['errore'] ?? 'non_riuscita') : null,
            // I tetti del backoffice (zeiras.esportazioni.max_byte e i secondi del lavoro): 50 MiB e 300 secondi.
            'limite' => $fallita && $voce['errore'] === 'troppo_grande' ? ['byte' => 52_428_800, 'secondi' => 300] : null,
        ];
    }

    /**
     * io.email.cambio.crea (IoEmailCambioController::crea, #1960): la persona del gettone chiede di cambiare l'email. Nell'ordine del
     * backoffice: la conferma recente dell'accesso (403 `conferma_richiesta`, prima del corpo), il corpo, i freni della persona
     * (uno al minuto, 5 in un'ora, 10 in un giorno, prima del ramo), poi 202 con i tempi nominali. Il codice parte, e si legge con
     * ultimoCodice() sul nuovo indirizzo, solo se è libero e non è il suo: la risposta è la stessa in ogni caso. Una richiesta nuova
     * sostituisce la precedente.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function chiediCambioEmail(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);
        $fino = $this->accessi[$chi['accesso']]['confermato_fino'] ?? null;

        if ($fino === null || $fino->lte(now())) {
            throw new Problema('conferma_richiesta');
        }

        $dati = $this->testi->validaCorpo($corpo, ['email' => self::REGOLE_EMAIL]);
        $nuova = self::normalizza($dati['email']);

        $this->frena('cambio-email-minuto:'.$chi['persona'], 1, self::MINUTO);
        $this->frena('cambio-email-ora:'.$chi['persona'], 5, self::ORA);
        $this->frena('cambio-email-giorno:'.$chi['persona'], 10, 86400);

        // Come il backoffice: una richiesta nuova sostituisce SEMPRE la precedente, anche con un indirizzo già usato o proprio (allora non
        // ha un codice): se il ramo «usato» lasciasse viva la richiesta di prima, il suo codice direbbe che l'indirizzo era già di qualcuno.
        unset($this->cambiEmail[$chi['persona']]);

        if ($nuova !== $this->persone[$chi['persona']]['email'] && $this->conEmail($nuova) === null) {
            $codice = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
            $this->cambiEmail[$chi['persona']] = ['codice' => $codice, 'email' => $nuova, 'scade' => now()->toImmutable()->addMinutes(10), 'tentativi' => 0];
            $this->posta[$nuova] = $codice;
        }

        $adesso = now()->toImmutable()->startOfMillisecond();

        return [202, ['data' => [
            'scade_il' => self::iso($adesso->addMinutes(10)),
            'nuovo_codice_dal' => self::iso($adesso->addSeconds(self::MINUTO)),
        ]]];
    }

    /**
     * io.email.cambio.verifica.crea (IoEmailCambioController::verificaCrea, #1960): col codice giusto l'email cambia ed è verificata, e
     * risponde con la forma di io.mostra. Ogni altro caso (sbagliato, scaduto, esaurito dopo 5 errori, mai chiesto, indirizzo preso nel
     * frattempo) è lo stesso 422 su `#/codice`, `valore_non_ammesso`. Gli altri accessi restano aperti.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaCambioEmail(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);
        $dati = $this->testi->validaCorpo($corpo, ['codice' => ['required', 'string', 'digits:6', new SenzaCarattereNullo]]);
        $stato = $this->cambiEmail[$chi['persona']] ?? null;

        // Oltre 10 codici sbagliati in un giorno per persona, nemmeno quello giusto (CambioEmail::ERRORI_AL_GIORNO).
        $giusto = $stato !== null && $stato['scade']->gt(now()) && $stato['tentativi'] < 5 && $this->freni->attempts('cambio-email-errori:'.$chi['persona']) < 10;

        if ($giusto) {
            $this->cambiEmail[$chi['persona']]['tentativi']++;
            $giusto = hash_equals($stato['codice'], (string) $dati['codice']);

            if (! $giusto) {
                $this->freni->hit('cambio-email-errori:'.$chi['persona'], 86400);
            }
        }

        if ($giusto) {
            // Giusto: la richiesta si consuma, anche se l'indirizzo nel frattempo è stato preso (allora è il solito 422).
            unset($this->cambiEmail[$chi['persona']]);
        }

        if ($giusto && $this->conEmail($stato['email']) === null) {
            $this->persone[$chi['persona']]['email'] = $stato['email'];
            $this->persone[$chi['persona']]['email_verificata_il'] = now()->toImmutable()->startOfMillisecond();

            // Il cambio che la persona ha fatto da sé vince su quello in attesa dello staff (#3568, R3): scadendo non rimette un indirizzo vecchio.
            unset($this->cambiEmailStaff[$chi['persona']]);

            return [200, ['data' => $this->io($chi)]];
        }

        throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.codice_cambio_email'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/codice']]);
    }

    /**
     * lingue.elenca (LingueController::elenca): le lingue di Zeiras in ordine di codice, ognuna col codice e il suo nome
     * scritto in quella lingua. Vale ogni gettone, anche dell'accesso. Il cursore porta il codice dell'ultima lingua.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaLingue(Request $richiesta): array
    {
        $this->autentica($richiesta);
        $voci = [];

        foreach (self::NOMI_LINGUE as $codice => $nome) {
            $voci[] = ['codice' => $codice, 'nome' => $nome];
        }

        return $this->pagina($richiesta, 'lingue.elenca', 'codice', $voci, fn (array $lingua) => [$lingua['codice']], fn (string $codice) => [$codice]);
    }

    /**
     * io.workspace.elenca (IoWorkspaceController::elenca): i workspace di cui la persona del gettone è membro, col ruolo che
     * ha lì, in ordine di nome e poi di id. Vale ogni gettone della persona. Il cursore porta l'id, e la sua posizione si
     * rilegge fra tutti i workspace del finto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaWorkspace(Request $richiesta): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $voci = [];

        foreach ($this->membri as $workspace => $ruoli) {
            // Un workspace con l'eliminazione programmata non c'è più per i suoi membri (#2601): si ripristina da aziende.workspace.elenca.
            if (isset($ruoli[$persona]) && ! isset($this->eliminazioni[$workspace])) {
                $voci[] = $this->conRuolo($workspace, $ruoli[$persona], $persona);
            }
        }

        return $this->pagina($richiesta, 'io.workspace.elenca', 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->workspace[$id]) ? self::perNomeEId($this->workspace[$id]) : null);
    }

    /**
     * Il ruolo della persona in ogni workspace dell'azienda di cui è membro (id del workspace => ruolo), come AziendeController::ruoliNell:
     * un'azienda dove non ha nessun workspace non c'è per lei, e risponde 404 come una che non esiste.
     *
     * @return array<string, string>
     */
    private function ruoliNellAzienda(string $persona, string $azienda): array
    {
        $ruoli = [];

        foreach ($this->workspace as $id => $workspace) {
            if ($workspace['azienda_id'] === $azienda && isset($this->membri[$id][$persona])) {
                $ruoli[$id] = $this->membri[$id][$persona];
            }
        }

        return $ruoli === [] ? throw new Problema('non_trovato') : $ruoli;
    }

    /**
     * aziende.mostra (AziendeController::mostra): l'azienda con il ruolo più alto che la persona ha nei suoi workspace
     * (proprietario, poi amministratore, poi membro). Vale ogni gettone della persona, anche quello dell'accesso.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraAzienda(Request $richiesta, string $azienda): array
    {
        $ruoli = $this->ruoliNellAzienda($this->autentica($richiesta)['persona'], $azienda);
        $piuAlto = collect(self::RUOLI)->first(fn (string $ruolo) => in_array($ruolo, $ruoli, true));

        return [200, ['data' => [...$this->voceAzienda($azienda), 'ruolo' => $piuAlto, 'accordo_trattamento_dati_da_accettare' => $this->accordoDaAccettare($azienda)]]];
    }

    /**
     * aziende.modifica (AziendeController::modifica): il nome e i dati di un'azienda, a chi è proprietario o amministratore di
     * almeno uno dei suoi workspace (conta il ruolo più alto, non quello del gettone, e vale ogni gettone della persona).
     * Nell'ordine del backoffice: l'azienda (404, uguale per un'altra e per una che non c'è, prima del corpo), il ruolo (403
     * a chi è solo membro), il corpo (422, JSON Merge Patch: ne serve almeno un campo, `null` toglie un dato e non il nome), il
     * freno (20 in un'ora per persona, conta anche un corpo che non cambia niente) e la scrittura. Risponde con la forma di
     * aziende.mostra. Non emette eventi.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaAzienda(Request $richiesta, array $corpo, string $azienda): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $ruoli = $this->ruoliNellAzienda($persona, $azienda);
        $piuAlto = collect(self::RUOLI)->first(fn (string $ruolo) => in_array($ruolo, $ruoli, true));

        if (! in_array($piuAlto, ['proprietario', 'amministratore'], true)) {
            throw new Problema('permesso_negato');
        }

        $regole = [
            'nome' => ['filled', 'string', 'max:255', new NomeScritto],
            'partita_iva' => ['sometimes', 'nullable', 'bail', 'string', 'max:40', 'regex:/^(?=[A-Za-z0-9 .]*$)(?:[ .]*[A-Za-z0-9]){8,14}[ .]*$/'],
            'settore' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::SETTORI)],
            'persone' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::PERSONE)],
            'sito' => ['sometimes', 'nullable', 'bail', 'string', 'max:255', 'url:http,https'],
            // Le impostazioni (#2011): un codice fuori elenco, in minuscolo compreso, è `valore_non_ammesso`; null toglie.
            'paese' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::PAESI)],
            'valuta' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::VALUTE)],
            'fuso_orario' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'lingua' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(Testi::LINGUE)],
            // L'intestazione dei documenti (#4589): `indirizzo` ha le sue chiavi, ognuna si cambia da sola.
            'indirizzo' => ['sometimes', 'nullable', 'array'],
            'indirizzo.via' => ['sometimes', 'nullable', 'string', 'max:200'],
            'indirizzo.civico' => ['sometimes', 'nullable', 'string', 'max:20'],
            'indirizzo.cap' => ['sometimes', 'nullable', 'string', 'max:20'],
            'indirizzo.citta' => ['sometimes', 'nullable', 'string', 'max:100'],
            'indirizzo.provincia' => ['sometimes', 'nullable', 'string', 'max:100'],
            'indirizzo.paese' => ['sometimes', 'nullable', 'bail', 'string', 'regex:/^[A-Z]{2}$/', Rule::in(self::PAESI)],
            'email' => ['sometimes', 'nullable', 'bail', 'string', 'email', 'max:254'],
            'telefono' => ['sometimes', 'nullable', 'bail', 'string', 'max:30', 'regex:/^[0-9 +().-]*$/'],
        ];
        $campi = $this->testi->validaStretta($corpo, $regole + ['accordo_trattamento_dati_accettato' => ['sometimes', 'nullable', 'boolean:strict']], ['indirizzo' => ['via', 'civico', 'cap', 'citta', 'provincia', 'paese']]);
        $accordo = $this->richiediAccordo($azienda, $campi['accordo_trattamento_dati_accettato'] ?? null);
        unset($campi['accordo_trattamento_dati_accettato']);

        if ($campi === [] && ! $accordo) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', array_filter(array_keys($regole), fn (string $campo) => ! str_contains($campo, '.')))]),
                'regola' => 'obbligatorio',
                'pointer' => '#',
            ]]);
        }

        $this->frena('freni:persona:aziende.modifica:'.$persona, self::FRENI['azienda_modifiche'], self::ORA);

        if ($accordo && $this->accordoLegale !== null) {
            $this->accordiAccettati[$azienda][$this->accordoLegale['versione']] = true;
        }

        if (isset($campi['partita_iva'])) {
            $campi['partita_iva'] = strtoupper((string) preg_replace('/[ .]/', '', (string) $campi['partita_iva']));
        }

        if (array_key_exists('nome', $campi)) {
            $this->aziende[$azienda] = (string) $campi['nome'];
            unset($campi['nome']);
        }

        if (is_array($campi['indirizzo'] ?? null)) {
            $vuoto = ['via' => null, 'civico' => null, 'cap' => null, 'citta' => null, 'provincia' => null, 'paese' => null];
            $indirizzo = [...$vuoto, ...($this->voceAzienda($azienda)['indirizzo'] ?? []), ...$campi['indirizzo']];
            $campi['indirizzo'] = array_filter($indirizzo, fn ($valore) => $valore !== null) === [] ? null : $indirizzo;
        }

        $this->datiAziende[$azienda] = [...$this->voceAzienda($azienda), ...$campi];
        unset($this->datiAziende[$azienda]['id'], $this->datiAziende[$azienda]['nome']);

        return [200, ['data' => [...$this->voceAzienda($azienda), 'ruolo' => $piuAlto, 'accordo_trattamento_dati_da_accettare' => $this->accordoDaAccettare($azienda)]]];
    }

    /** I cinque testi del profilo di un'azienda (AziendaProfilo::TESTI), in quest'ordine. */
    private const TESTI_PROFILO = ['cosa_vendi', 'a_chi', 'dove_lavori', 'come_scrivi', 'non_parlare'];

    /**
     * aziende.profilo.mostra (AziendeController::profiloMostra): il profilo dell'azienda a ogni membro di almeno un suo workspace, qualunque il ruolo e
     * il gettone della persona. Un'azienda che non ha un profilo scritto risponde coi cinque testi e `confermato_il` a null, senza scrivere niente.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraProfiloAzienda(Request $richiesta, string $azienda): array
    {
        $this->ruoliNellAzienda($this->autentica($richiesta)['persona'], $azienda);

        return [200, ['data' => $this->voceProfilo($azienda)]];
    }

    /**
     * aziende.profilo.modifica (AziendeController::profiloModifica): come aziende.modifica, nello stesso ordine: l'azienda (404, uguale per un'altra e per una
     * che non c'è, prima del corpo), il ruolo (403 a chi è solo membro o ospite), il corpo (422, JSON Merge Patch: ne serve almeno un campo, `null` toglie un
     * testo, al più 2.000 caratteri, `confermato` ammette solo `true`), il freno (quello di aziende.modifica, per persona) e la scrittura. `confermato: true`
     * scrive `confermato_il` la prima volta e poi non lo sposta. Risponde con la forma di aziende.profilo.mostra. Non emette eventi.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaProfiloAzienda(Request $richiesta, array $corpo, string $azienda): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $ruoli = $this->ruoliNellAzienda($persona, $azienda);

        if (! in_array('proprietario', $ruoli, true) && ! in_array('amministratore', $ruoli, true)) {
            throw new Problema('permesso_negato');
        }

        $regole = ['confermato' => ['sometimes', 'bail', 'boolean:strict', 'accepted']];

        foreach (self::TESTI_PROFILO as $testo) {
            $regole[$testo] = ['sometimes', 'nullable', 'bail', 'string', 'max:2000'];
        }

        $campi = $this->testi->validaStretta($corpo, $regole);

        if ($campi === []) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', array_keys($regole))]),
                'regola' => 'obbligatorio',
                'pointer' => '#',
            ]]);
        }

        $this->frena('freni:persona:aziende.profilo.modifica:'.$persona, self::FRENI['azienda_modifiche'], self::ORA);

        $conferma = ($campi['confermato'] ?? false) === true;
        $testi = array_intersect_key($campi, array_flip(self::TESTI_PROFILO));
        $profilo = $this->profiliAziende[$azienda] ?? null;

        // Un profilo che nasce senza testo né conferma (solo `null`) non ha niente da tenere: la riga non nasce.
        if ($profilo === null && array_filter($testi, fn (mixed $testo) => $testo !== null) === [] && ! $conferma) {
            return [200, ['data' => $this->voceProfilo($azienda)]];
        }

        $profilo ??= [...array_fill_keys(self::TESTI_PROFILO, null), 'confermato_il' => null];
        $profilo = [...$profilo, ...$testi];

        if ($conferma && $profilo['confermato_il'] === null) {
            $profilo['confermato_il'] = now()->toImmutable()->startOfMillisecond();
        }

        $this->profiliAziende[$azienda] = $profilo;

        return [200, ['data' => $this->voceProfilo($azienda)]];
    }

    /**
     * Lo schema AziendaProfilo: i cinque testi e `confermato_il`, tutti null se l'azienda non ha scritto il profilo.
     *
     * @return array<string, string|null>
     */
    private function voceProfilo(string $azienda): array
    {
        $profilo = $this->profiliAziende[$azienda] ?? [];
        $voce = [];

        foreach (self::TESTI_PROFILO as $testo) {
            $voce[$testo] = $profilo[$testo] ?? null;
        }

        $confermato = $profilo['confermato_il'] ?? null;

        return [...$voce, 'confermato_il' => $confermato instanceof CarbonInterface ? self::iso($confermato) : null];
    }

    /**
     * aziende.workspace.elenca (AziendeController::workspaceElenca): i workspace dell'azienda di cui la persona è membro,
     * ognuno col ruolo che ha lì, in ordine di nome e poi di id, a pagine. I parametri della lista si controllano prima
     * dell'azienda (ListaRequest viene prima del metodo): un limite sbagliato su un'azienda altrui è 422, non 404.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaWorkspaceDellAzienda(Request $richiesta, string $azienda): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        // Con `eliminati=true` i soli workspace con l'eliminazione viva e la finestra aperta, a chi ne era proprietario o amministratore (#2601);
        // senza, quelli vivi. Il cursore è legato al filtro, come in AziendaWorkspaceElencaRequest::lista().
        $eliminati = (self::query($richiesta)['eliminati'] ?? null) === 'true';
        $voci = function () use ($persona, $azienda, $eliminati) {
            $ruoli = $this->ruoliNellAzienda($persona, $azienda);
            $ruoli = array_filter($ruoli, fn (string $ruolo, string $id) => $eliminati
                ? in_array($ruolo, ['proprietario', 'amministratore'], true) && isset($this->eliminazioni[$id]) && $this->eliminazioni[$id]->isFuture()
                : ! isset($this->eliminazioni[$id]), ARRAY_FILTER_USE_BOTH);

            return array_values(array_map(fn (string $id) => $this->conRuolo($id, $ruoli[$id], $persona), array_keys($ruoli)));
        };

        return $this->pagina($richiesta, 'aziende.workspace.elenca'.($eliminati ? ':eliminati' : ''), 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->workspace[$id]) ? self::perNomeEId($this->workspace[$id]) : null,
            regole: ['eliminati' => ['sometimes', 'in:true,false', 'string']]);
    }

    /**
     * io.aziende.elenca (IoAziendeController::elenca): le aziende dei workspace di cui la persona del gettone è membro, una
     * volta sola ciascuna, in ordine di nome (maiuscole e accenti non contano) e poi di id, a pagine col solo id. Vale ogni
     * gettone della persona, anche quello dell'accesso. Il nome è quello che l'azienda ebbe alla nascita.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAziende(Request $richiesta): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $uscite = $this->ostacoliDelleAziende($persona);
        $voci = [];

        foreach ($this->membri as $workspace => $ruoli) {
            if (isset($ruoli[$persona])) {
                $id = $this->workspace[$workspace]['azienda_id'];
                // Solo questo elenco porta ciò che dice se la persona può lasciare l'azienda (Forme::aziendaConUscita, #2740).
                $voci[$id] = [...$this->voceAzienda($id), 'uscita_negata' => $uscite[$id]['ostacolo'] ?? null, 'uscita_negata_workspace' => ($uscite[$id]['ostacolo'] ?? null) === null ? [] : $uscite[$id]['workspace']];
            }
        }

        return $this->pagina($richiesta, 'io.aziende.elenca', 'id', array_values($voci), self::perNomeEId(...),
            fn (string $id) => isset($this->aziende[$id]) ? self::perNomeEId($this->voceAzienda($id)) : null);
    }

    /**
     * Un'azienda nuova, col nome del workspace che la fa nascere (Workspace::booted del backoffice), e il suo id; i dati
     * (partita IVA, settore, persone, sito) sono quelli dati a io.workspace.crea, `null` se non dati.
     *
     * @param  array<string, string>  $dati
     */
    private function nuovaAzienda(string $nome, array $dati = []): string
    {
        $id = self::id();
        $this->aziende[$id] = $nome;
        $this->datiAziende[$id] = ['partita_iva' => null, 'settore' => null, 'persone' => null, 'sito' => null, 'paese' => null, 'valuta' => null, 'fuso_orario' => null, 'lingua' => null, 'indirizzo' => null, 'email' => null, 'telefono' => null, 'logo_aggiornato_il' => null, ...$dati];

        return $id;
    }

    /**
     * Lo schema Azienda (Forme::azienda): id, nome e i quattro dati dell'azienda.
     *
     * @return array<string, mixed>
     */
    private function voceAzienda(string $id): array
    {
        return ['id' => $id, 'nome' => $this->aziende[$id], ...($this->datiAziende[$id] ?? ['partita_iva' => null, 'settore' => null, 'persone' => null, 'sito' => null, 'paese' => null, 'valuta' => null, 'fuso_orario' => null, 'lingua' => null, 'indirizzo' => null, 'email' => null, 'telefono' => null, 'logo_aggiornato_il' => null])];
    }

    /**
     * io.workspace.crea (IoWorkspaceController::crea): un workspace nuovo, di cui la persona del gettone è proprietaria.
     * Nell'ordine del backoffice: la Idempotency-Key (il metodo è della persona, non del workspace del gettone: la stessa
     * chiave vale per la persona, ma il metodo vuole il gettone dell'accesso: uno di un workspace è 403 prima di ogni altra cosa), l'email non verificata (403, prima del corpo), il corpo (422 su `nome`; un campo in più
     * si ignora, come Corpo::soloCorpo, perché un corpo con un campo in più non rompe una rotta nata prima della regola), l'azienda che non è della persona (404, come un id altrui) o dove è solo membro (403 permesso_negato), il freno di
     * workspace nuovi all'ora per persona (429; una risposta ripetuta dalla chiave non arriva al freno); poi nasce, con
     * un'azienda sua se non ne dà una. Il workspace nasce con le app disponibili attive: pm (#1577), flow, crm (#5651). La risposta è lo schema WorkspaceConRuolo, senza
     * `Location` (il contratto ha il solo `Link`).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaWorkspaceDellaPersona(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $chi['workspace'] = '';

        return $this->conIdempotenza($richiesta, 'io.workspace.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $persona = $chi['persona'];

            if ($this->persone[$persona]['email_verificata_il'] === null) {
                throw new Problema('email_non_verificata');
            }

            $campi = $this->testi->validaConOggetti($corpo, [
                'nome' => ['required', 'string', 'max:255', new NomeScritto],
                'azienda_id' => ['sometimes', 'string'],
                'settore' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::SETTORI)],
                'lingua_contenuti' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(Testi::LINGUE)],
                'colore' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::COLORI)],
                'membri' => ['sometimes', 'nullable', 'bail', 'array', 'list', 'max:'.self::MEMBRI_INIZIALI],
                'membri.*' => ['bail', 'array'],
                'membri.*.persona' => ['bail', 'required', 'string', 'max:26', 'distinct'],
                'membri.*.ruolo' => ['bail', 'required', 'string', Rule::in(['amministratore', 'membro', 'ospite'])],
                'azienda' => ['sometimes', 'nullable', 'array', 'prohibits:azienda_id'],
                'accordo_trattamento_dati_accettato' => ['sometimes', 'nullable', 'boolean:strict'],
                'azienda.partita_iva' => ['sometimes', 'nullable', 'bail', 'string', 'max:40', 'regex:/^(?=[A-Za-z0-9 .]*$)(?:[ .]*[A-Za-z0-9]){8,14}[ .]*$/'],
                'azienda.settore' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::SETTORI)],
                'azienda.persone' => ['sometimes', 'nullable', 'bail', 'string', Rule::in(self::PERSONE)],
                'azienda.sito' => ['sometimes', 'nullable', 'bail', 'string', 'max:255', 'url:http,https'],
            ], ['azienda' => ['partita_iva', 'settore', 'persone', 'sito']]);
            $this->rifiutaICampiEstraneiDeiMembri($corpo['membri'] ?? null);
            $azienda = $campi['azienda_id'] ?? null;
            $datiAzienda = array_filter($campi['azienda'] ?? [], fn (mixed $valore) => $valore !== null);

            if (isset($datiAzienda['partita_iva'])) {
                $datiAzienda['partita_iva'] = strtoupper((string) preg_replace('/[ .]/', '', (string) $datiAzienda['partita_iva']));
            }

            // Nessun workspace dell'azienda di cui la persona sia membro: 404 (N9). Solo membro: 403, perché l'azienda la
            // conosce già (#1537, dal 10/10 `a28ebac`). Il 404 e il 403 vengono prima del freno e non contano.
            if ($azienda !== null) {
                $ruoli = $this->ruoliNellAzienda($persona, $azienda);

                if (! in_array('proprietario', $ruoli, true) && ! in_array('amministratore', $ruoli, true)) {
                    throw new Problema('permesso_negato');
                }
            }

            // I membri iniziali (#2012, C.2): dopo il 404 e il 403 dell'azienda, prima dell'accordo.
            $membriIniziali = $this->controllaIMembri($persona, $azienda, $campi['membri'] ?? []);

            // L'accordo sul trattamento dei dati (#1700): dopo il 404 e il 403 dell'azienda, prima del freno e di ogni scrittura.
            $accordo = $this->richiediAccordo($azienda, $campi['accordo_trattamento_dati_accettato'] ?? null);

            $this->frena('freni:persona:io.workspace.crea:'.$persona, self::FRENI['workspace'], self::ORA);

            // Ogni membro iniziale è un invito, cioè una mail: gli stessi conti di workspace.inviti.crea, per chi invita e per l'email invitata.
            foreach ($membriIniziali as [$invitata]) {
                $this->frena('inviti-persona:'.$persona, self::FRENI['inviti_per_persona_al_giorno'], 86400);
                $this->frena('inviti:'.$this->persone[$invitata]['email'], self::FRENI['inviti_per_email'], self::ORA);
            }

            $id = self::id();
            $this->workspace[$id] = [
                'id' => $id,
                'nome' => $campi['nome'],
                'slug' => $this->nuovoSlug($campi['nome']),
                'azienda_id' => $azienda ?? $this->nuovaAzienda($campi['nome'], array_map(strval(...), $datiAzienda)),
                'settore' => $campi['settore'] ?? null,
                'lingua_contenuti' => $campi['lingua_contenuti'] ?? $this->persone[$persona]['lingua'],
            ];

            // Il colore (#2012, C.1): uno della palette; senza, o null, il workspace è neutral (nessuna riga in `colori`).
            if (isset($campi['colore'])) {
                $this->colori[$id] = (string) $campi['colore'];
            }

            if ($accordo && $this->accordoLegale !== null) {
                $this->accordiAccettati[$this->workspace[$id]['azienda_id']][$this->accordoLegale['versione']] = true;
            }

            $this->entra($id, $persona, 'proprietario');
            $this->nascitaDelWorkspace($id, $persona);
            // Le app pm (#1577), flow (#3550), project (#4542), aiboard (#5550), crm e bookings (#5651) e business (Amministrazione, zr-pm-ac 30/12)
            // nascono attive, come nel backoffice quando il catalogo le dà disponibili (IoWorkspaceController::APP_CHE_NASCONO_ATTIVE):
            // un workspace appena nato non ha anteprime.
            foreach (['pm', 'flow', 'project', 'aiboard', 'crm', 'bookings', 'business'] as $app) {
                if (self::CATALOGO[$app] === 'disponibile') {
                    $this->attive[$id][$app] = true;
                }
            }

            // Chi si invita entra con un invito da accettare, mai con un ingresso diretto: la mail parte da ultimoInvito().
            foreach ($membriIniziali as [$invitata, $ruolo]) {
                $invito = self::id();
                $adesso = now()->toImmutable()->startOfMillisecond();
                $email = $this->persone[$invitata]['email'];
                $this->inviti[$invito] = [
                    'id' => $invito,
                    'workspace' => $id,
                    'email' => $email,
                    'ruolo' => $ruolo,
                    'reinvii' => 0,
                    'invitante' => $persona,
                    'codice' => $this->nuovoCodiceDiOttoCifre(),
                    'scade' => $adesso->addDays(self::GIORNI_DELL_INVITO),
                    'creato_il' => $adesso,
                ];
                $this->postaInviti[$email] = $this->inviti[$invito]['codice'];
            }

            return [201, ['data' => $this->conRuolo($id, 'proprietario', $chi['persona'])], []];
        });
    }

    /** Ogni elemento di `membri` ha solo `persona` e `ruolo`: un altro nome è 422 campo_estraneo (IoWorkspaceController::rifiutaICampiEstraneiDeiMembri). Viene prima del 404 e del 403 dell'azienda. */
    private function rifiutaICampiEstraneiDeiMembri(mixed $grezzo): void
    {
        $errori = [];

        foreach (is_array($grezzo) ? $grezzo : [] as $posto => $membro) {
            foreach (is_array($membro) ? array_keys($membro) : [] as $nome) {
                if (! in_array($nome, ['persona', 'ruolo'], true)) {
                    $errori[] = ['detail' => $this->testi->testo('validation.prohibited', ['attribute' => "membri.{$posto}.{$nome}"]), 'regola' => Regola::CAMPO_ESTRANEO, 'pointer' => "#/membri/{$posto}/{$nome}"];
                }
            }
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }
    }

    /**
     * I membri iniziali di io.workspace.crea (IoWorkspaceController::controllaIMembri, #2012 C.2): ognuno entra con un invito, anche se è
     * della stessa azienda. Si può invitare solo una persona che è già membro di un workspace dell'azienda del workspace nuovo, e non chi lo
     * crea: tutto il resto (un'altra persona, una che non c'è, un'altra azienda) è 422 `valore_non_ammesso` su `#/membri/N/persona`,
     * uguale nei casi (G11). Senza `azienda_id` `membri` è 422 `campo_vietato`. Ogni elemento ha solo `persona` e `ruolo`: un altro nome
     * è 422 `campo_estraneo` su `#/membri/N/<nome>`. Un corpo senza `membri` non cambia.
     *
     * @param  mixed  $grezzo  `membri` come è arrivato nel corpo
     * @param  list<array{persona: string, ruolo: string}>  $membri  quelli validati
     * @return list<array{0: string, 1: string}> chi invitare e con quale ruolo, nell'ordine del corpo
     */
    private function controllaIMembri(string $chi, ?string $azienda, array $membri): array
    {
        $errori = [];

        if ($membri === []) {
            return [];
        }

        if ($azienda === null) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.prohibited', ['attribute' => 'membri']), 'regola' => Regola::CAMPO_VIETATO, 'pointer' => '#/membri']]);
        }

        $inviti = [];

        foreach (array_values($membri) as $posto => $membro) {
            $persona = $membro['persona'];
            // Un workspace dell'azienda in cui sono membri tutte e due, chi chiama e la persona (zr-pm, 24/10, nota 16350).
            $ammessa = $persona !== $chi && isset($this->persone[$persona]) && array_filter(
                $this->workspace,
                fn (array $workspace, string $id) => $workspace['azienda_id'] === $azienda && isset($this->membri[$id][$persona], $this->membri[$id][$chi]),
                ARRAY_FILTER_USE_BOTH,
            ) !== [];

            if (! $ammessa) {
                $errori[] = ['detail' => $this->testi->testo('validation.in', ['attribute' => "membri.{$posto}.persona"]), 'regola' => Regola::VALORE_NON_AMMESSO, 'pointer' => "#/membri/{$posto}/persona"];

                continue;
            }

            $inviti[] = [$persona, $membro['ruolo']];
        }

        if ($errori !== []) {
            throw new Problema('dati_non_validi', $errori);
        }

        return $inviti;
    }

    /**
     * assistenti.attivazioni.elenca (AttivazioniController::elenca, #4289): gli assistenti AI del catalogo nell'ordine del catalogo, ognuno nel workspace
     * del gettone. Il finto non ha le chiavi degli assistenti (sempre `nessuna_chiave`); lo stato e lo Slack li dà assistenti.attivazioni.modifica, e chi
     * nessuno ha mai toccato è `spento`, senza messaggi diretti e senza canali. Il filtro `agente` restringe a un assistente, e un codice fuori
     * dal catalogo è 422 sul parametro. Lo leggono i tre ruoli; l'ospite no (403, dalla guardia del workspace).
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaAttivazioniDegliAssistenti(Request $richiesta): array
    {
        $workspace = $this->delWorkspace($richiesta);
        $posizione = fn (string $agente) => [sprintf('%02d', (int) array_search($agente, self::ASSISTENTI, true))];

        return $this->pagina($richiesta, 'assistenti.attivazioni.elenca', 'agente',
            function () use ($richiesta, $workspace): array {
                $filtro = self::query($richiesta)['agente'] ?? null;

                return array_map(fn (string $agente) => $this->voceAttivazione($workspace, $agente), $filtro === null ? self::ASSISTENTI : [$filtro]);
            },
            fn (array $voce) => $posizione($voce['agente']),
            fn (string $agente) => in_array($agente, self::ASSISTENTI, true) ? $posizione($agente) : null,
            regole: ['agente' => ['sometimes', 'string', 'max:40', Rule::in(self::ASSISTENTI)]]);
    }

    /**
     * L'attivazione di un assistente com'è nella risposta (AttivazioniController::forma): codice, stato, Slack e la chiave, che il finto non ha.
     *
     * @return array<string, mixed>
     */
    private function voceAttivazione(string $workspace, string $agente): array
    {
        $riga = $this->attivazioni[$workspace][$agente] ?? null;

        return [
            'agente' => $agente,
            'stato' => $riga['stato'] ?? 'spento',
            'slack' => ['messaggi_diretti' => $riga['messaggi_diretti'] ?? false, 'canali_permessi' => $riga['canali_permessi'] ?? []],
            'chiave' => ['valida' => false, 'motivo' => 'nessuna_chiave'],
        ];
    }

    /**
     * assistenti.attivazioni.modifica (AttivazioniController::modifica): i soli campi mandati, come JSON Merge Patch (`slack` si fonde, i canali si
     * sostituiscono), a proprietario e amministratore. Nell'ordine del backoffice: il ruolo (403), l'agente del catalogo (404), il corpo chiuso e
     * valido per intero (422, almeno un campo, col pointer `#`), poi la sospensione: `sospeso` mette la sospensione del workspace (non cambia quella
     * dello staff), `attivo` e `spento` la tolgono, e su una sospensione dello staff sono 409 `sospeso_dallo_staff` senza scrivere niente.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaAttivazioneDiUnAssistente(Request $richiesta, array $corpo, string $agente): array
    {
        $workspace = $this->conWorkspace($richiesta, ['proprietario', 'amministratore'])['workspace'];

        if (! in_array($agente, self::ASSISTENTI, true)) {
            throw new Problema('non_trovato');
        }

        $regole = [
            'stato' => ['sometimes', 'string', Rule::in(['attivo', 'spento', 'sospeso'])],
            'slack' => ['sometimes', 'array'],
            'slack.messaggi_diretti' => ['sometimes', 'boolean:strict'],
            'slack.canali_permessi' => ['bail', 'sometimes', 'array', 'list', 'max:50'],
            'slack.canali_permessi.*' => ['string', 'max:32', 'regex:/^[CG][A-Z0-9]+$/D', 'distinct'],
        ];
        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($campi === []) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => 'stato, slack']),
                'regola' => 'obbligatorio',
                'pointer' => '#',
            ]]);
        }

        $riga = $this->attivazioni[$workspace][$agente] ?? ['stato' => 'spento', 'da' => null, 'messaggi_diretti' => false, 'canali_permessi' => []];
        $stato = $campi['stato'] ?? null;

        if ($stato !== null) {
            if ($riga['da'] === 'staff' && $stato !== 'sospeso') {
                throw new Problema('sospeso_dallo_staff');
            }

            if ($stato === 'sospeso') {
                if ($riga['stato'] !== 'sospeso') {
                    $riga['stato'] = 'sospeso';
                    $riga['da'] = 'workspace';
                }
            } else {
                $riga['stato'] = $stato;
                $riga['da'] = null;
            }
        }

        if (array_key_exists('messaggi_diretti', $campi['slack'] ?? [])) {
            $riga['messaggi_diretti'] = (bool) $campi['slack']['messaggi_diretti'];
        }

        if (array_key_exists('canali_permessi', $campi['slack'] ?? [])) {
            $riga['canali_permessi'] = array_values($campi['slack']['canali_permessi']);
        }

        $this->attivazioni[$workspace][$agente] = $riga;

        return [200, ['data' => $this->voceAttivazione($workspace, $agente)]];
    }

    /**
     * Sospende un assistente per conto dello staff, come lo staff del sistema (la sospensione che solo lo staff toglie): assistenti.attivazioni.modifica
     * con `attivo` o `spento` è allora 409 `sospeso_dallo_staff`. Per provare quel ramo, che nessuna rotta del finto raggiunge.
     *
     * @param  array<string, mixed>  $workspace  un workspace di workspace()
     */
    public function sospendiAssistenteDalloStaff(array $workspace, string $agente): self
    {
        $id = $workspace['id'] ?? null;

        if (! is_string($id) || ! isset($this->workspace[$id])) {
            throw new InvalidArgumentException('Il workspace non è del finto: nasce con workspace().');
        }

        if (! in_array($agente, self::ASSISTENTI, true)) {
            throw new InvalidArgumentException("L'assistente «{$agente}» non è del catalogo: ".implode(', ', self::ASSISTENTI).'.');
        }

        $riga = $this->attivazioni[$id][$agente] ?? ['stato' => 'spento', 'da' => null, 'messaggi_diretti' => false, 'canali_permessi' => []];
        $this->attivazioni[$id][$agente] = ['stato' => 'sospeso', 'da' => 'staff'] + $riga;

        return $this;
    }

    /**
     * app.elenca (AppController::elenca): le app del catalogo in ordine di codice, ognuna col suo stato nel workspace del
     * gettone: `attivo` se il catalogo la dà disponibile e il workspace l'ha attivata (app.modifica, attivaApp()), se no
     * quello del catalogo. Il cursore porta il codice, e la pagina dopo parte dal
     * codice dopo. All'ospite (#3591) solo le app di OSPITE_APP.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaApp(Request $richiesta): array
    {
        $workspace = $this->delWorkspace($richiesta);
        $ospite = $this->membri[$workspace][$this->autentica($richiesta)['persona']] === 'ospite';
        $voci = [];

        foreach (self::CATALOGO as $codice => $stato) {
            // L'ospite (#3591) vede solo le app in cui può entrare: il filtro sta prima della pagina.
            if ($ospite && ! in_array($codice, self::OSPITE_APP, true)) {
                continue;
            }

            $voci[] = $this->voceApp($codice, $this->appAttiva($workspace, $codice) ? 'attivo' : $stato);
        }

        return $this->pagina($richiesta, 'app.elenca', 'codice', $voci, fn (array $app) => [$app['codice']], fn (string $codice) => [$codice]);
    }

    /**
     * app.modifica (AppController::modifica): attiva o disattiva un'app nel workspace del gettone. Nell'ordine del
     * backoffice: il ruolo (il middleware `workspace:proprietario,amministratore`, prima dell'app e del corpo), l'app del
     * catalogo (404), il corpo (422), e un'app in arrivo non cambia (409). Lo stato che ha già non scrive niente.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaApp(Request $richiesta, array $corpo, string $app): array
    {
        $workspace = $this->conWorkspace($richiesta, ['proprietario', 'amministratore'])['workspace'];

        if (! isset(self::CATALOGO[$app])) {
            throw new Problema('non_trovato');
        }

        $stato = (string) $this->testi->validaStretta($corpo, ['stato' => ['required', 'string', Rule::in(['attivo', 'disponibile'])]])['stato'];

        if (self::CATALOGO[$app] !== 'disponibile') {
            throw new Problema('app_in_arrivo');
        }

        if ($stato === 'attivo') {
            $this->attive[$workspace][$app] = true;
        } else {
            unset($this->attive[$workspace][$app]);
        }

        return [200, ['data' => $this->voceApp($app, $stato)]];
    }

    /**
     * ingressi.crea (IngressiController::crea): il codice monouso per un'app attiva nel workspace del gettone, per la
     * persona del gettone. L'indirizzo di ritorno è quello dell'app (ritorno()), mai della richiesta: un campo `ritorno`
     * nel corpo è 422 come ogni altro. Il corpo si guarda prima, poi l'app attiva (403), poi l'indirizzo (503).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaIngresso(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $workspace = $chi['workspace'];
        $campi = $this->testi->validaStretta($corpo, [
            'app' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]*$/', Rule::in(array_keys(self::CATALOGO))],
            'sfida' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
        ]);
        $app = (string) $campi['app'];

        if (! $this->siEntra($workspace, $app)) {
            throw new Problema('app_non_attiva');
        }

        $ritorno = $this->ritorni[$app] ?? '';

        if ($ritorno === '') {
            throw new Problema('servizio_non_disponibile');
        }

        $codice = self::base64url(random_bytes(32));
        $scade = now()->getTimestamp() + self::SECONDI_DELL_INGRESSO;
        $this->ingressi[$codice] = ['accesso' => $chi['accesso'], 'workspace' => $workspace, 'app' => $app, 'sfida' => (string) $campi['sfida'], 'scade' => $scade];

        return [201, ['data' => ['codice' => $codice, 'ritorno' => $ritorno, 'scade_il' => self::iso(CarbonImmutable::createFromTimestampUTC($scade))]]];
    }

    /**
     * ingressi.clienti.crea (IngressiController::clientiCrea, #3304): il codice monouso per un cliente senza workspace, per la persona del gettone dell'accesso (il
     * gettone di un workspace è 403 gettone_con_workspace, prima del corpo). `app` dev'essere un'app con uno spazio per i clienti (422 sul campo), il ritorno è quello
     * dell'app (ritorno()), https e senza `#` (altrimenti 503), mai della richiesta: un campo `ritorno` nel corpo è 422 come ogni altro.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaIngressoCliente(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $campi = $this->testi->validaStretta($corpo, [
            'app' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]*$/', Rule::in(self::APP_PER_I_CLIENTI)],
            'sfida' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
        ]);
        $app = (string) $campi['app'];
        $ritorno = $this->ritorni[$app] ?? '';

        if (! str_starts_with($ritorno, 'https://') || str_contains($ritorno, '#')) {
            throw new Problema('servizio_non_disponibile');
        }

        $codice = self::base64url(random_bytes(32));
        $scade = now()->getTimestamp() + self::SECONDI_DELL_INGRESSO;
        $this->ingressi[$codice] = ['accesso' => $chi['accesso'], 'workspace' => null, 'app' => $app, 'sfida' => (string) $campi['sfida'], 'scade' => $scade];

        return [201, ['data' => ['codice' => $codice, 'ritorno' => $ritorno, 'scade_il' => self::iso(CarbonImmutable::createFromTimestampUTC($scade))]]];
    }

    /**
     * ingressi.scambio.crea (IngressiController::scambio), senza gettone: il codice vale una volta e per 60 secondi, e il
     * verificatore deve avere la sfida data (SHA-256, base64url). Il freno è per codice, mai per IP. Ogni scambio che non
     * riesce è la stessa 422 verifica_non_riuscita: un verificatore sbagliato consuma il codice, come uno scaduto.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function scambiaIngresso(array $corpo): array
    {
        $campi = $this->testi->validaStretta($corpo, [
            'codice' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'verificatore' => ['sometimes', 'nullable', 'string', 'min:43', 'max:128', 'regex:/^[A-Za-z0-9._~-]+$/'],
        ]);
        $codice = (string) $campi['codice'];
        $this->frena('ingresso:'.$codice, self::SCAMBI, self::MINUTO);

        $ingresso = $this->ingressi[$codice] ?? null;
        unset($this->ingressi[$codice]);

        // Il codice di un «Accedi come» (#2914) non ha verificatore: la legatura è al client dell'app.
        if ($ingresso !== null && isset($ingresso['assistenza'])) {
            return $this->apriLAssistenza($ingresso, $campi);
        }

        // Il codice dello staff (#3445): PKCE e il solo client `superadmin` (o il generico `finto` dei test), mai uno di sistema. Dà il gettone dello staff, senza secondo fattore.
        if ($ingresso !== null && isset($ingresso['staff'])) {
            return $this->apriLoStaff($ingresso, $campi);
        }

        // Solo il client firmato dell'app del codice, o uno di sistema (#3344): senza firma o con quella di un altro client è la stessa 422, e il codice è già consumato.
        if ($ingresso === null || $ingresso['scade'] <= now()->getTimestamp()
            || ! isset($campi['verificatore']) || ! hash_equals($ingresso['sfida'], self::base64url(hash('sha256', (string) $campi['verificatore'], true)))
            || ! in_array($this->clienteFirmato, [self::CLIENTE, ...(self::CLIENT_DELL_APP[$ingresso['app']] ?? []), ...self::CLIENT_DI_SISTEMA], true)) {
            throw new Problema('verifica_non_riuscita', verifica: 'ingresso');
        }

        $accesso = $this->accessi[$ingresso['accesso']] ?? null;

        // Il codice di un cliente (#3304) non ha workspace: dà il gettone ristretto della persona, se l'app ha ancora uno spazio per i clienti.
        if ($ingresso['workspace'] === null) {
            if ($accesso === null || $accesso['chiuso'] || ! $this->scadenza($accesso)->gt(now()) || ! in_array($ingresso['app'], self::APP_PER_I_CLIENTI, true)) {
                throw new Problema('verifica_non_riuscita', verifica: 'ingresso');
            }

            return [201, ['data' => $this->emetti($ingresso['accesso'], null, null, 'cliente')]];
        }

        if ($accesso === null || $accesso['chiuso'] || ! $this->scadenza($accesso)->gt(now())
            || ! isset($this->membri[$ingresso['workspace']][$accesso['utente']]) || ! $this->siEntra($ingresso['workspace'], $ingresso['app'])
            // Come gettoni.crea, lo scambio non riapre un workspace con l'eliminazione programmata (#2682): il codice è già consumato.
            || isset($this->eliminazioni[$ingresso['workspace']])) {
            throw new Problema('verifica_non_riuscita', verifica: 'ingresso');
        }

        return [201, ['data' => $this->emetti($ingresso['accesso'], $ingresso['workspace'])]];
    }

    /**
     * password.recupero.crea (PasswordController::recupero), senza gettone: 202 con la sola email, la stessa risposta per
     * un'email con un account e per una senza. Nell'ordine del backoffice: l'email, il suo freno, Turnstile prima di
     * cercare l'account, poi il codice, che parte solo a un account e se i freni degli invii lo ammettono.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaRecupero(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'email' => self::REGOLE_EMAIL,
            'turnstile' => ['sometimes', 'nullable', 'string', 'max:'.self::LUNGHEZZA_TURNSTILE],
        ] + self::regoleSfida());
        $email = self::normalizza($dati['email']);
        $this->frena('recuperi:'.$email, self::FRENI['recuperi'], self::MINUTO);
        $this->controllaAntiRobot($dati['turnstile'] ?? null, $dati['sfida'] ?? null);

        // I freni contano ogni email, con o senza account (RecuperoPassword::chiedi).
        foreach (self::INVII as $freno => [$invii]) {
            if ($this->freni->tooManyAttempts("recupero-{$freno}:{$email}", $invii)) {
                return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
            }
        }

        foreach (self::INVII as $freno => [, $secondi]) {
            $this->freni->hit("recupero-{$freno}:{$email}", $secondi);
        }

        $persona = $this->conEmail($email);

        if ($persona !== null) {
            $this->recuperi[$persona] = ['codice' => $this->codiceNuovo($email), 'tentativi' => 0, 'scade' => now()->getTimestamp() + self::MINUTI_DEL_CODICE * 60];
            $this->posta[$email] = $this->recuperi[$persona]['codice'];
        }

        return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
    }

    /**
     * password.reimpostazione.crea (PasswordController::reimpostazione), senza gettone: 204 se il codice è giusto. La
     * password nuova vale, la vecchia no, e tutti gli accessi della persona si chiudono coi loro gettoni. Ogni altro esito
     * (un'email senza account, un codice sbagliato, scaduto, già usato o esaurito) è la stessa 422 verifica_non_riuscita.
     * Una password che non va è 422 sul campo prima di toccare il codice, che resta buono; il freno si conta prima.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, null}
     */
    private function reimposta(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'email' => self::REGOLE_EMAIL,
            'codice' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', new SenzaCarattereNullo, 'min:12'],
        ]);
        $email = self::normalizza($dati['email']);
        $this->frena('reimpostazioni:'.$email, self::FRENI['reimpostazioni'], self::MINUTO);

        // Have I Been Pwned del backoffice (PasswordNuova::controlla), dopo il freno: la password trapelata è del finto.
        $this->testi->valida(['password' => $dati['password']], ['password' => [function (string $campo, mixed $valore, Closure $fail) {
            if ($valore === self::PASSWORD_TRAPELATA) {
                $this->testi->dichiara($campo, 'valore_non_ammesso');
                $fail('validation.password.uncompromised')->translate();
            }
        }]]);

        $persona = $this->conEmail($email);

        if ($persona === null || ! $this->provaRecupero($persona, $dati['codice'])) {
            throw new Problema('verifica_non_riuscita', verifica: 'password');
        }

        $this->persone[$persona]['password'] = $dati['password'];

        if ($this->persone[$persona]['email_verificata_il'] === null) {
            $this->persone[$persona]['email_verificata_il'] = now()->toImmutable();
        }

        foreach ($this->accessi as $id => $accesso) {
            if ($accesso['utente'] === $persona) {
                $this->accessi[$id]['chiuso'] = true;
            }
        }

        unset($this->recuperi[$persona]);

        return [204, null];
    }

    /**
     * Prova il codice di recupero (RecuperoPassword::reimposta): true se è giusto; false se è sbagliato, scaduto, già
     * usato, esaurito, o se la persona ha già sbagliato 10 codici nel giorno. Il tentativo si conta prima del confronto,
     * e il codice si consuma solo dalla reimpostazione che riesce.
     */
    private function provaRecupero(string $persona, #[SensitiveParameter] string $codice): bool
    {
        $stato = $this->recuperi[$persona] ?? null;
        $errori = "errori-recupero:{$persona}";

        if ($stato === null || $stato['scade'] - now()->getTimestamp() <= 0 || $stato['tentativi'] >= self::TENTATIVI
            || $this->freni->tooManyAttempts($errori, self::ERRORI_AL_GIORNO)) {
            return false;
        }

        $this->recuperi[$persona]['tentativi']++;

        if (! hash_equals($stato['codice'], $codice)) {
            $this->freni->hit($errori, 86400);

            return false;
        }

        return true;
    }

    /** Un codice di 6 cifre, mai uguale all'ultimo partito per l'email: un test che ne chiede uno nuovo lo vede da ultimoCodice(). */
    private function codiceNuovo(string $email): string
    {
        do {
            $codice = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        } while ($codice === ($this->posta[$email] ?? null));

        return $codice;
    }

    /**
     * Il workspace del gettone della richiesta, e col ruolo il middleware `workspace:<ruoli>` del backoffice: al gettone
     * dell'accesso 403 gettone_senza_workspace, a chi ha un altro ruolo 403 permesso_negato, prima del corpo e delle risorse.
     *
     * @param  list<string>  $ruoli  vuoto: tutti
     * @return array{persona: string, accesso: string, workspace: string}
     */
    private function conWorkspace(Request $richiesta, array $ruoli = []): array
    {
        $chi = $this->autentica($richiesta);
        $workspace = $chi['workspace'] ?? throw new Problema('gettone_senza_workspace');

        $ruolo = $this->membri[$workspace][$chi['persona']];

        if ($ruoli !== [] && ! in_array($ruolo, $ruoli, true)) {
            throw new Problema('permesso_negato');
        }

        if ($ruoli === []) {
            $this->rifiutaLOspite($richiesta, $ruolo);
        }

        return ['persona' => $chi['persona'], 'accesso' => $chi['accesso'], 'workspace' => $workspace];
    }

    /** Se il workspace ha l'app attiva (AppNelWorkspace::attiva): disponibile nel catalogo e attivata da lui. */
    private function appAttiva(string $workspace, string $app): bool
    {
        return ((self::CATALOGO[$app] ?? null) === 'disponibile' || isset($this->anteprime[$workspace][$app])) && isset($this->attive[$workspace][$app]);
    }

    /** Se si può entrare nell'app (AppNelWorkspace::siEntraNel): attiva, o spenta ma disponibile e con una vetrina (#4859). */
    private function siEntra(string $workspace, string $app): bool
    {
        return in_array($app, self::APP_CON_VETRINA, true)
            ? (self::CATALOGO[$app] === 'disponibile' || isset($this->anteprime[$workspace][$app]))
            : $this->appAttiva($workspace, $app);
    }

    /** @return array{codice: string, stato: string, nome: array<string, string>} un'app come la dà il backoffice (Forme::app) */
    private function voceApp(string $codice, string $stato): array
    {
        $nome = [];

        foreach (Testi::LINGUE as $lingua) {
            $nome[$lingua] = self::NOMI[$codice][$lingua] ?? self::NOMI[$codice]['en'] ?? $codice;
        }

        return ['codice' => $codice, 'stato' => $stato, 'nome' => $nome];
    }

    /**
     * workspace.primi-passi.mostra (WorkspacePrimiPassiController::mostra): quali dei primi passi del workspace sono fatti, a ogni ruolo. `account` è
     * fatto con l'email della persona del gettone verificata; `cartella` e `board` ci sono solo con l'app `pm` attiva e contano le righe del workspace
     * fuori dal cestino; `team` e `azienda` ci sono solo per il proprietario e l'amministratore: `team` è fatto con un altro membro o un invito vivo,
     * `azienda` con l'azienda del workspace che ha il settore e le persone. Nessun id, nome o conto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraPrimiPassi(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);
        $workspace = $chi['workspace'];
        $ruolo = $this->membri[$workspace][$chi['persona']];
        $fuoriDalCestino = fn (array $righe): bool => array_filter($righe, fn (array $riga) => $riga['workspace'] === $workspace && $riga['stato'] !== 'cestino') !== [];
        $passi = [['codice' => 'account', 'fatto' => $this->persone[$chi['persona']]['email_verificata_il'] !== null]];

        if ($this->appAttiva($workspace, 'pm')) {
            $passi[] = ['codice' => 'cartella', 'fatto' => $fuoriDalCestino($this->cartelle)];
            $passi[] = ['codice' => 'board', 'fatto' => $fuoriDalCestino($this->boards)];
        }

        if (in_array($ruolo, ['proprietario', 'amministratore'], true)) {
            $altroMembro = array_diff(array_keys($this->membri[$workspace]), [$chi['persona']]) !== [];
            $invitoVivo = array_filter($this->inviti, fn (array $invito) => $invito['workspace'] === $workspace && $invito['scade']->gt(now())) !== [];
            $passi[] = ['codice' => 'team', 'fatto' => $altroMembro || $invitoVivo];
            $dati = $this->datiAziende[$this->workspace[$workspace]['azienda_id']] ?? [];
            $passi[] = ['codice' => 'azienda', 'fatto' => ($dati['settore'] ?? '') !== '' && ($dati['persone'] ?? '') !== ''];
        }

        return [200, ['data' => ['passi' => $passi]]];
    }

    /**
     * workspace.membri.elenca (MembriController::elenca): le persone del workspace del gettone, ognuna con l'id della
     * persona, il nome, l'email e il ruolo, in ordine di nome e poi di id. Il cursore porta l'id della persona, e la sua
     * posizione si rilegge fra tutte le persone del finto.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaMembri(Request $richiesta): array
    {
        $workspace = $this->delWorkspace($richiesta);

        // #4784: `workspace_id` è del solo bearer di regia (`zp_`, che il finto non ha): col gettone, che il workspace lo porta già, è 422 sul parametro, dopo la guardia.
        if (array_key_exists('workspace_id', self::query($richiesta))) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('validation.prohibited', ['attribute' => 'workspace_id']), 'regola' => Regola::CAMPO_VIETATO, 'parameter' => 'workspace_id']]);
        }

        $voci = [];

        foreach (array_keys($this->membri[$workspace]) as $persona) {
            $voci[] = $this->voceMembro($workspace, $persona);
        }

        return $this->pagina($richiesta, 'workspace.membri.elenca', 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->persone[$id]) ? self::perNomeEId(['id' => $id, 'nome' => $this->persone[$id]['nome']]) : null);
    }

    /**
     * workspace.modifica (WorkspaceController::modifica): nome, settore, lingua dei contenuti e colore del workspace del gettone, come
     * JSON Merge Patch, a proprietario e amministratore (403 prima del corpo). Almeno un campo (422 sul corpo intero, `#`). Il nome va da 1
     * a 255 caratteri, senza gli spazi ai bordi; `null` toglie il settore e non cambia né la lingua né il colore; lo slug nasce col workspace e non cambia. Risponde con un elemento di io.workspace.elenca.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaWorkspace(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        $regole = [
            'nome' => ['filled', 'string', 'max:255', new NomeScritto],
            'settore' => ['nullable', 'bail', 'string', Rule::in(self::SETTORI)],
            'lingua_contenuti' => ['nullable', 'bail', 'string', Rule::in(Testi::LINGUE)],
            'colore' => ['nullable', 'bail', 'string', Rule::in(self::COLORI)],
        ];
        $regole += [
            'aspetto_pubblico' => ['nullable', 'bail', 'array', 'min:1'],
            'aspetto_pubblico.tema' => ['bail', 'string', Rule::in(['chiaro', 'scuro'])],
            'aspetto_pubblico.sfondo' => ['nullable', 'bail', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'aspetto_pubblico.principale' => ['nullable', 'bail', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
        ];
        $regole += $this->regoleDelTema($corpo['tema'] ?? null);
        $campi = $this->testi->validaCorpo($corpo, $regole);

        if ($campi === []) {
            throw new Problema('dati_non_validi', [[
                'detail' => $this->testi->testo('regole.almeno_un_campo', ['campi' => implode(', ', array_filter(array_keys($regole), fn (string $chiave) => ! str_contains($chiave, '.')))]),
                'regola' => 'obbligatorio',
                'pointer' => '#',
            ]]);
        }

        foreach (['nome', 'settore', 'lingua_contenuti'] as $campo) {
            if (array_key_exists($campo, $campi) && ($campo === 'settore' || $campi[$campo] !== null)) {
                $this->workspace[$workspace][$campo] = $campi[$campo];
            }
        }

        if (isset($campi['colore'])) {
            $this->colori[$workspace] = (string) $campi['colore'];
        }

        // L'aspetto delle pagine pubbliche (#4211): `null` torna a quello di partenza, un oggetto è un Merge Patch (da `null` si parte con tema chiaro), i colori si salvano minuscoli.
        if (array_key_exists('aspetto_pubblico', $campi)) {
            if ($campi['aspetto_pubblico'] === null) {
                unset($this->aspetti[$workspace]);
            } else {
                $aspetto = $this->aspetti[$workspace] ?? ['tema' => 'chiaro', 'sfondo' => null, 'principale' => null];

                foreach (['tema', 'sfondo', 'principale'] as $chiave) {
                    if (array_key_exists($chiave, $campi['aspetto_pubblico'])) {
                        $valore = $campi['aspetto_pubblico'][$chiave];
                        $aspetto[$chiave] = is_string($valore) && $chiave !== 'tema' ? strtolower($valore) : $valore;
                    }
                }

                $this->aspetti[$workspace] = $aspetto;
            }
        }

        // Il tema del portale (#4699): un oggetto intero che sostituisce il vecchio, `null` lo toglie; i colori si salvano minuscoli e un tema pronto non li porta.
        if (array_key_exists('tema', $campi)) {
            if ($campi['tema'] === null) {
                unset($this->temi[$workspace]);
            } else {
                $personalizzato = $campi['tema']['nome'] === 'personalizzato';
                $this->temi[$workspace] = [
                    'nome' => (string) $campi['tema']['nome'],
                    'sfondo' => $personalizzato ? strtolower((string) $campi['tema']['sfondo']) : null,
                    'principale' => $personalizzato ? strtolower((string) $campi['tema']['principale']) : null,
                ];
            }
        }

        return [200, ['data' => $this->conRuolo($workspace, $this->membri[$workspace][$chi['persona']], $chi['persona'])]];
    }

    /**
     * Le regole di `tema` come TemaDelWorkspace::regole del backoffice: `personalizzato` (il solo nome nel finto, non ha temi pronti) vuole i due colori
     * `#rrggbb`; un nome che non c'è dà il solo errore del nome; un contrasto WCAG 2.2 sotto 4,5 è 422 `non_valida` su `#/tema`, col rapporto e il minimo nel testo.
     *
     * @return array<string, mixed>
     */
    private function regoleDelTema(mixed $tema): array
    {
        $oggetto = is_array($tema) && $tema !== [];
        $nome = $oggetto && is_string($tema['nome'] ?? null) ? $tema['nome'] : null;
        $colore = $nome === 'personalizzato' ? ['required', 'bail', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'] : ['nullable'];

        return [
            'tema' => ['nullable', 'bail', 'array', 'min:1', function (string $attributo, mixed $valore, Closure $rifiuta) {
                if (! is_array($valore) || ($valore['nome'] ?? null) !== 'personalizzato') {
                    return;
                }

                foreach ([$valore['sfondo'] ?? null, $valore['principale'] ?? null] as $colore) {
                    if (! is_string($colore) || preg_match('/^#[0-9a-fA-F]{6}$/D', $colore) !== 1) {
                        return;
                    }
                }

                $luminanze = array_map(function (string $colore): float {
                    $canali = array_map(function (string $esadecimale): float {
                        $valore = hexdec($esadecimale) / 255;

                        return $valore <= 0.03928 ? $valore / 12.92 : (($valore + 0.055) / 1.055) ** 2.4;
                    }, str_split(ltrim($colore, '#'), 2));

                    return 0.2126 * $canali[0] + 0.7152 * $canali[1] + 0.0722 * $canali[2];
                }, [(string) $valore['sfondo'], (string) $valore['principale']]);
                $rapporto = (max($luminanze) + 0.05) / (min($luminanze) + 0.05);
                $numero = fn (float $n): string => rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');

                if ($rapporto < 4.5) {
                    $rifiuta('regole.tema_contrasto')->translate(['rapporto' => $numero($rapporto), 'minimo' => $numero(4.5)]);
                }
            }],
            'tema.nome' => $oggetto ? ['required', 'bail', 'string', Rule::in(['personalizzato'])] : ['nullable'],
            'tema.sfondo' => $colore,
            'tema.principale' => $colore,
        ];
    }

    /** workspace.mostra (WorkspaceController::mostra): il workspace del gettone, a ogni ruolo, nella forma di un elemento di io.workspace.elenca. */
    private function mostraWorkspace(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta);

        return [200, ['data' => $this->conRuolo($chi['workspace'], $this->membri[$chi['workspace']][$chi['persona']], $chi['persona'])]];
    }

    /**
     * Un workspace come lo vede la persona (Forme::workspaceConRuolo e ElencoDeiWorkspace): il ruolo che ha lì, la data in cui si archivia e chi
     * l'ha chiesto se è in eliminazione, quanti membri ha, da quando la persona c'è e perché non può uscirne (`uscita_negata`, null se può).
     */
    private function conRuolo(string $workspace, string $ruolo, string $persona): array
    {
        $inEliminazione = isset($this->eliminazioni[$workspace]);

        return [
            ...$this->workspace[$workspace],
            'colore' => $this->colori[$workspace] ?? 'neutral',
            'aspetto_pubblico' => $this->aspetti[$workspace] ?? null,
            'tema' => $this->temi[$workspace] ?? null,
            'ruolo' => $ruolo,
            'eliminazione_il' => $inEliminazione ? self::iso($this->eliminazioni[$workspace]) : null,
            'eliminato_da' => $inEliminazione ? ($this->eliminatiDa[$workspace] ?? null) : null,
            'membri' => count($this->membri[$workspace]),
            'entrato_il' => self::iso($this->entrati[$workspace][$persona]),
            'uscita_negata' => $inEliminazione ? null : $this->ostacoloAllUscita($persona, $workspace, $ruolo),
        ];
    }

    /**
     * Il primo ostacolo all'uscita della persona da un workspace (UscitaDalWorkspace::ostacolo), nell'ordine del backoffice: il proprietario non
     * esce, l'ultimo workspace vivo (senza eliminazione programmata) non si lascia, l'unico amministratore non esce (il proprietario non conta).
     */
    private function ostacoloAllUscita(string $persona, string $workspace, string $ruolo): ?string
    {
        $vivi = array_filter(array_keys($this->membri), fn (string $id) => isset($this->membri[$id][$persona]) && ! isset($this->eliminazioni[$id]));
        $altriAmministratori = array_filter($this->membri[$workspace], fn (string $ruoloDiUnAltro, string $id) => $ruoloDiUnAltro === 'amministratore' && $id !== $persona, ARRAY_FILTER_USE_BOTH);

        return match (true) {
            $ruolo === 'proprietario' => 'proprieta_da_trasferire',
            array_diff($vivi, [$workspace]) === [] => 'ultimo_workspace',
            $ruolo === 'amministratore' && $altriAmministratori === [] => 'unico_amministratore',
            default => null,
        };
    }

    /**
     * workspace.elimina (WorkspaceEliminazioneController::programma): il proprietario programma l'eliminazione del workspace del
     * gettone fra 30 giorni e riceve 202 con la data; se è già programmata risponde con la stessa. L'ultimo workspace della persona
     * (contando solo quelli senza un'eliminazione programmata) è 409 ultimo_workspace. Nella finestra il workspace lavora come
     * prima; il finto non lo archivia alla scadenza.
     *
     * @return array{int, array<string, mixed>}
     */
    private function programmaEliminazione(Request $richiesta): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario']);
        $workspace = $chi['workspace'];

        $avvisati = false;

        if (! isset($this->eliminazioni[$workspace])) {
            $altri = array_filter(array_keys($this->membri), fn (string $id) => $id !== $workspace && isset($this->membri[$id][$chi['persona']]) && ! isset($this->eliminazioni[$id]));

            if ($altri === []) {
                throw new Problema('ultimo_workspace');
            }

            $this->eliminazioni[$workspace] = now()->toImmutable()->startOfMillisecond()->addDays(30);
            $this->eliminatiDa[$workspace] = $chi['persona'];
            $avvisati = $this->avvisaIMembri('eliminato', $workspace, array_keys($this->membri[$workspace] ?? []));
        }

        return [202, ['data' => ['id' => $workspace, 'eliminazione_il' => self::iso($this->eliminazioni[$workspace]), 'membri_avvisati' => $avvisati]], []];
    }

    /**
     * workspace.eliminazione.elimina (WorkspaceEliminazioneController::annulla): il proprietario annulla l'eliminazione
     * programmata (204); senza una programmata è 404 non_trovato.
     *
     * @return array{int, array<string, mixed>}
     */
    private function annullaEliminazione(Request $richiesta): array
    {
        $workspace = $this->conWorkspace($richiesta, ['proprietario'])['workspace'];

        if (! isset($this->eliminazioni[$workspace])) {
            throw new Problema('non_trovato');
        }

        unset($this->eliminazioni[$workspace], $this->eliminatiDa[$workspace]);

        // Una 204 non ha corpo (gate 2 del backoffice: il FintoTest di #2044 la prova per la prima volta).
        return [204, null];
    }

    /**
     * workspace.membri.modifica (MembriController::modifica): il ruolo di un membro, amministratore o membro. Nell'ordine del
     * backoffice: il ruolo di chi chiama (403, il middleware), il membro del workspace (404), il corpo (422), il
     * proprietario (409), e un amministratore che non agisce su un membro lasciandolo membro (403). Lo stesso ruolo di
     * prima non scrive niente.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function modificaMembro(Request $richiesta, array $corpo, string $persona): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        $this->membroDi($workspace, $persona);
        $ruolo = (string) $this->testi->validaStretta($corpo, ['ruolo' => ['required', 'string', Rule::in(['amministratore', 'membro', 'ospite'])]])['ruolo'];

        $this->controllaIlBersaglio($this->membri[$workspace][$chi['persona']], $this->membri[$workspace][$persona]);

        if ($this->membri[$workspace][$chi['persona']] === 'amministratore' && ! in_array($ruolo, self::DELL_AMMINISTRATORE, true)) {
            throw new Problema('permesso_negato');
        }

        $this->membri[$workspace][$persona] = $ruolo;

        return [200, ['data' => $this->voceMembro($workspace, $persona)]];
    }

    /**
     * workspace.membri.elimina (MembriController::elimina): toglie un membro dal workspace, con i suoi gettoni di questo
     * workspace; quelli dell'accesso e degli altri workspace restano. Come membri.modifica: il proprietario è 409,
     * l'amministratore su un amministratore 403, e un id che non è di un membro 404.
     *
     * @return array{int, null}
     */
    private function eliminaMembro(Request $richiesta, string $persona): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];
        $this->membroDi($workspace, $persona);
        $this->controllaIlBersaglio($this->membri[$workspace][$chi['persona']], $this->membri[$workspace][$persona]);

        $this->togliIlMembro($workspace, $persona);

        return [204, null];
    }

    /**
     * workspace.proprietario.modifica (ProprietarioController::modifica, #2542): il proprietario passa la proprietà a un altro membro. Nell'ordine
     * del backoffice: il ruolo di chi chiama (403, solo il proprietario), il workspace in eliminazione (409), il corpo (422 su `#/utente`), chi è già
     * il proprietario (422 `valore_non_ammesso`), poi chi non è membro o ha chiesto di eliminare l'account (422 `non_trovato`, lo stesso testo di un id
     * inventato). I due ruoli cambiano insieme: chi chiamava resta amministratore. Risponde 200 col nuovo proprietario.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function passaLaProprieta(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario']);
        $workspace = $chi['workspace'];
        $this->rifiutaSeInEliminazione($workspace);
        $scelto = strtolower((string) $this->testi->validaStretta($corpo, ['utente' => ['bail', 'required', 'string', 'ulid']])['utente']);

        if ($scelto === $chi['persona']) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_gia_proprietario'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/utente']]);
        }

        if (! isset($this->membri[$workspace][$scelto]) || isset($this->eliminazioniPersona[$scelto])) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_del_workspace'), 'regola' => 'non_trovato', 'pointer' => '#/utente']]);
        }

        // Un ospite è in sola visualizzazione (#3366): non diventa proprietario.
        if ($this->membri[$workspace][$scelto] === 'ospite') {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.utente_ospite'), 'regola' => 'valore_non_ammesso', 'pointer' => '#/utente']]);
        }

        $this->membri[$workspace][$chi['persona']] = 'amministratore';
        $this->membri[$workspace][$scelto] = 'proprietario';

        return [200, ['data' => $this->voceMembro($workspace, $scelto)]];
    }

    /**
     * io.workspace.elimina (IoWorkspaceController::elimina, #2596): la persona lascia un workspace di cui è membro, con qualunque suo gettone.
     * Nell'ordine del backoffice: il corpo (422, nessun campo), poi un workspace di cui non è membro, che non c'è o che è in eliminazione, tutti lo
     * stesso 404; poi l'ostacolo (409 col suo codice: proprieta_da_trasferire, ultimo_workspace, unico_amministratore). Il finto non scrive la
     * notifica `board.schede.senza_assegnatario` che il backoffice manda ai responsabili.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, null}
     */
    private function lasciaIlWorkspace(Request $richiesta, array $corpo, string $workspace): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $this->testi->validaStretta($corpo, []);

        if (! isset($this->membri[$workspace][$persona]) || isset($this->eliminazioni[$workspace])) {
            throw new Problema('non_trovato');
        }

        $ostacolo = $this->ostacoloAllUscita($persona, $workspace, $this->membri[$workspace][$persona]);

        if ($ostacolo !== null) {
            throw new Problema($ostacolo);
        }

        $this->togliIlMembro($workspace, $persona);

        return [204, null];
    }

    /**
     * io.workspace.eliminazione.elimina (WorkspaceEliminazioneController::ripristina, #2602): chi era proprietario o amministratore di un workspace
     * in eliminazione lo ripristina col gettone della persona. Il corpo (422, nessun campo) viene prima; un workspace non suo, non in eliminazione,
     * con la finestra scaduta o in cui è solo membro è lo stesso 404.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function ripristinaIlWorkspace(Request $richiesta, array $corpo, string $workspace): array
    {
        $persona = $this->autentica($richiesta)['persona'];
        $this->testi->validaStretta($corpo, []);

        if (! in_array($this->membri[$workspace][$persona] ?? null, ['proprietario', 'amministratore'], true)
            || ! isset($this->eliminazioni[$workspace]) || ! $this->eliminazioni[$workspace]->isFuture()) {
            throw new Problema('non_trovato');
        }

        unset($this->eliminazioni[$workspace], $this->eliminatiDa[$workspace], $this->eliminazioniConAccount[$workspace]);

        // Gli stessi membri che avevano saputo dell'eliminazione, tranne chi ripristina.
        $altri = array_values(array_filter(array_keys($this->membri[$workspace] ?? []), fn (string $membro) => $membro !== $persona));

        return [200, ['data' => ['membri_avvisati' => $this->avvisaIMembri('ripristinato', $workspace, $altri)]]];
    }

    /**
     * Il giro di email ai membri (AvvisaMembroDelWorkspace): `true` se qualcuno c'è da avvisare e il tetto di un giro ogni 24 ore, per tipo e
     * per workspace, non l'ha fermato; il finto non manda niente, tiene solo il conto di quando il tetto riapre.
     *
     * @param  list<string>  $membri
     */
    private function avvisaIMembri(string $tipo, string $workspace, array $membri): bool
    {
        $chiave = "{$tipo}:{$workspace}";

        if ($membri === [] || (isset($this->avvisi[$chiave]) && $this->avvisi[$chiave]->isFuture())) {
            return false;
        }

        $this->avvisi[$chiave] = now()->toImmutable()->addDay();

        return true;
    }

    /**
     * workspace.contenuti.mostra (WorkspaceContenutiController::mostra, #2598): quanto contiene il workspace del gettone, a proprietario e
     * amministratori. Con l'app `pm` attiva `cartelle` (attive), `board` (attive e chiuse) e `schede` (non archiviate, di una board viva); con
     * l'app spenta il `data` è vuoto. Sola lettura.
     *
     * @return array{int, array<string, mixed>}
     */
    private function mostraContenuti(Request $richiesta): array
    {
        $workspace = $this->conWorkspace($richiesta, ['proprietario', 'amministratore'])['workspace'];
        $contenuti = [];

        if ($this->appAttiva($workspace, 'pm')) {
            $vive = array_keys(array_filter($this->boards, fn (array $board) => $board['workspace'] === $workspace && in_array($board['stato'], ['attiva', 'chiusa'], true)));
            $contenuti = [
                'cartelle' => count(array_filter($this->cartelle, fn (array $cartella) => $cartella['workspace'] === $workspace && $cartella['stato'] === 'attiva')),
                'board' => count($vive),
                'schede' => count(array_filter($this->schede, fn (array $scheda) => $scheda['workspace'] === $workspace && $scheda['archiviata_il'] === null && in_array($scheda['board'], $vive, true))),
            ];
        }

        return [200, ['data' => (object) $contenuti], ['Cache-Control' => 'no-store, private']];
    }

    /**
     * workspace.uscita.crea (MembriController::uscita): la persona del gettone lascia il workspace del gettone, come se la
     * togliesse un amministratore. Nell'ordine del backoffice: il gettone del workspace (403 senza), il corpo (422, nessun
     * campo: esce sempre chi chiama), il proprietario (409). Anche il gettone con cui chiama smette di valere (401).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, null}
     */
    private function esceDalWorkspace(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta);
        $this->testi->validaStretta($corpo, []);

        if ($this->membri[$chi['workspace']][$chi['persona']] === 'proprietario') {
            throw new Problema('proprietario_intoccabile');
        }

        $this->togliIlMembro($chi['workspace'], $chi['persona']);

        return [204, null];
    }

    /** Toglie il membro dal workspace, con le sue assegnazioni e i suoi gettoni di quel workspace (MembriController::archiviaIlMembro). */
    private function togliIlMembro(string $workspace, string $persona): void
    {
        unset($this->membri[$workspace][$persona], $this->entrati[$workspace][$persona]);
        $this->flowEx[$workspace][$persona] = true;

        // Le sue assegnazioni alle schede del workspace si archiviano: la scheda non lo ha più fra gli assegnatari.
        foreach ($this->schede as $id => $scheda) {
            if ($scheda['workspace'] === $workspace) {
                $this->schede[$id]['assegnatari'] = array_values(array_diff($scheda['assegnatari'], [$persona]));
            }
        }

        // E le carte ancora coperte nei voti sulla stima di Project (#4618).
        foreach ($this->progettiDiProject as $id => $uno) {
            if ($uno['workspace'] === $workspace) {
                $this->progettiDiProject[$id] = self::senzaLeCarteCoperteDi($uno, $persona);
            }
        }

        // E i suoi voti nelle Sprint Retrospective di Project.
        foreach ($this->progettiDiProject as $id => $uno) {
            foreach ($uno['workspace'] === $workspace ? ($uno['retrospettive'] ?? []) : [] as $sprint => $retrospettiva) {
                foreach ($retrospettiva['schede'] as $scheda => $riga) {
                    $this->progettiDiProject[$id]['retrospettive'][$sprint]['schede'][$scheda]['votanti'] = array_values(array_diff($riga['votanti'], [$persona]));
                }
            }
        }

        // I gettoni di quel workspace non tornano se la persona rientra: nel backoffice sono archiviati.
        foreach ($this->gettoni as $gettone => $riga) {
            if ($riga['workspace'] === $workspace && $this->accessi[$riga['accesso']]['utente'] === $persona) {
                unset($this->gettoni[$gettone]);
            }
        }
    }

    /** Il membro del workspace con quell'id di persona (MembriController::membroDi): 404 se non c'è, o è di un altro workspace. */
    private function membroDi(string $workspace, string $persona): void
    {
        if (! isset($this->membri[$workspace][$persona])) {
            throw new Problema('non_trovato');
        }
    }

    /** Il proprietario non si tocca (409); un amministratore tocca solo i membri (403). */
    private function controllaIlBersaglio(string $ruoloDiChiChiama, string $ruoloDelBersaglio): void
    {
        if ($ruoloDelBersaglio === 'proprietario') {
            throw new Problema('proprietario_intoccabile');
        }

        if ($ruoloDiChiChiama === 'amministratore' && ! in_array($ruoloDelBersaglio, self::DELL_AMMINISTRATORE, true)) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * workspace.inviti.elenca (InvitiController::elenca): gli inviti vivi del workspace, dal più recente, a cursore, a
     * proprietario e amministratore. Un invito scaduto non è vivo; revocati e accettati non ci sono più. Mai il codice.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaInviti(Request $richiesta): array
    {
        $workspace = $this->conWorkspace($richiesta, ['proprietario', 'amministratore'])['workspace'];
        $voci = [];

        foreach ($this->inviti as $invito) {
            if ($invito['workspace'] === $workspace && $invito['scade']->gt(now())) {
                $voci[] = $this->voceInvito($invito);
            }
        }

        // Il cursore porta l'id dell'ultimo invito, che nel frattempo può essere stato revocato: la posizione è l'id stesso.
        return $this->pagina($richiesta, 'workspace.inviti.elenca', 'id', $voci, fn (array $invito) => [$invito['id']], fn (string $id) => [$id], dalPiuRecente: true);
    }

    /**
     * workspace.inviti.crea (InvitiController::crea): 201 con l'invito e la Location, e una mail col codice, che si legge da
     * ultimoInvito(). Nell'ordine del backoffice: il ruolo di chi chiama (403), la Idempotency-Key, il corpo (422); un
     * amministratore invita solo come `membro` (403); i freni, per email e per workspace (429); poi il tetto degli inviti
     * vivi (409 limite_raggiunto), chi è già membro (409 gia_membro) e un invito vivo per la stessa email (409
     * invito_esistente), mentre uno scaduto della stessa email si archivia. La risposta è la stessa per un'email con un
     * account e per una senza (G11).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function creaInvito(Request $richiesta, array $corpo): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];

        return $this->conIdempotenza($richiesta, 'workspace.inviti.crea', $chi, $corpo, function () use ($chi, $workspace, $corpo) {
            $campi = $this->testi->validaStretta($corpo, [
                'email' => self::REGOLE_EMAIL,
                'ruolo' => ['required', 'string', Rule::in(['amministratore', 'membro', 'ospite'])],
            ]);

            if ($this->membri[$workspace][$chi['persona']] === 'amministratore' && ! in_array($campi['ruolo'], self::DELL_AMMINISTRATORE, true)) {
                throw new Problema('permesso_negato');
            }

            $email = self::normalizza($campi['email']);

            $this->rifiutaSeInEliminazione($workspace);

            // Ogni invito è una mail che parte da Zeiras: si conta prima di ogni lavoro, per persona in 24 ore (in tutti i suoi
            // workspace, #1413), per email e per workspace, mai per IP.
            $this->frena('inviti-persona:'.$chi['persona'], self::FRENI['inviti_per_persona_al_giorno'], 86400);
            $this->frena('inviti:'.$email, self::FRENI['inviti_per_email'], self::ORA);
            $this->frena('inviti-workspace:'.$workspace, self::FRENI['inviti_per_workspace'], self::ORA);

            $vivi = array_filter($this->inviti, fn (array $invito) => $invito['workspace'] === $workspace && $invito['scade']->gt(now()));

            if (count($this->membri[$workspace] ?? []) + count($vivi) >= self::MEMBRI) {
                throw new Problema('limite_raggiunto', limite: 'membri_per_workspace', tetto: self::MEMBRI);
            }

            $persona = $this->conEmail($email);

            if ($persona !== null && isset($this->membri[$workspace][$persona])) {
                throw new Problema('gia_membro');
            }

            $dellEmail = array_filter($this->inviti, fn (array $invito) => $invito['workspace'] === $workspace && $invito['email'] === $email);

            if (array_filter($dellEmail, fn (array $invito) => $invito['scade']->gt(now())) !== []) {
                throw new Problema('invito_esistente');
            }

            // Scaduto e mai accettato: non è più un invito, e il suo codice non vale.
            foreach (array_keys($dellEmail) as $scaduto) {
                unset($this->inviti[$scaduto]);
            }

            $id = self::id();
            $adesso = now()->toImmutable()->startOfMillisecond();
            $this->inviti[$id] = [
                'id' => $id,
                'workspace' => $workspace,
                'email' => $email,
                'ruolo' => $campi['ruolo'],
                'reinvii' => 0,
                'invitante' => $chi['persona'],
                'codice' => $this->nuovoCodiceDiOttoCifre(),
                'scade' => $adesso->addDays(self::GIORNI_DELL_INVITO),
                'creato_il' => $adesso,
            ];
            $this->postaInviti[$email] = $this->inviti[$id]['codice'];

            return [201, ['data' => $this->voceInvito($this->inviti[$id])], ['Location' => "/v1/workspace/inviti/{$id}"]];
        });
    }

    /**
     * workspace.inviti.elimina (InvitiController::elimina): revoca un invito del workspace, che da lì risponde 404 e il cui
     * codice non vale più. Il ruolo di chi chiama (403), poi l'invito (404: anche uno di un altro workspace); l'invito a un
     * amministratore lo revoca il proprietario (403 all'amministratore).
     *
     * @return array{int, null}
     */
    private function eliminaInvito(Request $richiesta, string $invito): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];

        if (($this->inviti[$invito]['workspace'] ?? null) !== $workspace) {
            throw new Problema('non_trovato');
        }

        if ($this->membri[$workspace][$chi['persona']] === 'amministratore' && ! in_array($this->inviti[$invito]['ruolo'], self::DELL_AMMINISTRATORE, true)) {
            throw new Problema('permesso_negato');
        }

        unset($this->inviti[$invito]);

        return [204, null];
    }

    /**
     * workspace.inviti.reinvio.crea (InvitiController::reinvioCrea, #2229): rimanda la mail di un invito in attesa, al più tre
     * volte (Invito::REINVII). Nell'ordine del backoffice: il ruolo di chi chiama (403), l'invito del workspace (404: anche uno
     * di un altro, revocato o accettato), la Idempotency-Key, un invito scaduto (404), il corpo (422, nessun campo), un
     * invito a un amministratore chiesto da un amministratore (403), il quarto reinvio (409
     * limite_raggiunto con `limite` 3), i freni degli inviti (429). Risponde 202 con l'invito: `reinvii` più uno, la scadenza rinnovata e un codice nuovo
     * che sostituisce il vecchio (ultimoInvito() lo legge).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function reinviaInvito(Request $richiesta, array $corpo, string $invito): array
    {
        $chi = $this->conWorkspace($richiesta, ['proprietario', 'amministratore']);
        $workspace = $chi['workspace'];

        if (($this->inviti[$invito]['workspace'] ?? null) !== $workspace) {
            throw new Problema('non_trovato');
        }

        return $this->conIdempotenza($richiesta, 'workspace.inviti.reinvio.crea', $chi, ['corpo' => $corpo, 'percorso' => ['invito' => $invito]], function () use ($chi, $workspace, $corpo, $invito) {
            if (! isset($this->inviti[$invito]) || ! $this->inviti[$invito]['scade']->gt(now())) {
                throw new Problema('non_trovato');
            }

            $this->testi->validaStretta($corpo, []);

            if ($this->membri[$workspace][$chi['persona']] === 'amministratore' && ! in_array($this->inviti[$invito]['ruolo'], self::DELL_AMMINISTRATORE, true)) {
                throw new Problema('permesso_negato');
            }

            $this->rifiutaSeInEliminazione($workspace);

            // Il tetto prima dei freni, come il backoffice: il quarto reinvio è 409 e non consuma i conti.
            if ($this->inviti[$invito]['reinvii'] >= self::REINVII_DELL_INVITO) {
                throw new Problema('limite_raggiunto', estensioni: ['limite' => self::REINVII_DELL_INVITO], limite: 'reinvii_per_invito');
            }

            $email = $this->inviti[$invito]['email'];
            $this->frena('inviti-persona:'.$chi['persona'], self::FRENI['inviti_per_persona_al_giorno'], 86400);
            $this->frena('inviti:'.$email, self::FRENI['inviti_per_email'], self::ORA);
            $this->frena('inviti-workspace:'.$workspace, self::FRENI['inviti_per_workspace'], self::ORA);

            $this->inviti[$invito]['reinvii']++;
            $this->inviti[$invito]['codice'] = $this->nuovoCodiceDiOttoCifre();
            $this->inviti[$invito]['scade'] = now()->toImmutable()->startOfMillisecond()->addDays(self::GIORNI_DELL_INVITO);
            $this->postaInviti[$email] = $this->inviti[$invito]['codice'];

            return [202, ['data' => $this->voceInvito($this->inviti[$invito])], []];
        });
    }

    /**
     * inviti.accettazione.crea (InvitiAccettazioneController::crea): la persona del gettone dell'accesso entra nel workspace
     * dell'invito col suo ruolo (201, la forma Membro), solo se l'email dell'invito è la sua ed è verificata. Il gettone di
     * un workspace è 403 prima del corpo; ogni fallimento è la stessa 422 verifica_non_riuscita (G11); chi è già membro 409.
     * Con l'header Idempotency-Key (#1916) la ripetizione dopo una risposta persa dà lo stesso 201 senza rifare niente: la
     * chiave è della persona e del metodo, come in io.workspace.crea, e viene dopo il gettone e prima del corpo.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function accettaInvito(Request $richiesta, array $corpo): array
    {
        $chi = $this->autentica($richiesta);

        if ($chi['workspace'] !== null) {
            throw new Problema('gettone_con_workspace');
        }

        $chi['workspace'] = '';

        return $this->conIdempotenza($richiesta, 'inviti.accettazione.crea', $chi, $corpo, function () use ($chi, $corpo) {
            $codice = (string) $this->testi->validaStretta($corpo, ['codice' => ['required', 'string', 'max:255']])['codice'];
            $workspace = $this->accettaCodice($codice, $chi['persona']);

            return [201, ['data' => $this->voceMembro($workspace, $chi['persona'])], []];
        });
    }

    /** Un membro in più nel workspace dell'invito che si accetta (Tetti::membri): con 50 membri, 409 limite_raggiunto. */
    private function tettoDeiMembri(string $workspace): void
    {
        if (count($this->membri[$workspace] ?? []) >= self::MEMBRI) {
            throw new Problema('limite_raggiunto', limite: 'membri_per_workspace', tetto: self::MEMBRI);
        }
    }

    /**
     * L'id dell'invito che ha questo codice, se è ancora un invito (non revocato né accettato): null se no. Un codice di 8 cifre vale solo per l'email dell'invito (da solo sarebbe
     * indovinabile, #4166): per un'altra, o senza email, è come se non ci fosse (Inviti::trova). Gli spazi del codice non contano.
     */
    private function invitoDelCodice(#[SensitiveParameter] string $codice, ?string $email = null): ?string
    {
        $codice = self::senzaSpazi($codice);

        foreach ($this->inviti as $id => $invito) {
            if (hash_equals($invito['codice'], $codice)) {
                return self::eNumerico($codice) && ($email === null || $invito['email'] !== $email) ? null : $id;
            }
        }

        return null;
    }

    /** Il codice com'è scritto dalla persona, senza spazi (anche quelli stretti o a larghezza piena): «4827 1950» e «48271950» sono lo stesso codice (Invito::normalizza). */
    private static function senzaSpazi(#[SensitiveParameter] string $codice): string
    {
        return (string) preg_replace('/[\s\p{Z}]+/u', '', $codice);
    }

    /** Un codice di 8 cifre (quello nuovo), e non un codice lungo di prima (Invito::eNumerico). */
    private static function eNumerico(#[SensitiveParameter] string $codice): bool
    {
        return preg_match('/^\d{8}$/D', self::senzaSpazi($codice)) === 1;
    }

    /** Un codice nuovo di 8 cifre, con gli zeri davanti, che nessun invito (anche accettato) ha già (Invito::nuovoCodiceNumerico). */
    private function nuovoCodiceDiOttoCifre(): string
    {
        do {
            $codice = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            $inUso = isset($this->invitiAccettati[hash('sha256', $codice)]) || array_filter($this->inviti, fn (array $invito) => $invito['codice'] === $codice) !== [];
        } while ($inUso);

        return $codice;
    }

    /**
     * Le coppie (conto degli errori, blocco): una per l'email, se c'è, e una per l'IP firmato della richiesta (quello della connessione, in 127.0.0.1, se è anonima).
     *
     * @return list<array{0: string, 1: string}>
     */
    private function chiaviDeiCodiciDiInvito(?string $email): array
    {
        $ip = $this->ipFirmato ?? '127.0.0.1';
        $coppie = [['codici-invito-errori:ip:'.$ip, 'codici-invito-blocco:ip:'.$ip]];

        if ($email !== null && $email !== '') {
            array_unshift($coppie, ['codici-invito-errori:email:'.$email, 'codici-invito-blocco:email:'.$email]);
        }

        return $coppie;
    }

    /** Respinge con 429 troppi_codici_invito (Retry-After in secondi) se l'email o l'IP sono bloccati. Non conta niente (CodiciDInvito::controlla). */
    private function controllaCodiciDiInvito(?string $email): void
    {
        foreach ($this->chiaviDeiCodiciDiInvito($email) as [, $blocco]) {
            if ($this->freni->tooManyAttempts($blocco, 1)) {
                throw new Problema('troppi_codici_invito', header: ['Retry-After' => (string) max(1, $this->freni->availableIn($blocco))]);
            }
        }
    }

    /** Conta un codice sbagliato per l'email e per l'IP; al quinto la chiave si blocca 15 minuti, dal quinto errore, e il conto riparte da zero (CodiciDInvito::sbagliato). */
    private function codiceDiInvitoSbagliato(?string $email): void
    {
        foreach ($this->chiaviDeiCodiciDiInvito($email) as [$errori, $blocco]) {
            if ($this->freni->hit($errori, self::BLOCCO_DEI_CODICI) >= self::CODICI_SBAGLIATI) {
                $this->freni->clear($errori);
                $this->freni->hit($blocco, self::BLOCCO_DEI_CODICI);
            }
        }
    }

    /** Dice se il codice è di un invito vivo per questa email, senza consumarlo (Inviti::valido): l'id dell'invito, o null. */
    private function invitoVivo(#[SensitiveParameter] string $codice, string $email): ?string
    {
        $id = $this->invitoDelCodice($codice, $email);

        return $id !== null && $this->inviti[$id]['scade']->gt(now()) && $this->inviti[$id]['email'] === $email ? $id : null;
    }

    /**
     * Fa entrare la persona nel workspace dell'invito e consuma l'invito (Inviti::accetta). Il codice sconosciuto, scaduto,
     * revocato, già usato, di un'altra email o per una persona con l'email non verificata dà la stessa 422
     * verifica_non_riuscita; chi è già membro, 409 gia_membro.
     *
     * @return string il workspace dell'invito
     */
    /** Un workspace con l'eliminazione programmata non accoglie inviti (#2259, WorkspaceEliminazione::rifiutaSeViva): 409 workspace_in_eliminazione. */
    private function rifiutaSeInEliminazione(string $workspace): void
    {
        if (isset($this->eliminazioni[$workspace])) {
            throw new Problema('workspace_in_eliminazione');
        }
    }

    private function accettaCodice(#[SensitiveParameter] string $codice, string $persona, string $verifica = 'invito'): string
    {
        $email = $this->persone[$persona]['email'];

        // Il blocco dei codici sbagliati viene prima di ogni lettura (#4166): anche il codice giusto, durante il blocco, è 429.
        $this->controllaCodiciDiInvito($email);
        $id = $this->invitoDelCodice($codice, $email);

        // Un codice che non è di quest'email conta fra i sbagliati; l'email non verificata non è un codice sbagliato.
        if ($id === null || ! $this->inviti[$id]['scade']->gt(now()) || $this->inviti[$id]['email'] !== $email) {
            $this->codiceDiInvitoSbagliato($email);

            throw new Problema('verifica_non_riuscita', verifica: $verifica);
        }

        if ($this->persone[$persona]['email_verificata_il'] === null) {
            throw new Problema('verifica_non_riuscita', verifica: $verifica);
        }

        $invito = $this->inviti[$id];

        $this->rifiutaSeInEliminazione($invito['workspace']);

        if (isset($this->membri[$invito['workspace']][$persona])) {
            throw new Problema('gia_membro');
        }

        $this->tettoDeiMembri($invito['workspace']);

        $this->entra($invito['workspace'], $persona, $invito['ruolo']);
        $this->invitiAccettati[hash('sha256', self::senzaSpazi($codice))] = $invito['workspace'];
        $this->emailInvitiAccettati[hash('sha256', self::senzaSpazi($codice))] = $invito['email'];
        unset($this->inviti[$id]);

        return $invito['workspace'];
    }

    /**
     * Un invito come lo dà il backoffice (Forme::invito): mai il codice.
     *
     * @param  array{id: string, workspace: string, email: string, ruolo: string, codice: string, scade: CarbonImmutable, creato_il: CarbonImmutable}  $invito
     * @return array<string, mixed>
     */
    private function voceInvito(array $invito): array
    {
        return ['id' => $invito['id'], 'email' => $invito['email'], 'ruolo' => $invito['ruolo'], 'reinvii' => $invito['reinvii'], 'scade_il' => self::iso($invito['scade']), 'creato_il' => self::iso($invito['creato_il'])];
    }

    /**
     * L'header Idempotency-Key di un metodo che lo accetta (Idempotenza): senza, il metodo gira com'è. La chiave è della
     * persona, del metodo e del workspace; per 24 ore la stessa chiave con lo stesso corpo dà la risposta della prima
     * richiesta senza rifarla, con la sua Location, e con un altro corpo è 422 chiave_idempotenza_riusata. Si ricordano solo
     * le risposte riuscite. Una chiave che non è da 1 a 255 caratteri ASCII visibili è 422 sull'header.
     *
     * @param  array{persona: string, accesso: string, workspace: string}  $chi
     * @param  array<mixed>  $corpo
     * @param  Closure(): array{int, array<string, mixed>, array<string, string>}  $esegue
     * @return array{int, array<string, mixed>, array<string, string>}
     */
    private function conIdempotenza(Request $richiesta, string $operazione, array $chi, array $corpo, Closure $esegue): array
    {
        $psr = $richiesta->toPsrRequest();

        if (! $psr->hasHeader('Idempotency-Key')) {
            return $esegue();
        }

        $chiave = $psr->getHeaderLine('Idempotency-Key');

        if (preg_match('/^[!-~]{1,255}$/', $chiave) !== 1) {
            throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.chiave_idempotenza'), 'regola' => 'formato', 'header' => 'Idempotency-Key']]);
        }

        $nome = implode(':', [$chi['persona'], $operazione, $chi['workspace'], hash('sha256', $chiave)]);
        // Il corpo come lo legge il backoffice: lo stesso corpo scritto in un altro modo (l'ordine delle chiavi, gli spazi ai bordi) è lo stesso.
        $impronta = hash('sha256', json_encode(self::ordinato(Testi::pulisci($corpo)), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $ricordata = $this->ricordate[$nome] ?? null;

        if ($ricordata !== null && $ricordata['scade'] > now()->getTimestamp()) {
            if (! hash_equals($ricordata['impronta'], $impronta)) {
                throw new Problema('chiave_idempotenza_riusata');
            }

            // Il backoffice non ripete l'ETag di una creazione di Finanze né di un annullamento di Project (Idempotenza::ricordata): chi
            // lo vuole rilegge la risorsa.
            $senzaEtag = str_starts_with($operazione, 'flow.') || $operazione === 'project.progetti.scritture.annullamento.crea';

            if (str_starts_with($operazione, 'aiboard.agents.keys.')) {
                return $this->ripetiChiaveAgenteAiBoard($ricordata);
            }

            if (str_starts_with($operazione, 'chiavi.')) {
                return $this->ripetiChiaveDiServizio($ricordata);
            }

            return [$ricordata['stato'], $ricordata['dati'], $senzaEtag ? array_diff_key($ricordata['header'], ['ETag' => true]) : $ricordata['header']];
        }

        $esito = $esegue();
        $this->ricordate[$nome] = ['impronta' => $impronta, 'stato' => $esito[0], 'dati' => $esito[1], 'header' => $esito[2], 'scade' => now()->getTimestamp() + self::SECONDI_DELL_IDEMPOTENZA];

        return $esito;
    }

    /**
     * Il workspace del gettone della richiesta, per un metodo che lavora sui dati di un workspace (il middleware
     * `workspace` del backoffice): al gettone dell'accesso 403 gettone_senza_workspace, prima di guardare la query.
     */
    private function delWorkspace(Request $richiesta): string
    {
        $chi = $this->autentica($richiesta);
        $workspace = $chi['workspace'] ?? throw new Problema('gettone_senza_workspace');
        $this->rifiutaLOspite($richiesta, $this->membri[$workspace][$chi['persona']]);

        return $workspace;
    }

    /**
     * Un metodo di un workspace senza ruoli scritti (il middleware `workspace` senza parametri) lo chiama l'ospite (#3366) solo in lettura, nei moduli
     * di OSPITE_LEGGE (il primo segmento del nome del metodo): ogni altro verbo, e ogni altro modulo, è 403 permesso_negato.
     */
    private function rifiutaLOspite(Request $richiesta, string $ruolo): void
    {
        if ($ruolo === 'ospite' && (! in_array($richiesta->method(), ['GET', 'HEAD'], true) || ! (in_array(explode('.', (string) $this->operazioneInCorso, 2)[0], self::OSPITE_LEGGE, true) || in_array((string) $this->operazioneInCorso, self::OSPITE_LEGGE_METODI, true)))) {
            throw new Problema('permesso_negato');
        }
    }

    /**
     * Una pagina di una lista (ListaRequest del backoffice): `limite` da 1 a 100, 50 se manca; `cursore` il `successivo`
     * della pagina prima, firmato per questa lista, che porta la sola chiave dell'ultima voce. Le voci vanno in ordine di
     * posizione, e la pagina parte dalla prima voce dopo quella del cursore. Un valore che non va è 422 sul parametro; un
     * cursore la cui posizione non si trova più non vale. Nel finto quel ramo non si raggiunge (nessuna voce sparisce, e la
     * chiave dei cursori è del finto): resta per rispondere come il backoffice, dove la voce del cursore si può archiviare.
     *
     * @param  list<array<string, mixed>>|Closure(): list<array<string, mixed>>  $voci  le voci, o chi le dà dopo i parametri: un
     *                                                                                  metodo che risponde 404 per l'azienda risponde prima 422 sui parametri
     * @param  Closure(array<string, mixed>): list<string>  $posizione  la posizione di una voce nell'ordine della lista
     * @param  Closure(string): (list<string>|null)  $posizioneDelCursore  la posizione dalla chiave di un cursore
     * @param  bool  $dalPiuRecente  l'ordine al contrario, dalla posizione più alta (gli inviti: gli id sono ULID, in ordine di nascita)
     * @param  int  $limiteMassimo  il tetto di `limite`, 100 salvo la lettura di una board con board.schede.elenca (#1940)
     * @param  array<string, mixed>  $regole  altri parametri da validare con `limite` e `cursore`, in un solo 422 (`ordina` degli elenchi della board)
     * @return array{int, array<string, mixed>}
     */
    private function pagina(Request $richiesta, string $lista, string $chiave, array|Closure $voci, Closure $posizione, Closure $posizioneDelCursore, bool $dalPiuRecente = false, int $limiteMassimo = self::LIMITE_MASSIMO, ?string $versione = null, array $regole = [], bool $conTotale = false): array
    {
        $query = $this->testi->validaQuery(self::query($richiesta), [
            'limite' => ['sometimes', 'integer', 'between:1,'.$limiteMassimo],
            'cursore' => ['sometimes', 'string', function (string $attributo, mixed $valore, Closure $fail) use ($lista, $chiave, $versione) {
                if ($this->leggiPosizione($lista, $versione === null ? [$chiave] : [$chiave, 'versione'], $valore) === null) {
                    $this->testi->dichiara($attributo, 'formato');
                    $fail('regole.cursore')->translate();
                }
            }],
        ] + $regole);

        return $this->impagina($query, $lista, $chiave, $voci instanceof Closure ? $voci() : $voci, $posizione, $posizioneDelCursore, $dalPiuRecente, $versione, $conTotale);
    }

    /**
     * La pagina di una lista, dai parametri già validati (`limite` e `cursore`, dalla query o dal corpo).
     *
     * @param  array<string, mixed>  $query
     * @param  list<array<string, mixed>>  $voci
     * @param  Closure(array<string, mixed>): list<string>  $posizione
     * @param  Closure(string): (list<string>|null)  $posizioneDelCursore
     * @return array{int, array<string, mixed>}
     */
    private function impagina(array $query, string $lista, string $chiave, array $voci, Closure $posizione, Closure $posizioneDelCursore, bool $dalPiuRecente = false, ?string $versione = null, bool $conTotale = false): array
    {
        $limite = (int) ($query['limite'] ?? self::LIMITE_PREDEFINITO);
        $verso = $dalPiuRecente ? -1 : 1;
        usort($voci, fn (array $una, array $altra) => $verso * self::confronta($posizione($una), $posizione($altra)));
        // `totale` (#3773): tutte le voci che i filtri lasciano, non quelle della pagina né solo quelle dopo il cursore.
        $totale = count($voci);

        if (isset($query['cursore'])) {
            $dopo = $posizioneDelCursore((string) ($this->leggiPosizione($lista, $versione === null ? [$chiave] : [$chiave, 'versione'], $query['cursore'])[$chiave] ?? ''))
                ?? throw new Problema('dati_non_validi', [['detail' => $this->testi->testo('regole.cursore', ['attribute' => 'cursore']), 'regola' => 'formato'] + ($this->parametriDelCorpo ? ['pointer' => '#/cursore'] : ['parameter' => 'cursore'])]);
            $voci = array_values(array_filter($voci, fn (array $voce) => $verso * self::confronta($posizione($voce), $dopo) > 0));
        }

        $pagina = array_slice($voci, 0, $limite);

        return [200, [
            'data' => $pagina,
            'successivo' => count($voci) > $limite ? $this->firmaCursore($lista, [$chiave => $pagina[$limite - 1][$chiave]] + ($versione === null ? [] : ['versione' => $versione])) : null,
        ] + ($conTotale ? ['totale' => $totale] : [])];
    }

    /**
     * Un `successivo` (Cursori::firma del backoffice): la posizione in JSON e in base64url, un punto, la firma per la
     * lista.
     *
     * @param  array<string, string>  $posizione
     */
    private function firmaCursore(string $lista, array $posizione): string
    {
        $dati = self::base64url(json_encode($posizione, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $dati.'.'.$this->impronta($lista, $dati);
    }

    /**
     * La posizione di un cursore che questa lista ha dato (Cursori::leggi), con esattamente queste chiavi, o null: inventato,
     * ritoccato, di un'altra lista.
     *
     * @param  list<string>  $chiavi
     * @return array<string, string>|null
     */
    private function leggiPosizione(string $lista, array $chiavi, mixed $valore): ?array
    {
        if (! is_string($valore) || substr_count($valore, '.') !== 1) {
            return null;
        }

        [$dati, $firma] = explode('.', $valore);

        if (! hash_equals($this->impronta($lista, $dati), $firma)) {
            return null;
        }

        $posizione = json_decode((string) base64_decode(strtr($dati, '-_', '+/'), true), true);

        return is_array($posizione) && array_keys($posizione) === $chiavi && array_filter($posizione, 'is_string') === $posizione ? $posizione : null;
    }

    /** Il valore della chiave in un cursore che questa lista ha dato (Cursori::leggi), o null: inventato, ritoccato, di un'altra lista. */
    private function leggiCursore(string $lista, string $chiave, mixed $valore): ?string
    {
        return $this->leggiPosizione($lista, [$chiave], $valore)[$chiave] ?? null;
    }

    private function impronta(string $lista, string $dati): string
    {
        return self::base64url(hash_hmac('sha256', "{$lista}\n{$dati}", $this->chiaveDeiCursori, true));
    }

    /**
     * Lo slug di un workspace nuovo (Workspace::nuovoSlug, D13): il nome in slug, al più 40 caratteri e senza un trattino
     * in fondo, o `workspace` se del nome non resta niente; poi un trattino e 6 caratteri [a-z0-9] casuali, unico nel finto.
     */
    private function nuovoSlug(string $nome): string
    {
        $dalNome = rtrim(substr(Str::slug($nome), 0, self::SLUG_DAL_NOME), '-');
        $dalNome = $dalNome === '' ? 'workspace' : $dalNome;
        $presi = [...array_column($this->workspace, 'slug'), ...array_keys($this->indirizziRiservati)];

        do {
            $slug = $dalNome.'-'.$this->caso->getBytesFromString(self::ALFABETO, self::SLUG_CASUALI);
        } while (in_array($slug, $presi, true));

        return $slug;
    }

    /**
     * Conta una richiesta nel freno (Freno::conta del backoffice): oltre `$massimo` nella finestra, che parte dal primo
     * colpo, 429 troppe_richieste con Retry-After, i secondi alla fine della finestra. Conta anche la richiesta frenata.
     */
    private function frena(string $chiave, int $massimo, int $secondi): void
    {
        if ($this->freni->hit($chiave, $secondi) > $massimo) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) $this->freni->availableIn($chiave)]);
        }
    }

    /**
     * La persona del gettone della richiesta (la guardia del backoffice): senza un gettone 401 gettone_assente; con un
     * gettone che non è di Zeiras, sconosciuto, scaduto, di un accesso chiuso, o di un workspace di cui la persona non è
     * più membro, o di un workspace con l'eliminazione programmata (#2600), 401 gettone_non_valido. Da qui si risponde nella lingua della persona, anche negli errori.
     *
     * @return array{persona: ?string, accesso: string, workspace: ?string}
     */
    private function autentica(Request $richiesta): array
    {
        $gettone = self::gettoneDi($richiesta);

        if ($gettone === null || $gettone === '') {
            throw new Problema('gettone_assente', header: ['WWW-Authenticate' => 'Bearer realm="zeiras"']);
        }

        $riga = preg_match('/^zr_[A-Za-z0-9]{48}$/', $gettone) === 1 ? ($this->gettoni[$gettone] ?? null) : null;
        $accesso = $riga === null ? null : $this->accessi[$riga['accesso']];

        if ($riga === null || $accesso === null || $accesso['chiuso'] || ! $this->scadenza($accesso)->gt(now()->startOfMillisecond())
            || ($riga['workspace'] !== null && (! isset($this->membri[$riga['workspace']][$accesso['utente']]) || isset($this->eliminazioni[$riga['workspace']])))) {
            throw new Problema('gettone_non_valido', header: ['WWW-Authenticate' => 'Bearer realm="zeiras", error="invalid_token"']);
        }

        // L'ultimo uso dell'accesso (#2212): al più una scrittura all'ora, come Gettoni::segnaLUso del backoffice.
        $ultimoUso = $accesso['ultimo_uso_il'] ?? null;

        if ($ultimoUso === null || $ultimoUso->lte(now()->subHour())) {
            $this->accessi[$riga['accesso']]['ultimo_uso_il'] = now()->toImmutable()->startOfMillisecond();
        }

        // Un account sospeso non chiama più (M10): il 403 viene a ogni richiesta, anche con un gettone emesso prima.
        $this->rifiutaSeSospeso($accesso['utente']);

        $this->testi->usa($accesso['utente'] === null ? 'it' : $this->persone[$accesso['utente']]['lingua']);

        // Il freno del gettone (FrenoPerGettone), dopo la guardia: oltre il tetto in un minuto 429, e la chiamata frenata
        // non conta.
        $chiave = 'gettone:'.$gettone;

        if ($this->freni->tooManyAttempts($chiave, self::FRENI['gettone'])) {
            throw new Problema('troppe_richieste', header: ['Retry-After' => (string) $this->freni->availableIn($chiave)]);
        }

        $this->freni->hit($chiave, self::MINUTO);

        // L'ambito del gettone nato da un link (AmbitoDelGettone, #2479): dopo il freno e prima dell'accettazione.
        if (($riga['prenotazione'] ?? null) !== null && ! in_array($this->operazioneInCorso, self::AMMESSI_DEL_LINK, true)) {
            throw new Problema('permesso_negato');
        }

        // Il gettone di assistenza (AmbitoDelGettone, #2914): solo i metodi che l'assistenza apre, e fermo da trenta minuti non vale.
        if (($riga['tipo'] ?? null) === 'assistenza') {
            $this->ambitoDellAssistenza($riga['accesso']);
        }

        // Il gettone ristretto del cliente (AmbitoDelGettone, #3304): solo i metodi di METODI_DEL_CLIENTE, ogni altro è 403 permesso_negato.
        if (($riga['tipo'] ?? null) === 'cliente' && ! Str::is(self::METODI_DEL_CLIENTE, (string) $this->operazioneInCorso)) {
            throw new Problema('permesso_negato');
        }

        // L'accettazione obbligatoria (middleware Accettazione, #1699): dopo il freno del gettone e prima del workspace e dei modelli.
        // Un ospite senza account non ha una persona che accetti: del suo gettone passa solo l'uscita, già decisa sopra.
        if ($accesso['utente'] !== null) {
            $this->richiedeLeAccettazioni($accesso['utente']);
        }

        return ['persona' => $accesso['utente'], 'accesso' => $riga['accesso'], 'workspace' => $riga['workspace']];
    }

    /**
     * Con i documenti legali in vigore, chi non ha accettato la versione in vigore apre solo i metodi di APERTI_SENZA_ACCETTAZIONE:
     * ogni altro è 403 accettazione_richiesta, con i `mancanti` accanto al codice (Accettazione::handle). Spenti, niente.
     */
    private function richiedeLeAccettazioni(string $persona): void
    {
        if ($this->documentiLegali === [] || in_array($this->operazioneInCorso, self::APERTI_SENZA_ACCETTAZIONE, true)) {
            return;
        }

        $mancanti = [];

        foreach ($this->documentiDi($persona) as $documento => $dati) {
            if (! isset($this->accettazioni[$persona][$documento.'@'.$dati['versione']])) {
                $mancanti[] = ['documento' => $documento, 'versione' => $dati['versione']];
            }
        }

        if ($mancanti !== []) {
            throw new Problema('accettazione_richiesta', estensioni: ['mancanti' => $mancanti]);
        }

        // Un ospite (#2478) apre la sua persona e i suoi accessi; ogni altro metodo vuole i documenti dei workspace (Accettazione::OSPITE_AMMESSI).
        if ($this->eUnOspite($persona) && ! in_array($this->operazioneInCorso, ['io.elimina', 'accessi.elenca', 'accessi.altri.elimina'], true)) {
            throw new Problema('accettazione_richiesta', estensioni: ['mancanti' => array_map(fn (string $documento, array $dati) => ['documento' => $documento, 'versione' => $dati['versione']], array_keys($this->documentiLegali), array_values($this->documentiLegali))]);
        }
    }

    /**
     * I documenti che la persona deve accettare (Legale::elenco): quelli dei workspace, o, se non li ha accettati tutti ed è un ospite,
     * quelli «ospite».
     *
     * @return array<string, array{versione: string, in_vigore_dal: string, impronta: string}>
     */
    private function documentiDi(string $persona): array
    {
        $tutti = true;

        foreach ($this->documentiLegali as $documento => $dati) {
            $tutti = $tutti && isset($this->accettazioni[$persona][$documento.'@'.$dati['versione']]);
        }

        return $tutti || ! $this->eUnOspite($persona) ? $this->documentiLegali : $this->documentiOspite;
    }

    /** Un ospite ha accettato un documento «ospite» e nessun documento dei workspace, in nessuna versione (Legale::ospite). */
    private function eUnOspite(string $persona): bool
    {
        if ($this->documentiOspite === [] || $this->documentiLegali === []) {
            return false;
        }

        $accettati = array_map(fn (string $chiave) => explode('@', $chiave)[0], array_keys($this->accettazioni[$persona] ?? []));

        return array_intersect($accettati, array_keys($this->documentiOspite)) !== []
            && array_intersect($accettati, array_keys($this->documentiLegali)) === [];
    }

    /** L'ospite che nasce accetta i documenti «ospite» in vigore (Legale::accettaOspite). */
    private function accettaIDocumentiOspite(string $persona): void
    {
        if ($this->documentiLegali === []) {
            return;
        }

        foreach ($this->documentiOspite as $documento => $dati) {
            $this->accettazioni[$persona][$documento.'@'.$dati['versione']] ??= self::iso(now());
        }
    }

    /**
     * accessi.codici.crea (AccessiCodiciController::crea), senza gettone: 202 con l'email e i tempi nominali, la stessa risposta per un'email con
     * un account e per una senza. L'email, il suo freno, Turnstile, poi il codice, che parte per ogni email se i freni degli invii lo ammettono. La
     * persona non nasce. Il finto non ha la lista dei domini usa e getta: manda il codice anche a quelli.
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaCodiceDiAccesso(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'email' => self::REGOLE_EMAIL,
            'turnstile' => ['sometimes', 'nullable', 'string', 'max:'.self::LUNGHEZZA_TURNSTILE],
        ] + self::regoleSfida());
        $email = self::normalizza($dati['email']);
        $this->frena('accessi-codici:'.$email, self::FRENI['accessi_codici'], self::MINUTO);
        $this->controllaAntiRobot($dati['turnstile'] ?? null, $dati['sfida'] ?? null);

        $this->mandaCodiceDiAccesso($email);

        return [202, ['data' => ['email' => $email, ...$this->tempiDeiCodici()]]];
    }

    /**
     * Il codice di accesso che parte per un'email (AccessoConCodice::chiedi): se i freni degli invii dell'email lo ammettono si contano e il codice
     * nasce nella casella del finto; se no non parte niente, in silenzio. Lo chiedono `accessi.codici.crea` e l'arrivo sospeso di Facebook (#1587).
     */
    private function mandaCodiceDiAccesso(string $email): void
    {
        foreach (self::INVII as $freno => [$invii]) {
            if ($this->freni->tooManyAttempts("accesso-codice-{$freno}:{$email}", $invii)) {
                return;
            }
        }

        foreach (self::INVII as $freno => [, $secondi]) {
            $this->freni->hit("accesso-codice-{$freno}:{$email}", $secondi);
        }

        $codice = $this->codiceNuovo($email);
        $this->codiciDiAccesso[$email] = ['codice' => $codice, 'tentativi' => 0, 'scade' => now()->getTimestamp() + self::MINUTI_DEL_CODICE * 60];
        $this->posta[$email] = $codice;
    }

    /**
     * accessi.codici.verifica.crea (AccessiCodiciController::verificaCrea), senza gettone: 201 con l'accesso e il gettone. Il codice si controlla
     * prima dei campi della registrazione; uno che non vale è 422 su `#/codice`, uguale per ogni email. Per un'email senza account, a codice
     * giusto, servono nome, cognome e `termini_accettati: true` (422 `obbligatorio` sui mancanti, senza consumare il codice né il tentativo);
     * per una che ce l'ha si ignorano. La persona nasce con l'email verificata e i documenti «ospite».
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function verificaCodiceDiAccesso(Request $richiesta, array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, [
            'email' => self::REGOLE_EMAIL,
            'codice' => ['required', 'string', 'digits:6'],
            'nome' => ['sometimes'],
            'cognome' => ['sometimes'],
            'termini_accettati' => ['sometimes'],
            'dispositivo_id' => self::REGOLE_DISPOSITIVO,
        ]);
        $email = self::normalizza($dati['email']);
        $this->frena('accessi-codici-verifiche:'.$email, self::FRENI['accessi_codici_verifiche'], self::MINUTO);

        $stato = $this->codiciDiAccesso[$email] ?? null;
        $errori = "errori-accesso-codice:{$email}";

        if ($stato === null || $stato['scade'] - now()->getTimestamp() <= 0 || $stato['tentativi'] >= self::TENTATIVI
            || $this->freni->tooManyAttempts($errori, self::ERRORI_AL_GIORNO)) {
            $this->codiceDiAccessoNonValido();
        }

        if (! hash_equals($stato['codice'], $dati['codice'])) {
            $this->codiciDiAccesso[$email]['tentativi']++;
            $this->freni->hit($errori, 86400);
            $this->codiceDiAccessoNonValido();
        }

        $persona = $this->conEmail($email);

        if ($persona === null) {
            $dati = $this->testi->valida(Testi::pulisci($corpo), [
                'email' => ['sometimes'],
                'codice' => ['sometimes'],
                'nome' => ['bail', 'required', 'string', 'max:255', new NomeScritto],
                'cognome' => ['bail', 'required', 'string', 'max:255', new NomeScritto],
                'termini_accettati' => ['bail', 'required', 'boolean:strict', 'accepted'],
            ]);

            $persona = self::id();
            $this->persone[$persona] = [
                'nome' => $dati['nome'],
                'cognome' => $dati['cognome'],
                'mansione' => null,
                'telefono' => null,
                'formato_data' => null,
                'inizio_settimana' => null,
                'tema' => null,
                'foto_aggiornata_il' => null,
                'creato_il' => now()->toImmutable()->startOfMillisecond(),
                'email' => $email,
                'email_verificata_il' => now()->toImmutable(),
                'lingua' => Testi::dellaRichiesta(self::header($richiesta, 'Accept-Language')),
                'fuso_orario' => 'Europe/Rome',
                'password' => Str::random(64),
            ];
            $this->accettaIDocumentiOspite($persona);
        } elseif ($this->persone[$persona]['email_verificata_il'] === null) {
            $this->rifiutaSeSospeso($persona);
            // Il codice prova che l'email è di chi chiama: la verifica, e la password scelta prima non vale più (AccessoConProvider::riconosce).
            $this->persone[$persona]['email_verificata_il'] = now()->toImmutable();
            $this->persone[$persona]['password'] = Str::random(64);
        }

        $this->rifiutaSeSospeso($persona);
        unset($this->codiciDiAccesso[$email]);
        $accesso = self::id();
        $this->accessi[$accesso] = ['utente' => $persona, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'chiuso' => false, 'via' => 'codice', ...$this->provenienzaDellaRichiesta()];

        return [201, ['data' => [
            'id' => $accesso,
            'creato_il' => self::iso($this->accessi[$accesso]['creato_il']),
            'gettone' => $this->emetti($accesso, null),
            ...($this->annullaLEliminazione($persona) ? ['eliminazione_annullata' => true] : []),
        ]]];
    }

    /**
     * accessi.link.crea (AccessiLinkController::crea), senza gettone: 201 con l'accesso, il gettone e la `prenotazione_id` del link. Il codice
     * (base64url, 16-128 caratteri) sta nel corpo. Usato, scaduto e sconosciuto sono lo stesso 404 `non_trovato`, e non consumano. Il gettone
     * vale per la sola prenotazione del link (AMMESSI_DEL_LINK).
     *
     * @param  array<mixed>  $corpo
     * @return array{int, array<string, mixed>}
     */
    private function creaAccessoDalLink(array $corpo): array
    {
        $dati = $this->testi->validaStretta($corpo, ['codice' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'], 'dispositivo_id' => self::REGOLE_DISPOSITIVO]);
        $link = $this->linkDiAccesso[$dati['codice']] ?? null;

        if ($link === null || $link['usato'] || $link['scade'] <= now()->getTimestamp() || ($link['persona'] !== null && ! isset($this->persone[$link['persona']]))) {
            throw new Problema('non_trovato');
        }

        // Un account sospeso non entra, e il link resta buono: il 403 viene prima di consumarlo.
        $this->rifiutaSeSospeso($link['persona']);
        $this->linkDiAccesso[$dati['codice']]['usato'] = true;

        // Il contatto senza account (OspiteDalLink): un gettone di sola lettura per la sua prenotazione, due ore, senza accesso né persona.
        if ($link['persona'] === null) {
            $accesso = self::id();
            $this->accessi[$accesso] = ['utente' => null, 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'chiuso' => false, 'via' => 'link', 'ospite' => true];
            $gettone = 'zr_'.Str::random(48);
            $this->gettoni[$gettone] = ['accesso' => $accesso, 'workspace' => null, 'prenotazione' => $link['prenotazione']];

            return [201, ['data' => [
                'gettone' => $gettone,
                'scade_il' => self::iso($this->scadenza($this->accessi[$accesso])),
                'prenotazione_id' => $link['prenotazione'],
            ]]];
        }

        $accesso = self::id();
        $this->accessi[$accesso] = ['utente' => $link['persona'], 'creato_il' => now()->toImmutable()->startOfMillisecond(), 'chiuso' => false, 'via' => 'link', ...$this->provenienzaDellaRichiesta()];

        return [201, ['data' => [
            'id' => $accesso,
            'creato_il' => self::iso($this->accessi[$accesso]['creato_il']),
            'gettone' => $this->emetti($accesso, null, $link['prenotazione']),
            'prenotazione_id' => $link['prenotazione'],
        ]]];
    }

    /** Il solo errore di un codice che non vale: 422 `dati_non_validi` su `#/codice`, uguale per ogni email e ogni corpo. */
    private function codiceDiAccessoNonValido(): never
    {
        $this->testi->valida(['codice' => 'x'], ['codice' => [function (string $campo, mixed $valore, Closure $fail) {
            $this->testi->dichiara($campo, 'non_valida');
            $fail('regole.codice_di_accesso')->translate();
        }]]);

        throw new LogicException('Il codice di accesso non valido è sempre un errore.');
    }

    /** Chi si registra accetta i documenti in vigore insieme ai termini (Legale::accettaInVigore, #1699). */
    private function accettaIDocumentiInVigore(string $persona): void
    {
        foreach ($this->documentiLegali as $documento => $dati) {
            $this->accettazioni[$persona][$documento.'@'.$dati['versione']] ??= self::iso(now());
        }
    }

    /**
     * Un gettone nuovo di un accesso, del workspace se c'è: lo schema Gettone. Scade 12 ore dopo la nascita dell'accesso. `$tipo` è `cliente` per il
     * gettone ristretto di ingressi.scambio.crea (#3304).
     *
     * @return array<string, mixed>
     */
    private function emetti(string $accesso, ?string $workspace, ?string $prenotazione = null, ?string $tipo = null): array
    {
        $gettone = 'zr_'.Str::random(48);
        $this->gettoni[$gettone] = ['accesso' => $accesso, 'workspace' => $workspace, 'prenotazione' => $prenotazione] + ($tipo === null ? [] : ['tipo' => $tipo]);
        $persona = $this->accessi[$accesso]['utente'];

        return [
            'gettone' => $gettone,
            'scade_il' => self::iso($this->scadenza($this->accessi[$accesso])),
            'utente' => $this->utente($persona),
            'workspace' => $workspace === null ? null : $this->workspace[$workspace],
            'ruolo' => $workspace === null ? null : $this->membri[$workspace][$persona],
        ];
    }

    /**
     * Un codice nuovo per la persona (VerificaEmail::chiedi): se i freni degli invii lo ammettono conta l'invio e lo manda,
     * e il codice di prima non vale più; se no, niente, in silenzio.
     */
    private function chiediCodice(string $persona): void
    {
        foreach (self::INVII as $freno => [$invii]) {
            if ($this->freni->tooManyAttempts("invii:{$freno}:{$persona}", $invii)) {
                return;
            }
        }

        foreach (self::INVII as $freno => [, $secondi]) {
            $this->freni->hit("invii:{$freno}:{$persona}", $secondi);
        }

        $email = $this->persone[$persona]['email'];

        // Mai uguale a quello di prima: un test che chiede un codice nuovo vede da ultimoCodice() se è partito.
        do {
            $codice = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        } while ($codice === ($this->posta[$email] ?? null));

        $this->codici[$persona] = ['codice' => $codice, 'tentativi' => 0, 'scade' => now()->getTimestamp() + self::MINUTI_DEL_CODICE * 60];
        $this->posta[$email] = $codice;
    }

    /**
     * Prova il codice (VerificaEmail::verifica): true se è giusto, e allora l'email è verificata e il codice consumato;
     * false se è sbagliato, scaduto, esaurito, o se la persona ha già sbagliato 10 codici nel giorno. Il tentativo si conta
     * prima del confronto.
     */
    private function provaCodice(string $persona, #[SensitiveParameter] string $codice): bool
    {
        $stato = $this->codici[$persona] ?? null;
        $errori = "errori:{$persona}";

        if ($stato === null || $stato['scade'] - now()->getTimestamp() <= 0 || $stato['tentativi'] >= self::TENTATIVI
            || $this->freni->tooManyAttempts($errori, self::ERRORI_AL_GIORNO)) {
            return false;
        }

        $this->codici[$persona]['tentativi']++;

        if (! hash_equals($stato['codice'], $codice)) {
            $this->freni->hit($errori, 86400);

            return false;
        }

        unset($this->codici[$persona]);
        $this->persone[$persona]['email_verificata_il'] = now()->toImmutable();

        return true;
    }

    /** @return array<string, mixed> la persona come la dà il backoffice (Forme::utente) */
    private function utente(string $id): array
    {
        $persona = $this->persone[$id];

        return [
            'id' => $id,
            'nome' => $persona['nome'],
            'email' => $persona['email'],
            'email_verificata_il' => $persona['email_verificata_il'] === null ? null : self::iso($persona['email_verificata_il']),
            'lingua' => $persona['lingua'],
            'fuso_orario' => $persona['fuso_orario'],
            'formato_data' => $persona['formato_data'],
            'inizio_settimana' => $persona['inizio_settimana'],
            // Mai null (#3365): chi non ha mai scelto ha `sistema`.
            'tema' => $persona['tema'] ?? 'sistema',
            'cognome' => $persona['cognome'],
            'mansione' => $persona['mansione'],
            'telefono' => $persona['telefono'],
            'foto_aggiornata_il' => $persona['foto_aggiornata_il'] === null ? null : self::iso($persona['foto_aggiornata_il']),
        ];
    }

    /** L'id della persona con queste credenziali, o null (Utente::conCredenziali); l'email si confronta byte per byte. */
    private function conCredenziali(string $email, #[SensitiveParameter] string $password): ?string
    {
        $persona = $this->conEmail($email);

        return $persona !== null && hash_equals($this->persone[$persona]['password'], $password) ? $persona : null;
    }

    private function conEmail(string $email): ?string
    {
        foreach ($this->persone as $id => $persona) {
            if ($persona['email'] === $email) {
                return $id;
            }
        }

        return null;
    }

    /** @param  array{utente: string, creato_il: CarbonImmutable, chiuso: bool}  $accesso */
    private function scadenza(array $accesso): CarbonImmutable
    {
        return $accesso['scade'] ?? $accesso['creato_il']->addHours(($accesso['ospite'] ?? false) ? 2 : self::ORE);
    }

    /** @return array<string, mixed> le regole di email e password dei metodi senza gettone */
    private static function credenziali(): array
    {
        return [
            'email' => self::REGOLE_EMAIL,
            'password' => ['required', 'string', new SenzaCarattereNullo],
        ];
    }

    /** Il gettone di Authorization, come Request::bearerToken() di Laravel. */
    private static function gettoneDi(Request $richiesta): ?string
    {
        $intestazione = (string) self::header($richiesta, 'Authorization');
        $posizione = strripos($intestazione, 'Bearer ');

        if ($posizione === false) {
            return null;
        }

        $gettone = substr($intestazione, $posizione + 7);

        return str_contains($gettone, ',') ? strstr($gettone, ',', true) : $gettone;
    }

    private static function header(Request $richiesta, string $nome): ?string
    {
        $valore = $richiesta->toPsrRequest()->getHeaderLine($nome);

        return $valore === '' ? null : $valore;
    }

    /**
     * La posizione di una voce in una lista in ordine di nome e poi di id: il nome senza maiuscole e senza accenti, che non
     * contano, poi l'id. Per i nomi in lettere latine è l'ordine del backoffice; segni, emoji e scritture non latine possono
     * andare in un altro ordine (il backoffice ordina con la collazione del database).
     *
     * @param  array<string, mixed>  $voce  con `id` e `nome`
     * @return list<string>
     */
    private static function perNomeEId(array $voce): array
    {
        return [Str::lower(Str::ascii($voce['nome'])), $voce['id']];
    }

    /**
     * Due posizioni, un campo alla volta e come testi: decide il primo che differisce.
     *
     * @param  list<string>  $una
     * @param  list<string>  $altra
     */
    private static function confronta(array $una, array $altra): int
    {
        foreach ($una as $i => $valore) {
            $ordine = strcmp($valore, $altra[$i]);

            if ($ordine !== 0) {
                return $ordine;
            }
        }

        return 0;
    }

    /**
     * I parametri della query di una richiesta, come `$request->query()` nel backoffice.
     *
     * @return array<mixed>
     */
    private static function query(Request $richiesta): array
    {
        parse_str((string) parse_url($richiesta->url(), PHP_URL_QUERY), $parametri);

        return $parametri;
    }

    /** Un valore con le chiavi di ogni oggetto in ordine (Idempotenza::ordinato): le liste restano come sono. */
    private static function ordinato(mixed $valore): mixed
    {
        if (! is_array($valore)) {
            return $valore;
        }

        if (! array_is_list($valore)) {
            ksort($valore, SORT_STRING);
        }

        return array_map(self::ordinato(...), $valore);
    }

    private static function base64url(string $testo): string
    {
        return rtrim(strtr(base64_encode($testo), '+/', '-_'), '=');
    }

    /** Utente::normalizzaEmail del backoffice. */
    private static function normalizza(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** Un id come quelli del backoffice: un ULID in minuscolo. */
    private static function id(): string
    {
        return strtolower((string) Str::ulid());
    }

    /** Un istante come lo scrive il backoffice (Istante::iso): ISO 8601, in UTC, coi millesimi. */
    /**
     * I tempi nominali delle 202 dei codici (TempiDeiCodici del backoffice, #1568): quando scade il codice che parte e quando se ne può
     * chiedere un altro. Le regole del servizio contate da adesso, uguali in ogni ramo: mai lo stato di un'email (G11).
     *
     * @return array{scade_il: string, nuovo_codice_dal: string}
     */
    private function tempiDeiCodici(): array
    {
        $adesso = now()->toImmutable();

        return [
            'scade_il' => self::iso($adesso->addMinutes(self::MINUTI_DEL_CODICE)),
            'nuovo_codice_dal' => self::iso($adesso->addSeconds(self::INVII['invio'][1])),
        ];
    }

    /** La persona entra nel workspace col ruolo dato: da adesso, se non c'era già (`entrato_il`). */
    private function entra(string $workspace, string $persona, string $ruolo): void
    {
        $this->membri[$workspace][$persona] = $ruolo;
        $this->entrati[$workspace][$persona] ??= now()->toImmutable()->startOfMillisecond();
    }

    /**
     * Lo schema Membro (workspace.membri.elenca, .modifica e le due accettazioni): l'id della persona, il nome, l'email, il ruolo,
     * da quando è nel workspace e `foto_aggiornata_il` della persona (#2983, null senza foto).
     *
     * @return array<string, string|null>
     */
    private function voceMembro(string $workspace, string $persona): array
    {
        return [
            'id' => $persona,
            'nome' => $this->persone[$persona]['nome'],
            'email' => $this->persone[$persona]['email'],
            'ruolo' => $this->membri[$workspace][$persona],
            'entrato_il' => self::iso($this->entrati[$workspace][$persona]),
            'foto_aggiornata_il' => ($this->persone[$persona]['foto_aggiornata_il'] ?? null) === null ? null : self::iso($this->persone[$persona]['foto_aggiornata_il']),
        ];
    }

    private static function iso(CarbonInterface $istante): string
    {
        return $istante->copy()->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
