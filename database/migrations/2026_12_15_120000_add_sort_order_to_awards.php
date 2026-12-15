<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Шагналын бүртгэлийн дарааллыг гараар өөрчлөх багана.
 *
 * Ердийн үед бүртгэл id-гаараа эрэмбэлэгддэг. Зарим мөрийг «сүүлд
 * бүртгэгдсэн» болгон жагсаалтын эхэнд гаргах шаардлага гардаг тул
 * энэ баганад утга өгч эрэмбийг нь дээшлүүлнэ.
 *
 * Хоосон (null) бол id-гаараа эрэмбэлэгдэнэ — одоо байгаа бүх мөр
 * хэвээрээ үлдэнэ.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('awards') || Schema::hasColumn('awards', 'sort_order')) {
            return;
        }

        Schema::table('awards', function (Blueprint $table) {
            $table->unsignedBigInteger('sort_order')->nullable()->after('id')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('awards') || ! Schema::hasColumn('awards', 'sort_order')) {
            return;
        }

        Schema::table('awards', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
