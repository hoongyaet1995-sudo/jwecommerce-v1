<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('marketing_post_automations', function (Blueprint $table) {
            $table->unsignedBigInteger('industry_turn')->default(0);
        });
        Schema::table('marketing_posts', function (Blueprint $table) {
            $table->uuid('industry_rule_id')->nullable();
            $table->json('industry_approved_assets')->nullable();
            $table->unsignedBigInteger('industry_turn')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_posts', fn (Blueprint $table) => $table->dropColumn(['industry_rule_id', 'industry_turn', 'industry_approved_assets']));
        Schema::table('marketing_post_automations', fn (Blueprint $table) => $table->dropColumn('industry_turn'));
    }
};
