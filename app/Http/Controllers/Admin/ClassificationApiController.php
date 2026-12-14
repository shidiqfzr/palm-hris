<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Unit;
use App\Services\ManPowerPlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClassificationApiController extends Controller
{
    public function classifyPosition(Request $request, ManPowerPlanningService $service): JsonResponse
    {
        $emp = new Employee;
        $emp->jabatan = $request->query('jabatan', '');
        $emp->unit_kerja = $request->query('unit_kerja', '');
        $emp->level = $request->query('level', 'Karpim');
        $emp->golongan = $request->query('golongan', '');
        $emp->job_grade = $request->query('job_grade', '');

        return response()->json($service->classifyPosition($emp));
    }

    public function unitPositions(Request $request): JsonResponse
    {
        $unitName = $request->query('unit_name');
        $level = $request->query('level');

        if (! $unitName) {
            return response()->json(['positions' => []]);
        }

        $unit = Unit::where('nama', $unitName)->first();
        if (! $unit) {
            return response()->json(['positions' => []]);
        }

        $query = $unit->positions()->where('positions.is_active', true);
        if ($level) {
            $query->where('positions.level', $level);
        }

        $positions = $query->pluck('positions.nama')->toArray();

        return response()->json(['positions' => $positions]);
    }
}
