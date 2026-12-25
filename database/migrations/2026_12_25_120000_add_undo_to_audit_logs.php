<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Үйлдэл буцаах, дахих боломж.
 *
 * «undone_at» нь буцаасан бичлэгийг тэмдэглэнэ, «snapshot» нь устгасан
 * мөрийг бүтнээр нь хадгалах тул буцаахад дахин үүсгэж чадна.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->timestamp('undone_at')->nullable()->after('changes');
            $table->json('snapshot')->nullable()->after('undone_at');

            $table->index(['user_id', 'model_type', 'undone_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'model_type', 'undone_at']);
            $table->dropColumn(['undone_at', 'snapshot']);
        });
    }
};
