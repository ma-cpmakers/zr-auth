<?php

// Los textos de los errores de /v1 en español, por código: las mismas claves que lang/it/errori.php
// (tests/Unit/TraduzioniTest.php). Los demás textos que el español no tiene salen en inglés (config/lingue.php).

return [
    'richiesta_non_valida' => [
        'title' => 'Solicitud no válida',
        'detail' => 'La solicitud está mal formada: revisa el método, la ruta, las cabeceras y el cuerpo.',
    ],
    'gettone_assente' => [
        'title' => 'Falta el token',
        'detail' => 'La solicitud no lleva un token: envíalo en la cabecera Authorization, como Bearer.',
    ],
    'gettone_non_valido' => [
        'title' => 'Token no válido',
        'detail' => 'El token de la solicitud no es válido.',
    ],
    'cliente_non_riconosciuto' => [
        'title' => 'Cliente no reconocido',
        'detail' => 'No se reconoce al cliente que firmó la solicitud: revisa su nombre, su secreto y la hora del servidor, y vuelve a firmar.',
    ],
    'permesso_negato' => [
        'title' => 'Permiso denegado',
        'detail' => 'El token no permite esta operación.',
    ],
    'gettone_senza_workspace' => [
        'title' => 'Token sin workspace',
        'detail' => 'Este método trabaja con los datos de un workspace, y el token no es de un workspace: pide el token del workspace.',
    ],
    'gettone_con_workspace' => [
        'title' => 'Token con workspace',
        'detail' => 'Este método quiere el token del acceso, sin workspace, y el token es de un workspace: repite la solicitud con el token del acceso.',
    ],
    'registrazione_non_aperta' => [
        'title' => 'Registro no abierto',
        'detail' => 'El registro de Zeiras aún no está abierto a todos, y este correo no está entre los que pueden registrarse.',
    ],
    'email_non_verificata' => [
        'title' => 'Correo no verificado',
        'detail' => 'Primero hay que verificar el correo: verifícalo con el código que llegó por correo y repite la solicitud.',
    ],
    'app_non_attiva' => [
        'title' => 'Aplicación no activa',
        'detail' => 'Este método es de una aplicación que no está activa en el espacio de trabajo del token: si está disponible, la activa un propietario o un administrador.',
    ],
    'modulo_non_concesso' => [
        'title' => 'Módulo no concedido',
        'detail' => 'Este método es de un módulo que no se te ha concedido en este espacio de trabajo: lo concede un propietario o un administrador.',
    ],
    'percorso_inesistente' => [
        'title' => 'Ruta inexistente',
        'detail' => 'La ruta no es la de ningún método de /v1.',
    ],
    'non_trovato' => [
        'title' => 'Recurso no encontrado',
        'detail' => 'El recurso indicado en la ruta no existe o no se puede ver con el token.',
    ],
    'foto_assente' => [
        'title' => 'Foto ausente',
        'detail' => 'La persona no tiene foto: súbela con `io.foto.modifica`. No ha cambiado nada.',
    ],
    'metodo_non_ammesso' => [
        'title' => 'Método no permitido',
        'detail' => 'La ruta no acepta este método HTTP: los permitidos están en la cabecera Allow.',
    ],
    'verifica_non_riuscita' => [
        'title' => 'Verificación fallida',
        'detail' => 'El código no verifica la solicitud: para el correo, revisa el código, el correo y la contraseña, o pide un código nuevo; para la contraseña, revisa el código y el correo, o pide un código nuevo; para entrar en una app, vuelve a empezar desde el acceso; para una invitación, revisa el código y que uses el correo al que llegó, o pide uno nuevo a quien te invitó.',
        'varianti' => [
            'email' => 'El código no verifica el correo: revisa el código, el correo y la contraseña, o pide un código nuevo.',
            'password' => 'El código no restablece la contraseña: revisa el código y el correo, o pide un código nuevo.',
            'ingresso' => 'La entrada en la app falla: el código ya no vale, vuelve a empezar desde el acceso.',
            'invito' => 'La invitación no vale: revisa el código y usa el correo al que llegó, o pide una nueva a quien te invitó.',
            'registrazione' => 'La invitación no vale para este correo: revisa el código y usa el correo al que llegó, o pide una nueva.',
            'link' => 'El enlace no vale: comprueba que lo has copiado entero, o pide uno nuevo a quien te invitó.',
            'provider' => 'El acceso con el proveedor falla: vuelve a empezar desde el botón del proveedor.',
        ],
    ],
    'email_del_provider_non_verificata' => [
        'title' => 'Correo no verificado por el proveedor',
        'detail' => 'El proveedor de acceso no garantiza que este correo esté verificado: verifícalo con el proveedor o accede de otra forma.',
    ],
    'turnstile_non_valido' => [
        'title' => 'Comprobación de Turnstile no superada',
        'detail' => 'La comprobación de Turnstile no se ha superado: pide a la persona que la repita y vuelve a intentarlo con la respuesta nueva.',
    ],
    'sfida_non_valida' => [
        'title' => 'Desafío no superado',
        'detail' => 'La respuesta al desafío no es correcta: muestra la pregunta a la persona e inténtalo de nuevo con el mismo desafío, o pide uno nuevo. Tras tres respuestas incorrectas el desafío deja de valer.',
    ],
    'sfida_scaduta' => [
        'title' => 'Desafío caducado',
        'detail' => 'El desafío ha caducado, ya se ha usado o no existe: pide uno nuevo con sfide.crea e inténtalo de nuevo.',
    ],
    'richiesta_in_corso' => [
        'title' => 'Solicitud en curso',
        'detail' => 'Una solicitud con la misma Idempotency-Key sigue en curso: espera unos segundos y repítela igual.',
    ],
    'app_in_arrivo' => [
        'title' => 'Aplicación próximamente',
        'detail' => 'Esta aplicación todavía no se puede activar ni desactivar: solo algunas de las aplicaciones están disponibles.',
    ],
    'riga_derivata' => [
        'title' => 'Fila derivada',
        'detail' => 'La fila viene de los nombramientos o de los recursos del proyecto: el nombre y la función se cambian allí, y la fila no se elimina. Solo se escriben sus campos propios. No se ha escrito nada.',
    ],
    'decisione_automatica' => [
        'title' => 'Decisión automática',
        'detail' => 'La decisión la escribió el servidor junto con lo que la causó: no se cambia ni se elimina. No se ha escrito nada.',
    ],
    'stima_mancante' => [
        'title' => 'Falta la estimación',
        'detail' => 'Un elemento está «listo» solo cuando tiene puntos. Escribe los puntos, también en la misma petición, y repite.',
    ],
    'voce_non_divisibile' => [
        'title' => 'El elemento no se puede dividir',
        'detail' => 'Solo se dividen en dos una historia o un bug del Product Backlog, de primer nivel, con 3 puntos o más.',
    ],
    'obiettivo_mancante' => [
        'title' => 'Falta el Sprint Goal',
        'detail' => 'Con la regla activada, el Sprint no se inicia sin objetivo: escríbelo con `project.progetti.sprint.modifica` y repite.',
    ],
    'retrospettiva_non_ammessa' => [
        'title' => 'Retrospectiva no admitida',
        'detail' => 'Una Sprint Retrospective se abre y se escribe en un Sprint activo o cerrado, no en uno planificado o cancelado. El método no ha escrito nada.',
    ],
    'revisione_non_ammessa' => [
        'title' => 'No hay Sprint Review',
        'detail' => 'La Sprint Review es de un Sprint activo o cerrado: uno planificado o cancelado no la tiene. El método no ha escrito nada.',
    ],
    'sprint_vuoto' => [
        'title' => 'Sprint vacío',
        'detail' => 'Un Sprint se inicia con al menos un elemento: añade uno con `project.progetti.voci.spostamenti.crea` y repite.',
    ],
    'dod_mancante' => [
        'title' => 'No cumple la Definición de Terminado',
        'detail' => 'Un elemento pasa a «terminado» solo con todos los criterios de la Definición de Terminado marcados: envíalos en `dod_spuntati`, también en la misma petición. No se ha escrito nada.',
    ],
    'voce_finita' => [
        'title' => 'Elemento terminado',
        'detail' => 'Un elemento «terminado» no se vuelve a estimar ni pasa a un tipo sin puntos: ponlo antes en otro estado. No se ha escrito nada.',
    ],
    'rilascio_uscito' => [
        'title' => 'Lanzamiento ya realizado',
        'detail' => 'Un lanzamiento realizado ya no cambia de fecha ni recibe elementos: el nombre y las notas aún se pueden cambiar. No se ha escrito nada.',
    ],
    'voce_rilasciata' => [
        'title' => 'Elemento lanzado',
        'detail' => 'Un elemento de un lanzamiento realizado sigue «terminado» y en su lanzamiento: no cambia de lanzamiento, no sale de «terminado», no vuelve de la Review, no sale de su Sprint ni se elimina. No se ha escrito nada.',
    ],
    'senza_voci' => [
        'title' => 'Lanzamiento sin elementos',
        'detail' => 'Un lanzamiento sale con al menos un elemento: vincula uno con `project.progetti.voci.modifica` y repite.',
    ],
    'voci_non_finite' => [
        'title' => 'Elementos sin terminar',
        'detail' => 'Un lanzamiento sale solo con todos los elementos «terminados»: termínalos o desvincúlalos y repite. No se ha escrito nada.',
    ],
    'carte_scoperte' => [
        'title' => 'Cartas ya descubiertas',
        'detail' => 'Las cartas de esta ronda están descubiertas: el voto ya no se cambia. No se ha escrito nada.',
    ],
    'carte_coperte' => [
        'title' => 'Cartas cubiertas',
        'detail' => 'Este paso necesita las cartas descubiertas: descúbrelas antes. No se ha escrito nada.',
    ],
    'nessun_voto' => [
        'title' => 'Sin votos',
        'detail' => 'En esta ronda no ha votado nadie: no hay nada que descubrir.',
    ],
    'voto_gia_aperto' => [
        'title' => 'Votación ya abierta',
        'detail' => 'Este elemento ya tiene una votación abierta: usa esa, o ciérrala antes.',
    ],
    'voce_non_stimabile' => [
        'title' => 'Elemento no estimable',
        'detail' => 'Solo se vota la estimación de una Historia o un Bug que no sea una subtarea.',
    ],
    'responsabilita_richiesta' => [
        'title' => 'Se requiere una responsabilidad',
        'detail' => 'Esta acción solo la hace quien tiene una responsabilidad concreta en el proyecto Scrum: `responsabilita` dice cuáles, basta una. El método no ha escrito nada.',
    ],
    'nomina_esistente' => [
        'title' => 'Nombramiento ya existente',
        'detail' => 'La función ya está ocupada, o la persona que nombras ya la tiene: `nomina_id` dice qué nombramiento es. Para sustituir al titular de una función única, repite con `sostituisci` en true. El método no ha escrito nada.',
    ],
    'responsabile_non_eliminabile' => [
        'title' => 'Responsable no eliminable',
        'detail' => 'El responsable del proyecto no se elimina, se sustituye: el director de proyecto responsable (ni su nombramiento ni su recurso) y, en un proyecto Scrum, el Product Owner. Para cambiarlo, nombra a otro con `sostituisci` en true. El método no ha escrito nada.',
    ],
    'risorsa_esistente' => [
        'title' => 'Recurso ya existente',
        'detail' => 'Esta persona ya está entre los recursos del proyecto: `risorsa_id` indica cuál es. El método no ha escrito nada.',
    ],
    'risorsa_usata' => [
        'title' => 'Recurso en uso',
        'detail' => 'El recurso ya se usa en el plan y su tipo ya no se puede cambiar. El método no ha escrito nada.',
    ],
    'parte_del_progetto' => [
        'title' => 'Bloque del proyecto',
        'detail' => 'Un bloque del proyecto se compone con los datos del proyecto: su texto y su indicación no se escriben. No se ha escrito nada.',
    ],
    'parte_di_base' => [
        'title' => 'Parte de base',
        'detail' => 'La sección viene de la plantilla y no se elimina: se quita con tolta a true. No se ha escrito nada.',
    ],
    'cartella_non_vuota' => [
        'title' => 'Carpeta no vacía',
        'detail' => 'Esta carpeta todavía tiene tableros o proyectos, y así no se puede eliminar ni enviar a la papelera: muévelos a otra carpeta o quítalos. El método no ha escrito nada.',
    ],
    'settore_con_board' => [
        'title' => 'Sector con tableros',
        'detail' => 'Esta carpeta todavía tiene tableros activos o cerrados, y su sector no se puede cambiar de construcción a digital ni quitar: no repitas la misma solicitud.',
    ],
    'board_senza_metodo' => [
        'title' => 'Tablero sin el método adecuado',
        'detail' => 'Este tablero no tiene el método que necesita esta operación (la planificación y el flujo son de un tablero scrumban, los sprints de un tablero scrum): cambia el método del tablero con board.board.metodo.modifica. No repitas la misma solicitud.',
    ],
    'metodo_waterfall_fisso' => [
        'title' => 'Método waterfall fijo',
        'detail' => 'El método waterfall se elige solo cuando el tablero nace: un tablero waterfall no pasa a otro método, y un tablero de otro método no se vuelve waterfall. No repitas la misma solicitud.',
    ],
    'sprint_attivo' => [
        'title' => 'Sprint activo',
        'detail' => 'Este tablero tiene un sprint activo, y mientras exista no se inicia otro sprint ni se cambian su inicio y su duración: cierra antes el sprint activo con board.sprint.chiusura.crea. No repitas la misma solicitud.',
    ],
    'sprint_chiuso' => [
        'title' => 'Sprint cerrado',
        'detail' => 'Este sprint está cerrado y ya no cambia: no repitas la solicitud. board.sprint.elenca da los sprints del tablero.',
    ],
    'sprint_non_pianificato' => [
        'title' => 'Sprint no planificado',
        'detail' => 'Solo se inicia un sprint planificado, y este ya está activo o cerrado: no repitas la misma solicitud.',
    ],
    'sprint_non_attivo' => [
        'title' => 'Sprint no activo',
        'detail' => 'Solo se cierra un sprint activo, y este todavía está planificado o ya está cerrado: no repitas la misma solicitud.',
    ],
    'ruolo_gia_assegnato' => [
        'title' => 'Rol ya asignado',
        'detail' => 'Otra lista de este tablero, no archivada, ya tiene este rol: quita antes el rol a esa lista, o archívala. No repitas la misma solicitud.',
    ],
    'nessuna_pianificazione' => [
        'title' => 'Nada que planificar',
        'detail' => 'No hay nada que llevar a la lista `pronte`: el tablero no tiene una lista `backlog` y una `pronte` (con el rol, no archivadas), o el umbral de `pronte` es 0, o `pronte` ya tiene las tarjetas del umbral, o el backlog no tiene tarjetas abiertas. No repitas la misma solicitud.',
    ],
    'intervento_scaduto' => [
        'title' => 'La intervención ya no se puede corregir',
        'detail' => 'El texto de una intervención se corrige durante 5 minutos desde su creación: esta es más antigua. No repitas la misma petición: escribe un mensaje nuevo con `assistenti.conversazioni.messaggi.crea`.',
    ],
    'sprint_non_chiuso' => [
        'title' => 'Sprint no cerrado',
        'detail' => 'Esta petición trata de un sprint cerrado (la retrospectiva, las tarjetas sin terminar): este sigue planificado o activo. Ciérralo con `board.sprint.chiusura.crea` y repite la petición.',
    ],
    'eccezione_esistente' => [
        'title' => 'Excepción ya presente',
        'detail' => 'Esta ocurrencia del bloqueo ya tiene su excepción, una sola: quítala con `bookings.blocchi.eccezioni.elimina` y repite con la nueva. No repitas la misma petición.',
    ],
    'movimento_importato' => [
        'title' => 'Movimiento cargado desde un extracto',
        'detail' => 'Este movimiento viene de un extracto cargado y no se quita por sí solo: para quitarlo anula la carga con `flow.conti.importazioni.annullamento.crea`. No repitas la misma petición.',
    ],
    'retrospettiva_esistente' => [
        'title' => 'Retrospectiva ya abierta',
        'detail' => 'Este sprint ya tiene su retrospectiva, una sola: la de un tablero está en `retrospettiva_board_id` del sprint, la de Project se lee con `project.progetti.sprint.retrospettiva.mostra`. No repitas la petición.',
    ],
    'voto_gia_dato' => [
        'title' => 'Voto ya dado',
        'detail' => 'Ya votaste esta tarjeta: un voto por persona y tarjeta. Para cambiar de idea quítalo: con `board.schede.voti.elimina` en un board, con `project.progetti.sprint.retrospettiva.schede.voti.elimina` en una Sprint Retrospective de Project. No repitas la misma petición.',
    ],
    'scheda_non_di_retrospettiva' => [
        'title' => 'Tarjeta que no es de una retrospectiva',
        'detail' => 'Solo se vota una tarjeta de un tablero nacido de `board.sprint.retrospettiva.crea`: esta es de otro tablero. No repitas la petición.',
    ],
    'proprietario_intoccabile' => [
        'title' => 'El propietario no se toca',
        'detail' => 'Un workspace tiene un solo propietario y ningún método lo quita ni le cambia el rol: no repitas la solicitud.',
    ],
    'gia_membro' => [
        'title' => 'Ya es miembro',
        'detail' => 'La persona ya es miembro de este workspace: no repitas la solicitud. La encuentras entre los miembros del workspace.',
    ],
    'invito_esistente' => [
        'title' => 'Invitación ya enviada',
        'detail' => 'Este correo ya tiene una invitación vigente en este workspace: espera a que caduque, o revócala desde las invitaciones pendientes y envía una nueva.',
    ],
    'posizione_cambiata' => [
        'title' => 'Posición cambiada',
        'detail' => 'El elemento dado como ancla (una tarjeta, una fase, una negociación) ya no está donde la solicitud esperaba: vuelve a leer la lista y repite el movimiento.',
    ],
    'scheda_archiviata' => [
        'title' => 'Tarjeta archivada',
        'detail' => 'Esta tarjeta está archivada: restáurala antes de modificarla.',
    ],
    'todo_archiviato' => [
        'title' => 'Tarea archivada',
        'detail' => 'Esta tarea está archivada: restáurala antes de modificarla.',
    ],
    'lista_archiviata' => [
        'title' => 'Lista archivada',
        'detail' => 'Esta lista está archivada: restáurala antes de modificarla o de modificar sus tarjetas.',
    ],
    'progetto_archiviato' => [
        'title' => 'Proyecto archivado',
        'detail' => 'Este proyecto está archivado: restáuralo antes de modificarlo o de modificar su equipo y sus fases.',
    ],
    'team_esistente' => [
        'title' => 'Equipo ya presente',
        'detail' => 'El proyecto ya tiene un equipo activo: un proyecto tiene un solo equipo. Archiva primero el activo. No repitas la solicitud.',
    ],
    'lista_non_trasferibile' => [
        'title' => 'Lista no transferible',
        'detail' => 'La lista de acciones de una retrospectiva se queda en su tablero: no se puede llevar a otro. No repitas la solicitud.',
    ],
    'modificato_dopo' => [
        'title' => 'Modificado después',
        'detail' => 'Lo que «Deshacer» recuperaría ha cambiado después: no se ha tocado nada. Vuelve a leer el estado actual antes de decidir.',
    ],
    'non_annullabile' => [
        'title' => 'Nada que deshacer',
        'detail' => 'Las acciones de esta entrada no se pueden deshacer: un comentario se queda donde está. No repitas la solicitud.',
    ],
    'board_chiusa' => [
        'title' => 'Tablero no activo',
        'detail' => 'Este tablero está cerrado o en la papelera: vuelve a activarlo antes de modificar sus listas, sus tarjetas o sus etiquetas.',
    ],
    'limite_raggiunto' => [
        'title' => 'Límite alcanzado',
        'detail' => 'El recurso ya tiene el máximo permitido para este límite. Libera un lugar y repite: el valor del tope está en `limite`, cuando la respuesta lo trae.',
        // #3958: il detail di ogni limite, con :tetto al posto del numero (App\Http\Problemi\Limite).
        'varianti' => [
            'board_attive' => 'El workspace ya tiene el máximo de :tetto tableros activos. Cierra un tablero o envíalo a la papelera y repite.',
            'board_totali' => 'El workspace ya tiene el máximo de :tetto tableros entre activos y cerrados. Envía un tablero a la papelera y repite.',
            'board_con_cestino' => 'El workspace ya tiene el máximo de :tetto tableros en total, contando los de la papelera. Espera a que un tablero de la papelera pase al archivo y repite.',
            'cartelle_per_workspace' => 'El workspace ya tiene el máximo de :tetto carpetas. Archiva una carpeta y repite.',
            'progetti_per_workspace' => 'El workspace ya tiene el máximo de :tetto proyectos. Elimina un proyecto y repite.',
            'nomine_per_progetto' => 'El proyecto ya tiene el máximo de :tetto nombramientos. Elimina un nombramiento y repite.',
            'criteri_della_dod' => 'La Definition of Done ya tiene el máximo de :tetto criterios. Elimina uno y repite.',
            'schede_per_retrospettiva' => 'La retrospectiva ya tiene el máximo de :tetto aportaciones. Elimina una y repite.',
            'sprint_pianificati_per_progetto' => 'Ya hay un Sprint planificado: como máximo :tetto. Inícialo antes de preparar otro.',
            'sprint_per_progetto' => 'El proyecto ya tiene el máximo de :tetto Sprints, incluidos los cancelados.',
            'giri_per_voto' => 'Esta votación ya tiene el máximo de :tetto rondas. Fija la estimación, o cierra la votación y vuelve a abrirla.',
            'rilasci_per_progetto' => 'El proyecto ya tiene el máximo de :tetto lanzamientos.',
            'voci_per_sprint_di_scrum' => 'Un Sprint tiene como máximo :tetto elementos de primer nivel. Quita uno y repite.',
            'voci_per_progetto' => 'El proyecto ya tiene el máximo de :tetto elementos. Elimina uno y repite.',
            'criteri_per_voce' => 'El elemento ya tiene el máximo de :tetto criterios. Elimina uno y repite.',
            'risorse_per_progetto' => 'El proyecto ya tiene el máximo de :tetto recursos. Elimina un recurso y repite.',
            'parti_per_documento' => 'El documento ya tiene el máximo de :tetto partes. Elimina una sección añadida y repite.',
            'versioni_per_documento' => 'El documento ya tiene el máximo de :tetto versiones: no se puede abrir una nueva.',
            'parti_per_modello_di_documento' => 'La plantilla ya tiene el máximo de :tetto partes. Elimina una parte añadida y repite.',
            'righe_per_progetto' => 'El plan ya tiene el máximo de :tetto filas. Elimina una fila y repite.',
            'richieste_di_modifica_per_progetto' => 'El proyecto ya tiene el máximo de :tetto solicitudes de cambio. No se pueden enviar más.',
            'righe_per_registro' => 'El registro ya tiene el máximo de :tetto filas. Elimina una fila y repite.',
            'decisioni_per_gate' => 'El gate ya tiene el máximo de :tetto decisiones que no lo aprueban: solo se puede aprobar.',
            'parti_dei_prodotti_per_progetto' => 'Los productos del proyecto ya tienen el máximo de :tetto partes. Quita una parte y repite.',
            'righe_per_tabella_del_metodo' => 'La tabla ya tiene el máximo de :tetto filas. Elimina una fila y repite.',
            'predecessori_per_riga' => 'Una fila tiene como máximo :tetto predecesoras. Quita alguna y repite.',
            'assegnazioni_per_riga' => 'Una actividad ya tiene el máximo de :tetto asignaciones. Quita una y repite.',
            'promemoria_per_riga' => 'Ya tienes :tetto recordatorios en esta fila, el máximo. Quita uno y repite.',
            'collegamenti_crm_per_riga' => 'Esta fila ya tiene el máximo de :tetto vínculos a registros del CRM. Quita uno y repite.',
            'collegamenti_crm_per_voce' => 'Este elemento ya tiene el máximo de :tetto vínculos a registros del CRM. Quita uno y repite.',
            'liste_per_board' => 'Este tablero ya tiene el máximo de :tetto listas. Archiva una lista y repite.',
            'schede_per_lista' => 'Esta lista ya tiene el máximo de :tetto tarjetas. Archiva o mueve una tarjeta y repite.',
            'schede_per_copia_board' => 'Este tablero tiene más de :tetto tarjetas sin archivar y no se copia de una vez. Archiva algunas tarjetas y repite.',
            'schede_per_sprint' => 'Este sprint ya tiene el máximo de :tetto tarjetas. Archiva o mueve una tarjeta y repite.',
            'etichette_per_board' => 'Este tablero ya tiene el máximo de :tetto etiquetas. Quita una etiqueta y repite.',
            'etichette_per_scheda' => 'Esta tarjeta ya tiene el máximo de :tetto etiquetas. Quita una etiqueta de la tarjeta y repite.',
            'voci_checklist_per_scheda' => 'La lista de comprobación de esta tarjeta ya tiene el máximo de :tetto elementos. Elimina un elemento y repite.',
            'attese_in_uscita_per_scheda' => 'Esta tarjeta ya espera el máximo de :tetto tarjetas, contando también las completadas o archivadas. Quita una espera y repite.',
            'attese_in_entrata_per_scheda' => 'Esta tarjeta ya es esperada por el máximo de :tetto tarjetas, contando también las completadas o archivadas. Quita una espera y repite.',
            'collegamenti_crm_per_scheda' => 'Esta tarjeta ya tiene el máximo de :tetto vínculos a registros del CRM. Quita uno y repite.',
            'viste_per_board' => 'Este tablero ya tiene el máximo de :tetto vistas de este ámbito (`ambito` dice cuál: personales por persona, compartidas por tablero). Elimina una vista y repite.',
            'viste_per_pagina' => 'Esta página ya tiene el máximo de :tetto vistas de este ámbito (`ambito` dice cuál: personales por persona, compartidas por página). Elimina una vista y repite.',
            'sprint_pianificati_per_board' => 'Este tablero ya tiene el máximo de :tetto sprint planificado: inícialo o elimínalo antes de planificar otro.',
            'todo_aperti_per_lista' => 'Esta lista de tareas ya tiene el máximo de :tetto tareas abiertas. Completa o archiva una tarea, o usa otra lista, y repite.',
            'todo_liste_personali_per_persona' => 'Ya tienes el máximo de :tetto listas de tareas personales. Archiva una lista y repite.',
            'todo_collegamenti_crm_per_ruolo' => 'Esta tarea ya tiene el máximo de :tetto vínculos del CRM con este rol (`con_chi` tiene 20, `dove` uno). Quita un vínculo y repite.',
            'membri_per_workspace' => 'El workspace ya tiene el máximo de :tetto miembros (con las invitaciones vigentes). Revoca una invitación o quita un miembro y repite.',
            'membri_per_workspace_accettando' => 'El workspace ya tiene el máximo de :tetto miembros y no hay sitio para ti. Pide a quien lo gestiona que haga sitio y vuelve a intentarlo.',
            'reinvii_per_invito' => 'Esta invitación ya se reenvió el máximo de :tetto veces. Revócala y envía una nueva.',
            'moduli_interesse_per_persona' => 'Ya tienes el máximo de :tetto solicitudes de interés en módulos. Espera una respuesta y repite.',
            'aperture_per_calendario' => 'Este calendario ya tiene el máximo de :tetto aperturas. Elimina una apertura y repite.',
            'blocchi_per_pagina' => 'Esta página ya tiene el máximo de :tetto bloqueos (una serie cuenta como uno). Elimina un bloqueo y repite.',
            'blocchi_per_docente' => 'Ya tienes el máximo de :tetto bloqueos personales en esta página (una serie cuenta como uno). Elimina un bloqueo y repite.',
            'calendari_per_pagina' => 'Esta página ya tiene el máximo de :tetto calendarios. Elimina un calendario y repite.',
            'inviti_calendario_24h_per_membro' => 'Ya has invitado al máximo de :tetto destinatarios en las últimas 24 horas (`restano` dice cuántos te quedan). Espera y repite con menos destinatarios.',
            'lista_attesa_per_slot' => 'La lista de espera de este horario ya tiene el máximo de :tetto personas. Elige otro horario.',
            'lista_attesa_per_persona' => 'Ya estás en la lista de espera del máximo de :tetto horarios. Sal de una lista y repite.',
            'versioni_termini_per_pagina' => 'Esta página ya tiene el máximo de :tetto versiones de los Términos. No se pueden escribir más.',
            'persone_per_struttura' => 'Esta estructura ya tiene el máximo de :tetto personas. Quita una persona y repite.',
            'rimandi_per_persona' => 'Ya tienes el máximo de :tetto aplazamientos activos en este workspace. Espera a que uno venza y repite.',
            'vetrine_per_pagina' => 'Esta página ya tiene el máximo de :tetto vitrinas. Elimina una vitrina y repite.',
            'file_per_vetrina' => 'Esta vitrina ya tiene el máximo de :tetto archivos (la portada cuenta). Elimina un archivo y repite.',
            'peso_file_per_workspace' => 'Los archivos de las vitrinas del workspace ya pesan el máximo de :tetto MB. Elimina un archivo y repite.',
            'peso_scritto_per_workspace' => 'El workspace ya escribió el máximo de :tetto MB de archivos de vitrinas, contando también los archivados o descartados. Eliminar un archivo no libera espacio: escribe a quien gestiona Zeiras.',
            'link_per_vetrina' => 'Esta vitrina ya tiene el máximo de :tetto enlaces. Elimina un enlace y repite.',
            'acquisti_per_workspace' => 'El workspace ya tiene el máximo de :tetto compras. No se pueden registrar más.',
            'consumi_per_acquisto' => 'Esta compra ya tiene el máximo de :tetto consumos. No se pueden registrar más.',
            'indirizzi_spedizione_per_cliente' => 'Este cliente ya tiene el máximo de :tetto direcciones de envío. Archiva una dirección y repite.',
            'profili_fatturazione_per_cliente' => 'Este cliente ya tiene el máximo de :tetto perfiles de facturación. Archiva un perfil y repite.',
            'documenti_per_workspace' => 'El workspace ya tiene el máximo de :tetto documentos firmados, incluidos los revocados. No se pueden crear más.',
            'documenti_link_vivi_per_workspace' => 'El workspace ya tiene el máximo de :tetto enlaces de firma vigentes. Espera a que caduque o se use uno, o revoca uno, y repite.',
            'elenchi_per_workspace' => 'El workspace ya tiene el máximo de :tetto listas de valores, contando también las archivadas. No se pueden crear más.',
            'valori_per_elenco' => 'Esta lista de valores ya tiene el máximo de :tetto valores, contando también los quitados. No se pueden añadir más.',
            'motivi_per_workspace' => 'El workspace ya tiene el máximo de :tetto motivos, contando también los archivados. No se pueden crear más.',
            'tipi_scadenza_per_workspace' => 'El workspace ya tiene el máximo de :tetto tipos de vencimiento, contando también los archivados. No se pueden crear más.',
            'preventivi_per_workspace' => 'El workspace ya tiene el máximo de :tetto presupuestos, contando también los archivados. No se pueden crear más.',
            'richieste_per_preventivo' => 'Este presupuesto ya tiene el máximo de :tetto solicitudes. No se pueden enviar más.',
            'scadenze_aperte_per_workspace' => 'El workspace ya tiene el máximo de :tetto vencimientos abiertos. Cierra un vencimiento y repite.',
            'attivita_per_workspace' => 'El workspace ya tiene el máximo de :tetto actividades, contando también las hechas y eliminadas. No se pueden crear más.',
            'attivita_non_fatte_per_workspace' => 'El workspace ya tiene el máximo de :tetto actividades por hacer. Marca una actividad como hecha y repite.',
            'campi_per_oggetto' => 'Este objeto del CRM ya tiene el máximo de :tetto campos (los estándar cuentan, y también los eliminados que se pueden restaurar). No se pueden crear más.',
            'campi_in_elenco_per_oggetto' => 'Este objeto ya tiene el máximo de :tetto campos mostrados en la lista. Quita `in_elenco` de un campo y repite.',
            'opzioni_per_campo' => 'Este campo ya tiene el máximo de :tetto opciones. Archiva una opción y repite.',
            'opzioni_totali_per_campo' => 'Este campo ya tiene el máximo de :tetto opciones, contando también las archivadas. No se pueden añadir más.',
            'stati_per_oggetto' => 'Este objeto ya tiene el máximo de :tetto estados, contando también los archivados. No se pueden crear más.',
            'mercati_per_workspace' => 'El workspace ya tiene el máximo de :tetto mercados activos. Archiva un mercado y repite.',
            'prezzi_archiviati_per_voce' => 'Un elemento ya tiene el máximo de :tetto precios en mercados archivados. Quita un precio y repite.',
            'sezioni_per_oggetto' => 'Este objeto ya tiene el máximo de :tetto secciones. Elimina una sección y repite.',
            'voci_catalogo_per_workspace' => 'El catálogo del workspace ya tiene el máximo de :tetto elementos, contando también los archivados. No se pueden crear más.',
            'esiti_per_tipo' => 'Este tipo de actividad ya tiene el máximo de :tetto resultados, contando también los archivados. No se pueden crear más.',
            'note_per_workspace' => 'El workspace ya tiene el máximo de :tetto notas (de contactos, empresas y oportunidades juntas). No se pueden escribir más.',
            'aziende_per_workspace' => 'El workspace ya tiene el máximo de :tetto empresas, contando también las archivadas. No se pueden crear más.',
            'gruppi_per_conteggio' => 'El conteo tiene más de :tetto grupos: filtra más o elige otro campo.',
            'contatti_per_workspace' => 'El workspace ya tiene el máximo de :tetto contactos, contando también los archivados. No se pueden crear más.',
            'fasi_per_pipeline' => 'Este pipeline ya tiene el máximo de :tetto fases. Elimina una fase y repite.',
            'pipeline_per_workspace' => 'El workspace ya tiene el máximo de :tetto pipelines, contando también los archivados. No se pueden crear más.',
            'pagamenti_per_rata' => 'Esta cuota ya tiene el máximo de :tetto pagos, contando también los anulados. No se pueden registrar más.',
            'trattative_per_workspace' => 'El workspace ya tiene el máximo de :tetto oportunidades, contando también las archivadas. No se pueden crear más.',
            'trattative_aperte_per_pipeline' => 'Este pipeline ya tiene el máximo de :tetto oportunidades abiertas. Cierra una oportunidad y repite.',
            'conti_visibili_per_persona' => 'Ya tienes el máximo de :tetto cuentas entre las comunes y las tuyas. Archiva una cuenta y repite.',
            'fisse_per_vista' => 'Esta vista ya tiene el máximo de :tetto gastos fijos. Elimina un gasto fijo y repite.',
            'regole_per_vista' => 'Esta vista ya tiene el máximo de :tetto reglas. Elimina una regla y repite.',
            'movimenti_per_applicazione_regola' => 'Esta regla tocaría más de :tetto movimientos de una vez y no se aplica. Reduce los movimientos y repite.',
            'movimenti_per_conto' => 'Esta cuenta ya tiene el máximo de :tetto movimientos. Elimina algunos movimientos y repite.',
            'movimenti_per_vista' => 'Ya tienes el máximo de :tetto movimientos en las cuentas de esta vista. Elimina algunos movimientos y repite.',
            'collegamenti_bancari_per_persona' => 'Ya tienes el máximo de :tetto conexiones bancarias activas (en todos los workspaces). Desconecta un banco y repite.',
            'allegati_per_scheda' => 'Esta tarjeta ya tiene el máximo de :tetto archivos. Elimina un archivo y repite.',
            'allegati_per_riga' => 'Esta fila del plan ya tiene el máximo de :tetto archivos. Elimina un archivo y repite.',
            'allegati_per_voce' => 'Este elemento ya tiene el máximo de :tetto archivos. Elimina un archivo y repite.',
            'registrazioni_per_riga' => 'Esta fila del plan ya tiene el máximo de :tetto registros de horas. Elimina uno y repite.',
            'allegati_quota_per_workspace' => 'Los archivos de las tarjetas, de las filas del plan y de los elementos de Scrum del workspace ya ocupan el máximo de :tetto MB. Los archivos eliminados siguen ocupando espacio: para liberar espacio o subir el límite, contacta con el soporte de Zeiras.',
            'chiavi_per_workspace' => 'El workspace ya tiene el máximo de :tetto claves de servicio activas. Revoca una clave que ya no uses y repite.',
            'fasi_per_team' => 'Este equipo ya tiene el máximo de :tetto fases. Archiva una fase y repite.',
            'agenti_per_team' => 'Este equipo ya tiene el máximo de :tetto agentes. Archiva un agente y repite.',
            'accessi_per_agente' => 'Este agente ya tiene el máximo de :tetto accesos. Quita uno y repite.',
            'team_per_agente' => 'Este agente ya está en :tetto equipos, el máximo. Quítalo de un equipo y repite.',
            'proposte_da_approvare' => 'Este agente ya tiene el máximo de :tetto propuestas por aprobar. Espera a que la persona decida alguna y repite.',
            'proposte_in_attesa_per_regola' => 'Este artículo ya tiene el máximo de :tetto propuestas en espera. Espera a que la persona decida alguna y repite.',
        ],
    ],
    'esportazione_in_corso' => [
        'title' => 'Exportación en curso',
        'detail' => 'El workspace ya tiene una exportación en preparación: espera a que esté lista (se sigue con workspace.esportazioni.mostra) y descárgala, luego pide otra.',
    ],
    'lista_al_limite' => [
        'title' => 'Lista en su límite',
        'detail' => 'Esta lista bloquea las tarjetas nuevas: ya tiene tantas tarjetas no archivadas como indica `limite` (el valor viene en la respuesta). Pon la tarjeta en otra lista, archiva o mueve una tarjeta de esta, o sube el `limite` o desactiva `blocca` con board.liste.modifica, y repite.',
    ],
    'passaggio_non_consentito' => [
        'title' => 'Paso no permitido',
        'detail' => 'La lista de origen solo deja mover sus tarjetas a algunas listas, y esta no es una de ellas (las listas permitidas vienen en la respuesta, en `liste_consentite`). Elige una de esas, o cambia los `passaggi` de la lista de origen con board.liste.modifica o apaga `applica_regole` del tablero con board.board.modifica, y repite.',
    ],
    'attese_aperte' => [
        'title' => 'Esperas aún abiertas',
        'detail' => 'Esta lista solo acepta tarjetas que no esperan a otras tarjetas aún abiertas, y esta espera a alguna (las primeras vienen en la respuesta, en `schede`). Completa o archiva las tarjetas esperadas, o quita las esperas con board.schede.collegamenti.elimina o el requisito `senza_attese` de la lista, y repite.',
    ],
    'checklist_incompleta' => [
        'title' => 'Lista de comprobación incompleta',
        'detail' => 'Esta lista solo acepta tarjetas con la lista de comprobación completa, y esta aún tiene elementos por marcar (cuántos, en la respuesta, en `voci_aperte`). Marca o elimina los elementos, o quita el requisito `checklist_completa` de la lista con board.liste.modifica, y repite.',
    ],
    'email_gia_presente' => [
        'title' => 'Correo ya presente',
        'detail' => 'Este correo ya pertenece a otro contacto del workspace, incluso archivado: su id está en la respuesta, en `persona_id`. Ábrelo con crm.persone.mostra, o usa otro correo.',
    ],
    'persona_anonimizzata' => [
        'title' => 'Contacto anonimizado',
        'detail' => 'Este contacto ha sido anonimizado (derecho al olvido): ya no se puede modificar ni vincular a notas, actividades o negociaciones. Su id permanece en los recursos que ya lo citan.',
    ],
    'annullamento_scaduto' => [
        'title' => 'Anulación caducada',
        'detail' => 'Ha pasado el plazo para deshacer esta operación: no ha cambiado nada. La descripción del método dice cuánto dura.',
    ],
    'unione_non_valida' => [
        'title' => 'Unión no válida',
        'detail' => 'El contacto que se queda y el que se une son el mismo: hacen falta dos contactos distintos. No ha cambiado nada.',
    ],
    'contatto_non_unibile' => [
        'title' => 'Contacto no unible',
        'detail' => 'Uno de los dos contactos no se puede unir: está archivado, anonimizado, ya es el unido de una unión que todavía se puede deshacer, o tiene partes que la unión aún no sabe mover (las indica `blocchi`: reservas, presupuestos, vencimientos, compras, cuotas). No ha cambiado nada.',
    ],
    'gia_annullata' => [
        'title' => 'Ya deshecha',
        'detail' => 'Esta unión ya se deshizo: el contacto unido vuelve a estar activo y no hay nada más que hacer. No ha cambiado nada.',
    ],
    'contatto_unito' => [
        'title' => 'Contacto unido',
        'detail' => 'Este contacto se unió a otro (`unito_in`): es la misma persona, y el olvido se pide sobre el contacto que queda, o se anula antes la unión. No ha cambiado nada.',
    ],
    'pipeline_non_vuota' => [
        'title' => 'Pipeline no vacío',
        'detail' => 'Este pipeline aún tiene negociaciones abiertas y solo se archiva sin ellas: cierra o mueve antes sus negociaciones y vuelve a intentarlo.',
    ],
    'codice_in_uso' => [
        'title' => 'Código ya en uso',
        'detail' => 'Este código ya es de otro elemento del catálogo, vivo o archivado: el código de un elemento archivado queda reservado. Elige otro código, o usa el elemento que ya lo tiene. No ha cambiado nada.',
    ],
    'elemento_di_estensione' => [
        'title' => 'Elemento de una extensión',
        'detail' => 'Este elemento (un campo, una opción, un estado) lo declara una extensión instalada y no se quita desde aquí: desaparece solo con la extensión. Si no lo necesitas, ocúltalo. No ha cambiado nada.',
    ],
    'valore_in_uso' => [
        'title' => 'Valor ya en uso',
        'detail' => 'Otro registro vivo de este objeto ya tiene este valor en un campo que debe ser único. Elige otro valor: no se ha escrito nada.',
    ],
    'ha_collegamenti' => [
        'title' => 'El registro está vinculado',
        'detail' => 'Este registro lo apunta un campo de vínculo que no permite archivarlo mientras lo use un registro vivo. Quita antes el vínculo: no se ha escrito nada.',
    ],
    'pipeline_di_percorso' => [
        'title' => 'Pipeline de recorrido',
        'detail' => 'El resumen suma las cifras de venta y este pipeline es de tipo recorrido (percorso): un cero pasaría por un dato real. Para contar sus negociaciones usa los recuentos por fase. No ha cambiado nada.',
    ],
    'fase_non_vuota' => [
        'title' => 'Fase no vacía',
        'detail' => 'Esta fase aún tiene negociaciones (abiertas, ganadas, perdidas o archivadas) y solo se elimina sin ellas: mueve sus negociaciones a otra fase (una cerrada o archivada se reabre o se restaura antes con crm.trattative.modifica) y vuelve a intentarlo.',
    ],
    'campo_di_sistema' => [
        'title' => 'Campo del sistema',
        'detail' => 'Este campo es estándar o del sistema: se oculta y se mueve, pero no se elimina. Solo se elimina un campo «tuyo», creado por el espacio de trabajo. No se escribió nada.',
    ],
    'crediti_esauriti' => [
        'title' => 'Créditos agotados',
        'detail' => 'Los créditos disponibles de esta compra no bastan para la cantidad pedida, y un paquete nunca baja de −1. No se escribió nada: vuelve a leer la compra con crm.acquisti.mostra y pide una cantidad que deje los créditos disponibles en −1 o más.',
    ],
    'acquisto_scaduto' => [
        'title' => 'Compra caducada',
        'detail' => 'Esta compra ha caducado, y no se registra un consumo sobre una compra caducada. No se escribió nada.',
    ],
    'acquisto_necessario' => [
        'title' => 'Hace falta una compra',
        'detail' => 'Este calendario está reservado a quien ha comprado: el contacto no tiene una compra válida de ninguno de los artículos que lo abren. El método no ha escrito nada. Registra la compra en el CRM (crm.acquisti.crea) y vuelve a intentarlo.',
    ],
    'solo_su_invito' => [
        'title' => 'Solo por invitación',
        'detail' => 'Este calendario solo se reserva desde un enlace personal que lo abre: falta el enlace, ha caducado o la invitación de la que viene no incluye este calendario. El método no ha escrito nada. Pide al profesional una invitación nueva (bookings.inviti.crea).',
    ],
    'rata_pagata' => [
        'title' => 'Cuota ya pagada',
        'detail' => 'Esta cuota ya está pagada por completo y no tiene nada que cobrar. No se escribió nada: léela de nuevo con crm.rate.mostra.',
    ],
    'rate_con_pagamenti' => [
        'title' => 'Cuotas con pagos',
        'detail' => 'Esta compra ya tiene un pago no anulado y su plan no se puede sustituir. Anula antes los pagos con crm.pagamenti.annullamento.crea y repite. No se escribió nada.',
    ],
    'preventivo_non_modificabile' => [
        'title' => 'Presupuesto no modificable',
        'detail' => 'Este presupuesto ya no es un borrador y no se modifica. Para cambiarlo se hace una revisión. No se escribió nada.',
    ],
    'preventivo_stato_non_ammesso' => [
        'title' => 'Cambio no permitido',
        'detail' => 'El presupuesto no está en un estado desde el que se pueda hacer este cambio. Léelo de nuevo con crm.preventivi.mostra para ver su estado. No se escribió nada.',
    ],
    'preventivo_scaduto' => [
        'title' => 'Presupuesto caducado',
        'detail' => 'La validez de este presupuesto ha pasado. Para proponerlo de nuevo se hace una revisión. No se escribió nada.',
    ],
    'gia_accettato' => [
        'title' => 'Presupuesto ya aceptado',
        'detail' => 'Este presupuesto ya fue aceptado: la aceptación se registra una sola vez. Léelo de nuevo con crm.preventivi.mostra para ver las compras creadas. El método no escribió nada.',
    ],
    'preventivo_sostituito' => [
        'title' => 'Presupuesto sustituido',
        'detail' => 'Este presupuesto fue sustituido por una revisión: el enlace ya no acepta. Pide a quien te lo envió el enlace de la versión actualizada. El método no escribió nada.',
    ],
    'nome_gia_usato' => [
        'title' => 'Nombre ya usado',
        'detail' => 'Otro elemento activo ya tiene este nombre (mayúsculas y acentos no cuentan). Elige otro nombre o archiva el que existe. No se escribió nada.',
    ],
    'scadenza_chiusa' => [
        'title' => 'Vencimiento ya cerrado',
        'detail' => 'Este vencimiento ya fue renovado o cerrado y no se puede cambiar más. Léelo de nuevo con crm.scadenze.mostra: `rinnovata_da` indica el siguiente. No se escribió nada.',
    ],
    'proprieta_da_trasferire' => [
        'title' => 'Propiedad por transferir',
        'detail' => 'Eres propietario de un espacio de trabajo, y mientras lo seas no puedes abandonarlo (`io.workspace.elimina`) ni eliminar la cuenta (`io.elimina`: el problema lleva `workspace_da_trasferire` junto al código, con id y nombre). Si tiene otros miembros, pasa la propiedad a uno de ellos (`workspace.proprietario.modifica`); si no, elimina el espacio (`workspace.elimina`), y repite la petición. No se escribió nada.',
    ],
    'unico_amministratore' => [
        'title' => 'Único administrador',
        'detail' => 'Eres el único administrador de este espacio de trabajo y no puedes abandonarlo: nombra primero a otro administrador con `workspace.membri.modifica` y repite la petición. No se escribió nada.',
    ],
    'eliminazione_programmata' => [
        'title' => 'Eliminación programada',
        'detail' => 'Todos tus espacios de trabajo de esta empresa tienen la eliminación programada: no hay nada que abandonar. El problema lleva junto al código `workspace_da_eliminare`, esos espacios (id y nombre). Para conservarlos, restáuralos antes del plazo (`io.workspace.eliminazione.elimina`); si no, desaparecerán solos. No se escribió nada.',
    ],
    'indirizzo_occupato' => [
        'title' => 'Dirección ya en uso',
        'detail' => 'La dirección ya está en uso: la de una página de Bookings es única en todo Zeiras, la de un calendario es única dentro de su página. El problema lleva `proposta` junto al código, una dirección libre; elige otra y repite la petición. No se escribió nada.',
    ],
    'indirizzo_gia_preso' => [
        'title' => 'Dirección ya tomada',
        'detail' => 'La dirección es de otro workspace, o lo fue y no se reasigna nunca a nadie más. Elige otra y repite la petición. No se escribió nada.',
    ],
    'pagina_presente' => [
        'title' => 'Página ya existente',
        'detail' => 'Ya tienes una página de reservas en este espacio de trabajo: cada miembro tiene solo una. Léela con `bookings.pagine.elenca` (`mie=true`) y cámbiala con `bookings.pagine.modifica`. No se escribió nada.',
    ],
    'struttura_presente' => [
        'title' => 'Local ya existente',
        'detail' => 'Este espacio de trabajo ya tiene un local: solo puede tener uno. Léelo con `bookings.pagine.elenca` y añade personas con `bookings.pagine.persone.crea`. No se escribió nada.',
    ],
    'piu_persone' => [
        'title' => 'Más personas en el local',
        'detail' => 'El local tiene otras personas activas además del propietario de la página, así que no puede volver a una página `persona`. Quítalas con `bookings.pagine.persone.elimina` y repite. No se escribió nada.',
    ],
    'persona_presente' => [
        'title' => 'Persona ya añadida',
        'detail' => 'Este miembro ya es una persona activa del local. Lee la lista con `bookings.pagine.persone.elenca`. No se escribió nada.',
    ],
    'orario_non_disponibile' => [
        'title' => 'Horario no disponible',
        'detail' => 'El horario elegido ya no está libre: la franja está llena, el profesional tiene otro compromiso que la toca (una reserva de otro calendario, una pausa). Vuelve a leer las franjas con `bookings.calendari.slot.elenca` y elige otra. No se escribió nada.',
    ],
    'aperture_non_possibili' => [
        'title' => 'Aperturas no creadas',
        'detail' => 'Ninguna de las aperturas pedidas se puede crear, o con `solo_possibili: false` al menos una no se puede: el problema lleva `non_creati`, una lista de `inizio` y `motivo`. Corrige o quita esos inicios, o quita `solo_possibili: false` para abrir los posibles. El método no escribió nada.',
    ],
    'prenotazione_non_modificabile' => [
        'title' => 'Reserva no modificable',
        'detail' => 'Esta reserva ya está cancelada, realizada o marcada como no presentada, y no cambia más: una cancelada no se reabre, se hace una nueva. No se escribió nada.',
    ],
    'senza_collegamento' => [
        'title' => 'Sin calendario conectado',
        'detail' => 'Esta reserva no tiene un evento que Zeiras pueda restablecer: no se escribió ninguno, o el calendario se desconectó y el evento ya no sigue a la reserva. El método no escribió nada.',
    ],
    'termini_cambiati' => [
        'title' => 'Términos cambiados',
        'detail' => 'Los Términos de la página han cambiado desde que los viste: la versión que envías ya no es la vigente y no se ha registrado ningún consentimiento. Vuelve a leer la página con `bookings.pubblico.pagine.mostra`, muestra los Términos nuevos y repite la solicitud. El método no escribió nada.',
    ],
    'termini_mancanti' => [
        'title' => 'Términos por aceptar',
        'detail' => 'Para cambiar o cancelar esta reserva en línea debes aceptar antes los Términos de la página: la creó el profesional y los Términos aún no están aceptados. Acéptalos con `io.prenotazioni.modifica` enviando `termini`. El método no escribió nada.',
    ],
    'termine_superato' => [
        'title' => 'Plazo para cambiar superado',
        'detail' => 'El plazo para cambiar o cancelar esta reserva en línea ha pasado. El problema lleva `contatto`, el correo y el teléfono de la página: escribe al profesional. El método no escribió nada.',
    ],
    'prenotazioni_al_limite' => [
        'title' => 'Demasiadas reservas activas',
        'detail' => 'Ya tienes el máximo de reservas activas con este profesional (el problema lleva `limite`): cancela una con `io.prenotazioni.modifica` (`stato: annullata`) para reservar otra. El método no escribió nada.',
    ],
    'trasferimento_impossibile' => [
        'title' => 'Traslado imposible',
        'detail' => 'Al menos una reserva no se puede pasar al otro profesional: falta el calendario con el mismo elemento del Catálogo (`calendario_mancante`) o la hora está ocupada (`orario_occupato`). El problema lleva `non_spostate`, una lista de `prenotazione_id` y `motivo`. El método no escribió nada: pasa las demás enviando `solo_possibili: true`, o arregla los calendarios y repite.',
    ],
    'termine_scaduto' => [
        'title' => 'Plazo de traslado vencido',
        'detail' => 'Han pasado más de 7 días desde que el profesional dejó el workspace: sus reservas ya no se pueden pasar. El método no escribió nada.',
    ],
    'identita_gia_collegata' => [
        'title' => 'Identidad ya vinculada',
        'detail' => 'Esta identidad del proveedor ya está vinculada a otra cuenta. El método no escribió nada.',
    ],
    'provider_gia_collegato' => [
        'title' => 'Proveedor ya vinculado',
        'detail' => 'Tu cuenta ya tiene vinculada otra cuenta de este proveedor. Desvincúlala y repite. El método no escribió nada.',
    ],
    'secondo_fattore_non_valido' => [
        'title' => 'Segundo factor no válido',
        'detail' => 'El código no es válido: es incorrecto, ya se usó, o el desafío caducó o agotó sus intentos. Vuelve a iniciar sesión desde la contraseña.',
    ],
    'invito_non_valido' => [
        'title' => 'Invitación no válida',
        'detail' => 'Esta invitación no es válida: caducó, ya se usó, fue anulada, o la contraseña es incorrecta. Pide a un superadmin una invitación nueva.',
    ],
    'staff_gia_presente' => [
        'title' => 'Persona ya en el staff',
        'detail' => 'Esta persona ya está en el staff de Zeiras. Para cambiarle el rol usa staff.modifica; para enviarle una invitación nueva, el reinicio del segundo factor. El método no escribió nada.',
    ],
    'ultimo_superadmin' => [
        'title' => 'Último superadmin',
        'detail' => 'Esta es la última persona con el rol superadmin, y el staff siempre tiene al menos una: da antes el rol a otra persona. El método no escribió nada.',
    ],
    'account_sospeso' => [
        'title' => 'Cuenta suspendida',
        'detail' => 'La cuenta de esta persona está suspendida por Zeiras: las credenciales son correctas, pero no se permite el acceso. El método no escribió nada.',
    ],
    'ruolo_insufficiente' => [
        'title' => 'Rol insuficiente',
        'detail' => 'El asistente no trabaja para esta persona: no es miembro del workspace, o su rol está por debajo de «miembro». El método no escribió nada.',
    ],
    'chiave_fuori_ambito' => [
        'title' => 'Clave fuera de alcance',
        'detail' => 'La clave no vale para este workspace: quien la creó no es su propietario ni administrador. No se ha creado ningún token.',
    ],
    'workspace_sospeso' => [
        'title' => 'Workspace suspendido',
        'detail' => 'Este workspace está suspendido por Zeiras: ningún miembro puede entrar mientras lo esté, y el token que tienes no vale por ahora. El método no escribió nada.',
    ],
    'gia_sospeso' => [
        'title' => 'Ya suspendida',
        'detail' => 'Esta persona o este workspace ya está suspendido, y la solicitud no cambió nada.',
    ],
    'aggiunta_gia_fatta' => [
        'title' => 'Adición ya hecha',
        'detail' => 'Este resumen ya recibió sus entradas tardías y admite una sola: la solicitud no cambió nada.',
    ],
    'utente_mai_acceduto' => [
        'title' => 'Persona que nunca ha entrado',
        'detail' => 'Esta persona nunca ha entrado en Zeiras, así que no hay una sesión sobre la que el equipo pueda trabajar. El método no escribió nada.',
    ],
    'impersonificazione_non_consentita' => [
        'title' => 'Asistencia no permitida',
        'detail' => 'No se puede entrar como esta persona: está suspendida o en eliminación, es otra persona del equipo, o es quien llama. El método no escribió nada.',
    ],
    'azione_non_consentita_in_assistenza' => [
        'title' => 'Acción no permitida en la asistencia',
        'detail' => 'Quien entra como otra persona para asistirla no puede hacer esto: el método no es de los que abre la asistencia, o la asistencia es de solo lectura. El método no ha escrito nada.',
    ],
    'esportazione_non_disponibile' => [
        'title' => 'Exportación no disponible',
        'detail' => 'La exportación no se puede descargar ahora: sigue en curso, ha caducado o ha fallado. El método no escribió nada.',
    ],
    'esportazione_troppo_grande' => [
        'title' => 'Exportación demasiado grande',
        'detail' => 'La exportación supera el límite de tamaño y falló: acota los filtros e inicia una nueva.',
    ],
    'dominio_non_ammesso' => [
        'title' => 'Dominio no admitido',
        'detail' => 'El email no es de un dominio admitido para el staff de Zeiras (o tiene un \'+\' en la parte local, o es un buzón excluido). El método no escribió nada.',
    ],
    'pagamento_annullato' => [
        'title' => 'Pago ya anulado',
        'detail' => 'Este pago ya está anulado y no se anula dos veces. No se escribió nada.',
    ],
    'permessi_mancanti' => [
        'title' => 'Permisos que faltan',
        'detail' => 'El consentimiento del calendario no dio todo lo que Bookings necesita: mira `non_concessi` junto al código (`occupato`: la lista de calendarios, `eventi`: leer y escribir los eventos). No se conectó nada: repite «Conectar» y deja activos todos los permisos pedidos.',
    ],
    'account_gia_collegato' => [
        'title' => 'Cuenta ya conectada',
        'detail' => 'Ya conectaste otra cuenta de este proveedor: cada miembro tiene una por proveedor. Desconéctala con bookings.collegamenti.elimina antes de conectar la nueva. No se escribió nada.',
    ],
    'versione_non_corrente' => [
        'title' => 'Versión ya no vigente',
        'detail' => 'La versión del modelo que envías ya no es la vigente: entretanto Zeiras ha publicado una nueva, y no se firmó ningún documento. Vuelve a leer el modelo con crm.modelli.mostra, haz que el firmante lea el texto nuevo y repite la firma con la versión vigente. No se escribió nada.',
    ],
    'documento_non_revocabile' => [
        'title' => 'Documento no revocable',
        'detail' => 'Este documento es de un modelo que no se puede revocar: se revoca un consentimiento, no una inscripción ni una exoneración. No se escribió nada.',
    ],
    'documento_gia_revocato' => [
        'title' => 'Documento ya revocado',
        'detail' => 'Este documento ya está revocado y una revocación no se anula: si el cliente vuelve a dar su consentimiento, haz firmar un documento nuevo con crm.documenti.crea. No se escribió nada.',
    ],
    'gia_firmato' => [
        'title' => 'Documento ya firmado',
        'detail' => 'Este documento ya se firmó con este enlace: el enlace vale para una sola firma y la tuya llegó. El problema lleva firmato_il y fuso_orario para mostrar cuándo. No se escribió nada.',
    ],
    'impronta_non_corrispondente' => [
        'title' => 'El documento se ha actualizado',
        'detail' => 'El documento se ha actualizado: léelo de nuevo antes de firmar. La huella que envías no es la del texto que el servidor compila con los mismos datos (modelo, versión, idioma, contacto y firmante): el firmante puede haber leído un texto distinto, y no se ha firmado ningún documento. Vuelve a leer el texto con crm.modelli.testo.crea (o con la lectura del enlace), muéstraselo otra vez al firmante y repite la firma con su huella. El método no ha escrito nada.',
    ],
    'ultima_opzione' => [
        'title' => 'Última opción',
        'detail' => 'Esta es la última opción viva del campo, y un campo de lista o de selección múltiple siempre tiene al menos una. Añade otra con crm.campi.opzioni.crea y luego quita esta. No se escribió nada.',
    ],
    'elenco_in_uso' => [
        'title' => 'Lista en uso',
        'detail' => 'Al menos un campo vivo del CRM usa esta lista de valores compartida, y una lista en uso no se archiva. El problema lleva `campi`, los ids de los campos que la usan: elimínalos con crm.campi.elimina, o archiva solo los valores que ya no hacen falta con crm.elenchi.modifica. No se escribió nada.',
    ],
    'sezione_di_sistema' => [
        'title' => 'Sección del sistema',
        'detail' => '«Principali» (Principales) es la sección fija de los campos de un objeto: no se renombra, no se mueve y no se elimina. No se escribió nada.',
    ],
    'sezione_non_vuota' => [
        'title' => 'Sección no vacía',
        'detail' => 'Esta sección aún tiene campos y solo se elimina sin ellos. Mueve sus campos a otra sección con crm.campi.modifica y vuelve a intentarlo.',
    ],
    'ultimo_workspace' => [
        'title' => 'Último workspace',
        'detail' => 'Este es el último workspace vivo de la persona que llama: no se puede abandonar ni eliminar, porque una persona siempre tiene al menos un workspace. Crea otro con io.workspace.crea, o restaura el otro que está en eliminación con io.workspace.eliminazione.elimina. El método no escribió nada.',
    ],
    'workspace_in_eliminazione' => [
        'title' => 'Workspace en eliminación',
        'detail' => 'Este workspace está en eliminación: para todos es como si no existiera, y quien usa un código de invitación o un enlace que lo concierne recibe este 409. Quien era su propietario (proprietario) o administrador (amministratore) lo restaura con io.workspace.eliminazione.elimina (con el token de la persona) antes de la fecha eliminazione_il y vuelve a intentarlo: las invitaciones ya enviadas vuelven a valer hasta su caducidad. El método no escribió nada.',
    ],
    'ultima_fase' => [
        'title' => 'Última fase',
        'detail' => 'Esta es la última fase activa y no se puede quitar: siempre hace falta al menos una. Añade otra antes.',
    ],
    'valuta_in_uso' => [
        'title' => 'Moneda en uso',
        'detail' => 'Hay importes (de negociaciones, abiertas, ganadas, perdidas o archivadas, o precios por mercado del catálogo) en la moneda actual. Cambiar la moneda no convierte los importes: los números siguen siendo los mismos. Para la moneda del CRM del workspace, para cambiarla igualmente envía `senza_conversione: true` junto con `valuta`; la moneda de un mercado que tiene importes o precios no se puede cambiar.',
    ],
    'prezzo_esistente' => [
        'title' => 'Precio ya escrito',
        'detail' => 'Este elemento del catálogo ya tiene un precio para ese mercado: un solo precio por elemento y mercado. El método no ha escrito nada. El problema lleva `prezzo_id`, el id del precio existente: cámbialo con crm.catalogo.prezzi.modifica, o quítalo con crm.catalogo.prezzi.elimina si quieres escribir uno nuevo.',
    ],
    'funzione_vincolata' => [
        'title' => 'Función vinculada',
        'detail' => 'Esta función del CRM no se puede activar o desactivar ahora: o está siempre activa, o necesita una función que está desactivada, o la necesita otra función activa. Nada cambia en cascada. Mira `richiede` y `attivo` en crm.funzioni.elenca, activa o desactiva antes la otra función con crm.funzioni.modifica y repite la petición. El método no ha escrito nada.',
    ],
    'funzione_spenta' => [
        'title' => 'Función apagada',
        'detail' => 'La función del sector de este tablero (construcción o digital) está apagada en el workspace, por lo que la función del tablero no se enciende. El valor ya escrito en los otros tableros no cambia, pero mientras la función esté apagada su `funzione_attiva` dice false. Enciende antes la función con board.funzioni.modifica (se necesita el rol de propietario o administrador) y repite la solicitud. El método no ha escrito nada.',
    ],
    'epica_con_figlie' => [
        'title' => 'Épica con hijas',
        'detail' => 'La épica todavía tiene tarjetas hijas vivas, por lo que su tipo no cambia. Quita antes la épica de las hijas con board.schede.modifica (`epica_id` a `null`) o muévelas a otra épica y repite la solicitud. Las hijas se ven con board.schede.figlie.elenca. El método no ha escrito nada.',
    ],
    'personalizzazione_con_dati' => [
        'title' => 'Personalización con datos',
        'detail' => 'El CRM de este workspace ya tiene datos (contactos, oportunidades, actividades, catálogo, presupuestos, compras, cobros o vencimientos): un paquete de personalización se instala solo en un CRM vacío, porque cambiaría los datos que hay. El método no ha escrito nada. Para empezar desde un paquete crea un workspace nuevo.',
    ],
    'pacchetto_gia_installato' => [
        'title' => 'Paquete ya instalado',
        'detail' => 'En el CRM de este workspace ya se instaló un paquete de personalización, incluso «general», y no se instala otro. El método no ha escrito nada. `crm.personalizzazione.mostra` dice cuál es y cuándo se instaló.',
    ],
    'conto_con_caricamenti_di_altri' => [
        'title' => 'Cuenta con datos de otras personas',
        'detail' => 'La cuenta es común y tiene datos que no son tuyos con certeza (cargas de otras personas, o movimientos escritos a mano, que no tienen autor): si pasara a ser personal desaparecería para quienes la usan, y sus datos quedarían en una cuenta que ya no pueden abrir. La cuenta no ha cambiado. Déjala común, o crea una cuenta personal nueva para tus movimientos.',
    ],
    'conto_senza_titolare' => [
        'title' => 'Cuenta sin titular',
        'detail' => 'La cuenta es común y no tiene titular (la persona que la tenía pidió borrar sus datos de Finanzas): el propietario y los administradores la gestionan, pero no la pasan a personal, porque desaparecería para quienes la usan. La cuenta no ha cambiado. Déjala común.',
    ],
    'saldo_dalla_banca' => [
        'title' => 'Saldo escrito por el banco',
        'detail' => 'La cuenta nace de una conexión bancaria y su saldo lo escribe el banco en cada lectura: no se cambia desde aquí. La cuenta no ha cambiado. No envíes `saldo` ni `saldo_il` para esta cuenta; los demás campos se cambian como siempre.',
    ],
    'conto_archiviato' => [
        'title' => 'Cuenta archivada',
        'detail' => 'Esta cuenta está archivada: restáurala antes de modificarla o de cargarle movimientos. La cuenta no ha cambiado.',
    ],
    'regola_archiviata' => [
        'title' => 'Regla archivada',
        'detail' => 'Este artículo de las reglas está archivado: se sigue leyendo, pero ya no se escribe. El artículo no ha cambiado.',
    ],
    'regola_gia_decisa' => [
        'title' => 'Regla ya decidida',
        'detail' => 'Esta versión ya no espera el sí de una persona: ya se ha decidido. No ha cambiado nada.',
    ],
    'proposta_aiboard_gia_decisa' => [
        'title' => 'Propuesta ya decidida',
        'detail' => 'Esta propuesta ya no espera el sí de una persona: ya se ha decidido. No ha cambiado nada.',
    ],
    'proposta_non_approvabile' => [
        'title' => 'Propuesta no aprobable todavía',
        'detail' => 'Esta propuesta espera otra cosa antes de poder nacer: el campo `blocco` dice qué falta. Aprueba eso primero y repite la solicitud. No ha cambiado nada.',
    ],
    'proposta_non_riaprible' => [
        'title' => 'Propuesta no rechazada',
        'detail' => 'Solo se retoma una propuesta rechazada: esta está en otro estado. No ha cambiado nada.',
    ],
    'proposta_non_annullabile' => [
        'title' => 'Propuesta no aprobada',
        'detail' => 'Solo se anula una propuesta aprobada: esta no lo está, o ya está anulada. No ha cambiado nada.',
    ],
    'accettazione_richiesta' => [
        'title' => 'Aceptación requerida',
        'detail' => 'Para usar Zeiras debes aceptar el aviso de privacidad y las condiciones de uso en su versión vigente. El problema lleva junto al código `mancanti`, los documentos por aceptar: acéptalos con legale.accettazioni.crea (los lista legale.documenti.elenca) y repite la solicitud.',
    ],
    'conferma_richiesta' => [
        'title' => 'Confirmación requerida',
        'detail' => 'Esta acción requiere que confirmes que eres tú: vuelve a dar tu contraseña con accessi.conferma.crea (vale diez minutos en este acceso) y repite la solicitud.',
    ],
    'precondizione_fallita' => [
        'title' => 'Precondición fallida',
        'detail' => 'El recurso ya no es el que leíste: alguien más lo modificó después de tu lectura (o el `ETag` de `If-Match` no es el suyo). No se escribió nada. Vuelve a leerlo (su método `mostra` da el `ETag` actual), revisa qué cambió y, si aún quieres tu cambio, repite la solicitud con el nuevo `ETag`.',
    ],
    'precondizione_richiesta' => [
        'title' => 'Precondición requerida',
        'detail' => 'Este cambio exige `If-Match`: la solicitud no lo trae, así que no se escribió nada. Lee el recurso (su método `elenca` o `mostra` da el `ETag`) y repite la solicitud con ese `ETag` en `If-Match`, o con `*` si quieres el cambio sea cual sea el estado.',
    ],
    'collegamento_esistente' => [
        'title' => 'Vínculo ya existente',
        'detail' => 'La tarjeta ya espera a esa tarjeta: no repitas la solicitud. El vínculo lo encuentras en board.schede.collegamenti.elenca.',
    ],
    'record_gia_collegato' => [
        'title' => 'Registro ya vinculado',
        'detail' => 'Ese registro del CRM ya está vinculado aquí: no repitas la solicitud. El vínculo está en el método elenca de los vínculos de este recurso.',
    ],
    'scheda_non_gate' => [
        'title' => 'La tarjeta no es un Gate',
        'detail' => 'Esta tarjeta no es de tipo `gate`: la solicitud y la decisión solo valen para un Gate. Usa una tarjeta de tipo `gate`, o cambia el tipo con board.schede.modifica si es un Gate.',
    ],
    'gate_gia_richiesto' => [
        'title' => 'Gate ya en aprobación',
        'detail' => 'La aprobación de este gate ya está solicitada: no repitas la solicitud. Espera la decisión de quien aprueba; en Board, regístrala con board.schede.gate.decisione.crea.',
    ],
    'gate_precedente_non_approvato' => [
        'title' => 'Gate anterior no aprobado',
        'detail' => 'Un gate se solicita y se decide solo si los gates de las fases anteriores están aprobados: `gate_id` indica el primero que falta. El método no ha escrito nada.',
    ],
    'gate_deciso' => [
        'title' => 'Gate ya aprobado',
        'detail' => 'El gate está aprobado, que es su estado final: no se vuelve a solicitar ni se reabre; en Project no se eliminan ni el gate ni su fase. Para un nuevo control, crea otro gate.',
    ],
    'file_troppo_grande' => [
        'title' => 'Archivo demasiado grande',
        'detail' => 'El archivo supera el límite de tamaño (25 MB). Reduce el archivo e inténtalo de nuevo.',
    ],
    'scansione_in_corso' => [
        'title' => 'Análisis en curso',
        'detail' => 'El archivo aún no se ha comprobado: solo se descarga cuando el análisis ha terminado y el archivo está limpio. Inténtalo de nuevo en breve.',
    ],
    'infetto' => [
        'title' => 'Archivo infectado',
        'detail' => 'El análisis ha encontrado un problema en el archivo: no se puede descargar.',
    ],
    'non_scansionabile' => [
        'title' => 'Archivo no escaneable',
        'detail' => 'El análisis no pudo comprobar el archivo en el tiempo previsto: no se descarga.',
    ],
    'allegato_non_disponibile' => [
        'title' => 'Archivo no disponible',
        'detail' => 'El archivo de este adjunto ya no está en el depósito: no se puede descargar y reintentar no sirve. Se ha avisado al servicio.',
    ],
    'gate_in_approvazione' => [
        'title' => 'Solicitud de aprobación en curso',
        'detail' => 'El Gate está en aprobación y su aprobador está disponible: no se cambia ni se quita el aprobador, ni se cambia el tipo de la tarjeta, mientras la solicitud esté abierta. Registra la decisión con board.schede.gate.decisione.crea, o anula primero la solicitud.',
    ],
    'gate_senza_approvatore' => [
        'title' => 'Gate sin aprobador',
        'detail' => 'El gate no tiene quien lo apruebe, así que la solicitud no sale. En Board, vincula un contacto con el rol de aprobador (board.schede.crm.crea), quitando antes el que ya no está; en Project, nombra a quien decide (project.progetti.nomine.crea). Después vuelve a solicitar.',
    ],
    'gate_non_richiesto' => [
        'title' => 'Gate no en aprobación',
        'detail' => 'El Gate no está en aprobación, así que no hay una solicitud que decidir ni que anular. Solicita la aprobación con board.schede.gate.richiesta.crea.',
    ],
    'versione_superata' => [
        'title' => 'Versión del plan superada',
        'detail' => 'El plan ha cambiado desde que se leyó: solo se aprueba lo que se ha visto. Vuelve a leer la puerta con project.progetti.gate.mostra y envía su versione_piano.',
    ],
    'motivo_non_modificabile' => [
        'title' => 'Motivo no modificable',
        'detail' => 'El motivo se añade una sola vez, y solo a un cambio hecho por delegación que no tiene ninguno. Vuelve a leer la entrada con project.progetti.cronologia.elenca.',
    ],
    'piano_non_approvato' => [
        'title' => 'Plan no aprobado',
        'detail' => 'El plan todavía no está aprobado: se cambia directamente, sin una solicitud de cambio. Las solicitudes empiezan después de la primera línea base (project.progetti.piani-iniziali.elenca).',
    ],
    'richiesta_gia_decisa' => [
        'title' => 'Solicitud ya decidida',
        'detail' => 'La solicitud de cambio ya está decidida o retirada: no se decide otra vez. Vuelve a leerla con project.progetti.richieste.mostra.',
    ],
    'richiesta_non_applicabile' => [
        'title' => 'Solicitud que ya no se puede aplicar',
        'detail' => 'Un cambio de la solicitud ya no se puede aplicar al plan de hoy: no se ha escrito nada y la solicitud queda como está. pointer dice cuál. Quien gestiona el proyecto la retira y envía otra.',
    ],
    'progetto_chiuso' => [
        'title' => 'Proyecto cerrado',
        'detail' => 'El proyecto está cerrado: es de solo lectura. Reábrelo con project.progetti.chiusura.conferma.elimina para escribir en él.',
    ],
    'board_non_portabile' => [
        'title' => 'Tablero no transferible',
        'detail' => 'Este tablero no se puede llevar a Project: está en un área de Construcción o en la papelera. project.passaggi.board.elenca da el motivo de cada tablero. No repitas la misma solicitud.',
    ],
    'board_gia_portata' => [
        'title' => 'Tablero ya transferido',
        'detail' => 'Este tablero ya se llevó a Project y su proyecto sigue existiendo: ábrelo, o elimínalo y reabre el tablero antes de llevarlo de nuevo.',
    ],
    'board_cambiata' => [
        'title' => 'Tablero cambiado',
        'detail' => 'El tablero cambió después de la vista previa: vuelve a leer project.passaggi.anteprima.crea, revisa lo que se lleva y repite la petición con la nueva versione_board. No se escribió nada.',
    ],
    'progetto_modificato' => [
        'title' => 'Proyecto modificado',
        'detail' => 'Después del traspaso alguien escribió en el proyecto (incluso un comentario, un archivo o un enlace al CRM): el traspaso ya no se puede deshacer y no se escribió nada. Para quitarlo, elimina el proyecto.',
    ],
    'passaggio_annullato' => [
        'title' => 'Traspaso ya deshecho',
        'detail' => 'Este traspaso ya se deshizo: el proyecto ya no existe y el tablero volvió a estar como antes. No se escribió nada.',
    ],
    'documento_gia_creato' => [
        'title' => 'Documento ya creado',
        'detail' => 'Esta plantilla ya tiene su documento en el proyecto: vuelve a leer la lista con project.progetti.documenti.elenca y abre el que existe.',
    ],
    'documento_non_in_bozza' => [
        'title' => 'Documento no en borrador',
        'detail' => 'El documento no está en borrador o ya tiene una versión emitida: esta escritura no se admite. Vuelve a leerlo con project.progetti.documenti.mostra.',
    ],
    'documenti_cambiati' => [
        'title' => 'Documentos cambiados',
        'detail' => 'Los documentos de la fase no son los que leíste: se ha emitido o reabierto alguno. Vuelve a leer el gate con project.progetti.gate.mostra y decide de nuevo.',
    ],
    'versione_non_emessa' => [
        'title' => 'Versión no emitida',
        'detail' => 'El documento no tiene una versión emitida: un enlace solo comparte lo que está emitido. Emítelo con project.progetti.documenti.versioni.crea y vuelve a intentarlo.',
    ],
    'condivisione_non_ammessa' => [
        'title' => 'Compartir no permitido',
        'detail' => 'Los ajustes del workspace no admiten este enlace: vuelve a leerlos con project.impostazioni.mostra, o comparte el enlace solo con los miembros.',
    ],
    'link_non_valido' => [
        'title' => 'Enlace no válido',
        'detail' => 'Este enlace ya no es válido: puede haber caducado o haber sido revocado, o la dirección no es correcta. Pide un enlace nuevo a quien te lo envió.',
    ],
    'codice_errato' => [
        'title' => 'Código incorrecto',
        'detail' => 'El código no es el correcto. Comprueba las seis cifras que te comunicaron aparte e inténtalo de nuevo.',
    ],
    'troppi_tentativi' => [
        'title' => 'Demasiados intentos',
        'detail' => '{0} Demasiados códigos incorrectos para este enlace: inténtalo ahora.|{1} Demasiados códigos incorrectos para este enlace: inténtalo de nuevo en :secondi segundo.|[2,*] Demasiados códigos incorrectos para este enlace: inténtalo de nuevo en :secondi segundos.',
    ],
    'documento_gia_in_bozza' => [
        'title' => 'Documento ya en borrador',
        'detail' => 'El documento ya está en borrador: escribe en él. Vuelve a leerlo con project.progetti.documenti.mostra.',
    ],
    'chiusura_non_pronta' => [
        'title' => 'Cierre no preparado',
        'detail' => 'El proyecto todavía no se puede cerrar: manca dice qué puntos del cierre faltan.',
    ],
    'fuori_delega' => [
        'title' => 'Fuera de la delegación',
        'detail' => 'El plan está aprobado y este cambio supera la delegación del jefe de proyecto: no se ha escrito nada. motivi, cambi y effetto dicen por qué y cuánto. Para aplicarlo hace falta una solicitud de cambio a quien decide.',
    ],
    'piano_senza_date' => [
        'title' => 'Plan sin fecha de inicio',
        'detail' => 'Esta puerta aprueba el plan y el proyecto no tiene fecha de inicio: una línea base sin fechas no mide nada. Escribe inizio con project.progetti.modifica.',
    ],
    'approvatore_non_disponibile' => [
        'title' => 'Aprobador no disponible',
        'detail' => 'El contacto que debe aprobar ya no está (archivado o anonimizado) o ya no está vinculado: no se decide en nombre de quien no está. Vincula otro contacto con el rol de aprobador (board.schede.crm.crea), quitando antes el anterior, y repite la solicitud.',
    ],
    'approvatore_gia_indicato' => [
        'title' => 'Aprobador ya indicado',
        'detail' => 'El Gate ya tiene un contacto vinculado con el rol de aprobador: solo se admite uno. Quita el vínculo existente con board.schede.crm.elimina y luego vincula el nuevo.',
    ],
    'promemoria_gia_presente' => [
        'title' => 'Recordatorio ya existente',
        'detail' => 'Ya hay un recordatorio con esa antelación en este elemento para quien lo recibe: no se crea un segundo. Los que recibes o has creado los da el método de lista de la misma ruta; para cambiar uno, quítalo con el método de eliminación. No repitas la solicitud.',
    ],
    'lista_gia_esistente' => [
        'title' => 'Lista ya existente',
        'detail' => 'Esta tarjeta ya tiene su lista de tareas: no se crea una segunda. El id de la lista está en `lista_id`; también la encuentras con board.todo.liste.elenca y `scheda_id`.',
    ],
    'collegamento_circolare' => [
        'title' => 'Vínculo circular',
        'detail' => 'Esta escritura cerraría un ciclo: una tarjeta, o una fila de un plan, acabaría esperándose a sí misma, directamente o a través de otras. Elige otro vínculo, o quita antes el que cierra el ciclo.',
    ],
    'catena_troppo_lunga' => [
        'title' => 'Cadena de esperas demasiado larga',
        'detail' => 'Este vínculo alargaría más de 20 vínculos la cadena de tarjetas que se esperan una a otra, o la cadena es demasiado grande para comprobarse: acorta la cadena quitando un vínculo y repite.',
    ],
    'transizione_non_valida' => [
        'title' => 'Transición de estado no válida',
        'detail' => 'El estado pedido no se alcanza desde el estado en que está ahora el recurso: en un tablero, de activo se pasa a cerrado, de cerrado a activo o a papelera, y de la papelera a cerrado. Una negociación se mueve entre fases solo si está abierta y no archivada. Una conexión bancaria solo se sincroniza si está activa, y solo se renueva si su consentimiento está por renovar. Una tarea hecha se reabre con `board.todo.elementi.completamento.elimina` antes de cambiar su estado.',
    ],
    'cursore_scaduto' => [
        'title' => 'Cursor caducado',
        'detail' => 'Los eventos después de este punto ya no se pueden leer: vuelve a leerlo todo y empieza de nuevo desde el último evento.',
    ],
    'versione_scaduta' => [
        'title' => 'Versión caducada',
        'detail' => 'La versión es más antigua de 30 días: las tarjetas cambiadas desde entonces ya no se dan por partes. Vuelve a leer el tablero desde el principio y continúa desde la versión que te da.',
    ],
    'corpo_troppo_grande' => [
        'title' => 'Cuerpo demasiado grande',
        'detail' => 'El cuerpo de la solicitud supera el tamaño máximo aceptado.',
    ],
    'dati_non_validi' => [
        'title' => 'Datos no válidos',
        'detail' => 'Algunos valores no son válidos: los encuentras en errors, con lo que falla y dónde están.',
    ],
    'credenziali_non_valide' => [
        'title' => 'Credenciales no válidas',
        'detail' => 'El correo electrónico o la contraseña no son correctos.',
    ],
    'chiave_idempotenza_riusata' => [
        'title' => 'Clave de idempotencia reutilizada',
        'detail' => 'Esta Idempotency-Key ya se usó con un cuerpo distinto: para una solicitud nueva usa una clave nueva.',
    ],
    'chiave_gia_registrata' => [
        'title' => 'Clave ya registrada',
        'detail' => 'Esta clave pública ya está registrada, en esta versión o en una anterior: las versiones no cambian. Registra una clave nueva.',
    ],
    'proposta_non_valida' => [
        'title' => 'Propuesta no válida',
        'detail' => 'La propuesta no se ha aceptado: la firma o los datos no coinciden. No ha cambiado nada.',
    ],
    'proposta_scaduta' => [
        'title' => 'Propuesta caducada',
        'detail' => 'La propuesta ha caducado y ya no se ejecuta: el asistente puede hacer una nueva. No ha cambiado nada.',
    ],
    'proposta_scartata' => [
        'title' => 'Propuesta descartada',
        'detail' => 'La propuesta se descartó y no se ejecuta. Si aún hace falta, pídesela de nuevo al asistente.',
    ],
    'proposta_gia_decisa' => [
        'title' => 'Propuesta ya decidida',
        'detail' => 'La propuesta ya se ejecutó o falló: ya no se puede descartar. No ha cambiado nada.',
    ],
    'sospeso_dallo_staff' => [
        'title' => 'Suspensión del staff',
        'detail' => 'El asistente fue suspendido por el staff de Zeiras (o por el sistema): solo el staff puede levantar la suspensión. No ha cambiado nada. Los ajustes de Slack se pueden cambiar igualmente.',
    ],
    'persona_diversa' => [
        'title' => 'Propuesta de otra persona',
        'detail' => 'La propuesta es para otra persona: solo ella puede decir que sí. No ha cambiado nada.',
    ],
    'troppe_richieste' => [
        'title' => 'Demasiadas solicitudes',
        // Una scelta plurale sui secondi di Retry-After, che RendeProblemi riempie (T7.1, D19).
        'detail' => '{0} Demasiadas solicitudes en poco tiempo: vuelve a intentarlo ahora.|{1} Demasiadas solicitudes en poco tiempo: vuelve a intentarlo en :secondi segundo.|[2,*] Demasiadas solicitudes en poco tiempo: vuelve a intentarlo en :secondi segundos.',
    ],
    'troppi_codici_invito' => [
        'title' => 'Demasiados códigos de invitación',
        // Retry-After in secondi come troppe_richieste (#4166): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => '{0} Demasiados códigos de invitación incorrectos: inténtalo ahora.|{1} Demasiados códigos de invitación incorrectos para este correo o desde esta red: inténtalo de nuevo en :secondi segundo.|[2,*] Demasiados códigos de invitación incorrectos para este correo o desde esta red: inténtalo de nuevo en :secondi segundos.',
    ],
    'troppi_codici_collegamento' => [
        'title' => 'Demasiados códigos de vinculación',
        // Retry-After in secondi come troppi_codici_invito (#4288): il blocco dura 15 minuti dal quinto codice sbagliato.
        'detail' => '{0} Demasiados códigos de vinculación incorrectos: inténtalo ahora.|{1} Demasiados códigos de vinculación incorrectos: inténtalo de nuevo en :secondi segundo.|[2,*] Demasiados códigos de vinculación incorrectos: inténtalo de nuevo en :secondi segundos.',
    ],
    'errore_interno' => [
        'title' => 'Error interno',
        'detail' => 'Se ha producido un error inesperado y la solicitud no se ha completado: vuelve a intentarlo más tarde.',
    ],
    'servizio_non_disponibile' => [
        'title' => 'Servicio no disponible',
        'detail' => 'El servicio no está disponible temporalmente: vuelve a intentarlo más tarde.',
    ],
    'turnstile_non_disponibile' => [
        'title' => 'Comprobación de Turnstile no disponible',
        'detail' => 'La comprobación de Turnstile no se puede hacer ahora: repítela y vuelve a intentarlo dentro de poco.',
    ],
    'fatturazione_non_disponibile' => [
        'title' => 'Facturación no disponible',
        'detail' => 'La facturación vinculada al CRM no está disponible para este workspace: el programa no existe para su empresa. El método no ha escrito nada.',
    ],
    'fatturazione_gia_collegata' => [
        'title' => 'Facturación ya vinculada',
        'detail' => 'Este workspace ya tiene un programa de facturación vinculado. Desvincúlalo con crm.integrazioni.fatturazione.collegamento.elimina antes de vincular uno nuevo. El método no ha escrito nada.',
    ],
    'programma_non_raggiungibile' => [
        'title' => 'Programa de facturación no accesible',
        'detail' => 'El programa de facturación no responde o ha rechazado la solicitud: inténtalo de nuevo en breve. El método no ha escrito nada.',
    ],
    'banca_non_raggiungibile' => [
        'title' => 'Conexión bancaria no accesible',
        'detail' => 'El servicio que conecta el banco no responde o ha rechazado la solicitud: inténtalo de nuevo en breve. El método no ha escrito nada.',
    ],
    'fatturazione_non_collegata' => [
        'title' => 'Facturación no vinculada',
        'detail' => 'Este workspace no tiene un programa de facturación vinculado: vincúlalo con crm.integrazioni.fatturazione.autorizzazione.crea y crm.integrazioni.fatturazione.collegamento.crea. El método no ha escrito nada.',
    ],
    'fattura_gia_emessa' => [
        'title' => 'Factura ya emitida',
        'detail' => 'La factura de esta cuota o de esta compra ya se ha emitido, o se ha emitido la del otro (una compra y sus cuotas no se facturan dos veces). El número está en la cuota o en la compra. El método no ha escrito nada.',
    ],
    'slot_non_pieno' => [
        'title' => 'El horario no está completo',
        'detail' => 'Este horario todavía tiene plazas libres: no hace falta la lista de espera, se reserva directamente con io.prenotazioni.crea. El método no ha escrito nada.',
    ],
    'lista_chiusa' => [
        'title' => 'Lista de espera cerrada',
        'detail' => 'La lista de espera de este horario está cerrada: se cierra 2 horas antes del inicio. El método no ha escrito nada.',
    ],
    'gia_in_lista' => [
        'title' => 'Ya está en la lista de espera',
        'detail' => 'La persona ya está en la lista de espera de este horario. El método no ha escrito nada: vuelve a leer la entrada con io.attese.mostra.',
    ],
    'offerta_scaduta' => [
        'title' => 'Oferta caducada',
        'detail' => 'La oferta de la plaza ha caducado, o la plaza ya no se ofrece a esta entrada: ya no se puede confirmar. El método no ha escrito nada. Si la lista sigue abierta, la entrada espera la próxima plaza libre.',
    ],
    'nessun_destinatario' => [
        'title' => 'Sin destinatarios',
        'detail' => 'Este horario no tiene ninguna reserva confirmada: no hay a quién escribir. El método no ha escrito nada y el envío no cuenta en el límite diario.',
    ],
    'api_non_attiva' => [
        'title' => 'API no abierta',
        'detail' => 'La API de Zeiras no está abierta en este espacio de trabajo: no se pueden crear claves de servicio. La apertura la da el personal de Zeiras, no el espacio de trabajo. El método no ha escrito nada.',
    ],
    'ambito_non_consentito' => [
        'title' => 'Ámbito no permitido',
        'detail' => 'Esta clave de servicio no puede llamar a este método: solo abre las lecturas de los módulos de sus ámbitos. El método no ha escrito nada.',
        'varianti' => [
            'ambito_scrittura' => 'Esta clave no tiene el ámbito que necesita esta operación: hace falta :ambito. El método no ha escrito nada.',
            'ambito_lettura' => 'Esta clave no tiene el ámbito que necesita esta operación: hace falta :ambito.',
            'nessun_ambito' => 'Ningún ámbito de las claves de servicio abre esta operación: hace falta el acceso de una persona.',
        ],
    ],
    'ambito_non_concesso' => [
        'title' => 'Ámbito no concedido',
        'detail' => 'Esta clave no tiene el ámbito de esta aplicación: la clave del agente solo abre las aplicaciones de sus ámbitos. El método no ha escrito nada.',
    ],
    'chiave_gia_in_rotazione' => [
        'title' => 'Clave ya en rotación',
        'detail' => 'Esta clave ya se ha rotado: la nueva está en uso y la antigua solo vale hasta que caduque. El método no ha escrito nada.',
    ],
    'chiave_agente_gia_attiva' => [
        'title' => 'Este agente ya tiene una clave',
        'detail' => 'Este agente ya tiene una clave viva: solo tiene una, para todos sus proyectos. Para cambiarla se rota (`aiboard.agents.keys.rotation.crea`), o se revoca y se crea otra. El método no ha escrito nada.',
    ],
    'agente_con_sottoagenti' => [
        'title' => 'Este agente tiene subagentes',
        'detail' => 'Este agente tiene subagentes que responden ante él: no se elimina mientras existan. Primero se mueven (`aiboard.agents.modifica`, campo `risponde_a`) o se eliminan. El método no ha escrito nada.',
    ],
    'epic_con_figli_aperti' => [
        'title' => 'Este epic tiene hijos abiertos',
        'detail' => 'Este epic tiene trabajos hijos sin concluir (por hacer, en curso, en espera o bloqueados): no se archiva mientras existan. Primero se concluyen o se archivan. No se escribió nada.',
    ],
    'accesso_esistente' => [
        'title' => 'Acceso ya concedido',
        'detail' => 'Este agente ya tiene un acceso a este proyecto (o a esta board): se modifica el existente con `aiboard.agents.accesses.modifica`. El método no ha escrito nada.',
    ],
    'team_dell_agente_esistente' => [
        'title' => 'Equipo ya del agente',
        'detail' => 'El agente ya está en este equipo: no hace falta añadirlo. El método no ha escrito nada.',
    ],
    'team_principale_dell_agente' => [
        'title' => 'Equipo principal del agente',
        'detail' => 'Este es el equipo principal del agente: no se quita, porque el agente no se queda sin equipo. El equipo principal es aquel con el que nació el agente y no cambia; solo se quita un equipo añadido después. El método no ha escrito nada.',
    ],
    'team_incompleto' => [
        'title' => 'Equipo no listo',
        'detail' => 'Para encargar el objetivo el equipo debe estar activo y tener al menos una fase y un director. El método no ha escrito nada.',
    ],
    'incarico_esistente' => [
        'title' => 'Encargo ya abierto',
        'detail' => 'Este proyecto ya tiene un encargo sin terminar (ni `fatto` ni `passato`): se termina ese antes de encargar otro. El método no ha escrito nada.',
    ],
    'riferimento_esterno_diverso' => [
        'title' => 'Referencia externa ya usada con otro cuerpo',
        'detail' => 'Esta referencia externa ya pertenece a un recurso del workspace, creado con un cuerpo distinto de este: su id está en la respuesta, en `persona_id`, `acquisto_id` o `pagamento_id` según el recurso. No se ha escrito nada. Para la misma referencia reenvía el mismo cuerpo de antes (y obtienes el recurso tal como está ahora), o usa otra referencia.',
    ],
    'riferimento_esterno_chiuso' => [
        'title' => 'Referencia externa cerrada',
        'detail' => 'Esta referencia externa sigue ocupada por un recurso archivado o anonimizado: no se reutiliza y la respuesta no dice cuál. No se ha escrito nada. Usa otra referencia.',
    ],
    'abbonamento_sconosciuto' => [
        'title' => 'Suscripción desconocida',
        'detail' => 'Ninguna venta de este workspace lleva la suscripción externa indicada (o ninguna estaba en curso en la fecha del evento). No se ha escrito nada. Revisa `sistema` e `id`, o registra antes la venta con `abbonamento_esterno`.',
    ],
    'bozza_gia_aperta' => [
        'title' => 'Borrador ya abierto',
        'detail' => 'Este workspace ya tiene un borrador abierto de este tipo: su id está en `bozza_id`, un campo más del problema. Continúa con ese (filas y cabecera) y no abras otro. El método no escribió nada.',
    ],
];
