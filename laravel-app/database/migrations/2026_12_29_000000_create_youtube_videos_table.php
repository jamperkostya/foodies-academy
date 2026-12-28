<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// YouTube facts of recipe videos that aren't on the channel (those are WordPress "video" posts),
// for the recipes' VideoObject markup. Filled by videos:sync.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('youtube_videos', function (Blueprint $table) {
            $table->string('id', 11)->primary();
            $table->timestamp('published_at')->nullable();
            // As on the channel's videos: "7:08", "1:02:05".
            $table->string('duration', 16)->nullable();
            $table->string('thumbnail')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('youtube_videos');
    }
};
