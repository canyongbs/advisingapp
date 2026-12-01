<?php

use AdvisingApp\Organization\Support\OrganizationDomainsLock;
use Illuminate\Support\Facades\DB;

it('must be acquired inside a transaction', function (): void {
    DB::shouldReceive('transactionLevel')->andReturn(0);

    app(OrganizationDomainsLock::class)->acquire();
})->throws(LogicException::class, 'The organization domains lock must be acquired inside a transaction.');
