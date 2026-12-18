<?php

namespace App\Console\Commands;

use App\Services\JobVacancyService;
use App\Support\NikMasker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit baca-saja untuk memastikan sinkronisasi antara tabel `employees`, `job_histories` (Definitif & Pj/Plt),
 * dan Master Formasi (`JobVacancyService`) tetap konsisten tanpa memaparkan NIK utuh.
 */
class AuditHrisSyncCommand extends Command
{
    protected $signature = 'hris:audit-sync';

    protected $description = 'Audit sinkronisasi data karyawan, riwayat jabatan (Definitif & Pj/Plt), dan Master Formasi';

    public function handle(JobVacancyService $vacancyService): int
    {
        $actingStatuses = JobVacancyService::ACTING_STATUSES;
        $actingSql = "('".implode("', '", $actingStatuses)."')";

        $stoppedOpenHistory = DB::table('job_histories as jh')
            ->join('employees as e', 'e.nik', '=', 'jh.employee_nik')
            ->whereNotNull('e.tanggal_berhenti')
            ->whereNull('jh.deleted_at')
            ->where('jh.is_applied', true)
            ->whereNull('jh.tmt_akhir')
            ->get(['jh.employee_nik', 'e.nama', 'jh.unit_kerja', 'jh.jabatan', 'jh.status_penugasan']);

        $positionMismatches = DB::table('job_histories as jh')
            ->join('employees as e', 'e.nik', '=', 'jh.employee_nik')
            ->whereNull('e.tanggal_berhenti')
            ->whereNull('jh.deleted_at')
            ->where('jh.is_applied', true)
            ->whereNull('jh.tmt_akhir')
            ->where('jh.status_penugasan', 'Definitif')
            ->where(fn ($q) => $q->whereColumn('e.jabatan', '!=', 'jh.jabatan')->orWhereColumn('e.unit_kerja', '!=', 'jh.unit_kerja'))
            ->get(['jh.employee_nik', 'e.nama', 'jh.unit_kerja', 'jh.jabatan']);

        $multiOpenDefinitif = DB::table('job_histories as jh')
            ->join('employees as e', 'e.nik', '=', 'jh.employee_nik')
            ->select('jh.employee_nik', 'e.nama')
            ->whereNull('jh.deleted_at')
            ->where('jh.is_applied', true)
            ->whereNull('jh.tmt_akhir')
            ->where('jh.status_penugasan', 'Definitif')
            ->groupBy('jh.employee_nik', 'e.nama')
            ->havingRaw('count(*) > 1')
            ->get();

        $definitiveWithoutOpenHistory = DB::table('employees as e')
            ->whereNull('e.tanggal_berhenti')
            ->where(fn ($q) => $q->whereNull('e.status_penugasan')->orWhereRaw("lower(trim(e.status_penugasan)) not in {$actingSql}"))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('job_histories as jh')
                ->whereColumn('jh.employee_nik', 'e.nik')
                ->whereNull('jh.deleted_at')
                ->where('jh.is_applied', true)
                ->whereNull('jh.tmt_akhir')
                ->where('jh.status_penugasan', 'Definitif'))
            ->get(['e.nik as employee_nik', 'e.nama', 'e.unit_kerja', 'e.jabatan']);

        $actingOnFullSeat = DB::table('job_histories as jh')
            ->join('employees as e', 'e.nik', '=', 'jh.employee_nik')
            ->join('units as u', 'u.nama', '=', 'jh.unit_kerja')
            ->join('positions as p', 'p.nama', '=', 'jh.jabatan')
            ->join('position_unit as pu', fn ($join) => $join->on('pu.unit_id', '=', 'u.id')->on('pu.position_id', '=', 'p.id'))
            ->whereNull('e.tanggal_berhenti')
            ->whereNull('jh.deleted_at')
            ->where('jh.is_applied', true)
            ->whereNull('jh.tmt_akhir')
            ->whereRaw("lower(trim(jh.status_penugasan)) in {$actingSql}")
            ->where('p.is_overflow', false)
            ->where('p.is_diperban', false)
            ->whereRaw("(select count(*) from employees d where d.tanggal_berhenti is null and d.unit_kerja = jh.unit_kerja and d.jabatan = jh.jabatan and (d.status_penugasan is null or lower(trim(d.status_penugasan)) not in {$actingSql})) >= pu.kuota")
            ->get(['jh.employee_nik', 'e.nama', 'jh.unit_kerja', 'jh.jabatan', 'jh.status_penugasan']);

        $actingOnUnregisteredSeat = DB::table('job_histories as jh')
            ->join('employees as e', 'e.nik', '=', 'jh.employee_nik')
            ->whereNull('e.tanggal_berhenti')
            ->whereNull('jh.deleted_at')
            ->where('jh.is_applied', true)
            ->whereNull('jh.tmt_akhir')
            ->whereRaw("lower(trim(jh.status_penugasan)) in {$actingSql}")
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('position_unit as pu')
                ->join('units as u', 'u.id', '=', 'pu.unit_id')
                ->join('positions as p', 'p.id', '=', 'pu.position_id')
                ->whereColumn('u.nama', 'jh.unit_kerja')
                ->whereColumn('p.nama', 'jh.jabatan'))
            ->get(['jh.employee_nik', 'e.nama', 'jh.unit_kerja', 'jh.jabatan', 'jh.status_penugasan']);

        $checks = [
            ['Pemeriksaan' => 'Riwayat terbuka pada karyawan berhenti', 'Temuan' => $stoppedOpenHistory->count(), 'rows' => $stoppedOpenHistory],
            ['Pemeriksaan' => 'Ketidaksesuaian unit/jabatan karyawan vs riwayat Definitif terbuka', 'Temuan' => $positionMismatches->count(), 'rows' => $positionMismatches],
            ['Pemeriksaan' => 'Karyawan memiliki lebih dari satu riwayat Definitif terbuka', 'Temuan' => $multiOpenDefinitif->count(), 'rows' => $multiOpenDefinitif],
            ['Pemeriksaan' => 'Karyawan aktif Definitif tanpa riwayat Definitif terbuka', 'Temuan' => $definitiveWithoutOpenHistory->count(), 'rows' => $definitiveWithoutOpenHistory],
            ['Pemeriksaan' => 'Penugasan sementara (Pj/Plt) aktif pada formasi yang kuota Definitif-nya sudah penuh', 'Temuan' => $actingOnFullSeat->count(), 'rows' => $actingOnFullSeat],
            ['Pemeriksaan' => 'Penugasan sementara (Pj/Plt) aktif pada unit/jabatan di luar Master Formasi', 'Temuan' => $actingOnUnregisteredSeat->count(), 'rows' => $actingOnUnregisteredSeat],
        ];

        $this->table(['Pemeriksaan Sinkronisasi', 'Temuan'], array_map(fn (array $c): array => [$c['Pemeriksaan'], $c['Temuan']], $checks));

        $seats = $vacancyService->getFormasiSeats();
        $stats = $vacancyService->getFormasiStatistics();

        $this->newLine();
        $this->table(
            ['Metrik Formasi Aktif', 'Nilai'],
            [
                ['Formasi Jabatan', $stats['total_seats']],
                ['Total Kuota', $stats['total_kuota']],
                ['Terisi Definitif', $stats['filled']],
                ['Total Pemegang Pj/Plt Aktif', (int) $seats->sum('acting')],
                ['Formasi Berstatus Diisi Pj/Plt', $stats['acting_count']],
                ['Kuota Kosong', $stats['vacant_slots']],
                ['Formasi Kosong', $stats['vacant_formasi']],
                ['Melebihi Kuota', $stats['over_count']],
            ]
        );

        $anomalies = array_sum(array_column($checks, 'Temuan'));

        if ($anomalies === 0) {
            $this->info('Audit sinkronisasi selesai: 0 anomali ditemukan.');

            return self::SUCCESS;
        }

        foreach ($checks as $check) {
            if ($check['Temuan'] === 0) {
                continue;
            }
            $this->newLine();
            $this->warn($check['Pemeriksaan'].' (maks. 10 contoh):');
            foreach ($check['rows']->take(10) as $row) {
                $nik = NikMasker::mask((string) ($row->employee_nik ?? ''));
                $unit = $row->unit_kerja ?? '-';
                $jabatan = $row->jabatan ?? '-';
                $this->line("  - {$row->nama} ({$nik}) · {$jabatan} · {$unit}");
            }
        }

        $this->newLine();
        $this->error("Audit sinkronisasi menemukan {$anomalies} anomali.");

        return self::FAILURE;
    }
}
