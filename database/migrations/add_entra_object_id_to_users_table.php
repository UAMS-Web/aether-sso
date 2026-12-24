<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add the column Aether SSO links a user to their identity-provider object
 * identifier in, for a site that stores users with Statamic's Eloquent driver.
 *
 * That driver keeps each user data key in a column, so without this one the
 * first sign-in cannot save the link. A site storing users in files needs no
 * migration. Publish it with:
 *
 *     php artisan vendor:publish --tag=aether-sso-migrations
 *
 * The column is unique, so the database itself refuses a second user linked to
 * one identifier; several unlinked users each hold null.
 */
return new class extends Migration
{
    /**
     * Add the column.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('entra_object_id')->nullable()->unique();
        });
    }

    /**
     * Remove the column.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['entra_object_id']);
            $table->dropColumn('entra_object_id');
        });
    }
};
