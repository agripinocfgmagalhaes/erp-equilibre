<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('projetos', 'conta_bancaria_id')) {
            Schema::table('projetos', function (Blueprint $t) {
                $t->unsignedBigInteger('conta_bancaria_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('projetos', 'conta_bancaria_id')) {
            Schema::table('projetos', fn (Blueprint $t) => $t->dropColumn('conta_bancaria_id'));
        }
    }
};
