<?php

namespace App\Livewire\Concerns;

use App\Models\Position;
use App\Support\SearchTerms;
use Illuminate\Support\Collection;

/**
 * Pembantu bersama komponen Livewire tab Rekapitulasi (Pelatihan & Penilaian):
 * opsi tahun, filter RM Band berbasis konfigurasi Position, penyaringan baris karyawan, serta paginasi bernama.
 */
trait WithRecapHelpers
{
    use WithCollectionTable;

    protected function recapPageName(): string
    {
        return 'page';
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->normalisedPerPage();
        $this->resetPage($this->recapPageName());
    }

    /**
     * @param  list<int>  $availableYears
     * @return array<string, string>
     */
    protected function yearSelectOptions(array $availableYears): array
    {
        $options = [];
        foreach ($availableYears as $yr) {
            $options[(string) $yr] = (string) $yr;
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    protected function allRmSelectOptions(): array
    {
        $options = ['' => 'Semua RM Band'];
        foreach (array_merge(Position::KARPIM_RM_LEVELS, Position::KARPEL_RM_LEVELS) as $rm) {
            $options[$rm] = $rm;
        }

        return $options;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    protected function filterEmployeeRecapRows(Collection $rows, string $search): Collection
    {
        if (SearchTerms::tokens($search) === []) {
            return $rows;
        }

        return $rows->filter(fn (array $row): bool => SearchTerms::matchesAll($search, [
            $row['nama'] ?? '',
            $row['nik'] ?? '',
            $row['jabatan'] ?? '',
            $row['unit_kerja'] ?? '',
        ]))->values();
    }
}
