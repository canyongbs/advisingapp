<?php

namespace AdvisingApp\Organization\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Every writer of organization domains must hold this lock while checking and saving them, otherwise two writers can
 * both pass the uniqueness check before either saves. Advisory locks are scoped to the database, so each tenant gets
 * its own lock.
 */
class OrganizationDomainsLock
{
    private const string KEY = 'organization-domains';

    /**
     * Blocks until the lock is available. It is released when the current transaction ends.
     */
    public function acquire(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('The organization domains lock must be acquired inside a transaction.');
        }

        DB::selectOne('SELECT pg_advisory_xact_lock(hashtext(?))', [self::KEY]);
    }
}