<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Controller;
use App\Models\BezettingBackfillRun;
use App\Models\StructureDecree;
use App\Models\Unit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MasterRouteController extends Controller
{
    public function bezettingShow(BezettingBackfillRun $run): View
    {
        return view('admin.employees.bezetting.show', ['run' => $run]);
    }

    public function lowonganRedirect(Request $request): RedirectResponse
    {
        $params = [];
        foreach (['unit', 'status', 'search', 'durasi'] as $key) {
            $value = $request->query($key);
            $value = $key === 'status' && ($value === null || $value === '') ? 'kosong' : $value;

            if (is_string($value) && $value !== '') {
                $params[$key] = $value;
            }
        }

        return redirect()->route('admin.master.sebaran.index', $params, 301);
    }

    public function skReview(StructureDecree $decree): View
    {
        return view('admin.master.sk.create', ['decree' => $decree]);
    }

    public function skShow(StructureDecree $decree): View
    {
        return view('admin.master.sk.show', ['decree' => $decree]);
    }

    public function formasiIndex(Request $request): View|RedirectResponse
    {
        $unitId = $request->integer('unit');

        return $unitId && Unit::whereKey($unitId)->exists()
            ? redirect()->route('admin.master.formasi.show', $unitId)
            : view('admin.master.formasi.index');
    }

    public function formasiShow(Unit $unit): View
    {
        return view('admin.master.formasi.show', ['unit' => $unit]);
    }
}
