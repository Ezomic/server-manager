<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tokens = DB::table('servers')->whereNotNull('agent_token')->pluck('agent_token', 'id');

        foreach ($tokens as $id => $token) {
            if (is_string($token)) {
                DB::table('servers')->where('id', $id)->update(['agent_token' => hash('sha256', $token)]);
            }
        }

        Schema::table('servers', function (Blueprint $table) {
            $table->renameColumn('agent_token', 'agent_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->renameColumn('agent_token_hash', 'agent_token');
        });
    }
};
