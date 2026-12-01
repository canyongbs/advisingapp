<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Tpetry\PostgresqlEnhanced\Schema\Blueprint;
use Tpetry\PostgresqlEnhanced\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('organization_industries', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->caseInsensitiveText('name');
            $table->boolean('is_default')->default(false);

            $table->timestamps();
            $table->softDeletes();

            $table->uniqueIndex('name', 'organization_industries_name_unique')->where(fn (Builder $query) => $query->whereNull('deleted_at'));
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_industries');
    }
};
