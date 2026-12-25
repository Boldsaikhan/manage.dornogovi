<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Архивын баримтыг аль хэлтэст хамаарахаар нь тэмдэглэнэ.
 *
 * Байнгын баримтын Word бүртгэлд хэлтсийн нэр нь бүлгийн гарчиг болж
 * бичигдсэн бөгөөд «section» баганад хадгалагдсан байсан. Тэндээс
 * цэгцэлж энэ баганад буулгана — эх бичвэрийг нь хэвээр үлдээнэ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('unit', 191)->nullable()->after('section');
            $table->index(['scope', 'unit']);
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->dropIndex(['scope', 'unit']);
            $table->dropColumn('unit');
        });
    }
};
