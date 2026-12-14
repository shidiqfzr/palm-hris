<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Promote legacy blanket `admin` accounts to explicit `kabag_sdm` approver role.
     */
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'admin')
            ->update(['role' => 'kabag_sdm']);
    }

    /**
     * Intentional no-op: reverting functional roles back to removed legacy `admin` would break portal access.
     */
    public function down(): void
    {
        // No-op by design (legacy blanket 'admin' role permanently retired).
    }
};
