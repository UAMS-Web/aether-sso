<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add the column Aether SSO marks a deactivated user in, for a site that
 * stores users with Statamic's Eloquent driver.
 *
 * That driver keeps each user data key in a column, so without this one a
 * deactivated user cannot be marked or reactivated. Null means active. A site
 * storing users in files needs no migration. It is published with the
 * `entra_object_id` migration:
 *
 *     php artisan vendor:publish --tag=aether-sso-migrations
 */
return new class extends Migration
{
    /**
     * Add the column.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('aether_sso_deactivated_at')->nullable();
        });
    }

    /**
     * Remove the column.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('aether_sso_deactivated_at');
        });
    }
};
