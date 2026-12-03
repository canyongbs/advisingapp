<?php

use App\Features\DesktopNotificationFeature;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function() {
            Schema::create('push_subscriptions', function (Blueprint $table) {
                $table->uuid('id')->primary();

                $table->uuidMorphs('subscribable', 'push_subscriptions_subscribable_morph_idx');
                $table->string('endpoint', 500)->unique();
                $table->string('public_key')->nullable();
                $table->string('auth_token')->nullable();
                $table->string('content_encoding')->nullable();

                $table->timestamps();
            });

            DesktopNotificationFeature::activate();
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            DesktopNotificationFeature::deactivate();

            Schema::dropIfExists('push_subscriptions');
        });
    }
};
