<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "My desk": which widgets an account put on its home page, in order. Web-only preference data; additive and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('account_desk_layouts')) {
            return;
        }
        Schema::create('account_desk_layouts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id')->unique('account_desk_layouts_account_uq');
            $table->json('widgets');
            $table->timestamps();
        });
    }

    /** Keeps the table and its data, like the earlier additive amendments. */
    public function down(): void {}
};
