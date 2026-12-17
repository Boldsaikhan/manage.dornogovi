<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Архивын бүртгэлийг дөрвөн хэсэгт хуваана — байнгын, түр, ХХНЖ, архивласан.
 *
 * Хэсэг бүр өөр баганатай тул шаардлагатай талбаруудыг нэг дор нэмж,
 * «scope» баганаар ялгана. Байгаа мөрүүд байнгын хэсэгт үлдэнэ.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('scope', 32)->default('bainga')->index()->after('id');
            // Бүлгийн гарчиг: «1.Төрийн захиргааны удирдлагын баримт».
            $table->string('section')->nullable()->after('scope');
            $table->string('row_no', 32)->nullable()->after('section');
            // ХХНЖ-ийн хэргийн индекс (01/12 гэх мэт).
            $table->string('index_code', 64)->nullable()->after('row_no');
            // Он цагийн хязгаар — чөлөөт бичвэр, учир нь «2018.01.02 2018.01.31» хэлбэртэй.
            $table->string('period')->nullable()->after('title');
            $table->unsignedInteger('page_count')->nullable()->after('period');
            // Хадгалах хугацаа: цаасан болон цахим хувилбар тусдаа.
            $table->string('retention')->nullable()->after('page_count');
            $table->string('retention_digital')->nullable()->after('retention');
            $table->string('responsible')->nullable()->after('retention_digital');
            $table->text('note')->nullable()->after('responsible');
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->dropColumn([
                'scope', 'section', 'row_no', 'index_code', 'period',
                'page_count', 'retention', 'retention_digital', 'responsible', 'note',
            ]);
        });
    }
};
