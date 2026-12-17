<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Хадгаламжийн нэгжийн гарчиг 255 тэмдэгтэд багтахгүй — бүтэн хэргийн
 * агуулгыг бичдэг тул текст болгоно.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->text('title')->change();
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('title')->change();
        });
    }
};
