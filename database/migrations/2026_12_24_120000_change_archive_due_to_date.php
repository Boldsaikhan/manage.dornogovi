<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Архивлах хугацаа»-г огноо болгоно.
 *
 * Чөлөөт бичвэрээр эхэлсэн ч хуанлиар сонгодог байх нь зөв. Багана
 * хоосон байхад нь (бичигдсэн утга байхгүй) хөрвүүлж байна.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->date('archive_due')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('archive_due')->nullable()->change();
        });
    }
};
