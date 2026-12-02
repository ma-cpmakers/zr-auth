<?php

namespace Zeiras\Auth\Testing\Finto;

/**
 * La forma ad albero delle righe di un piano (App\Project\Albero del backoffice, #4552): sorelle in ordine, codici WBS,
 * profondità e rami. Le righe sono quelle del finto, array per id: dopo un cambio se ne fa uno nuovo.
 */
final class AlberoDiProject
{
    /** @var array<string, list<array<string, mixed>>> padre ('' per le fasi) => figlie in ordine */
    private array $figlie = [];

    /** @var array<string, string> id => codice WBS, nell'ordine dell'albero */
    private array $codici = [];

    /** @param array<string, array<string, mixed>> $righe per id */
    public function __construct(private readonly array $righe)
    {
        foreach ($righe as $riga) {
            $this->figlie[$riga['padre_id'] ?? ''][] = $riga;
        }

        foreach ($this->figlie as &$sorelle) {
            usort($sorelle, fn (array $a, array $b) => [$a['posizione'], $a['id']] <=> [$b['posizione'], $b['id']]);
        }

        unset($sorelle);
        $this->numera('', '');
    }

    /** @return array<string, mixed>|null */
    public function riga(?string $id): ?array
    {
        return $id === null ? null : ($this->righe[$id] ?? null);
    }

    /** @return list<array<string, mixed>> le figlie in ordine; con `null`, le fasi */
    public function figlie(?string $padre): array
    {
        return $this->figlie[$padre ?? ''] ?? [];
    }

    public function haFiglie(string $id): bool
    {
        return isset($this->figlie[$id]);
    }

    /** @return list<string> gli id di tutto il piano, nell'ordine dell'albero */
    public function ordine(): array
    {
        return array_map(strval(...), array_keys($this->codici));
    }

    /** Il posto della riga fra le sorelle, da 1. */
    public function posto(string $id): int
    {
        return 1 + (int) array_search($id, array_column($this->figlie($this->righe[$id]['padre_id']), 'id'), true);
    }

    /** 1 per una fase. */
    public function livello(string $id): int
    {
        $livello = 1;

        while (($id = $this->righe[$id]['padre_id']) !== null) {
            $livello++;
        }

        return $livello;
    }

    /** I livelli del ramo che parte dalla riga: 1 per una foglia. */
    public function altezza(string $id): int
    {
        return 1 + max([0, ...array_map(fn (array $figlia) => $this->altezza($figlia['id']), $this->figlie($id))]);
    }

    /** @return list<array<string, mixed>> le righe sotto, a ogni livello, senza la riga stessa */
    public function discendenti(string $id): array
    {
        $sotto = [];

        foreach ($this->figlie($id) as $figlia) {
            array_push($sotto, $figlia, ...$this->discendenti($figlia['id']));
        }

        return $sotto;
    }

    /** Se la fase ha già un gate fra le figlie, oltre a `$tranne`. */
    public function haUnGate(string $fase, ?string $tranne = null): bool
    {
        foreach ($this->figlie($fase) as $figlia) {
            if ($figlia['tipo'] === 'gate' && $figlia['id'] !== $tranne) {
                return true;
            }
        }

        return false;
    }

    /** Il codice WBS di una riga. */
    public function codice(string $id): string
    {
        return $this->codici[$id];
    }

    private function numera(string $padre, string $codice): void
    {
        foreach ($this->figlie[$padre] ?? [] as $n => $riga) {
            $this->codici[$riga['id']] = ltrim($codice.'.'.($n + 1), '.');
            $this->numera($riga['id'], $this->codici[$riga['id']]);
        }
    }
}
