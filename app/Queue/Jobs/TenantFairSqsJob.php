<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Advising App® is licensed under the Elastic License 2.0. For more details,
    see https://github.com/canyongbs/advisingapp/blob/main/LICENSE.

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Advising App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    https://www.canyongbs.com or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

namespace App\Queue\Jobs;

use App\Queue\SqsOverflowStorage;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Queue\Jobs\SqsJob;
use Override;
use RuntimeException;

class TenantFairSqsJob extends SqsJob
{
    /**
     * A message whose offloaded payload is confirmed gone can never be processed, so it is deleted rather than
     * redelivered until the queue's retention period expires. The overflow store also returns null when a read fails,
     * so a payload that still exists leaves the message on the queue to be retried.
     *
     * @throws RuntimeException
     */
    #[Override]
    public function getRawBody(): string
    {
        if ($this->cachedRawBody !== null) {
            return $this->cachedRawBody;
        }

        $pointer = $this->overflowPointer();

        if ($pointer === null) {
            return $this->cachedRawBody = parent::getRawBody();
        }

        $rawBody = $this->overflowStore()->get($pointer);

        if (is_string($rawBody)) {
            return $this->cachedRawBody = $rawBody;
        }

        if (! $this->overflowStorage()->isMissing($this->tenantId(), $pointer)) {
            throw new RuntimeException("The offloaded payload of SQS message [{$this->getJobId()}] could not be read, so the message is left to be retried.");
        }

        if (! $this->isDeleted()) {
            $this->delete();
        }

        throw new RuntimeException("The offloaded payload of SQS message [{$this->getJobId()}] could not be found.");
    }

    #[Override]
    protected function overflowStore(): Repository
    {
        return $this->overflowStorage()->store($this->tenantId());
    }

    protected function overflowStorage(): SqsOverflowStorage
    {
        return $this->container->make(SqsOverflowStorage::class);
    }

    protected function tenantId(): ?string
    {
        $body = json_decode($this->job['Body'] ?? '', true);

        return is_string($body['tenantId'] ?? null) ? $body['tenantId'] : null;
    }
}
