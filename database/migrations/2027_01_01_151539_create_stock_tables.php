<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->decimal('rate', 8, 4)->default('1.12');
            $t->boolean('compact')->default(false);
        });
        Schema::create('securities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('symbol', 40);
            $t->unique(['user_id', 'symbol']);
            $t->string('company');
            $t->string('exchange')->nullable();
            $t->string('sector')->nullable();
            $t->boolean('archived')->default(false);
            $t->timestamps();
        });
        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('security_id')->constrained('securities')->cascadeOnDelete();
            $t->dateTime('observed_at');
            $t->string('source');
            $t->string('kind');
            $t->decimal('price', 18, 6);
            $t->index(['security_id', 'observed_at']);
        });
        Schema::create('trades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('security_id')->constrained('securities');
            $t->uuid('token');
            $t->unique(['user_id', 'token']);
            $t->date('day');
            $t->integer('sequence');
            $t->string('side');
            $t->integer('quantity');
            $t->decimal('price', 18, 6);
            foreach (['gross', 'fees', 'net'] as $field) {
                $t->decimal($field, 24, 2);
            }
            $t->string('mode');
            $t->string('status');
            $t->json('items');
            $t->string('reference')->nullable();
            $t->time('execution')->nullable();
            $t->date('settlement')->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('voided_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'day', 'sequence', 'id']);
            $t->index(['security_id', 'side']);
        });
        Schema::create('audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trade_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->json('previous')->nullable();
            $t->json('current');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['audits', 'trades', 'quotes', 'securities'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['rate', 'compact']));
    }
};
