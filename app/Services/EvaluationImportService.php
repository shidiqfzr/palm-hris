<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeAssessment;
use App\Models\Evaluation;
use App\Models\EvaluationImportChange;
use App\Models\EvaluationImportLog;
use App\Models\MasterAuditLog;
use App\Models\User;
use App\Support\ImportBatchHelper;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EvaluationImportService
{
    private const STAGING_DIR = 'imports/evaluations';

    private const CACHE_PREVIEW_PREFIX = 'evaluation_import:';

    private const CACHE_FAILED_PREFIX = 'evaluation_import_failed:';

    private const CACHE_REPORT_PREFIX = 'evaluation_import_report:';

    private const CACHE_TTL_MINUTES = 120;

    private const INDONESIAN_MONTHS = [
        'januari' => 1, 'jan' => 1,
        'februari' => 2, 'feb' => 2,
        'maret' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4,
        'mei' => 5, 'may' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'agustus' => 8, 'agu' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10, 'oct' => 10,
        'november' => 11, 'nov' => 11,
        'desember' => 12, 'des' => 12, 'dec' => 12,
    ];

    private const EVAL_DIFF_LABELS = [
        'sistem_kinerja' => 'Sistem Kinerja',
        'skor_smkbk_9box' => 'Skor Kinerja',
        'performance_rating' => 'Performance Rating',
        'skor_cli_9box' => 'Skor CLI',
        'kategori_9box' => 'Kategori 9-Box',
        'bidang_tugas' => 'Bidang Fungsional',
        'jabatan' => 'Jabatan (Periode)',
        'unit_kerja' => 'Unit Kerja (Periode)',
        'rm_level' => 'RM Band (Periode)',
        'keterangan' => 'Catatan',
    ];

    private const ASSESS_DIFF_LABELS = [
        'expired_at' => 'Masa Berlaku Asesmen',
        'jabatan' => 'Jabatan (Saat Asesmen)',
        'unit_kerja' => 'Unit Kerja (Saat Asesmen)',
        'rm_level' => 'RM Band (Saat Asesmen)',
        'skor' => 'Skor Asesmen',
        'kategori_hasil' => 'Kategori Hasil',
        'lembaga_asesmen' => 'Lembaga Asesmen',
        'keterangan' => 'Catatan',
    ];

    public function __construct(
        private ?EvaluationPositionResolver $positionResolver = null,
    ) {
        $this->positionResolver ??= app(EvaluationPositionResolver::class);
    }

    /**
     * Membaca berkas Excel, mendeteksi format (Template Baku atau Rekap Multi-Tahun),
     * melakukan analisis diff per baris, dan menyimpan sesi pratinjau terenkripsi (UU PDP).
     *
     * @return array<string, mixed>
     */
    public function preview(UploadedFile $file, ?User $actor = null): array
    {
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
            $ttl,
        );

        Cache::put(
            self::CACHE_FAILED_PREFIX.$token,
            Crypt::encryptString(json_encode([
                'user_id' => $userId,
                'errors' => $analyzed['errors'],
                'file_name' => $file->getClientOriginalName(),
            ], JSON_THROW_ON_ERROR)),
            $ttl,
        );

        return array_merge($analyzed['summary'], [
            'token' => $token,
            'sha256' => $sha256,
            'file_name' => $file->getClientOriginalName(),
            'original_name' => $file->getClientOriginalName(),
            'file_size' => $fileSize,
            'summary' => $analyzed['summary'],
            'skipped_rows' => array_slice($parsed['skipped'], 0, 50),
            'sample_evaluations' => array_slice($parsed['evaluations'], 0, 10),
            'sample_assessments' => array_slice($parsed['assessments'], 0, 10),
        ]);
    }

    /**
     * Mengambil sesi pratinjau terenkripsi hanya jika dimiliki pengguna yang sama.
     *
     * @return array<string, mixed>|null
     */
    public function getOwnedPreview(string $token, int $userId): ?array
    {
        return $this->readEncryptedSession(self::CACHE_PREVIEW_PREFIX.$token, $userId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOwnedFailedRows(string $token, int $userId): ?array
    {
        return $this->readEncryptedSession(self::CACHE_FAILED_PREFIX.$token, $userId);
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
        return $this->readEncryptedSession(self::CACHE_REPORT_PREFIX.$token, $userId);
    }

    /**
     * Menyimpan hasil pratinjau tervalidasi ke database secara atomik dan merekam snapshot rollback terenkripsi.
     *
     * @return array<string, mixed>
     */
    public function commit(string $token, ?User $actor = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(180);
        }

        $encrypted = Cache::get(self::CACHE_PREVIEW_PREFIX.$token);
        if (! is_string($encrypted) || $encrypted === '') {
            throw new \RuntimeException('Sesi pratinjau impor tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang berkas.');
        }

        $session = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        $actorId = $actor?->id ?? auth()->id();
        if (! empty($session['user_id']) && $actorId !== null && (int) $session['user_id'] !== (int) $actorId) {
            throw new \RuntimeException('Sesi impor ini bukan milik akun Anda.');
        }

        $relativePath = (string) ($session['path'] ?? '');
        $fullPath = Storage::disk('local')->path($relativePath);
        if (! is_file($fullPath)) {
            Cache::forget(self::CACHE_PREVIEW_PREFIX.$token);
            throw new \RuntimeException('Berkas staging impor tidak ditemukan. Silakan unggah ulang berkas.');
        }

        $currentHash = hash_file('sha256', $fullPath) ?: '';
        if (! hash_equals((string) ($session['sha256'] ?? ''), $currentHash)) {
            Cache::forget(self::CACHE_PREVIEW_PREFIX.$token);
            @unlink($fullPath);
            throw new \RuntimeException('Berkas berubah sejak pratinjau dilakukan. Proses dibatalkan demi integritas data.');
        }

        Cache::forget(self::CACHE_PREVIEW_PREFIX.$token);

        $summary = $session['summary'] ?? [];
        $rows = $session['rows'] ?? [];
        $errors = $session['errors'] ?? [];

        try {
            $evalSaved = 0;
            $assessSaved = 0;
            $evalCreated = 0;
            $evalUpdated = 0;
            $assessCreated = 0;
            $assessUpdated = 0;
            $unchanged = 0;
            $log = null;

            DB::transaction(function () use (
                $token,
                $session,
                $summary,
                $rows,
                $errors,
                $actor,
                $actorId,
                &$evalSaved,
                &$assessSaved,
                &$evalCreated,
                &$evalUpdated,
                &$assessCreated,
                &$assessUpdated,
                &$unchanged,
                &$log,
            ): void {
                $effectiveActor = $actor ?? auth()->user();

                $log = EvaluationImportLog::create([
                    'token' => $token,
                    'user_id' => $actorId,
                    'user_name' => $effectiveActor?->name ?? 'Pengelola SDM',
                    'file_name' => (string) ($session['original_name'] ?? 'berkas.xlsx'),
                    'file_size' => (int) ($session['file_size'] ?? 0),
                    'file_sha256' => (string) ($session['sha256'] ?? ''),
                    'format_detected' => (string) ($session['format'] ?? 'template_baku'),
                    'status' => EvaluationImportLog::STATUS_COMPLETED,
                    'committed_at' => now(),
                    'normalizations_count' => (int) ($summary['normalizations_count'] ?? 0),
                    'skipped_count' => (int) ($summary['skipped'] ?? 0),
                    'metadata' => [
                        'total_rows' => (int) ($summary['total_processed'] ?? (count($rows) + count($errors))),
                        'errors' => ImportBatchHelper::sanitizeSkippedRows((array) $errors),
                    ],
                ]);

                $evalNiks = [];
                $assessNiks = [];
                foreach ($rows as $row) {
                    if (($row['action'] ?? 'UNCHANGED') === 'UNCHANGED') {
                        continue;
                    }
                    $nik = (string) ($row['payload']['employee_nik'] ?? '');
                    if ($nik === '') {
                        continue;
                    }
                    if (($row['record_type'] ?? '') === EvaluationImportChange::TYPE_EVALUATION) {
                        $evalNiks[] = $nik;
                    } else {
                        $assessNiks[] = $nik;
                    }
                }

                $existingEvals = [];
                foreach (array_chunk(array_values(array_unique($evalNiks)), 500) as $nikChunk) {
                    foreach (Evaluation::query()->whereIn('employee_nik', $nikChunk)->get() as $ev) {
                        $existingEvals[$ev->employee_nik.'|'.$ev->tahun] = $ev;
                    }
                }

                $existingAssessments = [];
                foreach (array_chunk(array_values(array_unique($assessNiks)), 500) as $nikChunk) {
                    foreach (EmployeeAssessment::query()->whereIn('employee_nik', $nikChunk)->get() as $as) {
                        $key = $as->employee_nik.'|'.($as->tanggal_pelaksanaan?->toDateString() ?? '').'|'.($as->keterangan_kompetensi ?? '');
                        $existingAssessments[$key] = $as;
                    }
                }

                $now = now()->format('Y-m-d H:i:s');
                $changeInsertBuffer = [];

                foreach ($rows as $row) {
                    $action = $row['action'] ?? 'UNCHANGED';
                    if ($action === 'UNCHANGED') {
                        $unchanged++;

                        continue;
                    }

                    $payload = $row['payload'];

                    if ($row['record_type'] === EvaluationImportChange::TYPE_EVALUATION) {
                        $evalKey = $payload['employee_nik'].'|'.$payload['tahun'];
                        $existing = $existingEvals[$evalKey] ?? null;

                        $attributes = [
                            'sistem_kinerja' => $payload['sistem_kinerja'],
                            'skor_smkbk_9box' => $payload['skor_smkbk_9box'],
                            'performance_rating' => $payload['performance_rating'],
                            'skor_cli_9box' => $payload['skor_cli_9box'],
                            'kategori_9box' => $payload['kategori_9box'],
                            'bidang_tugas' => $payload['bidang_tugas'],
                            'jabatan' => $payload['jabatan'] ?? null,
                            'unit_kerja' => $payload['unit_kerja'] ?? null,
                            'rm_level' => $payload['rm_level'] ?? null,
                            'keterangan' => $payload['keterangan'],
                        ];

                        if ($existing) {
                            $before = $existing->only(array_keys($attributes));
                            $existing->update($attributes);
                            $targetRecord = $existing->fresh();
                            $changeAction = 'UPDATE';
                            $evalUpdated++;
                        } else {
                            $targetRecord = Evaluation::create([
                                'employee_nik' => $payload['employee_nik'],
                                'tahun' => $payload['tahun'],
                            ] + $attributes);
                            $before = null;
                            $changeAction = 'CREATE';
                            $evalCreated++;
                        }

                        $existingEvals[$evalKey] = $targetRecord;

                        $changeInsertBuffer[] = $this->buildChangeRow(
                            $log->id,
                            EvaluationImportChange::TYPE_EVALUATION,
                            $targetRecord->id,
                            $payload['employee_nik'],
                            $changeAction,
                            $before,
                            $this->fingerprintRecord($targetRecord),
                            $now,
                        );
                        $evalSaved++;
                    } else {
                        $assessKey = $payload['employee_nik'].'|'.($payload['tanggal_pelaksanaan'] ?? '').'|'.($payload['keterangan_kompetensi'] ?? '');
                        $existing = $existingAssessments[$assessKey] ?? null;

                        $attributes = [
                            'expired_at' => $payload['expired_at'],
                            'jabatan' => $payload['jabatan'] ?? null,
                            'unit_kerja' => $payload['unit_kerja'] ?? null,
                            'rm_level' => $payload['rm_level'] ?? null,
                            'skor' => $payload['skor'],
                            'kategori_hasil' => $payload['kategori_hasil'],
                            'lembaga_asesmen' => $payload['lembaga_asesmen'],
                            'keterangan' => $payload['keterangan'],
                        ];

                        if ($existing) {
                            $before = $existing->only(array_keys($attributes));
                            $before['expired_at'] = $existing->expired_at?->toDateString();
                            $existing->update($attributes);
                            $targetRecord = $existing->fresh();
                            $changeAction = 'UPDATE';
                            $assessUpdated++;
                        } else {
                            $targetRecord = EmployeeAssessment::create([
                                'employee_nik' => $payload['employee_nik'],
                                'tanggal_pelaksanaan' => $payload['tanggal_pelaksanaan'],
                                'keterangan_kompetensi' => $payload['keterangan_kompetensi'],
                            ] + $attributes);
                            $before = null;
                            $changeAction = 'CREATE';
                            $assessCreated++;
                        }

                        $existingAssessments[$assessKey] = $targetRecord;

                        $changeInsertBuffer[] = $this->buildChangeRow(
                            $log->id,
                            EvaluationImportChange::TYPE_ASSESSMENT,
                            $targetRecord->id,
                            $payload['employee_nik'],
                            $changeAction,
                            $before,
                            $this->fingerprintRecord($targetRecord),
                            $now,
                        );
                        $assessSaved++;
                    }
                }

                foreach (array_chunk($changeInsertBuffer, 100) as $changeChunk) {
                    DB::table('evaluation_import_changes')->insert($changeChunk);
                }

                $log->update([
                    'evaluations_created' => $evalCreated,
                    'evaluations_updated' => $evalUpdated,
                    'assessments_created' => $assessCreated,
                    'assessments_updated' => $assessUpdated,
                    'unchanged_count' => $unchanged,
                ]);

                MasterAuditLog::record(
                    $effectiveActor,
                    'evaluation.imported',
                    'evaluation_import',
                    $log->id,
                    'Impor Excel Penilaian ('.($session['original_name'] ?? 'berkas.xlsx').')',
                    null,
                    [
                        'jumlah_baris' => $evalSaved + $assessSaved,
                        'berkas' => $session['original_name'] ?? 'berkas.xlsx',
                    ],
                );
            });

            $commitSummary = [
                'evaluations_saved' => $evalSaved,
                'assessments_saved' => $assessSaved,
                'evaluations_create' => $evalCreated,
                'evaluations_update' => $evalUpdated,
                'assessments_create' => $assessCreated,
                'assessments_update' => $assessUpdated,
                'created' => $evalCreated + $assessCreated,
                'updated' => $evalUpdated + $assessUpdated,
                'unchanged' => $unchanged,
                'skipped' => count($errors),
                'skipped_count' => count($errors),
                'normalizations_count' => (int) ($summary['normalizations_count'] ?? 0),
                'format_label' => (string) ($summary['format_label'] ?? ''),
                'log_id' => $log?->id,
                'batch_url' => route('admin.evaluations.import.batches.index'),
            ];

            Cache::put(
                self::CACHE_REPORT_PREFIX.$token,
                Crypt::encryptString(json_encode([
                    'user_id' => $actorId,
                    'file_name' => $session['original_name'] ?? 'berkas.xlsx',
                    'sha256' => $session['sha256'] ?? '',
                    'actor_name' => ($actor ?? auth()->user())?->name ?? 'Pengelola SDM',
                    'committed_at' => now()->translatedFormat('d M Y H:i').' WIB',
                    'summary' => $commitSummary,
                    'errors' => $errors,
                ], JSON_THROW_ON_ERROR)),
                now()->addMinutes(self::CACHE_TTL_MINUTES),
            );

            return $commitSummary;
        } finally {
            @unlink($fullPath);
        }
    }

    /**
     * Memeriksa kesiapan pembatalan batch impor penilaian sebelum dialog konfirmasi dibuka.
     *
     * @return array{ready: bool, total: int, conflicts: int}
     */
    public function rollbackReadiness(EvaluationImportLog $log): array
    {
        $changes = $log->changes()->get();
        $conflicts = $changes->isNotEmpty() ? $this->countRollbackConflicts($changes) : 0;

        return [
            'ready' => $changes->isNotEmpty() && $conflicts === 0,
            'total' => $log->totalAffected(),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Membatalkan satu batch impor penilaian dalam masa pembatalan (undo) secara atomik.
     *
     * @return array{deleted: int, restored: int}
     */
    public function rollback(EvaluationImportLog $log, User $actor, string $reason, ?string $confirmation = null): array
    {
        if (PHP_SAPI !== 'cli') {
            @set_time_limit(300);
        }

        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            throw new \RuntimeException('Alasan pembatalan wajib diisi 10 sampai 500 karakter.');
        }

        $totalAffected = $log->totalAffected();
        if (ImportBatchHelper::requiresTypedConfirmation($totalAffected)
            && strcasecmp(trim((string) $confirmation), ImportBatchHelper::CONFIRMATION_WORD) !== 0) {
            throw new \RuntimeException('Pembatalan ini menyentuh '.$totalAffected.' data penilaian dan asesmen. Ketik kata '.ImportBatchHelper::CONFIRMATION_WORD.' untuk mengonfirmasi.');
        }

        $deleted = 0;
        $restored = 0;

        DB::transaction(function () use ($log, $actor, $reason, &$deleted, &$restored): void {
            $lockedLog = EvaluationImportLog::query()->lockForUpdate()->findOrFail($log->id);

            if (! $lockedLog->isWithinUndoWindow()) {
                throw new \RuntimeException('Batch impor ini sudah melewati batas waktu pembatalan atau sudah dibatalkan.');
            }

            $changes = $lockedLog->changes()->orderByDesc('id')->get();
            if ($changes->isEmpty()) {
                throw new \RuntimeException('Rekaman cadangan untuk pembatalan batch ini sudah tidak tersedia.');
            }

            // Periksa apakah ada rekaman yang sudah diubah atau dihapus manual sesudah impor (all-or-nothing).
            $conflicts = $this->countRollbackConflicts($changes);
            if ($conflicts > 0) {
                throw new \RuntimeException('Pembatalan ditolak: terdapat data penilaian atau asesmen yang telah diubah atau dihapus secara manual setelah impor.');
            }

            foreach ($changes as $change) {
                $modelClass = $change->record_type === EvaluationImportChange::TYPE_EVALUATION
                    ? Evaluation::class
                    : EmployeeAssessment::class;

                $record = $modelClass::find($change->record_id);

                if ($change->action === 'CREATE') {
                    if ($record) {
                        $record->delete();
                        $deleted++;
                    }
                } elseif ($change->action === 'UPDATE') {
                    $before = $change->getBeforeData();
                    if ($record && is_array($before)) {
                        $record->fill($before)->save();
                        $restored++;
                    }
                }

                // Minimisasi data pribadi setelah rollback
                if ($change->before_snapshot !== null) {
                    $change->update(['before_snapshot' => null]);
                }
            }

            $lockedLog->update([
                'status' => EvaluationImportLog::STATUS_ROLLED_BACK,
                'rolled_back_at' => now(),
                'rolled_back_by' => $actor->id,
                'rolled_back_by_name' => $actor->name,
                'rollback_reason' => $reason,
            ]);

            MasterAuditLog::record(
                $actor,
                'evaluation.import_rolled_back',
                'evaluation_import',
                $lockedLog->id,
                'Pembatalan Impor Penilaian ('.$lockedLog->file_name.')',
                null,
                [
                    'jumlah_baris' => $deleted + $restored,
                    'berkas' => $lockedLog->file_name,
                ],
                $reason,
            );
        });

        return ['deleted' => $deleted, 'restored' => $restored];
    }

    /**
     * Menghitung jumlah rekaman penilaian/asesmen yang telah diubah setelah impor.
     *
     * @param  Collection<int, EvaluationImportChange>  $changes
     */
    private function countRollbackConflicts(Collection $changes): int
    {
        $conflicts = 0;

        foreach ($changes as $change) {
            if ($change->after_fingerprint === null) {
                continue;
            }

            $modelClass = $change->record_type === EvaluationImportChange::TYPE_EVALUATION
                ? Evaluation::class
                : EmployeeAssessment::class;

            $record = $modelClass::find($change->record_id);
            if (! $record || ! hash_equals($change->after_fingerprint, $this->fingerprintRecord($record))) {
                $conflicts++;
            }
        }

        return $conflicts;
    }

    /**
     * Menghapus berkas staging impor penilaian yang terbengkalai melewati batas jam (UU PDP).
     */
    public function purgeExpiredFiles(int $hours = 2): int
    {
        $dir = Storage::disk('local')->path(self::STAGING_DIR);
        if (! is_dir($dir)) {
            return 0;
        }

        $cutoff = now()->subHours($hours)->getTimestamp();
        $deleted = 0;

        foreach (glob($dir.DIRECTORY_SEPARATOR.'*.xlsx') ?: [] as $file) {
            if (is_file($file) && filemtime($file) !== false && filemtime($file) < $cutoff) {
                if (@unlink($file)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /**
     * Menghapus snapshot pra-impor terenkripsi yang telah melewati batas waktu pembatalan (UU PDP).
     */
    public function purgeExpiredSnapshots(): int
    {
        $undoDays = (int) config('hris.import.undo_window_days', 7);
        $cutoff = now()->subDays($undoDays);

        $expiredLogIds = EvaluationImportLog::query()
            ->where(function ($q) use ($cutoff): void {
                $q->where('committed_at', '<', $cutoff)
                    ->orWhere(function ($sub) use ($cutoff): void {
                        $sub->whereNull('committed_at')->where('created_at', '<', $cutoff);
                    });
            })
            ->pluck('id');

        if ($expiredLogIds->isEmpty()) {
            return 0;
        }

        return EvaluationImportChange::query()
            ->whereIn('import_log_id', $expiredLogIds)
            ->whereNotNull('before_snapshot')
            ->update(['before_snapshot' => null]);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @return array<string, mixed>
     */
    private function buildChangeRow(
        int $logId,
        string $recordType,
        int $recordId,
        string $nik,
        string $action,
        ?array $before,
        ?string $afterFingerprint,
        string $timestamp,
    ): array {
        return [
            'import_log_id' => $logId,
            'record_type' => $recordType,
            'record_id' => $recordId,
            'employee_nik' => $nik,
            'action' => $action,
            'before_snapshot' => $before === null
                ? null
                : Crypt::encryptString(json_encode($before, JSON_THROW_ON_ERROR)),
            'after_fingerprint' => $afterFingerprint,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }

    private function fingerprintRecord(Evaluation|EmployeeAssessment $record): string
    {
        if ($record instanceof Evaluation) {
            $data = [
                'employee_nik' => $record->employee_nik,
                'tahun' => (int) $record->tahun,
                'sistem_kinerja' => $record->sistem_kinerja,
                'skor_smkbk_9box' => $record->skor_smkbk_9box !== null ? round((float) $record->skor_smkbk_9box, 2) : null,
                'performance_rating' => $record->performance_rating,
                'skor_cli_9box' => $record->skor_cli_9box !== null ? round((float) $record->skor_cli_9box, 2) : null,
                'kategori_9box' => $record->kategori_9box,
                'bidang_tugas' => $record->bidang_tugas,
                'jabatan' => $record->jabatan,
                'unit_kerja' => $record->unit_kerja,
                'rm_level' => $record->rm_level,
                'keterangan' => $record->keterangan,
            ];
        } else {
            $data = [
                'employee_nik' => $record->employee_nik,
                'tanggal_pelaksanaan' => $record->tanggal_pelaksanaan?->toDateString(),
                'expired_at' => $record->expired_at?->toDateString(),
                'jabatan' => $record->jabatan,
                'unit_kerja' => $record->unit_kerja,
                'rm_level' => $record->rm_level,
                'skor' => $record->skor !== null ? round((float) $record->skor, 2) : null,
                'kategori_hasil' => $record->kategori_hasil,
                'keterangan_kompetensi' => $record->keterangan_kompetensi,
                'lembaga_asesmen' => $record->lembaga_asesmen,
                'keterangan' => $record->keterangan,
            ];
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readEncryptedSession(string $cacheKey, int $userId): ?array
    {
        $encrypted = Cache::get($cacheKey);
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $decoded = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        if (! empty($decoded['user_id']) && (int) $decoded['user_id'] !== $userId) {
            return null;
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{rows: list<array<string, mixed>>, errors: list<array<string, mixed>>, summary: array<string, mixed>}
     */
    private function analyzeDiffs(array $parsed): array
    {
        $parsedNiks = collect($parsed['evaluations'])
            ->pluck('employee_nik')
            ->merge(collect($parsed['assessments'])->pluck('employee_nik'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $employees = $parsedNiks === []
            ? collect()
            : Employee::query()
                ->whereIn('nik', $parsedNiks)
                ->get(['nik', 'nama', 'jabatan', 'unit_kerja'])
                ->keyBy('nik');

        $existingEvals = $parsedNiks === []
            ? collect()
            : Evaluation::query()
                ->whereIn('employee_nik', $parsedNiks)
                ->get()
                ->keyBy(fn (Evaluation $e) => $e->employee_nik.'|'.$e->tahun);

        $existingAssessments = $parsedNiks === []
            ? collect()
            : EmployeeAssessment::query()
                ->whereIn('employee_nik', $parsedNiks)
                ->get()
                ->keyBy(fn (EmployeeAssessment $a) => $a->employee_nik.'|'.($a->tanggal_pelaksanaan?->toDateString() ?? '').'|'.($a->keterangan_kompetensi ?? ''));

        $rows = [];
        $evalCreate = 0;
        $evalUpdate = 0;
        $evalUnchanged = 0;
        $assessCreate = 0;
        $assessUpdate = 0;
        $assessUnchanged = 0;

        foreach ($parsed['evaluations'] as $item) {
            $nik = $item['employee_nik'];
            $emp = $employees->get($nik);
            $key = $nik.'|'.$item['tahun'];
            /** @var Evaluation|null $existing */
            $existing = $existingEvals->get($key);

            $diff = [];
            if ($existing === null) {
                $action = 'CREATE';
                $evalCreate++;
            } else {
                $diff = $this->computeEvaluationDiff($existing, $item);
                if ($diff === []) {
                    $action = 'UNCHANGED';
                    $evalUnchanged++;
                } else {
                    $action = 'UPDATE';
                    $evalUpdate++;
                }
            }

            $sistemLabel = $item['sistem_kinerja'] === 'APMS' ? 'APMS' : 'SMK-BK';
            $rows[] = [
                'record_type' => EvaluationImportChange::TYPE_EVALUATION,
                'nik' => $nik,
                'nama' => $emp?->nama ?? '-',
                'jabatan' => $item['jabatan'] ?? 'Riwayat karir belum tercatat',
                'unit_kerja' => $item['unit_kerja'] ?? '-',
                'period_label' => 'Evaluasi '.$item['tahun'],
                'sub_label' => $sistemLabel.($item['bidang_tugas'] ? ' · Bidang '.$item['bidang_tugas'] : ''),
                'score_summary' => 'Skor: '.($item['skor_smkbk_9box'] !== null ? number_format((float) $item['skor_smkbk_9box'], 2) : '-')
                    .' · CLI: '.($item['skor_cli_9box'] !== null ? number_format((float) $item['skor_cli_9box'], 2) : '-'),
                'category_label' => $item['kategori_9box'] ?? ($item['performance_rating'] ?? '-'),
                'rating_label' => $item['performance_rating'],
                'action' => $action,
                'diff' => $diff,
                'payload' => $item,
            ];
        }

        foreach ($parsed['assessments'] as $item) {
            $nik = $item['employee_nik'];
            $emp = $employees->get($nik);
            $key = $nik.'|'.($item['tanggal_pelaksanaan'] ?? '').'|'.($item['keterangan_kompetensi'] ?? '');
            /** @var EmployeeAssessment|null $existing */
            $existing = $existingAssessments->get($key);

            $diff = [];
            if ($existing === null) {
                $action = 'CREATE';
                $assessCreate++;
            } else {
                $diff = $this->computeAssessmentDiff($existing, $item);
                if ($diff === []) {
                    $action = 'UNCHANGED';
                    $assessUnchanged++;
                } else {
                    $action = 'UPDATE';
                    $assessUpdate++;
                }
            }

            $tglLabel = $item['tanggal_pelaksanaan']
                ? Carbon::parse($item['tanggal_pelaksanaan'])->locale('id')->translatedFormat('d M Y')
                : 'Tanpa Tanggal';
            $expLabel = $item['expired_at']
                ? 's.d. '.Carbon::parse($item['expired_at'])->locale('id')->translatedFormat('d M Y')
                : 'Tanpa Expired';

            $rows[] = [
                'record_type' => EvaluationImportChange::TYPE_ASSESSMENT,
                'nik' => $nik,
                'nama' => $emp?->nama ?? '-',
                'jabatan' => $item['jabatan'] ?? 'Riwayat karir belum tercatat',
                'unit_kerja' => $item['unit_kerja'] ?? '-',
                'period_label' => 'Asesmen · '.$tglLabel,
                'sub_label' => ($item['keterangan_kompetensi'] ?? 'Asesmen Kompetensi').' · '.$expLabel,
                'score_summary' => 'Skor Asesmen: '.($item['skor'] !== null ? number_format((float) $item['skor'], 2) : '-'),
                'category_label' => $item['kategori_hasil'] ?? '-',
                'rating_label' => $item['lembaga_asesmen'],
                'action' => $action,
                'diff' => $diff,
                'payload' => $item,
            ];
        }

        $errors = array_map(fn (array $skip): array => [
            'row' => $skip['row'],
            'nik' => $skip['nik'],
            'nama' => $skip['nama'] ?? '-',
            'errors' => [$skip['reason']],
            'reason' => $skip['reason'],
        ], $parsed['skipped']);

        $created = $evalCreate + $assessCreate;
        $updated = $evalUpdate + $assessUpdate;
        $unchanged = $evalUnchanged + $assessUnchanged;
        $validCount = $created + $updated + $unchanged;
        $skippedCount = count($errors);

        $summary = [
            'total_processed' => $validCount + $skippedCount,
            'valid_count' => $validCount,
            'actionable_count' => $created + $updated,
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skippedCount,
            'failed_count' => $skippedCount,
            'warning_count' => $parsed['normalizations_count'],
            'evaluations_total' => count($parsed['evaluations']),
            'evaluations_create' => $evalCreate,
            'evaluations_update' => $evalUpdate,
            'evaluations_unchanged' => $evalUnchanged,
            'assessments_total' => count($parsed['assessments']),
            'assessments_create' => $assessCreate,
            'assessments_update' => $assessUpdate,
            'assessments_unchanged' => $assessUnchanged,
            'normalizations_count' => $parsed['normalizations_count'],
            'skipped_count' => $skippedCount,
            'format_detected' => $parsed['format'],
            'format_label' => $parsed['format'] === 'rekap_multi_tahun'
                ? 'Rekap Multi-Tahun'
                : 'Template Baku Penilaian',
        ];

        return [
            'rows' => $rows,
            'errors' => $errors,
            'summary' => $summary,
        ];
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    private function computeEvaluationDiff(Evaluation $existing, array $incoming): array
    {
        $diffs = [];
        foreach (self::EVAL_DIFF_LABELS as $field => $label) {
            $oldVal = $existing->{$field};
            $newVal = $incoming[$field] ?? null;

            if ($this->valuesEqual($oldVal, $newVal, in_array($field, ['skor_smkbk_9box', 'skor_cli_9box'], true))) {
                continue;
            }

            $diffs[] = [
                'field' => $field,
                'label' => $label,
                'old' => $this->formatDiffValue($oldVal),
                'new' => $this->formatDiffValue($newVal),
            ];
        }

        return $diffs;
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    private function computeAssessmentDiff(EmployeeAssessment $existing, array $incoming): array
    {
        $diffs = [];
        foreach (self::ASSESS_DIFF_LABELS as $field => $label) {
            $oldVal = $field === 'expired_at' ? $existing->expired_at?->toDateString() : $existing->{$field};
            $newVal = $incoming[$field] ?? null;

            if ($this->valuesEqual($oldVal, $newVal, $field === 'skor')) {
                continue;
            }

            $diffs[] = [
                'field' => $field,
                'label' => $label,
                'old' => $this->formatDiffValue($oldVal),
                'new' => $this->formatDiffValue($newVal),
            ];
        }

        return $diffs;
    }

    private function valuesEqual(mixed $old, mixed $new, bool $numeric): bool
    {
        $oldEmpty = $old === null || $old === '';
        $newEmpty = $new === null || $new === '';

        if ($oldEmpty && $newEmpty) {
            return true;
        }
        if ($oldEmpty !== $newEmpty) {
            return false;
        }

        if ($numeric) {
            return round((float) $old, 2) === round((float) $new, 2);
        }

        return (string) $old === (string) $new;
    }

    private function formatDiffValue(mixed $val): string
    {
        if ($val === null || $val === '') {
            return '(Kosong)';
        }

        return (string) $val;
    }

    /**
     * @return array{
     *     format: string,
     *     evaluations: list<array<string, mixed>>,
     *     assessments: list<array<string, mixed>>,
     *     skipped: list<array{row: int|string, nik: string, nama?: string, reason: string}>,
     *     normalizations_count: int
     * }
     */
    private function parseFile(string $fullPath): array
    {
        $reader = IOFactory::createReaderForFile($fullPath);
        $reader->setReadDataOnly(false);

        $sheetNames = method_exists($reader, 'listWorksheetNames')
            ? $reader->listWorksheetNames($fullPath)
            : [];

        if (in_array('DBASE OK', $sheetNames, true)) {
            $reader->setLoadSheetsOnly(['DBASE OK']);
        } elseif (in_array('Evaluasi Tahunan', $sheetNames, true) || in_array('Asesmen', $sheetNames, true)) {
            $reader->setLoadSheetsOnly(array_values(array_intersect($sheetNames, ['Evaluasi Tahunan', 'Asesmen'])));
        } elseif ($sheetNames !== []) {
            $reader->setLoadSheetsOnly([$sheetNames[0]]);
        }

        $spreadsheet = $reader->load($fullPath);
        $loadedNames = $spreadsheet->getSheetNames();
        $registeredNiks = array_fill_keys(
            Employee::query()->pluck('nik')->map(fn ($n) => (string) $n)->all(),
            true
        );

        if (in_array('DBASE OK', $loadedNames, true)) {
            $sheet = $spreadsheet->getSheetByName('DBASE OK');

            return $this->parseRekapMultiTahun($sheet, $registeredNiks);
        }

        if (in_array('Evaluasi Tahunan', $loadedNames, true) || in_array('Asesmen', $loadedNames, true)) {
            return $this->parseTemplateBaku($spreadsheet, $registeredNiks);
        }

        $first = $spreadsheet->getSheet(0);
        $row2B = strtoupper(trim((string) $this->cellScalar($first, 'B', 2)));
        if (str_contains($row2B, 'NIK')) {
            return $this->parseRekapMultiTahun($first, $registeredNiks);
        }

        throw new \InvalidArgumentException('Format berkas Excel tidak dikenali. Gunakan Template Baku Penilaian atau berkas rekap multi-tahun resmi.');
    }

    /**
     * @param  array<string, true>  $registeredNiks
     * @return array<string, mixed>
     */
    private function parseRekapMultiTahun(Worksheet $sheet, array $registeredNiks): array
    {
        $highestRow = $sheet->getHighestRow();
        $sheetNiks = [];
        for ($r = 3; $r <= $highestRow; $r++) {
            $nik = trim((string) $this->cellScalar($sheet, 'B', $r));
            if (preg_match('/^\d{8}$/', $nik) && isset($registeredNiks[$nik])) {
                $sheetNiks[] = $nik;
            }
        }
        $historiesByNik = $this->positionResolver->preloadHistoriesForNiks(array_values(array_unique($sheetNiks)));

        $evaluations = [];
        $assessments = [];
        $skipped = [];
        $seenEvalKeys = [];
        $seenAssessKeys = [];
        $normalizations = 0;

        $yearSpecs = [
            ['tahun' => 2022, 'sistem' => 'SMKBK', 'skor' => 'M', 'rating' => 'N', 'cli' => null, 'kat' => null],
            ['tahun' => 2023, 'sistem' => 'SMKBK', 'skor' => 'O', 'rating' => 'P', 'cli' => 'U', 'kat' => 'W'],
            ['tahun' => 2024, 'sistem' => 'SMKBK', 'skor' => 'Q', 'rating' => 'R', 'cli' => 'V', 'kat' => 'X'],
            ['tahun' => 2025, 'sistem' => 'APMS', 'skor' => 'S', 'rating' => 'T', 'cli' => null, 'kat' => null],
        ];

        for ($r = 3; $r <= $highestRow; $r++) {
            $rawNik = trim((string) $this->cellScalar($sheet, 'B', $r));
            $rawName = trim((string) $this->cellScalar($sheet, 'C', $r));

            if ($rawNik === '' && $rawName === '') {
                continue;
            }

            if (! preg_match('/^\d{8}$/', $rawNik)) {
                $skipped[] = ['row' => $r, 'nik' => $rawNik ?: '-', 'nama' => $rawName ?: '-', 'reason' => 'NIK tidak valid (wajib 8 digit numerik)'];

                continue;
            }

            if (! isset($registeredNiks[$rawNik])) {
                $skipped[] = ['row' => $r, 'nik' => $rawNik, 'nama' => $rawName ?: '-', 'reason' => 'NIK belum terdaftar pada data karyawan'];

                continue;
            }

            $empHistories = $historiesByNik->get($rawNik) ?? collect();

            foreach ($yearSpecs as $spec) {
                $skor = $this->parseNumber($this->cellScalar($sheet, $spec['skor'], $r), 0, Evaluation::SKOR_KINERJA_MAX);
                $rawRating = $this->cellScalar($sheet, $spec['rating'], $r);
                $rating = Evaluation::normalizeRating($rawRating !== null ? (string) $rawRating : null);
                $cli = $spec['cli'] ? $this->parseNumber($this->cellScalar($sheet, $spec['cli'], $r), 0, Evaluation::SKOR_CLI_MAX) : null;
                $rawKat = $spec['kat'] ? $this->cellScalar($sheet, $spec['kat'], $r) : null;
                $kat = Evaluation::normalizeKategori($rawKat !== null ? (string) $rawKat : null);

                if ($rawKat !== null && mb_strtolower(trim((string) $rawKat)) === 'unift') {
                    $normalizations++;
                }

                if ($skor !== null && $cli !== null && $kat === null) {
                    $kat = app(TalentMatrixService::class)->resolveCategory($skor, $cli);
                }

                if ($skor === null && $rating === null && $cli === null && $kat === null) {
                    continue;
                }

                $evalKey = $rawNik.'|'.$spec['tahun'];
                if (isset($seenEvalKeys[$evalKey])) {
                    $skipped[] = [
                        'row' => $r,
                        'nik' => $rawNik,
                        'nama' => $rawName ?: '-',
                        'reason' => "Duplikat baris evaluasi untuk karyawan dan tahun {$spec['tahun']} di dalam berkas.",
                    ];

                    continue;
                }
                $seenEvalKeys[$evalKey] = true;

                $snapshot = $this->positionResolver->resolveForEvaluationYear($rawNik, $spec['tahun'], $empHistories);

                $evaluations[] = [
                    'employee_nik' => $rawNik,
                    'tahun' => $spec['tahun'],
                    'sistem_kinerja' => $spec['sistem'],
                    'skor_smkbk_9box' => $skor,
                    'performance_rating' => $rating,
                    'skor_cli_9box' => $cli,
                    'kategori_9box' => $kat,
                    'bidang_tugas' => $snapshot['bidang_tugas'],
                    'jabatan' => $snapshot['jabatan'],
                    'unit_kerja' => $snapshot['unit_kerja'],
                    'rm_level' => $snapshot['rm_level'],
                    'keterangan' => null,
                ];
            }

            // Asesmen historis (Z: TGL, AA: SKOR, AB: KATEGORI, AC: KET, AD: EXPIRED)
            $tglHist = $this->parseDate($sheet, 'Z', $r);
            $skorHist = $this->parseNumber($this->cellScalar($sheet, 'AA', $r), 0, EmployeeAssessment::SKOR_MAX);
            $rawKatHist = $this->cellScalar($sheet, 'AB', $r);
            $katHist = EmployeeAssessment::normalizeKategoriHasil($rawKatHist !== null ? (string) $rawKatHist : null);
            if ($rawKatHist !== null && $katHist !== null && trim((string) $rawKatHist) !== $katHist) {
                $normalizations++;
            }
            $ketHist = $this->cleanText($this->cellScalar($sheet, 'AC', $r), 100);
            $expHist = $this->parseDate($sheet, 'AD', $r);
            if ($expHist === null && $tglHist !== null) {
                $expHist = Carbon::parse($tglHist)->addYears(EmployeeAssessment::DEFAULT_VALIDITY_YEARS)->toDateString();
            }

            if ($tglHist !== null || $skorHist !== null || $katHist !== null) {
                $assessKeyHist = $rawNik.'|'.($tglHist ?? '').'|'.($ketHist ?? '');
                if (isset($seenAssessKeys[$assessKeyHist])) {
                    $skipped[] = [
                        'row' => $r,
                        'nik' => $rawNik,
                        'nama' => $rawName ?: '-',
                        'reason' => 'Duplikat baris asesmen historis untuk karyawan dan periode yang sama di dalam berkas.',
                    ];
                } else {
                    $seenAssessKeys[$assessKeyHist] = true;
                    $assessSnapshotHist = $this->positionResolver->resolveForAssessmentDate($rawNik, $tglHist, $empHistories);

                    $assessments[] = [
                        'employee_nik' => $rawNik,
                        'tanggal_pelaksanaan' => $tglHist,
                        'expired_at' => $expHist,
                        'jabatan' => $assessSnapshotHist['jabatan'],
                        'unit_kerja' => $assessSnapshotHist['unit_kerja'],
                        'rm_level' => $assessSnapshotHist['rm_level'],
                        'skor' => $skorHist,
                        'kategori_hasil' => $katHist,
                        'keterangan_kompetensi' => $ketHist,
                        'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
                        'keterangan' => null,
                    ];
                }
            }

            // Asesmen 2026 (AG: JADWAL, AH: SKOR, AI: HASIL)
            $tgl2026 = $this->parseDate($sheet, 'AG', $r);
            $skor2026 = $this->parseNumber($this->cellScalar($sheet, 'AH', $r), 0, EmployeeAssessment::SKOR_MAX);
            $rawKat2026 = $this->cellScalar($sheet, 'AI', $r);
            $kat2026 = EmployeeAssessment::normalizeKategoriHasil($rawKat2026 !== null ? (string) $rawKat2026 : null);
            if ($rawKat2026 !== null && $kat2026 !== null && trim((string) $rawKat2026) !== $kat2026) {
                $normalizations++;
            }

            if ($tgl2026 !== null || $skor2026 !== null || $kat2026 !== null) {
                $assessKey2026 = $rawNik.'|'.($tgl2026 ?? '').'|Asesmen Kompetensi 2026';
                if (isset($seenAssessKeys[$assessKey2026])) {
                    $skipped[] = [
                        'row' => $r,
                        'nik' => $rawNik,
                        'nama' => $rawName ?: '-',
                        'reason' => 'Duplikat baris asesmen 2026 untuk karyawan dan tanggal yang sama di dalam berkas.',
                    ];
                } else {
                    $seenAssessKeys[$assessKey2026] = true;
                    $assessSnapshot2026 = $this->positionResolver->resolveForAssessmentDate($rawNik, $tgl2026, $empHistories);

                    $assessments[] = [
                        'employee_nik' => $rawNik,
                        'tanggal_pelaksanaan' => $tgl2026,
                        'expired_at' => $tgl2026
                            ? Carbon::parse($tgl2026)->addYears(EmployeeAssessment::DEFAULT_VALIDITY_YEARS)->toDateString()
                            : null,
                        'jabatan' => $assessSnapshot2026['jabatan'],
                        'unit_kerja' => $assessSnapshot2026['unit_kerja'],
                        'rm_level' => $assessSnapshot2026['rm_level'],
                        'skor' => $skor2026,
                        'kategori_hasil' => $kat2026,
                        'keterangan_kompetensi' => 'Asesmen Kompetensi 2026',
                        'lembaga_asesmen' => 'Assessment Center Holding Perkebunan',
                        'keterangan' => null,
                    ];
                }
            }
        }

        return [
            'format' => 'rekap_multi_tahun',
            'evaluations' => $evaluations,
            'assessments' => $assessments,
            'skipped' => $skipped,
            'normalizations_count' => $normalizations,
        ];
    }

    /**
     * @param  array<string, true>  $registeredNiks
     * @return array<string, mixed>
     */
    private function parseTemplateBaku(Spreadsheet $spreadsheet, array $registeredNiks): array
    {
        $evalSheet = $spreadsheet->getSheetByName('Evaluasi Tahunan');
        $assessSheet = $spreadsheet->getSheetByName('Asesmen');

        $evalHeaders = $evalSheet ? $this->mapHeaders($evalSheet) : [];
        $assessHeaders = $assessSheet ? $this->mapHeaders($assessSheet) : [];

        $sheetNiks = [];
        if ($evalSheet) {
            for ($r = 2; $r <= $evalSheet->getHighestRow(); $r++) {
                $nik = trim((string) $this->byHeader($evalSheet, $evalHeaders, $r, 'NIK'));
                if (preg_match('/^\d{8}$/', $nik) && isset($registeredNiks[$nik])) {
                    $sheetNiks[] = $nik;
                }
            }
        }
        if ($assessSheet) {
            for ($r = 2; $r <= $assessSheet->getHighestRow(); $r++) {
                $nik = trim((string) $this->byHeader($assessSheet, $assessHeaders, $r, 'NIK'));
                if (preg_match('/^\d{8}$/', $nik) && isset($registeredNiks[$nik])) {
                    $sheetNiks[] = $nik;
                }
            }
        }
        $historiesByNik = $this->positionResolver->preloadHistoriesForNiks(array_values(array_unique($sheetNiks)));

        $evaluations = [];
        $assessments = [];
        $skipped = [];
        $seenEvalKeys = [];
        $seenAssessKeys = [];
        $normalizations = 0;

        $allowedRatings = array_merge(Evaluation::PERFORMANCE_RATINGS, Evaluation::HISTORICAL_PERFORMANCE_RATINGS);

        if ($evalSheet) {
            for ($r = 2; $r <= $evalSheet->getHighestRow(); $r++) {
                $nik = trim((string) $this->byHeader($evalSheet, $evalHeaders, $r, 'NIK'));
                if ($nik === '') {
                    continue;
                }
                if (! preg_match('/^\d{8}$/', $nik) || ! isset($registeredNiks[$nik])) {
                    $skipped[] = [
                        'row' => "Evaluasi #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => ! preg_match('/^\d{8}$/', $nik) ? 'NIK tidak valid (8 digit)' : 'NIK belum terdaftar pada data karyawan',
                    ];

                    continue;
                }

                $rowErrors = [];
                $tahun = (int) $this->byHeader($evalSheet, $evalHeaders, $r, 'Tahun');
                if ($tahun < Evaluation::TAHUN_MIN || $tahun > Evaluation::TAHUN_MAX) {
                    $rowErrors[] = "Tahun evaluasi tidak valid ({$tahun})";
                }

                $sistemRaw = strtoupper(trim((string) $this->byHeader($evalSheet, $evalHeaders, $r, 'Sistem Kinerja')));
                if ($sistemRaw !== '' && ! Evaluation::isEmptyToken($sistemRaw) && ! in_array($sistemRaw, ['APMS', 'SMKBK'], true)) {
                    $rowErrors[] = 'Sistem Kinerja harus SMKBK atau APMS.';
                }
                $sistem = in_array($sistemRaw, ['APMS', 'SMKBK'], true) ? $sistemRaw : ($tahun >= 2025 ? 'APMS' : 'SMKBK');

                $skor = $this->parseOptionalStrictNumber(
                    $this->byHeader($evalSheet, $evalHeaders, $r, 'Skor Kinerja'),
                    0,
                    Evaluation::SKOR_KINERJA_MAX,
                    'Skor Kinerja',
                    $rowErrors,
                );

                $rawRating = $this->byHeader($evalSheet, $evalHeaders, $r, 'Performance Rating');
                $rating = Evaluation::normalizeRating($rawRating !== null ? (string) $rawRating : null);
                if ($rating !== null && ! in_array($rating, $allowedRatings, true)) {
                    $rowErrors[] = 'Performance Rating tidak dikenali sesuai daftar baku.';
                } elseif ($rawRating !== null && $rating !== null && trim((string) $rawRating) !== $rating) {
                    $normalizations++;
                }

                $cli = $this->parseOptionalStrictNumber(
                    $this->byHeader($evalSheet, $evalHeaders, $r, 'Skor CLI'),
                    0,
                    Evaluation::SKOR_CLI_MAX,
                    'Skor CLI',
                    $rowErrors,
                );

                $rawKat = $this->byHeader($evalSheet, $evalHeaders, $r, 'Kategori 9-Box');
                $kat = Evaluation::normalizeKategori($rawKat !== null ? (string) $rawKat : null);
                if ($kat !== null && ! array_key_exists($kat, Evaluation::allKnownBoxCategories())) {
                    $rowErrors[] = 'Kategori 9-Box tidak dikenali sesuai taksonomi resmi.';
                } elseif ($rawKat !== null && $kat !== null && trim((string) $rawKat) !== $kat) {
                    $normalizations++;
                }

                if ($skor !== null && $cli !== null && $kat === null) {
                    $kat = app(TalentMatrixService::class)->resolveCategory($skor, $cli);
                }

                $ket = $this->cleanText($this->byHeader($evalSheet, $evalHeaders, $r, 'Keterangan'), 5000);

                if ($rowErrors === [] && $skor === null && $rating === null && $cli === null && $kat === null && $ket === null) {
                    $rowErrors[] = 'Minimal satu indikator evaluasi (skor kinerja, rating, skor CLI, kategori 9-Box, atau catatan) wajib diisi.';
                }

                if ($rowErrors !== []) {
                    $skipped[] = [
                        'row' => "Evaluasi #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => implode('; ', $rowErrors),
                    ];

                    continue;
                }

                $evalKey = $nik.'|'.$tahun;
                if (isset($seenEvalKeys[$evalKey])) {
                    $skipped[] = [
                        'row' => "Evaluasi #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => "Duplikat baris evaluasi untuk karyawan dan tahun {$tahun} di dalam berkas.",
                    ];

                    continue;
                }
                $seenEvalKeys[$evalKey] = true;

                $snapshot = $this->positionResolver->resolveForEvaluationYear($nik, $tahun, $historiesByNik->get($nik) ?? collect());

                $evaluations[] = [
                    'employee_nik' => $nik,
                    'tahun' => $tahun,
                    'sistem_kinerja' => $sistem,
                    'skor_smkbk_9box' => $skor,
                    'performance_rating' => $rating,
                    'skor_cli_9box' => $cli,
                    'kategori_9box' => $kat,
                    'bidang_tugas' => $snapshot['bidang_tugas'],
                    'jabatan' => $snapshot['jabatan'],
                    'unit_kerja' => $snapshot['unit_kerja'],
                    'rm_level' => $snapshot['rm_level'],
                    'keterangan' => $ket,
                ];
            }
        }

        if ($assessSheet) {
            for ($r = 2; $r <= $assessSheet->getHighestRow(); $r++) {
                $nik = trim((string) $this->byHeader($assessSheet, $assessHeaders, $r, 'NIK'));
                if ($nik === '') {
                    continue;
                }
                if (! preg_match('/^\d{8}$/', $nik) || ! isset($registeredNiks[$nik])) {
                    $skipped[] = [
                        'row' => "Asesmen #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => ! preg_match('/^\d{8}$/', $nik) ? 'NIK tidak valid (8 digit)' : 'NIK belum terdaftar pada data karyawan',
                    ];

                    continue;
                }

                $rowErrors = [];
                $tglCol = $assessHeaders['Tanggal Pelaksanaan'] ?? null;
                $expCol = $assessHeaders['Masa Berlaku'] ?? null;

                $rawTgl = $tglCol ? $this->cellScalar($assessSheet, $tglCol, $r) : null;
                $tgl = $tglCol ? $this->parseDate($assessSheet, $tglCol, $r) : null;
                if ($rawTgl !== null && ! Evaluation::isEmptyToken((string) $rawTgl) && $tgl === null) {
                    $rowErrors[] = 'Tanggal Pelaksanaan tidak valid.';
                }

                $rawExp = $expCol ? $this->cellScalar($assessSheet, $expCol, $r) : null;
                $exp = $expCol ? $this->parseDate($assessSheet, $expCol, $r) : null;
                if ($rawExp !== null && ! Evaluation::isEmptyToken((string) $rawExp) && $exp === null) {
                    $rowErrors[] = 'Tanggal Masa Berlaku tidak valid.';
                }

                if ($exp === null && $tgl !== null) {
                    $exp = Carbon::parse($tgl)->addYears(EmployeeAssessment::DEFAULT_VALIDITY_YEARS)->toDateString();
                }

                if ($exp !== null && $tgl !== null && Carbon::parse($exp)->lt(Carbon::parse($tgl))) {
                    $rowErrors[] = 'Tanggal Masa Berlaku tidak boleh lebih awal dari Tanggal Pelaksanaan.';
                }

                $skor = $this->parseOptionalStrictNumber(
                    $this->byHeader($assessSheet, $assessHeaders, $r, 'Skor Asesmen'),
                    0,
                    EmployeeAssessment::SKOR_MAX,
                    'Skor Asesmen',
                    $rowErrors,
                );

                $rawKat = $this->byHeader($assessSheet, $assessHeaders, $r, 'Kategori Hasil');
                $kat = EmployeeAssessment::normalizeKategoriHasil($rawKat !== null ? (string) $rawKat : null);
                if ($kat !== null && ! in_array($kat, EmployeeAssessment::KATEGORI_HASIL_OPTIONS, true)) {
                    $rowErrors[] = 'Kategori Hasil Asesmen tidak dikenali sesuai daftar baku.';
                } elseif ($rawKat !== null && $kat !== null && trim((string) $rawKat) !== $kat) {
                    $normalizations++;
                }

                $ketKomp = $this->cleanText($this->byHeader($assessSheet, $assessHeaders, $r, 'Keterangan Kompetensi'), 100);
                $lembaga = $this->cleanText($this->byHeader($assessSheet, $assessHeaders, $r, 'Lembaga Asesmen'), 255);
                $ket = $this->cleanText($this->byHeader($assessSheet, $assessHeaders, $r, 'Keterangan'), 5000);

                if ($rowErrors === [] && $tgl === null && $skor === null && $kat === null && $ketKomp === null && $ket === null) {
                    $rowErrors[] = 'Minimal satu data asesmen (tanggal pelaksanaan, skor, kategori hasil, kompetensi, atau catatan) wajib diisi.';
                }

                if ($rowErrors !== []) {
                    $skipped[] = [
                        'row' => "Asesmen #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => implode('; ', $rowErrors),
                    ];

                    continue;
                }

                $assessKey = $nik.'|'.($tgl ?? '').'|'.($ketKomp ?? '');
                if (isset($seenAssessKeys[$assessKey])) {
                    $skipped[] = [
                        'row' => "Asesmen #{$r}",
                        'nik' => $nik,
                        'nama' => '-',
                        'reason' => 'Duplikat baris asesmen untuk karyawan, tanggal, dan kompetensi yang sama di dalam berkas.',
                    ];

                    continue;
                }
                $seenAssessKeys[$assessKey] = true;

                $assessSnapshot = $this->positionResolver->resolveForAssessmentDate($nik, $tgl, $historiesByNik->get($nik) ?? collect());

                $assessments[] = [
                    'employee_nik' => $nik,
                    'tanggal_pelaksanaan' => $tgl,
                    'expired_at' => $exp,
                    'jabatan' => $assessSnapshot['jabatan'],
                    'unit_kerja' => $assessSnapshot['unit_kerja'],
                    'rm_level' => $assessSnapshot['rm_level'],
                    'skor' => $skor,
                    'kategori_hasil' => $kat,
                    'keterangan_kompetensi' => $ketKomp,
                    'lembaga_asesmen' => $lembaga,
                    'keterangan' => $ket,
                ];
            }
        }

        return [
            'format' => 'template_baku',
            'evaluations' => $evaluations,
            'assessments' => $assessments,
            'skipped' => $skipped,
            'normalizations_count' => $normalizations,
        ];
    }

    /** @return array<string, string> */
    private function mapHeaders(Worksheet $sheet): array
    {
        $highestCol = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        $map = [];
        for ($c = 1; $c <= $highestCol; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $raw = $this->cellScalar($sheet, $colLetter, 1);
            $text = $raw instanceof RichText ? $raw->getPlainText() : (string) $raw;
            $val = trim((string) preg_replace('/\s+/', ' ', str_replace('*', '', $text)));
            if ($val !== '') {
                $map[$val] = $colLetter;
            }
        }

        return $map;
    }

    /** @param array<string, string> $headers */
    private function byHeader(Worksheet $sheet, array $headers, int $row, string $headerName): mixed
    {
        $col = $headers[$headerName] ?? null;

        return $col ? $this->cellScalar($sheet, $col, $row) : null;
    }

    private function cellScalar(Worksheet $sheet, string $col, int $row): mixed
    {
        $cell = $sheet->getCell($col.$row);
        $val = $cell->getValue();

        if (is_string($val) && str_starts_with($val, '=')) {
            $cached = $cell->getOldCalculatedValue();
            if ($cached !== null && $cached !== '') {
                return $cached;
            }

            if (! str_contains($val, '_xlfn.')) {
                try {
                    $calc = $cell->getCalculatedValue();
                    if ($calc !== null && ! str_starts_with((string) $calc, '#')) {
                        return $calc;
                    }
                } catch (\Throwable) {
                    // Ignore formula evaluation errors on missing sheets
                }
            }

            return $cached;
        }

        return $val;
    }

    /**
     * @param  list<string>  $rowErrors
     */
    private function parseOptionalStrictNumber(mixed $raw, float $min, float $max, string $label, array &$rowErrors): ?float
    {
        if ($raw === null || Evaluation::isEmptyToken((string) $raw)) {
            return null;
        }

        $parsed = $this->parseNumber($raw, $min, $max);
        if ($parsed === null) {
            $rowErrors[] = "{$label} tidak valid (harus angka {$min} sampai {$max}).";
        }

        return $parsed;
    }

    private function parseNumber(mixed $raw, float $min, float $max): ?float
    {
        if ($raw === null) {
            return null;
        }

        $str = trim((string) $raw);
        if (Evaluation::isEmptyToken($str)) {
            return null;
        }

        $normalized = str_replace(',', '.', $str);
        if (! is_numeric($normalized)) {
            return null;
        }

        $num = round((float) $normalized, 2);
        if ($num < $min || $num > $max) {
            return null;
        }

        return $num;
    }

    private function cleanText(mixed $raw, int $maxLength = 100): ?string
    {
        if ($raw === null) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/', ' ', (string) $raw));
        if (Evaluation::isEmptyToken($clean)) {
            return null;
        }

        return mb_substr($clean, 0, $maxLength);
    }

    private function parseDate(Worksheet $sheet, string $col, int $row): ?string
    {
        $cell = $sheet->getCell($col.$row);
        $raw = $this->cellScalar($sheet, $col, $row);
        if ($raw === null) {
            return null;
        }

        if (is_numeric($raw)) {
            $num = (float) $raw;
            if ($num > 20000 && $num < 80000) {
                try {
                    if (ExcelDate::isDateTime($cell) || $num > 20000) {
                        return ExcelDate::excelToDateTimeObject($num)->format('Y-m-d');
                    }
                } catch (\Throwable) {
                    return null;
                }
            }

            return null;
        }

        $str = trim((string) preg_replace('/\s+/', ' ', (string) $raw));
        if (Evaluation::isEmptyToken($str)) {
            return null;
        }

        foreach (['Y-m-d', 'd-m-y', 'd-m-Y', 'd/m/Y', 'd/m/y'] as $fmt) {
            try {
                $dt = Carbon::createFromFormat($fmt, $str);
                if ($dt !== false && $dt->year >= 1990 && $dt->year <= 2040) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
                // try next format
            }
        }

        if (preg_match('/(\d{1,2})\s*(?:-\s*\d{1,2}\s*)?([A-Za-z]+)\s+(\d{4})/u', $str, $m)) {
            $day = (int) $m[1];
            $monthName = mb_strtolower($m[2]);
            $year = (int) $m[3];
            $month = self::INDONESIAN_MONTHS[$monthName] ?? null;

            if ($month !== null && checkdate($month, $day, $year)) {
                return Carbon::create($year, $month, $day)->toDateString();
            }
        }

        return null;
    }
}
