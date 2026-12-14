<?php

namespace App\Http\Controllers\Admin\Master;

use App\Http\Controllers\Controller;
use App\Services\Structure\StructureTemplateBuilder;
use App\Support\HrisPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan template lampiran SK: struktur organisasi saat ini dalam format unggahan. Tanpa data pribadi.
 */
class StructureDecreeTemplateController extends Controller
{
    public function __invoke(Request $request, StructureTemplateBuilder $builder): StreamedResponse
    {
        Gate::authorize(HrisPermission::STRUKTUR_PREPARE);

        $user = $request->user();

        return response()->streamDownload(
            fn () => $builder->writeTo('php://output', $user),
            StructureTemplateBuilder::FILE_NAME,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
