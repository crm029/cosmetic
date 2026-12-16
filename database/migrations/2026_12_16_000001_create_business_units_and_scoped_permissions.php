<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('code', 60)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('business_unit_user', function (Blueprint $table) {
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['business_unit_id', 'user_id']);
        });

        Schema::create('business_unit_user_permission', function (Blueprint $table) {
            $table->foreignId('business_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['business_unit_id', 'user_id', 'permission_id'], 'bu_user_permission_primary');
            $table->foreign(['business_unit_id', 'user_id'], 'bu_user_permission_membership_fk')
                ->references(['business_unit_id', 'user_id'])
                ->on('business_unit_user')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_unit_user_permission');
        Schema::dropIfExists('business_unit_user');
        Schema::dropIfExists('business_units');
    }
};
