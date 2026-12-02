<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 将 Laravel 默认 users 表改造为 LSA 统一用户表。
 *
 * 改造前该表为 0 条数据、未被任何模型使用（后台管理员使用 admin_users）。
 */
return new class() extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('ulid', 26)->after('id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('ulid', 'users_ulid_unique');
            $table->renameColumn('name', 'username');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 100)->change();
            $table->string('display_name', 100)->nullable()->after('username');
            $table->string('password', 255)->nullable()->change();
            $table->unsignedTinyInteger('status')->default(1)->after('password');
            $table->dateTime('last_login_at')->nullable()->after('status');
            $table->dateTime('created_at')->nullable()->change();
            $table->dateTime('updated_at')->nullable()->change();
            $table->dateTime('deleted_at')->nullable()->after('updated_at');
            $table->unique('username', 'users_username_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_email_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 190)->nullable()->change();
            $table->unique('email', 'users_email_unique');
            $table->string('phone', 32)->nullable()->after('email');
            $table->unique('phone', 'users_phone_unique');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'remember_token']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->rememberToken();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_phone_unique');
            $table->dropUnique('users_email_unique');
            $table->dropUnique('users_username_unique');
            $table->dropUnique('users_ulid_unique');
            $table->dropColumn(['ulid', 'display_name', 'phone', 'status', 'last_login_at', 'deleted_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)->nullable(false)->change();
            $table->string('username', 255)->change();
            $table->renameColumn('username', 'name');
        });
    }
};
