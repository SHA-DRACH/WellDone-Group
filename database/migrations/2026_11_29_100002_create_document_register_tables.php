<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The document register: every uploaded or issued document has a Doc ID, a
 * fingerprint of the file, and a private token behind its QR code.
 *
 * company_documents: letters and notices written here on the company
 * letterhead, issued as Word files, and emailed or printed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registered_documents', function (Blueprint $table) {
            $table->id();
            $table->string('doc_id', 30)->nullable()->unique();
            $table->string('token', 40)->unique();
            $table->nullableMorphs('subject');
            $table->string('kind', 60);
            $table->string('title');
            $table->string('disk', 20);
            $table->string('path')->index();
            $table->char('sha256', 64)->nullable();
            // The copy carrying the QR code, when one is made from the original.
            $table->char('stamped_sha256', 64)->nullable();
            // registered = on file; verified = issued or approved by the company.
            $table->string('status', 20)->default('registered');
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('company_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('recipient')->nullable();
            $table->longText('body')->nullable();
            // A finished Word file uploaded instead of writing the text here.
            $table->string('source_path')->nullable();
            $table->string('file_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->unsignedInteger('emails_sent')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('registered_documents');
    }
};
