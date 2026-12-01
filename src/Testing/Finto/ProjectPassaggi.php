<?php

namespace Zeiras\Auth\Testing\Finto;

use Illuminate\Http\Client\Request;

/**
 * «Porta in Project» del backoffice finto (#4611, R-40, spec 08): project.passaggi.*. Qui c'è l'elenco delle board che si possono portare; il legame
 * di una board con un progetto sta in `$passaggiDiProject`, un'entrata per passaggio.
 */
trait ProjectPassaggi
{
    /** @var array<string, array<string, mixed>> i passaggi del finto, per id */
    private array $passaggiDiProject = [];

    /**
     * project.passaggi.board.elenca (PassaggiController::boardElenca): le board del workspace di ogni stato, per nome e poi per id, col primo motivo per cui
     * una non si porta: retrospettiva, gia_portata, cestino, edilizia, chiusa, sprint_attivo.
     *
     * @return array{int, array<string, mixed>}
     */
    private function elencaBoardPortabili(Request $richiesta): array
    {
        $chi = $this->conAppProject($richiesta, self::RUOLI_DI_PROJECT);
        $voci = [];

        foreach ($this->boards as $board) {
            if ($board['workspace'] !== $chi['workspace']) {
                continue;
            }

            $cartella = $this->cartelle[$board['cartella']] ?? null;
            $voci[] = [
                'id' => $board['id'], 'nome' => $board['nome'], 'area' => ['id' => $board['cartella'], 'nome' => $cartella['nome'] ?? ''], 'metodo' => $board['metodo'] ?? 'kanban',
                'schede_n' => $this->schedeDellaBoard($board['id']), 'aggiornata_il' => self::iso($board['aggiornata_il']), 'motivo' => $this->motivoDiUnaBoardPortabile($board, $cartella),
            ];
        }

        return $this->pagina($richiesta, 'project.passaggi.board.elenca', 'id', $voci, self::perNomeEId(...),
            fn (string $id) => isset($this->boards[$id]) ? self::perNomeEId($this->boards[$id]) : null);
    }

    /**
     * Il primo motivo che vale (App\Project\PortabilitaDelleBoard::motivi), o null se la board si porta.
     *
     * @param  array<string, mixed>  $board
     * @param  array<string, mixed>|null  $cartella
     */
    private function motivoDiUnaBoardPortabile(array $board, ?array $cartella): ?string
    {
        $retrospettiva = array_filter($this->sprint, fn (array $sprint) => ($sprint['retrospettiva_board'] ?? null) === $board['id']) !== [];
        $portata = array_filter($this->passaggiDiProject, fn (array $passaggio) => $passaggio['board_id'] === $board['id'] && $passaggio['annullato_il'] === null
            && isset($this->progettiDiProject[$passaggio['progetto_id']])) !== [];
        $conSprintAttivo = array_filter($this->sprint, fn (array $sprint) => $sprint['board'] === $board['id'] && $sprint['stato'] === 'attivo') !== [];

        return match (true) {
            $retrospettiva => 'retrospettiva',
            $portata => 'gia_portata',
            $board['stato'] === 'cestino' => 'cestino',
            ($cartella['settore'] ?? null) === 'edilizia' => 'edilizia',
            $board['stato'] === 'chiusa' => 'chiusa',
            $conSprintAttivo => 'sprint_attivo',
            default => null,
        };
    }
}
