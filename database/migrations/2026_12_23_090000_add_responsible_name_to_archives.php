<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ХХНЖ-ийн «Хариуцах албан тушаалтан» баганыг хоёр болгоно.
 *
 * Албан тушаал, овог нэр нэг нүдэнд холилдож бичигдсэн тул нэрээ
 * тусад нь гаргаж, утасны жагсаалтаас сонгодог болгоно.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->string('responsible_name')->nullable()->after('responsible');
        });
    }

    public function down(): void
    {
        Schema::table('archives', function (Blueprint $table) {
            $table->dropColumn('responsible_name');
        });
    }
};
