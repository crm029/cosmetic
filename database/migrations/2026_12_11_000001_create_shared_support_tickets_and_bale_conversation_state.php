<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bale_subscribers', function (Blueprint $table) {
            $table->string('conversation_state', 80)->nullable()->index();
            $table->json('conversation_data')->nullable();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('source', 20)->default('web')->after('type')->index();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('website')->index();
            $table->string('bale_user_id', 80)->nullable()->index();
            $table->string('customer_name', 160);
            $table->string('mobile', 20)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('subject', 150)->nullable();
            $table->text('message');
            $table->string('status', 20)->default('open')->index();
            $table->text('reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        if (Schema::hasTable('contact_messages')) {
            foreach (DB::table('contact_messages')->orderBy('id')->cursor() as $row) {
                DB::table('support_tickets')->insert([
                    'source' => 'website',
                    'customer_name' => $row->name,
                    'mobile' => $row->mobile,
                    'email' => $row->email,
                    'subject' => $row->subject,
                    'message' => $row->message,
                    'status' => $row->is_read ? 'in_progress' : 'open',
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }

        if (Schema::hasTable('bale_support_tickets')) {
            foreach (DB::table('bale_support_tickets')->orderBy('id')->cursor() as $row) {
                DB::table('support_tickets')->insert([
                    'user_id' => $row->user_id,
                    'source' => 'bale',
                    'bale_user_id' => $row->bale_user_id,
                    'customer_name' => $row->customer_name ?: 'مشتری بله',
                    'mobile' => $row->mobile,
                    'message' => $row->message,
                    'status' => $row->status,
                    'reply' => $row->reply,
                    'replied_by' => $row->replied_by,
                    'replied_at' => $row->replied_at,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_tickets');
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::table('bale_subscribers', function (Blueprint $table) {
            $table->dropColumn(['conversation_state', 'conversation_data']);
        });
    }
};
