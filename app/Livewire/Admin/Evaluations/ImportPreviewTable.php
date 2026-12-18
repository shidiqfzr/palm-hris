<?php

namespace App\Livewire\Admin\Evaluations;

use App\Livewire\Concerns\WithCollectionTable;
use App\Services\EvaluationImportService;
use App\Support\HrisPermission;
use App\Support\NikMasker;
use App\Support\SearchTerms;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tabel pratinjau Impor Data Penilaian & Asesmen (tahap 2): baris valid per tab dan baris terkendala.
 * Sesi disimpan terenkripsi di server (UU PDP); NIK disamarkan pada tampilan.
 */
class ImportPreviewTable extends Component
{
    use WithCollectionTable;
    use WithPagination;

    public const TABS = [
        'all' => 'Semua Data Penilaian & Asesmen',
        'updated' => 'Data Perubahan Atribut',
        'created' => 'Data Baru',
        'unchanged' => 'Data Tetap / Sudah Mutakhir',
        'errors' => 'Daftar Baris Terkendala',
    ];

    private const ACTIONS = ['updated' => 'UPDATE', 'created' => 'CREATE', 'unchanged' => 'UNCHANGED'];

    private const SEARCH_MAX_LENGTH = 100;

    #[Locked]
    public string $token = '';

    public string $tab = 'all';

    public string $search = '';

    public int $perPage = 25;

    /** @var ?array<string, mixed> */
    private ?array $sessionCache = null;

    public function boot(): void
    {
        abort_unless(Gate::allows(HrisPermission::PENILAIAN_MANAGE), 403, 'Unauthorized.');
    }

    public function mount(): void
    {
        $this->perPage = $this->defaultPerPage();
    }

    #[On('import-preview-loaded')]
    public function load(string $token = '', string $tab = 'all'): void
    {
        $this->token = Str::isUuid($token) && $this->ownedSession($token) !== null ? $token : '';
        $this->sessionCache = null;
        $this->tab = $this->validTab($tab);
        $this->search = '';
        $this->resetPage();
    }

    #[On('import-preview-tab')]
    public function setTab(string $tab = 'all'): void
    {
        $this->tab = $this->validTab($tab);
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, self::SEARCH_MAX_LENGTH);
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function render(): View
    {
        $this->tab = $this->validTab($this->tab);
        $this->perPage = $this->normalisedPerPage();

        $session = $this->session();
        $rows = $this->paginateCollection($session === null ? collect() : $this->filtered($session));

        return view('livewire.admin.evaluations.import-preview-table', [
            'rows' => $rows,
            'loaded' => $session !== null,
            'title' => self::TABS[$this->tab],
            'isErrors' => $this->tab === 'errors',
            'failedCount' => (int) ($session['summary']['failed_count'] ?? 0),
            'perPageOptions' => $this->perPageOptions(),
        ]);
    }

    public function maskedNik(mixed $nik): string
    {
        $nik = trim((string) $nik);

        return $nik === '' ? '-' : (ctype_digit($nik) ? NikMasker::mask($nik) : $nik);
    }

    private function validTab(string $tab): string
    {
        return array_key_exists($tab, self::TABS) ? $tab : 'all';
    }

    /** @return array<string, mixed>|null */
    private function session(): ?array
    {
        if ($this->token === '') {
            return null;
        }

        return $this->sessionCache ??= $this->ownedSession($this->token);
    }

    /** @return array<string, mixed>|null */
    private function ownedSession(string $token): ?array
    {
        $userId = auth()->id();
        if ($userId === null) {
            return null;
        }

        return app(EvaluationImportService::class)->getOwnedPreview($token, (int) $userId);
    }

    /**
     * @param  array<string, mixed>  $session
     * @return Collection<int, array<string, mixed>>
     */
    private function filtered(array $session): Collection
    {
        $rows = $this->tab === 'errors'
            ? collect($session['errors'] ?? [])
            : collect($session['rows'] ?? [])->when(
                isset(self::ACTIONS[$this->tab]),
                fn (Collection $all) => $all->where('action', self::ACTIONS[$this->tab])
            );

        if (SearchTerms::tokens($this->search) === []) {
            return $rows->values();
        }

        return $rows->filter(function (array $row): bool {
            $errors = is_array($row['errors'] ?? null) ? implode(' ', $row['errors']) : (string) ($row['errors'] ?? '');

            return SearchTerms::matchesAll($this->search, [
                $row['row'] ?? '',
                $row['nik'] ?? '',
                $row['nama'] ?? '',
                $row['period_label'] ?? '',
                $row['sub_label'] ?? '',
                $row['category_label'] ?? '',
                $row['rating_label'] ?? '',
                $errors,
            ]);
        })->values();
    }
}
