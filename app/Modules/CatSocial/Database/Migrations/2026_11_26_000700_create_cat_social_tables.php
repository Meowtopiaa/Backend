<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Timeline Community Posts (Prefix modul: social_)
        Schema::create('social_posts', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('cat_id', 26)->nullable();
            $table->boolean('is_unregistered_cat')->default(false);
            $table->char('media_id', 26)->nullable();
            $table->string('spot_text', 120)->nullable();
            $table->text('content');
            $table->boolean('is_promoted')->default(false);
            $table->unsignedInteger('shares_count')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('cat_id')->references('id')->on('cats')->nullOnDelete();
            $table->foreign('media_id')->references('id')->on('media_files')->nullOnDelete();
            $table->index(['is_promoted', 'created_at'], 'social_posts_promoted_created_idx');
            $table->index(['cat_id', 'created_at'], 'social_posts_cat_created_idx');
        });

        // 2. Likes on Timeline Posts
        Schema::create('social_post_likes', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('post_id', 26);
            $table->char('user_id', 26);
            $table->timestamps();

            $table->unique(['post_id', 'user_id'], 'social_post_likes_unique');
            $table->foreign('post_id')->references('id')->on('social_posts')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // 3. Comments & Nested Replies on Timeline Posts
        Schema::create('social_post_comments', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('post_id', 26);
            $table->char('user_id', 26);
            $table->char('parent_id', 26)->nullable();
            $table->text('content');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('post_id')->references('id')->on('social_posts')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['post_id', 'parent_id', 'created_at'], 'social_post_comments_lookup_idx');
        });

        Schema::table('social_post_comments', function (Blueprint $table) {
            $table->foreign('parent_id', 'social_post_comments_parent_fk')
                ->references('id')
                ->on('social_post_comments')
                ->cascadeOnDelete();
        });

        // 4. Likes ("Membantu") on Post Comments
        Schema::create('social_post_comment_likes', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('comment_id', 26);
            $table->char('user_id', 26);
            $table->timestamps();

            $table->unique(['comment_id', 'user_id'], 'social_post_comment_likes_unique');
            $table->foreign('comment_id')->references('id')->on('social_post_comments')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // 5. Catalog Cat Likes / Favorites (reads master `cats`)
        Schema::create('social_cat_likes', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('cat_id', 26);
            $table->char('user_id', 26);
            $table->timestamps();

            $table->unique(['cat_id', 'user_id'], 'social_cat_likes_unique');
            $table->foreign('cat_id')->references('id')->on('cats')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // 6. Catalog Reviews & Nested Replies (Source for AI Overview)
        Schema::create('social_cat_comments', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('cat_id', 26);
            $table->char('user_id', 26);
            $table->char('parent_id', 26)->nullable();
            $table->text('content');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('cat_id')->references('id')->on('cats')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['cat_id', 'parent_id', 'created_at'], 'social_cat_comments_lookup_idx');
        });

        Schema::table('social_cat_comments', function (Blueprint $table) {
            $table->foreign('parent_id', 'social_cat_comments_parent_fk')
                ->references('id')
                ->on('social_cat_comments')
                ->cascadeOnDelete();
        });

        // 7. Likes ("Membantu") on Catalog Reviews
        Schema::create('social_cat_comment_likes', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('comment_id', 26);
            $table->char('user_id', 26);
            $table->timestamps();

            $table->unique(['comment_id', 'user_id'], 'social_cat_comment_likes_unique');
            $table->foreign('comment_id')->references('id')->on('social_cat_comments')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        // 8. Cached Google Maps Review-style AI Overview per Cat
        Schema::create('social_cat_ai_overviews', function (Blueprint $table) {
            $table->char('id', 26)->primary();
            $table->char('cat_id', 26)->unique('social_cat_ai_overviews_cat_unique');
            $table->text('summary_text');
            $table->string('extracted_traits', 255)->nullable();
            $table->string('extracted_habits', 255)->nullable();
            $table->string('extracted_active_hours', 255)->nullable();
            $table->json('topics')->nullable();
            $table->unsignedInteger('source_comments_count')->default(0);
            $table->timestamps();

            $table->foreign('cat_id')->references('id')->on('cats')->cascadeOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE social_cat_ai_overviews ALTER COLUMN topics TYPE jsonb USING topics::jsonb');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE social_cat_ai_overviews ALTER COLUMN topics TYPE json USING topics::json');
        }

        Schema::dropIfExists('social_cat_ai_overviews');
        Schema::dropIfExists('social_cat_comment_likes');

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('social_cat_comments', function (Blueprint $table) {
                $table->dropForeign('social_cat_comments_parent_fk');
            });
        }
        Schema::dropIfExists('social_cat_comments');

        Schema::dropIfExists('social_cat_likes');
        Schema::dropIfExists('social_post_comment_likes');

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('social_post_comments', function (Blueprint $table) {
                $table->dropForeign('social_post_comments_parent_fk');
            });
        }
        Schema::dropIfExists('social_post_comments');

        Schema::dropIfExists('social_post_likes');
        Schema::dropIfExists('social_posts');
    }
};
