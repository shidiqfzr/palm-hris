<?php

namespace App\Services;

use App\Jobs\ProcessTrainingImportCommitJob;
use App\Models\Employee;
use App\Models\MasterAuditLog;
use App\Models\Position;
use App\Models\Training;
use App\Models\TrainingImportChange;
use App\Models\TrainingImportLog;
use App\Models\User;
use App\Services\Import\StreamingXlsxReader;
use App\Support\ImportBatchHelper;
use App\Support\NikMasker;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TrainingImportService
{
    public const ASYNC_THRESHOLD = 1000;

    private const ID_CHUNK_SIZE = 500;

    private const PIVOT_INSERT_CHUNK = 500;

    private const CHANGE_INSERT_CHUNK = 500;

    private const STAGING_DIR = 'imports/trainings';

    private const CACHE_PREVIEW_PREFIX = 'training_import:';

    private const CACHE_FAILED_PREFIX = 'training_import_failed:';

    private const CACHE_REPORT_PREFIX = 'training_import_report:';

    private const CACHE_JOB_PREFIX = 'training_import_job:';

    private const COMMIT_LOCK_PREFIX = 'training_import_commit_lock:';

    private const CACHE_TTL_MINUTES = 120;

    private const INDONESIAN_MONTHS = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'agt' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nov' => 11, 'nopember' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const DIFF_LABELS = [
        'judul' => 'Judul Pelatihan',
        'jenis' => 'Jenis Pelatihan',
        'metode' => 'Metode',
        'kategori_pembelajaran' => 'Model Pembelajaran (70-20-10)',
        'bidang_pelatihan' => 'Bidang Pelatihan',
        'lokasi_pelatihan' => 'Lokasi Pelatihan',
        'penyelenggara' => 'Penyelenggara',
        'pembebanan' => 'Pembebanan Biaya',
        'rkap_sumber' => 'Pos RKAP',
        'kategori_program' => 'Kategori Program',
        'klasifikasi_sertifikasi' => 'Klasifikasi Sertifikasi',
        'tanggal_mulai' => 'Tanggal Mulai',
        'tanggal_akhir' => 'Tanggal Akhir',
        'jumlah_hari' => 'Hari Belajar Efektif',
        'jam_belajar_per_hari' => 'Jam Belajar per Hari',
        'biaya_pelatihan' => 'Biaya Pelatihan Peserta',
        'biaya_tiket' => 'Biaya Tiket Peserta',
        'nomor_surat' => 'Nomor Surat',
        'tanggal_surat' => 'Tanggal Surat',
        'keterangan' => 'Keterangan',
    ];

    public function __construct(
        private ?TrainingService $trainingService = null,
        private ?EvaluationPositionResolver $positionResolver = null,
        private ?StreamingXlsxReader $xlsxReader = null,
    ) {
        $this->trainingService ??= app(TrainingService::class);
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
        $this->xlsxReader ??= new StreamingXlsxReader;
    }

    /**
     * Membaca berkas Excel (Template Baku atau Format Diklat Holding 30 kolom),
     * menganalisis diff terhadap basis data, dan menyimpan pratinjau terenkripsi (UU PDP).
     *
     * @return array<string, mixed>
     */
    public function preview(UploadedFile $file, ?User $actor = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $token = (string) Str::uuid();
        $relativePath = self::STAGING_DIR.'/'.$token.'.xlsx';

        Storage::disk('local')->makeDirectory(self::STAGING_DIR);
        $fullPath = Storage::disk('local')->path($relativePath);
        copy($file->getRealPath(), $fullPath);
        $sha256 = hash_file('sha256', $fullPath) ?: '';
        $fileSize = (int) (filesize($fullPath) ?: $file->getSize() ?: 0);

        $parsed = $this->parseFile($fullPath);
        $analyzed = $this->analyzeDiffs($parsed);

        $userId = $actor?->id ?? auth()->id();
        $ttl = now()->addMinutes(self::CACHE_TTL_MINUTES);

        $sessionPayload = [
            'user_id' => $userId,
            'path' => $relativePath,
            'sha256' => $sha256,
            'original_name' => $file->getClientOriginalName(),
            'file_size' => $fileSize,
            'format' => $parsed['format'],
            'summary' => $analyzed['summary'],
            'rows' => $analyzed['rows'],
            'errors' => $analyzed['errors'],
        ];

        Cache::put(
            self::CACHE_PREVIEW_PREFIX.$token,
            Crypt::encryptString(json_encode($sessionPayload, JSON_THROW_ON_ERROR)),
            $ttl
        );

        Cache::put(
            self::CACHE_FAILED_PREFIX.$token,
            Crypt::encryptString(json_encode([
                'user_id' => $userId,
                'errors' => $analyzed['errors'],
            ], JSON_THROW_ON_ERROR)),
            $ttl
        );

        return [
            'token' => $token,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $fileSize,
            'summary' => $analyzed['summary'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnedPreviewSession(string $token, int $userId): ?array
    {
        return $this->readOwnedEncryptedCache(self::CACHE_PREVIEW_PREFIX.$token, $userId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnedFailedRows(string $token, int $userId): ?array
    {
        return $this->readOwnedEncryptedCache(self::CACHE_FAILED_PREFIX.$token, $userId);
    }

    public function hasOwnedFailedRows(string $token, int $userId): bool
    {
        return $this->getOwnedFailedRows($token, $userId) !== null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnedReport(string $token, int $userId): ?array
    {
        return $this->readOwnedEncryptedCache(self::CACHE_REPORT_PREFIX.$token, $userId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnedJobStatus(string $token, int $userId): ?array
    {
        return $this->readOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId);
    }

    /**
     * Memulai proses simpan: mengeksekusi langsung untuk volume wajar atau mendelegasikan
     * ke antrean latar belakang (Hybrid Execution) bila melebihi ambang baris dan antrean asinkron aktif.
     *
     * @return array<string, mixed>
     */
    public function startCommit(string $token, ?User $actor = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $user = $actor ?? auth()->user();
        $userId = (int) ($user?->id ?? 0);
        $session = $this->getOwnedPreviewSession($token, $userId);

        if ($session === null) {
            throw new \RuntimeException('Sesi pratinjau impor tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang berkas.');
        }

        $relativePath = (string) ($session['path'] ?? '');
        if ($relativePath === '' || ! Storage::disk('local')->exists($relativePath)) {
            throw new \RuntimeException('Berkas spreadsheet sementara sudah kedaluwarsa. Silakan unggah ulang berkas.');
        }

        $fullPath = Storage::disk('local')->path($relativePath);
        if ((hash_file('sha256', $fullPath) ?: '') !== (string) ($session['sha256'] ?? '')) {
            throw new \RuntimeException('Berkas berubah sejak pratinjau. Silakan unggah ulang berkas.');
        }

        $actionableCount = count(array_filter(
            (array) ($session['rows'] ?? []),
            static fn (array $row): bool => in_array($row['action'] ?? '', ['CREATE', 'UPDATE'], true),
        ));

        if ($actionableCount === 0) {
            throw new \RuntimeException('Tidak ada data baru atau perubahan untuk disimpan.');
        }

        if ($actionableCount > self::ASYNC_THRESHOLD && config('queue.default') !== 'sync') {
            $message = 'Menyimpan '.number_format($actionableCount).' data kepesertaan pelatihan di antrean latar belakang...';
            $this->writeOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId, [
                'status' => 'processing',
                'progress' => 15,
                'message' => $message,
                'type' => 'commit',
            ]);

            ProcessTrainingImportCommitJob::dispatch($token, $user?->id);

            return [
                'is_async' => true,
                'status' => 'processing',
                'token' => $token,
                'message' => $message,
            ];
        }

        $result = $this->executeCommit($token, $user, $session);

        return array_merge($result, ['is_async' => false]);
    }

    /**
     * Menjalankan komit dari worker antrean maupun fallback sinkron secara idempoten.
     *
     * @return array<string, mixed>
     */
    public function processCommitJob(string $token, ?User $actor = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $user = $actor ?? auth()->user();
        $userId = (int) ($user?->id ?? 0);

        $existingStatus = $this->getOwnedJobStatus($token, $userId);
        if (($existingStatus['status'] ?? null) === 'completed') {
            return $existingStatus;
        }

        $lock = Cache::lock(self::COMMIT_LOCK_PREFIX.$token, 300);
        if (! $lock->get()) {
            return $this->getOwnedJobStatus($token, $userId) ?? [
                'status' => 'processing',
                'progress' => 50,
                'message' => 'Penyimpanan data pelatihan sedang diproses...',
                'type' => 'commit',
            ];
        }

        try {
            $currentStatus = $this->getOwnedJobStatus($token, $userId);
            if (($currentStatus['status'] ?? null) === 'completed') {
                return $currentStatus;
            }

            $this->writeOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId, [
                'status' => 'processing',
                'progress' => 45,
                'message' => 'Menyimpan program pelatihan dan kepesertaan secara atomik...',
                'type' => 'commit',
            ]);

            $summary = $this->executeCommit($token, $user);

            $completedPayload = [
                'status' => 'completed',
                'progress' => 100,
                'message' => 'Impor pelatihan selesai disimpan.',
                'type' => 'commit',
                'batch_url' => $summary['batch_url'],
                'summary' => $summary,
            ];
            $this->writeOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId, $completedPayload);

            return $completedPayload;
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            $failedPayload = [
                'status' => 'failed',
                'progress' => 100,
                'type' => 'commit',
                'error' => $e->getMessage(),
            ];
            $this->writeOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId, $failedPayload);

            return $failedPayload;
        } catch (\Throwable $e) {
            report($e);

            $failedPayload = [
                'status' => 'failed',
                'progress' => 100,
                'type' => 'commit',
                'error' => 'Terjadi kesalahan saat menyimpan data impor pelatihan. Silakan coba lagi.',
            ];
            $this->writeOwnedEncryptedCache(self::CACHE_JOB_PREFIX.$token, $userId, $failedPayload);

            return $failedPayload;
        } finally {
            $lock->release();
        }
    }

    /**
     * Fail-Safe SLA: menjalankan komit secara sinkron jika worker antrean belum merespons.
     *
     * @return array<string, mixed>
     */
    public function fallbackToSync(string $token, ?User $actor = null): array
    {
        return $this->processCommitJob($token, $actor);
    }

    /**
     * Menyimpan hasil pratinjau secara atomik ke tabel `trainings` dan `employee_training`.
     *
     * @return array<string, mixed>
     */
    public function commit(string $token, ?User $actor = null): array
    {
        return $this->executeCommit($token, $actor);
    }

    /**
     * Eksekusi penyimpanan massal berbasis himpunan (bulk insert & preload) dalam satu transaksi atomik.
     *
     * @param  array<string, mixed>|null  $preloadedSession
     * @return array<string, mixed>
     */
    public function executeCommit(string $token, ?User $actor = null, ?array $preloadedSession = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $user = $actor ?? auth()->user();
        $userId = (int) ($user?->id ?? 0);
        $session = $preloadedSession ?? $this->getOwnedPreviewSession($token, $userId);

        if ($session === null) {
            throw new \RuntimeException('Sesi pratinjau impor tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang berkas.');
        }

        $relativePath = (string) ($session['path'] ?? '');
        if ($relativePath === '' || ! Storage::disk('local')->exists($relativePath)) {
            throw new \RuntimeException('Berkas spreadsheet sementara sudah kedaluwarsa. Silakan unggah ulang berkas.');
        }

        $fullPath = Storage::disk('local')->path($relativePath);
        if ((hash_file('sha256', $fullPath) ?: '') !== (string) ($session['sha256'] ?? '')) {
            throw new \RuntimeException('Berkas berubah sejak pratinjau. Silakan unggah ulang berkas.');
        }

        $rows = array_values(array_filter(
            (array) ($session['rows'] ?? []),
            fn (array $row): bool => in_array($row['action'] ?? '', ['CREATE', 'UPDATE'], true)
        ));

        if ($rows === []) {
            throw new \RuntimeException('Tidak ada data baru atau perubahan untuk disimpan.');
        }

        $niks = array_values(array_unique(array_filter(array_column($rows, 'nik'))));
        $histories = $this->positionResolver->preloadHistoriesForNiks($niks);
        $employees = $this->loadEmployeesByNiks($niks);

        $result = DB::transaction(function () use ($token, $session, $user, $rows, $histories, $employees): array {
            $now = now()->format('Y-m-d H:i:s');

            $log = TrainingImportLog::create([
                'token' => $token,
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? 'Pengelola SDM',
                'file_name' => (string) ($session['original_name'] ?? 'pelatihan.xlsx'),
                'file_size' => (int) ($session['file_size'] ?? 0),
                'file_sha256' => (string) ($session['sha256'] ?? ''),
                'format_detected' => (string) ($session['format'] ?? 'template'),
                'status' => TrainingImportLog::STATUS_COMPLETED,
                'unchanged_count' => (int) ($session['summary']['unchanged'] ?? 0),
                'skipped_count' => (int) ($session['summary']['skipped'] ?? 0),
                'normalizations_count' => (int) ($session['summary']['warning_count'] ?? 0),
                'committed_at' => now(),
                'metadata' => [
                    'total_rows' => (int) ($session['summary']['total_processed'] ?? (count($rows) + (int) ($session['summary']['unchanged'] ?? 0) + (int) ($session['summary']['skipped'] ?? 0))),
                    'errors' => ImportBatchHelper::sanitizeSkippedRows((array) ($session['errors'] ?? [])),
                ],
            ]);

            $grouped = [];
            $startDates = [];
            foreach ($rows as $row) {
                $grouped[$row['program_key']][] = $row;
                $start = $row['training_data']['tanggal_mulai'] ?? null;
                if (is_string($start) && $start !== '') {
                    $startDates[] = $start;
                }
            }

            $existingTrainings = $startDates !== []
                ? Training::query()
                    ->whereDate('tanggal_mulai', '>=', min($startDates))
                    ->whereDate('tanggal_mulai', '<=', max($startDates))
                    ->get()
                : collect();
            $trainingIndex = $this->indexTrainings($existingTrainings);

            $trainingsCreated = 0;
            $trainingsUpdated = 0;
            $participantsCreated = 0;
            $participantsUpdated = 0;

            /** @var array<int, Training> $affectedTrainings */
            $affectedTrainings = [];
            /** @var array<int, array{action: string, before: ?array<string, mixed>}> $trainingMetaById */
            $trainingMetaById = [];
            /** @var list<array{0: Training, 1: list<array<string, mixed>>}> $groupEntries */
            $groupEntries = [];
            /** @var list<array<string, mixed>> $changeInsertBuffer */
            $changeInsertBuffer = [];

            foreach ($grouped as $groupRows) {
                $first = $groupRows[0];
                $trainingPayload = $first['training_data'];

                $existingTraining = $this->findMatchingTrainingInIndex($trainingPayload, $trainingIndex);
                $trainingAction = $existingTraining ? 'update' : 'create';
                $beforeTraining = $existingTraining ? $this->extractTrainingSnapshot($existingTraining) : null;

                if ($existingTraining === null) {
                    $training = Training::create($trainingPayload + [
                        'biaya_tiket_peserta' => 0,
                        'biaya_pelatihan' => 0,
                        'jumlah_man_hours' => 0,
                    ]);
                    $trainingsCreated++;
                    $trainingIndex = $this->registerTrainingInIndex($trainingIndex, $training, allowVendorFallback: false);
                } else {
                    $training = $existingTraining;
                    $dirtyUpdates = $this->computeTrainingUpdates($training, $trainingPayload);
                    if ($dirtyUpdates !== []) {
                        $training->fill($dirtyUpdates)->save();
                        $trainingsUpdated++;
                    }
                }

                $trainingMetaById[$training->id] = [
                    'action' => $trainingAction,
                    'before' => $beforeTraining,
                ];
                $affectedTrainings[$training->id] = $training;
                $groupEntries[] = [$training, $groupRows];
            }

            $affectedTrainingIds = array_keys($affectedTrainings);
            $existingPivots = $this->preloadPivotRowsByTrainingIds($affectedTrainingIds);

            $pivotsToInsert = [];
            $queuedInsertKeys = [];
            /** @var array<int, array<string, mixed>> $pivotsToUpdate */
            $pivotsToUpdate = [];
            /** @var array<string, array{jabatan: ?string, unit_kerja: ?string, rm_level: ?string}> $snapshotCache */
            $snapshotCache = [];
            /** @var array<string, array{training_id: int, nik: string, action: string, before: ?array<string, mixed>}> $pendingParticipantChanges */
            $pendingParticipantChanges = [];

            foreach ($groupEntries as [$training, $groupRows]) {
                $defaultDays = $training->effective_days;
                $defaultHours = (int) ($training->jam_belajar_per_hari ?? 0);
                $startDateStr = $training->tanggal_mulai?->format('Y-m-d') ?? '';

                foreach ($groupRows as $row) {
                    $nik = (string) $row['nik'];
                    $pairKey = $training->id.'|'.$nik;
                    $snapshotKey = $nik.'|'.$startDateStr;

                    $snapshot = $snapshotCache[$snapshotKey] ??= $this->trainingService->resolveParticipantSnapshot(
                        $nik,
                        $training->tanggal_mulai,
                        $histories,
                        $employees->get($nik)
                    );

                    $pData = $row['participant_data'];
                    $existingPivot = $existingPivots[$pairKey] ?? null;

                    $pivotDays = ($pData['jumlah_hari'] ?? null) !== null && (int) $pData['jumlah_hari'] !== $defaultDays
                        ? (int) $pData['jumlah_hari']
                        : null;
                    $pivotHours = ($pData['jam_belajar_per_hari'] ?? null) !== null && (int) $pData['jam_belajar_per_hari'] !== $defaultHours
                        ? (int) $pData['jam_belajar_per_hari']
                        : null;

                    $pivotTicket = array_key_exists('biaya_tiket', $pData) && $pData['biaya_tiket'] !== null
                        ? (int) $pData['biaya_tiket']
                        : ($existingPivot !== null ? $existingPivot['biaya_tiket'] : null);
                    $pivotCost = array_key_exists('biaya_pelatihan', $pData) && $pData['biaya_pelatihan'] !== null
                        ? (int) $pData['biaya_pelatihan']
                        : ($existingPivot !== null ? $existingPivot['biaya_pelatihan'] : null);

                    $pivotUpdateData = [
                        'jabatan' => $snapshot['jabatan'],
                        'unit_kerja' => $snapshot['unit_kerja'],
                        'rm_level' => $snapshot['rm_level'],
                        'biaya_tiket' => $pivotTicket,
                        'biaya_pelatihan' => $pivotCost,
                        'jumlah_hari' => $pivotDays,
                        'jam_belajar_per_hari' => $pivotHours,
                        'nomor_sertifikat' => $pData['nomor_sertifikat'] ?? null,
                        'tanggal_sertifikat' => $pData['tanggal_sertifikat'] ?? null,
                        'berlaku_hingga' => $pData['berlaku_hingga'] ?? null,
                    ];

                    if ($existingPivot === null) {
                        $pivotInsertRow = [
                            'employee_nik' => $nik,
                            'training_id' => $training->id,
                            'sertifikat' => null,
                            'jabatan' => $pivotUpdateData['jabatan'],
                            'unit_kerja' => $pivotUpdateData['unit_kerja'],
                            'rm_level' => $pivotUpdateData['rm_level'],
                            'biaya_tiket' => $pivotUpdateData['biaya_tiket'],
                            'biaya_pelatihan' => $pivotUpdateData['biaya_pelatihan'],
                            'jumlah_hari' => $pivotUpdateData['jumlah_hari'],
                            'jam_belajar_per_hari' => $pivotUpdateData['jam_belajar_per_hari'],
                            'nomor_sertifikat' => $pivotUpdateData['nomor_sertifikat'],
                            'tanggal_sertifikat' => $pivotUpdateData['tanggal_sertifikat'],
                            'berlaku_hingga' => $pivotUpdateData['berlaku_hingga'],
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        if (isset($queuedInsertKeys[$pairKey])) {
                            $pivotsToInsert[$queuedInsertKeys[$pairKey]] = $pivotInsertRow;
                        } else {
                            $queuedInsertKeys[$pairKey] = count($pivotsToInsert);
                            $pivotsToInsert[] = $pivotInsertRow;
                            $participantsCreated++;
                        }

                        $pendingParticipantChanges[$pairKey] = [
                            'training_id' => $training->id,
                            'nik' => $nik,
                            'action' => 'create',
                            'before' => null,
                        ];
                    } else {
                        $pivotId = (int) $existingPivot['id'];
                        $pivotsToUpdate[$pivotId] = [
                            'id' => $pivotId,
                            'employee_nik' => $existingPivot['employee_nik'] ?? $nik,
                            'training_id' => $existingPivot['training_id'] ?? $training->id,
                            'sertifikat' => $existingPivot['sertifikat'] ?? null,
                            'jabatan' => $pivotUpdateData['jabatan'],
                            'unit_kerja' => $pivotUpdateData['unit_kerja'],
                            'rm_level' => $pivotUpdateData['rm_level'],
                            'biaya_tiket' => $pivotUpdateData['biaya_tiket'],
                            'biaya_pelatihan' => $pivotUpdateData['biaya_pelatihan'],
                            'jumlah_hari' => $pivotUpdateData['jumlah_hari'],
                            'jam_belajar_per_hari' => $pivotUpdateData['jam_belajar_per_hari'],
                            'nomor_sertifikat' => $pivotUpdateData['nomor_sertifikat'],
                            'tanggal_sertifikat' => $pivotUpdateData['tanggal_sertifikat'],
                            'berlaku_hingga' => $pivotUpdateData['berlaku_hingga'],
                            'created_at' => $existingPivot['created_at'] ?? $now,
                            'updated_at' => $now,
                        ];

                        if (! isset($pendingParticipantChanges[$pairKey])) {
                            $participantsUpdated++;
                            $pendingParticipantChanges[$pairKey] = [
                                'training_id' => $training->id,
                                'nik' => $nik,
                                'action' => 'update',
                                'before' => $existingPivot,
                            ];
                        }

                        $existingPivots[$pairKey] = array_merge($existingPivot, $pivotUpdateData);
                    }
                }
            }

            foreach (array_chunk(array_values($pivotsToUpdate), self::PIVOT_INSERT_CHUNK) as $chunk) {
                DB::table('employee_training')->upsert(
                    $chunk,
                    ['id'],
                    [
                        'jabatan',
                        'unit_kerja',
                        'rm_level',
                        'biaya_tiket',
                        'biaya_pelatihan',
                        'jumlah_hari',
                        'jam_belajar_per_hari',
                        'nomor_sertifikat',
                        'tanggal_sertifikat',
                        'berlaku_hingga',
                        'updated_at',
                    ]
                );
            }

            foreach (array_chunk($pivotsToInsert, self::PIVOT_INSERT_CHUNK) as $chunk) {
                DB::table('employee_training')->insert($chunk);
            }

            // Baca ulang seluruh pivot terdampak sekaligus dalam potongan untuk fingerprint & kalkulasi Man Hours/biaya.
            $refreshedPivots = $this->preloadPivotRowsByTrainingIds($affectedTrainingIds);

            $this->recalculateTrainingsFromPivotRows($affectedTrainings, $refreshedPivots);

            foreach ($trainingMetaById as $trainingId => $meta) {
                $training = $affectedTrainings[$trainingId];
                $afterTraining = $this->extractTrainingSnapshot($training);
                if ($meta['action'] === 'create' || $meta['before'] !== $afterTraining) {
                    $changeInsertBuffer[] = [
                        'import_log_id' => $log->id,
                        'entity_type' => TrainingImportChange::TYPE_TRAINING,
                        'entity_id' => $training->id,
                        'training_id' => $training->id,
                        'employee_nik' => null,
                        'action' => $meta['action'],
                        'before_payload' => $meta['action'] === 'update'
                            ? Crypt::encryptString(json_encode($meta['before'], JSON_THROW_ON_ERROR))
                            : null,
                        'after_fingerprint' => hash('sha256', json_encode($afterTraining, JSON_THROW_ON_ERROR)),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach ($pendingParticipantChanges as $pairKey => $pending) {
                $afterPivot = $refreshedPivots[$pairKey] ?? [];
                $changeInsertBuffer[] = [
                    'import_log_id' => $log->id,
                    'entity_type' => TrainingImportChange::TYPE_PARTICIPANT,
                    'entity_id' => $afterPivot['id'] ?? null,
                    'training_id' => $pending['training_id'],
                    'employee_nik' => $pending['nik'],
                    'action' => $pending['action'],
                    'before_payload' => $pending['action'] === 'update' && $pending['before'] !== null
                        ? Crypt::encryptString(json_encode($pending['before'], JSON_THROW_ON_ERROR))
                        : null,
                    'after_fingerprint' => hash('sha256', json_encode($this->participantFingerprintPayload($afterPivot), JSON_THROW_ON_ERROR)),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($changeInsertBuffer, self::CHANGE_INSERT_CHUNK) as $changeChunk) {
                DB::table('training_import_changes')->insert($changeChunk);
            }

            $log->update([
                'trainings_created' => $trainingsCreated,
                'trainings_updated' => $trainingsUpdated,
                'participants_created' => $participantsCreated,
                'participants_updated' => $participantsUpdated,
            ]);

            MasterAuditLog::record(
                $user,
                'training.imported',
                'training_import',
                $log->id,
                'Impor Pelatihan #'.$log->id.' ('.$log->file_name.')',
                null,
                [
                    'pelatihan_dibuat' => $trainingsCreated,
                    'pelatihan_diperbarui' => $trainingsUpdated,
                    'peserta_ditambahkan' => $participantsCreated,
                    'peserta_diperbarui' => $participantsUpdated,
                    'jumlah_baris' => count($rows),
                ]
            );

            return [
                'log_id' => $log->id,
                'created' => $participantsCreated,
                'updated' => $participantsUpdated,
                'unchanged' => (int) ($session['summary']['unchanged'] ?? 0),
                'skipped' => (int) ($session['summary']['skipped'] ?? 0),
                'trainings_created' => $trainingsCreated,
                'trainings_updated' => $trainingsUpdated,
                'participants_created' => $participantsCreated,
                'participants_updated' => $participantsUpdated,
                'programs_saved' => $trainingsCreated + $trainingsUpdated,
                'participants_saved' => $participantsCreated + $participantsUpdated,
                'batch_url' => route('admin.trainings.import.batches.index'),
            ];
        });

        $reportPayload = [
            'user_id' => $userId,
            'file_name' => $session['original_name'],
            'format_label' => $session['summary']['format_label'] ?? '',
            'committed_at' => now()->format('d/m/Y H:i:s'),
            'actor' => $user?->name ?? 'Pengelola SDM',
            'summary' => $result,
            'errors' => $session['errors'] ?? [],
        ];

        Cache::put(
            self::CACHE_REPORT_PREFIX.$token,
            Crypt::encryptString(json_encode($reportPayload, JSON_THROW_ON_ERROR)),
            now()->addMinutes(self::CACHE_TTL_MINUTES)
        );

        Cache::forget(self::CACHE_PREVIEW_PREFIX.$token);
        Storage::disk('local')->delete($relativePath);

        return $result;
    }

    /**
     * Memeriksa kesiapan pembatalan batch impor sebelum dialog konfirmasi dibuka.
     *
     * @return array{ready: bool, total: int, conflicts: int}
     */
    public function rollbackReadiness(TrainingImportLog $log): array
    {
        $changes = $log->changes()->get();
        $conflicts = $changes->isNotEmpty() ? $this->countRollbackConflicts($changes) : 0;

        return [
            'ready' => $changes->isNotEmpty() && $conflicts === 0,
            'total' => (int) ($log->participants_created + $log->participants_updated),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Membatalkan batch impor pelatihan dalam jendela 7 hari secara atomik.
     *
     * @return array{deleted: int, restored: int}
     */
    public function rollback(TrainingImportLog $log, User $actor, string $reason, ?string $confirmation = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $cleanReason = trim($reason);
        if (mb_strlen($cleanReason) < 10 || mb_strlen($cleanReason) > 500) {
            throw new \RuntimeException('Alasan pembatalan wajib diisi 10 sampai 500 karakter.');
        }

        $affectedParticipants = (int) ($log->participants_created + $log->participants_updated);
        if (ImportBatchHelper::requiresTypedConfirmation($affectedParticipants)
            && strcasecmp(trim((string) $confirmation), ImportBatchHelper::CONFIRMATION_WORD) !== 0) {
            throw new \RuntimeException('Pembatalan ini menyentuh '.$affectedParticipants.' kepesertaan pelatihan. Ketik kata '.ImportBatchHelper::CONFIRMATION_WORD.' untuk mengonfirmasi.');
        }

        return DB::transaction(function () use ($log, $actor, $cleanReason): array {
            $lockedLog = TrainingImportLog::query()->lockForUpdate()->findOrFail($log->id);

            if ($lockedLog->status !== TrainingImportLog::STATUS_COMPLETED) {
                throw new \RuntimeException('Batch impor ini sudah pernah dibatalkan.');
            }

            if (! $lockedLog->isWithinUndoWindow()) {
                throw new \RuntimeException('Batas waktu pembatalan impor sudah melewati '.config('hris.import.undo_window_days', 7).' hari.');
            }

            $changes = $lockedLog->changes()->orderByDesc('id')->get();
            if ($changes->isEmpty()) {
                throw new \RuntimeException('Rekaman cadangan untuk pembatalan batch ini sudah tidak tersedia.');
            }

            // Verifikasi sidik jari data terkini sebelum mengubah basis data agar pembaruan pasca-impor tidak tertimpa.
            $conflicts = $this->countRollbackConflicts($changes);
            if ($conflicts > 0) {
                throw new \RuntimeException("Pembatalan tidak dapat dilanjutkan karena {$conflicts} rekaman telah diubah setelah impor ini. Silakan periksa data pelatihan terkait sebelum membatalkan.");
            }

            $deleted = 0;
            $restored = 0;
            $affectedTrainingIds = [];

            $participantChanges = $changes->where('entity_type', TrainingImportChange::TYPE_PARTICIPANT);
            $createPivotIds = [];

            // 1. Batalkan perubahan peserta secara massal.
            foreach ($participantChanges as $change) {
                $trainingId = (int) $change->training_id;
                $nik = (string) $change->employee_nik;
                $affectedTrainingIds[$trainingId] = true;

                if ($change->action === 'create') {
                    if ($change->entity_id !== null) {
                        $createPivotIds[] = (int) $change->entity_id;
                    } else {
                        $deleted += DB::table('employee_training')
                            ->where('training_id', $trainingId)
                            ->where('employee_nik', $nik)
                            ->delete();
                    }
                } elseif ($change->action === 'update') {
                    $before = $change->getBeforeData();
                    if ($before !== null) {
                        unset($before['id'], $before['created_at'], $before['updated_at']);
                        $query = $change->entity_id !== null
                            ? DB::table('employee_training')->where('id', (int) $change->entity_id)
                            : DB::table('employee_training')->where('training_id', $trainingId)->where('employee_nik', $nik);
                        $query->update($before);
                        $restored++;
                    }
                }
            }

            foreach (array_chunk(array_values(array_unique($createPivotIds)), self::ID_CHUNK_SIZE) as $idChunk) {
                $deleted += DB::table('employee_training')->whereIn('id', $idChunk)->delete();
            }

            // 2. Batalkan perubahan program pelatihan secara massal.
            $trainingChanges = $changes->where('entity_type', TrainingImportChange::TYPE_TRAINING);
            $createdTrainingIds = [];
            $updateTrainingChanges = [];

            foreach ($trainingChanges as $change) {
                if ($change->action === 'create' && $change->training_id !== null) {
                    $createdTrainingIds[] = (int) $change->training_id;
                } elseif ($change->action === 'update') {
                    $updateTrainingChanges[] = $change;
                }
            }

            $createdTrainingIds = array_values(array_unique($createdTrainingIds));
            if ($createdTrainingIds !== []) {
                $remainingCounts = [];
                foreach (array_chunk($createdTrainingIds, self::ID_CHUNK_SIZE) as $idChunk) {
                    $counts = DB::table('employee_training')
                        ->whereIn('training_id', $idChunk)
                        ->groupBy('training_id')
                        ->selectRaw('training_id, count(*) as total')
                        ->pluck('total', 'training_id')
                        ->all();
                    $remainingCounts += $counts;
                }

                $deletableTrainingIds = array_values(array_filter(
                    $createdTrainingIds,
                    static fn (int $trainingId): bool => (int) ($remainingCounts[$trainingId] ?? 0) === 0,
                ));

                foreach (array_chunk($deletableTrainingIds, self::ID_CHUNK_SIZE) as $delChunk) {
                    $deleted += Training::query()->whereIn('id', $delChunk)->delete();
                    foreach ($delChunk as $deletedTrainingId) {
                        unset($affectedTrainingIds[$deletedTrainingId]);
                    }
                }
            }

            if ($updateTrainingChanges !== []) {
                $updateIds = array_values(array_unique(array_filter(array_map(
                    static fn (TrainingImportChange $c): ?int => $c->training_id !== null ? (int) $c->training_id : null,
                    $updateTrainingChanges,
                ))));
                $trainingsMap = [];
                foreach (array_chunk($updateIds, self::ID_CHUNK_SIZE) as $idChunk) {
                    foreach (Training::query()->whereIn('id', $idChunk)->get() as $training) {
                        $trainingsMap[$training->id] = $training;
                    }
                }

                foreach ($updateTrainingChanges as $change) {
                    $training = $trainingsMap[(int) $change->training_id] ?? null;
                    $before = $change->getBeforeData();
                    if ($training !== null && $before !== null) {
                        $training->fill($before)->save();
                        $affectedTrainingIds[$training->id] = true;
                        $restored++;
                    }
                }
            }

            // 3. Hitung ulang Man Hours & biaya secara massal untuk pelatihan yang tersisa.
            $remainingIds = array_keys($affectedTrainingIds);
            if ($remainingIds !== []) {
                $remainingTrainings = [];
                foreach (array_chunk($remainingIds, self::ID_CHUNK_SIZE) as $idChunk) {
                    foreach (Training::query()->whereIn('id', $idChunk)->get() as $training) {
                        $remainingTrainings[$training->id] = $training;
                    }
                }

                $pivots = $this->preloadPivotRowsByTrainingIds(array_keys($remainingTrainings));
                $this->recalculateTrainingsFromPivotRows($remainingTrainings, $pivots);
            }

            $lockedLog->update([
                'status' => TrainingImportLog::STATUS_ROLLED_BACK,
                'rolled_back_at' => now(),
                'rolled_back_by' => $actor->id,
                'rolled_back_by_name' => $actor->name,
                'rollback_reason' => $cleanReason,
            ]);

            $lockedLog->changes()->delete();

            MasterAuditLog::record(
                $actor,
                'training.import_rolled_back',
                'training_import',
                $lockedLog->id,
                'Pembatalan Impor Pelatihan #'.$lockedLog->id,
                null,
                ['jumlah_baris' => $deleted + $restored],
                $cleanReason
            );

            return ['deleted' => $deleted, 'restored' => $restored];
        });
    }

    /**
     * Menghitung jumlah rekaman impor pelatihan yang telah diubah secara manual setelah impor dilakukan.
     *
     * @param  Collection<int, TrainingImportChange>  $changes
     */
    private function countRollbackConflicts(Collection $changes): int
    {
        $changeTrainingIds = $changes->pluck('training_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $currentTrainings = [];
        foreach (array_chunk($changeTrainingIds, self::ID_CHUNK_SIZE) as $idChunk) {
            foreach (Training::query()->whereIn('id', $idChunk)->get() as $t) {
                $currentTrainings[$t->id] = $t;
            }
        }

        $currentPivots = $this->preloadPivotRowsByTrainingIds($changeTrainingIds);
        $conflicts = 0;

        foreach ($changes as $change) {
            $expected = (string) ($change->after_fingerprint ?? '');
            if ($expected === '') {
                continue;
            }

            if ($change->entity_type === TrainingImportChange::TYPE_TRAINING) {
                $training = $currentTrainings[(int) $change->training_id] ?? null;
                if ($training === null) {
                    $conflicts++;

                    continue;
                }
                $actual = hash('sha256', json_encode($this->extractTrainingSnapshot($training), JSON_THROW_ON_ERROR));
                if (! hash_equals($expected, $actual)) {
                    $conflicts++;
                }
            } elseif ($change->entity_type === TrainingImportChange::TYPE_PARTICIPANT) {
                $pairKey = ((int) $change->training_id).'|'.((string) $change->employee_nik);
                $pivot = $currentPivots[$pairKey] ?? null;
                if ($pivot === null) {
                    $conflicts++;

                    continue;
                }
                $actual = hash('sha256', json_encode($this->participantFingerprintPayload($pivot), JSON_THROW_ON_ERROR));
                if (! hash_equals($expected, $actual)) {
                    $conflicts++;
                }
            }
        }

        return $conflicts;
    }

    /**
     * Membersihkan berkas spreadsheet sementara yang melewati batas jam retensi (UU PDP).
     */
    public function purgeExpiredFiles(int $hours = 2): int
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::STAGING_DIR)) {
            return 0;
        }

        $cutoff = now()->subHours($hours)->getTimestamp();
        $deleted = 0;

        foreach ($disk->files(self::STAGING_DIR) as $file) {
            if ($disk->lastModified($file) < $cutoff) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Menghapus snapshot pembatalan terenkripsi setelah batas hari pembatalan berakhir (UU PDP).
     */
    public function purgeExpiredSnapshots(): int
    {
        $days = (int) config('hris.import.undo_window_days', 7);
        $cutoff = now()->subDays($days);

        $expiredIds = TrainingImportLog::query()
            ->where(function ($q) use ($cutoff): void {
                $q->where('committed_at', '<', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff): void {
                        $sub->whereNull('committed_at')->where('created_at', '<', $cutoff);
                    });
            })
            ->pluck('id');

        if ($expiredIds->isEmpty()) {
            return 0;
        }

        return TrainingImportChange::query()->whereIn('import_log_id', $expiredIds)->delete();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeOwnedEncryptedCache(string $key, int $userId, array $payload): void
    {
        $payload['user_id'] = $userId;

        Cache::put(
            $key,
            Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
        );
    }

    /**
     * @param  list<string>  $niks
     * @param  list<string>  $columns
     * @return Collection<string, Employee>
     */
    private function loadEmployeesByNiks(array $niks, array $columns = ['*']): Collection
    {
        $unique = array_values(array_unique(array_filter(array_map('strval', $niks), static fn (string $n): bool => $n !== '')));
        if ($unique === []) {
            return collect();
        }

        $result = collect();
        foreach (array_chunk($unique, self::ID_CHUNK_SIZE) as $chunk) {
            foreach (Employee::query()->whereIn('nik', $chunk)->get($columns) as $emp) {
                $result->put((string) $emp->nik, $emp);
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $trainingIds
     * @return array<string, array<string, mixed>>
     */
    private function preloadPivotRowsByTrainingIds(array $trainingIds): array
    {
        $unique = array_values(array_unique(array_map('intval', $trainingIds)));
        if ($unique === []) {
            return [];
        }

        $map = [];
        foreach (array_chunk($unique, self::ID_CHUNK_SIZE) as $idChunk) {
            $rows = DB::table('employee_training')
                ->whereIn('training_id', $idChunk)
                ->get();

            foreach ($rows as $row) {
                $arr = (array) $row;
                $map[$arr['training_id'].'|'.$arr['employee_nik']] = $arr;
            }
        }

        return $map;
    }

    /**
     * Menghitung ulang total Man Hours serta menyelaraskan biaya tiket/pelatihan
     * untuk seluruh program terdampak tanpa query per-baris.
     *
     * @param  array<int, Training>  $trainingsById
     * @param  array<string, array<string, mixed>>  $pivotsByPairKey
     */
    private function recalculateTrainingsFromPivotRows(array $trainingsById, array $pivotsByPairKey): void
    {
        if ($trainingsById === []) {
            return;
        }

        $grouped = [];
        foreach ($pivotsByPairKey as $row) {
            $grouped[(int) $row['training_id']][] = $row;
        }

        foreach ($trainingsById as $trainingId => $training) {
            $pivots = $grouped[$trainingId] ?? [];
            $defaultDays = $training->effective_days ?? 0;
            $defaultHours = (int) ($training->jam_belajar_per_hari ?? 0);

            $totalManHours = 0;
            $hasTicketTracked = false;
            $hasCostTracked = false;
            $ticketSum = 0;
            $costSum = 0;

            foreach ($pivots as $pivot) {
                $days = $pivot['jumlah_hari'] !== null
                    ? (int) $pivot['jumlah_hari']
                    : $defaultDays;
                $hours = $pivot['jam_belajar_per_hari'] !== null
                    ? (int) $pivot['jam_belajar_per_hari']
                    : $defaultHours;

                $totalManHours += max(0, $days) * max(0, $hours);

                if ($pivot['biaya_tiket'] !== null) {
                    $hasTicketTracked = true;
                    $ticketSum += (int) $pivot['biaya_tiket'];
                }
                if ($pivot['biaya_pelatihan'] !== null) {
                    $hasCostTracked = true;
                    $costSum += (int) $pivot['biaya_pelatihan'];
                }
            }

            $dirty = false;
            if ((int) $training->jumlah_man_hours !== $totalManHours) {
                $training->jumlah_man_hours = $totalManHours;
                $dirty = true;
            }
            if ($hasTicketTracked && (int) $training->biaya_tiket_peserta !== $ticketSum) {
                $training->biaya_tiket_peserta = $ticketSum;
                $dirty = true;
            }
            if ($hasCostTracked && (int) $training->biaya_pelatihan !== $costSum) {
                $training->biaya_pelatihan = $costSum;
                $dirty = true;
            }

            if ($dirty) {
                $training->save();
            }
        }
    }

    /**
     * Mendaftarkan pelatihan ke indeks pencocokan pratinjau/commit.
     *
     * @param  array{exact?: array<string, Training>, by_vendor?: array<string, Training>}  $index
     * @return array{exact: array<string, Training>, by_vendor: array<string, Training>}
     */
    private function registerTrainingInIndex(array $index, Training $training, bool $allowVendorFallback = true): array
    {
        $index['exact'] ??= [];
        $index['by_vendor'] ??= [];

        $title = $this->normalizeKeySegment($training->judul);
        $start = $training->tanggal_mulai?->format('Y-m-d') ?? '';
        $vendor = $this->normalizeKeySegment($training->penyelenggara);
        $letter = $this->normalizeKeySegment($training->nomor_surat);

        $keyExact = $title.'|'.$start.'|'.$vendor.'|'.$letter;
        $index['exact'][$keyExact] = $training;

        if ($allowVendorFallback) {
            $keyVendor = $title.'|'.$start.'|'.$vendor;
            $index['by_vendor'][$keyVendor] ??= $training;
        }

        return $index;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readOwnedEncryptedCache(string $key, int $userId): ?array
    {
        $cipher = Cache::get($key);
        if (! is_string($cipher) || $cipher === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($cipher), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($decoded) || (int) ($decoded['user_id'] ?? 0) !== $userId) {
            return null;
        }

        return $decoded;
    }

    /**
     * Membaca worksheet utama dari berkas Excel.
     * Berkas `.xlsx` diparsing secara streaming (ZipArchive + XMLReader) agar hemat memori,
     * sedangkan `.xls` lama memakai pembaca PhpSpreadsheet dengan `setReadDataOnly`.
     *
     * @return array{format: string, format_label: string, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, warnings: int}
     */
    private function parseFile(string $fullPath): array
    {
        if ($this->xlsxReader->isValidXlsx($fullPath)) {
            return $this->parseXlsxStreaming($fullPath);
        }

        return $this->parseLegacyExcel($fullPath);
    }

    /**
     * @return array{format: string, format_label: string, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, warnings: int}
     */
    private function parseXlsxStreaming(string $fullPath): array
    {
        try {
            $sheetEntries = $this->xlsxReader->listSheetEntries($fullPath);
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new \RuntimeException('Berkas Excel tidak dapat dibaca atau format tidak valid.');
        }

        if ($sheetEntries === []) {
            throw new \RuntimeException('Berkas Excel tidak memiliki lembar kerja.');
        }

        $targetSheetName = $this->pickTargetSheetName(array_keys($sheetEntries));
        $entryPath = $sheetEntries[$targetSheetName];

        $headerRow = null;
        $headerMap = [];
        $format = 'template';
        $rows = [];
        $errors = [];
        $warnings = 0;

        try {
            $this->xlsxReader->streamRows($fullPath, $entryPath, function (int $rowNumber, array $rawCells) use (
                &$headerRow,
                &$headerMap,
                &$format,
                &$rows,
                &$errors,
                &$warnings
            ): void {
                if ($headerRow === null) {
                    if ($rowNumber <= 15) {
                        $detected = $this->matchHeaderRow($rawCells);
                        if ($detected !== null) {
                            $headerRow = $rowNumber;
                            [$headerMap, $format] = $detected;
                        }
                    }

                    return;
                }

                $this->processParsedSheetRow($rowNumber, $rawCells, $headerMap, $format, $rows, $errors, $warnings);
            });
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new \RuntimeException('Gagal memuat lembar kerja Pelatihan dari berkas Excel.');
        }

        if ($headerRow === null) {
            throw new \RuntimeException('Header kolom Excel tidak dikenali. Pastikan berkas memiliki kolom NIK dan Judul Pelatihan.');
        }

        return [
            'format' => $format,
            'format_label' => $format === 'diklat_holding'
                ? 'Laporan Diklat Holding (30 Kolom)'
                : 'Template Baku Pelatihan PALM',
            'rows' => $rows,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{format: string, format_label: string, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, warnings: int}
     */
    private function parseLegacyExcel(string $fullPath): array
    {
        try {
            $reader = IOFactory::createReaderForFile($fullPath);
            $reader->setReadDataOnly(true);
            $sheetNames = $reader->listWorksheetNames($fullPath);
        } catch (\Throwable) {
            throw new \RuntimeException('Berkas Excel tidak dapat dibaca atau format tidak valid.');
        }

        if ($sheetNames === []) {
            throw new \RuntimeException('Berkas Excel tidak memiliki lembar kerja.');
        }

        $targetSheetName = $this->pickTargetSheetName($sheetNames);
        $reader->setLoadSheetsOnly([$targetSheetName]);

        try {
            $spreadsheet = $reader->load($fullPath);
        } catch (\Throwable) {
            throw new \RuntimeException('Gagal memuat lembar kerja Pelatihan dari berkas Excel.');
        }

        $sheet = $spreadsheet->getSheet(0);
        if (! $sheet instanceof Worksheet) {
            throw new \RuntimeException('Lembar kerja Pelatihan tidak ditemukan.');
        }

        [$headerRow, $headerMap, $format] = $this->detectHeaderRowAndMap($sheet);

        $rows = [];
        $errors = [];
        $warnings = 0;

        $highestRow = $sheet->getHighestDataRow();
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($r = $headerRow + 1; $r <= $highestRow; $r++) {
            $rawCells = [];
            $hasAnyValue = false;

            for ($c = 1; $c <= $highestColIndex; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $val = $this->extractCellValue($sheet->getCell($colLetter.$r));
                $str = is_bool($val) ? '1' : (is_scalar($val) ? trim((string) $val) : '');
                $rawCells[$c] = $val;
                if ($str !== '') {
                    $hasAnyValue = true;
                }
            }

            if (! $hasAnyValue) {
                continue;
            }

            $this->processParsedSheetRow($r, $rawCells, $headerMap, $format, $rows, $errors, $warnings);
        }

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return [
            'format' => $format,
            'format_label' => $format === 'diklat_holding'
                ? 'Laporan Diklat Holding (30 Kolom)'
                : 'Template Baku Pelatihan PALM',
            'rows' => $rows,
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<int, mixed>  $rawCells
     * @param  array<string, int>  $headerMap
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $errors
     */
    private function processParsedSheetRow(
        int $rowNumber,
        array $rawCells,
        array $headerMap,
        string $format,
        array &$rows,
        array &$errors,
        int &$warnings,
    ): void {
        $judulRaw = $this->cellText($rawCells, $headerMap['judul'] ?? null);
        $nikRaw = $this->cellText($rawCells, $headerMap['nik'] ?? null);

        // Lewati baris subtotal/kosong tanpa judul maupun NIK (mis. baris jumlah di akhir sheet).
        if ($judulRaw === '' && $nikRaw === '') {
            return;
        }

        // Lewati baris pengulangan header di tengah worksheet.
        $nikLower = mb_strtolower($nikRaw);
        $judulLower = mb_strtolower($judulRaw);
        if (in_array($nikLower, ['nik', 'nik sap'], true) && in_array($judulLower, ['judul pelatihan', 'judul', ''], true)) {
            return;
        }

        [$parsedRow, $rowErrors, $rowWarnings] = $this->parseDataRow($rowNumber, $rawCells, $headerMap, $format);
        $warnings += $rowWarnings;

        if ($rowErrors !== []) {
            $errors[] = [
                'row' => $rowNumber,
                'nik' => $nikRaw !== '' ? $nikRaw : '-',
                'nama' => $this->cellText($rawCells, $headerMap['nama'] ?? null),
                'judul' => $judulRaw,
                'errors' => $rowErrors,
            ];

            return;
        }

        $rows[] = $parsedRow;
    }

    /**
     * Memilih nama sheet utama (memprioritaskan sheet Diklat/Pelatihan non-salinan, lalu sheet pertama).
     *
     * @param  list<string>  $sheetNames
     */
    private function pickTargetSheetName(array $sheetNames): string
    {
        foreach ($sheetNames as $name) {
            if (preg_match('/^copy\s+of\b/i', trim($name)) === 1) {
                continue;
            }
            if (preg_match('/^(diklat|pelatihan|program\s+pelatihan|data\s+pelatihan)/i', trim($name)) === 1) {
                return $name;
            }
        }

        foreach ($sheetNames as $name) {
            if (preg_match('/^copy\s+of\b/i', trim($name)) === 1) {
                continue;
            }
            if (str_contains(mb_strtolower($name), 'diklat')) {
                return $name;
            }
        }

        return $sheetNames[0];
    }

    /**
     * Mendeteksi baris header (baris 1 pada Template Baku atau baris 6 pada Laporan Diklat Holding)
     * serta memetakan setiap kolom berdasarkan nama header (termasuk disambiguasi kolom `JENIS PELATIHAN` ganda).
     *
     * @return array{0: int, 1: array<string, int>, 2: string}
     */
    private function detectHeaderRowAndMap(Worksheet $sheet): array
    {
        $maxScanRow = min(15, $sheet->getHighestDataRow());
        $highestColIndex = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($r = 1; $r <= $maxScanRow; $r++) {
            $rawCells = [];
            for ($c = 1; $c <= $highestColIndex; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $rawCells[$c] = $this->extractCellValue($sheet->getCell($colLetter.$r));
            }

            $detected = $this->matchHeaderRow($rawCells);
            if ($detected !== null) {
                return [$r, $detected[0], $detected[1]];
            }
        }

        throw new \RuntimeException('Header kolom Excel tidak dikenali. Pastikan berkas memiliki kolom NIK dan Judul Pelatihan.');
    }

    /**
     * Memetakan satu baris header Excel ke kolom baku (dipakai bersama oleh pembaca XLSX streaming dan XLS).
     *
     * @param  array<int, mixed>  $rawCells
     * @return ?array{0: array<string, int>, 1: string}
     */
    private function matchHeaderRow(array $rawCells): ?array
    {
        $headers = [];
        foreach ($rawCells as $c => $raw) {
            $plain = $raw instanceof RichText ? $raw->getPlainText() : (is_scalar($raw) ? (string) $raw : '');
            $norm = $this->normalizeHeaderText($plain);
            if ($norm !== '') {
                $headers[(int) $c] = $norm;
            }
        }

        $hasNik = in_array('nik', $headers, true);
        $hasJudul = in_array('judul pelatihan', $headers, true) || in_array('judul', $headers, true);

        if (! $hasNik || ! $hasJudul) {
            return null;
        }

        $map = [];
        $jenisCols = [];

        foreach ($headers as $colIdx => $label) {
            if ($label === 'jenis pelatihan') {
                $jenisCols[] = $colIdx;
            }
        }

        foreach ($headers as $colIdx => $label) {
            $mapped = match (true) {
                $label === 'nik' => 'nik',
                in_array($label, ['n a m a', 'nama', 'nama karyawan'], true) => 'nama',
                in_array($label, ['judul pelatihan', 'judul'], true) => 'judul',
                $label === 'lokasi pelatihan' => 'lokasi_pelatihan',
                in_array($label, ['metode', 'metode pelatihan'], true) => 'metode',
                $label === 'metode pembelajaran' => 'metode_pembelajaran',
                in_array($label, ['model pembelajaran', 'kategori pembelajaran'], true) => 'kategori_pembelajaran',
                $label === 'pembebanan' => 'pembebanan',
                in_array($label, ['pos rkap', 'rkap yang digunakan', 'rkap'], true) => 'rkap_sumber',
                $label === 'kategori program' => 'kategori_program',
                $label === 'klasifikasi sertifikasi' => 'klasifikasi_sertifikasi',
                $label === 'bidang pelatihan' => 'bidang_pelatihan',
                in_array($label, ['penyelenggara', 'vendor pelatihan'], true) => 'penyelenggara',
                $label === 'tanggal mulai' => 'tanggal_mulai',
                $label === 'tanggal akhir' => 'tanggal_akhir',
                $label === 'tanggal pelaksanaan' => 'tanggal_pelaksanaan',
                $label === 'bulan pelaksanaan' => 'bulan_pelaksanaan',
                $label === 'tahun pelaksanaan' => 'tahun_pelaksanaan',
                in_array($label, ['hari belajar efektif', 'jumlah hari'], true) => 'jumlah_hari',
                $label === 'jam belajar per hari' => 'jam_belajar_per_hari',
                in_array($label, ['biaya pelatihan (rp)', 'biaya pelatihan/kegiatan (rp)', 'biaya pelatihan'], true) => 'biaya_pelatihan',
                in_array($label, ['biaya tiket (rp)', 'tiket peserta (rp)', 'biaya tiket peserta'], true) => 'biaya_tiket',
                $label === 'nomor surat' => 'nomor_surat',
                $label === 'tanggal surat' => 'tanggal_surat',
                $label === 'keterangan' => 'keterangan',
                default => null,
            };

            if ($mapped !== null && ! isset($map[$mapped])) {
                $map[$mapped] = $colIdx;
            }
        }

        // Disambiguasi kolom JENIS PELATIHAN pada format Diklat Holding (kolom V = kategori program, kolom AA = Soft/Hard Competency).
        if (count($jenisCols) >= 2) {
            $map['kategori_program'] ??= $jenisCols[0];
            $map['jenis'] = end($jenisCols);
        } elseif (count($jenisCols) === 1) {
            $map['jenis'] = $jenisCols[0];
        }

        $isDiklatHolding = isset($map['tanggal_pelaksanaan']) || isset($map['metode_pembelajaran']) || count($jenisCols) >= 2;

        return [$map, $isDiklatHolding ? 'diklat_holding' : 'template'];
    }

    /**
     * @param  array<int, mixed>  $rawCells
     * @param  array<string, int>  $headerMap
     * @return array{0: ?array<string, mixed>, 1: list<string>, 2: int}
     */
    private function parseDataRow(int $rowNumber, array $rawCells, array $headerMap, string $format): array
    {
        $rowErrors = [];
        $warnings = 0;

        // 1. NIK
        $nikRaw = $this->cellRaw($rawCells, $headerMap['nik'] ?? null);
        [$nik, $nikNormalized] = $this->normalizeNik($nikRaw);
        if ($nikNormalized) {
            $warnings++;
        }
        if ($nik === null) {
            $rowErrors[] = 'NIK wajib berupa 8 digit angka yang valid.';
        }

        // 2. Judul Pelatihan
        $judul = $this->cellText($rawCells, $headerMap['judul'] ?? null);
        if ($judul === '') {
            $rowErrors[] = 'Judul Pelatihan wajib diisi.';
        } elseif (mb_strlen($judul) > 255) {
            $rowErrors[] = 'Judul Pelatihan tidak boleh lebih dari 255 karakter.';
        }

        // 3. Jenis Pelatihan (Soft Competency / Hard Competency)
        $jenisRaw = $this->cellText($rawCells, $headerMap['jenis'] ?? null);
        $kategoriProgramRaw = $this->cellText($rawCells, $headerMap['kategori_program'] ?? null);
        $metodePembelajaranRaw = $this->cellText($rawCells, $headerMap['metode_pembelajaran'] ?? null);

        // Jika satu kolom JENIS PELATIHAN berisi "Pembelajaran Wajib Korporat" dan kolom Metode Pembelajaran punya Soft/Hard, tukar dengan aman.
        if ($jenisRaw !== '' && ! preg_match('/^(soft|hard)\b/i', $jenisRaw) && $kategoriProgramRaw === '') {
            $kategoriProgramRaw = $jenisRaw;
            $jenisRaw = '';
        }

        [$jenis, $jenisNorm] = $this->normalizeJenis($jenisRaw, $metodePembelajaranRaw);
        if ($jenisNorm) {
            $warnings++;
        }
        if ($jenis === null) {
            $rowErrors[] = 'Jenis Pelatihan harus Soft Competency atau Hard Competency.';
        }

        // 4. Metode (Online / Offline / Hybrid)
        $metodeRaw = $this->cellText($rawCells, $headerMap['metode'] ?? null);
        $kategoriPembelajaranRaw = $this->cellText($rawCells, $headerMap['kategori_pembelajaran'] ?? null);
        [$metode, $metodeNorm] = $this->normalizeMetode($metodeRaw, $kategoriPembelajaranRaw);
        if ($metodeNorm) {
            $warnings++;
        }
        if ($metode === null) {
            $rowErrors[] = 'Metode Pelatihan harus Online, Offline, atau Hybrid.';
        }

        // 5. Model Pembelajaran 70-20-10
        [$kategoriPembelajaran, $katPemNorm] = $this->normalizeKategoriPembelajaran($kategoriPembelajaranRaw, $metode);
        if ($katPemNorm) {
            $warnings++;
        }

        // 6. Bidang Pelatihan (KEU / TAN / TEK / UMU; UMUM -> UMU)
        $bidangRaw = $this->cellText($rawCells, $headerMap['bidang_pelatihan'] ?? null);
        [$bidang, $bidangNorm] = $this->normalizeBidang($bidangRaw);
        if ($bidangNorm) {
            $warnings++;
        }
        if ($bidang === null) {
            $rowErrors[] = 'Bidang Pelatihan harus KEU, TAN, TEK, atau UMU.';
        }

        // 7. Penyelenggara
        $penyelenggara = $this->cellText($rawCells, $headerMap['penyelenggara'] ?? null);
        if ($penyelenggara === '') {
            $penyelenggara = 'PT Perkebunan Nusantara IV';
            $warnings++;
        } elseif (mb_strlen($penyelenggara) > 255) {
            $rowErrors[] = 'Penyelenggara tidak boleh lebih dari 255 karakter.';
        }

        // 8. Tanggal Pelaksanaan (Mulai, Akhir, Jadwal Detail)
        [$tanggalMulai, $tanggalAkhir, $jadwalDetail, $dateNorm] = $this->resolveDates($rawCells, $headerMap, $format);
        if ($dateNorm) {
            $warnings++;
        }
        if ($tanggalMulai === null || $tanggalAkhir === null) {
            $rowErrors[] = 'Tanggal pelaksanaan tidak valid atau tidak dapat dibaca.';
        } else {
            $startDt = Carbon::parse($tanggalMulai);
            $endDt = Carbon::parse($tanggalAkhir);
            if ($startDt->year < Training::TAHUN_MIN || $startDt->year > Training::TAHUN_MAX
                || $endDt->year < Training::TAHUN_MIN || $endDt->year > Training::TAHUN_MAX) {
                $rowErrors[] = 'Tahun pelaksanaan pelatihan harus antara '.Training::TAHUN_MIN.' sampai '.Training::TAHUN_MAX.'.';
            } elseif ($endDt->lt($startDt)) {
                $rowErrors[] = 'Tanggal Akhir tidak boleh lebih awal dari Tanggal Mulai.';
            }
        }

        // 9. Durasi (Hari Efektif & Jam per Hari)
        $jumlahHari = $this->parseOptionalInt($this->cellRaw($rawCells, $headerMap['jumlah_hari'] ?? null));
        if ($jumlahHari !== null && ($jumlahHari < 0 || $jumlahHari > Training::HARI_MAX)) {
            $rowErrors[] = 'Hari belajar efektif harus antara 0 sampai '.Training::HARI_MAX.'.';
        }
        if ($jumlahHari === 0) {
            $jumlahHari = null;
        }

        $jamPerHari = $this->parseOptionalInt($this->cellRaw($rawCells, $headerMap['jam_belajar_per_hari'] ?? null));
        if ($jamPerHari === null || $jamPerHari < 1 || $jamPerHari > Training::JAM_BELAJAR_MAX) {
            if ($jamPerHari === 0) {
                // Baris penugasan/magang non-JPL tidak valid untuk jam belajar 0
                $rowErrors[] = 'Jam belajar per hari minimal 1 jam dan maksimal '.Training::JAM_BELAJAR_MAX.' jam.';
            } else {
                $rowErrors[] = 'Jam belajar per hari wajib diisi (1 sampai '.Training::JAM_BELAJAR_MAX.' jam).';
            }
        }

        // 10. Biaya (null bila sel dikosongkan agar tidak menimpa biaya global yang dikelola manual)
        $biayaPelatihan = $this->parseOptionalCurrencyInt($this->cellRaw($rawCells, $headerMap['biaya_pelatihan'] ?? null));
        $biayaTiket = $this->parseOptionalCurrencyInt($this->cellRaw($rawCells, $headerMap['biaya_tiket'] ?? null));
        if ($biayaPelatihan !== null && ($biayaPelatihan < 0 || $biayaPelatihan > Training::BIAYA_MAX)) {
            $rowErrors[] = 'Biaya pelatihan di luar rentang yang diizinkan.';
        }
        if ($biayaTiket !== null && ($biayaTiket < 0 || $biayaTiket > Training::BIAYA_MAX)) {
            $rowErrors[] = 'Biaya tiket peserta di luar rentang yang diizinkan.';
        }

        // 11. Metadata tambahan (Pembebanan, Kategori Program, RKAP, Klasifikasi Sertifikasi, Surat Tugas)
        $pembebananRaw = $this->cellText($rawCells, $headerMap['pembebanan'] ?? null);
        $pembebanan = match (mb_strtoupper($pembebananRaw)) {
            'LPP' => 'LPP',
            'NON LPP', 'NON-LPP', 'NONLPP' => 'NON LPP',
            default => null,
        };

        $kategoriProgram = $this->normalizeKategoriProgramText($kategoriProgramRaw);
        $rkapSumber = $this->cellText($rawCells, $headerMap['rkap_sumber'] ?? null) ?: null;
        $lokasi = $this->cellText($rawCells, $headerMap['lokasi_pelatihan'] ?? null) ?: null;

        $klasifikasiRaw = $this->cellText($rawCells, $headerMap['klasifikasi_sertifikasi'] ?? null);
        $klasifikasi = $klasifikasiRaw !== ''
            ? (array_key_exists($klasifikasiRaw, Training::KLASIFIKASI_SERTIFIKASI_LIST) ? $klasifikasiRaw : Training::detectKlasifikasiFromTitle($klasifikasiRaw))
            : Training::detectKlasifikasiFromTitle($judul, $rkapSumber);

        $nomorSuratRaw = $this->cellText($rawCells, $headerMap['nomor_surat'] ?? null);
        $nomorSurat = ($nomorSuratRaw === '' || $nomorSuratRaw === '-') ? null : $nomorSuratRaw;
        $tanggalSurat = $this->parseSingleDate($this->cellRaw($rawCells, $headerMap['tanggal_surat'] ?? null));
        $keterangan = $this->cellText($rawCells, $headerMap['keterangan'] ?? null);

        foreach ([
            'Lokasi Pelatihan' => $lokasi,
            'Pos RKAP' => $rkapSumber,
            'Kategori Program' => $kategoriProgram,
            'Nomor Surat' => $nomorSurat,
        ] as $label => $value) {
            if ($value !== null && mb_strlen($value) > 255) {
                $rowErrors[] = $label.' tidak boleh lebih dari 255 karakter.';
            }
        }
        if (mb_strlen($keterangan) > 5000) {
            $rowErrors[] = 'Keterangan tidak boleh lebih dari 5000 karakter.';
        }

        if ($rowErrors !== []) {
            return [null, $rowErrors, $warnings];
        }

        $programKey = $this->normalizeKeySegment($judul).'|'.$tanggalMulai.'|'.$this->normalizeKeySegment($penyelenggara).'|'.$this->normalizeKeySegment($nomorSurat);

        return [[
            'row' => $rowNumber,
            'nik' => $nik,
            'program_key' => $programKey,
            'training_data' => [
                'judul' => $judul,
                'lokasi_pelatihan' => $lokasi,
                'jenis' => $jenis,
                'metode' => $metode,
                'kategori_pembelajaran' => $kategoriPembelajaran,
                'pembebanan' => $pembebanan,
                'rkap_sumber' => $rkapSumber,
                'kategori_program' => $kategoriProgram,
                'klasifikasi_sertifikasi' => $klasifikasi,
                'tanggal_mulai' => $tanggalMulai,
                'tanggal_akhir' => $tanggalAkhir,
                'jumlah_hari' => $jumlahHari,
                'jadwal_detail' => $jadwalDetail,
                'penyelenggara' => $penyelenggara,
                'nomor_surat' => $nomorSurat,
                'tanggal_surat' => $tanggalSurat,
                'keterangan' => $keterangan,
                'bidang_pelatihan' => $bidang,
                'jam_belajar_per_hari' => $jamPerHari,
            ],
            'participant_data' => [
                'biaya_tiket' => $biayaTiket,
                'biaya_pelatihan' => $biayaPelatihan,
                'jumlah_hari' => $jumlahHari,
                'jam_belajar_per_hari' => $jamPerHari,
            ],
        ], [], $warnings];
    }

    /**
     * Membandingkan baris hasil parsing terhadap data karyawan & pelatihan di basis data.
     *
     * @param  array{format: string, format_label: string, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, warnings: int}  $parsed
     * @return array{summary: array<string, mixed>, rows: list<array<string, mixed>>, errors: list<array<string, mixed>>}
     */
    private function analyzeDiffs(array $parsed): array
    {
        $parsedRows = $parsed['rows'];
        $errors = $parsed['errors'];

        $allNiks = array_values(array_unique(array_filter(array_column($parsedRows, 'nik'))));
        $employees = $this->loadEmployeesByNiks($allNiks, ['nik', 'nama', 'jabatan', 'unit_kerja']);

        $startDates = [];
        foreach ($parsedRows as $item) {
            $start = $item['training_data']['tanggal_mulai'] ?? null;
            if (is_string($start) && $start !== '') {
                $startDates[] = $start;
            }
        }

        $existingTrainings = $startDates !== []
            ? Training::query()
                ->whereDate('tanggal_mulai', '>=', min($startDates))
                ->whereDate('tanggal_mulai', '<=', max($startDates))
                ->get()
            : collect();
        $trainingIndex = $this->indexTrainings($existingTrainings);

        $pivotMap = [];
        $existingTrainingIds = $existingTrainings->pluck('id')->all();
        foreach (array_chunk($existingTrainingIds, self::ID_CHUNK_SIZE) as $idChunk) {
            $pivotRows = DB::table('employee_training')
                ->whereIn('training_id', $idChunk)
                ->get(['training_id', 'employee_nik', 'biaya_tiket', 'biaya_pelatihan', 'jumlah_hari', 'jam_belajar_per_hari']);

            foreach ($pivotRows as $pivotRow) {
                $pivotMap[$pivotRow->training_id.'|'.$pivotRow->employee_nik] = $pivotRow;
            }
        }

        $previewRows = [];
        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $uniquePrograms = [];
        /** @var array<string, int> $seenParticipantRows */
        $seenParticipantRows = [];
        /** @var array<string, array<string, mixed>> $canonicalTrainingByGroup */
        $canonicalTrainingByGroup = [];
        /** @var list<array{item: array<string, mixed>, employee: Employee, matched_training: ?Training, program_group_key: string}> $acceptedItems */
        $acceptedItems = [];

        foreach ($parsedRows as $item) {
            $nik = $item['nik'];
            $employee = $employees->get($nik);

            if ($employee === null) {
                $errors[] = [
                    'row' => $item['row'],
                    'nik' => $nik,
                    'nama' => '-',
                    'judul' => $item['training_data']['judul'],
                    'errors' => ['NIK '.NikMasker::mask($nik).' tidak terdaftar pada data induk karyawan.'],
                ];

                continue;
            }

            $tData = $item['training_data'];
            $matchedTraining = $this->findMatchingTrainingInIndex($tData, $trainingIndex);
            $dedupKey = $matchedTraining !== null
                ? 'training:'.$matchedTraining->id.'|'.$nik
                : 'program:'.$item['program_key'].'|'.$nik;

            if (isset($seenParticipantRows[$dedupKey])) {
                $errors[] = [
                    'row' => $item['row'],
                    'nik' => $nik,
                    'nama' => $employee->nama,
                    'judul' => $tData['judul'],
                    'errors' => [
                        'Duplikat kepesertaan untuk karyawan dan program pelatihan yang sama di dalam berkas (sudah tercantum pada baris #'.$seenParticipantRows[$dedupKey].').',
                    ],
                ];

                continue;
            }

            $seenParticipantRows[$dedupKey] = (int) $item['row'];
            $uniquePrograms[$item['program_key']] = true;

            $programGroupKey = $matchedTraining !== null
                ? 'training:'.$matchedTraining->id
                : 'program:'.$item['program_key'];

            if (! isset($canonicalTrainingByGroup[$programGroupKey])) {
                $canonicalTrainingByGroup[$programGroupKey] = $tData;
            } else {
                $canonicalTrainingByGroup[$programGroupKey] = $this->mergeCanonicalTrainingData(
                    $canonicalTrainingByGroup[$programGroupKey],
                    $tData,
                );
            }

            $acceptedItems[] = [
                'item' => $item,
                'employee' => $employee,
                'matched_training' => $matchedTraining,
                'program_group_key' => $programGroupKey,
            ];
        }

        /** @var array<string, array{eff_days: int, period_label: string, sub_label: string}> $programDisplayCache */
        $programDisplayCache = [];

        foreach ($acceptedItems as $entry) {
            $item = $entry['item'];
            $nik = $item['nik'];
            $employee = $entry['employee'];
            $matchedTraining = $entry['matched_training'];
            $groupKey = $entry['program_group_key'];
            $tData = $canonicalTrainingByGroup[$groupKey];
            $pData = $item['participant_data'];

            $matchedPivot = $matchedTraining !== null
                ? ($pivotMap[$matchedTraining->id.'|'.$nik] ?? null)
                : null;

            if ($matchedTraining === null) {
                $action = 'CREATE';
                $diff = [];
                $created++;
            } elseif ($matchedPivot === null) {
                $action = 'CREATE';
                $diff = $this->computeRowDiff($matchedTraining, null, $tData, $pData);
                $created++;
            } else {
                $diff = $this->computeRowDiff($matchedTraining, $matchedPivot, $tData, $pData);
                if ($diff !== []) {
                    $action = 'UPDATE';
                    $updated++;
                } else {
                    $action = 'UNCHANGED';
                    $unchanged++;
                }
            }

            if (! isset($programDisplayCache[$groupKey])) {
                $effDays = $tData['jumlah_hari'] ?? (Carbon::parse($tData['tanggal_mulai'])->diffInDays(Carbon::parse($tData['tanggal_akhir'])) + 1);
                $startFormatted = Carbon::parse($tData['tanggal_mulai'])->locale('id')->translatedFormat('d M Y');
                $periodLabel = $tData['tanggal_akhir'] !== $tData['tanggal_mulai']
                    ? $startFormatted.' – '.Carbon::parse($tData['tanggal_akhir'])->locale('id')->translatedFormat('d M Y')
                    : $startFormatted;

                $programDisplayCache[$groupKey] = [
                    'eff_days' => (int) $effDays,
                    'period_label' => $periodLabel,
                    'sub_label' => ($tData['bidang_pelatihan'] ?? '').' · '.$tData['metode'].($tData['pembebanan'] ? ' · '.$tData['pembebanan'] : ''),
                ];
            }

            $programMeta = $programDisplayCache[$groupKey];
            $jpl = $programMeta['eff_days'] * (int) $tData['jam_belajar_per_hari'];

            $previewRows[] = [
                'row' => $item['row'],
                'nik' => $nik,
                'nama' => $employee->nama,
                'program_key' => $item['program_key'],
                'judul' => $tData['judul'],
                'period_label' => $programMeta['period_label'],
                'sub_label' => $programMeta['sub_label'],
                'metrics_summary' => "{$jpl} JPL ({$programMeta['eff_days']} hr × {$tData['jam_belajar_per_hari']} jam)",
                'cost_summary' => 'Rp '.number_format((int) ($pData['biaya_pelatihan'] ?? 0) + (int) ($pData['biaya_tiket'] ?? 0), 0, ',', '.'),
                'action' => $action,
                'diff' => $diff,
                'training_data' => $tData,
                'participant_data' => $pData,
            ];
        }

        usort($errors, fn (array $a, array $b): int => ($a['row'] ?? 0) <=> ($b['row'] ?? 0));

        $validCount = $created + $updated;

        return [
            'summary' => [
                'format' => $parsed['format'],
                'format_label' => $parsed['format_label'],
                'total_processed' => count($previewRows) + count($errors),
                'created' => $created,
                'updated' => $updated,
                'unchanged' => $unchanged,
                'skipped' => count($errors),
                'valid_count' => $validCount,
                'programs_count' => count($uniquePrograms),
                'warning_count' => $parsed['warnings'],
            ],
            'rows' => $previewRows,
            'errors' => $errors,
        ];
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @return array{exact: array<string, Training>, by_vendor: array<string, Training>}
     */
    private function indexTrainings(Collection $trainings): array
    {
        $index = ['exact' => [], 'by_vendor' => []];
        foreach ($trainings as $t) {
            $index = $this->registerTrainingInIndex($index, $t, allowVendorFallback: true);
        }

        return $index;
    }

    /**
     * @param  array<string, mixed>  $tData
     * @param  array{exact: array<string, Training>, by_vendor: array<string, Training>}  $index
     */
    private function findMatchingTrainingInIndex(array $tData, array $index): ?Training
    {
        $title = $this->normalizeKeySegment((string) $tData['judul']);
        $start = (string) ($tData['tanggal_mulai'] ?? '');
        $vendor = $this->normalizeKeySegment((string) ($tData['penyelenggara'] ?? ''));
        $letter = $this->normalizeKeySegment((string) ($tData['nomor_surat'] ?? ''));

        $keyExact = $title.'|'.$start.'|'.$vendor.'|'.$letter;
        if (isset($index['exact'][$keyExact])) {
            return $index['exact'][$keyExact];
        }

        $keyVendor = $title.'|'.$start.'|'.$vendor;
        $candidate = $index['by_vendor'][$keyVendor] ?? null;
        if ($candidate !== null) {
            $candidateLetter = $this->normalizeKeySegment($candidate->nomor_surat);
            if ($letter === '' || $candidateLetter === '') {
                return $candidate;
            }
        }

        return null;
    }

    private function normalizeKeySegment(?string $value): string
    {
        $collapsed = preg_replace('/\s+/', ' ', trim((string) ($value ?? ''))) ?? '';

        return mb_strtolower($collapsed);
    }

    /**
     * Mengekstrak nilai sel spreadsheet termasuk objek RichText dan hasil kalkulasi formula tersimpan.
     */
    private function extractCellValue(Cell $cell): mixed
    {
        $val = $cell->getValue();
        if ($val instanceof RichText) {
            return $val->getPlainText();
        }

        if (is_string($val) && str_starts_with($val, '=')) {
            $cached = $cell->getOldCalculatedValue();
            if ($cached !== null) {
                return $cached instanceof RichText ? $cached->getPlainText() : $cached;
            }
        }

        return $val;
    }

    /**
     * Mengonsolidasikan atribut tingkat program secara deterministik (nilai non-kosong pertama per kolom)
     * agar perbedaan metadata antarbaris peserta dalam satu program tidak memicu pembaruan bolak-balik saat impor ulang.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    private function mergeCanonicalTrainingData(array $base, array $incoming): array
    {
        foreach ([
            'lokasi_pelatihan',
            'kategori_pembelajaran',
            'pembebanan',
            'rkap_sumber',
            'kategori_program',
            'klasifikasi_sertifikasi',
            'jadwal_detail',
            'nomor_surat',
            'tanggal_surat',
            'keterangan',
        ] as $field) {
            if (($base[$field] ?? null) === null || $base[$field] === '') {
                $val = $incoming[$field] ?? null;
                if ($val !== null && $val !== '') {
                    $base[$field] = $val;
                }
            }
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $tData
     * @param  array<string, mixed>  $pData
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    private function computeRowDiff(Training $training, mixed $pivot, array $tData, array $pData): array
    {
        $diff = [];
        $diffFields = [];

        foreach ([
            'jenis', 'metode', 'kategori_pembelajaran', 'bidang_pelatihan',
            'lokasi_pelatihan', 'pembebanan', 'rkap_sumber', 'kategori_program',
            'klasifikasi_sertifikasi', 'tanggal_akhir', 'jumlah_hari',
            'jam_belajar_per_hari', 'nomor_surat', 'tanggal_surat', 'keterangan',
        ] as $field) {
            $newVal = $tData[$field] ?? null;
            if ($newVal === null || $newVal === '') {
                continue;
            }

            $oldRaw = $training->getAttribute($field);
            $oldVal = $oldRaw instanceof \DateTimeInterface ? $oldRaw->format('Y-m-d') : $oldRaw;

            if ((string) ($oldVal ?? '') !== (string) $newVal) {
                $diffFields[$field] = true;
                $diff[] = [
                    'field' => $field,
                    'label' => self::DIFF_LABELS[$field] ?? $field,
                    'old' => ($oldVal === null || $oldVal === '') ? '–' : (string) $oldVal,
                    'new' => (string) $newVal,
                ];
            }
        }

        if ($pivot !== null) {
            foreach (['biaya_pelatihan', 'biaya_tiket'] as $pField) {
                $newVal = $pData[$pField] ?? null;
                if ($newVal === null) {
                    continue;
                }

                $oldVal = $pivot->{$pField} ?? null;
                if ((int) ($oldVal ?? 0) !== (int) $newVal) {
                    $diff[] = [
                        'field' => $pField,
                        'label' => self::DIFF_LABELS[$pField] ?? $pField,
                        'old' => 'Rp '.number_format((int) ($oldVal ?? 0), 0, ',', '.'),
                        'new' => 'Rp '.number_format((int) $newVal, 0, ',', '.'),
                    ];
                }
            }

            foreach (['jumlah_hari', 'jam_belajar_per_hari'] as $durField) {
                $newVal = $pData[$durField] ?? null;
                if ($newVal === null || isset($diffFields[$durField])) {
                    continue;
                }

                $effectiveOld = $durField === 'jumlah_hari'
                    ? ($pivot->jumlah_hari ?? $training->effective_days)
                    : ($pivot->jam_belajar_per_hari ?? $training->jam_belajar_per_hari);

                if ($effectiveOld === null || (int) $effectiveOld !== (int) $newVal) {
                    $diff[] = [
                        'field' => $durField,
                        'label' => self::DIFF_LABELS[$durField] ?? $durField,
                        'old' => $effectiveOld === null ? '–' : (string) (int) $effectiveOld,
                        'new' => (string) (int) $newVal,
                    ];
                }
            }
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $tData
     * @return array<string, mixed>
     */
    private function computeTrainingUpdates(Training $training, array $tData): array
    {
        $updates = [];
        foreach ([
            'lokasi_pelatihan', 'jenis', 'metode', 'kategori_pembelajaran', 'pembebanan',
            'rkap_sumber', 'kategori_program', 'klasifikasi_sertifikasi', 'tanggal_akhir',
            'jumlah_hari', 'jadwal_detail', 'nomor_surat', 'tanggal_surat',
            'bidang_pelatihan', 'jam_belajar_per_hari',
        ] as $field) {
            $val = $tData[$field] ?? null;
            if ($val === null || $val === '') {
                continue;
            }

            $oldRaw = $training->getAttribute($field);
            $oldVal = $oldRaw instanceof \DateTimeInterface ? $oldRaw->format('Y-m-d') : $oldRaw;
            if ((string) ($oldVal ?? '') !== (string) $val) {
                $updates[$field] = $val;
            }
        }

        $keterangan = $tData['keterangan'] ?? null;
        if (filled($keterangan) && (string) ($training->keterangan ?? '') !== (string) $keterangan) {
            $updates['keterangan'] = $keterangan;
        }

        return $updates;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractTrainingSnapshot(Training $training): array
    {
        return [
            'judul' => $training->judul,
            'lokasi_pelatihan' => $training->lokasi_pelatihan,
            'jenis' => $training->jenis,
            'metode' => $training->metode,
            'kategori_pembelajaran' => $training->kategori_pembelajaran,
            'pembebanan' => $training->pembebanan,
            'rkap_sumber' => $training->rkap_sumber,
            'kategori_program' => $training->kategori_program,
            'klasifikasi_sertifikasi' => $training->klasifikasi_sertifikasi,
            'tanggal_mulai' => $training->tanggal_mulai?->format('Y-m-d'),
            'tanggal_akhir' => $training->tanggal_akhir?->format('Y-m-d'),
            'jumlah_hari' => $training->jumlah_hari,
            'jadwal_detail' => $training->jadwal_detail,
            'penyelenggara' => $training->penyelenggara,
            'nomor_surat' => $training->nomor_surat,
            'tanggal_surat' => $training->tanggal_surat?->format('Y-m-d'),
            'keterangan' => $training->keterangan,
            'bidang_pelatihan' => $training->bidang_pelatihan,
            'jam_belajar_per_hari' => $training->jam_belajar_per_hari,
            'biaya_tiket_peserta' => (int) ($training->biaya_tiket_peserta ?? 0),
            'biaya_pelatihan' => (int) ($training->biaya_pelatihan ?? 0),
            'jumlah_man_hours' => (int) ($training->jumlah_man_hours ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function participantFingerprintPayload(array $row): array
    {
        return [
            'training_id' => isset($row['training_id']) ? (int) $row['training_id'] : null,
            'employee_nik' => isset($row['employee_nik']) ? (string) $row['employee_nik'] : null,
            'biaya_tiket' => isset($row['biaya_tiket']) && $row['biaya_tiket'] !== null ? (int) $row['biaya_tiket'] : null,
            'biaya_pelatihan' => isset($row['biaya_pelatihan']) && $row['biaya_pelatihan'] !== null ? (int) $row['biaya_pelatihan'] : null,
            'jumlah_hari' => isset($row['jumlah_hari']) && $row['jumlah_hari'] !== null ? (int) $row['jumlah_hari'] : null,
            'jam_belajar_per_hari' => isset($row['jam_belajar_per_hari']) && $row['jam_belajar_per_hari'] !== null ? (int) $row['jam_belajar_per_hari'] : null,
        ];
    }

    private function normalizeHeaderText(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', trim(str_replace('*', '', $text))) ?? '';

        return mb_strtolower($text);
    }

    /**
     * @param  array<int, mixed>  $rawCells
     */
    private function cellRaw(array $rawCells, ?int $colIndex): mixed
    {
        return $colIndex !== null ? ($rawCells[$colIndex] ?? null) : null;
    }

    /**
     * @param  array<int, mixed>  $rawCells
     */
    private function cellText(array $rawCells, ?int $colIndex): string
    {
        $val = $this->cellRaw($rawCells, $colIndex);
        if ($val === null) {
            return '';
        }

        if (is_float($val) && floor($val) === $val) {
            return (string) (int) $val;
        }

        return trim((string) $val);
    }

    /**
     * Menormalisasi NIK 8 digit termasuk notasi ilmiah Excel (`1.9003374E7` → `19003374`).
     *
     * @return array{0: ?string, 1: bool}
     */
    private function normalizeNik(mixed $raw): array
    {
        if ($raw === null) {
            return [null, false];
        }

        if (is_int($raw) || is_float($raw)) {
            $str = sprintf('%.0f', (float) $raw);
            if (preg_match('/^\d{8}$/', $str) === 1) {
                return [$str, is_float($raw)];
            }
            if (preg_match('/^\d{6,7}$/', $str) === 1) {
                return [str_pad($str, 8, '0', STR_PAD_LEFT), true];
            }

            return [null, false];
        }

        $text = trim((string) $raw);
        if ($text === '' || $text === '-') {
            return [null, false];
        }

        if (preg_match('/^\d+(?:\.\d+)?[eE][+\-]?\d+$/', $text) === 1) {
            $expanded = sprintf('%.0f', (float) $text);
            if (preg_match('/^\d{8}$/', $expanded) === 1) {
                return [$expanded, true];
            }
            if (preg_match('/^\d{6,7}$/', $expanded) === 1) {
                return [str_pad($expanded, 8, '0', STR_PAD_LEFT), true];
            }

            return [null, false];
        }

        $digits = preg_replace('/\.0+$/', '', $text) ?? $text;
        $digits = preg_replace('/\s+/', '', $digits) ?? $digits;

        if (preg_match('/^\d{8}$/', $digits) === 1) {
            return [$digits, $digits !== $text];
        }

        if (preg_match('/^\d{6,7}$/', $digits) === 1) {
            return [str_pad($digits, 8, '0', STR_PAD_LEFT), true];
        }

        return [null, false];
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function normalizeJenis(string $raw, string $metodePembelajaran = ''): array
    {
        $source = $raw !== '' ? $raw : $metodePembelajaran;
        $lower = mb_strtolower(trim($source));

        if ($lower === '') {
            return [null, false];
        }

        if (str_contains($lower, 'soft')) {
            return ['Soft Competency', $raw !== 'Soft Competency'];
        }

        if (str_contains($lower, 'hard')) {
            return ['Hard Competency', $raw !== 'Hard Competency'];
        }

        return [null, false];
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function normalizeMetode(string $raw, string $kategoriPembelajaran = ''): array
    {
        $source = $raw !== '' ? $raw : $kategoriPembelajaran;
        $lower = mb_strtolower(trim($source));

        if ($lower === '') {
            return [null, false];
        }

        if (str_contains($lower, 'hybrid') || str_contains($lower, 'blended')) {
            return ['Hybrid', $raw !== 'Hybrid'];
        }

        if (str_contains($lower, 'online') || str_contains($lower, 'daring') || str_contains($lower, 'e-learning')) {
            return ['Online', $raw !== 'Online'];
        }

        if (str_contains($lower, 'offline') || str_contains($lower, 'luring') || str_contains($lower, 'tatap muka') || str_contains($lower, 'klasikal')) {
            return ['Offline', $raw !== 'Offline'];
        }

        return [null, false];
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function normalizeKategoriPembelajaran(string $raw, ?string $metode): array
    {
        if ($raw === '') {
            return [null, false];
        }

        $lower = mb_strtolower(trim($raw));

        // Koreksi salah ketik umum (mis. "Palmco Intenship Pinter")
        if (str_contains($lower, 'internship') || str_contains($lower, 'intenship') || str_contains($lower, 'pinter')) {
            return ['70 - Palmco Internship Pinter', $raw !== '70 - Palmco Internship Pinter'];
        }
        if (str_contains($lower, 'on-the-job') || str_contains($lower, 'ojt') || str_contains($lower, 'penugasan')) {
            return ['70 - On-the-Job Assignment', $raw !== '70 - On-the-Job Assignment'];
        }
        if (str_contains($lower, 'coaching')) {
            return ['20 - Coaching', $raw !== '20 - Coaching'];
        }
        if (str_contains($lower, 'mentoring')) {
            return ['20 - Mentoring', $raw !== '20 - Mentoring'];
        }
        if (str_contains($lower, 'online')) {
            return ['10 - Online Learning', $raw !== '10 - Online Learning'];
        }
        if (str_contains($lower, 'offline')) {
            return ['10 - Offline Learning', $raw !== '10 - Offline Learning'];
        }

        if (in_array($raw, Training::KATEGORI_PEMBELAJARAN_LIST, true)) {
            return [$raw, false];
        }

        $fallback = $metode === 'Online' ? '10 - Online Learning' : ($metode === 'Offline' ? '10 - Offline Learning' : null);

        return [$fallback, $fallback !== null];
    }

    /**
     * @return array{0: ?string, 1: bool}
     */
    private function normalizeBidang(string $raw): array
    {
        $upper = mb_strtoupper(trim($raw));
        if ($upper === '') {
            return [null, false];
        }

        if ($upper === 'UMUM') {
            return ['UMU', true];
        }

        if (array_key_exists($upper, Position::BIDANG_LIST)) {
            return [$upper, $upper !== $raw];
        }

        return [null, false];
    }

    private function normalizeKategoriProgramText(string $raw): ?string
    {
        if ($raw === '') {
            return null;
        }

        return str_replace(
            ['Sustainablity', 'Genaral Affaits'],
            ['Sustainability', 'General Affairs'],
            trim($raw)
        );
    }

    /**
     * Mengurai tanggal mulai & tanggal akhir dari kolom terpisah atau kolom `TANGGAL PELAKSANAAN` Diklat Holding
     * (mendukung serial Excel, rentang satu bulan, rentang lintas bulan, tanggal dipisah koma, dan multi-tahap PLDP).
     *
     * @param  array<int, mixed>  $rawCells
     * @param  array<string, int>  $headerMap
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: bool}
     */
    private function resolveDates(array $rawCells, array $headerMap, string $format): array
    {
        if ($format === 'template' || (isset($headerMap['tanggal_mulai']) && isset($headerMap['tanggal_akhir']))) {
            $start = $this->parseSingleDate($this->cellRaw($rawCells, $headerMap['tanggal_mulai'] ?? null));
            $end = $this->parseSingleDate($this->cellRaw($rawCells, $headerMap['tanggal_akhir'] ?? null));
            if ($start !== null && $end === null) {
                $end = $start;
            }

            return [$start, $end, null, false];
        }

        $rawExec = $this->cellRaw($rawCells, $headerMap['tanggal_pelaksanaan'] ?? null);
        $rawText = is_scalar($rawExec) ? trim((string) $rawExec) : '';
        $tahunFallback = $this->parseOptionalInt($this->cellRaw($rawCells, $headerMap['tahun_pelaksanaan'] ?? null)) ?? now()->year;

        // 1. Tanggal tunggal (serial Excel atau ISO/DMY)
        $single = $this->parseSingleDate($rawExec);
        if ($single !== null) {
            return [$single, $single, null, false];
        }

        $jadwalDetail = str_contains($rawText, "\n") || str_contains($rawText, ':') ? $rawText : null;

        // 2. Ekstrak semua pasangan rentang atau tanggal berbahasa Indonesia dalam teks
        if ($rawText !== '' && $rawText !== '-') {
            [$minDate, $maxDate, $textNormalized] = $this->extractDateRangeFromIndonesianText($rawText, $tahunFallback);
            if ($minDate !== null && $maxDate !== null) {
                return [$minDate, $maxDate, $jadwalDetail, $jadwalDetail !== null || $textNormalized];
            }
        }

        // 3. Cadangan dari Bulan + Tahun Pelaksanaan
        $bulanText = mb_strtolower($this->cellText($rawCells, $headerMap['bulan_pelaksanaan'] ?? null));
        if (isset(self::INDONESIAN_MONTHS[$bulanText])) {
            $d = Carbon::create($tahunFallback, self::INDONESIAN_MONTHS[$bulanText], 1)->format('Y-m-d');

            return [$d, $d, $rawText !== '' && $rawText !== '-' ? $rawText : null, true];
        }

        return [null, null, null, false];
    }

    /**
     * Menormalisasi tahun yang terbaca pada teks tanggal berbahasa Indonesia agar kesalahan ketik tahun
     * (mis. "2926" alih-alih "2026") memakai tahun pelaksanaan fallback yang sah.
     *
     * @return array{0: int, 1: bool}
     */
    private function normalizeParsedYear(int $year, int $defaultYear): array
    {
        if ($year >= Training::TAHUN_MIN && $year <= Training::TAHUN_MAX) {
            return [$year, false];
        }

        $safeFallback = ($defaultYear >= Training::TAHUN_MIN && $defaultYear <= Training::TAHUN_MAX)
            ? $defaultYear
            : (int) now()->year;

        return [$safeFallback, true];
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: bool}
     */
    private function extractDateRangeFromIndonesianText(string $text, int $defaultYear): array
    {
        $dates = [];
        $normalized = false;
        $monthPattern = implode('|', array_keys(self::INDONESIAN_MONTHS));

        // Pola A: lintas bulan "25 Mei - 6 Juni 2026" atau "28 Desember 2025 - 03 Januari 2026"
        if (preg_match_all(
            "/(\d{1,2})\s+({$monthPattern})(?:\s+(\d{4}))?\s*(?:-|s\.?d\.?|–)\s*(\d{1,2})\s+({$monthPattern})(?:\s+(\d{4}))?/iu",
            $text,
            $crossMatches,
            PREG_SET_ORDER
        )) {
            foreach ($crossMatches as $m) {
                $rawY2 = isset($m[6]) && $m[6] !== '' ? (int) $m[6] : $defaultYear;
                [$y2, $y2Norm] = $this->normalizeParsedYear($rawY2, $defaultYear);
                $rawY1 = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $y2;
                [$y1, $y1Norm] = $this->normalizeParsedYear($rawY1, $y2);
                $normalized = $normalized || $y1Norm || $y2Norm;
                $m1 = self::INDONESIAN_MONTHS[mb_strtolower($m[2])];
                $m2 = self::INDONESIAN_MONTHS[mb_strtolower($m[5])];
                $dates[] = $this->safeDate($y1, $m1, (int) $m[1]);
                $dates[] = $this->safeDate($y2, $m2, (int) $m[4]);
            }
        }

        // Pola B: satu bulan ("29 - 30 Januari 2026") atau ringkas lintas bulan ("27 - 04 Maret 2026")
        if (preg_match_all(
            "/(\d{1,2})\s*(?:-|s\.?d\.?|–)\s*(\d{1,2})\s+({$monthPattern})(?:\s+(\d{4}))?/iu",
            $text,
            $sameMatches,
            PREG_SET_ORDER
        )) {
            foreach ($sameMatches as $m) {
                $rawY = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : $defaultYear;
                [$y, $yNorm] = $this->normalizeParsedYear($rawY, $defaultYear);
                $normalized = $normalized || $yNorm;
                $mo = self::INDONESIAN_MONTHS[mb_strtolower($m[3])];
                $day1 = (int) $m[1];
                $day2 = (int) $m[2];

                if ($day1 > $day2) {
                    $prev = Carbon::create($y, $mo, 1)->subMonth();
                    $dates[] = $this->safeDate($prev->year, $prev->month, $day1);
                    $dates[] = $this->safeDate($y, $mo, $day2);
                    $normalized = true;
                } else {
                    $dates[] = $this->safeDate($y, $mo, $day1);
                    $dates[] = $this->safeDate($y, $mo, $day2);
                }
            }
        }

        // Pola C: daftar tanggal dengan pemisah koma, '&', atau 'dan' ("22,27,28 Januari 2026", "06 & 11 Februari 2026")
        if (preg_match_all(
            "/(\d{1,2}(?:\s*(?:,|&|\bdan\b)\s*\d{1,2})+)\s+({$monthPattern})(?:\s+(\d{4}))?/iu",
            $text,
            $listMatches,
            PREG_SET_ORDER
        )) {
            foreach ($listMatches as $m) {
                $rawY = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $defaultYear;
                [$y, $yNorm] = $this->normalizeParsedYear($rawY, $defaultYear);
                $normalized = $normalized || $yNorm;
                $mo = self::INDONESIAN_MONTHS[mb_strtolower($m[2])];
                $dayTokens = preg_split('/\s*(?:,|&|\bdan\b)\s*/iu', $m[1]) ?: [];
                foreach ($dayTokens as $dayStr) {
                    $trimmedDay = trim($dayStr);
                    if ($trimmedDay !== '' && is_numeric($trimmedDay)) {
                        $dates[] = $this->safeDate($y, $mo, (int) $trimmedDay);
                    }
                }
            }
        }

        // Pola D: tanggal tunggal "15 Januari 2026"
        if (preg_match_all(
            "/\b(\d{1,2})\s+({$monthPattern})\s+(\d{4})\b/iu",
            $text,
            $singleMatches,
            PREG_SET_ORDER
        )) {
            foreach ($singleMatches as $m) {
                [$y, $yNorm] = $this->normalizeParsedYear((int) $m[3], $defaultYear);
                $normalized = $normalized || $yNorm;
                $dates[] = $this->safeDate($y, self::INDONESIAN_MONTHS[mb_strtolower($m[2])], (int) $m[1]);
            }
        }

        $valid = array_values(array_filter($dates));
        if ($valid === []) {
            return [null, null, $normalized];
        }

        sort($valid);

        return [$valid[0], end($valid), $normalized];
    }

    private function safeDate(int $year, int $month, int $day): ?string
    {
        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private function parseSingleDate(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        if (is_numeric($raw) && (float) $raw >= 20000 && (float) $raw <= 80000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $raw))->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        $text = trim((string) $raw);
        if ($text === '' || $text === '-') {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:Z|[+\-]\d{2}:?\d{2})?)?$/', $text, $isoMatches) === 1) {
            return $this->safeDate((int) $isoMatches[1], (int) $isoMatches[2], (int) $isoMatches[3]);
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y/m/d'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $text);
                if ($dt !== false && $dt->format($fmt) === $text) {
                    return $dt->format('Y-m-d');
                }
            } catch (\Throwable) {
                // lanjutkan
            }
        }

        $monthPattern = implode('|', array_keys(self::INDONESIAN_MONTHS));
        if (preg_match("/^(\d{1,2})\s+({$monthPattern})\s+(\d{4})$/iu", $text, $m) === 1) {
            return $this->safeDate((int) $m[3], self::INDONESIAN_MONTHS[mb_strtolower($m[2])], (int) $m[1]);
        }

        return null;
    }

    private function parseOptionalInt(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            return (int) round((float) $raw);
        }

        $text = trim((string) $raw);
        if ($text === '' || $text === '-') {
            return null;
        }

        if (is_numeric($text)) {
            return (int) round((float) $text);
        }

        return null;
    }

    private function parseOptionalCurrencyInt(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '' || $trimmed === '-') {
                return null;
            }
        }

        return $this->parseCurrencyInt($raw);
    }

    private function parseCurrencyInt(mixed $raw): int
    {
        if ($raw === null) {
            return 0;
        }

        if (is_int($raw) || is_float($raw)) {
            return (int) round((float) $raw);
        }

        $text = trim((string) $raw);
        if ($text === '' || $text === '-') {
            return 0;
        }

        $stripped = preg_replace('/^(?:rp|idr)\.?\s*/iu', '', $text) ?? $text;
        $stripped = preg_replace('/\s+/', '', $stripped) ?? $stripped;

        // Format Indonesia dengan desimal koma: "500.000,00" atau "500000,00"
        if (preg_match('/^-?(?:\d{1,3}(?:\.\d{3})+|\d+),\d{1,2}$/', $stripped) === 1) {
            $normalized = str_replace(['.', ','], ['', '.'], $stripped);

            return (int) round((float) $normalized);
        }

        // Format internasional / float Excel teks dengan desimal titik: "500,000.00" atau "500000.00"
        if (preg_match('/^-?(?:\d{1,3}(?:,\d{3})+|\d+)\.\d{1,2}$/', $stripped) === 1) {
            $normalized = str_replace(',', '', $stripped);

            return (int) round((float) $normalized);
        }

        $cleaned = preg_replace('/[^\d\-]/', '', $stripped) ?? '';

        return is_numeric($cleaned) ? (int) $cleaned : 0;
    }
}
