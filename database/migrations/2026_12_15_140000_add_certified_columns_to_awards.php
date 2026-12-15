<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Төрийн дээд шагналын «Тодорхойлсон» мэдээлэл.
 *
 * Аймгийн зөвлөлөөс шагналд тодорхойлсон огноо, тогтоолын дугаар.
 * Бүртгэлийн эх хүснэгтэд энэ хоёр багана эртнээс хөтлөгдсөн байсан
 * ч системд хадгалах талбаргүй байв.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('awards')) {
            return;
        }

        Schema::table('awards', function (Blueprint $table) {
            if (! Schema::hasColumn('awards', 'certified_on')) {
                $table->date('certified_on')->nullable()->after('years_in_sector');
            }

            if (! Schema::hasColumn('awards', 'certificate_number')) {
                $table->string('certificate_number')->nullable()->after('certified_on');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('awards')) {
            return;
        }

        Schema::table('awards', function (Blueprint $table) {
            foreach (['certified_on', 'certificate_number'] as $column) {
                if (Schema::hasColumn('awards', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
