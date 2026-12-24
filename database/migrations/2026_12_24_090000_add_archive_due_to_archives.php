<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ХХНЖ-д «Архивлах хугацаа» багана нэмнэ.
 *
 * Хадгалах хугацаанаас тусдаа — хэргийг архивт хэдийд шилжүүлэхийг
 * заана. «2027 он», «2027.01.15» гэх мэт янз бүрээр бичигддэг тул
 * чөлөөт бичвэрээр хадгална.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('archive_due')->nullable()->after('retention_digital');
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->dropColumn('archive_due');
        });
    }
};
