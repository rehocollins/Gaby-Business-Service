<?php

namespace App\Domain\Catalog;

use Illuminate\Support\Collection;

/** Calculs sur l'arbre complet des catégories, à partir des lignes déjà lues. */
final class CategoryTree
{
    public const MAX_LEVELS = 3;

    /** @var array<int, object> */
    private array $nodes = [];

    /** @var array<int, list<int>> parent (0 : niveau 1) => enfants, dans l'ordre d'affichage */
    private array $children = [];

    /** @param Collection<int, object> $rows */
    public function __construct(Collection $rows)
    {
        foreach ($rows->sortBy([['position', 'asc'], ['name', 'asc'], ['id', 'asc']]) as $row) {
            $this->nodes[(int) $row->id] = $row;
            $this->children[(int) ($row->parent_id ?? 0)][] = (int) $row->id;
        }
    }

    public function get(?int $id): ?object
    {
        return $id === null ? null : ($this->nodes[$id] ?? null);
    }

    /** @return list<int> */
    public function childrenOf(?int $id): array
    {
        return $this->children[$id ?? 0] ?? [];
    }

    /** La catégorie et toutes ses descendantes. @return list<int> */
    public function branch(int $id): array
    {
        return [$id, ...array_merge([], ...array_map($this->branch(...), $this->childrenOf($id)))];
    }

    /** 1 pour une catégorie de niveau 1 ; 0 pour « aucune parente ». */
    public function level(?int $id): int
    {
        for ($level = 0; $id !== null && isset($this->nodes[$id]) && $level < 10; $level++) {
            $id = $this->nodes[$id]->parent_id === null ? null : (int) $this->nodes[$id]->parent_id;
        }

        return $level;
    }

    /** Nombre de niveaux occupés par la branche, la catégorie comprise. */
    public function height(int $id): int
    {
        return 1 + max([0, ...array_map($this->height(...), $this->childrenOf($id))]);
    }

    /** Une branche de cette hauteur tient-elle sous cette parente ? */
    public function fits(int $height, ?int $parentId): bool
    {
        return $this->level($parentId) + $height <= self::MAX_LEVELS;
    }

    /** « Maison › Cuisine » */
    public function path(int $id): string
    {
        $names = [];
        for ($i = 0; isset($this->nodes[$id]) && $i < 10; $i++) {
            array_unshift($names, $this->nodes[$id]->name);
            if ($this->nodes[$id]->parent_id === null) {
                break;
            }
            $id = (int) $this->nodes[$id]->parent_id;
        }

        return implode(' › ', $names);
    }

    /**
     * Toutes les catégories dans l'ordre de l'arbre.
     *
     * @return list<array{id: int, name: string, level: int, path: string}>
     */
    public function flat(?int $parent = null): array
    {
        $rows = [];
        foreach ($this->childrenOf($parent) as $id) {
            $rows[] = ['id' => $id, 'name' => $this->nodes[$id]->name, 'level' => $this->level($id), 'path' => $this->path($id)];
            array_push($rows, ...$this->flat($id));
        }

        return $rows;
    }
}
