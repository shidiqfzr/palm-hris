<?php

namespace App\Services;

use App\Models\MasterAuditLog;
use App\Models\Training;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\TemplateProcessor;

class TrainingExportService
{
    public function exportSuratTugasToWord(Training $training)
    {
        try {
            $participants = $training->employees;

            $templatePath = resource_path('templates/surat-tugas-template.docx');
            $templateProcessor = new TemplateProcessor($templatePath);

            // Placeholder informasi utama pelatihan
            $templateProcessor->setValue('judul', $this->escape($training->judul));
            $templateProcessor->setValue('tanggal_mulai', $this->formatDate($training->tanggal_mulai));
            $templateProcessor->setValue('tanggal_akhir', $this->formatDate($training->tanggal_akhir));
            $templateProcessor->setValue('metode', $this->escape($training->metode));
            $templateProcessor->setValue('nomor_surat', $this->escape($training->nomor_surat ?: '-'));
            $templateProcessor->setValue('tanggal_surat', $this->formatDate($training->tanggal_surat));
            $templateProcessor->setValue('penyelenggara', $this->escape($training->penyelenggara));
            $templateProcessor->setValue('biaya_tiket_peserta', number_format((int) ($training->biaya_tiket_peserta ?? 0), 0, ',', '.'));

            // Isi daftar peserta
            $this->fillParticipants($templateProcessor, $participants);

            // Simpan sementara di disk privat (bukan direktori publik) lalu hapus setelah dikirim
            $exportDir = Storage::disk('local')->path('exports');
            File::ensureDirectoryExists($exportDir);

            $fileName = 'Surat_Tugas_'.Str::slug($training->judul).'_'.Str::random(6).'.docx';
            $savePath = $exportDir.DIRECTORY_SEPARATOR.$fileName;

            $templateProcessor->saveAs($savePath);

            MasterAuditLog::record(
                auth()->user(),
                'training.surat_tugas_exported',
                'training',
                $training->id,
                'Surat Tugas '.$training->judul,
                null,
                ['jumlah_peserta' => $participants->count()],
            );

            return response()->download($savePath, 'Surat_Tugas_'.Str::slug($training->judul).'.docx')->deleteFileAfterSend();
        } catch (\Throwable $e) {
            Log::error('Export Surat Tugas Word Error: '.$e->getMessage());
            abort(500, 'Gagal mengekspor Surat Tugas. Silakan hubungi Bagian SDM.');
        }
    }

    /**
     * Escape karakter khusus XML.
     */
    protected function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }

    /**
     * Format tanggal ke format Indonesia.
     */
    protected function formatDate(mixed $date): string
    {
        return $date ? Carbon::parse($date)->locale('id')->translatedFormat('d F Y') : '-';
    }

    /**
     * Kloning baris peserta pada dokumen Word.
     */
    protected function fillParticipants(TemplateProcessor $templateProcessor, $participants): void
    {
        $count = $participants->count();
        $templateProcessor->cloneRow('nik', max(1, $count));

        if ($count === 0) {
            $templateProcessor->setValue('no#1', '-');
            $templateProcessor->setValue('nik#1', '-');
            $templateProcessor->setValue('nama#1', 'Belum ada peserta terdaftar');
            $templateProcessor->setValue('jabatan#1', '-');
            $templateProcessor->setValue('unit#1', '-');

            return;
        }

        foreach ($participants as $index => $participant) {
            $i = $index + 1;
            $templateProcessor->setValue("no#{$i}", $i);
            $templateProcessor->setValue("nik#{$i}", $this->escape($participant->nik));
            $templateProcessor->setValue("nama#{$i}", $this->escape($participant->nama));
            $templateProcessor->setValue("jabatan#{$i}", $this->escape($participant->pivot?->jabatan ?: $participant->jabatan));
            $templateProcessor->setValue("unit#{$i}", $this->escape($participant->pivot?->unit_kerja ?: $participant->unit_kerja));
        }
    }
}
