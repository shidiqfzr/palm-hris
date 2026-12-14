<?php

namespace App\Support;

/**
 * Shared DRY helpers for import batch governance, skipped-row grouping,
 * UU PDP sanitization, and decision timelines across Karyawan, Pelatihan, and Penilaian.
 */
final class ImportBatchHelper
{
    public const CONFIRMATION_WORD = 'BATALKAN';

    private const MAX_STORED_SKIPPED_ROWS = 500;

    public static function requiresTypedConfirmation(int $affectedCount): bool
    {
        $threshold = (int) config('hris.import.typed_confirmation_threshold', 50);

        return $threshold > 0 && $affectedCount >= $threshold;
    }

    /**
     * Strips raw personal identifiers (NIK, nama, judul) before storing skipped-row metadata in DB (UU PDP).
     *
     * @param  array<int, array<string, mixed>>  $errors
     * @return list<array{row: int|string|null, errors: list<string>}>
     */
    public static function sanitizeSkippedRows(array $errors): array
    {
        $sanitized = [];

        foreach (array_slice($errors, 0, self::MAX_STORED_SKIPPED_ROWS) as $error) {
            $sanitized[] = [
                'row' => $error['row'] ?? null,
                'errors' => array_values(array_map('strval', (array) ($error['errors'] ?? []))),
            ];
        }

        return $sanitized;
    }

    /**
     * Mengelompokkan baris yang dilewati menurut alasan umumnya (nilai spesifik baris, yaitu teks dalam tanda
     * kutip dan angka, diganti penanda) agar administrator melihat pola kesalahan, bukan ratusan pesan serupa.
     *
     * @param  array<int, array{row?: int|string|null, errors?: list<string>}>  $errors
     * @return list<array{reason: string, count: int, rows: list<int|string>, sample: string}>
     */
    public static function groupSkippedRows(array $errors): array
    {
        $groups = [];

        foreach ($errors as $error) {
            $message = (string) ($error['errors'][0] ?? 'Alasan tidak tercatat.');
            $generic = preg_replace(["/'[^']*'/u", '/\d+/'], ["'…'", '…'], $message) ?? $message;
            $reason = trim(strtok($generic, '.') ?: $generic);

            $groups[$reason] ??= ['reason' => $reason, 'count' => 0, 'rows' => [], 'sample' => $message];
            $groups[$reason]['count']++;
            $groups[$reason]['rows'][] = $error['row'] ?? '-';
        }

        usort($groups, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return array_values($groups);
    }

    /**
     * Builds standardized timeline steps for `<x-admin.decision-timeline>` across all import batch models.
     *
     * @return list<array{icon: string, tone: string, title: string, who: ?string, at: mixed, note: ?string}>
     */
    public static function buildTimelineSteps(object $log): array
    {
        $steps = [];
        $submittedAt = $log->submitted_at ?? null;
        $checkerName = $log->checker_name ?? null;
        $decidedAt = $log->decided_at ?? null;
        $decisionNote = $log->decision_note ?? null;

        $steps[] = $submittedAt
            ? ['icon' => 'fa-paper-plane', 'tone' => 'done', 'title' => 'Diajukan', 'who' => $log->user_name, 'at' => $submittedAt, 'note' => null]
            : ['icon' => 'fa-file-import', 'tone' => 'done', 'title' => 'Diimpor', 'who' => $log->user_name, 'at' => $log->created_at, 'note' => null];

        if ($log->status === 'pending_approval') {
            $steps[] = ['icon' => 'fa-clock', 'tone' => 'current', 'title' => 'Menunggu persetujuan Pejabat Penyetuju SDM', 'who' => null, 'at' => null, 'note' => null];
        } elseif ($log->status === 'expired') {
            $steps[] = ['icon' => 'fa-hourglass-end', 'tone' => 'closed', 'title' => 'Kedaluwarsa', 'who' => null, 'at' => $decidedAt, 'note' => $decisionNote];
        } elseif ($checkerName) {
            $rejected = $log->status === 'rejected';
            $steps[] = ['icon' => $rejected ? 'fa-ban' : 'fa-user-check', 'tone' => $rejected ? 'closed' : 'done', 'title' => $rejected ? 'Ditolak' : 'Disetujui', 'who' => $checkerName, 'at' => $decidedAt, 'note' => $decisionNote];
        }

        if ($log->committed_at) {
            $steps[] = ['icon' => 'fa-check', 'tone' => 'done', 'title' => 'Disimpan', 'who' => null, 'at' => $log->committed_at, 'note' => null];
        }

        if ($log->rolled_back_at) {
            $steps[] = ['icon' => 'fa-rotate-left', 'tone' => 'closed', 'title' => 'Dibatalkan', 'who' => $log->rolled_back_by_name, 'at' => $log->rolled_back_at, 'note' => $log->rollback_reason];
        }

        return $steps;
    }
}
