<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Instagram galleries: the platform's connection, each organisation's settings, hashtags, posts, where they show, reports. Only creates tables. */
return new class extends Migration
{
    public function up(): void
    {
        $this->create('social_accounts', function (Blueprint $table) {
            // The platform's Instagram account's id, name and the Facebook Page it is linked to.
            $table->string('external_id', 64);
            $table->string('username', 64);
            $table->string('page_id', 64);
            // Encrypted by the model.
            $table->text('access_token');
            $table->string('status', 16)->default('connected');
            $table->string('last_error')->nullable();
            $table->timestamp('last_read_at')->nullable();
        });

        $this->create('social_galleries', function (Blueprint $table) {
            $table->foreignId('organisation_id')->unique()->constrained('organisations')->cascadeOnDelete();
            $table->boolean('active')->default(false);
            // The organisation's Instagram name, without @; when given, a post must name it too.
            $table->string('handle', 64)->nullable();
            // New posts wait for an admin.
            $table->boolean('approve_first')->default(false);
        });

        $this->create('social_hashtags', function (Blueprint $table) {
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            // What it is for, e.g. event + the event's uid.
            $table->string('subject_type', 32);
            $table->char('subject_uid', 36);
            // Lower case, without #.
            $table->string('tag', 100);
            // The same while it is in use, else empty: two events never share one at the same time.
            $table->string('tag_in_use', 100)->nullable()->unique();
            // current (shown to people), ended.
            $table->string('status', 16)->default('current');
            $table->timestamp('active_until')->nullable();
            $table->index(['subject_type', 'subject_uid', 'status']);
        });

        $this->create('social_posts', function (Blueprint $table) {
            $table->string('external_id', 64)->unique();
            $table->string('permalink', 500);
            $table->string('media_type', 32);
            // The picture (a video's cover, the first of several): Instagram's own address, no copy is kept; it changes, and is read again each time.
            $table->text('media_url')->nullable();
            $table->string('username', 64)->nullable();
            $table->text('caption')->nullable();
            $table->unsignedInteger('like_count')->nullable();
            $table->unsignedInteger('comments_count')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            // Since when Instagram no longer finds it: off the public page, "Deleted" for admins.
            $table->timestamp('missing_since')->nullable();
            // Still not found a day later: its text and picture address are emptied, and only Fetch now asks about it again.
            $table->timestamp('gone_at')->nullable();
        });

        $this->create('social_post_placements', function (Blueprint $table) {
            $table->foreignId('post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('hashtag_id')->constrained('social_hashtags')->cascadeOnDelete();
            $table->foreignId('organisation_id')->constrained('organisations')->cascadeOnDelete();
            $table->string('status', 16);
            // An admin looked at a report and kept the post: later reports no longer hide it by themselves.
            $table->timestamp('checked_at')->nullable();
            $table->unique(['post_id', 'hashtag_id']);
            $table->index(['organisation_id', 'status']);
        });

        $this->create('social_post_reports', function (Blueprint $table) {
            $table->foreignId('placement_id')->constrained('social_post_placements')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('reason', 32);
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('handled_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['social_post_reports', 'social_post_placements', 'social_posts', 'social_hashtags', 'social_galleries', 'social_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** With an id, a uid, who made it and when; skipped when the table is there (an update that stopped halfway). */
    private function create(string $name, Closure $columns): void
    {
        if (Schema::hasTable($name)) {
            return;
        }
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->id();
            $table->char('uid', 36)->unique();
            $columns($table);
            // Foundation Author: a user's id, 0 for the system; no default and no foreign key.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }
};
