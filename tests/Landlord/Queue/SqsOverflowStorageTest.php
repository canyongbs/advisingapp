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
use App\Queue\SqsOverflowStorage;
use Aws\CommandInterface;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter as FlysystemAwsS3V3Adapter;
use League\Flysystem\Filesystem as Flysystem;

/**
 * Serves an S3 disk whose client answers every request from the given handler, and records the operation and key of
 * each request.
 *
 * @param array<int, array{string, string}> $requests
 */
$sqsOverflowStorageOnS3 = function (Closure $respond, array &$requests = []): SqsOverflowStorage {
    $handler = new MockHandler();

    // One answer per request: at most a `PutObject` and a `HeadObject` per test.
    foreach (range(1, 2) as $request) {
        $handler->append(function (CommandInterface $command) use ($respond, &$requests): mixed {
            $requests[] = [$command->getName(), $command['Key']];

            return $respond($command);
        });
    }

    // The SDK retries timeouts and throttling itself; with retries off, the handler's answer is the final one.
    $client = new S3Client(['region' => 'us-east-1', 'version' => 'latest', 'credentials' => false, 'retries' => 0, 'handler' => $handler]);
    $adapter = new FlysystemAwsS3V3Adapter($client, 'overflow-bucket', 'tenant-root');

    $disk = new AwsS3V3Adapter(new Flysystem($adapter), $adapter, ['bucket' => 'overflow-bucket', 'root' => 'tenant-root'], $client);

    return new class ($disk) extends SqsOverflowStorage {
        public function __construct(private Filesystem $s3Disk) {}

        public function disk(?string $tenantId): Filesystem
        {
            return $this->s3Disk;
        }
    };
};

it('uses the landlord S3 root without a tenant', function (): void {
    $disk = app(SqsOverflowStorage::class)->disk(null);

    assert($disk instanceof FilesystemAdapter);

    expect($disk->getConfig())->toMatchArray([
        'bucket' => config('filesystems.disks.sqs-overflow.bucket'),
        'root' => config('filesystems.disks.sqs-overflow.root'),
    ]);
});

it('uses the S3 root of the tenant without making the tenant current', function (): void {
    $tenant = Tenant::query()->first();
    $s3Filesystem = $tenant->config->s3Filesystem;

    Tenant::forgetCurrent();

    $disk = app(SqsOverflowStorage::class)->disk($tenant->getKey());

    assert($disk instanceof FilesystemAdapter);

    expect($disk->getConfig())->toMatchArray([
        'driver' => 's3',
        'key' => $s3Filesystem->key,
        'region' => $s3Filesystem->region,
        'bucket' => $s3Filesystem->bucket,
        'root' => $s3Filesystem->root,
    ])
        ->and(Tenant::current())->toBeNull();
});

it('stores payloads under the `sqs-overflow` directory of the disk', function (): void {
    Storage::fake('sqs-overflow');

    $store = app(SqsOverflowStorage::class)->store(null);

    $store->put('laravel:sqs-payloads:probe', '{"uuid":"probe"}');

    expect(Storage::disk('sqs-overflow')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('sqs-overflow')->allFiles()[0])->toStartWith('sqs-overflow/')
        ->and($store->get('laravel:sqs-payloads:probe'))->toBe('{"uuid":"probe"}');

    $store->forget('laravel:sqs-payloads:probe');

    expect(Storage::disk('sqs-overflow')->allFiles())->toBeEmpty();
});

it('has no disk or payloads for a tenant that no longer exists', function (): void {
    $missingTenantId = (string) Str::uuid();

    expect(app(SqsOverflowStorage::class)->disk($missingTenantId))->toBeNull()
        ->and(app(SqsOverflowStorage::class)->store($missingTenantId)->get('laravel:sqs-payloads:probe'))->toBeNull();
});

describe('isMissing', function () use ($sqsOverflowStorageOnS3): void {
    it('confirms a payload is missing when its tenant no longer exists', function (): void {
        expect(app(SqsOverflowStorage::class)->isMissing((string) Str::uuid(), 'laravel:sqs-payloads:probe'))->toBeTrue();
    });

    it('checks for the payload file on a non-S3 disk', function (): void {
        Storage::fake('sqs-overflow');

        $storage = app(SqsOverflowStorage::class);

        expect($storage->isMissing(null, 'laravel:sqs-payloads:probe'))->toBeTrue();

        $storage->store(null)->put('laravel:sqs-payloads:probe', '{"uuid":"probe"}');

        expect($storage->isMissing(null, 'laravel:sqs-payloads:probe'))->toBeFalse();
    });

    it('checks the same S3 object the payload was written to', function () use ($sqsOverflowStorageOnS3): void {
        $requests = [];

        $storage = $sqsOverflowStorageOnS3(fn (): Result => new Result([]), $requests);

        $storage->store(null)->put('laravel:sqs-payloads:probe', '{"uuid":"probe"}');

        expect($storage->isMissing(null, 'laravel:sqs-payloads:probe'))->toBeFalse()
            ->and(array_column($requests, 0))->toBe(['PutObject', 'HeadObject'])
            ->and($requests[1][1])->toBe($requests[0][1])
            ->and($requests[1][1])->toStartWith('tenant-root/sqs-overflow/');
    });

    it('confirms a payload is missing only when S3 reports it not found', function () use ($sqsOverflowStorageOnS3): void {
        $storage = $sqsOverflowStorageOnS3(fn (CommandInterface $command): S3Exception => new S3Exception('Not Found', $command, ['response' => new Response(404)]));

        expect($storage->isMissing(null, 'laravel:sqs-payloads:probe'))->toBeTrue();
    });

    it('throws instead of answering when S3 cannot be checked', function (Closure $failure) use ($sqsOverflowStorageOnS3): void {
        $storage = $sqsOverflowStorageOnS3($failure);

        expect(fn (): bool => $storage->isMissing(null, 'laravel:sqs-payloads:probe'))->toThrow(S3Exception::class);
    })->with([
        'connection timeout' => [fn (CommandInterface $command): S3Exception => new S3Exception('Connection timed out', $command, ['connection_error' => true])],
        'throttling' => [fn (CommandInterface $command): S3Exception => new S3Exception('Slow Down', $command, ['response' => new Response(503)])],
        'access denied' => [fn (CommandInterface $command): S3Exception => new S3Exception('Forbidden', $command, ['response' => new Response(403)])],
    ]);
});
