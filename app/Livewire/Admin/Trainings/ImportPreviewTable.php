<?php

namespace App\Livewire\Admin\Trainings;

use App\Livewire\Concerns\WithCollectionTable;
use App\Services\TrainingImportService;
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
 * Tabel pratinjau Impor Data Pelatihan (tahap 2): baris valid per tab dan baris terkendala.
 * Sesi disimpan terenkripsi di server (UU PDP); NIK disamarkan pada tampilan.
 */
class ImportPreviewTable extends Component
{
    use WithCollectionTable;
    use WithPagination;

    public const TABS = [
        'all' => 'Semua Data Pelatihan',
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
        abort_unless(Gate::allows(HrisPermission::PELATIHAN_MANAGE), 403, 'Unauthorized.');
    }

    public function mount(): void
    {
        $this->perPage = $this->defaultPerPage();
    }

    #[On('import-preview-loaded')]
    public function load(string $token = '', string $tab = 'all'): void
    {
        $session = Str::isUuid($token) ? $this->ownedSession($token) : null;
        $this->token = $session !== null ? $token : '';
        $this->sessionCache = $session;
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

        return view('livewire.admin.trainings.import-preview-table', [
            'rows' => $rows,
            'loaded' => $session !== null,
            'title' => self::TABS[$this->tab],
            'isErrors' => $this->tab === 'errors',
            'failedCount' => count($session['errors'] ?? []),
            'perPageOptions' => $this->perPageOptions(),
        ]);
    }

    public function maskedNik(mixed $nik): string
    {
        $nik = trim((string) $nik);

        return $nik === '' ? '-' : (ctype_digit($nik) ? NikMasker::mask($nik) : $nik);
    }

    /** @return ?array<string, mixed> */
    private function session(): ?array
    {
        if ($this->sessionCache !== null) {
            return $this->sessionCache;
        }

        if ($this->token === '' || ! Str::isUuid($this->token)) {
            return null;
        }

        return $this->sessionCache = $this->ownedSession($this->token);
    }

    /** @return ?array<string, mixed> */
    private function ownedSession(string $token): ?array
    {
        $userId = auth()->id();
        if ($userId === null) {
            return null;
        }

        return app(TrainingImportService::class)->getOwnedPreviewSession($token, (int) $userId);
    }

    private function validTab(string $tab): string
    {
        return array_key_exists($tab, self::TABS) ? $tab : 'all';
    }

    /**
     * @param  array<string, mixed>  $session
     * @return Collection<int, array<string, mixed>>
     */
    private function filtered(array $session): Collection
    {
        if ($this->tab === 'errors') {
            $items = collect($session['errors'] ?? []);
        } elseif ($this->tab === 'all') {
            $errorRows = collect($session['errors'] ?? [])->map(fn (array $row): array => [
                ...$row,
                'action' => 'ERROR',
            ]);
            $items = collect($session['rows'] ?? [])
                ->concat($errorRows)
                ->sortBy(fn (array $row): int => (int) ($row['row'] ?? 0))
                ->values();
        } else {
            $items = collect($session['rows'] ?? []);
            if (isset(self::ACTIONS[$this->tab])) {
                $targetAction = self::ACTIONS[$this->tab];
                $items = $items->filter(fn (array $row) => ($row['action'] ?? '') === $targetAction);
            }
        }

        if (SearchTerms::tokens($this->search) === []) {
            return $items->values();
        }

        return $items->filter(function (array $row): bool {
            $haystacks = [
                (string) ($row['nik'] ?? ''),
                (string) ($row['nama'] ?? ''),
                (string) ($row['judul'] ?? ''),
                (string) ($row['sub_label'] ?? ''),
                (string) ($row['period_label'] ?? ''),
            ];

            if ($this->tab === 'errors' || ($row['action'] ?? '') === 'ERROR') {
                $haystacks[] = implode(' ', (array) ($row['errors'] ?? []));
            }

            return SearchTerms::matchesAll($this->search, $haystacks);
        })->values();
    }
}
