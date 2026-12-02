<?php

namespace App\Reports;

/**
 * Tabular result. Column types: text | money (grosze) | int | percent | date | datetime.
 * Several sections may be returned (e.g. matrix + net compensation).
 */
final class ReportResult
{
    /** @var array<int, array{title: ?string, columns: array<string, array{0:string,1:string}>, rows: array, totals: ?array}> */
    public array $sections = [];

    public array $notes = [];

    public array $summary = [];

    /** @param array<string, array{0:string,1:string}> $columns key => [label, type] */
    public function section(?string $title, array $columns, iterable $rows, ?array $totals = null): self
    {
        $this->sections[] = ['title' => $title, 'columns' => $columns, 'rows' => is_array($rows) ? $rows : iterator_to_array($rows), 'totals' => $totals];

        return $this;
    }

    public function note(string $text): self
    {
        $this->notes[] = $text;

        return $this;
    }

    /** Key figures shown above the tables: [label => [value, type]] */
    public function summary(string $label, mixed $value, string $type = 'text'): self
    {
        $this->summary[$label] = [$value, $type];

        return $this;
    }

    public static function totals(array $rows, array $keys, array $base = []): array
    {
        $t = $base;
        foreach ($keys as $k) {
            $t[$k] = array_sum(array_map(fn ($r) => (int) ($r[$k] ?? 0), $rows));
        }

        return $t;
    }
}
