<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * I link di condivisione di Project (#4590, zr-project R-26). Per ora il finto fa solo ciò che il resto del finto pretende da ogni
 * rotta di `project.progetti.{progetto}.*`: `project.progetti.link.modifica` passa dal controllo del progetto aperto (409 a progetto
 * chiuso, 404 se il progetto non c'è) e, non tenendo link, risponde 404 sul link.
 */
trait ProjectLink
{
    /** @return array{int, array<string, mixed>} */
    private function modificaLinkDiProject(Request $richiesta, string $progetto, string $link): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $this->progettoDelWorkspace($chi['workspace'], $progetto);

        throw new Problema('non_trovato');
    }
}
