<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gallery_images', function (Blueprint $table) {
            $table->string('type', 10)->default('image')->after('gallery_category_id');
            $table->string('mime_type', 100)->nullable()->after('type');
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::table('gallery_images', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'mime_type']);
        });
    }
};
