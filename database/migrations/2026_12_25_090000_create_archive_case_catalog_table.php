<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Үлгэрчилсэн болон салбарын жагсаалт»-ын лавлах хүснэгт.
 *
 * ХХНЖ-д хэргийн гарчгийг сонгоход хадгалах хугацаа нь өөрөө
 * бичигдэхийн тулд жагсаалтын зүйл бүрийг энд хадгална.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archive_case_catalog', function (Blueprint $table) {
            $table->id();
            // ҮЖ-ийн зүйлийн дугаар ба дэд үсэг: «10», «а».
            $table->string('item_no', 12)->nullable();
            $table->string('sub', 4)->nullable();
            $table->string('section', 255)->nullable();
            $table->text('title');
            $table->string('retention_paper', 120)->nullable();
            $table->string('retention_digital', 120)->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index('item_no');
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_case_catalog');
    }
};
