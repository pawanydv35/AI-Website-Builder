<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();          // unguessable owner link (no auth in v1)
            $t->string('slug')->nullable()->unique();   // public URL /s/{slug}
            $t->string('business_name');
            $t->string('city');
            $t->string('gbp_url', 1000)->nullable();
            $t->json('links')->nullable();
            $t->string('status', 20)->default('draft'); // processing|needs_input|ready|generated|published
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);                     // link|gbp|file|search|paste
            $t->string('label', 500);
            $t->string('url', 1000)->nullable();
            $t->string('path')->nullable();
            $t->string('mime', 100)->nullable();
            $t->longText('text')->nullable();
            $t->string('status', 20)->default('pending'); // pending|ok|blocked|failed
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('facts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->foreignId('source_id')->nullable()->constrained()->nullOnDelete();
            $t->string('field', 30);
            $t->text('value');
            $t->text('evidence')->nullable();
            $t->string('origin', 500)->nullable();      // human-readable source label or "user"
            $t->string('status', 20)->default('active'); // active|conflict|rejected
            $t->timestamps();
        });
        Schema::create('questions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20);                     // disambiguation|conflict|missing|blocked_source
            $t->string('field', 30)->nullable();
            $t->foreignId('source_id')->nullable();
            $t->text('prompt');
            $t->json('options')->nullable();
            $t->text('answer')->nullable();
            $t->boolean('resolved')->default(false);
            $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20);
            $t->unsignedInteger('position')->default(0);
            $t->json('content');
            $t->json('warnings')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        foreach (['sections', 'questions', 'facts', 'sources', 'projects'] as $t) Schema::dropIfExists($t);
    }
};
