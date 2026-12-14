<?php

use App\Http\Controllers\Admin\AssessmentController as AdminAssessmentController;
use App\Http\Controllers\Admin\BezettingRecapExportController;
use App\Http\Controllers\Admin\BezettingVerificationDownloadController;
use App\Http\Controllers\Admin\ClassificationApiController;
use App\Http\Controllers\Admin\EmployeeController as AdminEmployeeController;
use App\Http\Controllers\Admin\EmployeeEducationController as AdminEmployeeEducationController;
use App\Http\Controllers\Admin\EmployeeImportBatchController;
use App\Http\Controllers\Admin\EvaluationController as AdminEvaluationController;
use App\Http\Controllers\Admin\EvaluationImportController as AdminEvaluationImportController;
use App\Http\Controllers\Admin\JobHistoryController as AdminJobHistoryController;
use App\Http\Controllers\Admin\JobVacancyController;
use App\Http\Controllers\Admin\Master\MasterRouteController;
use App\Http\Controllers\Admin\Master\PositionController;
use App\Http\Controllers\Admin\Master\StructureDecreeDownloadController;
use App\Http\Controllers\Admin\Master\StructureDecreeTemplateController;
use App\Http\Controllers\Admin\Master\UnitController;
use App\Http\Controllers\Admin\MutasiController;
use App\Http\Controllers\Admin\TrainingController as AdminTrainingController;
use App\Http\Controllers\Admin\TrainingExportController as AdminTrainingExportController;
use App\Http\Controllers\Admin\TrainingImportController as AdminTrainingImportController;
use App\Http\Controllers\Admin\TrainingParticipantController as AdminTrainingParticipantController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\User\EmployeeController as UserEmployeeController;
use App\Http\Controllers\User\TrainingController as UserTrainingController;
use App\Support\HrisPermission;
use Illuminate\Support\Facades\Route;

// Redirect default to login
Route::redirect('/', '/login');

// Login & Logout
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->name('login.submit')->middleware('throttle:login');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// User Routes
Route::prefix('user')
    ->name('user.')
    ->middleware(['auth', 'role:user'])
    ->group(function () {

        // Employees
        Route::get('/employees', [UserEmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/{employee}', [UserEmployeeController::class, 'show'])->name('employees.show');

        // Trainings
        Route::get('/trainings', [UserTrainingController::class, 'index'])->name('trainings.index');
        Route::get('/trainings/{training}', [UserTrainingController::class, 'show'])->name('trainings.show');
        Route::get('/trainings/{training}/certificate', [UserTrainingController::class, 'downloadCertificate'])->name('trainings.certificate')->middleware('throttle:20,1');
    });

// Admin Routes (HR Management Workspace: Kepala Bagian SDM, Kepala Sub Bagian SDM)
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:kabag_sdm,kasubbag_sdm'])
    ->scopeBindings()
    ->group(function () {

        // Employees
        Route::prefix('employees')->name('employees.')->group(function () {
            Route::get('/', [AdminEmployeeController::class, 'index'])->name('index');
            Route::get('/create', [AdminEmployeeController::class, 'create'])->name('create');
            Route::post('/', [AdminEmployeeController::class, 'store'])->name('store');
            Route::get('/import', [AdminEmployeeController::class, 'importPage'])->name('import.page');
            Route::post('/import', [AdminEmployeeController::class, 'import'])->name('import')->middleware('throttle:10,1');
            Route::post('/import/preview', [AdminEmployeeController::class, 'previewImport'])->name('import.preview')->middleware('throttle:10,1');
            Route::post('/import/commit', [AdminEmployeeController::class, 'commitImport'])->name('import.commit')->middleware('throttle:10,1');
            Route::get('/import/status/{token}', [AdminEmployeeController::class, 'importStatus'])->name('import.status')->whereUuid('token');
            Route::post('/import/download-failed', [AdminEmployeeController::class, 'downloadFailedRows'])->name('import.downloadFailed')->middleware('throttle:20,1');
            Route::post('/import/download-report', [AdminEmployeeController::class, 'downloadImportReport'])->name('import.downloadReport')->middleware('throttle:20,1');
            Route::get('/import/batches', [EmployeeImportBatchController::class, 'index'])->name('import.batches.index');
            Route::get('/import/batches/{log}', [EmployeeImportBatchController::class, 'show'])->name('import.batches.show');
            Route::get('/import/batches/{log}/skipped-export', [EmployeeImportBatchController::class, 'downloadSkippedRows'])->name('import.batches.skipped-export')->middleware('throttle:20,1');
            Route::post('/import/batches/{log}/approve', [EmployeeImportBatchController::class, 'approve'])->name('import.batches.approve')->middleware('throttle:10,1');
            Route::post('/import/batches/{log}/reject', [EmployeeImportBatchController::class, 'reject'])->name('import.batches.reject')->middleware('throttle:10,1');
            Route::post('/import/batches/{log}/rollback', [EmployeeImportBatchController::class, 'rollback'])->name('import.batches.rollback')->middleware('throttle:10,1');
            // Rekonstruksi Riwayat Karir dari Bezetting bulanan (izin karyawan.import diperiksa komponen dan controller)
            Route::view('/riwayat-bezetting', 'admin.employees.bezetting.index')->name('bezetting.index');
            Route::get('/riwayat-bezetting/{run}', [MasterRouteController::class, 'bezettingShow'])->name('bezetting.show')->whereNumber('run');
            Route::get('/riwayat-bezetting/{run}/verifikasi', BezettingVerificationDownloadController::class)->name('bezetting.verification')->whereNumber('run')->middleware('throttle:20,1');
            Route::view('/rekap-bulanan', 'admin.employees.rekap-bulanan')->name('bezetting-recap.index');
            Route::get('/rekap-bulanan/export', BezettingRecapExportController::class)->name('bezetting-recap.export')->middleware('throttle:20,1');
            Route::get('/check-nik', [AdminEmployeeController::class, 'checkNik'])->name('checkNik')->middleware('throttle:60,1');
            Route::get('/export', [AdminEmployeeController::class, 'export'])->middleware('throttle:20,1')->name('export');
            Route::get('/download-template', [AdminEmployeeController::class, 'downloadTemplate'])->middleware('throttle:20,1')->name('downloadTemplate');
            Route::get('/{employee}/detail', [AdminEmployeeController::class, 'show'])->name('show');
            Route::get('/{employee}/edit', [AdminEmployeeController::class, 'edit'])->name('edit');
            Route::put('/{employee}', [AdminEmployeeController::class, 'update'])->name('update');
            Route::post('/{employee}/separate', [AdminEmployeeController::class, 'separate'])->name('separate')->middleware('throttle:20,1');
            Route::post('/{employee}/separation-sk', [AdminEmployeeController::class, 'recordSeparationSk'])->name('separation-sk')->middleware('throttle:20,1');
            Route::post('/bulk-destroy', [AdminEmployeeController::class, 'bulkDestroy'])->name('bulkDestroy');
            Route::delete('/{employee}', [AdminEmployeeController::class, 'destroy'])->name('destroy');

            // Legacy Employee Statistics URL: kept as a redirect so old bookmarks reach the Employee Directory.
            Route::redirect('statistics', '/admin/employees')->name('statistics.index');

            // Employee Job History
            Route::prefix('{employee}/job-history')->name('job-history.')->group(function () {
                Route::get('/', [AdminJobHistoryController::class, 'index'])->name('index');
                Route::get('/create', [AdminJobHistoryController::class, 'create'])->name('create');
                Route::post('/', [AdminJobHistoryController::class, 'store'])->name('store');
                Route::get('/{job_history}/edit', [AdminJobHistoryController::class, 'edit'])->name('edit');
                Route::put('/{job_history}', [AdminJobHistoryController::class, 'update'])->name('update');
                Route::delete('/{job_history}', [AdminJobHistoryController::class, 'destroy'])->name('destroy');
            });

            // Employee Formal Education History
            Route::prefix('{employee}/educations')->name('educations.')->middleware('can:'.HrisPermission::KARYAWAN_MANAGE)->group(function () {
                Route::post('/', [AdminEmployeeEducationController::class, 'store'])->name('store');
                Route::put('/{education}', [AdminEmployeeEducationController::class, 'update'])->name('update')->withoutScopedBindings();
                Route::delete('/{education}', [AdminEmployeeEducationController::class, 'destroy'])->name('destroy')->withoutScopedBindings();
            });
        });

        // Trainings & Import
        Route::prefix('trainings')->name('trainings.')->group(function () {
            Route::get('/', [AdminTrainingController::class, 'index'])->name('index');
            Route::get('/export', [AdminTrainingExportController::class, 'exportExcel'])->name('export')->middleware('throttle:20,1');
            Route::get('/rekap/export', [AdminTrainingExportController::class, 'exportRecap'])->name('recap.export')->middleware('throttle:20,1');

            Route::middleware('can:pelatihan.manage')->group(function () {
                Route::get('/create', [AdminTrainingController::class, 'create'])->name('create');
                Route::post('/', [AdminTrainingController::class, 'store'])->name('store');
                Route::get('/import', [AdminTrainingImportController::class, 'index'])->name('import');
                Route::get('/import/template', [AdminTrainingImportController::class, 'template'])->middleware('throttle:20,1')->name('import.template');
                Route::post('/import/preview', [AdminTrainingImportController::class, 'preview'])->name('import.preview')->middleware('throttle:10,1');
                Route::post('/import/commit', [AdminTrainingImportController::class, 'commit'])->name('import.commit')->middleware('throttle:10,1');
                Route::get('/import/status/{token}', [AdminTrainingImportController::class, 'status'])->whereUuid('token')->name('import.status')->middleware('throttle:60,1');
                Route::post('/import/download-failed', [AdminTrainingImportController::class, 'downloadFailed'])->name('import.downloadFailed')->middleware('throttle:20,1');
                Route::post('/import/download-report', [AdminTrainingImportController::class, 'downloadReport'])->name('import.downloadReport')->middleware('throttle:20,1');
                Route::get('/import/batches', [AdminTrainingImportController::class, 'batches'])->name('import.batches.index');
                Route::get('/import/batches/{log}', [AdminTrainingImportController::class, 'showBatch'])->name('import.batches.show')->whereNumber('log');
                Route::get('/import/batches/{log}/skipped-export', [AdminTrainingImportController::class, 'downloadSkippedRows'])->name('import.batches.skipped-export')->middleware('throttle:20,1')->whereNumber('log');
                Route::post('/import/batches/{log}/rollback', [AdminTrainingImportController::class, 'rollback'])->name('import.batches.rollback')->middleware('throttle:10,1')->whereNumber('log');
            });

            Route::get('/{training}', [AdminTrainingController::class, 'show'])->name('show')->whereNumber('training');
            Route::get('/{training}/surat-tugas', [AdminTrainingExportController::class, 'exportSuratTugas'])->name('surat-tugas')->whereNumber('training')->middleware('throttle:20,1');

            Route::middleware('can:pelatihan.manage')->group(function () {
                Route::get('/{training}/edit', [AdminTrainingController::class, 'edit'])->name('edit')->whereNumber('training');
                Route::put('/{training}', [AdminTrainingController::class, 'update'])->name('update')->whereNumber('training');
                Route::delete('/{training}', [AdminTrainingController::class, 'destroy'])->name('destroy')->whereNumber('training');
            });
        });

        // Routes for training participants
        Route::prefix('trainings/{training}/participants')->name('trainings.participants.')->group(function () {
            Route::get('/{employee}/certificate', [AdminTrainingParticipantController::class, 'downloadCertificate'])->name('certificate')->middleware('throttle:20,1');

            Route::middleware('can:pelatihan.manage')->group(function () {
                Route::get('/create', [AdminTrainingParticipantController::class, 'create'])->name('create');
                Route::post('/', [AdminTrainingParticipantController::class, 'store'])->name('store');
                Route::get('/{employee}/edit', [AdminTrainingParticipantController::class, 'edit'])->name('edit');
                Route::put('/{employee}', [AdminTrainingParticipantController::class, 'update'])->name('update');
                Route::delete('/{employee}', [AdminTrainingParticipantController::class, 'destroy'])->name('destroy');
            });
        });

        // Evaluations & Import
        Route::prefix('evaluations')->name('evaluations.')->group(function () {
            Route::middleware('can:penilaian.view')->group(function () {
                Route::get('/', [AdminEvaluationController::class, 'index'])->name('index');
                Route::get('/rekap/export', [AdminEvaluationController::class, 'exportRecap'])->name('recap.export')->middleware('throttle:20,1');
                Route::get('/suksesi/export', [AdminEvaluationController::class, 'exportSuccession'])->name('succession.export')->middleware('throttle:20,1');
                Route::get('/{evaluation}/detail', [AdminEvaluationController::class, 'show'])->name('show');
            });

            Route::middleware('can:penilaian.manage')->group(function () {
                Route::get('/import', [AdminEvaluationImportController::class, 'index'])->name('import');
                Route::get('/import/template', [AdminEvaluationImportController::class, 'template'])->middleware('throttle:20,1')->name('import.template');
                Route::post('/import/preview', [AdminEvaluationImportController::class, 'preview'])->name('import.preview')->middleware('throttle:10,1');
                Route::post('/import/commit', [AdminEvaluationImportController::class, 'commit'])->name('import.commit')->middleware('throttle:10,1');
                Route::post('/import/download-failed', [AdminEvaluationImportController::class, 'downloadFailed'])->name('import.downloadFailed')->middleware('throttle:20,1');
                Route::post('/import/download-report', [AdminEvaluationImportController::class, 'downloadReport'])->name('import.downloadReport')->middleware('throttle:20,1');
                Route::get('/import/batches', [AdminEvaluationImportController::class, 'batches'])->name('import.batches.index');
                Route::get('/import/batches/{log}', [AdminEvaluationImportController::class, 'showBatch'])->name('import.batches.show')->whereNumber('log');
                Route::get('/import/batches/{log}/skipped-export', [AdminEvaluationImportController::class, 'downloadSkippedRows'])->name('import.batches.skipped-export')->middleware('throttle:20,1')->whereNumber('log');
                Route::post('/import/batches/{log}/rollback', [AdminEvaluationImportController::class, 'rollback'])->name('import.batches.rollback')->middleware('throttle:10,1')->whereNumber('log');
                Route::get('/create/{employee_nik?}', [AdminEvaluationController::class, 'create'])->name('create');
                Route::post('/store', [AdminEvaluationController::class, 'store'])->name('store');
                Route::get('/{evaluation}/edit', [AdminEvaluationController::class, 'edit'])->name('edit');
                Route::put('/{evaluation}', [AdminEvaluationController::class, 'update'])->name('update');
                Route::delete('/{evaluation}', [AdminEvaluationController::class, 'destroy'])->name('destroy');
            });
        });

        // Competency Assessments (3-year periodic history)
        Route::prefix('assessments')->name('assessments.')->group(function () {
            Route::get('/{assessment}/detail', [AdminAssessmentController::class, 'show'])
                ->middleware('can:penilaian.view')
                ->name('show');

            Route::middleware('can:penilaian.manage')->group(function () {
                Route::get('/create/{employee_nik?}', [AdminAssessmentController::class, 'create'])->name('create');
                Route::post('/store', [AdminAssessmentController::class, 'store'])->name('store');
                Route::get('/{assessment}/edit', [AdminAssessmentController::class, 'edit'])->name('edit');
                Route::put('/{assessment}', [AdminAssessmentController::class, 'update'])->name('update');
                Route::delete('/{assessment}', [AdminAssessmentController::class, 'destroy'])->name('destroy');
            });
        });

        // Vacancies — read-only monitoring dashboard
        Route::prefix('vacancies')->name('vacancies.')->group(function () {
            Route::get('/', [JobVacancyController::class, 'index'])->name('index');
        });

        // Mutasi & Penempatan — unified transfer module
        Route::prefix('mutasi')->name('mutasi.')->group(function () {
            Route::get('/', [MutasiController::class, 'index'])->name('index');
            Route::get('/create', [MutasiController::class, 'create'])->name('create');
            Route::get('/chain', [MutasiController::class, 'chain'])->name('chain');
            Route::get('/history', [MutasiController::class, 'history'])->name('history');
            Route::get('/job-history/{jobHistory}/download-sk', [MutasiController::class, 'downloadSk'])->middleware('throttle:20,1')->name('downloadSk');
        });

        // Master Data Management
        Route::prefix('master')->name('master.')->group(function () {
            // Units
            Route::post('units/{unit}/toggle', [UnitController::class, 'toggleStatus'])->name('units.toggle');
            Route::post('units/{unit}/operational-status', [UnitController::class, 'updateOperationalStatus'])->name('units.operational-status');
            Route::resource('units', UnitController::class)->only(['store', 'update', 'destroy']);

            // Sebaran Formasi: gambaran lintas unit formasi jabatan terisi dan kosong (read-only, JobVacancyService)
            Route::view('sebaran', 'admin.master.sebaran.index')->name('sebaran.index');
            // Jabatan Penampungan: Advisor dan Diperbantukan di luar formasi (dibuat, dibuka pada unit, bezetting per unit)
            Route::view('penampungan', 'admin.master.penampungan.index')->name('penampungan.index');
            // Tautan lama tab "Formasi Lowong" diteruskan ke Sebaran Formasi dengan filternya.
            // Tab lama hanya menampilkan formasi kosong, jadi tanpa status bawaannya tetap "kosong".
            Route::get('lowongan', [MasterRouteController::class, 'lowonganRedirect']);

            // Versi Struktur: struktur organisasi dan pemangku jabatan menurut SK yang berlaku pada versi atau tanggal terpilih (read-only)
            Route::view('versi', 'admin.master.versi.index')->name('versi.index');

            // Riwayat perubahan master (read-only)
            Route::view('riwayat', 'admin.master.riwayat.index')->name('riwayat.index');

            // Surat Keputusan (SK) struktur organisasi: daftar, buat, tinjau, detail, unduh berkas
            Route::view('sk', 'admin.master.sk.index')->name('sk.index');
            Route::view('sk/baru', 'admin.master.sk.create')->name('sk.create');
            Route::get('sk/template', StructureDecreeTemplateController::class)->middleware('throttle:20,1')->name('sk.template');
            Route::get('sk/{decree}/tinjau', [MasterRouteController::class, 'skReview'])->name('sk.review');
            Route::get('sk/{decree}/unduh/{berkas}', StructureDecreeDownloadController::class)->middleware('throttle:20,1')->name('sk.download');
            Route::get('sk/{decree}', [MasterRouteController::class, 'skShow'])->name('sk.show');

            // Formasi (formasi jabatan per unit)
            // Daftar unit; tautan lama ?unit= diteruskan ke halaman detail unit.
            Route::get('formasi', [MasterRouteController::class, 'formasiIndex'])->name('formasi.index');
            // Detail formasi jabatan satu unit (URL sendiri: dapat dibagikan, tombol Kembali peramban berfungsi).
            Route::get('formasi/{unit}', [MasterRouteController::class, 'formasiShow'])->name('formasi.show');

            // Positions
            Route::post('positions/{position}/toggle', [PositionController::class, 'toggleStatus'])->name('positions.toggle');
            Route::resource('positions', PositionController::class)->only(['store', 'update', 'destroy']);
        });

        // API for Smart Classification (SSOT via Service)
        Route::get('/api/classify-position', [ClassificationApiController::class, 'classifyPosition'])->name('api.classify-position');
        // API for Dynamic Cascading Position List
        Route::get('/api/unit-positions', [ClassificationApiController::class, 'unitPositions'])->name('api.unit-positions');
    });
