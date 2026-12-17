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

use App\Models\Tenant;
use App\Queue\Jobs\TenantFairSqsJob;
use App\Queue\SqsOverflowStorage;
use Aws\Result;
use Aws\Sqs\SqsClient;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToReadFile;

$tenantFairSqsJobWithBody = function (string $body, ?SqsClient $sqs = null): TenantFairSqsJob {
    $sqs ??= Mockery::mock(SqsClient::class);

    assert($sqs instanceof SqsClient);

    return new TenantFairSqsJob(
        app(),
        $sqs,
        [
            'MessageId' => 'message-id',
            'ReceiptHandle' => 'receipt-handle',
            'Body' => $body,
            'Attributes' => ['ApproximateReceiveCount' => '1'],
        ],
        'sqs',
        'https://sqs.us-east-1.amazonaws.com/123456789012/default',
        config('queue.connections.sqs.overflow'),
    );
};

$sqsClientExpectingDeletion = function (): SqsClient {
    $sqs = Mockery::mock(SqsClient::class);
    $sqs->shouldReceive('deleteMessage')->once()->andReturn(new Result([]));

    assert($sqs instanceof SqsClient);

    return $sqs;
};

/**
 * Serves the given disk for one tenant only, as a tenant's S3 root cannot be faked through the `Storage` facade.
 */
$sqsOverflowStorageWithTenantDisk = function (string $tenantId, Filesystem $disk): void {
    app()->instance(SqsOverflowStorage::class, new class ($tenantId, $disk) extends SqsOverflowStorage {
        public function __construct(
            private string $tenantId,
            private Filesystem $tenantDisk,
        ) {}

        public function disk(?string $tenantId): ?Filesystem
        {
            return $tenantId === $this->tenantId ? $this->tenantDisk : parent::disk($tenantId);
        }
    });
};

it('reads an inline payload from the message body', function () use ($tenantFairSqsJobWithBody): void {
    $job = $tenantFairSqsJobWithBody('{"uuid":"inline"}');

    expect($job->getRawBody())->toBe('{"uuid":"inline"}');
});

it('reads an offloaded payload from the S3 root of the tenant named in the message', function () use ($sqsOverflowStorageWithTenantDisk, $tenantFairSqsJobWithBody): void {
    $tenant = Tenant::query()->first();

    $tenantDisk = Storage::fake('tenant-sqs-overflow');
    Storage::fake('sqs-overflow');

    $sqsOverflowStorageWithTenantDisk($tenant->getKey(), $tenantDisk);

    $pointer = 'laravel:sqs-payloads:' . Str::uuid();

    app(SqsOverflowStorage::class)->store($tenant->getKey())->put($pointer, '{"uuid":"offloaded"}');

    $job = $tenantFairSqsJobWithBody(json_encode(['@pointer' => $pointer, 'tenantId' => $tenant->getKey()]));

    expect($job->getRawBody())->toBe('{"uuid":"offloaded"}')
        ->and(Storage::disk('sqs-overflow')->allFiles())->toBeEmpty();
});

it('deletes the message and throws when its offloaded payload is missing', function () use ($tenantFairSqsJobWithBody, $sqsClientExpectingDeletion): void {
    Storage::fake('sqs-overflow');

    $job = $tenantFairSqsJobWithBody(
        json_encode(['@pointer' => 'laravel:sqs-payloads:' . Str::uuid()]),
        $sqsClientExpectingDeletion(),
    );

    expect(fn (): string => $job->getRawBody())->toThrow(RuntimeException::class)
        ->and($job->isDeleted())->toBeTrue();
});

it('deletes the message and throws when the tenant named in the message no longer exists', function () use ($tenantFairSqsJobWithBody, $sqsClientExpectingDeletion): void {
    $job = $tenantFairSqsJobWithBody(
        json_encode([
            '@pointer' => 'laravel:sqs-payloads:' . Str::uuid(),
            'tenantId' => (string) Str::uuid(),
        ]),
        $sqsClientExpectingDeletion(),
    );

    expect(fn (): string => $job->getRawBody())->toThrow(RuntimeException::class)
        ->and($job->isDeleted())->toBeTrue();
});

it('leaves the message to be retried when its offloaded payload exists but cannot be read', function () use ($sqsOverflowStorageWithTenantDisk, $tenantFairSqsJobWithBody): void {
    $tenant = Tenant::query()->first();

    // A real S3-style disk (`throw` off) whose reads fail, as a timeout, throttling or permissions error would.
    $adapter = new class (Storage::fake('tenant-sqs-overflow')->path('')) extends LocalFilesystemAdapter {
        public function read(string $path): string
        {
            throw UnableToReadFile::fromLocation($path, 'Simulated S3 read failure.');
        }
    };

    $tenantDisk = new FilesystemAdapter(new Flysystem($adapter), $adapter, ['throw' => false]);

    $sqsOverflowStorageWithTenantDisk($tenant->getKey(), $tenantDisk);

    $pointer = 'laravel:sqs-payloads:' . Str::uuid();

    app(SqsOverflowStorage::class)->store($tenant->getKey())->put($pointer, '{"uuid":"offloaded"}');

    $sqs = Mockery::mock(SqsClient::class);
    $sqs->shouldNotReceive('deleteMessage');

    assert($sqs instanceof SqsClient);

    $job = $tenantFairSqsJobWithBody(json_encode(['@pointer' => $pointer, 'tenantId' => $tenant->getKey()]), $sqs);

    expect(fn (): string => $job->getRawBody())->toThrow(RuntimeException::class, 'left to be retried')
        ->and($job->isDeleted())->toBeFalse()
        ->and($tenantDisk->allFiles())->toHaveCount(1);
});

it('leaves the message to be retried when the existence of its unreadable payload cannot be checked', function () use ($sqsOverflowStorageWithTenantDisk, $tenantFairSqsJobWithBody): void {
    $tenant = Tenant::query()->first();

    $adapter = new class (Storage::fake('tenant-sqs-overflow')->path('')) extends LocalFilesystemAdapter {
        public function read(string $path): string
        {
            throw UnableToReadFile::fromLocation($path, 'Simulated S3 read failure.');
        }

        public function fileExists(string $path): bool
        {
            throw UnableToCheckFileExistence::forLocation($path);
        }
    };

    $sqsOverflowStorageWithTenantDisk($tenant->getKey(), new FilesystemAdapter(new Flysystem($adapter), $adapter, ['throw' => false]));

    $sqs = Mockery::mock(SqsClient::class);
    $sqs->shouldNotReceive('deleteMessage');

    assert($sqs instanceof SqsClient);

    $job = $tenantFairSqsJobWithBody(json_encode(['@pointer' => 'laravel:sqs-payloads:' . Str::uuid(), 'tenantId' => $tenant->getKey()]), $sqs);

    expect(fn (): string => $job->getRawBody())->toThrow(UnableToCheckFileExistence::class)
        ->and($job->isDeleted())->toBeFalse();
});
