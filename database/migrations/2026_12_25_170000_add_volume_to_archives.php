<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Хадгаламжийн нэгжийн боть.
 *
 * Нэг хэрэг олон боть болж хуваагдах тул зөвхөн тоон утга авна.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->unsignedSmallInteger('volume')->nullable()->after('period');
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->dropColumn('volume');
        });
    }
};
